<?php
session_start();
include 'db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'engineer') {
    header("Location: login.php");
    exit;
}
$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) {
    header("Location: login.php");
    exit;
}
$ticket_id = (int)($_GET['id'] ?? 0);

// Fetch ticket details
$stmt = $conn->prepare("SELECT * FROM tickets WHERE ticket_id = ? AND location_id = ?");
$stmt->bind_param("ii", $ticket_id, $locationId);
$stmt->execute();
$ticket = $stmt->get_result()->fetch_assoc();

if (!$ticket) {
    die("Ticket not found!");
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
    die("Access denied.");
}

// Handle new reply
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Optional reply
    if (!empty($_POST['message']) || !empty($_FILES['attachment']['name'])) {
        $message = $_POST['message'] ?? '';
        $replied_by = $_SESSION['username'];
        $attachment = null;

        // Handle Attachment Upload
        if (!empty($_FILES['attachment']['name'])) {
            include_once 'upload_helper.php';
            $uploadResult = processFileUpload($_FILES['attachment'], "uploads/");
            if ($uploadResult['success']) {
                $attachment = $uploadResult['filename'];
            } else {
                die("<div style='color:red;padding:20px;text-align:center;'>Error: " . htmlspecialchars($uploadResult['error']) . " <br><a href='engineer_view_ticket.php?id=$ticket_id'>Go Back</a></div>");
            }
        }

        $stmt2 = $conn->prepare("INSERT INTO ticket_replies (ticket_id, location_id, message, replied_by, attachment) VALUES (?, ?, ?, ?, ?)");
        $stmt2->bind_param("iisss", $ticket_id, $locationId, $message, $replied_by, $attachment);
        $stmt2->execute();
    }
    // Optional status update (same as admin flow)
    if (!empty($_POST['status'])) {
        $status = $_POST['status'];
        $stmtu = $conn->prepare("UPDATE tickets SET status = ?, updated_at = NOW() WHERE ticket_id = ? AND location_id = ?");
        $stmtu->bind_param("sii", $status, $ticket_id, $locationId);
        $stmtu->execute();
    }

    $finalStatus = '';
    $s = $conn->prepare("SELECT status, user_id, email, subject FROM tickets WHERE ticket_id = ? AND location_id = ?");
    $s->bind_param("ii", $ticket_id, $locationId);
    $s->execute();
    $s->bind_result($finalStatus, $creatorId, $creatorTicketEmail, $subj);
    $s->fetch();
    $s->close();
    $creatorEmail = '';
    $colEmail = $conn->query("SHOW COLUMNS FROM login_crd LIKE 'email'");
    if ($colEmail && $colEmail->num_rows > 0) {
        $ce = $conn->prepare("SELECT email FROM login_crd WHERE id = ? AND location_id = ?");
        $ce->bind_param('ii', $creatorId, $locationId);
        $ce->execute();
        $ce->bind_result($creatorEmail);
        $ce->fetch();
        $ce->close();
    }
    if (empty($creatorEmail) && !empty($creatorTicketEmail)) { $creatorEmail = $creatorTicketEmail; }
    $subjectLine = "Ticket #" . $ticket_id . " updated";
    $htmlBody = "<h3>Ticket Updated</h3><p>Ticket #" . htmlspecialchars($ticket_id) . " – " . htmlspecialchars($subj) . "</p><p>Status: " . htmlspecialchars($finalStatus) . "</p>";
    if (!empty($_POST['message'])) { $htmlBody .= "<p><strong>Reply by " . htmlspecialchars($_SESSION['username']) . ":</strong></p><p>" . nl2br(htmlspecialchars($_POST['message'])) . "</p>"; }
    $textBody = "Ticket #" . $ticket_id . " updated\nSubject: " . $subj . "\nStatus: " . $finalStatus;
    if (!empty($_POST['message'])) { $textBody .= "\nReply by " . $_SESSION['username'] . ":\n" . $_POST['message']; }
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

    $subDeptIdTmp = null;
    if (!empty($ticket['sub_department']) && !empty($deptIdTmp)) {
        $sdLookup = $conn->prepare("SELECT SubDepartmentId FROM sub_departments WHERE SubDepartmentName = ? AND DepartmentId = ? AND location_id = ?");
        $sdNameTmp = $ticket['sub_department'];
        $sdLookup->bind_param("sii", $sdNameTmp, $deptIdTmp, $locationId);
        $sdLookup->execute();
        $sdLookup->bind_result($subDeptIdTmp);
        $sdLookup->fetch();
        $sdLookup->close();
    }

    if (!empty($subDeptIdTmp)) {
        // Notify sub-department users
        $emailStmt = $conn->prepare("
            SELECT u.email 
            FROM login_crd u 
            JOIN user_subdepartments us ON u.id = us.user_id 
            WHERE us.subdept_id = ? AND u.email IS NOT NULL AND u.location_id = ? AND us.location_id = ?
        ");
        $emailStmt->bind_param("iii", $subDeptIdTmp, $locationId, $locationId);
        $emailStmt->execute();
        $emailStmt->bind_result($staffEmail);
        while ($emailStmt->fetch()) { $recipients[] = $staffEmail; }
        $emailStmt->close();
    } elseif (!empty($deptIdTmp)) {
        $emailStmt = $conn->prepare("SELECT email FROM login_crd WHERE department_id = ? AND email IS NOT NULL AND location_id = ?");
        $emailStmt->bind_param("ii", $deptIdTmp, $locationId);
        $emailStmt->execute();
        $emailStmt->bind_result($staffEmail);
        while ($emailStmt->fetch()) { $recipients[] = $staffEmail; }
        $emailStmt->close();
    }
    if (!empty($recipients)) { $recipients = array_values(array_unique($recipients)); app_mail($recipients, $subjectLine, $htmlBody, $textBody); }

    header("Location: engineer_view_ticket.php?id=$ticket_id");
    exit;
}

