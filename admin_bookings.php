<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login(['admin']);

$statuses = ['pending', 'confirmed', 'active', 'completed', 'rejected', 'cancelled', 'expired'];

// ---------- Filters (GET) ----------
$status = in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : '';
$q      = mb_substr(trim($_GET['q'] ?? ''), 0, 100);
$viewId = (int)($_GET['id'] ?? 0);     // ?id=5 shows the payments of booking #5

$where  = [];
$params = [];
if ($status !== '') {
    $where[]  = "b.status = ?";
    $params[] = $status;
}
if ($q !== '') {
    $where[] = "(e.title LIKE ? OR cu.name LIKE ? OR ow.name LIKE ? OR b.id = ?)";
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($params, $like, $like, $like, (int)$q);
}
$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

// One booking -> its equipment, customer (users) and owner (users again, different alias)
$stmt = $pdo->prepare("
    SELECT b.id, b.start_date, b.end_date, b.total_days, b.total_amount, b.status,
           e.title, cu.name AS customer, ow.name AS owner
    FROM bookings b
    JOIN equipment e ON e.id  = b.equipment_id
    JOIN users cu    ON cu.id = b.customer_id
    JOIN users ow    ON ow.id = e.owner_id
    $whereSql
    ORDER BY b.created_at DESC, b.id DESC
    LIMIT 200
");
$stmt->execute($params);
$bookings = $stmt->fetchAll();

// ---------- Payment summary (only completed payments count) ----------
$sum = $pdo->query("
    SELECT payment_type, COUNT(*) AS n, SUM(amount) AS total
    FROM booking_payments
    WHERE status = 'completed'
    GROUP BY payment_type
")->fetchAll(PDO::FETCH_UNIQUE);    // key = payment_type

// ---------- Payments of one booking ----------
$payments = [];
if ($viewId > 0) {
    $stmt = $pdo->prepare("
        SELECT p.*, u.name AS recorded_name
        FROM booking_payments p
        LEFT JOIN users u ON u.id = p.recorded_by
        WHERE p.booking_id = ?
        ORDER BY p.id
    ");
    $stmt->execute([$viewId]);
    $payments = $stmt->fetchAll();
}

$keep = fn($extra) => 'admin_bookings.php?' . http_build_query(array_filter(['status' => $status, 'q' => $q] + $extra));

$pageTitle = "All Bookings";
require "../templates/header.php";
?>

<section class="container section">
    <?php require "../templates/admin_nav.php"; ?>
    <div class="page-head">
        <div>
            <h1>Bookings &amp; payments</h1>
            <p class="muted">Every booking on the platform with its payment history.</p>
        </div>
    </div>

    <!-- Payment summary cards -->
    <div class="stat-grid">
        <?php foreach (['rental' => 'Rental collected', 'deposit' => 'Deposits taken', 'late_fee' => 'Late fees',
                        'damage' => 'Damage charges', 'refund' => 'Refunds given'] as $type => $label): ?>
            <div class="stat-card">
                <span class="muted"><?= $label ?></span>
                <strong><?= money($sum[$type]['total'] ?? 0) ?></strong>
                <span class="muted"><?= (int)($sum[$type]['n'] ?? 0) ?> payment(s)</span>
            </div>
        <?php endforeach; ?>
    </div>

    <form method="GET" action="admin_bookings.php" class="filter-bar" style="margin-top:20px;">
        <label>Search
            <input type="text" name="q" value="<?= e($q) ?>" placeholder="Booking #, equipment, customer, owner">
        </label>
        <label>Status
            <select name="status">
                <option value="">All statuses</option>
                <?php foreach ($statuses as $s): ?>
                    <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Apply</button>
            <a href="admin_bookings.php" class="btn btn-outline">Clear</a>
        </div>
    </form>

    <?php if ($viewId > 0): ?>
        <h2 style="margin-top:24px;">Payments of booking #<?= $viewId ?></h2>
        <?php if (!$payments): ?>
            <p class="muted">No payments recorded for this booking yet.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Type</th><th>Amount</th><th>Method</th><th>Status</th><th>Recorded by</th><th>Paid at</th></tr></thead>
                    <tbody>
                        <?php foreach ($payments as $p): ?>
                            <tr>
                                <td><?= e(ucwords(str_replace('_', ' ', $p['payment_type']))) ?></td>
                                <td class="<?= $p['payment_type'] === 'refund' ? 'amount-out' : '' ?>">
                                    <?= $p['payment_type'] === 'refund' ? '− ' : '' ?><?= money($p['amount']) ?>
                                </td>
                                <td><?= e(ucwords(str_replace('_', ' ', $p['payment_method']))) ?></td>
                                <td><span class="bstatus bs-<?= $p['status'] === 'completed' ? 'completed' : 'pending' ?>"><?= e($p['status']) ?></span></td>
                                <td><?= e($p['recorded_name'] ?? '-') ?></td>
                                <td><?= $p['paid_at'] ? e(date('d M Y, h:i A', strtotime($p['paid_at']))) : '-' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <p><a class="link" href="<?= e($keep([])) ?>">&laquo; Close payments</a></p>
    <?php endif; ?>

    <p class="muted" style="margin-top:16px;"><?= count($bookings) ?> booking(s)</p>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr><th>#</th><th>Equipment</th><th>Customer</th><th>Owner</th><th>Dates</th><th>Total</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
                <?php foreach ($bookings as $b): ?>
                    <tr>
                        <td><?= (int)$b['id'] ?></td>
                        <td><?= e($b['title']) ?></td>
                        <td><?= e($b['customer']) ?></td>
                        <td><?= e($b['owner']) ?></td>
                        <td><?= e(date('d M', strtotime($b['start_date']))) ?> – <?= e(date('d M Y', strtotime($b['end_date']))) ?>
                            <span class="muted">(<?= (int)$b['total_days'] ?>d)</span></td>
                        <td><?= money($b['total_amount']) ?></td>
                        <td><span class="bstatus bs-<?= e($b['status']) ?>"><?= e(ucfirst($b['status'])) ?></span></td>
                        <td><a class="btn btn-outline btn-sm" href="<?= e($keep(['id' => $b['id']])) ?>">Payments</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require "../templates/footer.php"; ?>
