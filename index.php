
<?php
session_start();
include 'db.php';

// Make sure user is logged in
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit;
}


$pageTitle = 'Dashboard';
$activeMenu = 'home';
include 'layout.php';

// Get user id
$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';
$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) {
    header("Location: login.php");
    exit;
}

// Complains (department tickets)
$deptId = $_SESSION['department'] ?? null;
$subDeptName = $_SESSION['sub_department'] ?? null;
$deptName = '';
if (!empty($deptId)) {
    $stmt = $conn->prepare("SELECT DepartmentName FROM departments WHERE DepartmentId = ? AND location_id = ?");
    $stmt->bind_param('ii', $deptId, $locationId);
    $stmt->execute();
    $stmt->bind_result($deptName);
    $stmt->fetch();
    $stmt->close();
}

$dep_complains = 0;
if (!empty($deptName)) {
    if (($role === 'staff') && !empty($subDeptName)) {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM tickets WHERE location_id = ? AND department = ? AND sub_department = ?");
        $stmt->bind_param('iss', $locationId, $deptName, $subDeptName);
    } else {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM tickets WHERE location_id = ? AND department = ?");
        $stmt->bind_param('is', $locationId, $deptName);
    }
    $stmt->execute();
    $stmt->bind_result($dep_complains);
    $stmt->fetch();
    $stmt->close();
}

// My tickets
$my_tickets = 0;
$stmt = $conn->prepare("SELECT COUNT(*) FROM tickets WHERE user_id = ? AND location_id = ?");
$stmt->bind_param('ii', $user_id, $locationId);
$stmt->execute();
$stmt->bind_result($my_tickets);
$stmt->fetch();
$stmt->close();

// Total tickets
$total_tickets = 0;
$open_tickets = 0;
$in_progress_tickets = 0;
$closed_tickets = 0;

$assigned_tickets = 0;
$stmt = $conn->prepare("SELECT COUNT(*) FROM tickets WHERE assigned_to = ? AND status <> 'closed' AND location_id = ?");
$stmt->bind_param('ii', $user_id, $locationId);
$stmt->execute();
$stmt->bind_result($assigned_tickets);
$stmt->fetch();
$stmt->close();

if ($role === 'admin') {
    $stmt = $conn->prepare("
        SELECT 
            COUNT(*) AS total_tickets,
            SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) AS open_tickets,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_tickets,
            SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_tickets
        FROM tickets
        WHERE location_id = ?
    ");
    $stmt->bind_param('i', $locationId);
    $stmt->execute();
    $stmt->bind_result($total_tickets, $open_tickets, $in_progress_tickets, $closed_tickets);
    $stmt->fetch();
    $stmt->close();
} elseif (in_array($role, ['engineer', 'staff'], true) && !empty($deptName)) {
    if (($role === 'staff') && !empty($subDeptName)) {
        $stmt = $conn->prepare("
            SELECT 
                COUNT(*) AS total_tickets,
                SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) AS open_tickets,
                SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_tickets,
                SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_tickets
            FROM tickets
            WHERE location_id = ? AND department = ? AND sub_department = ?
        ");
        $stmt->bind_param('iss', $locationId, $deptName, $subDeptName);
    } else {
        $stmt = $conn->prepare("
            SELECT 
                COUNT(*) AS total_tickets,
                SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) AS open_tickets,
                SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_tickets,
                SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_tickets
            FROM tickets
            WHERE location_id = ? AND department = ?
        ");
        $stmt->bind_param('is', $locationId, $deptName);
    }
    $stmt->execute();
    $stmt->bind_result($total_tickets, $open_tickets, $in_progress_tickets, $closed_tickets);
    $stmt->fetch();
    $stmt->close();
} else {
    $stmt = $conn->prepare("
        SELECT 
            COUNT(*) AS total_tickets,
            SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) AS open_tickets,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_tickets,
            SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_tickets
        FROM tickets
        WHERE user_id = ? AND location_id = ?
    ");
    $stmt->bind_param('ii', $user_id, $locationId);
    $stmt->execute();
    $stmt->bind_result($total_tickets, $open_tickets, $in_progress_tickets, $closed_tickets);
    $stmt->fetch();
    $stmt->close();
}

