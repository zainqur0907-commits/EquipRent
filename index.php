<?php
require "../config/db.php";
require "../src/helpers.php";

$pageTitle = "Rent equipment from verified owners";

// Ratings per equipment (reviews -> bookings -> equipment). Reused by the queries below.
$ratingJoin = "LEFT JOIN (
                   SELECT b.equipment_id, AVG(r.rating) AS avg_rating, COUNT(*) AS review_count
                   FROM reviews r JOIN bookings b ON b.id = r.booking_id
                   GROUP BY b.equipment_id
               ) rt ON rt.equipment_id = e.id";

// Same visibility rules as the Browse page: active listing, active category, verified owner
$visible = "e.is_active = 1 AND c.is_active = 1 AND op.verification_status = 'verified'";

// 1) Categories + how many visible listings each one has (JOIN + COUNT + GROUP BY)
$categories = $pdo->query("
    SELECT c.id, c.name, COUNT(op.user_id) AS total
    FROM categories c
    LEFT JOIN equipment e       ON e.category_id = c.id AND e.is_active = 1
    LEFT JOIN owner_profiles op ON op.user_id = e.owner_id AND op.verification_status = 'verified'
    WHERE c.is_active = 1
    GROUP BY c.id, c.name
    ORDER BY c.name
")->fetchAll();

// 2) Featured = most booked available equipment (ties -> best rating)
$featured = $pdo->query("
    SELECT e.id, e.title, e.brand, e.daily_price, e.security_deposit, e.condition_status,
           c.name AS category, ci.city_name AS city, i.image_path,
           rt.avg_rating, rt.review_count,
           (SELECT COUNT(*) FROM bookings b WHERE b.equipment_id = e.id) AS times_booked
    FROM equipment e
    JOIN categories c      ON c.id = e.category_id
    JOIN cities ci         ON ci.id = e.city_id
    JOIN owner_profiles op ON op.user_id = e.owner_id
    LEFT JOIN equipment_images i ON i.equipment_id = e.id AND i.is_primary = 1
    $ratingJoin
    WHERE $visible AND e.condition_status = 'available'
    ORDER BY times_booked DESC, rt.avg_rating DESC, e.id
    LIMIT 4
")->fetchAll();

// 3) Recently added (newest first), skipping the ones already shown as featured
$featuredIds = array_column($featured, 'id') ?: [0];
$in = implode(',', array_map('intval', $featuredIds));      // integers only -> safe in SQL
$latest = $pdo->query("
    SELECT e.id, e.title, e.brand, e.daily_price, e.security_deposit, e.condition_status,
           c.name AS category, ci.city_name AS city, i.image_path,
           rt.avg_rating, rt.review_count
    FROM equipment e
    JOIN categories c      ON c.id = e.category_id
    JOIN cities ci         ON ci.id = e.city_id
    JOIN owner_profiles op ON op.user_id = e.owner_id
    LEFT JOIN equipment_images i ON i.equipment_id = e.id AND i.is_primary = 1
    $ratingJoin
    WHERE $visible AND e.condition_status = 'available' AND e.id NOT IN ($in)
    ORDER BY e.created_at DESC, e.id DESC
    LIMIT 8
")->fetchAll();

// 4) Live numbers for the hero (real data, not hard-coded)
$stats = $pdo->query("
    SELECT
      (SELECT COUNT(*) FROM equipment e JOIN categories c ON c.id = e.category_id
                       JOIN owner_profiles op ON op.user_id = e.owner_id WHERE $visible) AS listings,
      (SELECT COUNT(*) FROM owner_profiles WHERE verification_status = 'verified')       AS owners,
      (SELECT COUNT(DISTINCT city_id) FROM equipment WHERE is_active = 1)                AS cities,
      (SELECT COUNT(*) FROM bookings WHERE status = 'completed')                          AS rentals
")->fetch();

// 5) Real reviews written by customers (shown as testimonials)
$testimonials = $pdo->query("
    SELECT r.rating, r.comment, u.name AS customer, e.title
    FROM reviews r
    JOIN bookings b  ON b.id = r.booking_id
    JOIN users u     ON u.id = b.customer_id
    JOIN equipment e ON e.id = b.equipment_id
    WHERE r.comment IS NOT NULL AND r.comment <> '' AND r.rating >= 4
    ORDER BY r.created_at DESC
    LIMIT 3
")->fetchAll();

// Dropdowns in the hero search
$heroCities = $pdo->query("SELECT DISTINCT ci.id, ci.city_name FROM cities ci
                           JOIN equipment e ON e.city_id = ci.id AND e.is_active = 1
                           ORDER BY ci.city_name")->fetchAll();

require "../templates/header.php";
?>

<!-- ============ HERO ============ -->
<section class="hero">
    <div class="container">
        <span class="hero-eyebrow"><?= icon('shield', 16) ?> Every owner is verified by our team</span>
        <h1>Rent the equipment you need,<br><span class="hl">only for the days you need it.</span></h1>
        <p>Cameras, laptops, generators, sound systems and tools from trusted owners near you. Book online, pay a refundable deposit, return when you are done.</p>

        <form action="browse.php" method="GET" class="search-box" role="search">
            <label class="search-field">
                <?= icon('search', 18) ?>
                <input type="text" name="q" placeholder="What do you need? e.g. Canon camera" aria-label="Search equipment">
            </label>
            <label class="search-field">
                <?= icon('tag', 18) ?>
                <select name="category" aria-label="Category">
                    <option value="0">All categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>"><?= e($cat['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="search-field">
                <?= icon('map-pin', 18) ?>
                <select name="city" aria-label="City">
                    <option value="0">Any city</option>
                    <?php foreach ($heroCities as $ct): ?>
                        <option value="<?= (int)$ct['id'] ?>"><?= e($ct['city_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit" class="btn btn-primary"><?= icon('search', 16) ?> Search</button>
        </form>

        <div class="hero-stats">
            <div><strong><?= (int)$stats['listings'] ?>+</strong><span>Listings</span></div>
            <div><strong><?= (int)$stats['owners'] ?></strong><span>Verified owners</span></div>
            <div><strong><?= (int)$stats['cities'] ?></strong><span>Cities</span></div>
            <div><strong><?= (int)$stats['rentals'] ?></strong><span>Completed rentals</span></div>
        </div>
    </div>
</section>

<!-- ============ CATEGORIES ============ -->
<section class="container section">
    <div class="section-head">
        <div>
            <span class="eyebrow">Categories</span>
            <h2>Browse by category</h2>
        </div>
        <a href="browse.php" class="btn btn-outline btn-sm">View all equipment <?= icon('arrow-right', 16) ?></a>
    </div>
    <div class="category-grid">
        <?php foreach ($categories as $cat): ?>
            <a href="browse.php?category=<?= (int)$cat['id'] ?>" class="category-card">
                <span class="category-icon"><?= icon(category_icon($cat['name']), 22) ?></span>
                <span>
                    <strong><?= e($cat['name']) ?></strong>
                    <span><?= (int)$cat['total'] ?> listing<?= (int)$cat['total'] === 1 ? '' : 's' ?></span>
                </span>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<!-- ============ FEATURED ============ -->
<?php if ($featured): ?>
<section class="container section">
    <div class="section-head">
        <div>
            <span class="eyebrow">Popular</span>
            <h2>Most rented equipment</h2>
            <p>Customers' favourite picks right now.</p>
        </div>
    </div>
    <div class="equipment-grid">
        <?php foreach ($featured as $item): ?>
            <?php require "../templates/equipment_card.php"; ?>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- ============ HOW IT WORKS ============ -->
<section class="band" id="how-it-works">
    <div class="container section">
        <div class="section-head">
            <div>
                <span class="eyebrow">How it works</span>
                <h2>Rent in four simple steps</h2>
            </div>
        </div>
        <div class="steps">
            <div class="step">
                <span class="step-icon"><?= icon('search', 22) ?></span>
                <h3>Find</h3>
                <p>Search by name, category, city, price or the exact dates you need it.</p>
            </div>
            <div class="step">
                <span class="step-icon"><?= icon('calendar', 22) ?></span>
                <h3>Request</h3>
                <p>Pick your dates and see the full cost - rent plus refundable deposit - before you book.</p>
            </div>
            <div class="step">
                <span class="step-icon"><?= icon('truck', 22) ?></span>
                <h3>Pick up</h3>
                <p>The owner confirms, you collect the equipment on the start date and pay in person or online.</p>
            </div>
            <div class="step">
                <span class="step-icon"><?= icon('rotate', 22) ?></span>
                <h3>Return</h3>
                <p>Return it on time and get your deposit back. Then leave a review for the next renter.</p>
            </div>
        </div>
    </div>
</section>

<!-- ============ RECENTLY ADDED ============ -->
<?php if ($latest): ?>
<section class="container section">
    <div class="section-head">
        <div>
            <span class="eyebrow">Fresh listings</span>
            <h2>Recently added</h2>
        </div>
        <a href="browse.php" class="btn btn-outline btn-sm">Browse all <?= icon('arrow-right', 16) ?></a>
    </div>
    <div class="equipment-grid">
        <?php foreach ($latest as $item): ?>
            <?php require "../templates/equipment_card.php"; ?>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- ============ WHY EQUIPRENT ============ -->
<section class="band" id="why-equiprent">
    <div class="container section">
        <div class="section-head">
            <div>
                <span class="eyebrow">Why EquipRent</span>
                <h2>Built for safe, fair rentals</h2>
            </div>
        </div>
        <div class="feature-grid">
            <div class="feature">
                <span class="step-icon"><?= icon('shield', 22) ?></span>
                <h3>Verified owners only</h3>
                <p>Owners submit their CNIC and are approved by an admin before any listing goes live.</p>
            </div>
            <div class="feature">
                <span class="step-icon"><?= icon('calendar', 22) ?></span>
                <h3>No double bookings</h3>
                <p>Dates are checked for clashes at the moment the owner confirms, so a date is never sold twice.</p>
            </div>
            <div class="feature">
                <span class="step-icon"><?= icon('wallet', 22) ?></span>
                <h3>Clear, upfront pricing</h3>
                <p>Daily price, deposit and late fee are shown before you book. No hidden charges.</p>
            </div>
            <div class="feature">
                <span class="step-icon"><?= icon('rotate', 22) ?></span>
                <h3>Refundable deposit</h3>
                <p>Your deposit comes back on return, minus only real damage or late days.</p>
            </div>
            <div class="feature">
                <span class="step-icon"><?= icon('bell', 22) ?></span>
                <h3>Instant updates</h3>
                <p>Get notified when your request is confirmed, picked up or completed.</p>
            </div>
            <div class="feature">
                <span class="step-icon"><?= icon('star', 22) ?></span>
                <h3>Honest reviews</h3>
                <p>Only customers who actually completed a rental can leave a review.</p>
            </div>
        </div>
    </div>
</section>

<!-- ============ FOR CUSTOMERS / FOR OWNERS ============ -->
<section class="container section">
    <div class="audience-grid">
        <div class="audience">
            <span class="eyebrow">For customers</span>
            <h3>Use it today, skip the big purchase</h3>
            <ul class="check-list">
                <li><?= icon('check', 18) ?> Rent for a single day or up to 30 days</li>
                <li><?= icon('check', 18) ?> See availability for your exact dates</li>
                <li><?= icon('check', 18) ?> Cancel a pending request anytime</li>
                <li><?= icon('check', 18) ?> Pay by cash, bank transfer, JazzCash or Easypaisa</li>
            </ul>
            <a href="browse.php" class="btn btn-primary">Find equipment <?= icon('arrow-right', 16) ?></a>
        </div>
        <div class="audience">
            <span class="eyebrow">For owners</span>
            <h3>Turn idle equipment into income</h3>
            <ul class="check-list">
                <li><?= icon('check', 18) ?> List items with photos, price, deposit and late fee</li>
                <li><?= icon('check', 18) ?> Accept or reject every request yourself</li>
                <li><?= icon('check', 18) ?> Late fees and damage charges calculated automatically</li>
                <li><?= icon('check', 18) ?> Track your earnings in one place</li>
            </ul>
            <a href="register.php?role=owner" class="btn btn-dark">Become an owner <?= icon('arrow-right', 16) ?></a>
        </div>
    </div>
</section>

<!-- ============ TESTIMONIALS (real customer reviews) ============ -->
<?php if ($testimonials): ?>
<section class="container section" style="padding-top:0;">
    <div class="section-head">
        <div>
            <span class="eyebrow">Reviews</span>
            <h2>What renters say</h2>
        </div>
    </div>
    <div class="feature-grid">
        <?php foreach ($testimonials as $t): ?>
            <figure class="testimonial">
                <span class="stars"><?= str_repeat('★', (int)$t['rating']) ?><span class="stars-off"><?= str_repeat('★', 5 - (int)$t['rating']) ?></span></span>
                <blockquote>“<?= e($t['comment']) ?>”</blockquote>
                <figcaption><strong><?= e($t['customer']) ?></strong><span>rented <?= e($t['title']) ?></span></figcaption>
            </figure>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- ============ OWNER CTA ============ -->
<section class="container" style="margin-top:8px;">
    <div class="cta-band">
        <div>
            <h2>Have equipment sitting idle?</h2>
            <p>List it on EquipRent and start earning from people in your city.</p>
        </div>
        <a href="register.php?role=owner" class="btn btn-light btn-lg">List your equipment <?= icon('arrow-right', 16) ?></a>
    </div>
</section>

<?php require "../templates/footer.php"; ?>
