<?php
// Admin section menu - shown at the top of every admin page
$adminTabs = [
    'admin.php'            => ['dashboard', 'Overview'],
    'admin_owners.php'     => ['shield',    'Owners'],
    'admin_users.php'      => ['users',     'Users'],
    'admin_categories.php' => ['folder',    'Categories'],
    'admin_bookings.php'   => ['card',      'Bookings & Payments'],
    'admin_logs.php'       => ['activity',  'Audit Log'],
];
$adminHere = basename($_SERVER['PHP_SELF']);
?>
<nav class="admin-nav" aria-label="Admin sections">
    <?php foreach ($adminTabs as $adminFile => [$adminIcon, $adminText]): ?>
        <a href="<?= $adminFile ?>" class="<?= $adminHere === $adminFile ? 'active' : '' ?>"
           <?= $adminHere === $adminFile ? 'aria-current="page"' : '' ?>><?= icon($adminIcon, 16) ?> <?= e($adminText) ?></a>
    <?php endforeach; ?>
</nav>
