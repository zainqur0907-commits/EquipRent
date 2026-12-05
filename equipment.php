<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

// ---------- 1. Validate the id from the URL ----------
// Accepts only a whole number >= 1. Anything else (abc, -5, 1.5, empty) becomes false.
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

$item = false;
if ($id !== false) {
    // ---------- 2. Load the equipment (same visibility rules as the browse page) ----------
    $stmt = $pdo->prepare("
        SELECT e.id, e.title, e.description, e.brand, e.model,
               e.daily_price, e.security_deposit, e.late_fee_per_day,
               e.condition_status,
               c.id AS category_id, c.name AS category, ci.city_name AS city, ci.province,
               op.business_name, op.verification_status,
               u.name AS owner_name, u.created_at AS owner_since
        FROM equipment e
        JOIN categories c      ON c.id = e.category_id
        JOIN cities ci         ON ci.id = e.city_id
        JOIN owner_profiles op ON op.user_id = e.owner_id
        JOIN users u           ON u.id = e.owner_id
        WHERE e.id = ?
          AND e.is_active = 1
          AND c.is_active = 1
          AND op.verification_status = 'verified'
    ");
    $stmt->execute([$id]);
    $item = $stmt->fetch();   // false if no row found
}

// ---------- 3. Not found? Show a proper 404 page and stop ----------
if (!$item) {
    http_response_code(404);
    $pageTitle = "Equipment not found";
    require "../templates/header.php";
    ?>
    <section class="container section">
        <div class="empty-box">
            <span class="empty-icon"><?= icon('package', 26) ?></span>
            <h1>Equipment not found</h1>
            <p class="muted">This listing does not exist or is no longer available.</p>
            <a href="browse.php" class="btn btn-primary">Back to Browse</a>
        </div>
    </section>
    <?php
    require "../templates/footer.php";
    exit;
}

// ---------- 4. Images (main image first) ----------
$stmt = $pdo->prepare("SELECT image_path FROM equipment_images
                       WHERE equipment_id = ? ORDER BY is_primary DESC, id");
$stmt->execute([$id]);
$images = $stmt->fetchAll();

// ---------- 5. Rating summary + latest reviews ----------
// reviews has no equipment_id, so we go reviews -> bookings -> equipment
// Rating summary comes from our VIEW (v_equipment_stats) - no JOIN needed here
$stmt = $pdo->prepare("
    SELECT review_count AS total, avg_rating AS average
    FROM v_equipment_stats
    WHERE equipment_id = ?
");
$stmt->execute([$id]);
$summary = $stmt->fetch();

$stmt = $pdo->prepare("
    SELECT r.rating, r.comment, r.created_at, u.name AS customer
    FROM reviews r
    JOIN bookings b ON b.id = r.booking_id
    JOIN users u    ON u.id = b.customer_id
    WHERE b.equipment_id = ?
    ORDER BY r.created_at DESC
    LIMIT 10
");
$stmt->execute([$id]);
$reviews = $stmt->fetchAll();

// ---------- Dates already taken (confirmed or active bookings only) ----------
// Pending requests do NOT reserve equipment, so they are not listed here.
$stmt = $pdo->prepare("
    SELECT start_date, end_date
    FROM bookings
    WHERE equipment_id = ?
      AND status IN ('confirmed', 'active')
      AND end_date >= CURDATE()
    ORDER BY start_date
");
$stmt->execute([$id]);
$booked = $stmt->fetchAll();

// ---------- Related equipment: same category, other items (for "You may also like") ----------
$stmt = $pdo->prepare("
    SELECT e.id, e.title, e.brand, e.daily_price, e.security_deposit, e.condition_status,
           c.name AS category, ci.city_name AS city, i.image_path,
           rt.avg_rating, rt.review_count
    FROM equipment e
    JOIN categories c      ON c.id = e.category_id
    JOIN cities ci         ON ci.id = e.city_id
    JOIN owner_profiles op ON op.user_id = e.owner_id
    LEFT JOIN equipment_images i ON i.equipment_id = e.id AND i.is_primary = 1
    LEFT JOIN (
        SELECT b.equipment_id, AVG(r.rating) AS avg_rating, COUNT(*) AS review_count
        FROM reviews r JOIN bookings b ON b.id = r.booking_id
        GROUP BY b.equipment_id
    ) rt ON rt.equipment_id = e.id
    WHERE e.category_id = ? AND e.id <> ?
      AND e.is_active = 1 AND c.is_active = 1 AND op.verification_status = 'verified'
    ORDER BY (e.condition_status = 'available') DESC, e.created_at DESC
    LIMIT 4
");
$stmt->execute([$item['category_id'], $id]);
$related = $stmt->fetchAll();

$statusLabels = [
    'available'         => ['Available',         'status-available'],
    'rented'            => ['Rented',            'status-rented'],
    'under_maintenance' => ['Under Maintenance', 'status-maintenance'],
    'unavailable'       => ['Unavailable',       'status-unavailable'],
];
$label    = $statusLabels[$item['condition_status']] ?? ['Unknown', 'status-unavailable'];
$ownerName = $item['business_name'] ?: $item['owner_name'];

$pageTitle = $item['title'];
require "../templates/header.php";
?>

<section class="container section">
    <?php $flash = flash_get(); ?>
    <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?>">
            <ul>
                <?php foreach ($flash['messages'] as $msg): ?>
                    <li><?= e($msg) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <nav class="breadcrumb" aria-label="Breadcrumb">
        <a href="index.php" class="link">Home</a> <?= icon('chevron-right', 14) ?>
        <a href="browse.php" class="link">Browse</a> <?= icon('chevron-right', 14) ?>
        <a href="browse.php?category=<?= (int)$item['category_id'] ?>" class="link"><?= e($item['category']) ?></a> <?= icon('chevron-right', 14) ?>
        <span class="muted"><?= e($item['title']) ?></span>
    </nav>

    <div class="detail-layout">

        <!-- LEFT: gallery + description + reviews -->
        <div class="detail-main">

            <div class="gallery">
                <div class="gallery-main" id="galleryMain">
                    <span class="gallery-fallback">
                        <span class="thumb-icon"><?= icon(category_icon($item['category']), 40) ?></span>
                        <?= e($item['category']) ?>
                    </span>
                    <?php if ($images): ?>
                        <img id="mainImage"
                             src="assets/uploads/equipment/<?= e(basename($images[0]['image_path'])) ?>"
                             alt="<?= e($item['title']) ?>"
                             onerror="this.style.display='none'">
                    <?php endif; ?>
                    <span class="status-badge <?= e($label[1]) ?>"><?= e($label[0]) ?></span>
                </div>

                <?php if (count($images) > 1): ?>
                    <div class="gallery-thumbs">
                        <?php foreach ($images as $img): ?>
                            <?php $src = 'assets/uploads/equipment/' . basename($img['image_path']); ?>
                            <img src="<?= e($src) ?>" alt="" class="thumb"
                                 data-full="<?= e($src) ?>" onerror="this.style.display='none'">
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="detail-card">
                <span class="badge"><?= e($item['category']) ?></span>
                <h1><?= e($item['title']) ?></h1>
                <p class="card-meta">
                    <?= icon('map-pin', 15) ?> <?= e($item['city']) ?>, <?= e($item['province']) ?>
                </p>

                <p class="rating-line">
                    <?php if ((int)$summary['total'] > 0): ?>
                        <span class="stars">★</span>
                        <strong><?= number_format((float)$summary['average'], 1) ?></strong>
                        <span class="muted">(<?= (int)$summary['total'] ?> review<?= (int)$summary['total'] === 1 ? '' : 's' ?>)</span>
                    <?php else: ?>
                        <span class="muted">No reviews yet</span>
                    <?php endif; ?>
                </p>

                <div class="spec-list">
                    <div class="spec"><span>Category</span><strong><?= e($item['category']) ?></strong></div>
                    <?php if ($item['brand']): ?><div class="spec"><span>Brand</span><strong><?= e($item['brand']) ?></strong></div><?php endif; ?>
                    <?php if ($item['model']): ?><div class="spec"><span>Model</span><strong><?= e($item['model']) ?></strong></div><?php endif; ?>
                    <div class="spec"><span>Location</span><strong><?= e($item['city']) ?></strong></div>
                    <div class="spec"><span>Status</span><strong><?= e($label[0]) ?></strong></div>
                </div>

                <h2>Description</h2>
                <p><?= nl2br(e($item['description'])) ?></p>
            </div>

            <div class="detail-card">
                <h2>Reviews</h2>
                <?php if (!$reviews): ?>
                    <p class="muted">Nobody has reviewed this equipment yet.</p>
                <?php else: ?>
                    <?php foreach ($reviews as $rev): ?>
                        <div class="review">
                            <div>
                                <strong><?= e($rev['customer']) ?></strong>
                                <span class="stars"><?= str_repeat('★', (int)$rev['rating']) ?></span><span class="stars-off"><?= str_repeat('★', 5 - (int)$rev['rating']) ?></span>
                            </div>
                            <?php if ($rev['comment']): ?>
                                <p><?= nl2br(e($rev['comment'])) ?></p>
                            <?php endif; ?>
                            <p class="muted"><?= e(date('d M Y', strtotime($rev['created_at']))) ?></p>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- RIGHT: price box + owner -->
        <aside class="detail-side">
            <div class="detail-card price-box">
                <p class="price"><?= money($item['daily_price']) ?> <small>/ day</small></p>
                <ul class="price-list">
                    <li><span>Security deposit</span><strong><?= money($item['security_deposit']) ?></strong></li>
                    <li><span>Late fee per day</span><strong><?= money($item['late_fee_per_day']) ?></strong></li>
                </ul>
                <p class="muted">The deposit is refundable after return, minus any damage or late charges.</p>

                <?php if ($item['condition_status'] !== 'available'): ?>
    <div class="alert alert-error">
        This equipment is currently <strong><?= e(strtolower($label[0])) ?></strong> and cannot be booked.
    </div>

<?php elseif (!is_logged_in()): ?>
    <a href="login.php" class="btn btn-primary btn-block">Log in to book</a>
    <p class="muted center">No account? <a href="register.php" class="link">Sign up</a></p>

<?php elseif ($_SESSION['user_role'] !== 'customer'): ?>
    <div class="alert alert-error">Only customer accounts can book equipment.</div>

<?php else: ?>
    <form method="POST" action="book.php" class="form" id="bookingForm">
        <?= csrf_field() ?>
        <input type="hidden" name="equipment_id" value="<?= (int)$item['id'] ?>">

        <label>Start date
            <input type="date" name="start_date" id="startDate" min="<?= date('Y-m-d') ?>" required>
        </label>
        <label>End date
            <input type="date" name="end_date" id="endDate" min="<?= date('Y-m-d') ?>" required>
        </label>
        <label>Note for the owner (optional)
            <input type="text" name="customer_note" maxlength="255">
        </label>

        <div class="cost-box" id="costBox"
             data-price="<?= e($item['daily_price']) ?>"
             data-deposit="<?= e($item['security_deposit']) ?>"
             data-booked="<?= e(json_encode($booked)) ?>">
            <p class="muted" id="costHint">Select your dates to see the cost.</p>
            <ul class="price-list" id="costList" hidden>
                <li><span id="daysLabel">Rental days</span><strong id="daysValue"></strong></li>
                <li><span>Rental cost</span><strong id="rentalValue"></strong></li>
                <li><span>Security deposit</span><strong id="depositValue"></strong></li>
                <li class="total-row"><span>Total to pay</span><strong id="totalValue"></strong></li>
            </ul>
        </div>

        <button type="submit" id="bookBtn" class="btn btn-primary btn-block" disabled>Request booking</button>
    </form>

    <?php if ($booked): ?>
        <div class="booked-note">
            <strong>Already booked:</strong>
            <?php foreach ($booked as $b): ?>
                <div><?= e(date('d M Y', strtotime($b['start_date']))) ?> to <?= e(date('d M Y', strtotime($b['end_date']))) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>
            </div>

            <div class="detail-card">
                <h2>Owner</h2>
                <div class="owner-row">
                    <span class="avatar"><?= e(mb_strtoupper(mb_substr($ownerName, 0, 1))) ?></span>
                    <div>
                        <strong><?= e($ownerName) ?></strong>
                        <p class="muted">Member since <?= e(date('M Y', strtotime($item['owner_since']))) ?></p>
                    </div>
                </div>
                <ul class="trust-list">
                    <li><?= icon('shield', 16) ?> Identity verified by EquipRent</li>
                    <li><?= icon('calendar', 16) ?> Dates confirmed only after a clash check</li>
                    <li><?= icon('wallet', 16) ?> Refundable security deposit</li>
                </ul>
            </div>
        </aside>
    </div>

    <?php if ($related): ?>
        <div class="section-head" style="margin-top:44px;">
            <div>
                <span class="eyebrow">More in <?= e($item['category']) ?></span>
                <h2>You may also like</h2>
            </div>
            <a href="browse.php?category=<?= (int)$item['category_id'] ?>" class="btn btn-outline btn-sm">See all <?= icon('arrow-right', 16) ?></a>
        </div>
        <div class="equipment-grid">
            <?php foreach ($related as $item): ?>
                <?php require "../templates/equipment_card.php"; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<script>
    // Click a small thumbnail -> show it in the big image area
    const mainImage = document.getElementById('mainImage');
    document.querySelectorAll('.gallery-thumbs .thumb').forEach(function (thumb) {
        thumb.addEventListener('click', function () {
            if (mainImage) {
                mainImage.style.display = 'block';
                mainImage.src = thumb.dataset.full;
            }
        });
    });
</script>

<script>
// Live cost calculation for the booking form
(function () {
    const form = document.getElementById('bookingForm');
    if (!form) return;                         // not shown to guests or owners

    const startEl = document.getElementById('startDate');
    const endEl   = document.getElementById('endDate');
    const box     = document.getElementById('costBox');
    const hint    = document.getElementById('costHint');
    const list    = document.getElementById('costList');
    const btn     = document.getElementById('bookBtn');

    const price   = parseFloat(box.dataset.price);
    const deposit = parseFloat(box.dataset.deposit);
    const booked  = JSON.parse(box.dataset.booked);   // [{start_date, end_date}, ...]

    function money(n) {
        return 'Rs. ' + Math.round(n).toLocaleString('en-US');
    }

    // "2026-12-10" -> milliseconds in UTC (UTC avoids daylight-saving surprises)
    function toUTC(str) {
        const p = str.split('-').map(Number);
        return Date.UTC(p[0], p[1] - 1, p[2]);
    }

    function showMessage(text) {
        hint.textContent = text;
        hint.hidden = false;
        list.hidden = true;
        btn.disabled = true;
    }

    function update() {
        const s = startEl.value;
        const e = endEl.value;

        if (s) endEl.min = s;                    // end date cannot be before start date

        if (!s || !e) { showMessage('Select your dates to see the cost.'); return; }

        const days = Math.round((toUTC(e) - toUTC(s)) / 86400000) + 1;   // both days count
        if (days > 30) { showMessage('Maximum rental period is 30 days.'); return; }

        // Warn if the chosen dates overlap an already confirmed booking.
        // (Date strings in YYYY-MM-DD form compare correctly as text.)
        const clash = booked.some(b => s <= b.end_date && e >= b.start_date);
        if (clash) { showMessage('These dates overlap an existing booking. Please choose other dates.'); return; }

        const rental = price * days;
        document.getElementById('daysValue').textContent    = days + (days === 1 ? ' day' : ' days');
        document.getElementById('rentalValue').textContent  = money(price) + ' × ' + days + ' = ' + money(rental);
        document.getElementById('depositValue').textContent = money(deposit);
        document.getElementById('totalValue').textContent   = money(rental + deposit);

        hint.hidden = true;
        list.hidden = false;
        btn.disabled = false;
    }

    startEl.addEventListener('change', update);
    endEl.addEventListener('change', update);
})();
</script>
<?php require "../templates/footer.php"; ?>