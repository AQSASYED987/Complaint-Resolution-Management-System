<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$username = $_SESSION['username'] ?? 'Guest';
?>

<style>
    /* Remove body margin */
    body {
        margin: 0;
        padding: 0;
    }

    /* Custom navbar styling */
    .custom-navbar {
        width: 100%;
        background: #212529;
        box-shadow: 0 4px 8px rgba(0,0,0,0.15);
    }
    .custom-navbar .container-fluid {
        padding: 0 !important; /* remove horizontal padding */
    }
    .custom-navbar .navbar-brand img {
        height: 45px;
        margin-left: 10px;
    }
    .custom-navbar .nav-link {
        color: #fff !important;
        font-weight: 500;
        margin: 0 6px;
        transition: 0.3s;
    }
    .custom-navbar .nav-link:hover,
    .custom-navbar .nav-link.active {
        color: #ffd700 !important;
     
    }
    .custom-navbar .navbar-text {
        color: #fff;
        font-weight: 600;
        margin-right: 15px;
    }
</style>

<nav class="navbar navbar-expand-lg custom-navbar p-0">
    <div class="container-fluid">
        <!-- Company Logo -->
        <a class="navbar-brand" href="#">
            <img src="uploads/logo.png" alt="Company Logo">
        </a>

        <!-- Toggle button -->
        <button class="navbar-toggler text-white" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>

        <!-- Navbar Menus -->
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto me-3">
                <!-- ✅ Show Dashboard only if user is admin -->
        <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
            <li class="nav-item"><a class="nav-link" href="admin_dashboard.php">Dashboard</a></li>
        <?php endif; ?>
       <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'engineer'): ?>
    <li class="nav-item dropdown">
        <a class="nav-link dropdown-toggle" href="#" id="ticketsDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
            Tickets
        </a>
        <ul class="dropdown-menu" aria-labelledby="ticketsDropdown">
            <li><a class="dropdown-item" href="engineer_tickets.php">All Tickets</a></li>
            <li><a class="dropdown-item" href="engineer_view_ticket.php">View Ticket</a></li>
            <li><a class="dropdown-item" href="update_ticket_status.php">Update Ticket</a></li>
        </ul>
    </li>
<?php endif; ?>

                <li class="nav-item"><a class="nav-link " href="index.php">Home</a></li>
                <li class="nav-item"><a class="nav-link" href="my_tickets.php">My Tickets</a></li>
                <li class="nav-item"><a class="nav-link" href="open_ticket.php">Raise Ticket</a></li>
                <li class="nav-item"><a class="nav-link" href="logout.php">Logout</a></li>
            </ul>

            <!-- Username -->
            <span class="navbar-text">
                👤 Welcome, <?php echo htmlspecialchars($username); ?>
            </span>
        </div>
    </div>
</nav>
