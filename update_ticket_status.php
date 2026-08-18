<?php
session_start();
include 'db.php';
include 'nav.php';
// ✅ Ensure only engineers can access
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'engineer') {
    header("Location: login.php");
    exit;
}

$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) {
    header("Location: login.php");
    exit;
}

// ✅ Step 1: Get ticket details
$ticket_id = $_GET['id'] ?? null;
if (!$ticket_id) {
    die("❌ Ticket ID missing!");
}

$stmt = $conn->prepare("SELECT ticket_id, user_id, email, subject, description, department, status FROM tickets WHERE ticket_id = ? AND location_id = ?");
$stmt->bind_param("ii", $ticket_id, $locationId);
$stmt->execute();
$result = $stmt->get_result();
$ticket = $result->fetch_assoc();

if (!$ticket) {
    die("❌ Ticket not found!");
}

$deptNameSess = '';
if (!empty($_SESSION['department'])) {
    $deptIdSess = (int)$_SESSION['department'];
    $ds = $conn->prepare("SELECT DepartmentName FROM departments WHERE DepartmentId = ? AND location_id = ?");
    $ds->bind_param('ii', $deptIdSess, $locationId);
    $ds->execute();
    $ds->bind_result($deptNameSess);
    $ds->fetch();
    $ds->close();
}
if (!empty($deptNameSess) && ($ticket['department'] ?? '') !== $deptNameSess) {
    die("❌ Access denied!");
}

// ✅ Step 2: Handle form submission
if (isset($_POST['update_status'])) {
    $new_status = $_POST['status'];
    
    // Keep the status as lowercase to match database enum values
    // Database uses: 'open', 'in_progress', 'closed'

    $updateStmt = $conn->prepare("UPDATE tickets SET status = ? WHERE ticket_id = ? AND location_id = ?");
    $updateStmt->bind_param("sii", $new_status, $ticket_id, $locationId);
    
    if ($updateStmt->execute()) {
        echo "<div style='color:green;text-align:center;'>✅ Status updated successfully!</div>";
        $ticket['status'] = $new_status;
        $creatorEmail = '';
        $colEmail = $conn->query("SHOW COLUMNS FROM login_crd LIKE 'email'");
        if ($colEmail && $colEmail->num_rows > 0) {
            $ce = $conn->prepare("SELECT email FROM login_crd WHERE id = ? AND location_id = ?");
            $ce->bind_param('ii', $ticket['user_id'], $locationId);
            $ce->execute();
            $ce->bind_result($creatorEmail);
            $ce->fetch();
            $ce->close();
        }
        if (empty($creatorEmail) && !empty($ticket['email'])) { $creatorEmail = $ticket['email']; }
        $subjectLine = "Ticket #" . $ticket_id . " status updated";
        $htmlBody = "<h3>Status Updated</h3><p>Ticket #" . htmlspecialchars($ticket_id) . " – " . htmlspecialchars($ticket['subject']) . "</p><p>New Status: " . htmlspecialchars($new_status) . "</p>";
        $textBody = "Ticket #" . $ticket_id . " status updated\nSubject: " . $ticket['subject'] . "\nNew Status: " . $new_status;
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $base = $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
        $ticketLink = rtrim($base, '/') . '/view_ticket.php?id=' . $ticket_id;
        $htmlBody .= '<p><a href="' . htmlspecialchars($ticketLink) . '" style="display:inline-block;padding:10px 16px;background:#0d6efd;color:#fff;text-decoration:none;border-radius:6px;">View Ticket</a></p>';
        $textBody .= "\nView: " . $ticketLink;
        $recipients = [];
        if (!empty($creatorEmail)) { $recipients[] = $creatorEmail; }
        $deptIdLookup = $conn->prepare("SELECT DepartmentId FROM departments WHERE DepartmentName = ? AND location_id = ?");
        $deptNameTmp = $ticket['department'];
        $deptIdLookup->bind_param("si", $deptNameTmp, $locationId);
        $deptIdLookup->execute();
        $deptIdLookup->bind_result($deptIdTmp);
        $deptIdLookup->fetch();
        $deptIdLookup->close();
        if (!empty($deptIdTmp)) {
            $emailStmt = $conn->prepare("SELECT email FROM login_crd WHERE department_id = ? AND email IS NOT NULL AND location_id = ?");
            $emailStmt->bind_param("ii", $deptIdTmp, $locationId);
            $emailStmt->execute();
            $emailStmt->bind_result($staffEmail);
            while ($emailStmt->fetch()) { $recipients[] = $staffEmail; }
            $emailStmt->close();
        }
        if (!empty($recipients)) { $recipients = array_values(array_unique($recipients)); app_mail($recipients, $subjectLine, $htmlBody, $textBody); }
    } else {
        echo "<div style='color:red;text-align:center;'>❌ Failed to update status.</div>";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Update Ticket Status</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
</head>
<body class="container py-4">

    <h2>Update Ticket Status</h2>
    <div class="card p-3">
        <p><strong>Ticket ID:</strong> <?= htmlspecialchars($ticket['ticket_id']) ?></p>
        <p><strong>Subject:</strong> <?= htmlspecialchars($ticket['subject']) ?></p>
        <p><strong>Description:</strong> <?= nl2br(htmlspecialchars($ticket['description'])) ?></p>
        <p><strong>Department:</strong> <?= htmlspecialchars($ticket['department']) ?></p>
        <p><strong>Current Status:</strong> <span class="badge bg-info"><?= htmlspecialchars($ticket['status']) ?></span></p>

        <form method="post">
            <label for="status" class="form-label">Change Status:</label>
            <select name="status" id="status" class="form-select mb-3">
                <option value="open" <?= $ticket['status'] === 'open' ? 'selected' : '' ?>>Open</option>
                <option value="in_progress" <?= $ticket['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                <option value="resolved" <?= $ticket['status'] === 'resolved' ? 'selected' : '' ?>>Resolved</option>
            </select>
            <button type="submit" name="update_status" class="btn btn-primary">Update</button>
        </form>
    </div>

</body>
</html>
