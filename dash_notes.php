<?php // Small "latest notifications" panel used on the dashboards. Needs $latestNotes. ?>
<div class="panel">
    <div class="panel-head">
        <h2>Notifications</h2>
        <a href="notifications.php" class="link">See all</a>
    </div>
    <?php if (!$latestNotes): ?>
        <div class="panel-empty"><p>You're all caught up.</p></div>
    <?php else: ?>
        <ul class="item-list compact">
            <?php foreach ($latestNotes as $n): ?>
                <li>
                    <span class="item-icon"><?= icon('bell', 16) ?></span>
                    <a href="notifications.php?open=<?= (int)$n['id'] ?>" class="item-main">
                        <strong><?= e($n['title']) ?></strong>
                        <span class="muted"><?= e(mb_strimwidth($n['message'], 0, 70, '…')) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>