$openLink = "my_tickets.php?view=grouped&focus=open";
$inProgressLink = "my_tickets.php?view=grouped&focus=in_progress";
$closedLink = "my_tickets.php?view=grouped&focus=closed";
$viewAllLink = "my_tickets.php";
if ($role === 'engineer') {
    $openLink = "engineer_tickets.php?status=open";
    $inProgressLink = "engineer_tickets.php?status=in_progress";
    $closedLink = "engineer_tickets.php?status=closed";
    $viewAllLink = "engineer_tickets.php";
} elseif ($role === 'staff') {
    $openLink = "complains.php?status=open";
    $inProgressLink = "complains.php?status=in_progress";
    $closedLink = "complains.php?status=closed";
    $viewAllLink = "complains.php";
}

?>

<style>
/* Ticket Status Box Styling */
.ticket-status-box {
    background: #ffffff;
    border-radius: 10px;
    padding: 20px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
}

.ticket-status-box h4 {
    color: #333;
    font-weight: 600;
    margin-bottom: 20px;
    border-bottom: 1px solid #eee;
    padding-bottom: 10px;
}

.status-card {
    display: flex;
    flex-direction: column;
    background: #f8f9fa;
    border-radius: 8px;
    padding: 15px;
    height: 100%;
    transition: all 0.3s ease;
    border-left: 5px solid #ddd;
    cursor: pointer;
}

.status-card.open {
    border-left-color: #17a2b8;
}

.status-card.in-progress {
    border-left-color: #ffc107;
}

.status-card.closed {
    border-left-color: #28a745;
}

.status-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
}

.status-icon {
    display: flex;
    justify-content: center;
    margin-bottom: 10px;
}

.status-icon i {
    font-size: 2rem;
    padding: 10px;
    border-radius: 50%;
    background: #f1f1f1;
}

.status-card.open .status-icon i {
    color: #17a2b8;
}

.status-card.in-progress .status-icon i {
    color: #ffc107;
}

.status-card.closed .status-icon i {
    color: #28a745;
}

.status-details {
    text-align: center;
    margin-bottom: 10px;
}

.status-count {
    font-size: 1.8rem;
    font-weight: 700;
    line-height: 1;
}

.status-label {
    color: #6c757d;
    font-size: 0.9rem;
    margin-top: 5px;
}

.status-progress {
    margin-top: auto;
}

.progress {
    height: 8px;
    border-radius: 4px;
    background-color: #e9ecef;
}

@media (max-width: 768px) {
    .status-card {
        margin-bottom: 15px;
    }
}
</style>
<div class="row g-4 mb-4">
    <div class="col-md-3">
        <div class="o-card text-center shadow-sm" style="background:#f3f4f6;">
            <div class="fs-1 fw-bold text-primary"><?= $role === 'admin' ? $dep_complains : $open_tickets ?></div>
            <div class="text-muted"><?= $role === 'admin' ? 'Department Complaints' : ($role === 'engineer' ? 'Dept Open Tickets' : 'Open Tickets') ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="o-card text-center shadow-sm" style="background:#f3f4f6;">
            <div class="fs-1 fw-bold text-success"><?= $my_tickets ?></div>
            <div class="text-muted"><?= $role === 'engineer' ? 'My Created Tickets' : 'My Tickets' ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="o-card text-center shadow-sm" style="background:#f3f4f6;">
            <div class="fs-1 fw-bold text-danger"><?= $role === 'admin' ? $total_tickets : $closed_tickets ?></div>
            <div class="text-muted"><?= $role === 'admin' ? 'Total Tickets' : ($role === 'engineer' ? 'Dept Closed Tickets' : 'Closed Tickets') ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <a href="my_tickets.php?view=assigned" class="text-decoration-none">
            <div class="o-card text-center shadow-sm" style="background:#f3f4f6;">
                <div class="fs-1 fw-bold text-warning"><?= $assigned_tickets ?></div>
                <div class="text-muted">Assigned To Me</div>
            </div>
        </a>
    </div>
</div>

