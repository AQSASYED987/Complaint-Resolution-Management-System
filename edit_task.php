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

// Fetch task
$stmt = $conn->prepare("SELECT * FROM project_tasks WHERE id = ?");
$stmt->bind_param('i', $taskId);
$stmt->execute();
$task = $stmt->get_result()->fetch_assoc();
if (!$task) {
    echo '<div class="o-card">Task not found.</div>';
    exit;
}

// Handle update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_task'])) {
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status = $_POST['status'] ?? 'todo';
    $assignee = trim($_POST['assignee'] ?? '');
    $due_date = $_POST['due_date'] ?? null;
    $start_at = $_POST['start_at'] ?? null;
    $end_at = $_POST['end_at'] ?? null;
    $stmt2 = $conn->prepare("UPDATE project_tasks SET title=?, description=?, status=?, assignee=?, due_date=?, start_at=?, end_at=? WHERE id=?");
    $stmt2->bind_param('sssssssi', $title, $description, $status, $assignee, $due_date, $start_at, $end_at, $taskId);
    $stmt2->execute();
    header("Location: view_task.php?task_id=$taskId&updated=1");
    exit;
}

// Load users for assignee dropdown
$allUsers = [];
$uRes = $conn->query("SELECT username, role FROM login_crd ORDER BY role, username");
if ($uRes) {
    while ($u = $uRes->fetch_assoc()) { $allUsers[] = $u; }
}

$pageTitle = 'Edit Task';
$activeMenu = 'projects';
include 'layout.php';
?>
<style>
.edit-task-card { max-width: 600px; margin: 40px auto; background: #fff; border-radius: 16px; box-shadow: 0 4px 24px rgba(0,0,0,0.08); padding: 32px 28px 24px 28px; }
.edit-task-card h2 { font-size: 2rem; margin-bottom: 18px; font-weight: 700; letter-spacing: -1px; }
</style>
<div class="edit-task-card">
    <h2><i class="fa fa-edit"></i> Edit Task</h2>
    <form method="post">
        <input type="hidden" name="update_task" value="1">
        <div class="mb-3">
            <label>Title</label>
            <input name="title" class="form-control o-input" value="<?= htmlspecialchars($task['title']) ?>" required>
        </div>
        <div class="mb-3">
            <label>Description</label>
            <textarea name="description" class="form-control o-textarea" rows="4"><?= htmlspecialchars($task['description']) ?></textarea>
        </div>
        <div class="mb-3">
            <label>Status</label>
            <select name="status" class="form-control o-select">
                <option value="todo" <?= $task['status']==='todo'?'selected':'' ?>>To Do</option>
                <option value="in_progress" <?= $task['status']==='in_progress'?'selected':'' ?>>In Progress</option>
                <option value="done" <?= $task['status']==='done'?'selected':'' ?>>Done</option>
            </select>
        </div>
        <div class="mb-3">
            <label>Assignee</label>
            <select name="assignee" class="form-control o-select">
                <option value="">-- Unassigned --</option>
                <?php
                $roles = ['admin'=>'Admins', 'engineer'=>'Engineers', 'staff'=>'Staff'];
                foreach ($roles as $rKey => $rLabel) {
                    $printed = false;
                    foreach ($allUsers as $usr) {
                        if ($usr['role'] === $rKey) {
                            if (!$printed) { echo '<optgroup label="'.htmlspecialchars($rLabel).'">'; $printed = true; }
                            $selected = ($task['assignee'] === $usr['username']) ? 'selected' : '';
                            echo '<option value="'.htmlspecialchars($usr['username']).'" '.$selected.'>'.htmlspecialchars($usr['username']).'</option>';
                        }
                    }
                    if ($printed) { echo '</optgroup>'; }
                }
                ?>
            </select>
        </div>
        <div class="mb-3">
            <label>Due Date</label>
            <input type="date" name="due_date" class="form-control o-input" value="<?= htmlspecialchars($task['due_date']) ?>">
        </div>
        <div class="mb-3">
            <label>Start (date & time)</label>
            <input type="datetime-local" name="start_at" class="form-control o-input" value="<?= $task['start_at'] ? date('Y-m-d\TH:i', strtotime($task['start_at'])) : '' ?>">
        </div>
        <div class="mb-3">
            <label>End (date & time)</label>
            <input type="datetime-local" name="end_at" class="form-control o-input" value="<?= $task['end_at'] ? date('Y-m-d\TH:i', strtotime($task['end_at'])) : '' ?>">
        </div>
        <div class="d-flex gap-2 mt-4">
            <button class="btn btn-success"><i class="fa fa-save"></i> Save Changes</button>
            <a href="view_task.php?task_id=<?= $task['id'] ?>" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer" />
<?php include 'layout_footer.php'; ?>
