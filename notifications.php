<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login();   // any logged-in role

$userId = (int)$_SESSION['user_id'];
$role   = $_SESSION['user_role'];

// Old notifications may have links like "owner/bookings.php?id=5".
// We only allow links to a real page in public/, otherwise we pick a page by role.
function safe_link($link, $type, $role)
{
    $path  = basename(parse_url((string)$link, PHP_URL_PATH) ?? '');
    $query = parse_url((string)$link, PHP_URL_QUERY);
    if ($path !== '' && preg_match('/^[a-z_]+\.php$/', $path) && file_exists(__DIR__ . '/' . $path)) {
        return $path . ($query ? "?$query" : '');
    }
    if ($type === 'verification') return 'dashboard.php';
    if ($role === 'owner')        return 'owner_bookings.php';
    if ($role === 'admin')        return 'admin.php';
    return 'my_bookings.php';
}

// ---------- Open one notification: mark it read, then go to its page ----------
if (isset($_GET['open'])) {
    $stmt = $pdo->prepare("SELECT link, type FROM notifications WHERE id = ? AND user_id = ?");
    $stmt->execute([(int)$_GET['open'], $userId]);
    $n = $stmt->fetch();
    if ($n) {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?")
            ->execute([(int)$_GET['open'], $userId]);
        header("Location: " . safe_link($n['link'], $n['type'], $role));
        exit;
    }
    header("Location: notifications.php");
    exit;
}

// ---------- Mark all as read (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'read_all') {
    if (csrf_check()) {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0")->execute([$userId]);
        flash_set('success', "All notifications marked as read.");
    }
    header("Location: notifications.php");
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 100");
$stmt->execute([$userId]);
$notes  = $stmt->fetchAll();
$unread = count(array_filter($notes, fn($n) => !$n['is_read']));

$icons = ['booking' => 'calendar', 'payment' => 'wallet', 'return' => 'rotate', 'verification' => 'shield', 'system' => 'bell'];

$pageTitle = "Notifications";
require "../templates/header.php";
?>

<section class="container section">
    <div class="page-head">
        <h1>Notifications <?php if ($unread): ?><span class="badge"><?= $unread ?> new</span><?php endif; ?></h1>
        <?php if ($unread): ?>
            <form method="POST" action="notifications.php" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="read_all">
                <button type="submit" class="btn btn-outline btn-sm">Mark all as read</button>
            </form>
        <?php endif; ?>
    </div>

    <?php $flash = flash_get(); ?>
    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
            <ul><?php foreach ($flash['messages'] as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <?php if (!$notes): ?>
        <div class="empty-box">
            <span class="empty-icon"><?= icon('bell', 26) ?></span>
            <h2>You're all caught up</h2>
            <p>Updates about your bookings will appear here.</p>
        </div>
    <?php else: ?>
        <div class="notif-list">
            <?php foreach ($notes as $n): ?>
                <a href="notifications.php?open=<?= (int)$n['id'] ?>" class="notif <?= $n['is_read'] ? '' : 'unread' ?>">
                    <span class="notif-icon"><?= icon($icons[$n['type']] ?? 'bell', 18) ?></span>
                    <span class="notif-text">
                        <strong><?= e($n['title']) ?></strong>
                        <span><?= e($n['message']) ?></span>
                        <small class="muted"><?= e(date('d M Y, h:i A', strtotime($n['created_at']))) ?></small>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require "../templates/footer.php"; ?>
