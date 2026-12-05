<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login(['admin']);

$pageTitle = "Admin Dashboard";

// ---------- Numbers for the stat cards (COUNT / SUM aggregates) ----------
$usersByRole = array_column(
    $pdo->query("SELECT role, COUNT(*) AS total FROM users GROUP BY role")->fetchAll(),
    'total', 'role'
);
$pendingOwners = (int)$pdo->query("SELECT COUNT(*) FROM owner_profiles WHERE verification_status = 'pending'")->fetchColumn();
$suspended     = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status = 'suspended'")->fetchColumn();
$activeListings = (int)$pdo->query("SELECT COUNT(*) FROM equipment WHERE is_active = 1")->fetchColumn();
$inMaintenance  = (int)$pdo->query("SELECT COUNT(*) FROM equipment WHERE condition_status = 'under_maintenance'")->fetchColumn();

$bookingsByStatus = array_column(
    $pdo->query("SELECT status, COUNT(*) AS total FROM bookings GROUP BY status")->fetchAll(),
    'total', 'status'
);

// Platform money: everything owners earned (rental + late fees + damage)
$revenue = (float)$pdo->query("
    SELECT COALESCE(SUM(amount), 0) FROM booking_payments
    WHERE status = 'completed' AND payment_type IN ('rental', 'late_fee', 'damage')
")->fetchColumn();

// Deposits currently held: deposits paid for bookings that are still active
$depositsHeld = (float)$pdo->query("
    SELECT COALESCE(SUM(p.amount), 0)
    FROM booking_payments p
    JOIN bookings b ON b.id = p.booking_id
    WHERE p.payment_type = 'deposit' AND p.status = 'completed' AND b.status = 'active'
")->fetchColumn();

// Top 5 equipment by number of bookings (JOIN + GROUP BY + ORDER BY + LIMIT)
$top = $pdo->query("
    SELECT e.title, COUNT(b.id) AS total
    FROM equipment e
    JOIN bookings b ON b.equipment_id = e.id
    GROUP BY e.id, e.title
    ORDER BY total DESC, e.title
    LIMIT 5
")->fetchAll();

// Latest 8 bookings
$recent = $pdo->query("
    SELECT b.id, b.status, b.start_date, b.end_date, b.total_amount,
           e.title, u.name AS customer
    FROM bookings b
    JOIN equipment e ON e.id = b.equipment_id
    JOIN users u     ON u.id = b.customer_id
    ORDER BY b.created_at DESC, b.id DESC
    LIMIT 8
")->fetchAll();

// Latest platform activity from the audit log (who did what)
$activity = $pdo->query("
    SELECT l.action, l.entity, l.entity_id, l.created_at, u.name AS user_name
    FROM audit_logs l
    LEFT JOIN users u ON u.id = l.user_id
    ORDER BY l.created_at DESC, l.id DESC
    LIMIT 6
")->fetchAll();

$totalBookings = array_sum(array_map('intval', $bookingsByStatus));
$maxStatus     = max(1, max(array_map('intval', $bookingsByStatus ?: [0])));
$hour          = (int)date('G');
$greeting      = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');

require "../templates/header.php";
?>

<section class="container section">

    <div class="welcome">
        <div>
            <span class="role-pill">Administrator</span>
            <h1><?= e($greeting) ?>, <?= e(explode(' ', trim($_SESSION['user_name']))[0]) ?></h1>
            <p>Here is an overview of everything happening on EquipRent today.</p>
        </div>
        <div class="welcome-actions">
            <a href="admin_owners.php" class="btn btn-light"><?= icon('shield', 16) ?> Verify owners</a>
            <a href="admin_logs.php" class="btn btn-ghost-light"><?= icon('activity', 16) ?> Audit log</a>
        </div>
    </div>

    <?php require "../templates/admin_nav.php"; ?>

    <?php if ($pendingOwners > 0): ?>
        <div class="alert alert-warning">
            <strong><?= $pendingOwners ?> owner<?= $pendingOwners === 1 ? ' is' : 's are' ?> waiting for verification.</strong>
            <a href="admin_owners.php">Review now</a>
        </div>
    <?php endif; ?>

    <div class="stat-grid">
        <a href="admin_users.php?role=customer" class="stat-card">
            <span class="stat-icon"><?= icon('users', 18) ?></span>
            <span>Customers</span><strong><?= (int)($usersByRole['customer'] ?? 0) ?></strong>
        </a>
        <a href="admin_users.php?role=owner" class="stat-card tone-violet">
            <span class="stat-icon"><?= icon('store', 18) ?></span>
            <span>Owners</span><strong><?= (int)($usersByRole['owner'] ?? 0) ?></strong>
        </a>
        <a href="admin_owners.php" class="stat-card tone-amber">
            <span class="stat-icon"><?= icon('shield', 18) ?></span>
            <span>Pending verifications</span><strong><?= $pendingOwners ?></strong>
        </a>
        <a href="admin_users.php" class="stat-card tone-red">
            <span class="stat-icon"><?= icon('lock', 18) ?></span>
            <span>Suspended users</span><strong><?= $suspended ?></strong>
        </a>
        <a href="browse.php" class="stat-card">
            <span class="stat-icon"><?= icon('package', 18) ?></span>
            <span>Active listings</span><strong><?= $activeListings ?></strong>
            <small class="muted"><?= $inMaintenance ?> under maintenance</small>
        </a>
        <a href="admin_bookings.php" class="stat-card">
            <span class="stat-icon"><?= icon('calendar', 18) ?></span>
            <span>Total bookings</span><strong><?= $totalBookings ?></strong>
        </a>
        <a href="admin_bookings.php" class="stat-card tone-green">
            <span class="stat-icon"><?= icon('trending-up', 18) ?></span>
            <span>Total revenue</span><strong><?= money($revenue) ?></strong>
            <small class="muted">Rental + late fees + damage</small>
        </a>
        <div class="stat-card tone-violet">
            <span class="stat-icon"><?= icon('wallet', 18) ?></span>
            <span>Deposits held</span><strong><?= money($depositsHeld) ?></strong>
            <small class="muted">For active rentals</small>
        </div>
    </div>

    <div class="dash-grid">
        <div class="dash-main">
            <!-- Bar chart drawn with CSS widths - real counts from the bookings table -->
            <div class="panel">
                <div class="panel-head">
                    <h2>Bookings by status</h2>
                    <a href="admin_bookings.php" class="link">All bookings</a>
                </div>
                <ul class="status-chart">
                    <?php foreach (['pending', 'confirmed', 'active', 'completed', 'rejected', 'cancelled', 'expired'] as $st): ?>
                        <?php $n = (int)($bookingsByStatus[$st] ?? 0); ?>
                        <li>
                            <a href="admin_bookings.php?status=<?= $st ?>" class="bstatus bs-<?= $st ?>"><?= ucfirst($st) ?></a>
                            <span class="chart-track"><span class="chart-bar bar-<?= $st ?>" style="width: <?= round($n / $maxStatus * 100) ?>%"></span></span>
                            <strong><?= $n ?></strong>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="panel">
                <div class="panel-head">
                    <h2>Latest bookings</h2>
                    <a href="admin_bookings.php" class="link">View all</a>
                </div>
                <div class="table-wrap flat">
                    <table class="data-table">
                        <thead><tr><th>#</th><th>Equipment</th><th>Customer</th><th>Total</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php foreach ($recent as $r): ?>
                                <tr>
                                    <td><a class="link" href="admin_bookings.php?id=<?= (int)$r['id'] ?>">#<?= (int)$r['id'] ?></a></td>
                                    <td><?= e($r['title']) ?></td>
                                    <td><?= e($r['customer']) ?></td>
                                    <td><?= money($r['total_amount']) ?></td>
                                    <td><span class="bstatus bs-<?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="dash-side">
            <div class="panel">
                <div class="panel-head"><h2>Most booked equipment</h2></div>
                <?php if (!$top): ?>
                    <div class="panel-empty"><p>No bookings yet.</p></div>
                <?php else: ?>
                    <?php $maxTop = max(1, (int)$top[0]['total']); ?>
                    <ul class="perf-list">
                        <?php foreach ($top as $t): ?>
                            <li>
                                <div class="perf-top"><span><?= e($t['title']) ?></span><strong><?= (int)$t['total'] ?></strong></div>
                                <div class="perf-bar"><span style="width: <?= round($t['total'] / $maxTop * 100) ?>%"></span></div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="panel">
                <div class="panel-head">
                    <h2>Recent activity</h2>
                    <a href="admin_logs.php" class="link">Audit log</a>
                </div>
                <ul class="item-list compact">
                    <?php foreach ($activity as $a): ?>
                        <li>
                            <span class="item-icon"><?= icon('activity', 16) ?></span>
                            <div class="item-main">
                                <strong><?= e(ucfirst(str_replace('_', ' ', $a['action']))) ?></strong>
                                <span class="muted"><?= e($a['user_name'] ?? 'System') ?> · <?= e($a['entity']) ?><?= $a['entity_id'] ? ' #' . (int)$a['entity_id'] : '' ?> · <?= e(date('d M, h:i A', strtotime($a['created_at']))) ?></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
</section>

<?php require "../templates/footer.php"; ?>