// Fetch replies
$stmt3 = $conn->prepare("SELECT * FROM ticket_replies WHERE ticket_id = ? AND location_id = ? ORDER BY created_at ASC");
$stmt3->bind_param("ii", $ticket_id, $locationId);
$stmt3->execute();
$replies = $stmt3->get_result();
$pageTitle = 'Ticket #' . $ticket['ticket_id'];
$activeMenu = 'engineer';
include 'layout.php';
?>

<div class="o-card">
    <h2 class="mb-2">Ticket #<?= $ticket['ticket_id'] ?> - <?= htmlspecialchars($ticket['subject']) ?></h2>
    <div class="row mb-3">
        <div class="col-md-3"><strong>Department:</strong> <?= htmlspecialchars($ticket['department']) ?></div>
        <?php if (!empty($ticket['sub_department'])): ?>
            <div class="col-md-3"><strong>Sub-Department:</strong> <?= htmlspecialchars($ticket['sub_department']) ?></div>
        <?php endif; ?>
        <div class="col-md-3"><strong>Priority:</strong> <?= $ticket['priority'] ?></div>
        <?php if (!empty($ticket['ticket_type'])): ?>
            <div class="col-md-3"><strong>Ticket Type:</strong> <?= htmlspecialchars($ticket['ticket_type']) ?></div>
        <?php endif; ?>
        <div class="col-md-3"><strong>Status:</strong> <?= $ticket['status'] ?></div>
        <div class="col-md-3"><strong>Created:</strong> <?= $ticket['created_at'] ?></div>
    </div>
    <div class="mb-3">
        <strong>Description</strong>
        <div class="o-card" style="margin-top:8px;">
            <?= nl2br(htmlspecialchars($ticket['description'])) ?>
        </div>
    </div>

    <?php if (!empty($ticket['attachment'])): ?>
    <div class="mb-3">
        <strong>Attachment</strong>
        <div class="o-card" style="margin-top:8px;">
            <?php
                $ext = strtolower(pathinfo($ticket['attachment'], PATHINFO_EXTENSION));
                $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp']);
            ?>
            <?php if ($isImage): ?>
                <a href="view_attachment.php?file=<?= urlencode($ticket['attachment']) ?>" target="_blank">
                    <img src="view_attachment.php?file=<?= urlencode($ticket['attachment']) ?>" alt="Attachment" style="max-width: 100%; max-height: 200px; border: 1px solid #ddd; padding: 4px; border-radius: 4px;">
                </a>
                <br>
            <?php endif; ?>
            <a href="view_attachment.php?file=<?= urlencode($ticket['attachment']) ?>" target="_blank">View Attachment</a>
        </div>
    </div>
    <?php endif; ?>

    <h4 class="mb-2">Conversation</h4>
    <div class="o-card mb-3" style="max-height:300px; overflow-y:auto;">
        <?php while ($reply = $replies->fetch_assoc()): ?>
            <div class="mb-2">
                <strong><?= htmlspecialchars($reply['replied_by']) ?>:</strong>
                <?= nl2br(htmlspecialchars($reply['message'])) ?>
                <?php if (!empty($reply['attachment'])): ?>
                    <div class="mt-2">
                        <?php
                            $ext = strtolower(pathinfo($reply['attachment'], PATHINFO_EXTENSION));
                            $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp']);
                        ?>
                        <?php if ($isImage): ?>
                            <a href="view_attachment.php?file=<?= urlencode($reply['attachment']) ?>" target="_blank">
                                <img src="view_attachment.php?file=<?= urlencode($reply['attachment']) ?>" alt="Attachment" style="max-width: 200px; max-height: 200px; border: 1px solid #ddd; padding: 4px; border-radius: 4px;">
                            </a>
                            <br>
                        <?php endif; ?>
                        <a href="view_attachment.php?file=<?= urlencode($reply['attachment']) ?>" target="_blank" class="small">View Attachment</a>
                    </div>
                <?php endif; ?>
                <small class="text-muted">(<?= $reply['created_at'] ?>)</small>
            </div>
        <?php endwhile; ?>
    </div>

    <form method="post" class="mb-0" enctype="multipart/form-data">
        <div class="mb-2">
            <textarea name="message" class="form-control o-textarea" rows="3" placeholder="Type your reply (optional)"></textarea>
        </div>
        <div class="mb-2">
            <label class="form-label">Attachment (optional)</label>
            <input type="file" name="attachment" class="form-control o-input">
        </div>
        <div class="d-flex align-items-center gap-2">
            <select name="status" class="form-select d-inline w-auto o-select">
                <option value="">-- Keep Current --</option>
                <option value="open" <?= $ticket['status']=='open'?'selected':'' ?>>Open</option>
                <option value="in_progress" <?= $ticket['status']=='in_progress'?'selected':'' ?>>In Progress</option>
                <option value="closed" <?= $ticket['status']=='closed'?'selected':'' ?>>Closed</option>
            </select>
            <button type="submit" class="btn btn-primary">Send / Update</button>
        </div>
    </form>
</div>

<?php include 'layout_footer.php'; ?>
