<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

// Only logged-in users may open this page
require_login();

$userId = (int)$_SESSION['user_id'];
$role   = $_SESSION['user_role'];
$today  = date('Y-m-d');

// The admin already has a full dashboard of their own
if ($role === 'admin') {
    header("Location: admin.php");
    exit;
}

$pageTitle = "Dashboard";

// Greeting by time of day (Pakistan time is set in helpers.php)
$hour     = (int)date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$firstName = explode(' ', trim($_SESSION['user_name']))[0];

// Latest unread notifications (both roles)
$stmt = $pdo->prepare("SELECT id, title, message, created_at FROM notifications
                       WHERE user_id = ? AND is_read = 0 ORDER BY created_at DESC, id DESC LIMIT 4");
$stmt->execute([$userId]);
$latestNotes = $stmt->fetchAll();

if ($role === 'customer') {
    // ---------- CUSTOMER: booking counts by status (one query, GROUP BY) ----------
    $stmt = $pdo->prepare("SELECT status, COUNT(*) AS n FROM bookings WHERE customer_id = ? GROUP BY status");
    $stmt->execute([$userId]);
    $counts = array_column($stmt->fetchAll(), 'n', 'status');

    // Upcoming = confirmed bookings that start today or later
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE customer_id = ? AND status = 'confirmed' AND start_date >= ?");
    $stmt->execute([$userId, $today]);
    $upcoming = (int)$stmt->fetchColumn();

    // Total spent = rental + late fee + damage payments (deposits come back, so they are not "spent")
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(p.amount), 0)
        FROM booking_payments p JOIN bookings b ON b.id = p.booking_id
        WHERE b.customer_id = ? AND p.status = 'completed' AND p.payment_type IN ('rental', 'late_fee', 'damage')
    ");
    $stmt->execute([$userId]);
    $spent = (float)$stmt->fetchColumn();

    // Recent bookings
    $stmt = $pdo->prepare("
        SELECT b.id, b.start_date, b.end_date, b.total_amount, b.status, e.id AS equipment_id, e.title, c.name AS category
        FROM bookings b
        JOIN equipment e  ON e.id = b.equipment_id
        JOIN categories c ON c.id = e.category_id
        WHERE b.customer_id = ?
        ORDER BY b.created_at DESC, b.id DESC
        LIMIT 5
    ");
    $stmt->execute([$userId]);
    $recent = $stmt->fetchAll();

    // Completed bookings that still have no review
    $stmt = $pdo->prepare("
        SELECT b.id, e.title
        FROM bookings b
        JOIN equipment e     ON e.id = b.equipment_id
        LEFT JOIN reviews r  ON r.booking_id = b.id
        WHERE b.customer_id = ? AND b.status = 'completed' AND r.id IS NULL
        ORDER BY b.end_date DESC
        LIMIT 3
    ");
    $stmt->execute([$userId]);
    $toReview = $stmt->fetchAll();

} else {
    // ---------- OWNER ----------
    $stmt = $pdo->prepare("SELECT verification_status, rejection_reason FROM owner_profiles WHERE user_id = ?");
    $stmt->execute([$userId]);
    $owner = $stmt->fetch() ?: ['verification_status' => 'pending', 'rejection_reason' => null];

    // Listings summary
    $stmt = $pdo->prepare("
        SELECT COUNT(*) AS total,
               COALESCE(SUM(condition_status = 'available'), 0) AS available,
               COALESCE(SUM(condition_status = 'rented'), 0)    AS rented
        FROM equipment WHERE owner_id = ? AND is_active = 1
    ");
    $stmt->execute([$userId]);
    $listings = $stmt->fetch();

    // Bookings on my equipment, by status
    $stmt = $pdo->prepare("
        SELECT b.status, COUNT(*) AS n
        FROM bookings b JOIN equipment e ON e.id = b.equipment_id
        WHERE e.owner_id = ?
        GROUP BY b.status
    ");
    $stmt->execute([$userId]);
    $counts = array_column($stmt->fetchAll(), 'n', 'status');

    // Earnings = rental + late fees + damage (same rule as earnings.php)
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(p.amount), 0)
        FROM booking_payments p
        JOIN bookings b  ON b.id = p.booking_id
        JOIN equipment e ON e.id = b.equipment_id
        WHERE e.owner_id = ? AND p.status = 'completed' AND p.payment_type IN ('rental', 'late_fee', 'damage')
    ");
    $stmt->execute([$userId]);
    $earned = (float)$stmt->fetchColumn();

    // Requests waiting for an answer
    $stmt = $pdo->prepare("
        SELECT b.id, b.start_date, b.end_date, b.total_amount, e.title, u.name AS customer
        FROM bookings b
        JOIN equipment e ON e.id = b.equipment_id
        JOIN users u     ON u.id = b.customer_id
        WHERE e.owner_id = ? AND b.status = 'pending'
        ORDER BY b.start_date
        LIMIT 5
    ");
    $stmt->execute([$userId]);
    $pendingList = $stmt->fetchAll();

    // Today's work: pickups due (confirmed, start <= today) and returns due (active, end <= today)
    $stmt = $pdo->prepare("
        SELECT b.id, b.status, b.start_date, b.end_date, e.title, u.name AS customer
        FROM bookings b
        JOIN equipment e ON e.id = b.equipment_id
        JOIN users u     ON u.id = b.customer_id
        WHERE e.owner_id = ?
          AND ((b.status = 'confirmed' AND b.start_date <= ?) OR (b.status = 'active' AND b.end_date <= ?))
        ORDER BY b.start_date
        LIMIT 5
    ");
    $stmt->execute([$userId, $today, $today]);
    $dueList = $stmt->fetchAll();

    // Equipment performance: top 5 by number of rentals
    $stmt = $pdo->prepare("
        SELECT e.id, e.title, e.condition_status,
               COUNT(DISTINCT b.id) AS rentals,
               COALESCE(SUM(CASE WHEN p.status = 'completed' AND p.payment_type IN ('rental', 'late_fee', 'damage')
                                 THEN p.amount END), 0) AS earned
        FROM equipment e
        LEFT JOIN bookings b         ON b.equipment_id = e.id AND b.status IN ('active', 'completed')
        LEFT JOIN booking_payments p ON p.booking_id = b.id
        WHERE e.owner_id = ? AND e.is_active = 1
        GROUP BY e.id, e.title, e.condition_status
        ORDER BY earned DESC, rentals DESC, e.title
        LIMIT 5
    ");
    $stmt->execute([$userId]);
    $performance = $stmt->fetchAll();
}

$c = fn($status) => (int)($counts[$status] ?? 0);

require "../templates/header.php";
?>

<section class="container section">

    <!-- Welcome banner -->
    <div class="welcome">
        <div>
            <span class="role-pill role-<?= e($role) ?>"><?= e(ucfirst($role)) ?> account</span>
            <h1><?= e($greeting) ?>, <?= e($firstName) ?></h1>
            <p><?= $role === 'customer'
                    ? "Here's what is happening with your rentals."
                    : "Here's how your equipment business is doing." ?></p>
        </div>
        <div class="welcome-actions">
            <?php if ($role === 'customer'): ?>
                <a href="browse.php" class="btn btn-light"><?= icon('search', 16) ?> Browse equipment</a>
                <a href="my_bookings.php" class="btn btn-ghost-light"><?= icon('calendar', 16) ?> My bookings</a>
            <?php else: ?>
                <?php if ($owner['verification_status'] === 'verified'): ?>
                    <a href="equipment_form.php" class="btn btn-light"><?= icon('plus', 16) ?> Add equipment</a>
                <?php endif; ?>
                <a href="owner_bookings.php" class="btn btn-ghost-light"><?= icon('list', 16) ?> Requests</a>
            <?php endif; ?>
        </div>
    </div>

    <?php $flash = flash_get(); ?>
    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
            <ul><?php foreach ($flash['messages'] as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

<?php if ($role === 'customer'): ?>

    <!-- ===== CUSTOMER STATS ===== -->
    <div class="stat-grid">
        <a href="my_bookings.php" class="stat-card">
            <span class="stat-icon"><?= icon('list', 18) ?></span>
            <span>Total bookings</span><strong><?= array_sum(array_map('intval', $counts)) ?></strong>
        </a>
        <div class="stat-card tone-amber">
            <span class="stat-icon"><?= icon('clock', 18) ?></span>
            <span>Waiting for owner</span><strong><?= $c('pending') ?></strong>
        </div>
        <div class="stat-card">
            <span class="stat-icon"><?= icon('calendar', 18) ?></span>
            <span>Upcoming</span><strong><?= $upcoming ?></strong>
        </div>
        <div class="stat-card tone-violet">
            <span class="stat-icon"><?= icon('package', 18) ?></span>
            <span>With you now</span><strong><?= $c('active') ?></strong>
        </div>
        <div class="stat-card tone-green">
            <span class="stat-icon"><?= icon('check-circle', 18) ?></span>
            <span>Completed</span><strong><?= $c('completed') ?></strong>
        </div>
        <div class="stat-card">
            <span class="stat-icon"><?= icon('wallet', 18) ?></span>
            <span>Total spent</span><strong><?= money($spent) ?></strong>
        </div>
    </div>

    <div class="dash-grid">
        <div class="panel">
            <div class="panel-head">
                <h2>Recent bookings</h2>
                <a href="my_bookings.php" class="link">View all</a>
            </div>
            <?php if (!$recent): ?>
                <div class="panel-empty">
                    <p>You have not booked anything yet.</p>
                    <a href="browse.php" class="btn btn-primary btn-sm">Find equipment</a>
                </div>
            <?php else: ?>
                <ul class="item-list">
                    <?php foreach ($recent as $r): ?>
                        <li>
                            <span class="item-icon"><?= icon(category_icon($r['category']), 18) ?></span>
                            <div class="item-main">
                                <a href="equipment.php?id=<?= (int)$r['equipment_id'] ?>"><strong><?= e($r['title']) ?></strong></a>
                                <span class="muted">#<?= (int)$r['id'] ?> · <?= e(date('d M', strtotime($r['start_date']))) ?> – <?= e(date('d M Y', strtotime($r['end_date']))) ?></span>
                            </div>
                            <div class="item-end">
                                <span class="bstatus bs-<?= e($r['status']) ?>"><?= e($r['status']) ?></span>
                                <span class="muted"><?= money($r['total_amount']) ?></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="dash-side">
            <?php if ($toReview): ?>
                <div class="panel">
                    <div class="panel-head"><h2>Rate your rentals</h2></div>
                    <ul class="item-list compact">
                        <?php foreach ($toReview as $t): ?>
                            <li>
                                <span class="item-icon amber"><?= icon('star', 16) ?></span>
                                <div class="item-main"><strong><?= e($t['title']) ?></strong><span class="muted">Booking #<?= (int)$t['id'] ?></span></div>
                                <a href="review.php?id=<?= (int)$t['id'] ?>" class="btn btn-outline btn-sm">Review</a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <?php require "../templates/dash_notes.php"; ?>
        </div>
    </div>

<?php else: ?>

    <!-- ===== OWNER ===== -->
    <?php if ($owner['verification_status'] !== 'verified'): ?>
        <div class="alert <?= $owner['verification_status'] === 'rejected' ? 'alert-error' : 'alert-warning' ?>">
            <?php if ($owner['verification_status'] === 'rejected'): ?>
                <strong>Your owner account was not approved.</strong>
                <?php if ($owner['rejection_reason']): ?> Reason: <?= e($owner['rejection_reason']) ?>.<?php endif; ?>
                Please update your profile and contact support.
            <?php else: ?>
                <strong>Your account is waiting for verification.</strong>
                An admin will check your CNIC soon. You can add equipment after approval.
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="stat-grid">
        <a href="my_equipment.php" class="stat-card">
            <span class="stat-icon"><?= icon('package', 18) ?></span>
            <span>Active listings</span><strong><?= (int)$listings['total'] ?></strong>
            <small class="muted"><?= (int)$listings['available'] ?> available · <?= (int)$listings['rented'] ?> rented</small>
        </a>
        <a href="owner_bookings.php?status=pending" class="stat-card tone-amber">
            <span class="stat-icon"><?= icon('clock', 18) ?></span>
            <span>Pending requests</span><strong><?= $c('pending') ?></strong>
        </a>
        <a href="owner_bookings.php?status=active" class="stat-card tone-violet">
            <span class="stat-icon"><?= icon('truck', 18) ?></span>
            <span>Active rentals</span><strong><?= $c('active') ?></strong>
        </a>
        <a href="owner_bookings.php?status=completed" class="stat-card tone-green">
            <span class="stat-icon"><?= icon('check-circle', 18) ?></span>
            <span>Completed rentals</span><strong><?= $c('completed') ?></strong>
        </a>
        <a href="earnings.php" class="stat-card">
            <span class="stat-icon"><?= icon('trending-up', 18) ?></span>
            <span>Total earnings</span><strong><?= money($earned) ?></strong>
        </a>
    </div>

    <div class="dash-grid">
        <div class="dash-main">
            <div class="panel">
                <div class="panel-head">
                    <h2>Requests waiting for you</h2>
                    <a href="owner_bookings.php?status=pending" class="link">Open requests</a>
                </div>
                <?php if (!$pendingList): ?>
                    <div class="panel-empty"><p>No pending requests right now.</p></div>
                <?php else: ?>
                    <ul class="item-list">
                        <?php foreach ($pendingList as $p): ?>
                            <li>
                                <span class="item-icon amber"><?= icon('clock', 18) ?></span>
                                <div class="item-main">
                                    <strong><?= e($p['title']) ?></strong>
                                    <span class="muted"><?= e($p['customer']) ?> · <?= e(date('d M', strtotime($p['start_date']))) ?> – <?= e(date('d M', strtotime($p['end_date']))) ?></span>
                                </div>
                                <div class="item-end">
                                    <strong><?= money($p['total_amount']) ?></strong>
                                    <a href="owner_bookings.php?status=pending" class="btn btn-primary btn-sm">Review</a>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="panel">
                <div class="panel-head">
                    <h2>Equipment performance</h2>
                    <a href="earnings.php" class="link">Full earnings</a>
                </div>
                <?php if (!$performance): ?>
                    <div class="panel-empty"><p>Add your first equipment to see its performance here.</p></div>
                <?php else: ?>
                    <?php $maxEarned = max(1, max(array_column($performance, 'earned'))); ?>
                    <ul class="perf-list">
                        <?php foreach ($performance as $pf): ?>
                            <li>
                                <div class="perf-top">
                                    <span><?= e($pf['title']) ?> <span class="muted">· <?= (int)$pf['rentals'] ?> rental<?= (int)$pf['rentals'] === 1 ? '' : 's' ?></span></span>
                                    <strong><?= money($pf['earned']) ?></strong>
                                </div>
                                <div class="perf-bar"><span style="width: <?= round($pf['earned'] / $maxEarned * 100) ?>%"></span></div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <div class="dash-side">
            <div class="panel">
                <div class="panel-head"><h2>Due today</h2></div>
                <?php if (!$dueList): ?>
                    <div class="panel-empty"><p>No pickups or returns due.</p></div>
                <?php else: ?>
                    <ul class="item-list compact">
                        <?php foreach ($dueList as $d): ?>
                            <li>
                                <span class="item-icon <?= $d['status'] === 'active' ? 'violet' : '' ?>"><?= icon($d['status'] === 'active' ? 'rotate' : 'truck', 16) ?></span>
                                <div class="item-main">
                                    <strong><?= e($d['title']) ?></strong>
                                    <span class="muted"><?= $d['status'] === 'active' ? 'Return due' : 'Pickup' ?> · <?= e($d['customer']) ?></span>
                                </div>
                                <?php if ($d['status'] === 'active'): ?>
                                    <a href="return.php?id=<?= (int)$d['id'] ?>" class="btn btn-outline btn-sm">Return</a>
                                <?php else: ?>
                                    <a href="owner_bookings.php?status=confirmed" class="btn btn-outline btn-sm">Pickup</a>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
            <?php require "../templates/dash_notes.php"; ?>
        </div>
    </div>

<?php endif; ?>
</section>

<?php require "../templates/footer.php"; ?>
