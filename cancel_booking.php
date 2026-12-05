<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login(['customer']);

// Only a submitted form may cancel (never a typed URL)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: my_bookings.php");
    exit;
}

if (!csrf_check()) {
    flash_set('error', "Form expired. Please try again.");
    header("Location: my_bookings.php");
    exit;
}

$bookingId  = filter_var($_POST['booking_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$customerId = (int)$_SESSION['user_id'];
$reason     = mb_substr(trim($_POST['reason'] ?? ''), 0, 255);

if ($bookingId === false) {
    header("Location: my_bookings.php");
    exit;
}

try {
    $pdo->beginTransaction();

    // Lock this booking row, and make sure it belongs to THIS customer
    $stmt = $pdo->prepare("
        SELECT b.id, b.status, b.start_date, e.owner_id, e.title
        FROM bookings b
        JOIN equipment e ON e.id = b.equipment_id
        WHERE b.id = ? AND b.customer_id = ?
        FOR UPDATE
    ");
    $stmt->execute([$bookingId, $customerId]);
    $b = $stmt->fetch();

    $today = date('Y-m-d');
    $allowed = $b && (
        $b['status'] === 'pending' ||
        ($b['status'] === 'confirmed' && $b['start_date'] > $today)
    );

    if (!$allowed) {
        $pdo->rollBack();
        flash_set('error', "This booking cannot be cancelled.");
        header("Location: my_bookings.php");
        exit;
    }

    // 1) Change the status
    $stmt = $pdo->prepare("
        UPDATE bookings
        SET status = 'cancelled', cancellation_reason = ?, cancelled_at = NOW()
        WHERE id = ?
    ");
    $stmt->execute([$reason !== '' ? $reason : null, $bookingId]);

    // 2) Tell the owner
    $stmt = $pdo->prepare("
        INSERT INTO notifications (user_id, type, title, message, link)
        VALUES (?, 'booking', 'Booking cancelled', ?, ?)
    ");
    $stmt->execute([
        $b['owner_id'],
        "The customer cancelled booking #{$bookingId} for {$b['title']}.",
               "owner_bookings.php",
    ]);

    // 3) Audit log: old status -> new status
    $stmt = $pdo->prepare("
        INSERT INTO audit_logs (user_id, action, entity, entity_id, old_value, new_value, ip_address)
        VALUES (?, 'cancel_booking', 'bookings', ?, ?, 'cancelled', ?)
    ");
    $stmt->execute([$customerId, $bookingId, $b['status'], $_SERVER['REMOTE_ADDR'] ?? null]);

    $pdo->commit();
    flash_set('success', "Booking #{$bookingId} has been cancelled.");

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    flash_set('error', "Something went wrong. The booking was not cancelled.");
}

header("Location: my_bookings.php");
exit;