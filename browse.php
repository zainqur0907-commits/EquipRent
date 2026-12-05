<?php
require "../config/db.php";
require "../src/helpers.php";

$pageTitle = "Browse Equipment";

// ---------- 1. Read the filters from the URL (GET method) ----------
$q         = mb_substr(trim($_GET['q'] ?? ''), 0, 100);
$category  = (int)($_GET['category'] ?? 0);
$city      = (int)($_GET['city'] ?? 0);
$minPrice  = $_GET['min_price'] ?? '';
$maxPrice  = $_GET['max_price'] ?? '';
$onlyAvail = !empty($_GET['available']);
$start     = $_GET['start'] ?? '';      // optional date range: "free between start and end"
$end       = $_GET['end'] ?? '';
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 12;

// Sorting: only these 4 values are allowed (whitelist), so the ORDER BY text is always ours
$sortOptions = [
    'newest'     => ['Newest first',       'e.created_at DESC, e.id DESC'],
    'price_asc'  => ['Price: low to high', 'e.daily_price ASC, e.id DESC'],
    'price_desc' => ['Price: high to low', 'e.daily_price DESC, e.id DESC'],
    'rating'     => ['Top rated',          'rt.avg_rating IS NULL, rt.avg_rating DESC, rt.review_count DESC, e.id DESC'],
];
$sort = array_key_exists($_GET['sort'] ?? '', $sortOptions) ? $_GET['sort'] : 'newest';

// Prices must be real numbers >= 0, otherwise we ignore them
$minPrice = (is_numeric($minPrice) && $minPrice >= 0) ? (float)$minPrice : '';
$maxPrice = (is_numeric($maxPrice) && $maxPrice >= 0) ? (float)$maxPrice : '';
if ($minPrice !== '' && $maxPrice !== '' && $minPrice > $maxPrice) {
    [$minPrice, $maxPrice] = [$maxPrice, $minPrice];   // swap if user typed them reversed
}

// Dates must be real Y-m-d dates, start not in the past, end >= start. Otherwise ignore them.
$dateError = '';
$isDate = fn($d) => ($x = DateTime::createFromFormat('Y-m-d', $d)) && $x->format('Y-m-d') === $d;
if ($start !== '' || $end !== '') {
    if (!$isDate($start) || !$isDate($end)) {
        $dateError = "Please choose both a start and an end date.";
    } elseif ($start < date('Y-m-d')) {
        $dateError = "Start date cannot be in the past.";
    } elseif ($end < $start) {
        $dateError = "End date must be on or after the start date.";
    }
    if ($dateError) { $start = $end = ''; }
}

// ---------- 2. Build the WHERE part step by step ----------
// These 3 rules are ALWAYS applied
$where  = [
    "e.is_active = 1",
    "c.is_active = 1",
    "op.verification_status = 'verified'",
];
$params = [];   // values for the ? placeholders, in the same order

if ($q !== '') {
    $where[] = "(e.title LIKE ? OR e.brand LIKE ? OR e.model LIKE ? OR e.description LIKE ?)";
    $like = '%' . addcslashes($q, '%_\\') . '%';   // so a typed % or _ is treated as plain text
    array_push($params, $like, $like, $like, $like);
}
if ($category > 0) {
    $where[]  = "e.category_id = ?";
    $params[] = $category;
}
if ($city > 0) {
    $where[]  = "e.city_id = ?";
    $params[] = $city;
}
if ($minPrice !== '') {
    $where[]  = "e.daily_price >= ?";
    $params[] = $minPrice;
}
if ($maxPrice !== '') {
    $where[]  = "e.daily_price <= ?";
    $params[] = $maxPrice;
}
if ($onlyAvail) {
    $where[] = "e.condition_status = 'available'";
}

// Date filter: hide equipment that already has a CONFIRMED or ACTIVE booking overlapping these dates.
// Overlap rule:  existing.start <= new.end  AND  existing.end >= new.start
if ($start !== '') {
    $where[]  = "e.condition_status IN ('available', 'rented')
                 AND NOT EXISTS (
                     SELECT 1 FROM bookings b
                     WHERE b.equipment_id = e.id
                       AND b.status IN ('confirmed', 'active')
                       AND b.start_date <= ?
                       AND b.end_date   >= ?
                 )";
    array_push($params, $end, $start);
}

$whereSql = implode(' AND ', $where);

// The FROM part is the same for the count query and the data query
$from = "FROM equipment e
         JOIN categories c      ON c.id  = e.category_id
         JOIN cities ci         ON ci.id = e.city_id
         JOIN owner_profiles op ON op.user_id = e.owner_id
         LEFT JOIN equipment_images i
                ON i.equipment_id = e.id AND i.is_primary = 1";

// ---------- 3. Count the results (needed for pagination) ----------
$stmt = $pdo->prepare("SELECT COUNT(*) $from WHERE $whereSql");
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();

$totalPages = max(1, (int)ceil($total / $perPage));
$page       = min($page, $totalPages);          // ?page=999 becomes the last page
$offset     = ($page - 1) * $perPage;

