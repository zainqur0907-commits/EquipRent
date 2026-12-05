<?php
require "../config/db.php";
require "../src/helpers.php";

$pageTitle = "Sign Up";
$errors  = [];
$success = false;

// Cities for the dropdown
$cities = $pdo->query("SELECT id, city_name FROM cities ORDER BY city_name")->fetchAll();

// ---------- Runs only when the form is submitted ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1) Read and clean the inputs
    $name     = trim($_POST['name'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $phone    = trim($_POST['phone'] ?? '');
    $cnic     = trim($_POST['cnic'] ?? '');
    $address  = trim($_POST['address'] ?? '');
    $cityId   = (int)($_POST['city_id'] ?? 0);
    $role     = $_POST['role'] ?? '';
    $business = trim($_POST['business_name'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    // 2) Validate (server side - never trust the browser)
    if (!csrf_check()) {
        $errors[] = "Form expired. Please refresh the page and try again.";
    }
    if (!preg_match('/^[a-zA-Z .]{3,100}$/', $name)) {
        $errors[] = "Name must be 3-100 letters.";
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }
    if (!preg_match('/^03[0-9]{9}$/', $phone)) {
        $errors[] = "Phone must look like 03001234567.";
    }
    if (!preg_match('/^[0-9]{5}-[0-9]{7}-[0-9]$/', $cnic)) {
        $errors[] = "CNIC must look like 41303-1234567-1.";
    }
    if (strlen($address) < 5) {
        $errors[] = "Please enter your full address.";
    }
    if (!in_array($role, ['customer', 'owner'], true)) {
        $errors[] = "Please choose an account type.";
    }
    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errors[] = "Password must be at least 8 characters with letters and numbers.";
    }
    if ($password !== $confirm) {
        $errors[] = "Passwords do not match.";
    }

    // City must really exist (prepared statement because it's user input)
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM cities WHERE id = ?");
    $stmt->execute([$cityId]);
    if ($stmt->fetchColumn() == 0) {
        $errors[] = "Please choose your city.";
    }

    // 3) Email and CNIC must not be used already
    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetchColumn() > 0) {
            $errors[] = "An account with this email already exists.";
        }

        $profileTable = ($role === 'owner') ? 'owner_profiles' : 'customer_profiles';
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM $profileTable WHERE cnic = ?");
        $stmt->execute([$cnic]);
        if ($stmt->fetchColumn() > 0) {
            $errors[] = "This CNIC is already registered.";
        }
    }

    // 4) Save: user + profile together, inside ONE transaction
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO users (name, email, phone, password_hash, role)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT), $role]);
            $userId = $pdo->lastInsertId();

            if ($role === 'owner') {
                $stmt = $pdo->prepare("
                    INSERT INTO owner_profiles (user_id, business_name, cnic, address, city_id)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$userId, $business ?: null, $cnic, $address, $cityId]);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO customer_profiles (user_id, cnic, address, city_id)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([$userId, $cnic, $address, $cityId]);
            }

            $stmt = $pdo->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, new_value, ip_address)
                VALUES (?, 'register', 'users', ?, ?, ?)
            ");
            $stmt->execute([$userId, $userId, $role, $_SERVER['REMOTE_ADDR'] ?? null]);

            $pdo->commit();
            $success = true;
            $_POST = [];   // clear the form

        } catch (PDOException $e) {
            $pdo->rollBack();
            $errors[] = "Something went wrong. Please try again.";
        }
    }
}

require "../templates/header.php";
?>

<section class="container section">
    <div class="auth-split">
        <aside class="auth-aside">
            <span class="logo logo-light"><span class="logo-mark"><?= icon('logo', 18) ?></span><span>Equip<span class="logo-accent">Rent</span></span></span>
            <h2>Rent smarter. Earn from idle gear.</h2>
            <p>One account to rent equipment - or list your own after quick verification.</p>
            <ul class="auth-points">
                <li><?= icon('check-circle', 18) ?> Verified owners and clear, upfront pricing</li>
                <li><?= icon('check-circle', 18) ?> Refundable deposit on every rental</li>
                <li><?= icon('check-circle', 18) ?> Owners approve every request themselves</li>
            </ul>
        </aside>
        <div class="auth-card">
        <h1>Create your account</h1>
        <p class="muted">Rent equipment, or list your own and start earning.</p>

        <?php if ($success): ?>
            <div class="alert alert-success">
                Account created! You can now <a href="login.php">log in</a>.
                Owners can add listings after admin verification.
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php" class="form" id="registerForm">
            <?= csrf_field() ?>

            <label>I want to
                <select name="role" id="role" required>
                    <?php $wantOwner = old('role') === 'owner' || ($_SERVER['REQUEST_METHOD'] !== 'POST' && ($_GET['role'] ?? '') === 'owner'); ?>
                    <option value="customer" <?= $wantOwner ? '' : 'selected' ?>>Rent equipment (Customer)</option>
                    <option value="owner" <?= $wantOwner ? 'selected' : '' ?>>List my equipment (Owner)</option>
                </select>
            </label>

            <label>Full name
                <input type="text" name="name" value="<?= old('name') ?>" required>
            </label>

            <div class="form-row">
                <label>Email
                    <input type="email" name="email" value="<?= old('email') ?>" required>
                </label>
                <label>Phone
                    <input type="text" name="phone" value="<?= old('phone') ?>" placeholder="03001234567" required>
                </label>
            </div>

            <div class="form-row">
                <label>CNIC
                    <input type="text" name="cnic" value="<?= old('cnic') ?>" placeholder="41303-1234567-1" required>
                </label>
                <label>City
                    <select name="city_id" required>
                        <option value="">Choose city</option>
                        <?php foreach ($cities as $city): ?>
                            <option value="<?= (int)$city['id'] ?>" <?= old('city_id') == $city['id'] ? 'selected' : '' ?>>
                                <?= e($city['city_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <label>Address
                <input type="text" name="address" value="<?= old('address') ?>" required>
            </label>

            <label id="businessField">Business name (optional)
                <input type="text" name="business_name" value="<?= old('business_name') ?>">
            </label>

            <div class="form-row">
                <label>Password
                    <input type="password" name="password" required minlength="8">
                </label>
                <label>Confirm password
                    <input type="password" name="confirm_password" required minlength="8">
                </label>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Create account</button>
            <p class="muted center">Already have an account? <a href="login.php" class="link">Log in</a></p>
        </form>
    </div>
</div>
</section>

<script>
    // Show "Business name" only when Owner is selected
    const roleSelect = document.getElementById('role');
    const businessField = document.getElementById('businessField');

    function toggleBusiness() {
        businessField.style.display = (roleSelect.value === 'owner') ? 'flex' : 'none';
    }
    roleSelect.addEventListener('change', toggleBusiness);
    toggleBusiness();
</script>

<?php require "../templates/footer.php"; ?>