<!-- Ticket Status Box -->
<div class="o-card mb-4 ticket-status-box">
    <h4 class="mb-3">Ticket Status Overview <small><i class="bi bi-arrow-clockwise refresh-icon" id="refresh-status" title="Refresh status"></i></small></h4>
    <div class="row g-3" id="ticket-status-container">
        <div class="col-md-4">
            <div class="status-card open" onclick="location.href='<?= htmlspecialchars($openLink) ?>'">
                <div class="status-icon">
                    <i class="bi bi-envelope-paper"></i>
                </div>
                <div class="status-details">
                    <div class="status-count" id="open-count"><?= $open_tickets ?></div>
                    <div class="status-label">Open Tickets</div>
                </div>
                <div class="status-progress">
                    <div class="progress">
                        <div class="progress-bar bg-info" role="progressbar" id="open-progress"
                             style="width: <?= $total_tickets > 0 ? ($open_tickets / $total_tickets) * 100 : 0 ?>%" 
                             aria-valuenow="<?= $open_tickets ?>" aria-valuemin="0" aria-valuemax="<?= $total_tickets ?>"></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="status-card in-progress" onclick="location.href='<?= htmlspecialchars($inProgressLink) ?>'">
                <div class="status-icon">
                    <i class="bi bi-hourglass-split"></i>
                </div>
                <div class="status-details">
                    <div class="status-count" id="in-progress-count"><?= $in_progress_tickets ?></div>
                    <div class="status-label">In Progress</div>
                </div>
                <div class="status-progress">
                    <div class="progress">
                        <div class="progress-bar bg-warning" role="progressbar" id="in-progress-progress"
                             style="width: <?= $total_tickets > 0 ? ($in_progress_tickets / $total_tickets) * 100 : 0 ?>%" 
                             aria-valuenow="<?= $in_progress_tickets ?>" aria-valuemin="0" aria-valuemax="<?= $total_tickets ?>"></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="status-card closed" onclick="location.href='<?= htmlspecialchars($closedLink) ?>'">
                <div class="status-icon">
                    <i class="bi bi-check-circle"></i>
                </div>
                <div class="status-details">
                    <div class="status-count" id="closed-count"><?= $closed_tickets ?></div>
                    <div class="status-label">Closed Tickets</div>
                </div>
                <div class="status-progress">
                    <div class="progress">
                        <div class="progress-bar bg-success" role="progressbar" id="closed-progress"
                             style="width: <?= $total_tickets > 0 ? ($closed_tickets / $total_tickets) * 100 : 0 ?>%" 
                             aria-valuenow="<?= $closed_tickets ?>" aria-valuemin="0" aria-valuemax="<?= $total_tickets ?>"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Recent Tickets Section -->
<div class="o-card mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0">Recent Tickets</h4>
        <a href="<?= htmlspecialchars($viewAllLink) ?>" class="btn btn-sm btn-outline-primary">View All</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Subject</th>
                    <th>Status</th>
                    <th>Priority</th>
                    <th>Created</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php
                // Fetch recent 5 tickets
                // For Admin/Staff: created by user
                // For Engineer: in their department
                
                if ($role === 'admin') {
                    $recentStmt = $conn->prepare("SELECT ticket_id, subject, status, priority, created_at FROM tickets WHERE location_id = ? ORDER BY created_at DESC LIMIT 5");
                    $recentStmt->bind_param("i", $locationId);
                } elseif (in_array($role, ['engineer', 'staff'], true) && !empty($deptName)) {
                    if (($role === 'staff') && !empty($subDeptName)) {
                        $recentStmt = $conn->prepare("SELECT ticket_id, subject, status, priority, created_at FROM tickets WHERE location_id = ? AND department = ? AND sub_department = ? ORDER BY created_at DESC LIMIT 5");
                        $recentStmt->bind_param("iss", $locationId, $deptName, $subDeptName);
                    } else {
                        $recentStmt = $conn->prepare("SELECT ticket_id, subject, status, priority, created_at FROM tickets WHERE location_id = ? AND department = ? ORDER BY created_at DESC LIMIT 5");
                        $recentStmt->bind_param("is", $locationId, $deptName);
                    }
                } else {
                    $recentStmt = $conn->prepare("SELECT ticket_id, subject, status, priority, created_at FROM tickets WHERE user_id = ? AND location_id = ? ORDER BY created_at DESC LIMIT 5");
                    $recentStmt->bind_param("ii", $user_id, $locationId);
                }

                $recentStmt->execute();
                $recentResult = $recentStmt->get_result();
                
                if ($recentResult->num_rows > 0):
                    while ($ticket = $recentResult->fetch_assoc()):
                ?>
                <tr>
                    <td>#<?= $ticket['ticket_id'] ?></td>
                    <td><?= htmlspecialchars($ticket['subject']) ?></td>
                    <td>
                        <?php
                        $statusClass = '';
                        switch($ticket['status']) {
                            case 'open': $statusClass = 'bg-info'; break;
                            case 'in_progress': $statusClass = 'bg-warning text-dark'; break;
                            case 'closed': $statusClass = 'bg-success'; break;
                            default: $statusClass = 'bg-secondary';
                        }
                        ?>
                        <span class="badge <?= $statusClass ?>"><?= ucfirst(str_replace('_', ' ', $ticket['status'])) ?></span>
                    </td>
                    <td><?= ucfirst($ticket['priority']) ?></td>
                    <td><small class="text-muted"><?= date('M d, Y', strtotime($ticket['created_at'])) ?></small></td>
                    <td>
                        <a href="view_ticket.php?id=<?= $ticket['ticket_id'] ?>" class="btn btn-sm btn-primary">View</a>
                    </td>
                </tr>
                <?php endwhile; ?>
                <?php else: ?>
                <tr>
                    <td colspan="6" class="text-center text-muted py-3">No recent tickets found.</td>
                </tr>
                <?php endif; ?>
                <?php $recentStmt->close(); ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($role === 'admin'): ?>
