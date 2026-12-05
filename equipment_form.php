<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login(['owner']);

$ownerId = (int)$_SESSION['user_id'];

// ---------- 1) Only VERIFIED owners may add or edit listings ----------
$stmt = $pdo->prepare("SELECT verification_status, city_id FROM owner_profiles WHERE user_id = ?");
$stmt->execute([$ownerId]);
$owner = $stmt->fetch();

if (!$owner || $owner['verification_status'] !== 'verified') {
    flash_set('error', "Your account must be verified by the admin before you can add or edit listings.");
    header("Location: my_equipment.php");
    exit;
}

// ---------- 2) Add or edit? (?id=5 means edit) ----------
$id   = filter_var($_GET['id'] ?? $_POST['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$item = null;

if ($id) {
    // Owner can edit ONLY their own equipment
    $stmt = $pdo->prepare("SELECT * FROM equipment WHERE id = ? AND owner_id = ?");
    $stmt->execute([$id, $ownerId]);
    $item = $stmt->fetch();
    if (!$item) {
        flash_set('error', "Equipment not found.");
        header("Location: my_equipment.php");
        exit;
    }
}
$isEdit = (bool)$item;

$categories = $pdo->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name")->fetchAll();
$cities     = $pdo->query("SELECT id, city_name FROM cities ORDER BY city_name")->fetchAll();

// The owner may choose these. 'rented' is set only by the pickup step.
$statusOptions = [
    'available'         => 'Available',
    'unavailable'       => 'Unavailable (cannot be booked)',
    'under_maintenance' => 'Under maintenance',
];

// Allowed photo types: real MIME type => file extension
$imageTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
const MAX_IMAGE_BYTES = 2 * 1024 * 1024;   // 2 MB

// Form values: from the database when editing, empty when adding
$data = [
    'title'            => $item['title'] ?? '',
    'category_id'      => $item['category_id'] ?? '',
    'city_id'          => $item['city_id'] ?? $owner['city_id'],
    'brand'            => $item['brand'] ?? '',
    'model'            => $item['model'] ?? '',
    'description'      => $item['description'] ?? '',
    'daily_price'      => $item['daily_price'] ?? '',
    'security_deposit' => $item['security_deposit'] ?? '0',
    'late_fee_per_day' => $item['late_fee_per_day'] ?? '0',
    'condition_status' => $item['condition_status'] ?? 'available',
];
$errors = [];

// ---------- 3) Form submitted ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach (['title', 'brand', 'model', 'description', 'daily_price', 'security_deposit', 'late_fee_per_day', 'condition_status'] as $f) {
        $data[$f] = trim($_POST[$f] ?? '');
    }
    $data['category_id'] = (int)($_POST['category_id'] ?? 0);
    $data['city_id']     = (int)($_POST['city_id'] ?? 0);

    if (!csrf_check()) {
        $errors[] = "Form expired. Please try again.";
    }
    if (mb_strlen($data['title']) < 3 || mb_strlen($data['title']) > 150) {
        $errors[] = "Title must be 3 to 150 characters.";
    }
    if (mb_strlen($data['description']) < 10) {
        $errors[] = "Please write a description (at least 10 characters).";
    }
    if (mb_strlen($data['brand']) > 100 || mb_strlen($data['model']) > 100) {
        $errors[] = "Brand and model can be at most 100 characters.";
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE id = ? AND is_active = 1");
    $stmt->execute([$data['category_id']]);
    if ($stmt->fetchColumn() == 0) {
        $errors[] = "Please choose a category.";
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM cities WHERE id = ?");
    $stmt->execute([$data['city_id']]);
    if ($stmt->fetchColumn() == 0) {
        $errors[] = "Please choose a city.";
    }

    if (!is_numeric($data['daily_price']) || $data['daily_price'] <= 0 || $data['daily_price'] > 1000000) {
        $errors[] = "Daily price must be more than 0 (max Rs. 1,000,000).";
    }
    if (!is_numeric($data['security_deposit']) || $data['security_deposit'] < 0) {
        $errors[] = "Security deposit must be 0 or more.";
    }
    if (!is_numeric($data['late_fee_per_day']) || $data['late_fee_per_day'] < 0) {
        $errors[] = "Late fee must be 0 or more.";
    }

    // While the equipment is out with a customer, its status stays 'rented'
    if ($isEdit && $item['condition_status'] === 'rented') {
        $data['condition_status'] = 'rented';
    } elseif (!array_key_exists($data['condition_status'], $statusOptions)) {
        $errors[] = "Please choose a valid status.";
    }

    // ---------- Photo upload checks ----------
    $upload = null;
    if (!empty($_FILES['image']['name'])) {
        $file = $_FILES['image'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = "The photo could not be uploaded. Please try again.";
        } elseif ($file['size'] > MAX_IMAGE_BYTES) {
            $errors[] = "The photo must be 2 MB or smaller.";
        } else {
            // Check the REAL file type from its content, not the name the user gave it
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            if (!isset($imageTypes[$mime])) {
                $errors[] = "Only JPG, PNG or WEBP photos are allowed.";
            } else {
                $upload = ['tmp' => $file['tmp_name'], 'ext' => $imageTypes[$mime]];
            }
        }
    }

    // ---------- Save ----------
    if (empty($errors)) {
        $fmt = fn($n) => number_format((float)$n, 2, '.', '');
        $values = [
            $data['category_id'], $data['city_id'], $data['title'], $data['description'],
            $data['brand'] !== '' ? $data['brand'] : null,
            $data['model'] !== '' ? $data['model'] : null,
            $fmt($data['daily_price']), $fmt($data['security_deposit']), $fmt($data['late_fee_per_day']),
            $data['condition_status'],
        ];

        try {
            $pdo->beginTransaction();

            if ($isEdit) {
                $stmt = $pdo->prepare("
                    UPDATE equipment
                    SET category_id = ?, city_id = ?, title = ?, description = ?, brand = ?, model = ?,
                        daily_price = ?, security_deposit = ?, late_fee_per_day = ?, condition_status = ?
                    WHERE id = ? AND owner_id = ?
                ");
                $stmt->execute(array_merge($values, [$id, $ownerId]));
                $equipmentId = $id;
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO equipment
                        (category_id, city_id, title, description, brand, model,
                         daily_price, security_deposit, late_fee_per_day, condition_status, owner_id)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute(array_merge($values, [$ownerId]));
                $equipmentId = (int)$pdo->lastInsertId();
            }

            // New photo: save the file with a random name and make it the cover photo
            if ($upload) {
                $folder = __DIR__ . '/assets/uploads/equipment/';
                if (!is_dir($folder)) {
                    mkdir($folder, 0755, true);
                }
                $fileName = 'eq_' . $equipmentId . '_' . bin2hex(random_bytes(6)) . '.' . $upload['ext'];

                if (!move_uploaded_file($upload['tmp'], $folder . $fileName)) {
                    throw new RuntimeException("Could not save the photo.");
                }
                $pdo->prepare("UPDATE equipment_images SET is_primary = 0 WHERE equipment_id = ?")
                    ->execute([$equipmentId]);
                $pdo->prepare("INSERT INTO equipment_images (equipment_id, image_path, is_primary) VALUES (?, ?, 1)")
                    ->execute([$equipmentId, 'assets/uploads/equipment/' . $fileName]);
            }

            $stmt = $pdo->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, new_value, ip_address)
                VALUES (?, ?, 'equipment', ?, ?, ?)
            ");
            $stmt->execute([$ownerId, $isEdit ? 'update_equipment' : 'create_equipment',
                $equipmentId, $data['title'], $_SERVER['REMOTE_ADDR'] ?? null]);

            $pdo->commit();
            flash_set('success', $isEdit ? "Listing updated." : "New listing added. It is now visible on Browse.");
            header("Location: my_equipment.php");
            exit;

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = "Something went wrong. Nothing was saved.";
        }
    }
}

// Current main photo (only for the preview box on the Edit page)
$currentImage = '';
if ($isEdit) {
    $stmt = $pdo->prepare("SELECT image_path FROM equipment_images WHERE equipment_id = ? ORDER BY is_primary DESC, id LIMIT 1");
    $stmt->execute([$id]);
    $path = $stmt->fetchColumn();
    if ($path) $currentImage = 'assets/uploads/equipment/' . basename($path);
}

$pageTitle = $isEdit ? "Edit Equipment" : "Add Equipment";
require "../templates/header.php";
?>

<section class="container section">
    <div class="form-page">
    <a href="my_equipment.php" class="back-link"><?= icon('arrow-left', 16) ?> Back to My equipment</a>
    <div class="auth-card form-card">
        <h1><?= $isEdit ? 'Edit equipment' : 'Add new equipment' ?></h1>
        <p class="muted"><?= $isEdit ? 'Update the details customers see on your listing.' : 'Fill in the details below. Your listing goes live as soon as you save it.' ?></p>

        <?php if ($errors): ?>
            <div class="alert alert-error">
                <ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <!-- enctype is REQUIRED for file uploads -->
        <form method="POST" action="equipment_form.php" class="form" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <?php if ($isEdit): ?>
                <input type="hidden" name="id" value="<?= (int)$id ?>">
            <?php endif; ?>

            <h3 class="form-section"><span>1</span> Basic information</h3>
            <label>Title
                <input type="text" name="title" value="<?= e($data['title']) ?>" maxlength="150" required>
            </label>

            <div class="form-row">
                <label>Category
                    <select name="category_id" required>
                        <option value="">Choose category</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= $data['category_id'] == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>City
                    <select name="city_id" required>
                        <?php foreach ($cities as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= $data['city_id'] == $c['id'] ? 'selected' : '' ?>><?= e($c['city_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="form-row">
                <label>Brand (optional)
                    <input type="text" name="brand" value="<?= e($data['brand']) ?>" maxlength="100">
                </label>
                <label>Model (optional)
                    <input type="text" name="model" value="<?= e($data['model']) ?>" maxlength="100">
                </label>
            </div>

            <label>Description
                <textarea name="description" rows="4" required><?= e($data['description']) ?></textarea>
            </label>

            <h3 class="form-section"><span>2</span> Pricing &amp; availability</h3>
            <div class="form-row">
                <label>Daily price (Rs.)
                    <input type="number" name="daily_price" value="<?= e($data['daily_price']) ?>" min="1" step="1" required>
                </label>
                <label>Security deposit (Rs.)
                    <input type="number" name="security_deposit" value="<?= e($data['security_deposit']) ?>" min="0" step="1" required>
                </label>
                <label>Late fee / day (Rs.)
                    <input type="number" name="late_fee_per_day" value="<?= e($data['late_fee_per_day']) ?>" min="0" step="1" required>
                </label>
            </div>

            <label>Status
                <?php if ($isEdit && $item['condition_status'] === 'rented'): ?>
                    <input type="text" value="Rented (changes after the customer returns it)" disabled>
                    <input type="hidden" name="condition_status" value="rented">
                <?php else: ?>
                    <select name="condition_status">
                        <?php foreach ($statusOptions as $value => $text): ?>
                            <option value="<?= e($value) ?>" <?= $data['condition_status'] === $value ? 'selected' : '' ?>><?= e($text) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </label>

            <h3 class="form-section"><span>3</span> Photo</h3>
            <div class="upload-box">
                <div class="upload-preview" id="photoPreview">
                    <?= icon('image', 30) ?>
                    <?php if ($currentImage): ?>
                        <img src="<?= e($currentImage) ?>" alt="Current photo" onerror="this.remove()">
                    <?php endif; ?>
                </div>
                <label>Upload a photo
                    <input type="file" name="image" id="photoInput" accept="image/jpeg,image/png,image/webp">
                    <small>JPG, PNG or WEBP, max 2 MB.<?= $isEdit ? ' Leave empty to keep the current photo.' : ' A clear photo gets more bookings.' ?></small>
                </label>
            </div>

            <div class="form-actions">
                <a href="my_equipment.php" class="btn btn-outline">Cancel</a>
                <button type="submit" class="btn btn-primary"><?= icon($isEdit ? 'check' : 'plus', 16) ?> <?= $isEdit ? 'Save changes' : 'Add listing' ?></button>
            </div>
        </form>
    </div>
    </div>
</section>

<script>
// Show the chosen photo before uploading (only a preview - the server still checks the file)
(function () {
    const input = document.getElementById('photoInput');
    const box   = document.getElementById('photoPreview');
    if (!input || !box) return;
    input.addEventListener('change', function () {
        const file = input.files[0];
        if (!file || !file.type.startsWith('image/')) return;
        let img = box.querySelector('img');
        if (!img) { img = document.createElement('img'); img.alt = 'Selected photo'; box.appendChild(img); }
        img.src = URL.createObjectURL(file);
    });
})();
</script>

<?php require "../templates/footer.php"; ?>
