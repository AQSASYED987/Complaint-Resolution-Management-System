<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: login.php");
    exit;
}

$currentLocationId = (int)($_SESSION['location_id'] ?? 0);
if ($currentLocationId <= 0) {
    header("Location: login.php");
    exit;
}


// Ensure user_subdepartments table exists for sub-department mapping
$conn->query("CREATE TABLE IF NOT EXISTS user_subdepartments (user_id INT, subdept_id INT, location_id INT NOT NULL DEFAULT 1, PRIMARY KEY(user_id, subdept_id))");
$colEmail = $conn->query("SHOW COLUMNS FROM login_crd LIKE 'email'");
if ($colEmail && $colEmail->num_rows === 0) { $conn->query("ALTER TABLE login_crd ADD COLUMN email VARCHAR(255) UNIQUE"); }

// Handle add user
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_user'])) {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $role = $_POST['role'] ?? 'staff';
    $locationId = $currentLocationId;
    $departmentId = isset($_POST['department_id']) && $_POST['department_id'] !== '' ? (int)$_POST['department_id'] : null;
    $subdeptId = isset($_POST['subdept_id']) && $_POST['subdept_id'] !== '' ? (int)$_POST['subdept_id'] : null;
    if ($username !== '' && $email !== '' && $password !== '') {
        $stmt = $conn->prepare("INSERT INTO login_crd (username, email, password, role, location_id, department_id) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('ssssii', $username, $email, $password, $role, $locationId, $departmentId);
        $stmt->execute();
        $userId = $stmt->insert_id;
        if ($subdeptId) {
            $mapStmt = $conn->prepare("INSERT INTO user_subdepartments (user_id, subdept_id, location_id) VALUES (?, ?, ?)");
            $mapStmt->bind_param('iii', $userId, $subdeptId, $locationId);
            $mapStmt->execute();
        }
        header('Location: users.php?added=1');
        exit;
    }
}

// Handle delete user (prevent self-delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    $uid = (int)($_POST['uid'] ?? 0);
    if ($uid && $uid !== (int)$_SESSION['user_id']) {
        $stmt = $conn->prepare("DELETE FROM login_crd WHERE id = ? AND location_id = ?");
        $stmt->bind_param('ii', $uid, $currentLocationId);
        $stmt->execute();
    }
    header('Location: users.php');
    exit;
}

// Fetch users with sub-department name if set
$stmt = $conn->prepare("SELECT u.id, u.username, u.email, u.role, u.location_id, u.department_id, sd.SubDepartmentName FROM login_crd u LEFT JOIN user_subdepartments us ON u.id = us.user_id LEFT JOIN sub_departments sd ON us.subdept_id = sd.SubDepartmentId WHERE u.location_id = ? ORDER BY u.id DESC");
$stmt->bind_param('i', $currentLocationId);
$stmt->execute();
$users = $stmt->get_result();

$locationMap = [];
$locs = $conn->prepare("SELECT id, location_name FROM locations WHERE id = ? ORDER BY location_name ASC");
$locs->bind_param('i', $currentLocationId);
$locs->execute();
$locsRes = $locs->get_result();
if ($locsRes) { while ($l = $locsRes->fetch_assoc()) { $locationMap[(int)$l['id']] = $l['location_name']; } }

// Preload departments for display and dropdown
$deptMap = [];
$deps = $conn->prepare("SELECT DepartmentId, DepartmentName FROM departments WHERE location_id = ? ORDER BY DepartmentName ASC");
$deps->bind_param('i', $currentLocationId);
$deps->execute();
$depsRes = $deps->get_result();
if ($depsRes) { while ($d = $depsRes->fetch_assoc()) { $deptMap[$d['DepartmentId']] = $d['DepartmentName']; } }

$pageTitle = 'Users';
$activeMenu = 'users';
include 'layout.php';
?>

<?php if (isset($_GET['added'])): ?>
<div class="o-card elevated mb-3" style="border-left:4px solid #10b981;">
    <strong>User added</strong>
    <div class="text-muted">The user account was created successfully.</div>
</div>
<?php endif; ?>

<?php if (isset($_GET['import_success'])): ?>
<div class="o-card elevated mb-3" style="border-left:4px solid #10b981;">
    <strong>Import Completed</strong>
    <div class="text-muted">Imported: <?= (int)$_GET['imported'] ?> users. Failed/Skipped: <?= (int)$_GET['failed'] ?> users.</div>
</div>
<?php endif; ?>

<?php if (isset($_GET['import_error'])): ?>
<div class="o-card elevated mb-3" style="border-left:4px solid #ef4444;">
    <strong>Import Failed</strong>
    <div class="text-muted"><?= htmlspecialchars($_GET['import_error']) ?></div>
