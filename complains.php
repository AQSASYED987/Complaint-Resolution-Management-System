<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'staff') {
    header("Location: login.php");
    exit;
}

$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) {
    header("Location: login.php");
    exit;
}

$deptId = $_SESSION['department'] ?? null; // in login we saved department_id in session
$subDeptName = $_SESSION['sub_department'] ?? null; // may not exist yet; users.php writes sub_department string

// Map department id to name
$deptName = null;
if ($deptId) {
    $s = $conn->prepare("SELECT DepartmentName FROM departments WHERE DepartmentId = ? AND location_id = ?");
    $s->bind_param('ii', $deptId, $locationId);
    $s->execute();
    $s->bind_result($deptName);
    $s->fetch();
    $s->close();
}

$status = $_GET['status'] ?? '';
$allowedStatuses = ['open', 'in_progress', 'closed'];
$statusFilter = in_array($status, $allowedStatuses, true) ? $status : '';

// Build query
if ($deptName) {
    if (!empty($subDeptName) && !empty($statusFilter)) {
        $stmt = $conn->prepare("SELECT ticket_id, subject, department, sub_department, priority, status, created_at FROM tickets WHERE location_id = ? AND department = ? AND sub_department = ? AND status = ? ORDER BY created_at DESC");
        $stmt->bind_param('isss', $locationId, $deptName, $subDeptName, $statusFilter);
    } elseif (!empty($subDeptName)) {
        $stmt = $conn->prepare("SELECT ticket_id, subject, department, sub_department, priority, status, created_at FROM tickets WHERE location_id = ? AND department = ? AND sub_department = ? ORDER BY created_at DESC");
        $stmt->bind_param('iss', $locationId, $deptName, $subDeptName);
    } elseif (!empty($statusFilter)) {
        $stmt = $conn->prepare("SELECT ticket_id, subject, department, sub_department, priority, status, created_at FROM tickets WHERE location_id = ? AND department = ? AND status = ? ORDER BY created_at DESC");
        $stmt->bind_param('iss', $locationId, $deptName, $statusFilter);
    } else {
        $stmt = $conn->prepare("SELECT ticket_id, subject, department, sub_department, priority, status, created_at FROM tickets WHERE location_id = ? AND department = ? ORDER BY created_at DESC");
        $stmt->bind_param('is', $locationId, $deptName);
    }
    $stmt->execute();
    $tickets = $stmt->get_result();
} else {
    // if department missing, show none
    $tickets = new ArrayObject();
}

$pageTitle = 'Complains';
$activeMenu = 'complains';
include 'layout.php';
?>

<div class="o-card">
    <h2 class="mb-3">My Department Complaints</h2>
    <div class="table-responsive">
        <table class="o-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Subject</th>
                    <th>Department</th>
                    <th>Sub-Department</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Created</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($deptName): ?>
                    <?php while ($row = $tickets->fetch_assoc()): ?>
                        <tr>
                            <td><?= $row['ticket_id'] ?></td>
                            <td><?= htmlspecialchars($row['subject']) ?></td>
                            <td><?= htmlspecialchars($row['department']) ?></td>
                            <td><?= htmlspecialchars($row['sub_department'] ?? '') ?></td>
                            <td><?= htmlspecialchars($row['priority']) ?></td>
                            <td><?= htmlspecialchars($row['status']) ?></td>
                            <td><?= htmlspecialchars($row['created_at']) ?></td>
                            <td><a class="btn btn-primary btn-sm" href="view_ticket.php?id=<?= $row['ticket_id'] ?>">View</a></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="8" class="text-muted">No department set for your account.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'layout_footer.php'; ?>

