<?php
session_start();
include 'db.php';

// check engineer role
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'engineer') {
    header("Location: login.php");
    exit;
}

$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) {
    header("Location: login.php");
    exit;
}

// Get department name from session ID
$department = '';
if (isset($_SESSION['department'])) {
    $deptId = $_SESSION['department'];
    $stmt = $conn->prepare("SELECT DepartmentName FROM departments WHERE DepartmentId = ? AND location_id = ?");
    $stmt->bind_param("ii", $deptId, $locationId);
    $stmt->execute();
    $stmt->bind_result($department);
    $stmt->fetch();
    $stmt->close();
}

$status = $_GET['status'] ?? '';
$allowedStatuses = ['open', 'in_progress', 'closed'];
$statusFilter = in_array($status, $allowedStatuses, true) ? $status : '';

if (!empty($statusFilter)) {
    $stmt = $conn->prepare("
        SELECT ticket_id, subject, description, department, priority, status, created_at
        FROM tickets
        WHERE location_id = ? AND department = ? AND status = ?
        ORDER BY created_at DESC
    ");
    $stmt->bind_param("iss", $locationId, $department, $statusFilter);
} else {
    $stmt = $conn->prepare("
        SELECT ticket_id, subject, description, department, priority, status, created_at
        FROM tickets
        WHERE location_id = ? AND department = ?
        ORDER BY created_at DESC
    ");
    $stmt->bind_param("is", $locationId, $department);
}
$stmt->execute();

$result = $stmt->get_result();

$pageTitle = 'Engineer Tickets';
$activeMenu = 'engineer';
include 'layout.php';
?>

<div class="o-card">
    <h2 class="mb-3">Engineer Ticket Dashboard</h2>
    <div class="table-responsive">
        <table class="o-table">
            <thead>
                <tr>
                    <th>Ticket ID</th>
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
                    <td><?= $row['priority'] ?></td>
                    <td><?= $row['status'] ?></td>
                    <td><?= $row['created_at'] ?></td>
                    <td><a href="engineer_view_ticket.php?id=<?= $row['ticket_id'] ?>" class="btn btn-primary btn-sm">View</a></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'layout_footer.php'; ?>