<div class="o-card mb-4">
    <h4 class="mb-3">Tickets by Department</h4>
    <?php
    $deptTickets = [];
    // Fetch all tickets grouped by department
    $stmt = $conn->prepare("SELECT t.ticket_id, t.subject, t.department, t.status, u.username as assigned_username 
                           FROM tickets t 
                           LEFT JOIN login_crd u ON t.assigned_to = u.id 
                           WHERE t.location_id = ?
                           ORDER BY t.department, t.created_at DESC");
    $stmt->bind_param('i', $locationId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $deptTickets[$row['department']][] = $row;
    }
    $stmt->close();
    ?>
    
    <?php if (empty($deptTickets)): ?>
        <p class="text-muted">No tickets found.</p>
    <?php else: ?>
        <div class="accordion" id="accordionDeptAssign">
            <?php $i = 0; foreach ($deptTickets as $dept => $tickets): $i++; ?>
                <div class="accordion-item">
                    <h2 class="accordion-header" id="heading<?= $i ?>">
                        <button class="accordion-button <?= $i > 1 ? 'collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#collapse<?= $i ?>" aria-expanded="<?= $i === 1 ? 'true' : 'false' ?>" aria-controls="collapse<?= $i ?>">
                            <?= htmlspecialchars($dept) ?> <span class="badge bg-primary ms-2"><?= count($tickets) ?> Tickets</span>
                        </button>
                    </h2>
                    <div id="collapse<?= $i ?>" class="accordion-collapse collapse <?= $i === 1 ? 'show' : '' ?>" aria-labelledby="heading<?= $i ?>" data-bs-parent="#accordionDeptAssign">
                        <div class="accordion-body p-0">
                            <div class="list-group list-group-flush">
                                <?php foreach ($tickets as $t): ?>
                                    <a href="view_ticket.php?id=<?= $t['ticket_id'] ?>" class="list-group-item list-group-item-action">
                                        <div class="d-flex w-100 justify-content-between">
                                            <h6 class="mb-1">#<?= $t['ticket_id'] ?> – <?= htmlspecialchars($t['subject']) ?></h6>
                                            <?php if (!empty($t['assigned_username'])): ?>
                                                <small class="text-muted">Assigned to: <strong><?= htmlspecialchars($t['assigned_username']) ?></strong></small>
                                            <?php else: ?>
                                                <small class="text-muted fst-italic">Unassigned</small>
                                            <?php endif; ?>
                                        </div>
                                        <p class="mb-1 text-muted small">Status: <span class="badge bg-<?= $t['status']=='open'?'info':($t['status']=='closed'?'success':'warning') ?>"><?= $t['status'] ?></span></p>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<script>
// Function to update ticket status counts
function updateTicketCounts() {
    fetch('get_ticket_counts.php')
        .then(response => response.json())
        .then(data => {
            // Update counts
            document.getElementById('open-count').textContent = data.open_tickets;
            document.getElementById('in-progress-count').textContent = data.in_progress_tickets;
            document.getElementById('closed-count').textContent = data.closed_tickets;
            
            // Update progress bars
            const total = data.total_tickets;
            if (total > 0) {
                document.getElementById('open-progress').style.width = (data.open_tickets / total * 100) + '%';
                document.getElementById('in-progress-progress').style.width = (data.in_progress_tickets / total * 100) + '%';
                document.getElementById('closed-progress').style.width = (data.closed_tickets / total * 100) + '%';
                
                // Update aria values
                document.getElementById('open-progress').setAttribute('aria-valuenow', data.open_tickets);
                document.getElementById('in-progress-progress').setAttribute('aria-valuenow', data.in_progress_tickets);
                document.getElementById('closed-progress').setAttribute('aria-valuenow', data.closed_tickets);
            }
        })
        .catch(error => console.error('Error fetching ticket counts:', error));
}

// Update counts every 30 seconds
setInterval(updateTicketCounts, 30000);

// Manual refresh when clicking the refresh icon
document.getElementById('refresh-status').addEventListener('click', function() {
    this.classList.add('rotating');
    updateTicketCounts();
    setTimeout(() => {
        this.classList.remove('rotating');
    }, 1000);
});

// Add animation for status changes
const countElements = document.querySelectorAll('.status-count');
const originalValues = {};

countElements.forEach(el => {
    originalValues[el.id] = el.textContent;
    
    // Create MutationObserver to watch for content changes
    const observer = new MutationObserver((mutations) => {
        mutations.forEach((mutation) => {
            if (mutation.type === 'childList' && mutation.target.textContent !== originalValues[el.id]) {
                el.classList.add('count-changed');
                originalValues[el.id] = el.textContent;
                setTimeout(() => {
                    el.classList.remove('count-changed');
                }, 1500);
            }
        });
    });
    
    observer.observe(el, { childList: true });
});
</script>

<style>
.refresh-icon {
    cursor: pointer;
    font-size: 0.8rem;
    transition: transform 0.5s ease;
    color: #6c757d;
}

.refresh-icon:hover {
    color: #0d6efd;
}

.rotating {
    animation: rotate 1s linear;
}

@keyframes rotate {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

.count-changed {
    animation: highlight 1.5s ease;
}

@keyframes highlight {
    0% { transform: scale(1); }
    50% { transform: scale(1.2); color: #0d6efd; }
    100% { transform: scale(1); }
}
</style>



<div class="o-card mb-4">
    <h4 class="mb-3">Tickets Overview</h4>
    <div style="width:100%;max-width:520px;margin:auto;">
        <canvas id="ticketsChart" style="width:100%;height:280px;"></canvas>
    </div>
    <div class="d-flex justify-content-center gap-3 mt-2">
        <span class="badge" style="background:#0d6efd;">Open</span>
        <span class="badge" style="background:#ffc107;color:#000;">In Progress</span>
        <span class="badge" style="background:#28a745;">Closed</span>
    </div>
    <div class="text-center text-muted mt-1" style="font-size:.9rem;">Distribution of your tickets</div>
    </div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.2.0"></script>
<script>
const chartCanvas = document.getElementById('ticketsChart');
const ctx = chartCanvas.getContext('2d');
const dataSet = [<?= $open_tickets ?>, <?= $in_progress_tickets ?>, <?= $closed_tickets ?>];
const totalTickets = dataSet.reduce((a,b)=>a+b,0);
const ticketsChart = new Chart(ctx, {
    type: 'doughnut',
    data: {
        labels: ['Open', 'In Progress', 'Closed'],
        datasets: [{
            data: dataSet,
            backgroundColor: ['#0d6efd', '#ffc107', '#28a745'],
            borderColor: '#ffffff',
            borderWidth: 2,
            hoverOffset: 6
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '60%',
        plugins: {
            legend: { display: false },
            datalabels: {
                color: '#111',
                formatter: (value, ctx) => {
                    const p = totalTickets ? Math.round((value/totalTickets)*100) : 0;
                    return value + ' (' + p + '%)';
                },
                font: { weight: 'bold', size: window.innerWidth < 500 ? 11 : 13 }
            },
            tooltip: {
                backgroundColor: '#fff',
                titleColor: '#333',
                bodyColor: '#333',
                borderColor: '#eee',
                borderWidth: 1,
                padding: 12,
                displayColors: true
            }
        }
    },
    plugins: [ChartDataLabels]
});
</script>

<?php include 'layout_footer.php'; ?>
