<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode([
        'total_tickets' => 0,
        'open_tickets' => 0,
        'in_progress_tickets' => 0,
        'closed_tickets' => 0
    ]);
    exit;
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';
$locationId = (int)($_SESSION['location_id'] ?? 0);
$deptId = $_SESSION['department'] ?? null;
if ($locationId <= 0) {
    header('Content-Type: application/json');
    echo json_encode([
        'total_tickets' => 0,
        'open_tickets' => 0,
        'in_progress_tickets' => 0,
        'closed_tickets' => 0
    ]);
    exit;
}
$subDeptName = $_SESSION['sub_department'] ?? null;
$deptName = '';
if (!empty($deptId)) {
    $s = $conn->prepare("SELECT DepartmentName FROM departments WHERE DepartmentId = ? AND location_id = ?");
    $s->bind_param('ii', $deptId, $locationId);
    $s->execute();
    $s->bind_result($deptName);
    $s->fetch();
    $s->close();
}

$total_tickets = 0;
$open_tickets = 0;
$in_progress_tickets = 0;
$closed_tickets = 0;

if ($role === 'admin') {
    $stmt = $conn->prepare("
        SELECT 
            COUNT(*) AS total_tickets,
            SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) AS open_tickets,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_tickets,
            SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_tickets
        FROM tickets
        WHERE location_id = ?
    ");
    $stmt->bind_param('i', $locationId);
    $stmt->execute();
    $stmt->bind_result($total_tickets, $open_tickets, $in_progress_tickets, $closed_tickets);
    $stmt->fetch();
    $stmt->close();
} elseif (in_array($role, ['engineer', 'staff'], true) && !empty($deptName)) {
    if (($role === 'staff') && !empty($subDeptName)) {
        $stmt = $conn->prepare("
            SELECT 
                COUNT(*) AS total_tickets,
                SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) AS open_tickets,
                SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_tickets,
                SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_tickets
            FROM tickets
            WHERE location_id = ? AND department = ? AND sub_department = ?
        ");
        $stmt->bind_param('iss', $locationId, $deptName, $subDeptName);
    } else {
        $stmt = $conn->prepare("
            SELECT 
                COUNT(*) AS total_tickets,
                SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) AS open_tickets,
                SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_tickets,
                SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_tickets
            FROM tickets
            WHERE location_id = ? AND department = ?
        ");
        $stmt->bind_param('is', $locationId, $deptName);
    }
    $stmt->execute();
    $stmt->bind_result($total_tickets, $open_tickets, $in_progress_tickets, $closed_tickets);
    $stmt->fetch();
    $stmt->close();
} else {
    $stmt = $conn->prepare("
        SELECT 
            COUNT(*) AS total_tickets,
            SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) AS open_tickets,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_tickets,
            SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) AS closed_tickets
        FROM tickets
        WHERE user_id = ? AND location_id = ?
    ");
    $stmt->bind_param('ii', $user_id, $locationId);
    $stmt->execute();
    $stmt->bind_result($total_tickets, $open_tickets, $in_progress_tickets, $closed_tickets);
    $stmt->fetch();
    $stmt->close();
}

// Return as JSON
header('Content-Type: application/json');
echo json_encode([
    'total_tickets' => $total_tickets,
    'open_tickets' => $open_tickets,
    'in_progress_tickets' => $in_progress_tickets,
    'closed_tickets' => $closed_tickets
]);
?>
