<?php
// ---------- One equipment card (used by the Home page and the Browse page) ----------
// Before including this file, the page sets $item with these keys:
//   id, title, category, city, daily_price, security_deposit
//   optional: condition_status, image_path, brand, avg_rating, review_count

$cardStatus = [
    'available'         => ['Available',         'status-available'],
    'rented'            => ['Rented',            'status-rented'],
    'under_maintenance' => ['Under Maintenance', 'status-maintenance'],
    'unavailable'       => ['Unavailable',       'status-unavailable'],
];
$cardLabel = $cardStatus[$item['condition_status'] ?? 'available'] ?? ['Unknown', 'status-unavailable'];
$cardImg   = !empty($item['image_path']) ? 'assets/uploads/equipment/' . basename($item['image_path']) : '';
$cardUrl   = 'equipment.php?id=' . (int)$item['id'];
?>
<article class="equipment-card">
    <a href="<?= $cardUrl ?>" class="equipment-thumb" aria-label="<?= e($item['title']) ?>">
        <!-- Placeholder (shown when there is no photo, or the photo file is missing) -->
        <span class="thumb-icon"><?= icon(category_icon($item['category']), 28) ?></span>
        <span><?= e($item['category']) ?></span>
        <?php if ($cardImg): ?>
            <img src="<?= e($cardImg) ?>" alt="<?= e($item['title']) ?>" loading="lazy" onerror="this.remove()">
        <?php endif; ?>
        <span class="status-badge <?= e($cardLabel[1]) ?>"><?= e($cardLabel[0]) ?></span>
    </a>

    <div class="equipment-body">
        <span class="card-cat"><?= e($item['category']) ?></span>
        <h3><a href="<?= $cardUrl ?>"><?= e($item['title']) ?></a></h3>
        <div class="card-meta">
            <?= icon('map-pin', 14) ?> <?= e($item['city']) ?>
            <?php if (!empty($item['brand'])): ?> · <?= e($item['brand']) ?><?php endif; ?>
        </div>

        <div class="card-foot">
            <div>
                <p class="price"><?= money($item['daily_price']) ?> <small>/ day</small></p>
                <p class="muted" style="font-size:0.8rem;">Deposit <?= money($item['security_deposit']) ?></p>
            </div>
            <?php if (!empty($item['review_count'])): ?>
                <span class="card-rating" title="<?= (int)$item['review_count'] ?> review(s)">
                    <?= icon('star', 14) ?> <?= number_format((float)$item['avg_rating'], 1) ?>
                </span>
            <?php else: ?>
                <span class="muted" style="font-size:0.78rem;">New</span>
            <?php endif; ?>
        </div>
    </div>
</article>
