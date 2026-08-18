<?php
session_start();
header('Content-Type: application/json');
include 'db.php';

$deptId = (int)($_GET['dept_id'] ?? 0);
$locationId = (int)($_SESSION['location_id'] ?? 0);
$rows = [];
if ($deptId > 0 && $locationId > 0) {
    $stmt = $conn->prepare("SELECT SubDepartmentId, SubDepartmentName FROM sub_departments WHERE DepartmentId = ? AND location_id = ? ORDER BY SubDepartmentName ASC");
    $stmt->bind_param('ii', $deptId, $locationId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) { $rows[] = $r; }
}
echo json_encode($rows);
?>

