<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login(['admin']);

$adminId = (int)$_SESSION['user_id'];

// ---------- Suspend / Activate (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = filter_var($_POST['user_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $action = $_POST['action'] ?? '';

    if (!csrf_check()) {
        flash_set('error', "Form expired. Please try again.");
    } elseif (!$userId || !in_array($action, ['suspend', 'activate'], true)) {
        flash_set('error', "Invalid request.");
    } else {
        $stmt = $pdo->prepare("SELECT name, role, status FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user) {
            flash_set('error', "User not found.");
        } elseif ($user['role'] === 'admin') {
            flash_set('error', "Admin accounts cannot be suspended here.");   // also stops you suspending yourself
        } else {
            $new = $action === 'suspend' ? 'suspended' : 'active';

            $pdo->beginTransaction();
            $pdo->prepare("UPDATE users SET status = ? WHERE id = ?")->execute([$new, $userId]);

            $stmt = $pdo->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, old_value, new_value, ip_address)
                VALUES (?, ?, 'users', ?, ?, ?, ?)
            ");
            $stmt->execute([$adminId, $action . '_user', $userId, $user['status'], $new, $_SERVER['REMOTE_ADDR'] ?? null]);
            $pdo->commit();

            flash_set('success', "{$user['name']} is now {$new}.");
        }
    }
    header("Location: admin_users.php?" . http_build_query(array_intersect_key($_GET, ['q' => 1, 'role' => 1])));
    exit;
}

// ---------- Search + role filter ----------
$q    = mb_substr(trim($_GET['q'] ?? ''), 0, 100);
$role = in_array($_GET['role'] ?? '', ['customer', 'owner', 'admin'], true) ? $_GET['role'] : '';

$where  = [];
$params = [];
if ($q !== '') {
    $where[] = "(u.name LIKE ? OR u.email LIKE ?)";
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($params, $like, $like);
}
if ($role !== '') {
    $where[]  = "u.role = ?";
    $params[] = $role;
}
$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

$stmt = $pdo->prepare("
    SELECT u.id, u.name, u.email, u.phone, u.role, u.status, u.created_at,
           (SELECT COUNT(*) FROM bookings b WHERE b.customer_id = u.id) AS bookings
    FROM users u
    $whereSql
    ORDER BY u.created_at DESC, u.id DESC
    LIMIT 200
");
$stmt->execute($params);
$users = $stmt->fetchAll();

$pageTitle = "Manage Users";
require "../templates/header.php";
?>

<section class="container section">
    <?php require "../templates/admin_nav.php"; ?>
    <div class="page-head">
        <div>
            <h1>Manage users</h1>
            <p class="muted">Search accounts and suspend or re-activate access.</p>
        </div>
    </div>

    <?php $flash = flash_get(); ?>
    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
            <ul><?php foreach ($flash['messages'] as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <form method="GET" action="admin_users.php" class="filter-bar">
        <label>Search
            <input type="text" name="q" value="<?= e($q) ?>" placeholder="Name or email">
        </label>
        <label>Role
            <select name="role">
                <option value="">All roles</option>
                <?php foreach (['customer', 'owner', 'admin'] as $r): ?>
                    <option value="<?= $r ?>" <?= $role === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Apply</button>
            <a href="admin_users.php" class="btn btn-outline">Clear</a>
        </div>
    </form>

    <p class="muted"><?= count($users) ?> user(s)</p>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr><th>Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Bookings</th><th>Joined</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><?= e($u['name']) ?></td>
                        <td><?= e($u['email']) ?></td>
                        <td><?= e($u['phone']) ?></td>
                        <td><?= e(ucfirst($u['role'])) ?></td>
                        <td><?= (int)$u['bookings'] ?></td>
                        <td><?= e(date('d M Y', strtotime($u['created_at']))) ?></td>
                        <td><span class="bstatus bs-<?= $u['status'] === 'active' ? 'completed' : 'cancelled' ?>"><?= e($u['status']) ?></span></td>
                        <td>
                            <?php if ($u['role'] !== 'admin'): ?>
                                <form method="POST" action="admin_users.php?<?= e(http_build_query(['q' => $q, 'role' => $role])) ?>" class="inline-form"
                                      onsubmit="return confirm('Are you sure?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                    <?php if ($u['status'] === 'active'): ?>
                                        <input type="hidden" name="action" value="suspend">
                                        <button type="submit" class="btn btn-outline-danger btn-sm">Suspend</button>
                                    <?php else: ?>
                                        <input type="hidden" name="action" value="activate">
                                        <button type="submit" class="btn btn-outline btn-sm">Activate</button>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require "../templates/footer.php"; ?>
