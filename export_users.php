<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    die("Access denied");
}

$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) {
    die("Location not set");
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=users_export_' . date('Y-m-d_H-i-s') . '.csv');

$output = fopen('php://output', 'w');
// Add BOM for Excel compatibility
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// Header row
fputcsv($output, ['username', 'email', 'password', 'role', 'department_id', 'sub_department_id', 'location_id']);

// Fetch users
$sql = "SELECT u.username, u.email, u.role, u.department_id, us.subdept_id, u.location_id 
        FROM login_crd u 
        LEFT JOIN user_subdepartments us ON u.id = us.user_id 
        WHERE u.location_id = ?
        ORDER BY u.id ASC";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $locationId);
$stmt->execute();
$result = $stmt->get_result();

if ($result) {
    while ($row = $result->fetch_assoc()) {
        // We do not export the actual password hash for security, and usually we can't retrieve plain text.
        // We leave the password field empty. On import, if password is empty, we might generate one or skip update if it was an update logic.
        // But for "upload bulk users", we assume new users.
        
        fputcsv($output, [
            $row['username'],
            $row['email'],
            '', // Password placeholder
            $row['role'],
            $row['department_id'],
            $row['subdept_id'],
            $row['location_id']
        ]);
    }
}

fclose($output);
exit;
?>
