<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    exit;
}

$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) {
    http_response_code(403);
    exit;
}

$q = $_GET['q'] ?? '';
$q = trim($q);

if (strlen($q) < 1) {
    echo json_encode([]);
    exit;
}

// Search for users (admin, staff, engineer)
// Adjust query if you want to exclude certain roles
$stmt = $conn->prepare("SELECT id, username, role FROM login_crd WHERE username LIKE ? AND location_id = ? LIMIT 10");
$search = "%$q%";
$stmt->bind_param("si", $search, $locationId);
$stmt->execute();
$result = $stmt->get_result();

$users = [];
while ($row = $result->fetch_assoc()) {
    $users[] = [
        'id' => $row['id'],
        'username' => $row['username'],
        'role' => $row['role']
    ];
}

header('Content-Type: application/json');
echo json_encode($users);
?>
