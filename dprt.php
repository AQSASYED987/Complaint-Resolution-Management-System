<?php
session_start();
include 'db.php'; // <-- make sure this contains your DB connection
include 'nav.php';
// Make sure user is logged in
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit;
}
$username = $_SESSION['username'];
$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) {
    header("Location: login.php");
    exit;
}

// Fetch departments from DB
$stmt = $conn->prepare("SELECT DepartmentId, DepartmentName FROM departments WHERE location_id = ? ORDER BY DepartmentName ASC");
$stmt->bind_param('i', $locationId);
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Select Department</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <style>
        body { background: #f4f6f9;  font-family: Arial, sans-serif; }
        .container { max-width: 1000px; margin: auto; }
        .dept-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 15px; margin-top: 20px; }
        .dept-card { background: #fff; padding: 20px; border-radius: 8px; text-align: center; box-shadow: 0 3px 6px rgba(0,0,0,0.1); transition: 0.3s; }
        .dept-card:hover { background: #6a5acd; color: #fff; transform: translateY(-3px); }
        a { text-decoration: none; color: inherit; }
        
    </style>
</head>
<body>



<!-- Page Content -->
<div class="container">
    <h2 class="mb-4">Select Department to Raise a Ticket</h2>
    <div class="dept-grid">
        <?php
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $deptId = $row['DepartmentId'];
                $deptName = $row['DepartmentName'];
                echo "<a href='open_ticket.php?dept_id=" . urlencode($deptId) . "'>
                        <div class='dept-card'>" . htmlspecialchars($deptName) . "</div>
                      </a>";
            }
        } else {
            echo "<p>No departments found.</p>";
        }
        ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

