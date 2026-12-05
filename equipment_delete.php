<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login(['owner']);

$back = "my_equipment.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check()) {
    flash_set('error', "Form expired. Please try again.");
    header("Location: $back");
    exit;
}

$id      = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$action  = $_POST['action'] ?? '';
$ownerId = (int)$_SESSION['user_id'];

// Only the owner's own equipment
$stmt = $pdo->prepare("SELECT id, title FROM equipment WHERE id = ? AND owner_id = ?");
$stmt->execute([$id ?: 0, $ownerId]);
$item = $stmt->fetch();

if (!$item || !in_array($action, ['delete', 'restore'], true)) {
    flash_set('error', "Equipment not found.");
    header("Location: $back");
    exit;
}

function log_action($pdo, $ownerId, $action, $id, $title)
{
    $stmt = $pdo->prepare("
        INSERT INTO audit_logs (user_id, action, entity, entity_id, new_value, ip_address)
        VALUES (?, ?, 'equipment', ?, ?, ?)
    ");
    $stmt->execute([$ownerId, $action, $id, $title, $_SERVER['REMOTE_ADDR'] ?? null]);
}

if ($action === 'restore') {
    $pdo->prepare("UPDATE equipment SET is_active = 1 WHERE id = ?")->execute([$id]);
    log_action($pdo, $ownerId, 'restore_equipment', $id, $item['title']);
    flash_set('success', "\"{$item['title']}\" is visible again.");
    header("Location: $back");
    exit;
}

// Open bookings block deletion (customers are waiting for this equipment)
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM bookings
    WHERE equipment_id = ? AND status IN ('pending', 'confirmed', 'active')
");
$stmt->execute([$id]);
if ($stmt->fetchColumn() > 0) {
    flash_set('error', "This equipment has pending, confirmed or active bookings. Finish or reject them first.");
    header("Location: $back");
    exit;
}

// Any booking history at all?
$stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE equipment_id = ?");
$stmt->execute([$id]);
$hasHistory = $stmt->fetchColumn() > 0;

if ($hasHistory) {
    // Old bookings and payments must keep pointing to it, so we only HIDE it (soft delete)
    $pdo->prepare("UPDATE equipment SET is_active = 0 WHERE id = ?")->execute([$id]);
    log_action($pdo, $ownerId, 'hide_equipment', $id, $item['title']);
    flash_set('success', "\"{$item['title']}\" has booking history, so it was hidden instead of deleted.");
} else {
    // No history: really delete it (image rows are removed by ON DELETE CASCADE)
    $stmt = $pdo->prepare("SELECT image_path FROM equipment_images WHERE equipment_id = ?");
    $stmt->execute([$id]);
    $paths = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $pdo->prepare("DELETE FROM equipment WHERE id = ?")->execute([$id]);

    foreach ($paths as $p) {
        $file = __DIR__ . '/assets/uploads/equipment/' . basename($p);
        if (is_file($file)) {
            unlink($file);
        }
    }
    log_action($pdo, $ownerId, 'delete_equipment', $id, $item['title']);
    flash_set('success', "\"{$item['title']}\" was deleted.");
}

header("Location: $back");
exit;
