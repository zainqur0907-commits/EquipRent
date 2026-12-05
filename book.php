<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

// Business rules (change here if your teacher asks for other limits)
const MAX_RENTAL_DAYS  = 30;
const MAX_ADVANCE_DAYS = 365;

// 1) Only logged-in customers may use this page
require_login(['customer']);

// 2) This page only accepts a submitted form (POST), not a typed URL
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: browse.php");
    exit;
}

// 3) Read and validate the equipment id
$equipmentId = filter_var($_POST['equipment_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($equipmentId === false) {
    header("Location: browse.php");
    exit;
}
$back       = "equipment.php?id=" . $equipmentId;   // where to send the user after
$customerId = (int)$_SESSION['user_id'];

// 4) CSRF check
if (!csrf_check()) {
    flash_set('error', "Form expired. Please try again.");
    header("Location: $back");
    exit;
}

// Turns "2026-12-20" into a DateTime object, or null if it is not a real date
function parse_date($value)
{
    $d = DateTime::createFromFormat('!Y-m-d', (string)$value);
    return ($d && $d->format('Y-m-d') === $value) ? $d : null;
}

// 5) Load the equipment (same visibility rules as the details page)
$stmt = $pdo->prepare("
    SELECT e.id, e.owner_id, e.title, e.daily_price, e.security_deposit,
           e.late_fee_per_day, e.condition_status
    FROM equipment e
    JOIN categories c      ON c.id = e.category_id
    JOIN owner_profiles op ON op.user_id = e.owner_id
    WHERE e.id = ?
      AND e.is_active = 1
      AND c.is_active = 1
      AND op.verification_status = 'verified'
");
$stmt->execute([$equipmentId]);
$item = $stmt->fetch();

if (!$item) {
    header("Location: browse.php");
    exit;
}

// 6) Validate everything; collect all problems in one list
$errors = [];

if ($item['condition_status'] !== 'available') {
    $errors[] = "This equipment is not available for booking right now.";
}

// The customer must have a customer profile (bookings.customer_id points to it)
$stmt = $pdo->prepare("SELECT COUNT(*) FROM customer_profiles WHERE user_id = ?");
$stmt->execute([$customerId]);
if ($stmt->fetchColumn() == 0) {
    $errors[] = "Your customer profile is incomplete. Please contact the admin.";
}

$startRaw = $_POST['start_date'] ?? '';
$endRaw   = $_POST['end_date'] ?? '';
$start    = parse_date($startRaw);
$end      = parse_date($endRaw);
$days     = 0;

if (!$start || !$end) {
    $errors[] = "Please choose valid start and end dates.";
} else {
    $today = new DateTime('today');

    if ($start < $today) {
        $errors[] = "The start date cannot be in the past.";
    }
    if ($end < $start) {
        $errors[] = "The end date cannot be before the start date.";
    }
    if ($start > (clone $today)->modify('+' . MAX_ADVANCE_DAYS . ' days')) {
        $errors[] = "You can book at most " . MAX_ADVANCE_DAYS . " days in advance.";
    }

    // Both the start day and the end day count, so we add 1
    $days = $start->diff($end)->days + 1;
    if ($end >= $start && $days > MAX_RENTAL_DAYS) {
        $errors[] = "The maximum rental period is " . MAX_RENTAL_DAYS . " days.";
    }
}

$note = trim($_POST['customer_note'] ?? '');
if (mb_strlen($note) > 255) {
    $errors[] = "Your note is too long (maximum 255 characters).";
}

// Availability: no overlap with a confirmed or active booking.
// Two ranges overlap when: existing_start <= new_end AND existing_end >= new_start
if (empty($errors)) {
    $startStr = $start->format('Y-m-d');
    $endStr   = $end->format('Y-m-d');

    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM bookings
        WHERE equipment_id = ?
          AND status IN ('confirmed', 'active')
          AND start_date <= ? AND end_date >= ?
    ");
    $stmt->execute([$equipmentId, $endStr, $startStr]);
    if ($stmt->fetchColumn() > 0) {
        $errors[] = "These dates overlap an existing booking. Please choose other dates.";
    }

    // Stop the same customer from sending the same request twice
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM bookings
        WHERE customer_id = ? AND equipment_id = ?
          AND status IN ('pending', 'confirmed', 'active')
          AND start_date <= ? AND end_date >= ?
    ");
    $stmt->execute([$customerId, $equipmentId, $endStr, $startStr]);
    if ($stmt->fetchColumn() > 0) {
        $errors[] = "You already have a booking or request for this equipment on these dates.";
    }
}

if (!empty($errors)) {
    flash_set('error', $errors);
    header("Location: $back");
    exit;
}

// 7) Calculate the money from DATABASE prices (never from the browser)
$dailyPrice = (float)$item['daily_price'];
$deposit    = (float)$item['security_deposit'];
$lateFee    = (float)$item['late_fee_per_day'];
$rentalCost = round($dailyPrice * $days, 2);
$total      = round($rentalCost + $deposit, 2);

$fmt = fn($n) => number_format($n, 2, '.', '');   // "4500.00" for MySQL DECIMAL columns

// 8) Save: booking + owner notification + audit log, all in ONE transaction
try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO bookings
            (customer_id, equipment_id, start_date, end_date, total_days,
             daily_price, rental_cost, security_deposit, late_fee_per_day,
             total_amount, status, customer_note)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)
    ");
    $stmt->execute([
        $customerId, $equipmentId, $startStr, $endStr, $days,
        $fmt($dailyPrice), $fmt($rentalCost), $fmt($deposit), $fmt($lateFee),
        $fmt($total), $note !== '' ? $note : null,
    ]);
    $bookingId = (int)$pdo->lastInsertId();

    // Tell the owner
    $message = sprintf("New request #%d for %s (%s to %s).",
        $bookingId, $item['title'], $start->format('d M'), $end->format('d M'));
    $stmt = $pdo->prepare("
        INSERT INTO notifications (user_id, type, title, message, link)
        VALUES (?, 'booking', 'New booking request', ?, ?)
    ");
    $stmt->execute([$item['owner_id'], $message, "owner_bookings.php"]);

    // Who did what, and when
    $stmt = $pdo->prepare("
        INSERT INTO audit_logs (user_id, action, entity, entity_id, new_value, ip_address)
        VALUES (?, 'create_booking', 'bookings', ?, ?, ?)
    ");
    $stmt->execute([
        $customerId, $bookingId,
        "equipment {$equipmentId}, {$startStr} to {$endStr}, status pending",
        $_SERVER['REMOTE_ADDR'] ?? null,
    ]);

    $pdo->commit();

    flash_set('success', [
        "Your booking request #{$bookingId} was sent to the owner.",
        "Total to pay if confirmed: " . money($total) . " (rental " . money($rentalCost) . " + deposit " . money($deposit) . ").",
        "You will be notified when the owner responds.",
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();          // undo everything if any step failed
    }
    flash_set('error', "Something went wrong. Your request was not saved. Please try again.");
}

// 9) Redirect so that refreshing the page does NOT submit the form again
header("Location: $back");
exit;