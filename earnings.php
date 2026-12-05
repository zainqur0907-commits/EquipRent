<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login(['owner']);

$pageTitle = "Earnings";
$ownerId   = (int)$_SESSION['user_id'];

// 1) Totals per payment type (SUM + GROUP BY), completed payments only
$stmt = $pdo->prepare("
    SELECT p.payment_type, SUM(p.amount) AS total
    FROM booking_payments p
    JOIN bookings b  ON b.id = p.booking_id
    JOIN equipment e ON e.id = b.equipment_id
    WHERE e.owner_id = ? AND p.status = 'completed'
    GROUP BY p.payment_type
");
$stmt->execute([$ownerId]);
$totals = array_column($stmt->fetchAll(), 'total', 'payment_type');

$rental   = (float)($totals['rental'] ?? 0);
$lateFees = (float)($totals['late_fee'] ?? 0);
$damage   = (float)($totals['damage'] ?? 0);
$deposits = (float)($totals['deposit'] ?? 0);
$refunds  = (float)($totals['refund'] ?? 0);
$earned   = $rental + $lateFees + $damage;   // the owner's real income

// 2) Earnings per equipment (LEFT JOIN so items with no rentals still show)
$stmt = $pdo->prepare("
    SELECT e.id, e.title,
           COUNT(DISTINCT b.id) AS rentals,
           COALESCE(SUM(CASE WHEN p.payment_type IN ('rental', 'late_fee', 'damage')
                             AND p.status = 'completed' THEN p.amount END), 0) AS earned
    FROM equipment e
    LEFT JOIN bookings b         ON b.equipment_id = e.id AND b.status IN ('active', 'completed')
    LEFT JOIN booking_payments p ON p.booking_id = b.id
    WHERE e.owner_id = ?
    GROUP BY e.id, e.title
    ORDER BY earned DESC, e.title
");
$stmt->execute([$ownerId]);
$perItem = $stmt->fetchAll();

// 3) Latest 25 transactions
$stmt = $pdo->prepare("
    SELECT p.id, p.booking_id, p.payment_type, p.amount, p.payment_method, p.status, p.paid_at,
           e.title
    FROM booking_payments p
    JOIN bookings b  ON b.id = p.booking_id
    JOIN equipment e ON e.id = b.equipment_id
    WHERE e.owner_id = ?
    ORDER BY COALESCE(p.paid_at, p.created_at) DESC, p.id DESC
    LIMIT 25
");
$stmt->execute([$ownerId]);
$history = $stmt->fetchAll();

$typeLabels = [
    'rental' => 'Rental', 'deposit' => 'Deposit', 'late_fee' => 'Late fee',
    'damage' => 'Damage charge', 'refund' => 'Refund (paid out)',
];

require "../templates/header.php";
?>

<section class="container section">
    <div class="page-head">
        <div>
            <h1>Earnings</h1>
            <p class="muted">Income = rental + late fees + damage. Deposits are held and refunded, so they are not income.</p>
        </div>
    </div>

    <div class="stat-grid">
        <div class="stat-card tone-green"><span class="stat-icon"><?= icon('trending-up', 18) ?></span><span>Total earned</span><strong><?= money($earned) ?></strong></div>
        <div class="stat-card"><span class="stat-icon"><?= icon('wallet', 18) ?></span><span>Rental income</span><strong><?= money($rental) ?></strong></div>
        <div class="stat-card tone-amber"><span class="stat-icon"><?= icon('clock', 18) ?></span><span>Late fees</span><strong><?= money($lateFees) ?></strong></div>
        <div class="stat-card tone-red"><span class="stat-icon"><?= icon('alert', 18) ?></span><span>Damage charges</span><strong><?= money($damage) ?></strong></div>
        <div class="stat-card tone-violet"><span class="stat-icon"><?= icon('shield', 18) ?></span><span>Deposits received</span><strong><?= money($deposits) ?></strong></div>
        <div class="stat-card"><span class="stat-icon"><?= icon('rotate', 18) ?></span><span>Refunds paid</span><strong><?= money($refunds) ?></strong></div>
    </div>
    <p class="muted">Total earned = rental + late fees + damage charges. Deposits are the customer's money and are returned minus charges.</p>

    <h2 class="sub-title">By equipment</h2>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Equipment</th><th>Rentals</th><th>Earned</th></tr></thead>
            <tbody>
                <?php foreach ($perItem as $row): ?>
                    <tr>
                        <td><?= e($row['title']) ?></td>
                        <td><?= (int)$row['rentals'] ?></td>
                        <td><?= money($row['earned']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <h2 class="sub-title">Transaction history</h2>
    <?php if (!$history): ?>
        <div class="empty-box"><p>No transactions yet.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Date</th><th>Booking</th><th>Equipment</th><th>Type</th><th>Method</th><th>Amount</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($history as $p): ?>
                        <tr>
                            <td><?= $p['paid_at'] ? e(date('d M Y', strtotime($p['paid_at']))) : '-' ?></td>
                            <td>#<?= (int)$p['booking_id'] ?></td>
                            <td><?= e($p['title']) ?></td>
                            <td><?= e($typeLabels[$p['payment_type']] ?? $p['payment_type']) ?></td>
                            <td><?= e(ucwords(str_replace('_', ' ', $p['payment_method']))) ?></td>
                            <td class="<?= $p['payment_type'] === 'refund' ? 'amount-out' : '' ?>">
                                <?= $p['payment_type'] === 'refund' ? '− ' : '' ?><?= money($p['amount']) ?>
                            </td>
                            <td><span class="bstatus bs-<?= $p['status'] === 'completed' ? 'completed' : 'pending' ?>"><?= e($p['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require "../templates/footer.php"; ?>
