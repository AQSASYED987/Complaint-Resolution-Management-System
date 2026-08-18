<?php
session_start();
include 'db.php';
// only allow admins
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) {
    header("Location: login.php");
    exit;
}

// FIXED: Removed the problematic JOIN that was causing duplicates
$query = "
    SELECT t.ticket_id, t.subject, t.priority, t.status, t.created_at,
           t.department as DepartmentName,
           l.username
    FROM tickets t
    JOIN login_crd l ON t.user_id = l.id
    WHERE t.location_id = ?
    ORDER BY t.created_at DESC
";
$stmt = $conn->prepare($query);
$stmt->bind_param('i', $locationId);
$stmt->execute();
$result = $stmt->get_result();

$pageTitle = 'Admin Dashboard';
$activeMenu = 'admin';
include 'layout.php';
?>

<div class="o-card mb-4">
    <h2 class="mb-2">All Tickets</h2>
    <p class="text-muted mb-0">Overview of all submitted tickets.</p>
</div>

<div class="o-card">
    <div class="table-responsive">
        <table class="o-table">
            <thead>
                <tr>
                    <th>Ticket ID</th>
                    <th>Subject</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Department</th>
                    <th>Raised By</th>
                    <th>Created At</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php while ($row = $result->fetch_assoc()): ?>
                <tr>
                    <td>#<?php echo $row['ticket_id']; ?></td>
                    <td><?php echo htmlspecialchars($row['subject']); ?></td>
                    <td>
                        <span class="badge bg-<?php 
                            echo $row['priority'] == 'High' ? 'danger' : ($row['priority'] == 'Medium' ? 'warning text-dark' : 'secondary'); 
                        ?>">
                            <?php echo htmlspecialchars($row['priority']); ?>
                        </span>
                    </td>
                    <td>
                        <span class="badge bg-<?php 
                            echo $row['status'] == 'closed' ? 'danger' : ($row['status'] == 'in_progress' ? 'warning' : 'info'); 
                        ?>">
                            <?php echo htmlspecialchars($row['status'] ?? 'open'); ?>
                        </span>
                    </td>
                    <td><?php echo htmlspecialchars($row['DepartmentName'] ?? 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['username']); ?></td>
                    <td><?php echo $row['created_at']; ?></td>
                    <td><a href="view_ticket.php?id=<?php echo $row['ticket_id']; ?>" class="btn btn-primary btn-sm">View</a></td>
                </tr>
            <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'layout_footer.php'; ?>