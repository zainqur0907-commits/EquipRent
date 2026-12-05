<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login(['owner']);

$pageTitle = "My Equipment";
$ownerId   = (int)$_SESSION['user_id'];

// Is this owner verified by the admin?
$stmt = $pdo->prepare("SELECT verification_status FROM owner_profiles WHERE user_id = ?");
$stmt->execute([$ownerId]);
$verification = $stmt->fetchColumn();

// All listings of this owner + cover image + how many bookings each has
$stmt = $pdo->prepare("
    SELECT e.id, e.title, e.daily_price, e.condition_status, e.is_active,
           c.name AS category, i.image_path,
           COUNT(b.id) AS total_bookings
    FROM equipment e
    JOIN categories c ON c.id = e.category_id
    LEFT JOIN equipment_images i ON i.equipment_id = e.id AND i.is_primary = 1
    LEFT JOIN bookings b ON b.equipment_id = e.id
    WHERE e.owner_id = ?
    GROUP BY e.id, e.title, e.daily_price, e.condition_status, e.is_active, c.name, i.image_path
    ORDER BY e.created_at DESC, e.id DESC
");
$stmt->execute([$ownerId]);
$items = $stmt->fetchAll();

$statusLabels = [
    'available'         => 'Available',
    'rented'            => 'Rented',
    'under_maintenance' => 'Under maintenance',
    'unavailable'       => 'Unavailable',
];

require "../templates/header.php";
?>

<section class="container section">
    <div class="page-head">
        <div>
            <h1>My equipment</h1>
            <p class="muted">Your listings, their status and how often they are booked.</p>
        </div>
        <?php if ($verification === 'verified'): ?>
            <a href="equipment_form.php" class="btn btn-primary"><?= icon('plus', 16) ?> Add equipment</a>
        <?php endif; ?>
    </div>

    <?php if ($verification !== 'verified'): ?>
        <div class="alert alert-error">
            Your owner account is <strong><?= e($verification ?: 'not set up') ?></strong>.
            You can add listings after the admin verifies your account.
        </div>
    <?php endif; ?>

    <?php $flash = flash_get(); ?>
    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
            <ul><?php foreach ($flash['messages'] as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <?php if (!$items): ?>
        <div class="empty-box">
            <span class="empty-icon"><?= icon('package', 26) ?></span>
            <h2>No listings yet</h2>
            <p>Add your first item with photos, price and deposit.</p>
            <?php if ($verification === 'verified'): ?><a href="equipment_form.php" class="btn btn-primary">Add equipment</a><?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Photo</th>
                        <th>Equipment</th>
                        <th>Price / day</th>
                        <th>Status</th>
                        <th>Bookings</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr class="<?= $item['is_active'] ? '' : 'row-hidden' ?>">
                            <td>
                                <div class="thumb-sm">
                                    <?= icon(category_icon($item['category']), 18) ?>
                                    <?php if ($item['image_path']): ?>
                                        <img src="assets/uploads/equipment/<?= e(basename($item['image_path'])) ?>" alt=""
                                             onerror="this.remove()">
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <a href="equipment.php?id=<?= (int)$item['id'] ?>" class="link"><?= e($item['title']) ?></a>
                                <div class="muted"><?= e($item['category']) ?><?= $item['is_active'] ? '' : ' · Hidden' ?></div>
                            </td>
                            <td><?= money($item['daily_price']) ?></td>
                            <td><?= e($statusLabels[$item['condition_status']] ?? $item['condition_status']) ?></td>
                            <td><?= (int)$item['total_bookings'] ?></td>
                            <td class="actions">
                                <?php if ($verification === 'verified'): ?>
                                    <a href="equipment_form.php?id=<?= (int)$item['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                                <?php endif; ?>

                                <form method="POST" action="equipment_delete.php" class="inline-form"
                                      onsubmit="return confirm('Are you sure?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                                    <?php if ($item['is_active']): ?>
                                        <input type="hidden" name="action" value="delete">
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    <?php else: ?>
                                        <input type="hidden" name="action" value="restore">
                                        <button type="submit" class="btn btn-outline btn-sm">Show again</button>
                                    <?php endif; ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require "../templates/footer.php"; ?>
