<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login(['owner']);

$ownerId = (int)$_SESSION['user_id'];
$today   = date('Y-m-d');
$id      = filter_var($_GET['id'] ?? $_POST['booking_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

// Load the ACTIVE booking of THIS owner
$stmt = $pdo->prepare("
    SELECT b.id, b.equipment_id, b.customer_id, b.start_date, b.end_date, b.total_days,
           b.security_deposit, b.late_fee_per_day,
           e.title, u.name AS customer_name
    FROM bookings b
    JOIN equipment e ON e.id = b.equipment_id
    JOIN users u     ON u.id = b.customer_id
    WHERE b.id = ? AND e.owner_id = ? AND b.status = 'active'
");
$stmt->execute([$id ?: 0, $ownerId]);
$b = $stmt->fetch();

if (!$b) {
    flash_set('error', "Only an active booking can be returned.");
    header("Location: owner_bookings.php?status=active");
    exit;
}

$errors     = [];
$conditions = ['good' => 'Good', 'minor_damage' => 'Minor damage', 'major_damage' => 'Major damage'];
$methods    = ['cash' => 'Cash', 'bank_transfer' => 'Bank transfer', 'jazzcash' => 'JazzCash', 'easypaisa' => 'Easypaisa'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $actualRaw = $_POST['actual_return_date'] ?? '';
    $condition = $_POST['return_condition'] ?? '';
    $damageRaw = trim($_POST['damage_charge'] ?? '0');
    $notes     = mb_substr(trim($_POST['damage_notes'] ?? ''), 0, 255);
    $method    = $_POST['payment_method'] ?? 'cash';

    // ---------- Validate ----------
    if (!csrf_check()) {
        $errors[] = "Form expired. Please try again.";
    }

    $actual = DateTime::createFromFormat('!Y-m-d', $actualRaw);
    if (!$actual || $actual->format('Y-m-d') !== $actualRaw) {
        $errors[] = "Please choose a valid return date.";
    } elseif ($actualRaw < $b['start_date'] || $actualRaw > $today) {
        $errors[] = "The return date must be between the start date and today.";
    }

    if (!array_key_exists($condition, $conditions)) {
        $errors[] = "Please choose the return condition.";
    }
    if (!is_numeric($damageRaw) || $damageRaw < 0) {
        $errors[] = "Damage charge must be 0 or more.";
    }
    $damage = round((float)$damageRaw, 2);

    if ($condition === 'good' && $damage > 0) {
        $errors[] = "Condition is Good, so the damage charge must be 0.";
    }
    if ($condition !== 'good' && $damage == 0) {
        $errors[] = "Please enter a damage charge for damaged equipment.";
    }
    if (!array_key_exists($method, $methods)) {
        $method = 'cash';
    }

    if (empty($errors)) {
        // ---------- Calculate (Rule 7) ----------
        $expected = new DateTime($b['end_date']);
        $lateDays = ($actual > $expected) ? $expected->diff($actual)->days : 0;
        $lateFee  = round($lateDays * (float)$b['late_fee_per_day'], 2);
        $deposit  = (float)$b['security_deposit'];

        $refund   = max(0, round($deposit - $damage - $lateFee, 2));
        $extraDue = max(0, round($damage + $lateFee - $deposit, 2));
        $refundStatus = $refund > 0 ? 'refunded' : 'not_applicable';

        $fmt = fn($n) => number_format($n, 2, '.', '');

        try {
            $pdo->beginTransaction();

            // Lock and re-check: still active? (someone may have returned it already)
            $stmt = $pdo->prepare("SELECT status FROM bookings WHERE id = ? FOR UPDATE");
            $stmt->execute([$b['id']]);
            if ($stmt->fetchColumn() !== 'active') {
                throw new RuntimeException("This booking was already returned.");
            }

            // 1) The return record
            $stmt = $pdo->prepare("
                INSERT INTO `returns`
                    (booking_id, expected_return_date, actual_return_date, late_days, late_fee,
                     return_condition, damage_charge, damage_notes, refund_amount, extra_due,
                     refund_status, recorded_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $b['id'], $b['end_date'], $actualRaw, $lateDays, $fmt($lateFee),
                $condition, $fmt($damage), $notes !== '' ? $notes : null,
                $fmt($refund), $fmt($extraDue), $refundStatus, $ownerId,
            ]);

            // 2) Payment history: late fee, damage, refund (only the ones that apply)
            $pay = $pdo->prepare("
                INSERT INTO booking_payments (booking_id, payment_type, amount, payment_method, status, recorded_by, paid_at)
                VALUES (?, ?, ?, ?, 'completed', ?, NOW())
            ");
            foreach (['late_fee' => $lateFee, 'damage' => $damage, 'refund' => $refund] as $type => $amount) {
                if ($amount > 0) {
                    $pay->execute([$b['id'], $type, $fmt($amount), $method, $ownerId]);
                }
            }

            // 3) Booking is completed
            $pdo->prepare("UPDATE bookings SET status = 'completed', completed_at = NOW() WHERE id = ?")
                ->execute([$b['id']]);

            // 4) Equipment status: major damage -> maintenance, otherwise available again
            if ($condition === 'major_damage') {
                $pdo->prepare("UPDATE equipment SET condition_status = 'under_maintenance' WHERE id = ?")
                    ->execute([$b['equipment_id']]);
                $stmt = $pdo->prepare("
                    INSERT INTO maintenance (equipment_id, related_booking_id, reported_by, issue_description, status, start_date)
                    VALUES (?, ?, ?, ?, 'scheduled', ?)
                ");
                $stmt->execute([$b['equipment_id'], $b['id'], $ownerId,
                    $notes !== '' ? $notes : "Major damage found at return of booking #{$b['id']}.", $today]);
            } else {
                $pdo->prepare("UPDATE equipment SET condition_status = 'available' WHERE id = ?")
                    ->execute([$b['equipment_id']]);
            }

            // 5) Tell the customer
            $msg = "Booking #{$b['id']} returned. ";
            $msg .= $extraDue > 0
                ? "You owe an extra " . money($extraDue) . "."
                : "Deposit refund: " . money($refund) . ".";
            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, type, title, message, link)
                VALUES (?, 'return', 'Return recorded', ?, 'my_bookings.php')
            ");
            $stmt->execute([$b['customer_id'], $msg]);

            // 6) Audit log
            $stmt = $pdo->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, old_value, new_value, ip_address)
                VALUES (?, 'record_return', 'bookings', ?, 'active', 'completed', ?)
            ");
            $stmt->execute([$ownerId, $b['id'], $_SERVER['REMOTE_ADDR'] ?? null]);

            $pdo->commit();

            flash_set('success', [
                "Return recorded for booking #{$b['id']}.",
                "Late days: {$lateDays} · Late fee: " . money($lateFee) . " · Damage: " . money($damage),
                $extraDue > 0 ? "Customer owes extra: " . money($extraDue) : "Refund to customer: " . money($refund),
            ]);
            header("Location: owner_bookings.php?status=completed");
            exit;

        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $errors[] = $e->getMessage();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $errors[] = "Something went wrong. Nothing was saved.";
        }
    }
}

$pageTitle = "Record Return";
require "../templates/header.php";
?>

<section class="container section">
    <div class="auth-card">
        <h1>Record return</h1>
        <p class="muted">
            Booking #<?= (int)$b['id'] ?> · <?= e($b['title']) ?> · <?= e($b['customer_name']) ?><br>
            Expected back: <strong><?= e(date('d M Y', strtotime($b['end_date']))) ?></strong>
        </p>

        <?php if ($errors): ?>
            <div class="alert alert-error">
                <ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="return.php" class="form" id="returnForm">
            <?= csrf_field() ?>
            <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">

            <div class="form-row">
                <label>Actual return date
                    <input type="date" name="actual_return_date" id="actualDate"
                           value="<?= e($_POST['actual_return_date'] ?? $today) ?>"
                           min="<?= e($b['start_date']) ?>" max="<?= e($today) ?>" required>
                </label>
                <label>Condition
                    <select name="return_condition" id="condition">
                        <?php foreach ($conditions as $value => $text): ?>
                            <option value="<?= e($value) ?>" <?= ($_POST['return_condition'] ?? 'good') === $value ? 'selected' : '' ?>><?= e($text) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="form-row">
                <label>Damage charge (Rs.)
                    <input type="number" name="damage_charge" id="damage" min="0" step="100"
                           value="<?= e($_POST['damage_charge'] ?? '0') ?>">
                </label>
                <label>Payment method
                    <select name="payment_method">
                        <?php foreach ($methods as $value => $text): ?>
                            <option value="<?= e($value) ?>"><?= e($text) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <label>Damage notes (optional)
                <input type="text" name="damage_notes" maxlength="255" value="<?= e($_POST['damage_notes'] ?? '') ?>">
            </label>

            <div class="cost-box" id="calc"
                 data-end="<?= e($b['end_date']) ?>"
                 data-deposit="<?= e($b['security_deposit']) ?>"
                 data-late="<?= e($b['late_fee_per_day']) ?>">
                <ul class="price-list">
                    <li><span>Late days</span><strong id="cLateDays">0</strong></li>
                    <li><span>Late fee</span><strong id="cLateFee">Rs. 0</strong></li>
                    <li><span>Deposit held</span><strong><?= money($b['security_deposit']) ?></strong></li>
                    <li class="total-row"><span id="cResultLabel">Refund to customer</span><strong id="cResult"></strong></li>
                </ul>
            </div>

            <button type="submit" class="btn btn-primary btn-block"
                    onclick="return confirm('Save this return? It cannot be changed later.');">Save return</button>
            <a href="owner_bookings.php?status=active" class="link center">Back</a>
        </form>
    </div>
</section>

<script>
// Live preview of the same formulas PHP uses (PHP recalculates on save)
(function () {
    const box     = document.getElementById('calc');
    const endDate = box.dataset.end;
    const deposit = parseFloat(box.dataset.deposit);
    const perDay  = parseFloat(box.dataset.late);
    const dateEl  = document.getElementById('actualDate');
    const dmgEl   = document.getElementById('damage');

    const money = n => 'Rs. ' + Math.round(n).toLocaleString('en-US');
    const toUTC = s => { const p = s.split('-').map(Number); return Date.UTC(p[0], p[1] - 1, p[2]); };

    function update() {
        const lateDays = dateEl.value ? Math.max(0, Math.round((toUTC(dateEl.value) - toUTC(endDate)) / 86400000)) : 0;
        const lateFee  = lateDays * perDay;
        const damage   = parseFloat(dmgEl.value) || 0;
        const refund   = Math.max(0, deposit - damage - lateFee);
        const extra    = Math.max(0, damage + lateFee - deposit);

        document.getElementById('cLateDays').textContent = lateDays;
        document.getElementById('cLateFee').textContent  = money(lateFee);
        document.getElementById('cResultLabel').textContent = extra > 0 ? 'Customer owes extra' : 'Refund to customer';
        document.getElementById('cResult').textContent      = money(extra > 0 ? extra : refund);
    }
    dateEl.addEventListener('change', update);
    dmgEl.addEventListener('input', update);
    update();
})();
</script>

<?php require "../templates/footer.php"; ?>