<?php
// ---------- Data the navbar needs ----------
$hdrPage = basename($_SERVER['PHP_SELF']);          // e.g. "browse.php" -> used for the active link
$hdrLoggedIn  = isset($_SESSION['user_id']);
$hdrRole        = $_SESSION['user_role'] ?? '';

// Main links for each role: [file, label]
$hdrLinks = [['index.php', 'Home'], ['browse.php', 'Browse Equipment']];
if ($hdrRole === 'customer') {
    $hdrLinks[] = ['my_bookings.php', 'My Bookings'];
} elseif ($hdrRole === 'owner') {
    $hdrLinks[] = ['owner_bookings.php', 'Requests'];
    $hdrLinks[] = ['my_equipment.php', 'My Equipment'];
    $hdrLinks[] = ['earnings.php', 'Earnings'];
} elseif ($hdrRole === 'admin') {
    $hdrLinks = [['admin.php', 'Overview'], ['admin_owners.php', 'Owners'], ['admin_users.php', 'Users'],
                 ['admin_bookings.php', 'Bookings'], ['browse.php', 'Listings']];
}

// Unread notifications for the bell
$hdrUnread = 0;
if ($hdrLoggedIn && isset($pdo)) {
    $hdrStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $hdrStmt->execute([$_SESSION['user_id']]);
    $hdrUnread = (int)$hdrStmt->fetchColumn();
}

// Initials for the round avatar, e.g. "Zain Ahmed" -> "ZA"
$hdrInitials = '';
if ($hdrLoggedIn) {
    foreach (array_slice(preg_split('/\s+/', trim($_SESSION['user_name'])), 0, 2) as $hdrPart) {
        $hdrInitials .= mb_strtoupper(mb_substr($hdrPart, 0, 1));
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? 'EquipRent') ?> | EquipRent</title>
    <meta name="description" content="EquipRent - rent cameras, laptops, generators and more from verified owners in Pakistan.">
    <!-- Inter font (if there is no internet, the site falls back to the system font) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="page-<?= e(basename($hdrPage, '.php')) ?>">

<a href="#main" class="skip-link">Skip to content</a>

<header class="navbar">
    <div class="container nav-inner">
        <a href="<?= $hdrRole === 'admin' ? 'admin.php' : 'index.php' ?>" class="logo" aria-label="EquipRent home">
            <span class="logo-mark"><?= icon('logo', 18) ?></span>
            <span>Equip<span class="logo-accent">Rent</span></span>
        </a>

        <nav class="nav-links" id="navLinks" aria-label="Main menu">
            <?php foreach ($hdrLinks as [$hdrFile, $hdrLabel]): ?>
                <a href="<?= $hdrFile ?>" class="nav-link <?= $hdrPage === $hdrFile ? 'is-active' : '' ?>"
                   <?= $hdrPage === $hdrFile ? 'aria-current="page"' : '' ?>><?= e($hdrLabel) ?></a>
            <?php endforeach; ?>

            <?php if (!$hdrLoggedIn): ?>
                <a href="register.php?role=owner" class="nav-link nav-cta-link">List your equipment</a>
            <?php endif; ?>
        </nav>

        <div class="nav-actions">
            <?php if ($hdrLoggedIn): ?>
                <a href="notifications.php" class="icon-btn bell <?= $hdrPage === 'notifications.php' ? 'is-active' : '' ?>"
                   aria-label="Notifications<?= $hdrUnread ? " ($hdrUnread unread)" : '' ?>">
                    <?= icon('bell', 20) ?>
                    <?php if ($hdrUnread): ?><span class="bell-count"><?= $hdrUnread > 9 ? '9+' : $hdrUnread ?></span><?php endif; ?>
                </a>

                <!-- User menu: <details> opens/closes without any JavaScript -->
                <details class="user-menu">
                    <summary aria-label="Account menu">
                        <span class="avatar"><?= e($hdrInitials) ?></span>
                        <span class="user-name"><?= e($_SESSION['user_name']) ?></span>
                        <?= icon('chevron-down', 16) ?>
                    </summary>
                    <div class="dropdown">
                        <div class="dropdown-head">
                            <strong><?= e($_SESSION['user_name']) ?></strong>
                            <span class="role-pill role-<?= e($hdrRole) ?>"><?= e(ucfirst($hdrRole)) ?></span>
                        </div>
                        <a href="dashboard.php"><?= icon('dashboard') ?> Dashboard</a>
                        <a href="profile.php"><?= icon('user') ?> My profile</a>
                        <a href="notifications.php"><?= icon('bell') ?> Notifications
                            <?php if ($hdrUnread): ?><span class="count-pill"><?= $hdrUnread ?></span><?php endif; ?></a>
                        <?php if ($hdrRole === 'owner'): ?>
                            <a href="equipment_form.php"><?= icon('plus') ?> Add equipment</a>
                        <?php elseif ($hdrRole === 'admin'): ?>
                            <a href="admin_categories.php"><?= icon('folder') ?> Categories</a>
                            <a href="admin_logs.php"><?= icon('activity') ?> Audit log</a>
                        <?php endif; ?>
                        <a href="logout.php" class="dropdown-danger"><?= icon('log-out') ?> Log out</a>
                    </div>
                </details>
            <?php else: ?>
                <a href="login.php" class="nav-link nav-login <?= $hdrPage === 'login.php' ? 'is-active' : '' ?>">Log in</a>
                <a href="register.php" class="btn btn-primary btn-sm">Sign up</a>
            <?php endif; ?>

            <button class="menu-toggle icon-btn" id="menuToggle" aria-label="Open menu"
                    aria-expanded="false" aria-controls="navLinks"><?= icon('menu', 22) ?></button>
        </div>
    </div>
</header>

<main id="main">
