<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) {
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

include_once 'db.php';

$file = $_GET['file'] ?? '';
if ($file === '') {
    http_response_code(400);
    echo 'Missing file parameter';
    exit;
}

$file = basename($file);
$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));

// Security check: Block executable extensions
$blocked = ['php','phtml','phar','php3','php4','php5','php7','php8','exe','bat','cmd','com','js','msi'];
if (in_array($ext, $blocked, true) || strpos($file, '.php') !== false) {
    http_response_code(415);
    echo 'Unsupported file type';
    exit;
}

$path = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $file;

if (!is_file($path)) {
    http_response_code(404);
    echo 'File not found: ' . htmlspecialchars($file);
    exit;
}

$ticketRow = null;
$stmt = $conn->prepare("SELECT ticket_id, user_id, assigned_to, department, sub_department FROM tickets WHERE location_id = ? AND attachment = ? LIMIT 1");
$stmt->bind_param('is', $locationId, $file);
$stmt->execute();
$res = $stmt->get_result();
$ticketRow = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$ticketRow) {
    $stmt = $conn->prepare("
        SELECT t.ticket_id, t.user_id, t.assigned_to, t.department, t.sub_department
        FROM ticket_replies r
        JOIN tickets t ON r.ticket_id = t.ticket_id AND r.location_id = t.location_id
        WHERE r.location_id = ? AND r.attachment = ?
        LIMIT 1
    ");
    $stmt->bind_param('is', $locationId, $file);
    $stmt->execute();
    $res = $stmt->get_result();
    $ticketRow = $res ? $res->fetch_assoc() : null;
    $stmt->close();
}

if (!$ticketRow) {
    http_response_code(404);
    echo 'File not found';
    exit;
}

$userId = (int)($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$deptNameSess = '';
$subDeptNameSess = $_SESSION['sub_department'] ?? null;
if (!empty($_SESSION['department'])) {
    $deptIdSess = (int)$_SESSION['department'];
    $ds = $conn->prepare("SELECT DepartmentName FROM departments WHERE DepartmentId = ? AND location_id = ?");
    $ds->bind_param('ii', $deptIdSess, $locationId);
    $ds->execute();
    $ds->bind_result($deptNameSess);
    $ds->fetch();
    $ds->close();
}

$allowed = false;
if ($role === 'admin') {
    $allowed = true;
} elseif ((int)$ticketRow['user_id'] === $userId) {
    $allowed = true;
} elseif (!empty($ticketRow['assigned_to']) && (int)$ticketRow['assigned_to'] === $userId) {
    $allowed = true;
} elseif ($role === 'engineer' && !empty($deptNameSess) && $ticketRow['department'] === $deptNameSess) {
    $allowed = true;
} elseif ($role === 'staff' && !empty($deptNameSess) && $ticketRow['department'] === $deptNameSess) {
    if (empty($subDeptNameSess) || ($ticketRow['sub_department'] ?? '') === $subDeptNameSess) {
        $allowed = true;
    }
}

if (!$allowed) {
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

// MIME Types
$mimeMap = [
    'jpg' => 'image/jpeg',
    'jpeg'=> 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'webp'=> 'image/webp',
    'pdf' => 'application/pdf',
    'txt' => 'text/plain',
];

$contentType = $mimeMap[$ext] ?? 'application/octet-stream';
$inlineTypes = ['image/jpeg','image/png','image/gif','image/webp','application/pdf','text/plain'];
$disposition = in_array($contentType, $inlineTypes, true) ? 'inline' : 'attachment';

// Clear output buffers to ensure clean image output
if (ob_get_level()) {
    ob_end_clean();
}

header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . $contentType);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . $disposition . '; filename="' . str_replace('"', '', $file) . '"');
header('Cache-Control: private, max-age=86400'); // Cache for 1 day

readfile($path);
exit;
