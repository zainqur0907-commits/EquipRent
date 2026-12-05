<?php
require "../config/db.php";
require "../src/helpers.php";
require "../src/auth.php";

require_login(['customer']);

$userId    = (int)$_SESSION['user_id'];
$bookingId = (int)($_GET['id'] ?? $_POST['booking_id'] ?? 0);

// Load the booking - it MUST belong to this customer (ownership check)
$stmt = $pdo->prepare("
    SELECT b.id, b.status, b.start_date, b.end_date, e.id AS equipment_id, e.title, e.owner_id,
           r.id AS review_id, r.rating, r.comment, r.created_at AS reviewed_at
    FROM bookings b
    JOIN equipment e ON e.id = b.equipment_id
    LEFT JOIN reviews r ON r.booking_id = b.id
    WHERE b.id = ? AND b.customer_id = ?
");
$stmt->execute([$bookingId, $userId]);
$booking = $stmt->fetch();

if (!$booking) {
    flash_set('error', "Booking not found.");
    header("Location: my_bookings.php");
    exit;
}

$errors = [];

// ---------- POST: save the review ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rating  = filter_var($_POST['rating'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
    $comment = trim($_POST['comment'] ?? '');

    if (!csrf_check())                        $errors[] = "Form expired. Please try again.";
    if ($booking['status'] !== 'completed')   $errors[] = "You can review only after the rental is completed.";
    if ($booking['review_id'])                $errors[] = "You have already reviewed this booking.";
    if (!$rating)                             $errors[] = "Please choose a rating from 1 to 5 stars.";
    if (mb_strlen($comment) > 1000)           $errors[] = "Comment can be at most 1000 characters.";

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            // booking_id is UNIQUE in reviews -> DB itself blocks a 2nd review
            $pdo->prepare("INSERT INTO reviews (booking_id, rating, comment) VALUES (?, ?, ?)")
                ->execute([$bookingId, $rating, $comment ?: null]);

            $pdo->prepare("
                INSERT INTO notifications (user_id, type, title, message, link)
                VALUES (?, 'booking', 'New review', ?, ?)
            ")->execute([
                $booking['owner_id'],
                "{$_SESSION['user_name']} rated {$booking['title']} {$rating}/5.",
                "equipment.php?id={$booking['equipment_id']}",
            ]);

            $pdo->prepare("
                INSERT INTO audit_logs (user_id, action, entity, entity_id, new_value, ip_address)
                VALUES (?, 'add_review', 'bookings', ?, ?, ?)
            ")->execute([$userId, $bookingId, "rating=$rating", $_SERVER['REMOTE_ADDR'] ?? null]);

            $pdo->commit();
            flash_set('success', "Thank you! Your review has been saved.");
            header("Location: my_bookings.php");
            exit;
        } catch (PDOException $ex) {
            $pdo->rollBack();
            $errors[] = "Could not save the review (maybe already reviewed).";
        }
    }
}

$pageTitle = "Write a Review";
require "../templates/header.php";
?>

<section class="container section">
    <div class="auth-card">
        <h1>Review: <?= e($booking['title']) ?></h1>
        <p class="muted">Booking #<?= (int)$booking['id'] ?> ·
            <?= e(date('d M', strtotime($booking['start_date']))) ?> – <?= e(date('d M Y', strtotime($booking['end_date']))) ?></p>

        <?php if ($errors): ?>
            <div class="alert alert-error"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>

        <?php if ($booking['review_id']): ?>
            <!-- Already reviewed: just show it -->
            <div class="alert alert-success">
                <p class="stars"><?= str_repeat('★', (int)$booking['rating']) . str_repeat('☆', 5 - (int)$booking['rating']) ?></p>
                <p><?= nl2br(e($booking['comment'] ?? '')) ?></p>
                <p class="muted">Reviewed on <?= e(date('d M Y', strtotime($booking['reviewed_at']))) ?></p>
            </div>
        <?php elseif ($booking['status'] !== 'completed'): ?>
            <div class="alert alert-error">You can review this item after the rental is completed.</div>
        <?php else: ?>
            <form method="POST" action="review.php" class="form">
                <?= csrf_field() ?>
                <input type="hidden" name="booking_id" value="<?= (int)$booking['id'] ?>">

                <!-- 5 radio buttons shown as stars (CSS reverses them so hover works left-to-right) -->
                <label>Your rating</label>
                <div class="star-input">
                    <?php for ($s = 5; $s >= 1; $s--): ?>
                        <input type="radio" name="rating" id="star<?= $s ?>" value="<?= $s ?>"
                               <?= (int)($_POST['rating'] ?? 0) === $s ? 'checked' : '' ?>>
                        <label for="star<?= $s ?>" title="<?= $s ?> star">★</label>
                    <?php endfor; ?>
                </div>

                <label>Comment (optional)
                    <textarea name="comment" rows="4" maxlength="1000"
                              placeholder="How was the equipment and the owner?"><?= e($_POST['comment'] ?? '') ?></textarea>
                </label>

                <button type="submit" class="btn btn-primary btn-block">Submit review</button>
            </form>
        <?php endif; ?>

        <p class="center" style="margin-top:14px;"><a href="my_bookings.php" class="link">&laquo; Back to My Bookings</a></p>
    </div>
</section>

<?php require "../templates/footer.php"; ?>
