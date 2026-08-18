<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) {
    header("Location: login.php");
    exit;
}

// Mark all as read if requested
if (isset($_POST['mark_all_read'])) {
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND location_id = ?");
    $stmt->bind_param("ii", $user_id, $locationId);
    $stmt->execute();
    header("Location: notifications.php");
    exit;
}

// Mark single as read
if (isset($_GET['read'])) {
    $notif_id = $_GET['read'];
    $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ? AND location_id = ?");
    $stmt->bind_param("iii", $notif_id, $user_id, $locationId);
    $stmt->execute();
    
    // Redirect if link is present
    if (isset($_GET['link'])) {
        header("Location: " . $_GET['link']);
        exit;
    }
    header("Location: notifications.php");
    exit;
}

// Fetch notifications
$stmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? AND location_id = ? ORDER BY created_at DESC LIMIT 50");
$stmt->bind_param("ii", $user_id, $locationId);
$stmt->execute();
$result = $stmt->get_result();

$pageTitle = 'Notifications';
$activeMenu = 'notifications';
include 'layout.php';
?>

<div class="o-card elevated">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="mb-0">Notifications</h2>
        <?php if ($result->num_rows > 0): ?>
            <form method="post">
                <button type="submit" name="mark_all_read" class="btn btn-outline-primary btn-sm">Mark All as Read</button>
            </form>
        <?php endif; ?>
    </div>

    <div class="list-group">
        <?php if ($result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
                <?php
                    $itemClass = $row['is_read'] ? 'list-group-item-light' : 'list-group-item-white fw-bold';
                    $link = $row['link'] ? "notifications.php?read=" . $row['id'] . "&link=" . urlencode($row['link']) : "notifications.php?read=" . $row['id'];
                ?>
                <a href="<?= $link ?>" class="list-group-item list-group-item-action <?= $itemClass ?> py-3">
                    <div class="d-flex w-100 justify-content-between">
                        <h6 class="mb-1"><?= htmlspecialchars($row['message']) ?></h6>
                        <small class="text-muted"><?= date('M j, Y g:i a', strtotime($row['created_at'])) ?></small>
                    </div>
                    <?php if (!$row['is_read']): ?>
                        <span class="badge bg-primary rounded-pill mt-2">New</span>
                    <?php endif; ?>
                </a>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="text-center py-5 text-muted">
                <i class="bi bi-bell-slash fs-1 d-block mb-3"></i>
                <p>No notifications yet.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'layout_footer.php'; ?>
