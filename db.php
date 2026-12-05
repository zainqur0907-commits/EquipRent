<?php
$host   = "localhost";
$dbname = "equiprent";
$user   = "root";
$pass   = "";

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database connection failed.");
}
// Auto-expire: pending requests whose start date has passed
try {
    $pdo->exec("CALL sp_expire_pending()");
} catch (PDOException $ex) {
    // extras.sql not imported yet - site still works
}
?>
