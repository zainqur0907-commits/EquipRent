<?php
// Start the session once, for every page that includes this file
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Safe output: turns < > " ' & into harmless text (stops XSS attacks)
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Shows money the Pakistani way: Rs. 1,500
function money($amount)
{
    return 'Rs. ' . number_format((float)$amount);
}

// ---------- CSRF protection ----------
// Creates one secret token per session and puts it in a hidden form field
function csrf_field()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return '<input type="hidden" name="csrf_token" value="' . $_SESSION['csrf_token'] . '">';
}

// Checks that the submitted form carried the same secret token
function csrf_check()
{
    $sent = $_POST['csrf_token'] ?? '';
    return !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $sent);
}

// Re-fills a form field after an error, so the user doesn't retype everything
function old($field)
{
    return e($_POST[$field] ?? '');
}
// ---------- Flash messages (shown once, after a redirect) ----------
function flash_set($type, $messages)
{
    $_SESSION['flash'] = ['type' => $type, 'messages' => (array)$messages];
}

function flash_get()
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);      // so it appears only once
    return $flash;
}

// SVG icons used by the templates (icon('search'), category_icon(...))
require_once __DIR__ . '/icons.php';
?>
