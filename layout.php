<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$username = $_SESSION['username'] ?? 'Guest';
$role = $_SESSION['role'] ?? '';
$user_id = $_SESSION['user_id'] ?? 0;
$locationId = (int)($_SESSION['location_id'] ?? 0);
$profile_pic = '';
if ($user_id) {
    include_once 'db.php';
    $stmt = $conn->prepare("SELECT profile_pic FROM user_profiles WHERE user_id = ?");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $stmt->bind_result($profile_pic);
    $stmt->fetch();
    $stmt->close();
}
if (!$profile_pic) $profile_pic = 'uploads/logo.png';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($pageTitle) ? htmlspecialchars($pageTitle) : 'Ticket System'; ?></title>
    <link rel="icon" type="image/png" href="uploads/brlogo.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/odoo.css">
</head>

<body>

<style>
    @media (min-width: 992px) {
        .custom-sidebar { display: block !important; position: fixed; top: 0; left: 0; height: 100vh; width: 220px; z-index: 1030; background: #fff; border-right: 1px solid #e6e9ef; }
        .custom-main { margin-left: 220px; }
        .custom-topnav { display: none !important; }
    }
    @media (max-width: 991.98px) {
        .custom-sidebar { display: none !important; }
        .custom-main { margin-left: 0; }
        .custom-topnav { display: block !important; }
    }
</style>

<!-- Sidebar for large screens -->
<aside class="custom-sidebar d-none d-lg-block">
    <div class="o-brand p-3 border-bottom">
        <img src="uploads/brlogo.png" alt="Logo" style="height:28px;border-radius:6px;"/>
        <span class="fw-bold">Helpdesk</span>
    </div>
    <ul class="nav flex-column o-menu p-2">
        <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='home'?'active':''; ?>" href="index.php">Home</a></li>
        <?php if (($role ?? '') !== 'engineer'): ?>
            <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='my_tickets'?'active':''; ?>" href="my_tickets.php">My Tickets</a></li>
            <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='open_ticket'?'active':''; ?>" href="open_ticket.php">Raise Ticket</a></li>
        <?php endif; ?>
        <?php if ($role==='staff'): ?>
            <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='complains'?'active':''; ?>" href="complains.php">Complains</a></li>
        <?php endif; ?>
        <?php if ($role==='engineer'): ?>
            <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='engineer_all'?'active':''; ?>" href="engineer_all_tickets.php">All Tickets</a></li>
        <?php endif; ?>
        <?php if ($role==='admin'): ?>
            <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='admin'?'active':''; ?>" href="admin_dashboard.php">Admin</a></li>
            <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='users'?'active':''; ?>" href="users.php">Users</a></li>
            <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='departments'?'active':''; ?>" href="departments.php">Departments</a></li>
        <?php endif; ?>
        <!-- <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='projects'?'active':''; ?>" href="projects.php">Projects</a></li> -->
        <li class="nav-item">
            <a class="nav-link <?php echo ($activeMenu ?? '')==='notifications'?'active':''; ?>" href="notifications.php">
                Notifications
                <?php
                if (isset($user_id) && $user_id > 0) {
                    $stmtNotifCount = $conn->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND location_id = ? AND is_read = 0");
                    $stmtNotifCount->bind_param("ii", $user_id, $locationId);
                    $stmtNotifCount->execute();
                    $stmtNotifCount->bind_result($unreadCount);
                    $stmtNotifCount->fetch();
                    $stmtNotifCount->close();
                    if ($unreadCount > 0) {
                        echo '<span class="badge bg-danger ms-1">' . $unreadCount . '</span>';
                    }
                }
                ?>
            </a>
        </li>
    </ul>
        <div class="p-3 border-top">
            <div class="dropdown">
                <button class="btn btn-light dropdown-toggle w-100 d-flex align-items-center gap-2" type="button" id="sidebarUserDropdown" data-bs-toggle="dropdown" aria-expanded="false" style="border:none;">
                    <img src="<?= htmlspecialchars($profile_pic) ?>" alt="Profile Pic" style="width:32px;height:32px;border-radius:50%;object-fit:cover;">
                    <span><?php echo htmlspecialchars($username); ?></span>
                </button>
                <ul class="dropdown-menu w-100" aria-labelledby="sidebarUserDropdown">
                    <li><a class="dropdown-item" href="profile.php">Edit Profile</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="logout.php">Logout</a></li>
                </ul>
            </div>
        </div>
</aside>

<!-- Top nav for medium/small screens -->
<nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm sticky-top custom-topnav d-lg-none">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
            <img src="uploads/brlogo.png" alt="Logo" style="height:28px;border-radius:6px;"/>
            <span class="fw-bold">Helpdesk</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNavbar">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='home'?'active':''; ?>" href="index.php">Home</a></li>
                <?php if (($role ?? '') !== 'engineer'): ?>
                    <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='my_tickets'?'active':''; ?>" href="my_tickets.php">My Tickets</a></li>
                    <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='open_ticket'?'active':''; ?>" href="open_ticket.php">Raise Ticket</a></li>
                <?php endif; ?>
                <?php if ($role==='staff'): ?>
                    <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='complains'?'active':''; ?>" href="complains.php">Complains</a></li>
                <?php endif; ?>
                <?php if ($role==='engineer'): ?>
                    <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='engineer_all'?'active':''; ?>" href="engineer_all_tickets.php">All Tickets</a></li>
                <?php endif; ?>
                <?php if ($role==='admin'): ?>
                    <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='admin'?'active':''; ?>" href="admin_dashboard.php">Admin</a></li>
                    <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='users'?'active':''; ?>" href="users.php">Users</a></li>
                    <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='departments'?'active':''; ?>" href="departments.php">Departments</a></li>
                <?php endif; ?>
                <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='projects'?'active':''; ?>" href="projects.php">Projects</a></li>
                <li class="nav-item"><a class="nav-link <?php echo ($activeMenu ?? '')==='notifications'?'active':''; ?>" href="notifications.php">Notifications</a></li>
            </ul>
            <div class="dropdown ms-auto">
                <button class="btn btn-light dropdown-toggle d-flex align-items-center gap-2" type="button" id="userDropdown" data-bs-toggle="dropdown" aria-expanded="false" style="border:none;">
                    <img src="<?= htmlspecialchars($profile_pic) ?>" alt="Profile Pic" style="width:32px;height:32px;border-radius:50%;object-fit:cover;">
                    <span><?php echo htmlspecialchars($username); ?></span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                    <li><a class="dropdown-item" href="profile.php">Edit Profile</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="logout.php">Logout</a></li>
                </ul>
            </div>
        </div>
    </div>
</nav>

<main class="o-content pt-3 pb-3 custom-main">
    <div class="o-container">
<?php // page content starts here ?>
