<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login(['owner']);

$back = "owner_bookings.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $back");
    exit;
}
if (!csrf_check()) {
    flash_set('error', "Form expired. Please try again.");
    header("Location: $back");
    exit;
}

$bookingId = filter_var($_POST['booking_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$action    = $_POST['action'] ?? '';
$reason    = mb_substr(trim($_POST['reason'] ?? ''), 0, 255);
$method    = $_POST['payment_method'] ?? 'cash';
$ownerId   = (int)$_SESSION['user_id'];
$ip        = $_SERVER['REMOTE_ADDR'] ?? null;
$today     = date('Y-m-d');

if ($bookingId === false || !in_array($action, ['confirm', 'reject', 'pickup'], true)) {
    header("Location: $back");
    exit;
}
if (!in_array($method, ['cash', 'bank_transfer', 'jazzcash', 'easypaisa'], true)) {
    $method = 'cash';
}

// Small helper: insert a notification for the customer
function notify($pdo, $userId, $title, $message)
{
    $stmt = $pdo->prepare("
        INSERT INTO notifications (user_id, type, title, message, link)
        VALUES (?, 'booking', ?, ?, 'my_bookings.php')
    ");
    $stmt->execute([$userId, $title, $message]);
}

// Small helper: one audit log row
function audit($pdo, $userId, $action, $bookingId, $old, $new, $ip)
{
    $stmt = $pdo->prepare("
        INSERT INTO audit_logs (user_id, action, entity, entity_id, old_value, new_value, ip_address)
        VALUES (?, ?, 'bookings', ?, ?, ?, ?)
    ");
    $stmt->execute([$userId, $action, $bookingId, $old, $new, $ip]);
}

try {
    $pdo->beginTransaction();

    // Lock the booking AND its equipment row until this transaction ends
    $stmt = $pdo->prepare("
        SELECT b.id, b.customer_id, b.equipment_id, b.start_date, b.end_date, b.status,
               b.rental_cost, b.security_deposit,
               e.owner_id, e.title, e.condition_status
        FROM bookings b
        JOIN equipment e ON e.id = b.equipment_id
        WHERE b.id = ?
        FOR UPDATE
    ");
    $stmt->execute([$bookingId]);
    $b = $stmt->fetch();

    if (!$b || (int)$b['owner_id'] !== $ownerId) {
        throw new RuntimeException("Booking not found.");
    }

    // ================= PICKUP: confirmed -> active =================
    if ($action === 'pickup') {
        if ($b['status'] !== 'confirmed') {
            throw new RuntimeException("Only confirmed bookings can be marked as picked up.");
        }
        if ($b['start_date'] > $today) {
            throw new RuntimeException("Pickup is allowed from the start date (" . date('d M Y', strtotime($b['start_date'])) . ").");
        }
        if ($b['condition_status'] !== 'available') {
            throw new RuntimeException("This equipment is not ready. It may not be back from the previous rental yet.");
        }

        $pdo->prepare("UPDATE bookings SET status = 'active', picked_up_at = NOW() WHERE id = ?")
            ->execute([$bookingId]);
        $pdo->prepare("UPDATE equipment SET condition_status = 'rented' WHERE id = ?")
            ->execute([$b['equipment_id']]);

        // Record rental + deposit as paid (deposit is recorded separately).
        // If a pending payment row already exists, complete it; otherwise insert one.
        $amounts = ['rental' => $b['rental_cost'], 'deposit' => $b['security_deposit']];
        foreach ($amounts as $type => $amount) {
            if ((float)$amount <= 0) {
                continue;
            }
            $stmt = $pdo->prepare("
                UPDATE booking_payments
                SET status = 'completed', payment_method = ?, recorded_by = ?, paid_at = NOW()
                WHERE booking_id = ? AND payment_type = ? AND status = 'pending'
            ");
            $stmt->execute([$method, $ownerId, $bookingId, $type]);

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM booking_payments WHERE booking_id = ? AND payment_type = ?");
            $stmt->execute([$bookingId, $type]);
            if ($stmt->fetchColumn() == 0) {
                $stmt = $pdo->prepare("
                    INSERT INTO booking_payments (booking_id, payment_type, amount, payment_method, status, recorded_by, paid_at)
                    VALUES (?, ?, ?, ?, 'completed', ?, NOW())
                ");
                $stmt->execute([$bookingId, $type, $amount, $method, $ownerId]);
            }
        }

        notify($pdo, $b['customer_id'], 'Equipment picked up',
            "Booking #{$bookingId}: you picked up {$b['title']}. Please return it by " . date('d M Y', strtotime($b['end_date'])) . ".");
        audit($pdo, $ownerId, 'pickup_booking', $bookingId, 'confirmed', 'active', $ip);

        $pdo->commit();
        flash_set('success', "Booking #{$bookingId} is now active. Rental and deposit payments were recorded.");

        header("Location: owner_bookings.php?status=active");
        exit;
    }

    // ================= CONFIRM / REJECT: only for pending =================
    if ($b['status'] !== 'pending') {
        throw new RuntimeException("Only pending requests can be confirmed or rejected.");
    }

    if ($action === 'reject') {
        $stmt = $pdo->prepare("UPDATE bookings SET status = 'rejected', rejection_reason = ? WHERE id = ?");
        $stmt->execute([$reason !== '' ? $reason : 'Rejected by the owner.', $bookingId]);

        notify($pdo, $b['customer_id'], 'Booking rejected',
            "Your booking #{$bookingId} for {$b['title']} was rejected.");
        audit($pdo, $ownerId, 'reject_booking', $bookingId, 'pending', 'rejected', $ip);

        $pdo->commit();
        flash_set('success', "Booking #{$bookingId} was rejected.");

    } else {
        if ($b['start_date'] < $today) {
            throw new RuntimeException("The start date has already passed. This request can no longer be confirmed.");
        }
        if (!in_array($b['condition_status'], ['available', 'rented'], true)) {
            throw new RuntimeException("This equipment is under maintenance or unavailable.");
        }

        // The real availability check, done AGAIN inside the lock
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM bookings
            WHERE equipment_id = ? AND id <> ?
              AND status IN ('confirmed', 'active')
              AND start_date <= ? AND end_date >= ?
        ");
        $stmt->execute([$b['equipment_id'], $bookingId, $b['end_date'], $b['start_date']]);
        if ($stmt->fetchColumn() > 0) {
            throw new RuntimeException("These dates clash with another confirmed booking. Please reject this request.");
        }

        $pdo->prepare("UPDATE bookings SET status = 'confirmed', confirmed_at = NOW() WHERE id = ?")
            ->execute([$bookingId]);
        notify($pdo, $b['customer_id'], 'Booking confirmed',
            "Your booking #{$bookingId} for {$b['title']} is confirmed.");

        // Auto-reject other pending requests that overlap these dates
        $stmt = $pdo->prepare("
            SELECT id, customer_id FROM bookings
            WHERE equipment_id = ? AND id <> ?
              AND status = 'pending'
              AND start_date <= ? AND end_date >= ?
        ");
        $stmt->execute([$b['equipment_id'], $bookingId, $b['end_date'], $b['start_date']]);
        $clashing = $stmt->fetchAll();

        $reject = $pdo->prepare("
            UPDATE bookings
            SET status = 'rejected', rejection_reason = 'These dates were booked by another customer.'
            WHERE id = ?
        ");
        foreach ($clashing as $c) {
            $reject->execute([$c['id']]);
            notify($pdo, $c['customer_id'], 'Booking rejected',
                "Your booking #{$c['id']} for {$b['title']} was rejected because the dates are no longer free.");
        }

        audit($pdo, $ownerId, 'confirm_booking', $bookingId, 'pending', 'confirmed', $ip);
        $pdo->commit();

        $msg = ["Booking #{$bookingId} is confirmed."];
        if ($clashing) {
            $msg[] = count($clashing) . " overlapping pending request(s) were rejected automatically.";
        }
        flash_set('success', $msg);
    }

} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    flash_set('error', $e->getMessage());
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    flash_set('error', "Something went wrong. Nothing was changed.");
}

header("Location: $back");
exit;
