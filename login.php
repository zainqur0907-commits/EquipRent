<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

$pageTitle = "Login";
$error = "";

// Already logged in? No need to see the login form again
if (is_logged_in()) {
    header("Location: dashboard.php");
    exit;
}

// Email remembered in a cookie from last time (if the user ticked the box)
$rememberedEmail = $_COOKIE['remember_email'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (!csrf_check()) {
        $error = "Form expired. Please refresh the page and try again.";
    } elseif ($email === '' || $password === '') {
        $error = "Please enter your email and password.";
    } else {
        // 1) Find the user by email (prepared statement)
        $stmt = $pdo->prepare("SELECT id, name, password_hash, role, status FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // 2) Check the password against the stored hash
        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = "Wrong email or password.";
        } elseif ($user['status'] === 'suspended') {
            $error = "Your account has been suspended. Please contact the admin.";
        } else {
            // 3) Success: give a fresh session ID and remember who this is
            session_regenerate_id(true);
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_role'] = $user['role'];

            // 4) "Remember my email" cookie for 30 days (only the email, never the password)
            if (!empty($_POST['remember'])) {
                setcookie('remember_email', $email, [
                    'expires'  => time() + 60 * 60 * 24 * 30,
                    'path'     => '/',
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            } else {
                setcookie('remember_email', '', ['expires' => time() - 3600, 'path' => '/']);
            }

            // 5) Record the login in the audit log
            $stmt = $pdo->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, ip_address)
                VALUES (?, 'login', 'users', ?, ?)
            ");
            $stmt->execute([$user['id'], $user['id'], $_SERVER['REMOTE_ADDR'] ?? null]);

            header("Location: dashboard.php");
            exit;
        }
    }
}

require "../templates/header.php";
?>

<section class="container section">
    <div class="auth-split">
        <aside class="auth-aside">
            <span class="logo logo-light"><span class="logo-mark"><?= icon('logo', 18) ?></span><span>Equip<span class="logo-accent">Rent</span></span></span>
            <h2>Welcome back to EquipRent</h2>
            <p>Manage your bookings, requests and earnings in one place.</p>
            <ul class="auth-points">
                <li><?= icon('check-circle', 18) ?> Track every booking from request to return</li>
                <li><?= icon('check-circle', 18) ?> Get notified the moment something changes</li>
                <li><?= icon('check-circle', 18) ?> Secure login with encrypted passwords</li>
            </ul>
        </aside>
        <div class="auth-card auth-small">
        <h1>Welcome back</h1>
        <p class="muted">Log in to manage your rentals.</p>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="login.php" class="form">
            <?= csrf_field() ?>

            <label>Email
                <input type="email" name="email" value="<?= e($_POST['email'] ?? $rememberedEmail) ?>" required>
            </label>

            <label>Password
                <input type="password" name="password" required>
            </label>

            <label class="checkbox">
                <input type="checkbox" name="remember" value="1" <?= $rememberedEmail ? 'checked' : '' ?>>
                Remember my email
            </label>

            <button type="submit" class="btn btn-primary btn-block">Log in</button>
            <p class="muted center">New here? <a href="register.php" class="link">Create an account</a></p>
        </form>
    </div>
</div>
</section>

<?php require "../templates/footer.php"; ?>
