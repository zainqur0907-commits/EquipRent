<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login(['customer']);   // only customers have bookings

$pageTitle  = "My Bookings";
$customerId = (int)$_SESSION['user_id'];
$today      = date('Y-m-d');

// All bookings of this customer, newest first (JOIN gives equipment title and city)
$stmt = $pdo->prepare("
    SELECT b.id, b.start_date, b.end_date, b.total_days, b.rental_cost,
           b.security_deposit, b.total_amount, b.status,
           b.rejection_reason, b.cancellation_reason, b.created_at,
           e.id AS equipment_id, e.title, ci.city_name AS city
    FROM bookings b
    JOIN equipment e ON e.id  = b.equipment_id
    JOIN cities ci   ON ci.id = e.city_id
    WHERE b.customer_id = ?
    ORDER BY b.created_at DESC, b.id DESC
");
$stmt->execute([$customerId]);
$bookings = $stmt->fetchAll();

// Cancel rule: pending anytime, confirmed only before the start date
function can_cancel($b, $today)
{
    return $b['status'] === 'pending'
        || ($b['status'] === 'confirmed' && $b['start_date'] > $today);
}

require "../templates/header.php";
?>

<section class="container section">
    <div class="page-head">
        <div>
            <h1>My bookings</h1>
            <p class="muted">Track every request from booking to return.</p>
        </div>
        <a href="browse.php" class="btn btn-primary"><?= icon('plus', 16) ?> New booking</a>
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

    <?php if (!$bookings): ?>
        <div class="empty-box">
            <span class="empty-icon"><?= icon('calendar', 26) ?></span>
            <h2>No bookings yet</h2>
            <p>Find the equipment you need and send your first request.</p>
            <a href="browse.php" class="btn btn-primary">Browse equipment</a>
        </div>
    <?php else: ?>
        <div class="booking-list">
            <?php foreach ($bookings as $b): ?>
                <article class="booking-card">
                    <div>
                        <p class="muted">Booking #<?= (int)$b['id'] ?></p>
                        <h3>
                            <a href="equipment.php?id=<?= (int)$b['equipment_id'] ?>" class="link"><?= e($b['title']) ?></a>
                        </h3>
                        <div class="booking-meta">
                            <span class="meta-i"><?= icon('calendar', 14) ?> <?= e(date('d M Y', strtotime($b['start_date']))) ?> to <?= e(date('d M Y', strtotime($b['end_date']))) ?></span>
                            <span class="meta-i"><?= icon('clock', 14) ?> <?= (int)$b['total_days'] ?> day<?= $b['total_days'] == 1 ? '' : 's' ?></span>
                            <span class="meta-i"><?= icon('map-pin', 14) ?> <?= e($b['city']) ?></span>
                        </div>
                        <div class="booking-meta">
                            <span>Rental <?= money($b['rental_cost']) ?></span>
                            <span>Deposit <?= money($b['security_deposit']) ?></span>
                            <strong>Total <?= money($b['total_amount']) ?></strong>
                        </div>

                        <?php if ($b['status'] === 'rejected' && $b['rejection_reason']): ?>
                            <p class="booking-note">Owner's reason: <?= e($b['rejection_reason']) ?></p>
                        <?php elseif ($b['status'] === 'cancelled' && $b['cancellation_reason']): ?>
                            <p class="booking-note">Your reason: <?= e($b['cancellation_reason']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="booking-side">
    <span class="bstatus bs-<?= e($b['status']) ?>"><?= e($b['status']) ?></span>

    <?php if ($b['status'] === 'completed'): ?>
        <a href="review.php?id=<?= (int)$b['id'] ?>" class="btn btn-outline btn-sm"><?= icon('star', 14) ?> Review</a>
    <?php endif; ?>

    <?php if (can_cancel($b, $today)): ?>
                            <form method="POST" action="cancel_booking.php" class="cancel-form"
                                  onsubmit="return confirm('Cancel booking #<?= (int)$b['id'] ?>?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                <input type="text" name="reason" maxlength="255" placeholder="Reason (optional)">
                                <button type="submit" class="btn btn-danger">Cancel</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require "../templates/footer.php"; ?>