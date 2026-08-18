<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'engineer') {
    header("Location: login.php");
    exit;
}

$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) {
    header("Location: login.php");
    exit;
}

$pageTitle = 'All Tickets (Engineer)';
$activeMenu = 'engineer_all';

// Engineers see all tickets across departments
$stmt = $conn->prepare("SELECT ticket_id, subject, department, priority, status, created_at FROM tickets WHERE location_id = ? ORDER BY created_at DESC");
$stmt->bind_param('i', $locationId);
$stmt->execute();
$result = $stmt->get_result();

include 'layout.php';
?>

<div class="o-card">
    <h2 class="mb-3">All Tickets</h2>
    <div class="table-responsive">
        <table class="o-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Subject</th>
                    <th>Department</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <tr>
                        <td><?= $row['ticket_id'] ?></td>
                        <td><?= htmlspecialchars($row['subject']) ?></td>
                        <td><?= htmlspecialchars($row['department']) ?></td>
                        <td><?= htmlspecialchars($row['priority']) ?></td>
                        <td><?= htmlspecialchars($row['status']) ?></td>
                        <td><?= htmlspecialchars($row['created_at']) ?></td>
                        <td><a class="btn btn-primary btn-sm" href="engineer_view_ticket.php?id=<?= $row['ticket_id'] ?>">View</a></td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'layout_footer.php'; ?>

