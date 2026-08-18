<?php
session_start();
include 'db.php';
if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';
$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) { header("Location: login.php"); exit; }
$subDeptName = $_SESSION['sub_department'] ?? null;
$deptName = '';
if (!empty($_SESSION['department'])) {
    $deptId = (int)$_SESSION['department'];
    $s = $conn->prepare("SELECT DepartmentName FROM departments WHERE DepartmentId = ? AND location_id = ?");
    $s->bind_param('ii', $deptId, $locationId);
    $s->execute();
    $s->bind_result($deptName);
    $s->fetch();
    $s->close();
}
$canSeeDept = in_array($role, ['engineer', 'staff'], true) && !empty($deptName);
$view = $_GET['view'] ?? '';
$focus = $_GET['focus'] ?? '';

$pageTitle = 'My Tickets';
$activeMenu = 'my_tickets';
include 'layout.php';

function fetchTicketsByStatus($conn, $status, $role, $user_id, $locationId, $deptName, $subDeptName) {
    if ($role === 'admin') {
        $stmt = $conn->prepare("SELECT ticket_id, subject, priority, department, status, created_at FROM tickets WHERE status = ? AND location_id = ? ORDER BY created_at DESC");
        $stmt->bind_param("si", $status, $locationId);
    } elseif (in_array($role, ['engineer', 'staff'], true) && !empty($deptName)) {
        if ($role === 'staff' && !empty($subDeptName)) {
            $stmt = $conn->prepare("SELECT ticket_id, subject, priority, department, status, created_at FROM tickets WHERE status = ? AND location_id = ? AND department = ? AND sub_department = ? ORDER BY created_at DESC");
            $stmt->bind_param("siss", $status, $locationId, $deptName, $subDeptName);
        } else {
            $stmt = $conn->prepare("SELECT ticket_id, subject, priority, department, status, created_at FROM tickets WHERE status = ? AND location_id = ? AND department = ? ORDER BY created_at DESC");
            $stmt->bind_param("sis", $status, $locationId, $deptName);
        }
    } else {
        $stmt = $conn->prepare("SELECT ticket_id, subject, priority, department, status, created_at FROM tickets WHERE status = ? AND user_id = ? AND location_id = ? ORDER BY created_at DESC");
        $stmt->bind_param("sii", $status, $user_id, $locationId);
    }
    $stmt->execute();
    return $stmt->get_result();
}
?>

<?php if ($view === 'assigned'): ?>
<div class="o-card">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">Assigned Tickets</h2>
        <a href="my_tickets.php" class="btn btn-sm btn-outline-secondary">My Tickets</a>
    </div>
    <div class="table-responsive">
        <table class="o-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Subject</th>
                    <th>Department</th>
                    <th>Status</th>
                    <th>Priority</th>
                    <th>Created</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $allowed = ['open', 'in_progress', 'closed'];
                $statusFilter = in_array($focus, $allowed, true) ? $focus : '';
                $viewPage = ($role === 'engineer') ? 'engineer_view_ticket.php' : 'view_ticket.php';

                if (!empty($statusFilter)) {
                    $stmt = $conn->prepare("SELECT ticket_id, subject, priority, department, status, created_at FROM tickets WHERE assigned_to = ? AND status = ? AND location_id = ? ORDER BY created_at DESC");
                    $stmt->bind_param("isi", $user_id, $statusFilter, $locationId);
                } else {
                    $stmt = $conn->prepare("SELECT ticket_id, subject, priority, department, status, created_at FROM tickets WHERE assigned_to = ? AND status <> 'closed' AND location_id = ? ORDER BY created_at DESC");
                    $stmt->bind_param("ii", $user_id, $locationId);
                }
                $stmt->execute();
                $result = $stmt->get_result();
                ?>

                <?php if ($result->num_rows > 0): ?>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <tr>
                            <td>#<?= $row['ticket_id'] ?></td>
                            <td><?= htmlspecialchars($row['subject']) ?></td>
                            <td><?= htmlspecialchars($row['department'] ?? '') ?></td>
                            <td><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $row['status']))) ?></td>
                            <td><?= htmlspecialchars($row['priority'] ?? '') ?></td>
                            <td><?= htmlspecialchars($row['created_at']) ?></td>
                            <td><a href="<?= $viewPage ?>?id=<?= $row['ticket_id'] ?>" class="btn btn-primary btn-sm">View</a></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="7" class="text-muted">No assigned tickets found.</td></tr>
                <?php endif; ?>
                <?php $stmt->close(); ?>
            </tbody>
        </table>
    </div>
