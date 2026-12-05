<?php
// Is anyone logged in?
function is_logged_in()
{
    return isset($_SESSION['user_id']);
}

// Gate for protected pages: not logged in -> go to login page.
// If roles are given, the user's role must be one of them.
function require_login($roles = [])
{
    global $pdo;

    if (!is_logged_in()) {
        header("Location: login.php");
        exit;
    }

    // If the admin suspended this user while they were logged in, log them out now
    if (isset($pdo)) {
        $stmt = $pdo->prepare("SELECT status FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        if ($stmt->fetchColumn() !== 'active') {
            $_SESSION = [];
            session_destroy();
            header("Location: login.php");
            exit;
        }
    }

    if (!empty($roles) && !in_array($_SESSION['user_role'], $roles, true)) {
        http_response_code(403);
        die("403 - You are not allowed to open this page.");
    }
}
?>
