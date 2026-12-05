<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login(['admin']);

// ---------- Filters ----------
$action  = mb_substr(trim($_GET['action'] ?? ''), 0, 50);
$entity  = mb_substr(trim($_GET['entity'] ?? ''), 0, 50);
$date    = $_GET['date'] ?? '';
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = '';

$where  = [];
$params = [];
if ($action !== '') { $where[] = "l.action = ?";            $params[] = $action; }
if ($entity !== '') { $where[] = "l.entity = ?";            $params[] = $entity; }
if ($date   !== '') { $where[] = "DATE(l.created_at) = ?";  $params[] = $date; }
$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

// Count for pagination
$stmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs l $whereSql");
$stmt->execute($params);
$total      = (int)$stmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare("
    SELECT l.*, u.name AS user_name, u.role AS user_role
    FROM audit_logs l
    LEFT JOIN users u ON u.id = l.user_id
    $whereSql
    ORDER BY l.created_at DESC, l.id DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$logs = $stmt->fetchAll();

// Dropdown values come from the table itself
$actions  = $pdo->query("SELECT DISTINCT action FROM audit_logs ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);
$entities = $pdo->query("SELECT DISTINCT entity FROM audit_logs ORDER BY entity")->fetchAll(PDO::FETCH_COLUMN);

$filters = array_filter(['action' => $action, 'entity' => $entity, 'date' => $date]);
$pageUrl = fn($p) => 'admin_logs.php?' . http_build_query($filters + ['page' => $p]);

$pageTitle = "Audit Log";
require "../templates/header.php";
?>

<section class="container section">
    <?php require "../templates/admin_nav.php"; ?>
    <div class="page-head">
        <div>
            <h1>Audit log</h1>
            <p class="muted">Every important action (login, booking, verify, suspend...) is recorded here. Read-only.</p>
        </div>
    </div>

    <form method="GET" action="admin_logs.php" class="filter-bar" style="margin-top:16px;">
        <label>Action
            <select name="action">
                <option value="">All actions</option>
                <?php foreach ($actions as $a): ?>
                    <option value="<?= e($a) ?>" <?= $action === $a ? 'selected' : '' ?>><?= e($a) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Entity
            <select name="entity">
                <option value="">All entities</option>
                <?php foreach ($entities as $en): ?>
                    <option value="<?= e($en) ?>" <?= $entity === $en ? 'selected' : '' ?>><?= e($en) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Date
            <input type="date" name="date" value="<?= e($date) ?>">
        </label>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Apply</button>
            <a href="admin_logs.php" class="btn btn-outline">Clear</a>
        </div>
    </form>

    <p class="muted" style="margin-top:12px;"><?= $total ?> record(s)<?= $totalPages > 1 ? " · page $page of $totalPages" : '' ?></p>

    <div class="table-wrap">
        <table class="data-table">
            <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Entity</th><th>Old → New</th><th>IP</th></tr></thead>
            <tbody>
                <?php foreach ($logs as $l): ?>
                    <tr>
                        <td><?= e(date('d M Y, h:i A', strtotime($l['created_at']))) ?></td>
                        <td><?= $l['user_name'] ? e($l['user_name']) . ' <span class="muted">(' . e($l['user_role']) . ')</span>' : '<span class="muted">system</span>' ?></td>
                        <td><code><?= e($l['action']) ?></code></td>
                        <td><?= e($l['entity']) ?><?= $l['entity_id'] ? ' #' . (int)$l['entity_id'] : '' ?></td>
                        <td class="muted"><?= e(mb_strimwidth((string)$l['old_value'], 0, 40, '…')) ?>
                            <?= ($l['old_value'] !== null || $l['new_value'] !== null) ? '→' : '' ?>
                            <?= e(mb_strimwidth((string)$l['new_value'], 0, 40, '…')) ?></td>
                        <td class="muted"><?= e($l['ip_address'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav class="pagination">
            <?php if ($page > 1): ?><a href="<?= e($pageUrl($page - 1)) ?>">&laquo; Prev</a><?php endif; ?>
            <span class="current"><?= $page ?></span>
            <?php if ($page < $totalPages): ?><a href="<?= e($pageUrl($page + 1)) ?>">Next &raquo;</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>

<?php require "../templates/footer.php"; ?>
