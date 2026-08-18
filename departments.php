<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: login.php");
    exit;
}

$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) {
    header("Location: login.php");
    exit;
}

// Ensure tables exist
$conn->query("CREATE TABLE IF NOT EXISTS departments (
  DepartmentId INT AUTO_INCREMENT PRIMARY KEY,
  location_id INT NOT NULL DEFAULT 1,
  DepartmentName VARCHAR(255) NOT NULL,
  DepartmentCode VARCHAR(50) NOT NULL,
  UNIQUE KEY uniq_location_dept_name (location_id, DepartmentName),
  UNIQUE KEY uniq_location_dept_code (location_id, DepartmentCode)
) ENGINE=InnoDB");

$conn->query("CREATE TABLE IF NOT EXISTS sub_departments (
  SubDepartmentId INT AUTO_INCREMENT PRIMARY KEY,
  DepartmentId INT NOT NULL,
  location_id INT NOT NULL DEFAULT 1,
  SubDepartmentName VARCHAR(255) NOT NULL,
  FOREIGN KEY (DepartmentId) REFERENCES departments(DepartmentId) ON DELETE CASCADE,
  UNIQUE KEY uniq_location_dept_sub (location_id, DepartmentId, SubDepartmentName)
) ENGINE=InnoDB");

// Add Department
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_department'])) {
    $name = trim($_POST['dept_name'] ?? '');
    // Auto-generate DepartmentCode if not provided
    $code = strtoupper(preg_replace('/[^A-Z0-9]/', '', substr($name, 0, 3))) . rand(100, 999);
    if ($name !== '') {
        $stmt = $conn->prepare("INSERT INTO departments (location_id, DepartmentName, DepartmentCode) VALUES (?, ?, ?)");
        $stmt->bind_param('iss', $locationId, $name, $code);
        $stmt->execute();
        header('Location: departments.php');
        exit;
    }
}

// Delete Department
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_department'])) {
    $id = (int)($_POST['dept_id'] ?? 0);
    if ($id > 0) {
        $stmt = $conn->prepare("DELETE FROM departments WHERE DepartmentId = ? AND location_id = ?");
        $stmt->bind_param('ii', $id, $locationId);
        $stmt->execute();
    }
    header('Location: departments.php');
    exit;
}

// Add Sub Department
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_sub_department'])) {
    $deptId = (int)($_POST['parent_dept'] ?? 0);
    $name = trim($_POST['sub_dept_name'] ?? '');
    if ($deptId > 0 && $name !== '') {
        $stmt = $conn->prepare("INSERT INTO sub_departments (DepartmentId, location_id, SubDepartmentName) VALUES (?, ?, ?)");
        $stmt->bind_param('iis', $deptId, $locationId, $name);
        $stmt->execute();
        header('Location: departments.php');
        exit;
    }
}

// Delete Sub Department
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_sub_department'])) {
    $sid = (int)($_POST['sub_dept_id'] ?? 0);
    if ($sid > 0) {
        $stmt = $conn->prepare("DELETE FROM sub_departments WHERE SubDepartmentId = ? AND location_id = ?");
        $stmt->bind_param('ii', $sid, $locationId);
        $stmt->execute();
    }
    header('Location: departments.php');
    exit;
}

// Fetch data
$stmt = $conn->prepare("SELECT DepartmentId, DepartmentName FROM departments WHERE location_id = ? ORDER BY DepartmentName ASC");
$stmt->bind_param('i', $locationId);
$stmt->execute();
$departments = $stmt->get_result();

$pageTitle = 'Departments';
$activeMenu = 'departments';
include 'layout.php';
?>

<div class="o-card elevated mb-3">
    <h2 class="mb-3">Add Department</h2>
    <form method="post" class="row g-2">
        <input type="hidden" name="add_department" value="1">
        <div class="col-md-8">
            <label>Department Name</label>
            <input name="dept_name" class="form-control o-input" required>
        </div>
        <div class="col-md-4 d-flex align-items-end">
            <button class="btn btn-success">Add Department</button>
        </div>
    </form>
</div>

<div class="o-card mb-4">
    <div class="table-responsive">
        <table class="o-table">
            <thead>
                <tr>
                    <th>Department</th>
                    <th>Sub-Departments</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($d = $departments->fetch_assoc()): ?>
                    <tr>
                        <td style="width:25%"><strong><?= htmlspecialchars($d['DepartmentName']) ?></strong></td>
                        <td>
                            <div class="mb-2">
                                <form method="post" class="row g-2">
                                    <input type="hidden" name="add_sub_department" value="1">
                                    <input type="hidden" name="parent_dept" value="<?= $d['DepartmentId'] ?>">
                                    <div class="col-md-7">
                                        <input name="sub_dept_name" class="form-control o-input" placeholder="Add sub-department" required>
                                    </div>
                                    <div class="col-md-5">
                                        <button class="btn btn-secondary">Add Sub-Department</button>
                                    </div>
                                </form>
                            </div>
                            <div class="o-card">
                                <?php
                                    $s = $conn->prepare("SELECT SubDepartmentId, SubDepartmentName FROM sub_departments WHERE DepartmentId = ? AND location_id = ? ORDER BY SubDepartmentName ASC");
                                    $s->bind_param('ii', $d['DepartmentId'], $locationId);
                                    $s->execute();
                                    $subs = $s->get_result();
                                    if ($subs->num_rows === 0) {
                                        echo '<div class="text-muted">No sub-departments</div>';
                                    }
                                    while ($sd = $subs->fetch_assoc()):
                                ?>
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <div><?= htmlspecialchars($sd['SubDepartmentName']) ?></div>
                                        <form method="post" class="d-inline" onsubmit="return confirm('Delete this sub-department?');">
                                            <input type="hidden" name="delete_sub_department" value="1">
                                            <input type="hidden" name="sub_dept_id" value="<?= $sd['SubDepartmentId'] ?>">
                                            <button class="btn btn-danger btn-sm">Delete</button>
                                        </form>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                        </td>
                        <td style="width:15%">
                            <form method="post" onsubmit="return confirm('Delete this department and all its sub-departments?');">
                                <input type="hidden" name="delete_department" value="1">
                                <input type="hidden" name="dept_id" value="<?= $d['DepartmentId'] ?>">
                                <button class="btn btn-danger btn-sm">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'layout_footer.php'; ?>