</div>
<?php include 'layout_footer.php'; ?>
<?php elseif ($view === 'grouped'): ?>
<div class="o-card">
    <h2 class="mb-3">Tickets by Status</h2>
    <div class="row g-3">
        <div class="col-md-4" id="section-open">
            <div class="o-card elevated">
                <h5 class="mb-2">Open</h5>
                <div class="list-group">
                    <?php $rs = fetchTicketsByStatus($conn, 'open', $role, $user_id, $locationId, $deptName, $subDeptName); while ($row = $rs->fetch_assoc()): ?>
                        <a href="view_ticket.php?id=<?= $row['ticket_id'] ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                            <span>#<?= $row['ticket_id'] ?> — <?= htmlspecialchars($row['subject']) ?></span>
                        </a>
                    <?php endwhile; ?>
                </div>
            </div>
        </div>
        <div class="col-md-4" id="section-in-progress">
            <div class="o-card elevated">
                <h5 class="mb-2">In Progress</h5>
                <div class="list-group">
                    <?php $rs = fetchTicketsByStatus($conn, 'in_progress', $role, $user_id, $locationId, $deptName, $subDeptName); while ($row = $rs->fetch_assoc()): ?>
                        <a href="view_ticket.php?id=<?= $row['ticket_id'] ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                            <span>#<?= $row['ticket_id'] ?> — <?= htmlspecialchars($row['subject']) ?></span>
                        </a>
                    <?php endwhile; ?>
                </div>
            </div>
        </div>
        <div class="col-md-4" id="section-closed">
            <div class="o-card elevated">
                <h5 class="mb-2">Closed</h5>
                <div class="list-group">
                    <?php $rs = fetchTicketsByStatus($conn, 'closed', $role, $user_id, $locationId, $deptName, $subDeptName); while ($row = $rs->fetch_assoc()): ?>
                        <a href="view_ticket.php?id=<?= $row['ticket_id'] ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                            <span>#<?= $row['ticket_id'] ?> — <?= htmlspecialchars($row['subject']) ?></span>
                        </a>
                    <?php endwhile; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function(){
    var focus = '<?= htmlspecialchars($focus) ?>';
    var map = { 'open': 'section-open', 'in_progress': 'section-in-progress', 'closed': 'section-closed' };
    if (map[focus]) { var el = document.getElementById(map[focus]); if (el) { el.scrollIntoView({behavior:'smooth'}); } }
});
</script>
<?php include 'layout_footer.php'; ?>
<?php else: ?>
<div class="o-card">
    <h2 class="mb-3">My Tickets</h2>
    <div class="table-responsive">
        <table class="o-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Subject</th>
                    <th>Priority</th>
                    <th>Created</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $stmt = $conn->prepare("SELECT ticket_id, subject, priority, created_at FROM tickets WHERE user_id = ? AND location_id = ? ORDER BY created_at DESC");
                $stmt->bind_param("ii", $user_id, $locationId);
                $stmt->execute();
                $result = $stmt->get_result();
                while($row = $result->fetch_assoc()) { ?>
                    <tr>
                        <td><?= $row['ticket_id'] ?></td>
                        <td><?= htmlspecialchars($row['subject']) ?></td>
                        <td><?= $row['priority'] ?></td>
                        <td><?= $row['created_at'] ?></td>
                        <td>
                            <a href="view_ticket.php?id=<?= $row['ticket_id'] ?>" class="btn btn-primary btn-sm">View</a>
                        </td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</div>
<?php include 'layout_footer.php'; ?>
<?php endif; ?>
