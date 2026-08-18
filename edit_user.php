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

$userId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$userId) {
    header("Location: users.php");
    exit;
}

// Fetch user details
$stmt = $conn->prepare("SELECT u.id, u.username, u.email, u.role, u.location_id, u.department_id, us.subdept_id 
                        FROM login_crd u 
                        LEFT JOIN user_subdepartments us ON u.id = us.user_id 
                        WHERE u.id = ? AND u.location_id = ?");
$stmt->bind_param('ii', $userId, $currentLocationId);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if (!$user) {
    header("Location: users.php");
    exit;
}

// Fetch departments for dropdown
$deptMap = [];
$deps = $conn->prepare("SELECT DepartmentId, DepartmentName FROM departments WHERE location_id = ? ORDER BY DepartmentName ASC");
$deps->bind_param('i', $currentLocationId);
$deps->execute();
$deps = $deps->get_result();
if ($deps) { 
    while ($d = $deps->fetch_assoc()) { 
        $deptMap[$d['DepartmentId']] = $d['DepartmentName']; 
    } 
}

// Fetch locations
$locationMap = [];
$locs = $conn->prepare("SELECT id, location_name FROM locations WHERE id = ? ORDER BY location_name ASC");
$locs->bind_param('i', $currentLocationId);
$locs->execute();
$locsRes = $locs->get_result();
if ($locsRes) { while ($l = $locsRes->fetch_assoc()) { $locationMap[(int)$l['id']] = $l['location_name']; } }

// Handle Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])) {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $role = $_POST['role'] ?? 'staff';
    $locationId = $currentLocationId;
    $departmentId = isset($_POST['department_id']) && $_POST['department_id'] !== '' ? (int)$_POST['department_id'] : null;
    $subdeptId = isset($_POST['subdept_id']) && $_POST['subdept_id'] !== '' ? (int)$_POST['subdept_id'] : null;
    $password = trim($_POST['password'] ?? '');

    if ($username !== '' && $email !== '') {
        if ($password !== '') {
            $stmt = $conn->prepare("UPDATE login_crd SET username=?, email=?, role=?, location_id=?, department_id=?, password=? WHERE id=? AND location_id=?");
            $stmt->bind_param('sssiisii', $username, $email, $role, $locationId, $departmentId, $password, $userId, $currentLocationId);
        } else {
            $stmt = $conn->prepare("UPDATE login_crd SET username=?, email=?, role=?, location_id=?, department_id=? WHERE id=? AND location_id=?");
            $stmt->bind_param('sssiiii', $username, $email, $role, $locationId, $departmentId, $userId, $currentLocationId);
        }
        $stmt->execute();
        $stmt->close();

        // Update Sub-department
        $stmtDel = $conn->prepare("DELETE FROM user_subdepartments WHERE user_id = ? AND location_id = ?");
        $stmtDel->bind_param('ii', $userId, $currentLocationId);
        $stmtDel->execute();
        $stmtDel->close();
        if ($subdeptId) {
            $mapStmt = $conn->prepare("INSERT INTO user_subdepartments (user_id, subdept_id, location_id) VALUES (?, ?, ?)");
            $mapStmt->bind_param('iii', $userId, $subdeptId, $locationId);
            $mapStmt->execute();
            $mapStmt->close();
        }

        header("Location: users.php?updated=1");
        exit;
    }
}

$pageTitle = 'Edit User';
$activeMenu = 'users';
include 'layout.php';
?>

<div class="o-card elevated mb-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">Edit User</h2>
        <a href="users.php" class="btn btn-secondary btn-sm">Back to Users</a>
    </div>

    <form method="post" class="row g-3">
        <input type="hidden" name="update_user" value="1">

        <div class="col-md-6">
            <label class="form-label">Location</label>
            <select name="location_id" class="form-select o-select" required>
                <?php foreach ($locationMap as $id => $nm): ?>
                    <option value="<?= (int)$id ?>" <?= ((int)($user['location_id'] ?? 0) === (int)$id) ? 'selected' : '' ?>><?= htmlspecialchars($nm) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <div class="col-md-6">
            <label class="form-label">Username</label>
            <input name="username" class="form-control o-input" value="<?= htmlspecialchars($user['username']) ?>" required>
        </div>
        
        <div class="col-md-6">
            <label class="form-label">Email</label>
            <input type="email" name="email" class="form-control o-input" value="<?= htmlspecialchars($user['email']) ?>" required>
        </div>

        <div class="col-md-6">
            <label class="form-label">Password (Leave blank to keep current)</label>
            <input name="password" class="form-control o-input" placeholder="New Password">
        </div>

        <div class="col-md-6">
            <label class="form-label">Role</label>
            <select name="role" class="form-select o-select">
                <option value="staff" <?= $user['role'] === 'staff' ? 'selected' : '' ?>>Staff</option>
                <option value="engineer" <?= $user['role'] === 'engineer' ? 'selected' : '' ?>>Engineer</option>
                <option value="admin" <?= $user['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
            </select>
        </div>

        <div class="col-md-6">
            <label class="form-label">Department</label>
            <select name="department_id" id="userDept" class="form-select o-select">
                <option value="">-- None --</option>
                <?php foreach ($deptMap as $id => $nm): ?>
                    <option value="<?= (int)$id ?>" <?= $user['department_id'] == $id ? 'selected' : '' ?>><?= htmlspecialchars($nm) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-md-6">
            <label class="form-label">Sub-Department</label>
            <select name="subdept_id" id="userSubDept" class="form-select o-select">
                <option value="">-- None --</option>
                <!-- Populated via JS -->
            </select>
        </div>

        <div class="col-12">
            <button class="btn btn-primary">Update User</button>
        </div>
    </form>
</div>

<?php include 'layout_footer.php'; ?>

<script>
const currentSubDept = <?= json_encode($user['subdept_id']) ?>;

async function loadSubDepts(deptId, selectedSubId = null) {
    const subSelect = document.getElementById('userSubDept');
    subSelect.innerHTML = '<option value="">-- None --</option>';
    if (!deptId) return;
    
    try {
        const res = await fetch('subdepartments_api.php?dept_id=' + encodeURIComponent(deptId));
        if (!res.ok) return;
        const data = await res.json();
        data.forEach(function(item){
            const opt = document.createElement('option');
            opt.value = item.SubDepartmentId;
            opt.textContent = item.SubDepartmentName;
            if (selectedSubId && item.SubDepartmentId == selectedSubId) {
                opt.selected = true;
            }
            subSelect.appendChild(opt);
        });
    } catch (e) {
        console.error(e);
    }
}

document.getElementById('userDept').addEventListener('change', function(){
    loadSubDepts(this.value);
});

// Initial load
const initialDept = document.getElementById('userDept').value;
if (initialDept) {
    loadSubDepts(initialDept, currentSubDept);
}
</script>
