<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login(['owner']);

$pageTitle = "Booking Requests";
$ownerId   = (int)$_SESSION['user_id'];

// Status filter tabs (?status=pending). Only known values are accepted.
$allowed = ['all', 'pending', 'confirmed', 'active', 'completed', 'rejected', 'cancelled', 'expired'];
$status  = $_GET['status'] ?? 'pending';
if (!in_array($status, $allowed, true)) {
    $status = 'pending';
}

// Bookings for equipment owned by THIS owner only
$sql = "
    SELECT b.id, b.start_date, b.end_date, b.total_days, b.rental_cost,
           b.security_deposit, b.total_amount, b.status, b.customer_note,
           b.rejection_reason, b.created_at,
           e.id AS equipment_id, e.title,
           u.name AS customer_name, u.phone AS customer_phone
    FROM bookings b
    JOIN equipment e ON e.id = b.equipment_id
    JOIN users u     ON u.id = b.customer_id
    WHERE e.owner_id = ?
";
$params = [$ownerId];
if ($status !== 'all') {
    $sql .= " AND b.status = ?";
    $params[] = $status;
}
$sql .= " ORDER BY b.start_date ASC, b.id ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

// How many in each status (for the tab numbers): GROUP BY
$stmt = $pdo->prepare("
    SELECT b.status, COUNT(*) AS total
    FROM bookings b
    JOIN equipment e ON e.id = b.equipment_id
    WHERE e.owner_id = ?
    GROUP BY b.status
");
$stmt->execute([$ownerId]);
$counts = array_column($stmt->fetchAll(), 'total', 'status');
$counts['all'] = array_sum($counts);

require "../templates/header.php";
?>

<section class="container section">
    <div class="page-head">
        <div>
            <h1>Booking requests</h1>
            <p class="muted">Confirm or reject requests, record pickups and returns.</p>
        </div>
    </div>

    <?php $flash = flash_get(); ?>
    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
            <ul>
                <?php foreach ($flash['messages'] as $msg): ?>
                    <li><?= e($msg) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <nav class="status-tabs">
        <?php foreach ($allowed as $s): ?>
            <a href="owner_bookings.php?status=<?= e($s) ?>" class="<?= $s === $status ? 'active' : '' ?>">
                <?= e(ucfirst($s)) ?> (<?= (int)($counts[$s] ?? 0) ?>)
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if (!$bookings): ?>
        <div class="empty-box">
            <span class="empty-icon"><?= icon('list', 26) ?></span>
            <h2>Nothing here</h2>
            <p>No <?= $status === 'all' ? '' : e($status) ?> bookings at the moment.</p>
        </div>
    <?php else: ?>
        <div class="booking-list">
            <?php foreach ($bookings as $b): ?>
                <article class="booking-card">
                    <div>
                        <p class="muted">Booking #<?= (int)$b['id'] ?> · requested <?= e(date('d M Y', strtotime($b['created_at']))) ?></p>
                        <h3><?= e($b['title']) ?></h3>
                        <div class="booking-meta">
                            <span class="meta-i"><?= icon('calendar', 14) ?> <?= e(date('d M Y', strtotime($b['start_date']))) ?> to <?= e(date('d M Y', strtotime($b['end_date']))) ?></span>
                            <span class="meta-i"><?= icon('clock', 14) ?> <?= (int)$b['total_days'] ?> day<?= $b['total_days'] == 1 ? '' : 's' ?></span>
                            <strong>Total <?= money($b['total_amount']) ?></strong>
                        </div>
                        <div class="booking-meta">
                            <span class="meta-i"><?= icon('user', 14) ?> <?= e($b['customer_name']) ?></span>
                            <?php if (in_array($b['status'], ['confirmed', 'active'], true)): ?>
                                <span class="meta-i"><?= icon('phone', 14) ?> <?= e($b['customer_phone']) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($b['customer_note']): ?>
                            <p class="booking-note">Note: <?= e($b['customer_note']) ?></p>
                        <?php endif; ?>
                        <?php if ($b['rejection_reason']): ?>
                            <p class="booking-note">Rejection reason: <?= e($b['rejection_reason']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="booking-side">
                        <span class="bstatus bs-<?= e($b['status']) ?>"><?= e($b['status']) ?></span>

                        <?php if ($b['status'] === 'pending'): ?>
                            <form method="POST" action="booking_action.php"
                                  onsubmit="return confirm('Confirm booking #<?= (int)$b['id'] ?>?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                <input type="hidden" name="action" value="confirm">
                                <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?> Confirm</button>
                            </form>

                            <form method="POST" action="booking_action.php" class="cancel-form"
                                  onsubmit="return confirm('Reject booking #<?= (int)$b['id'] ?>?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                <input type="hidden" name="action" value="reject">
                                <input type="text" name="reason" maxlength="255" placeholder="Reason (optional)">
                                <button type="submit" class="btn btn-danger">Reject</button>
                            </form>
                                                <?php elseif ($b['status'] === 'confirmed'): ?>
                            <?php if ($b['start_date'] <= date('Y-m-d')): ?>
                                <form method="POST" action="booking_action.php" class="cancel-form"
                                      onsubmit="return confirm('Customer has picked up the equipment and paid?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                    <input type="hidden" name="action" value="pickup">
                                    <select name="payment_method">
                                        <option value="cash">Cash</option>
                                        <option value="bank_transfer">Bank transfer</option>
                                        <option value="jazzcash">JazzCash</option>
                                        <option value="easypaisa">Easypaisa</option>
                                    </select>
                                    <button type="submit" class="btn btn-primary">Mark picked up</button>
                                </form>
                            <?php else: ?>
                                <span class="muted">Pickup from <?= e(date('d M', strtotime($b['start_date']))) ?></span>
                            <?php endif; ?>

                        <?php elseif ($b['status'] === 'active'): ?>
                            <a href="return.php?id=<?= (int)$b['id'] ?>" class="btn btn-primary"><?= icon('rotate', 16) ?> Record return</a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require "../templates/footer.php"; ?>