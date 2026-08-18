<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$role = $_SESSION['role'] ?? '';
$isAdmin = ($role === 'admin');
// Only admins can create projects; staff/engineers can still create tasks
$canCreateProject = $isAdmin;

// Create tables if not exist (simple bootstrap)
$conn->query("CREATE TABLE IF NOT EXISTS projects (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  description TEXT NULL,
  created_by INT NOT NULL,
  start_at DATETIME NULL,
  end_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB");

$conn->query("CREATE TABLE IF NOT EXISTS project_tasks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  project_id INT NOT NULL,
  title VARCHAR(255) NOT NULL,
  description TEXT NULL,
  status ENUM('todo','in_progress','done') DEFAULT 'todo',
  assignee VARCHAR(255) NULL,
  due_date DATE NULL,
  start_at DATETIME NULL,
  end_at DATETIME NULL,
  parent_id INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_task_parent FOREIGN KEY (parent_id) REFERENCES project_tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB");

// Defensive migration: add due_date if missing on existing installs
$colCheck = $conn->query("SHOW COLUMNS FROM project_tasks LIKE 'due_date'");
if ($colCheck && $colCheck->num_rows === 0) {
    $conn->query("ALTER TABLE project_tasks ADD COLUMN due_date DATE NULL AFTER assignee");
}
// Defensive migration: add parent_id if missing
$colCheck2 = $conn->query("SHOW COLUMNS FROM project_tasks LIKE 'parent_id'");
if ($colCheck2 && $colCheck2->num_rows === 0) {
    $conn->query("ALTER TABLE project_tasks ADD COLUMN parent_id INT NULL AFTER due_date");
}
// Defensive migration: add start_at/end_at columns if missing
$colCheck3 = $conn->query("SHOW COLUMNS FROM project_tasks LIKE 'start_at'");
if ($colCheck3 && $colCheck3->num_rows === 0) {
    $conn->query("ALTER TABLE project_tasks ADD COLUMN start_at DATETIME NULL AFTER due_date");
}
$colCheck4 = $conn->query("SHOW COLUMNS FROM project_tasks LIKE 'end_at'");
if ($colCheck4 && $colCheck4->num_rows === 0) {
    $conn->query("ALTER TABLE project_tasks ADD COLUMN end_at DATETIME NULL AFTER start_at");
}
// Defensive migration for projects start/end
$pcol1 = $conn->query("SHOW COLUMNS FROM projects LIKE 'start_at'");
if ($pcol1 && $pcol1->num_rows === 0) {
    $conn->query("ALTER TABLE projects ADD COLUMN start_at DATETIME NULL AFTER created_by");
}
$pcol2 = $conn->query("SHOW COLUMNS FROM projects LIKE 'end_at'");
if ($pcol2 && $pcol2->num_rows === 0) {
    $conn->query("ALTER TABLE projects ADD COLUMN end_at DATETIME NULL AFTER start_at");
}

// Ensure notifications table exists (used for completion alerts)
$conn->query("CREATE TABLE IF NOT EXISTS notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  message VARCHAR(500) NOT NULL,
  is_read TINYINT(1) DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX(user_id)
) ENGINE=InnoDB");

// Handle create project
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_project'])) {
    if (!$canCreateProject) {
        http_response_code(403);
        echo 'Forbidden';
        exit;
    }
    $name = trim($_POST['project_name'] ?? '');
    $description = trim($_POST['project_description'] ?? '');
    $pstart = $_POST['project_start'] ?? null;
    $pend = $_POST['project_end'] ?? null;
    if ($name !== '') {
        $stmt = $conn->prepare("INSERT INTO projects (name, description, created_by, start_at, end_at) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param('ssiss', $name, $description, $_SESSION['user_id'], $pstart, $pend);
        $stmt->execute();
        header('Location: projects.php?created=1');
        exit;
    }
}

// Handle delete project (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_project'])) {
    if (!$isAdmin) {
        http_response_code(403);
        echo 'Forbidden';
        exit;
    }
    $pidDelete = (int)($_POST['project_id'] ?? 0);
    if ($pidDelete > 0) {
        $stmt = $conn->prepare("DELETE FROM projects WHERE id = ?");
        $stmt->bind_param('i', $pidDelete);
        $stmt->execute();
    }
    header('Location: projects.php');
    exit;
}

// Handle create task
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_task'])) {
    $projectId = (int)($_POST['project_id'] ?? 0);
    $title = trim($_POST['task_title'] ?? '');
    $assignee = trim($_POST['task_assignee'] ?? '');
    $due = $_POST['task_due'] ?? null;
    $parentId = (isset($_POST['task_parent']) && $_POST['task_parent'] !== '') ? (int)$_POST['task_parent'] : null;
    $tstart = $_POST['task_start'] ?? null;
    $tend = $_POST['task_end'] ?? null;
    if ($projectId > 0 && $title !== '') {
        if ($parentId) {
            $stmt = $conn->prepare("INSERT INTO project_tasks (project_id, title, assignee, due_date, start_at, end_at, parent_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('issssss', $projectId, $title, $assignee, $due, $tstart, $tend, $parentId);
        } else {
            $stmt = $conn->prepare("INSERT INTO project_tasks (project_id, title, assignee, due_date, start_at, end_at) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('isssss', $projectId, $title, $assignee, $due, $tstart, $tend);
        }
        $stmt->execute();
        
        // Notify Assignee
        if (!empty($assignee)) {
            $stmtU = $conn->prepare("SELECT id FROM login_crd WHERE username = ?");
            $stmtU->bind_param("s", $assignee);
            $stmtU->execute();
            $stmtU->bind_result($assigneeId);
            $stmtU->fetch();
            $stmtU->close();

            if (!empty($assigneeId)) {
                $msg = "You have been assigned to task '" . $title . "' in Project #" . $projectId;
                $link = "projects.php?pid=" . $projectId;
                $stmtN = $conn->prepare("INSERT INTO notifications (user_id, message, link) VALUES (?, ?, ?)");
                $stmtN->bind_param("iss", $assigneeId, $msg, $link);
                $stmtN->execute();
                $stmtN->close();
            }
        }

        header('Location: projects.php?pid=' . $projectId);
        exit;
    }
}

// Handle status update (drag/drop simulation via POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['move_task'])) {
    $taskId = (int)($_POST['task_id'] ?? 0);
    $newStatus = $_POST['new_status'] ?? 'todo';
    if ($taskId > 0 && in_array($newStatus, ['todo','in_progress','done'], true)) {
        $stmt = $conn->prepare("UPDATE project_tasks SET status = ? WHERE id = ?");
        $stmt->bind_param('si', $newStatus, $taskId);
        $stmt->execute();
        // Notifications on completion
        if ($newStatus === 'done') {
            // Task title and project id
            $t = $conn->prepare("SELECT title, project_id FROM project_tasks WHERE id = ?");
            $t->bind_param('i', $taskId);
            $t->execute();
            $tRes = $t->get_result()->fetch_assoc();
            if ($tRes) {
                $msg = "Task '" . $tRes['title'] . "' completed in Project #" . $tRes['project_id'];
                $n = $conn->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
                $n->bind_param('is', $_SESSION['user_id'], $msg);
                $n->execute();
                // If all tasks done in project -> project completed
                $q = $conn->prepare("SELECT COUNT(*) AS remaining FROM project_tasks WHERE project_id = ? AND status <> 'done'");
                $q->bind_param('i', $tRes['project_id']);
                $q->execute();
                $rem = $q->get_result()->fetch_assoc();
                if ($rem && (int)$rem['remaining'] === 0) {
                    $msg2 = "Project #" . $tRes['project_id'] . " completed";
                    $n2 = $conn->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
                    $n2->bind_param('is', $_SESSION['user_id'], $msg2);
                    $n2->execute();
                }
            }
        }
        header('Location: projects.php?pid=' . (int)($_POST['project_id'] ?? 0));
        exit;
    }
}

// Data
$pid = (int)($_GET['pid'] ?? 0);
$projectName = null;
$projects = $conn->query("SELECT id, name, description, created_at FROM projects ORDER BY created_at DESC");

$tasks = null;
if ($pid > 0) {
    $pstmt = $conn->prepare("SELECT name FROM projects WHERE id = ?");
    $pstmt->bind_param('i', $pid);
    $pstmt->execute();
    $pRes = $pstmt->get_result()->fetch_assoc();
    $projectName = $pRes ? $pRes['name'] : ('Project #' . $pid);
    $stmt = $conn->prepare("SELECT id, title, description, status, assignee, due_date, parent_id FROM project_tasks WHERE project_id = ? ORDER BY id DESC");
    $stmt->bind_param('i', $pid);
    $stmt->execute();
    $tasks = $stmt->get_result();
}

// Load users for assignee dropdown (staff/admin/engineer)
$allUsers = [];
$uRes = $conn->query("SELECT username, role FROM login_crd ORDER BY role, username");
if ($uRes) {
    while ($u = $uRes->fetch_assoc()) { $allUsers[] = $u; }
}

$pageTitle = 'Projects';
$activeMenu = 'projects';
include 'layout.php';
?>

<?php if (isset($_GET['created']) && $_GET['created']=='1'): ?>
<div class="o-card elevated mb-3" style="border-left:4px solid #10b981;">
    <strong>Project created</strong>
    <div class="text-muted">Your project was created successfully.</div>
</div>
<?php endif; ?>

<div class="o-card elevated mb-4">
    <div class="row align-items-center">
        <div class="col">
            <h2 class="mb-0">Projects</h2>
            <div class="text-muted">Create and manage projects with a simple Kanban board</div>
        </div>
        <div class="col-auto">
            <?php if ($canCreateProject): ?>
                <button class="btn btn-primary" data-bs-toggle="collapse" data-bs-target="#newProject">New Project</button>
            <?php else: ?>
                <span class="o-badge warning"><span class="dot"></span>Project creation disabled</span>
            <?php endif; ?>
        </div>
    </div>
    <div id="newProject" class="collapse mt-3">
        <form method="post" class="row g-2">
            <input type="hidden" name="create_project" value="1">
            <div class="col-md-4">
                <label>Name</label>
                <input name="project_name" class="form-control o-input" required>
            </div>
            <div class="col-md-6">
                <label>Description</label>
                <input name="project_description" class="form-control o-input">
            </div>
            <div class="col-md-3">
                <label>Start (date & time)</label>
                <input type="datetime-local" name="project_start" class="form-control o-input">
            </div>
            <div class="col-md-3">
                <label>End (date & time)</label>
                <input type="datetime-local" name="project_end" class="form-control o-input">
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-success w-100">Create</button>
            </div>
        </form>
    </div>
</div>

<div class="o-card mb-4">
    <div class="table-responsive">
        <table class="o-table">
            <thead>
                <tr>
                    <th>Project</th>
                    <th>Description</th>
                    <th>Created</th>
                    <th>Board</th>
                    <?php if ($isAdmin): ?>
                        <th>Actions</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php while ($p = $projects->fetch_assoc()): ?>
                    <tr>
                        <td><?= htmlspecialchars($p['name']) ?></td>
                        <td><?= htmlspecialchars($p['description']) ?></td>
                        <td><?= htmlspecialchars($p['created_at']) ?></td>
                        <td>
                            <a class="btn btn-info btn-sm" href="projects.php?pid=<?= $p['id'] ?>">Open</a>
                            <a class="btn btn-primary btn-sm" href="view_project.php?id=<?= $p['id'] ?>">View</a>
                        </td>
                        <?php if ($isAdmin): ?>
                        <td>
                            <form method="post" onsubmit="return confirm('Delete this project and all its tasks?');" class="d-inline">
                                <input type="hidden" name="delete_project" value="1">
                                <input type="hidden" name="project_id" value="<?= $p['id'] ?>">
                                <button class="btn btn-danger btn-sm">Delete</button>
                            </form>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($pid > 0): ?>
<?php
    // Overdue detection for notification banner
    $overdueCount = 0;
    if ($tasks) {
        mysqli_data_seek($tasks, 0);
        while ($tmp = $tasks->fetch_assoc()) {
            if (!empty($tmp['due_date']) && strtotime($tmp['due_date']) < strtotime('today') && $tmp['status'] !== 'done') {
                $overdueCount++;
            }
        }
        mysqli_data_seek($tasks, 0);
    }
?>

<?php if ($overdueCount > 0): ?>
<div class="o-card elevated mb-3" style="border-left:4px solid #ef4444;">
    <strong><?= $overdueCount ?> task<?= $overdueCount>1?'s':'' ?> overdue</strong>
    <div class="text-muted">Please review and update deadlines or progress.</div>
</div>
<?php endif; ?>

<div class="o-card elevated mb-3">
    <div class="row align-items-center">
        <div class="col"><h3 class="mb-0">Board: <?= htmlspecialchars($projectName ?? ('Project #' . $pid)) ?></h3></div>
        <div class="col-auto">
            <button class="btn btn-secondary" data-bs-toggle="collapse" data-bs-target="#newTask">New Task</button>
        </div>
    </div>
    <div id="newTask" class="collapse mt-3">
        <form method="post" class="row g-2">
            <input type="hidden" name="create_task" value="1">
            <input type="hidden" name="project_id" value="<?= $pid ?>">
            <div class="col-12">
                <div class="text-muted" style="font-size:13px;">New task in project: <strong><?= htmlspecialchars($projectName ?? ('Project #' . $pid)) ?></strong></div>
            </div>
            <div class="col-md-5">
                <label>Title</label>
                <input name="task_title" class="form-control o-input" required>
            </div>
            <div class="col-md-4">
                <label>Assignee</label>
                <select name="task_assignee" class="form-control o-select">
                    <option value="">-- Unassigned --</option>
                    <?php
                        $roles = ['admin'=>'Admins', 'engineer'=>'Engineers', 'staff'=>'Staff'];
                        foreach ($roles as $rKey => $rLabel) {
                            $printed = false;
                            foreach ($allUsers as $usr) {
                                if ($usr['role'] === $rKey) {
                                    if (!$printed) { echo '<optgroup label="'.htmlspecialchars($rLabel).'">'; $printed = true; }
                                    echo '<option value="'.htmlspecialchars($usr['username']).'">'.htmlspecialchars($usr['username']).'</option>';
                                }
                            }
                            if ($printed) { echo '</optgroup>'; }
                        }
                    ?>
                </select>
            </div>
            <div class="col-md-3">
                <label>Due date</label>
                <input type="date" name="task_due" class="form-control o-input">
            </div>
            <div class="col-md-3">
                <label>Start (date & time)</label>
                <input type="datetime-local" name="task_start" class="form-control o-input">
            </div>
            <div class="col-md-3">
                <label>End (date & time)</label>
                <input type="datetime-local" name="task_end" class="form-control o-input">
            </div>
            <div class="col-md-6 d-flex align-items-end">
                <button type="submit" class="btn btn-success w-100">Add Task / Subtask</button>
            </div>
        </form>
    </div>
</div>

<div class="row g-3">
    <?php
        $columns = [
            'todo' => 'To Do',
            'in_progress' => 'In Progress',
            'done' => 'Done'
        ];
        $colTasks = ['todo'=>[], 'in_progress'=>[], 'done'=>[]];
        if ($tasks) {
            while ($t = $tasks->fetch_assoc()) { $colTasks[$t['status']][] = $t; }
        }
    ?>
    <?php foreach ($columns as $key => $title): ?>
        <div class="col-md-4">
            <div class="o-card elevated">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <strong><?= $title ?></strong>
                    <span class="o-badge info"><span class="dot"></span><?= count($colTasks[$key]) ?></span>
                </div>
                <?php foreach ($colTasks[$key] as $task): ?>
                    <div class="o-card mb-2">
                        <div class="fw-semibold"><?= htmlspecialchars($task['title']) ?></div>
                        <div class="text-muted" style="font-size:12px;">Assignee: <?= htmlspecialchars($task['assignee'] ?: 'Unassigned') ?></div>
                        <?php if (!empty($task['due_date'])): ?>
                            <?php $overdue = (strtotime($task['due_date']) < strtotime('today') && $task['status'] !== 'done'); ?>
                            <div style="font-size:12px;">
                                Due: <span class="<?= $overdue ? 'text-danger' : 'text-muted' ?>"><?= htmlspecialchars($task['due_date']) ?></span>
                                <?php if ($overdue): ?>
                                    <span class="o-badge danger"><span class="dot"></span>Overdue</span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <div class="mt-2">
                            <a class="btn btn-primary btn-sm" href="view_task.php?task_id=<?= $task['id'] ?>" target="_blank">View</a>
                        </div>
                        <?php
                            // Render subtasks
                            $subs = $conn->prepare("SELECT id, title, status, due_date FROM project_tasks WHERE parent_id = ? ORDER BY id ASC");
                            $subs->bind_param('i', $task['id']);
                            $subs->execute();
                            $subRows = $subs->get_result();
                            if ($subRows->num_rows > 0): ?>
                            <div class="mt-2" style="background:#fafafa; border:1px solid var(--o-border); border-radius:8px; padding:8px;">
                                <?php $i=1; while ($st = $subRows->fetch_assoc()): ?>
                                    <?php $sOver = (!empty($st['due_date']) && strtotime($st['due_date']) < strtotime('today') && $st['status'] !== 'done'); ?>
                                    <div class="d-flex justify-content-between align-items-center" style="font-size:13px;">
                                        <div>
                                            <span class="text-muted" style="width:18px; display:inline-block;"><?= $i ?>.</span>
                                            <span class="o-badge <?= $st['status']==='done'?'success':($st['status']==='in_progress'?'info':'') ?>"><span class="dot"></span><?= htmlspecialchars($st['status']) ?></span>
                                            <?= htmlspecialchars($st['title']) ?>
                                            <?php if (!empty($st['due_date'])): ?>
                                                <span class="<?= $sOver ? 'text-danger' : 'text-muted' ?>">(<?= htmlspecialchars($st['due_date']) ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                        <form method="post" class="d-inline">
                                            <input type="hidden" name="move_task" value="1">
                                            <input type="hidden" name="task_id" value="<?= $st['id'] ?>">
                                            <input type="hidden" name="project_id" value="<?= $pid ?>">
                                            <?php if ($st['status'] !== 'done'): ?>
                                                <button name="new_status" value="done" class="btn btn-success btn-sm">Mark Done</button>
                                            <?php endif; ?>
                                        </form>
                                    </div>
                                <?php $i++; endwhile; ?>
                            </div>
                        <?php endif; ?>
                        <form method="post" class="mt-2 d-flex gap-1">
                            <input type="hidden" name="move_task" value="1">
                            <input type="hidden" name="task_id" value="<?= $task['id'] ?>">
                            <input type="hidden" name="project_id" value="<?= $pid ?>">
                            <?php foreach ($columns as $sKey => $sName): if ($sKey === $key) continue; ?>
                                <button name="new_status" value="<?= $sKey ?>" class="btn btn-secondary btn-sm">Move to <?= $sName ?></button>
                            <?php endforeach; ?>
                        </form>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($colTasks[$key])): ?>
                    <div class="text-muted">No tasks</div>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php include 'layout_footer.php'; ?>

