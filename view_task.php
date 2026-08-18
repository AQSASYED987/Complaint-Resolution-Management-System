<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$taskId = isset($_GET['task_id']) ? (int)$_GET['task_id'] : 0;
if ($taskId <= 0) {
    echo '<div class="o-card">Invalid task ID.</div>';
    exit;
}

$stmt = $conn->prepare("SELECT t.*, p.name AS project_name FROM project_tasks t LEFT JOIN projects p ON t.project_id = p.id WHERE t.id = ?");
$stmt->bind_param('i', $taskId);
$stmt->execute();
$task = $stmt->get_result()->fetch_assoc();
if (!$task) {
    echo '<div class="o-card">Task not found.</div>';
    exit;
}

$pageTitle = 'Task Details';
$activeMenu = 'projects';
include 'layout.php';
?>
<style>
.task-details-card {
    max-width: 600px;
    margin: 40px auto;
    background: #fff;
    border-radius: 16px;
    box-shadow: 0 4px 24px rgba(0,0,0,0.08);
    padding: 32px 28px 24px 28px;
    position: relative;
}
.task-details-card h2 {
    font-size: 2rem;
    margin-bottom: 18px;
    font-weight: 700;
    letter-spacing: -1px;
}
.task-details-row {
    display: flex;
    align-items: center;
    margin-bottom: 16px;
    font-size: 1.08rem;
}
.task-details-row i {
    width: 28px;
    text-align: center;
    color: #0ea5e9;
    font-size: 1.2em;
    margin-right: 10px;
}
.task-status {
    display: inline-block;
    padding: 4px 14px;
    border-radius: 12px;
    font-weight: 600;
    font-size: 1em;
    color: #fff;
}
.task-status.todo { background: #64748b; }
.task-status.in_progress { background: #0ea5e9; }
.task-status.done { background: #10b981; }
.task-details-label { color: #64748b; min-width: 120px; display: inline-block; }
</style>
<div class="task-details-card">
    <h2><i class="fa fa-tasks"></i> <?= htmlspecialchars($task['title']) ?></h2>
    <div class="task-details-row"><i class="fa fa-folder"></i> <span class="task-details-label">Project:</span> <?= htmlspecialchars($task['project_name']) ?></div>
    <div class="task-details-row"><i class="fa fa-align-left"></i> <span class="task-details-label">Description:</span> <?= nl2br(htmlspecialchars($task['description'])) ?: '<span class="text-muted">No description</span>' ?></div>
    <div class="task-details-row"><i class="fa fa-flag"></i> <span class="task-details-label">Status:</span> <span class="task-status <?= htmlspecialchars($task['status']) ?>"><?= htmlspecialchars(ucwords(str_replace('_',' ', $task['status']))) ?></span></div>
    <div class="task-details-row"><i class="fa fa-user"></i> <span class="task-details-label">Assignee:</span> <?= htmlspecialchars($task['assignee'] ?: 'Unassigned') ?></div>
    <div class="task-details-row"><i class="fa fa-calendar"></i> <span class="task-details-label">Due Date:</span> <?= htmlspecialchars($task['due_date'] ?: '-') ?></div>
    <div class="task-details-row"><i class="fa fa-hourglass-start"></i> <span class="task-details-label">Start:</span> <?= htmlspecialchars($task['start_at'] ?: '-') ?></div>
    <div class="task-details-row"><i class="fa fa-hourglass-end"></i> <span class="task-details-label">End:</span> <?= htmlspecialchars($task['end_at'] ?: '-') ?></div>
    <div class="task-details-row"><i class="fa fa-clock"></i> <span class="task-details-label">Created:</span> <?= htmlspecialchars($task['created_at']) ?></div>
    <div class="d-flex gap-2 mt-4">
        <a href="projects.php?pid=<?= $task['project_id'] ?>" class="btn btn-secondary">&larr; Back to Project</a>
        <a href="edit_task.php?task_id=<?= $task['id'] ?>" class="btn btn-warning"><i class="fa fa-edit"></i> Edit</a>
    </div>
</div>
<!-- FontAwesome CDN for icons -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" integrity="sha512-papmQn6Qn6Qn6Qn6Qn6Qn6Qn6Qn6Qn6Qn6Qn6Qn6Qn6Qn6Qn6Qn6Qn6Qn6Qn6Qn6Qn6Qn6Q==" crossorigin="anonymous" referrerpolicy="no-referrer" />
<?php include 'layout_footer.php'; ?>
