<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$role = $_SESSION['role'] ?? '';
$isAdmin = ($role === 'admin');
$projectId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($projectId <= 0) {
    header("Location: projects.php");
    exit;
}

// Fetch project details
$project = null;
$stmt = $conn->prepare("SELECT p.*, u.username as creator_name 
                        FROM projects p 
                        LEFT JOIN login_crd u ON p.created_by = u.id 
                        WHERE p.id = ?");
$stmt->bind_param('i', $projectId);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows > 0) {
    $project = $result->fetch_assoc();
} else {
    header("Location: projects.php");
    exit;
}

// Fetch tasks for this project
$tasks = [];
$taskStmt = $conn->prepare("SELECT * FROM project_tasks WHERE project_id = ? ORDER BY status, due_date ASC");
$taskStmt->bind_param('i', $projectId);
$taskStmt->execute();
$taskResult = $taskStmt->get_result();
while ($task = $taskResult->fetch_assoc()) {
    $tasks[] = $task;
}

// Count tasks by status
$todoCount = $inProgressCount = $doneCount = 0;
foreach ($tasks as $task) {
    if ($task['status'] === 'todo') $todoCount++;
    elseif ($task['status'] === 'in_progress') $inProgressCount++;
    elseif ($task['status'] === 'done') $doneCount++;
}

// Calculate completion percentage
$totalTasks = count($tasks);
$completionPercentage = $totalTasks > 0 ? round(($doneCount / $totalTasks) * 100) : 0;

$pageTitle = 'View Project: ' . htmlspecialchars($project['name']);
$activeMenu = 'projects';
include 'layout.php';
?>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-12">
            <div class="o-card elevated">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h2 class="mb-0"><?= htmlspecialchars($project['name']) ?></h2>
                        <div class="text-muted">Created by <?= htmlspecialchars($project['creator_name']) ?> on <?= date('M d, Y', strtotime($project['created_at'])) ?></div>
                    </div>
                    <div>
                        <?php if ($isAdmin): ?>
                            <a href="edit_project.php?id=<?= $projectId ?>" class="btn btn-primary">
                                <i class="bi bi-pencil"></i> Edit Project
                            </a>
                        <?php endif; ?>
                        <a href="projects.php" class="btn btn-secondary ms-2">
                            <i class="bi bi-arrow-left"></i> Back to Projects
                        </a>
                    </div>
                </div>
                
                <div class="row g-4">
                    <div class="col-md-8">
                        <div class="o-card mb-4">
                            <h4>Project Details</h4>
                            <div class="mb-3">
                                <strong>Description:</strong>
                                <p class="mt-2"><?= nl2br(htmlspecialchars($project['description'] ?: 'No description provided.')) ?></p>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <strong>Start Date:</strong>
                                        <div><?= $project['start_at'] ? date('M d, Y H:i', strtotime($project['start_at'])) : 'Not specified' ?></div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <strong>End Date:</strong>
                                        <div><?= $project['end_at'] ? date('M d, Y H:i', strtotime($project['end_at'])) : 'Not specified' ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="o-card">
                            <h4>Tasks</h4>
                            <?php if (count($tasks) === 0): ?>
                                <div class="alert alert-info">No tasks have been created for this project yet.</div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="o-table">
                                        <thead>
                                            <tr>
                                                <th>Title</th>
                                                <th>Assignee</th>
                                                <th>Due Date</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($tasks as $task): ?>
                                                <?php 
                                                    $statusClass = '';
                                                    $statusText = '';
                                                    
                                                    if ($task['status'] === 'todo') {
                                                        $statusClass = 'secondary';
                                                        $statusText = 'To Do';
                                                    } elseif ($task['status'] === 'in_progress') {
                                                        $statusClass = 'primary';
                                                        $statusText = 'In Progress';
                                                    } elseif ($task['status'] === 'done') {
                                                        $statusClass = 'success';
                                                        $statusText = 'Done';
                                                    }
                                                    
                                                    $overdue = (!empty($task['due_date']) && strtotime($task['due_date']) < strtotime('today') && $task['status'] !== 'done');
                                                ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($task['title']) ?></td>
                                                    <td><?= htmlspecialchars($task['assignee'] ?: 'Unassigned') ?></td>
                                                    <td>
                                                        <?php if (!empty($task['due_date'])): ?>
                                                            <span class="<?= $overdue ? 'text-danger' : '' ?>">
                                                                <?= date('M d, Y', strtotime($task['due_date'])) ?>
                                                                <?= $overdue ? ' <span class="o-badge danger"><span class="dot"></span>Overdue</span>' : '' ?>
                                                            </span>
                                                        <?php else: ?>
                                                            No due date
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><span class="o-badge <?= $statusClass ?>"><span class="dot"></span><?= $statusText ?></span></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <div class="o-card mb-4">
                            <h4>Project Progress</h4>
                            <div class="progress mb-3" style="height: 20px;">
                                <div class="progress-bar bg-success" role="progressbar" style="width: <?= $completionPercentage ?>%;" 
                                     aria-valuenow="<?= $completionPercentage ?>" aria-valuemin="0" aria-valuemax="100">
                                    <?= $completionPercentage ?>%
                                </div>
                            </div>
                            <div class="row text-center g-2">
                                <div class="col-4">
                                    <div class="o-card bg-light">
                                        <div class="h4 mb-0"><?= $todoCount ?></div>
                                        <div class="small text-muted">To Do</div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="o-card bg-light">
                                        <div class="h4 mb-0"><?= $inProgressCount ?></div>
                                        <div class="small text-muted">In Progress</div>
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="o-card bg-light">
                                        <div class="h4 mb-0"><?= $doneCount ?></div>
                                        <div class="small text-muted">Done</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="o-card">
                            <h4>Quick Actions</h4>
                            <div class="d-grid gap-2">
                                <a href="projects.php?pid=<?= $projectId ?>" class="btn btn-info">
                                    <i class="bi bi-kanban"></i> Open Kanban Board
                                </a>
                                <?php if ($isAdmin): ?>
                                    <a href="edit_project.php?id=<?= $projectId ?>" class="btn btn-primary">
                                        <i class="bi bi-pencil"></i> Edit Project
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Bootstrap Icons -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">

<style>
    /* Custom styles for the project view page */
    .progress {
        border-radius: 0.5rem;
        background-color: #e9ecef;
    }
    
    .progress-bar {
        border-radius: 0.5rem;
    }
    
    .o-card {
        transition: all 0.3s ease;
    }
    
    .o-card:hover {
        box-shadow: 0 5px 15px rgba(0,0,0,0.1);
    }
    
    @media (max-width: 767.98px) {
        .col-md-4 {
            margin-top: 1.5rem;
        }
    }
</style>

<?php include 'layout_footer.php'; ?>