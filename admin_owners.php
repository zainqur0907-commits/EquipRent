<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login(['admin']);

$adminId = (int)$_SESSION['user_id'];

// ---------- Handle Verify / Reject (POST), then redirect (Post/Redirect/Get) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ownerId = filter_var($_POST['owner_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $action  = $_POST['action'] ?? '';
    $reason  = mb_substr(trim($_POST['reason'] ?? ''), 0, 255);

    if (!csrf_check()) {
        flash_set('error', "Form expired. Please try again.");
    } elseif (!$ownerId || !in_array($action, ['verify', 'reject'], true)) {
        flash_set('error', "Invalid request.");
    } elseif ($action === 'reject' && $reason === '') {
        flash_set('error', "Please write a reason when rejecting an owner.");
    } else {
        $stmt = $pdo->prepare("SELECT verification_status FROM owner_profiles WHERE user_id = ?");
        $stmt->execute([$ownerId]);
        $old = $stmt->fetchColumn();

        if ($old === false) {
            flash_set('error', "Owner not found.");
        } else {
            $new = $action === 'verify' ? 'verified' : 'rejected';

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                UPDATE owner_profiles
                SET verification_status = ?, rejection_reason = ?, verified_by = ?, verified_at = NOW()
                WHERE user_id = ?
            ");
            $stmt->execute([$new, $action === 'reject' ? $reason : null, $adminId, $ownerId]);

            $message = $action === 'verify'
                ? "Your owner account is verified. You can now add equipment listings."
                : "Your owner verification was rejected. Reason: " . $reason;
            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, type, title, message, link)
                VALUES (?, 'verification', 'Owner verification', ?, 'my_equipment.php')
            ");
            $stmt->execute([$ownerId, $message]);

            $stmt = $pdo->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, old_value, new_value, ip_address)
                VALUES (?, ?, 'owner_profiles', ?, ?, ?, ?)
            ");
            $stmt->execute([$adminId, $action . '_owner', $ownerId, $old, $new, $_SERVER['REMOTE_ADDR'] ?? null]);

            $pdo->commit();
            flash_set('success', "Owner #{$ownerId} is now {$new}.");
        }
    }
    header("Location: admin_owners.php?status=" . urlencode($_GET['status'] ?? 'pending'));
    exit;
}

// ---------- List owners (filter by verification status) ----------
$tabs   = ['pending', 'verified', 'rejected', 'all'];
$status = in_array($_GET['status'] ?? '', $tabs, true) ? $_GET['status'] : 'pending';

$sql = "
    SELECT op.user_id, op.business_name, op.cnic, op.address, op.verification_document,
           op.verification_status, op.rejection_reason, op.verified_at,
           u.name, u.email, u.phone, u.created_at,
           ci.city_name AS city,
           (SELECT COUNT(*) FROM equipment e WHERE e.owner_id = op.user_id) AS listings
    FROM owner_profiles op
    JOIN users u   ON u.id = op.user_id
    JOIN cities ci ON ci.id = op.city_id
";
$params = [];
if ($status !== 'all') {
    $sql .= " WHERE op.verification_status = ?";
    $params[] = $status;
}
$sql .= " ORDER BY u.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$owners = $stmt->fetchAll();

$pageTitle = "Owner Verification";
require "../templates/header.php";
?>

<section class="container section">
    <?php require "../templates/admin_nav.php"; ?>
    <div class="page-head">
        <div>
            <h1>Owner verification</h1>
            <p class="muted">Check CNIC details and approve owners before they can list equipment.</p>
        </div>
    </div>

    <?php $flash = flash_get(); ?>
    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
            <ul><?php foreach ($flash['messages'] as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <nav class="status-tabs">
        <?php foreach ($tabs as $t): ?>
            <a href="admin_owners.php?status=<?= $t ?>" class="<?= $t === $status ? 'active' : '' ?>"><?= ucfirst($t) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if (!$owners): ?>
        <div class="empty-box"><p>No <?= $status === 'all' ? '' : e($status) ?> owners.</p></div>
    <?php else: ?>
        <div class="booking-list">
            <?php foreach ($owners as $o): ?>
                <article class="booking-card">
                    <div>
                        <h3><?= e($o['business_name'] ?: $o['name']) ?></h3>
                        <div class="booking-meta">
                            <span><?= e($o['name']) ?></span>
                            <span><?= e($o['email']) ?></span>
                            <span><?= e($o['phone']) ?></span>
                        </div>
                        <div class="booking-meta">
                            <span>CNIC: <?= e($o['cnic']) ?></span>
                            <span><?= e($o['address']) ?>, <?= e($o['city']) ?></span>
                            <span><?= (int)$o['listings'] ?> listing(s)</span>
                        </div>
                        <div class="booking-meta">
                            <span>Joined <?= e(date('d M Y', strtotime($o['created_at']))) ?></span>
                            <span>Document: <?= $o['verification_document'] ? e(basename($o['verification_document'])) : 'not uploaded' ?></span>
                        </div>
                        <?php if ($o['rejection_reason']): ?>
                            <p class="booking-note">Rejection reason: <?= e($o['rejection_reason']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="booking-side">
                        <span class="bstatus bs-<?= e($o['verification_status']) ?>"><?= e($o['verification_status']) ?></span>

                        <?php if ($o['verification_status'] !== 'verified'): ?>
                            <form method="POST" action="admin_owners.php?status=<?= e($status) ?>"
                                  onsubmit="return confirm('Verify this owner?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="owner_id" value="<?= (int)$o['user_id'] ?>">
                                <input type="hidden" name="action" value="verify">
                                <button type="submit" class="btn btn-primary">Verify</button>
                            </form>
                        <?php endif; ?>

                        <?php if ($o['verification_status'] !== 'rejected'): ?>
                            <form method="POST" action="admin_owners.php?status=<?= e($status) ?>" class="cancel-form"
                                  onsubmit="return confirm('Reject this owner?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="owner_id" value="<?= (int)$o['user_id'] ?>">
                                <input type="hidden" name="action" value="reject">
                                <input type="text" name="reason" maxlength="255" placeholder="Reason (required)" required>
                                <button type="submit" class="btn btn-danger">Reject</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require "../templates/footer.php"; ?>
