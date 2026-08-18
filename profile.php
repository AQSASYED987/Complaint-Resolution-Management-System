<?php

session_start();
include 'db.php';
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$user_id = $_SESSION['user_id'];
$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) {
    header('Location: login.php');
    exit;
}


// Fetch user info
$stmt = $conn->prepare("SELECT username, email, role, department_id FROM login_crd WHERE id = ?");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$stmt->bind_result($username, $email, $role, $department_id);
$stmt->fetch();
$stmt->close();

// Fetch department name
$department = '';
if ($department_id) {
    $d = $conn->prepare("SELECT DepartmentName FROM departments WHERE DepartmentId = ? AND location_id = ?");
    $d->bind_param('ii', $department_id, $locationId);
    $d->execute();
    $d->bind_result($department);
    $d->fetch();
    $d->close();
}
$sub_department = '';
$tblCheck = $conn->query("SHOW TABLES LIKE 'user_subdepartments'");
if ($tblCheck && $tblCheck->num_rows > 0) {
    $sstmt = $conn->prepare("SELECT sd.SubDepartmentName FROM user_subdepartments us LEFT JOIN sub_departments sd ON us.subdept_id = sd.SubDepartmentId WHERE us.user_id = ? AND us.location_id = ? AND sd.location_id = ? LIMIT 1");
    $sstmt->bind_param('iii', $user_id, $locationId, $locationId);
    $sstmt->execute();
    $sstmt->bind_result($sub_department);
    $sstmt->fetch();
    $sstmt->close();
}

// Fetch profile pic
$profile_pic = '';
$stmt = $conn->prepare("SELECT profile_pic FROM user_profiles WHERE user_id = ?");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$stmt->bind_result($profile_pic);
$stmt->fetch();
$stmt->close();

// Handle update

// Password change: require old password if new password is set
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_username = trim($_POST['username']);
    $new_password = trim($_POST['password']);
    $old_password = trim($_POST['old_password'] ?? '');
    // $new_email = trim($_POST['email']);
    // if (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
    //     $error = 'Invalid email format.';
    // }
    $profile_pic_path = $profile_pic;
    if (!empty($_FILES['profile_pic']['name'])) {
        $target = 'uploads/' . time() . '_' . basename($_FILES['profile_pic']['name']);
        if (move_uploaded_file($_FILES['profile_pic']['tmp_name'], $target)) {
            $profile_pic_path = $target;
        }
    }
    $update_password = false;
    if ($new_password !== '') {
        // Check old password
        $stmt = $conn->prepare("SELECT password FROM login_crd WHERE id = ?");
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $stmt->bind_result($db_pass);
        $stmt->fetch();
        $stmt->close();
        if ($old_password === $db_pass) {
            $update_password = true;
        } else {
            $error = 'Old password is incorrect.';
        }
    }
    if ($error === '') {
        // Update login_crd
        if ($update_password) {
            $stmt = $conn->prepare("UPDATE login_crd SET username=?, password=? WHERE id=?");
            $stmt->bind_param('ssi', $new_username, $new_password, $user_id);
        } else {
            $stmt = $conn->prepare("UPDATE login_crd SET username=? WHERE id=?");
            $stmt->bind_param('si', $new_username, $user_id);
        }
        $stmt->execute();
        $stmt->close();
        // Update or insert user_profiles
        $stmt = $conn->prepare("REPLACE INTO user_profiles (user_id, profile_pic) VALUES (?, ?)");
        $stmt->bind_param('is', $user_id, $profile_pic_path);
        $stmt->execute();
        $stmt->close();
        $_SESSION['username'] = $new_username;
        header('Location: profile.php?success=1');
        exit;
    }
}

$pageTitle = 'Edit Profile';
$activeMenu = '';
include 'layout.php';
?>
<div class="o-card" style="max-width:500px;margin:auto;">
    <h2 class="mb-3">Edit Profile</h2>
    <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success">Profile updated successfully!</div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <form method="post" enctype="multipart/form-data">
        <div class="mb-3 text-center">
            <img src="<?= $profile_pic ? htmlspecialchars($profile_pic) : 'uploads/logo.png' ?>" alt="Profile Pic" style="width:80px;height:80px;border-radius:50%;object-fit:cover;">
        </div>
        <div class="mb-3">
            <label class="form-label">Username</label>
            <input type="text" name="username" class="form-control" value="<?= htmlspecialchars($username) ?>" required>
        </div>
                <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($email) ?>" disabled>
        </div>
        
        
        <div class="mb-3">
            <label class="form-label">Old Password</label>
            <input type="password" name="old_password" class="form-control" placeholder="Enter old password to change">
        </div>
        <div class="mb-3">
            <label class="form-label">New Password</label>
            <input type="password" name="password" class="form-control" placeholder="Leave blank to keep current">
        </div>
        <div class="mb-3">
            <label class="form-label">Profile Picture</label>
            <input type="file" name="profile_pic" class="form-control">
        </div>
        <div class="mb-3">
            <label class="form-label">Role</label>
            <input type="text" class="form-control" value="<?= htmlspecialchars($role) ?>" readonly>
        </div>
        <div class="mb-3">
            <label class="form-label">Department</label>
            <input type="text" class="form-control" value="<?= htmlspecialchars($department) ?>" readonly>
        </div>
        <div class="mb-3">
            <label class="form-label">Sub-Department</label>
            <input type="text" class="form-control" value="<?= htmlspecialchars($sub_department) ?>" readonly>
        </div>
        <button class="btn btn-primary">Update Profile</button>
    </form>
</div>
<?php include 'layout_footer.php'; ?>
