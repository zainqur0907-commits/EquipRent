<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login();

$userId = (int)$_SESSION['user_id'];
$role   = $_SESSION['user_role'];

// Load user + the matching profile row (customer_profiles OR owner_profiles)
function load_profile($pdo, $userId, $role)
{
    $stmt = $pdo->prepare("SELECT id, name, email, phone, role, password_hash FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $u = $stmt->fetch();

    $table = $role === 'customer' ? 'customer_profiles' : ($role === 'owner' ? 'owner_profiles' : null);
    $p = [];
    if ($table) {
        $stmt = $pdo->prepare("SELECT * FROM $table WHERE user_id = ?");   // $table is our own fixed value, not user input
        $stmt->execute([$userId]);
        $p = $stmt->fetch() ?: [];
    }
    return [$u, $p, $table];
}

[$user, $prof, $table] = load_profile($pdo, $userId, $role);
$cities = $pdo->query("SELECT id, city_name FROM cities ORDER BY city_name")->fetchAll();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = $_POST['form'] ?? '';

    if (!csrf_check()) {
        $errors[] = "Form expired. Please try again.";

    // ---------- Form 1: profile details ----------
    } elseif ($form === 'details') {
        $name     = trim($_POST['name'] ?? '');
        $phone    = trim($_POST['phone'] ?? '');
        $address  = trim($_POST['address'] ?? '');
        $cityId   = (int)($_POST['city_id'] ?? 0);
        $business = trim($_POST['business_name'] ?? '');

        if (mb_strlen($name) < 3 || mb_strlen($name) > 100) $errors[] = "Name must be 3-100 characters.";
        if (!preg_match('/^03[0-9]{9}$/', $phone))         $errors[] = "Phone must look like 03001234567.";
        if ($table) {
            if (mb_strlen($address) < 5 || mb_strlen($address) > 255) $errors[] = "Address must be 5-255 characters.";
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM cities WHERE id = ?");
            $stmt->execute([$cityId]);
            if (!$stmt->fetchColumn()) $errors[] = "Please choose a valid city.";
        }
        if (mb_strlen($business) > 150) $errors[] = "Business name max 150 characters.";

        if (!$errors) {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE users SET name = ?, phone = ? WHERE id = ?")->execute([$name, $phone, $userId]);
            if ($table === 'customer_profiles') {
                $pdo->prepare("UPDATE customer_profiles SET address = ?, city_id = ? WHERE user_id = ?")
                    ->execute([$address, $cityId, $userId]);
            } elseif ($table === 'owner_profiles') {
                $pdo->prepare("UPDATE owner_profiles SET address = ?, city_id = ?, business_name = ? WHERE user_id = ?")
                    ->execute([$address, $cityId, $business ?: null, $userId]);
            }
            $pdo->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip_address)
                VALUES (?, 'update_profile', 'users', ?, ?)
            ")->execute([$userId, $userId, $_SERVER['REMOTE_ADDR'] ?? null]);
            $pdo->commit();

            $_SESSION['user_name'] = $name;          // navbar shows the new name at once
            flash_set('success', "Profile updated.");
            header("Location: profile.php");
            exit;
        }

    // ---------- Form 2: change password ----------
    } elseif ($form === 'password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!password_verify($current, $user['password_hash']))              $errors[] = "Current password is wrong.";
        if (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/[0-9]/', $new))
                                                                             $errors[] = "New password: at least 8 characters with letters and numbers.";
        if ($new !== $confirm)                                               $errors[] = "New passwords do not match.";

        if (!$errors) {
            $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")
                ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
            $pdo->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip_address)
                VALUES (?, 'change_password', 'users', ?, ?)
            ")->execute([$userId, $userId, $_SERVER['REMOTE_ADDR'] ?? null]);
            session_regenerate_id(true);
            flash_set('success', "Password changed.");
            header("Location: profile.php");
            exit;
        }
    }
}

// If the details form failed, show what the user typed; otherwise show DB values
$val = fn($key, $db) => ($_POST['form'] ?? '') === 'details' ? ($_POST[$key] ?? '') : ($db ?? '');

$pageTitle = "My Profile";
require "../templates/header.php";
?>

<section class="container section">
    <div class="profile-head">
        <span class="avatar avatar-lg"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></span>
        <div>
            <h1><?= e($user['name']) ?></h1>
            <p class="muted"><?= icon('mail', 14) ?> <?= e($user['email']) ?> · <span class="role-pill role-<?= e($role) ?>"><?= e(ucfirst($role)) ?></span></p>
        </div>
    </div>

    <?php $flash = flash_get(); ?>
    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
            <ul><?php foreach ($flash['messages'] as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>
    <?php if ($errors): ?>
        <div class="alert alert-error"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <div class="two-col" style="margin-top:16px;">
        <!-- Details -->
        <div class="auth-card" style="max-width:none; margin:0;">
            <h2>Details</h2>
            <p class="muted">Email: <?= e($user['email']) ?> · Role: <span class="badge"><?= e($role) ?></span>
                <?php if (!empty($prof['cnic'])): ?><br>CNIC: <?= e($prof['cnic']) ?> (cannot be changed)<?php endif; ?>
                <?php if ($role === 'owner'): ?><br>Verification: <span class="bstatus bs-<?= e($prof['verification_status']) ?>"><?= e($prof['verification_status']) ?></span><?php endif; ?>
            </p>
            <form method="POST" action="profile.php" class="form">
                <?= csrf_field() ?>
                <input type="hidden" name="form" value="details">
                <label>Full name <input type="text" name="name" required value="<?= e($val('name', $user['name'])) ?>"></label>
                <label>Phone <input type="text" name="phone" required placeholder="03001234567" value="<?= e($val('phone', $user['phone'])) ?>"></label>
                <?php if ($role === 'owner'): ?>
                    <label>Business name <input type="text" name="business_name" value="<?= e($val('business_name', $prof['business_name'] ?? '')) ?>"></label>
                <?php endif; ?>
                <?php if ($table): ?>
                    <label>Address <input type="text" name="address" required value="<?= e($val('address', $prof['address'] ?? '')) ?>"></label>
                    <label>City
                        <select name="city_id" required>
                            <?php $sel = (int)$val('city_id', $prof['city_id'] ?? 0); ?>
                            <?php foreach ($cities as $c): ?>
                                <option value="<?= (int)$c['id'] ?>" <?= $sel === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['city_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary">Save details</button>
            </form>
        </div>

        <!-- Password -->
        <div class="auth-card" style="max-width:none; margin:0;">
            <h2>Change password</h2>
            <form method="POST" action="profile.php" class="form">
                <?= csrf_field() ?>
                <input type="hidden" name="form" value="password">
                <label>Current password <input type="password" name="current_password" required></label>
                <label>New password <input type="password" name="new_password" required minlength="8"></label>
                <label>Confirm new password <input type="password" name="confirm_password" required minlength="8"></label>
                <button type="submit" class="btn btn-primary">Change password</button>
            </form>
        </div>
    </div>
</section>

<?php require "../templates/footer.php"; ?>
