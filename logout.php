<?php
require "../src/helpers.php";

// Empty the session "locker", delete its cookie, then destroy it
$_SESSION = [];
setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => '/']);
session_destroy();

header("Location: login.php");
exit;
?>
