<?php
session_start();
include 'db.php';

$locations = [];
$locRes = $conn->query("SELECT id, location_name FROM locations WHERE status = 'Active' ORDER BY location_name ASC");
if ($locRes) {
    while ($r = $locRes->fetch_assoc()) { $locations[] = $r; }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailOrUser = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $selectedLocationId = (int)($_POST['location_id'] ?? 0);

    if ($selectedLocationId <= 0) {
        $error = "Please select a location";
    } else {
        $locStmt = $conn->prepare("SELECT status FROM locations WHERE id = ?");
        $locStmt->bind_param('i', $selectedLocationId);
        $locStmt->execute();
        $locStmt->bind_result($locStatus);
        $locStmt->fetch();
        $locStmt->close();
        if ($locStatus !== 'Active') {
            $error = "Selected location is inactive";
        }
    }

    $colEmail = $conn->query("SHOW COLUMNS FROM login_crd LIKE 'email'");
    if ($colEmail && $colEmail->num_rows === 0) { $conn->query("ALTER TABLE login_crd ADD COLUMN email VARCHAR(255) UNIQUE"); }

    if (!isset($error)) {
        $stmt = $conn->prepare("SELECT id, username, password, role, department_id, location_id FROM login_crd WHERE email = ?");
        $stmt->bind_param("s", $emailOrUser);
        $stmt->execute();
        $stmt->store_result();
        $stmt->bind_result($id, $db_username, $db_password, $role, $department, $userLocationId);
        $stmt->fetch();
        if ($stmt->num_rows === 0) {
            $stmt->close();
            $stmt = $conn->prepare("SELECT id, username, password, role, department_id, location_id FROM login_crd WHERE username = ?");
            $stmt->bind_param("s", $emailOrUser);
            $stmt->execute();
            $stmt->store_result();
            $stmt->bind_result($id, $db_username, $db_password, $role, $department, $userLocationId);
            $stmt->fetch();
        }
    }

    if (!isset($error) && $stmt->num_rows > 0 && $password === $db_password) {
        $isSuperAdmin = (($role ?? '') === 'admin' && strtolower((string)$emailOrUser) === 'admin@example.com' && $password === 'admin123');
        if (!$isSuperAdmin && (int)$userLocationId !== (int)$selectedLocationId) {
            $error = "Selected location does not match your account location";
        }
    }

    if (!isset($error) && $stmt->num_rows > 0 && $password === $db_password) {
        // save session data
        $_SESSION['user_id']    = $id;
        $_SESSION['username']   = $db_username;
        $_SESSION['role']       = $role;
        $_SESSION['department'] = $department;
        $_SESSION['location_id'] = (int)$selectedLocationId;
        $_SESSION['sub_department'] = null;

        $sd = $conn->prepare("SELECT sd.SubDepartmentName FROM user_subdepartments us JOIN sub_departments sd ON us.subdept_id = sd.SubDepartmentId WHERE us.user_id = ? AND us.location_id = ? AND sd.location_id = ? LIMIT 1");
        $sd->bind_param('iii', $id, $selectedLocationId, $selectedLocationId);
        $sd->execute();
        $sd->bind_result($subDeptName);
        if ($sd->fetch()) {
            $_SESSION['sub_department'] = $subDeptName;
        }
        $sd->close();

        // ✅ redirect based on role
        if ($role === 'admin') {
            header("Location: admin_dashboard.php");
        } elseif ($role === 'engineer') {
            header("Location: engineer_tickets.php");
        } else {
            header("Location: index.php");
        }
        exit;
    } else {
        $error = "Invalid username or password";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Login</title>
    <link rel="stylesheet" href="assets/odoo.css">
    <link rel="icon" type="image/png" href="uploads/brlogo.png">
    <style>
        .login-shell { display:flex; align-items:center; justify-content:center; min-height:100vh; background: var(--o-bg); }
        .login-card { width: 100%; max-width: 380px;}
        .login-logo { display:flex; align-items:center; gap:10px; margin-bottom: 10px; }
        .login-logo img { height:32px; border-radius:6px; }
    </style>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body>
    <div class="login-shell">
        <div class="o-card login-card">
            <div class="login-logo">
                <img src="uploads/brlogo.png" alt="Logo">
                <strong>Helpdesk</strong>
            </div>
            <h3 class="mb-3">Sign in</h3>
            <form method="POST" action="">
                <div class="mb-2">
                    <label>Email</label>
            <input type="email" name="email" class="form-control o-input" required>
                </div>
                <div class="mb-2">
                    <label>Select Location</label>
                    <select name="location_id" class="form-control o-select" required>
                        <option value="">-- Select Location --</option>
                        <?php foreach ($locations as $loc): ?>
                            <?php $sel = ((int)($loc['id'] ?? 0) === (int)($_POST['location_id'] ?? 0)) ? 'selected' : ''; ?>
                            <option value="<?= (int)$loc['id'] ?>" <?= $sel ?>><?= htmlspecialchars($loc['location_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label>Password</label>
                    <input type="password" name="password" class="form-control o-input" required>
                </div>
                <button type="submit" class="btn btn-primary w-100">Login</button>
            </form>
            <?php if (isset($error)) echo "<p class='error' style='color:#b91c1c; margin-top:10px;'>$error</p>"; ?>
        </div>
    </div>
</body>
</html>