</div>
<?php endif; ?>

<div class="d-flex justify-content-end mb-3">
    <a href="export_users.php" class="btn btn-success me-2">Export CSV</a>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#importModal">
        Import CSV
    </button>
</div>

<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form action="import_users.php" method="post" enctype="multipart/form-data">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Import Users from CSV</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <p>Upload a CSV file with columns: <code>username, email, password, role, department_id, sub_department_id</code></p>
            <div class="mb-3">
                <label for="csv_file" class="form-label">CSV File</label>
                <input class="form-control" type="file" name="csv_file" id="csv_file" accept=".csv" required>
            </div>
            <div class="alert alert-warning text-small">
                Note: First row is assumed to be header if first cell is "username". Duplicates (email/username) will be skipped.
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            <button type="submit" class="btn btn-primary">Import</button>
          </div>
        </div>
    </form>
  </div>
</div>

<div class="o-card elevated mb-3">
    <h2 class="mb-3">Add User</h2>
    <form method="post" class="row g-2">
        <input type="hidden" name="add_user" value="1">
        <div class="col-md-3">
            <label>Location</label>
            <select name="location_id" class="form-control o-select" required>
                <?php foreach ($locationMap as $id => $nm): ?>
                    <option value="<?= (int)$id ?>"><?= htmlspecialchars($nm) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label>Username</label>
            <input name="username" class="form-control o-input" required>
        </div>
        <div class="col-md-3">
            <label>Email</label>
            <input type="email" name="email" class="form-control o-input" required>
        </div>
        <div class="col-md-3">
            <label>Password</label>
            <input name="password" class="form-control o-input" required>
        </div>
        <div class="col-md-3">
            <label>Role</label>
            <select name="role" class="form-control o-select">
                <option value="staff">Staff</option>
                <option value="engineer">Engineer</option>
                <option value="admin">Admin</option>
            </select>
        </div>
        <div class="col-md-3">
            <label>Department</label>
            <select name="department_id" id="userDept" class="form-control o-select">
                <option value="">-- None --</option>
                <?php foreach ($deptMap as $id => $nm): ?>
                    <option value="<?= (int)$id ?>"><?= htmlspecialchars($nm) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label>Sub-Department</label>
            <select name="subdept_id" id="userSubDept" class="form-control o-select">
                <option value="">-- None --</option>
            </select>
        </div>
        <div class="col-12 d-flex align-items-end">
            <button class="btn btn-success">Create User</button>
        </div>
    </form>
</div>

<div class="o-card">
    <h2 class="mb-3">Existing Users</h2>
    <div class="table-responsive">
        <table class="o-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Location</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Department</th>
                    <th>Sub-Department</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($u = $users->fetch_assoc()): ?>
                    <tr>
                        <td><?= $u['id'] ?></td>
                        <td><?= htmlspecialchars($locationMap[(int)($u['location_id'] ?? 0)] ?? '') ?></td>
                        <td><?= htmlspecialchars($u['username']) ?></td>
                        <td><?= htmlspecialchars($u['email'] ?? '') ?></td>
                        <td><?= htmlspecialchars($u['role']) ?></td>
                        <td><?= htmlspecialchars($deptMap[$u['department_id']] ?? '') ?></td>
                        <td><?= htmlspecialchars($u['SubDepartmentName'] ?? '') ?></td>
                        <td>
                            <a href="edit_user.php?id=<?= $u['id'] ?>" class="btn btn-warning btn-sm text-white" style="margin-right:5px;">Edit</a>
                            <?php if ($u['id'] !== (int)$_SESSION['user_id']): ?>
                                <form method="post" class="d-inline" onsubmit="return confirm('Delete this user?');">
                                    <input type="hidden" name="delete_user" value="1">
                                    <input type="hidden" name="uid" value="<?= $u['id'] ?>">
                                    <button class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            <?php else: ?>
                                <span class="o-badge info"><span class="dot"></span>You</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'layout_footer.php'; ?>

<script>
document.getElementById('userDept').addEventListener('change', async function(){
    const deptId = this.value;
    const subSelect = document.getElementById('userSubDept');
    subSelect.innerHTML = '<option value="">-- None --</option>';
    if (!deptId) return;
    const res = await fetch('subdepartments_api.php?dept_id=' + encodeURIComponent(deptId));
    if (!res.ok) return;
    const data = await res.json();
    data.forEach(function(item){
        const opt = document.createElement('option');
        opt.value = item.SubDepartmentId;
        opt.textContent = item.SubDepartmentName;
        subSelect.appendChild(opt);
    });
});
</script>

