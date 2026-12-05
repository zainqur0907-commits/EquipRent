<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login(['admin']);

$adminId = (int)$_SESSION['user_id'];

// Small helper: write one row in audit_logs
function audit($pdo, $userId, $action, $entityId, $old, $new)
{
    $stmt = $pdo->prepare("
        INSERT INTO audit_logs (user_id, action, entity, entity_id, old_value, new_value, ip_address)
        VALUES (?, ?, 'categories', ?, ?, ?, ?)
    ");
    $stmt->execute([$userId, $action, $entityId, $old, $new, $_SERVER['REMOTE_ADDR'] ?? null]);
}

// ---------- POST: add / update / toggle ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);
    $name   = trim($_POST['name'] ?? '');
    $desc   = trim($_POST['description'] ?? '');

    if (!csrf_check()) {
        flash_set('error', "Form expired. Please try again.");
    } elseif ($action === 'add' || $action === 'update') {
        $errors = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $errors[] = "Name must be 2-100 characters.";
        if (mb_strlen($desc) > 255)                          $errors[] = "Description max 255 characters.";

        // Name must be unique (ignore the row we are editing)
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE name = ? AND id <> ?");
        $stmt->execute([$name, $id]);
        if ($stmt->fetchColumn() > 0) $errors[] = "A category with this name already exists.";

        if ($errors) {
            flash_set('error', $errors);
        } elseif ($action === 'add') {
            $pdo->prepare("INSERT INTO categories (name, description) VALUES (?, ?)")
                ->execute([$name, $desc ?: null]);
            audit($pdo, $adminId, 'add_category', (int)$pdo->lastInsertId(), null, $name);
            flash_set('success', "Category \"$name\" added.");
        } else {
            $stmt = $pdo->prepare("SELECT name FROM categories WHERE id = ?");
            $stmt->execute([$id]);
            $old = $stmt->fetchColumn();
            if ($old === false) {
                flash_set('error', "Category not found.");
            } else {
                $pdo->prepare("UPDATE categories SET name = ?, description = ? WHERE id = ?")
                    ->execute([$name, $desc ?: null, $id]);
                audit($pdo, $adminId, 'update_category', $id, $old, $name);
                flash_set('success', "Category updated.");
            }
        }
    } elseif ($action === 'toggle' && $id > 0) {
        // We never DELETE a category (equipment rows point to it) - we hide it instead
        $stmt = $pdo->prepare("SELECT name, is_active FROM categories WHERE id = ?");
        $stmt->execute([$id]);
        $cat = $stmt->fetch();
        if (!$cat) {
            flash_set('error', "Category not found.");
        } else {
            $new = $cat['is_active'] ? 0 : 1;
            $pdo->prepare("UPDATE categories SET is_active = ? WHERE id = ?")->execute([$new, $id]);
            audit($pdo, $adminId, $new ? 'show_category' : 'hide_category', $id, $cat['is_active'], $new);
            flash_set('success', "\"{$cat['name']}\" is now " . ($new ? "visible." : "hidden."));
        }
    } else {
        flash_set('error', "Invalid request.");
    }
    header("Location: admin_categories.php");
    exit;
}

// ---------- Edit mode? (?edit=5 fills the form) ----------
$edit = null;
if (!empty($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $edit = $stmt->fetch() ?: null;
}

// ---------- List with equipment count ----------
$categories = $pdo->query("
    SELECT c.*, COUNT(e.id) AS items
    FROM categories c
    LEFT JOIN equipment e ON e.category_id = c.id AND e.is_active = 1
    GROUP BY c.id
    ORDER BY c.name
")->fetchAll();

$pageTitle = "Categories";
require "../templates/header.php";
?>

<section class="container section">
    <?php require "../templates/admin_nav.php"; ?>
    <div class="page-head">
        <div>
            <h1>Categories</h1>
            <p class="muted">Add, rename or hide the categories customers browse by.</p>
        </div>
    </div>

    <?php $flash = flash_get(); ?>
    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
            <ul><?php foreach ($flash['messages'] as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <div class="two-col">
        <!-- Left: add / edit form -->
        <div class="auth-card" style="max-width:none; margin:0;">
            <h2><?= $edit ? "Edit category" : "Add category" ?></h2>
            <form method="POST" action="admin_categories.php" class="form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $edit ? 'update' : 'add' ?>">
                <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
                <label>Name
                    <input type="text" name="name" maxlength="100" required value="<?= e($edit['name'] ?? '') ?>">
                </label>
                <label>Description
                    <textarea name="description" rows="3" maxlength="255"><?= e($edit['description'] ?? '') ?></textarea>
                </label>
                <button type="submit" class="btn btn-primary"><?= $edit ? "Save changes" : "Add category" ?></button>
                <?php if ($edit): ?><a href="admin_categories.php" class="btn btn-outline">Cancel</a><?php endif; ?>
            </form>
        </div>

        <!-- Right: list -->
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Name</th><th>Items</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($categories as $c): ?>
                        <tr class="<?= $c['is_active'] ? '' : 'row-hidden' ?>">
                            <td><strong><?= e($c['name']) ?></strong><br><span class="muted"><?= e($c['description'] ?? '') ?></span></td>
                            <td><?= (int)$c['items'] ?></td>
                            <td><span class="bstatus bs-<?= $c['is_active'] ? 'completed' : 'cancelled' ?>"><?= $c['is_active'] ? 'Visible' : 'Hidden' ?></span></td>
                            <td class="actions">
                                <a href="admin_categories.php?edit=<?= (int)$c['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                                <form method="POST" action="admin_categories.php" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                    <button type="submit" class="btn btn-sm <?= $c['is_active'] ? 'btn-outline-danger' : 'btn-outline' ?>">
                                        <?= $c['is_active'] ? 'Hide' : 'Show' ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<?php require "../templates/footer.php"; ?>