// ---------- 4. Fetch only the cards of the current page ----------
// $perPage and $offset are integers made by our own code, so they are safe to put in the SQL
$stmt = $pdo->prepare("
    SELECT e.id, e.title, e.brand, e.daily_price, e.security_deposit,
           e.condition_status,
           c.name AS category, ci.city_name AS city, i.image_path,
           rt.avg_rating, rt.review_count
    $from
    LEFT JOIN (
        SELECT b.equipment_id, AVG(r.rating) AS avg_rating, COUNT(*) AS review_count
        FROM reviews r JOIN bookings b ON b.id = r.booking_id
        GROUP BY b.equipment_id
    ) rt ON rt.equipment_id = e.id
    WHERE $whereSql
    ORDER BY {$sortOptions[$sort][1]}
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$items = $stmt->fetchAll();

// ---------- 5. Data for the filter dropdowns ----------
$categories = $pdo->query("SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name")->fetchAll();
$cities     = $pdo->query("SELECT id, city_name FROM cities ORDER BY city_name")->fetchAll();

// ---------- 6. Pagination links must keep the current filters ----------
$filters = array_filter([
    'q'         => $q,
    'category'  => $category ?: '',
    'city'      => $city ?: '',
    'min_price' => $minPrice,
    'max_price' => $maxPrice,
    'available' => $onlyAvail ? 1 : '',
    'start'     => $start,
    'end'       => $end,
    'sort'      => $sort === 'newest' ? '' : $sort,
], fn($v) => $v !== '');

$pageUrl = fn($p) => 'browse.php?' . http_build_query($filters + ['page' => $p]);

require "../templates/header.php";
?>

<section class="container section">
    <div class="page-head">
        <div>
            <h1>Browse equipment</h1>
            <p class="muted">Verified owners only. Filter by category, city, price or the dates you need.</p>
        </div>
    </div>

    <!-- Filter form: GET, so the filters appear in the URL and can be bookmarked -->
    <form method="GET" action="browse.php" class="filter-bar">
        <label>Search
            <input type="text" name="q" value="<?= e($q) ?>" placeholder="e.g. Canon, generator">
        </label>

        <label>Category
            <select name="category">
                <option value="0">All categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int)$cat['id'] ?>" <?= $category === (int)$cat['id'] ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>City
            <select name="city">
                <option value="0">All cities</option>
                <?php foreach ($cities as $ct): ?>
                    <option value="<?= (int)$ct['id'] ?>" <?= $city === (int)$ct['id'] ? 'selected' : '' ?>>
                        <?= e($ct['city_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Min price (Rs.)
            <input type="number" name="min_price" min="0" step="100" value="<?= e($minPrice) ?>">
        </label>

        <label>Max price (Rs.)
            <input type="number" name="max_price" min="0" step="100" value="<?= e($maxPrice) ?>">
        </label>

        <label>Free from
            <input type="date" name="start" min="<?= date('Y-m-d') ?>" value="<?= e($start) ?>">
        </label>

        <label>to
            <input type="date" name="end" min="<?= date('Y-m-d') ?>" value="<?= e($end) ?>">
        </label>

        <label>Sort by
            <select name="sort">
                <?php foreach ($sortOptions as $key => [$sortLabel]): ?>
                    <option value="<?= $key ?>" <?= $sort === $key ? 'selected' : '' ?>><?= e($sortLabel) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="filter-check">
            <input type="checkbox" name="available" value="1" <?= $onlyAvail ? 'checked' : '' ?>>
            Available only
        </label>

        <div class="filter-actions">
            <button type="submit" class="btn btn-primary"><?= icon('sliders', 16) ?> Apply</button>
            <a href="browse.php" class="btn btn-outline">Clear</a>
        </div>
    </form>

    <?php if ($dateError): ?>
        <div class="alert alert-error"><?= e($dateError) ?></div>
    <?php endif; ?>

    <div class="results-line">
        <p><strong><?= $total ?></strong> item<?= $total === 1 ? '' : 's' ?> found
            <?php if ($start): ?><span class="muted"> · free from <?= e(date('d M', strtotime($start))) ?> to <?= e(date('d M Y', strtotime($end))) ?></span><?php endif; ?>
        </p>
        <?php if ($totalPages > 1): ?><span class="muted">Page <?= $page ?> of <?= $totalPages ?></span><?php endif; ?>
    </div>

    <?php if ($total === 0): ?>
        <div class="empty-box">
            <span class="empty-icon"><?= icon('search', 26) ?></span>
            <h2>No equipment found</h2>
            <p>Try a different word, another city, or remove some filters.</p>
            <a href="browse.php" class="btn btn-outline">Clear all filters</a>
        </div>
    <?php else: ?>
        <div class="equipment-grid">
            <?php foreach ($items as $item): ?>
                <?php require "../templates/equipment_card.php"; ?>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="Pages">
                <?php if ($page > 1): ?>
                    <a href="<?= e($pageUrl($page - 1)) ?>">&laquo; Prev</a>
                <?php else: ?>
                    <span class="disabled">&laquo; Prev</span>
                <?php endif; ?>

                <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                    <?php if ($p === $page): ?>
                        <span class="current"><?= $p ?></span>
                    <?php else: ?>
                        <a href="<?= e($pageUrl($p)) ?>"><?= $p ?></a>
                    <?php endif; ?>
                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="<?= e($pageUrl($page + 1)) ?>">Next &raquo;</a>
                <?php else: ?>
                    <span class="disabled">Next &raquo;</span>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php require "../templates/footer.php"; ?>