<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';
$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) {
    header("Location: login.php");
    exit;
}

$ticket_id = (int)($_GET['id'] ?? 0);

// Fetch ticket details
$stmt = $conn->prepare("
    SELECT t.*, u.username AS creator_username, au.username AS assigned_username,
           d.DepartmentId 
    FROM tickets t 
    JOIN login_crd u ON t.user_id = u.id 
    LEFT JOIN login_crd au ON t.assigned_to = au.id 
    LEFT JOIN departments d ON t.department = d.DepartmentName AND d.location_id = t.location_id
    WHERE t.ticket_id = ? AND t.location_id = ?
");
$stmt->bind_param("ii", $ticket_id, $locationId);
$stmt->execute();
$ticket = $stmt->get_result()->fetch_assoc();

if (!$ticket) {
    die("Ticket not found.");
}

$deptIdTmp = $ticket['DepartmentId'] ?? null;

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

// Permission check
$allowed = false;
if ($role === 'admin') {
    $allowed = true;
} elseif ((int)$ticket['user_id'] === $user_id) {
    $allowed = true;
} elseif (!empty($ticket['assigned_to']) && (int)$ticket['assigned_to'] === $user_id) {
    $allowed = true;
} elseif (($role === 'engineer' || $role === 'staff') && !empty($deptNameSess) && $ticket['department'] === $deptNameSess) {
    if ($role === 'staff' && !empty($subDeptNameSess) && ($ticket['sub_department'] ?? '') !== $subDeptNameSess) {
        $allowed = false;
    } else {
        $allowed = true;
    }
}
if (!$allowed) {
    die("Access denied.");
}

// Get recipients for emails
$recipientEmails = [];
$recipientUsers = [];

// Get creator email
$creatorStmt = $conn->prepare("SELECT username, email, role FROM login_crd WHERE id = ? AND location_id = ?");
$creatorStmt->bind_param("ii", $ticket['user_id'], $locationId);
$creatorStmt->execute();
$creatorResult = $creatorStmt->get_result();
if ($creator = $creatorResult->fetch_assoc()) {
    if (!empty($creator['email'])) {
        $recipientUsers[] = $creator;
    }
}
$creatorStmt->close();

// Get staff emails
$subDeptIdTmp = null;
if (!empty($ticket['sub_department']) && !empty($deptIdTmp)) {
    $sdLookup = $conn->prepare("SELECT SubDepartmentId FROM sub_departments WHERE SubDepartmentName = ? AND DepartmentId = ? AND location_id = ?");
    $sdLookup->bind_param("sii", $ticket['sub_department'], $deptIdTmp, $locationId);
    $sdLookup->execute();
    $sdLookup->bind_result($subDeptIdTmp);
    $sdLookup->fetch();
    $sdLookup->close();
}

if (!empty($subDeptIdTmp)) {
    $staffStmt = $conn->prepare("
        SELECT DISTINCT u.username, u.email, u.role 
        FROM login_crd u 
        JOIN user_subdepartments us ON u.id = us.user_id 
        WHERE us.subdept_id = ? AND u.email IS NOT NULL AND u.location_id = ?
    ");
    $staffStmt->bind_param("ii", $subDeptIdTmp, $locationId);
} elseif (!empty($deptIdTmp)) {
    $staffStmt = $conn->prepare("
        SELECT DISTINCT username, email, role 
        FROM login_crd 
        WHERE department_id = ? AND email IS NOT NULL AND location_id = ?
    ");
    $staffStmt->bind_param("ii", $deptIdTmp, $locationId);
}

if (isset($staffStmt)) {
    $staffStmt->execute();
    $staffResult = $staffStmt->get_result();
    while ($staff = $staffResult->fetch_assoc()) {
        $recipientUsers[] = $staff;
    }
    $staffStmt->close();
}

// Deduplicate recipients
$uniqueRecipients = [];
$seenEmails = [];
foreach ($recipientUsers as $u) {
    if (!in_array($u['email'], $seenEmails)) {
        $seenEmails[] = $u['email'];
        $uniqueRecipients[] = $u;
    }
}
$recipientEmails = array_column($uniqueRecipients, 'email');

// Handle Assignment (only if ticket is NOT closed) - IMPROVED EMAIL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_action']) && $ticket['status'] !== 'closed') {
    $action = $_POST['assign_action'];
    $newAssignee = null;
    $assigner_name = $_SESSION['username'];
    
    if ($action === 'assign_me') {
        $newAssignee = $_SESSION['user_id'];
    } elseif ($action === 'assign_other' && !empty($_POST['assign_user_id'])) {
        $newAssignee = (int)$_POST['assign_user_id'];
    }

    if ($newAssignee) {
        // Get current assignee info (if any)
        $oldAssignee = null;
        if (!empty($ticket['assigned_to'])) {
            $oldStmt = $conn->prepare("SELECT username, email FROM login_crd WHERE id = ?");
            $oldStmt->bind_param("i", $ticket['assigned_to']);
            $oldStmt->execute();
            $oldAssignee = $oldStmt->get_result()->fetch_assoc();
            $oldStmt->close();
        }
        
        // Update ticket assignment
        $stmt = $conn->prepare("UPDATE tickets SET assigned_to = ?, updated_at = NOW() WHERE ticket_id = ? AND location_id = ?");
        $stmt->bind_param("iii", $newAssignee, $ticket_id, $locationId);
        $stmt->execute();
        
        // Get new assignee info
        $stmtEmail = $conn->prepare("SELECT email, username FROM login_crd WHERE id = ? AND location_id = ?");
        $stmtEmail->bind_param("ii", $newAssignee, $locationId);
        $stmtEmail->execute();
        $assignee = $stmtEmail->get_result()->fetch_assoc();
        $stmtEmail->close();
        
        $notifMsg = $assigner_name . " assigned Ticket #" . $ticket_id . " to you: " . $ticket['subject'];
        $notifLink = "view_ticket.php?id=" . $ticket_id;
        $stmtNotif = $conn->prepare("INSERT INTO notifications (user_id, location_id, message, link, created_at) VALUES (?, ?, ?, ?, NOW())");
        $stmtNotif->bind_param("iiss", $newAssignee, $locationId, $notifMsg, $notifLink);
        $stmtNotif->execute();
        $stmtNotif->close();
        
        // SEND EMAIL ONLY TO THE ASSIGNED USER with improved UI
        if (!empty($assignee['email'])) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $base = $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
            $ticketLink = rtrim($base, '/') . '/view_ticket.php?id=' . $ticket_id;
            
            $subject = "Ticket #" . $ticket_id . " Assigned to You";
            
            // Improved HTML email with better UI
            $htmlBody = "<h3> Ticket Assignment Notification</h3>";
            $htmlBody .= "<p><strong> Assigned By:</strong> " . htmlspecialchars($assigner_name) . "</p>";
            $htmlBody .= "<p><strong> Assigned To:</strong> " . htmlspecialchars($assignee['username']) . "</p>";
            $htmlBody .= "<p><strong> Ticket #:</strong> " . $ticket_id . "</p>";
            $htmlBody .= "<p><strong> Subject:</strong> " . htmlspecialchars($ticket['subject']) . "</p>";
            $htmlBody .= "<p><strong> Priority:</strong> " . htmlspecialchars($ticket['priority']) . "</p>";
            $htmlBody .= "<p><strong> Department:</strong> " . htmlspecialchars($ticket['department']) . "</p>";
            
            if ($oldAssignee && !empty($oldAssignee['username'])) {
                $htmlBody .= "<p><strong> Previously Assigned To:</strong> " . htmlspecialchars($oldAssignee['username']) . "</p>";
            }
            
            $htmlBody .= '<p><a href="' . htmlspecialchars($ticketLink) . '" style="display:inline-block;padding:10px 16px;background:#0d6efd;color:#fff;text-decoration:none;border-radius:6px;"> View Ticket</a></p>';
            
            $textBody = " TICKET ASSIGNMENT NOTIFICATION\n\n";
            $textBody .= "Assigned By: " . $assigner_name . "\n";
            $textBody .= "Assigned To: " . $assignee['username'] . "\n";
            $textBody .= "Ticket #: " . $ticket_id . "\n";
            $textBody .= "Subject: " . $ticket['subject'] . "\n";
            $textBody .= "Priority: " . $ticket['priority'] . "\n";
            $textBody .= "Department: " . $ticket['department'] . "\n";
            if ($oldAssignee && !empty($oldAssignee['username'])) {
                $textBody .= "Previously Assigned To: " . $oldAssignee['username'] . "\n";
            }
            $textBody .= "\nView Ticket: " . $ticketLink;
            
            app_mail([$assignee['email']], $subject, $htmlBody, $textBody);
        }
        
        header("Location: view_ticket.php?id=$ticket_id&success=assigned");
        exit;
    }
}

// Handle new reply (only if ticket is NOT closed) - IMPROVED EMAIL UI
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['message']) && $ticket['status'] !== 'closed') {
    $message = $_POST['message'];
    $replied_by = $_SESSION['username'];
    $newStatus = $_POST['status'] ?? '';
    $attachment = null;
    
    // Handle file upload
    if (!empty($_FILES['attachment']['name'])) {
        include_once 'upload_helper.php';
        $uploadResult = processFileUpload($_FILES['attachment'], "uploads/");
        if ($uploadResult['success']) {
            $attachment = $uploadResult['filename'];
        }
    }
    
    // Insert reply and update status
    $conn->begin_transaction();
    
    try {
        // Insert reply
        $stmt = $conn->prepare("INSERT INTO ticket_replies (ticket_id, location_id, message, replied_by, attachment, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("iisss", $ticket_id, $locationId, $message, $replied_by, $attachment);
        $stmt->execute();
        $stmt->close();
        
        // Update ticket status if changed
        $finalStatus = $ticket['status'];
        if (!empty($newStatus) && $newStatus !== $ticket['status']) {
            $updateStmt = $conn->prepare("UPDATE tickets SET status = ?, updated_at = NOW() WHERE ticket_id = ? AND location_id = ?");
            $updateStmt->bind_param("sii", $newStatus, $ticket_id, $locationId);
            $updateStmt->execute();
            $updateStmt->close();
            $finalStatus = $newStatus;
        } else {
            $updateStmt = $conn->prepare("UPDATE tickets SET updated_at = NOW() WHERE ticket_id = ? AND location_id = ?");
            $updateStmt->bind_param("ii", $ticket_id, $locationId);
            $updateStmt->execute();
            $updateStmt->close();
        }
        
        $conn->commit();
        
        // Send email notifications with improved UI
        if (!empty($recipientEmails)) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $base = $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
            $ticketLink = rtrim($base, '/') . '/view_ticket.php?id=' . $ticket_id;
            
            $subjectLine = " New Reply on Ticket #" . $ticket['ticket_id'] . " - " . $ticket['subject'];
            
            $htmlBody = "<h3> New Reply on Ticket</h3>";
            $htmlBody .= "<p><strong> Ticket #:</strong> " . $ticket['ticket_id'] . "</p>";
            $htmlBody .= "<p><strong> Subject:</strong> " . htmlspecialchars($ticket['subject']) . "</p>";
            $htmlBody .= "<p><strong>Status:</strong> " . htmlspecialchars($finalStatus) . "</p>";
            $htmlBody .= "<p><strong> Replied By:</strong> " . htmlspecialchars($replied_by) . "</p>";
            $htmlBody .= "<p><strong> Message:</strong></p>";
            $htmlBody .= "<p style='background:#f5f5f5;padding:12px;border-radius:6px;'>" . nl2br(htmlspecialchars($message)) . "</p>";
            $htmlBody .= '<p><a href="' . htmlspecialchars($ticketLink) . '" style="display:inline-block;padding:10px 16px;background:#0d6efd;color:#fff;text-decoration:none;border-radius:6px;">View Ticket</a></p>';
            
            $textBody = " NEW REPLY ON TICKET #" . $ticket['ticket_id'] . "\n\n";
            $textBody .= "Subject: " . $ticket['subject'] . "\n";
            $textBody .= "Status: " . $finalStatus . "\n";
            $textBody .= "Replied By: " . $replied_by . "\n\n";
            $textBody .= "Message:\n" . $message . "\n\n";
            $textBody .= "View Ticket: " . $ticketLink;
            
            app_mail($recipientEmails, $subjectLine, $htmlBody, $textBody);
        }
        
        unset($_SESSION['ticket_error']);
        header("Location: view_ticket.php?id=$ticket_id&success=replied");
        exit;
        
    } catch (Exception $e) {
        $conn->rollback();
        error_log("Reply failed: " . $e->getMessage());
        $_SESSION['ticket_error'] = "Failed to post reply. Please try again.";
        header("Location: view_ticket.php?id=$ticket_id");
        exit;
    }
}

// Fetch replies
$stmt = $conn->prepare("SELECT * FROM ticket_replies WHERE ticket_id = ? AND location_id = ? ORDER BY created_at ASC");
$stmt->bind_param("ii", $ticket_id, $locationId);
$stmt->execute();
$replies = $stmt->get_result();

// Check for messages
$error_message = $_SESSION['ticket_error'] ?? '';
$success_message = '';
if (isset($_GET['success'])) {
    if ($_GET['success'] === 'replied') $success_message = "Reply posted successfully!";
    if ($_GET['success'] === 'assigned') $success_message = "Ticket assigned successfully!";
}
unset($_SESSION['ticket_error']);

// Determine if ticket is closed
$isClosed = ($ticket['status'] === 'closed');
?>
<?php $pageTitle = 'View Ticket'; $activeMenu = 'my_tickets'; include 'layout.php'; ?>

<style>
/* Professional Modal Styles */
.modal-confirm {
    background: rgba(0, 0, 0, 0.5);
    backdrop-filter: blur(2px);
}
.modal-confirm .modal-content {
    border: none;
    border-radius: 16px;
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
}
.modal-confirm .modal-header {
    border-bottom: 1px solid #e5e7eb;
    padding: 1.25rem 1.5rem;
}
.modal-confirm .modal-body {
    padding: 1.5rem;
}
.modal-confirm .modal-footer {
    border-top: 1px solid #e5e7eb;
    padding: 1rem 1.5rem;
    gap: 0.75rem;
}
.modal-confirm .btn {
    padding: 0.5rem 1.25rem;
    border-radius: 8px;
    font-weight: 500;
    transition: all 0.2s;
}
.modal-confirm .btn-warning {
    background: #f59e0b;
    border: none;
    color: white;
}
.modal-confirm .btn-warning:hover {
    background: #d97706;
    transform: translateY(-1px);
}
.modal-confirm .btn-secondary {
    background: #6b7280;
    border: none;
}
.modal-confirm .btn-secondary:hover {
    background: #4b5563;
}
.reply-disabled {
    opacity: 0.6;
    pointer-events: none;
}
.reply-disabled-message {
    background: #f3f4f6;
    border-left: 4px solid #dc2626;
    padding: 1rem;
    border-radius: 8px;
    margin-bottom: 1rem;
}
.disabled-section {
    opacity: 0.6;
    pointer-events: none;
}
.disabled-section .btn,
.disabled-section select,
.disabled-section input,
.disabled-section textarea,
.disabled-section .dropdown-toggle {
    pointer-events: none;
}
.closed-badge {
    background: #dc2626;
    color: white;
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

/* Loading Spinner Styles */
.spinner-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.7);
    z-index: 9999;
    display: none;
    justify-content: center;
    align-items: center;
    flex-direction: column;
}
.spinner-overlay.active {
    display: flex;
}
.spinner-box {
    background: white;
    padding: 30px 40px;
    border-radius: 16px;
    text-align: center;
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.2);
}
.spinner-border {
    width: 50px;
    height: 50px;
    margin-bottom: 15px;
}
.spinner-text {
    font-size: 16px;
    color: #333;
    margin-top: 10px;
}
.spinner-subtext {
    font-size: 13px;
    color: #666;
    margin-top: 5px;
}

/* Assignment Spinner Styles */
.assign-spinner-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.7);
    z-index: 9998;
    display: none;
    justify-content: center;
    align-items: center;
    flex-direction: column;
}
.assign-spinner-overlay.active {
    display: flex;
}
.assign-spinner-box {
    background: white;
    padding: 30px 40px;
    border-radius: 16px;
    text-align: center;
    box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.2);
    min-width: 320px;
}
.assign-spinner-box .spinner-border {
    width: 50px;
    height: 50px;
    margin-bottom: 15px;
}
.assign-spinner-text {
    font-size: 16px;
    font-weight: 600;
    color: #333;
    margin-top: 10px;
}
.assign-spinner-subtext {
    font-size: 13px;
    color: #666;
    margin-top: 8px;
}
</style>

<!-- Loading Spinner for Reply -->
<div id="loadingSpinner" class="spinner-overlay">
    <div class="spinner-box">
        <div class="spinner-border text-primary" role="status">
            <span class="visually-hidden">Loading...</span>
        </div>
        <div class="spinner-text">Posting your reply...</div>
        <div class="spinner-subtext">Please wait, this may take a few seconds</div>
    </div>
</div>

<!-- Loading Spinner for Assignment -->
<div id="assignSpinner" class="assign-spinner-overlay">
    <div class="assign-spinner-box">
        <div class="spinner-border text-primary" role="status">
            <span class="visually-hidden">Loading...</span>
        </div>
        <div class="assign-spinner-text">Assigning Ticket...</div>
        <div class="assign-spinner-subtext">Please wait, this may take a few seconds</div>
    </div>
</div>

<div class="o-card elevated mb-3">
    <!-- Ticket Header -->
    <div class="text-center mb-3">
        <h2 class="fw-bold mb-1">Ticket #<?= htmlspecialchars($ticket['ticket_id']) ?> – <?= htmlspecialchars($ticket['subject']) ?>
            <?php if ($isClosed): ?>
                <span class="closed-badge ms-2"><i class="bi bi-lock-fill"></i> CLOSED</span>
            <?php endif; ?>
        </h2>
        <div class="text-muted">Track and manage your complaint below</div>
    </div>

    <?php if ($success_message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($success_message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($error_message): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($error_message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($isClosed): ?>
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <i class="bi bi-lock-fill me-2"></i>
            <strong>Ticket Closed</strong> - This ticket has been closed. No further replies can be added. 
            <?php if (in_array($role, ['admin', 'staff', 'engineer'])): ?>
                Please change the status to "Open" or "In Progress" to add more replies.
            <?php endif; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- LEFT: Ticket Info -->
        <div class="col-md-4">
            <div class="o-card <?= $isClosed ? 'disabled-section' : '' ?>">
                <p><span class="meta-label">Created By:</span><br><strong><?= htmlspecialchars($ticket['creator_username']) ?></strong></p>
                <p><span class="meta-label">Department:</span><br><?= htmlspecialchars($ticket['department']) ?></p>
                <?php if (!empty($ticket['sub_department'])): ?>
                    <p><span class="meta-label">Sub-Department:</span><br><?= htmlspecialchars($ticket['sub_department']) ?></p>
                <?php endif; ?>

                <div class="dropdown mb-3">
                    <button class="btn btn-outline-secondary btn-sm dropdown-toggle w-100" type="button" id="recipientDropdown" data-bs-toggle="dropdown" aria-expanded="false" <?= $isClosed ? 'disabled' : '' ?>>
                        <i class="bi bi-envelope"></i> See Who Gets Email
                    </button>
                    <ul class="dropdown-menu w-100" aria-labelledby="recipientDropdown" style="max-height: 300px; overflow-y: auto;">
                        <?php if (!empty($uniqueRecipients)): ?>
                            <?php foreach ($uniqueRecipients as $ur): ?>
                                <li>
                                    <span class="dropdown-item">
                                        <i class="bi bi-person-circle me-2"></i>
                                        <strong><?= htmlspecialchars($ur['username']) ?></strong>
                                        <br><small class="text-muted"><?= htmlspecialchars($ur['email']) ?></small>
                                        <div class="mt-1"><span class="badge bg-light text-dark border"><?= htmlspecialchars($ur['role']) ?></span></div>
                                    </span>
                                </li>
                                <li><hr class="dropdown-divider"></li>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <li><span class="dropdown-item text-muted">No recipients found</span></li>
                        <?php endif; ?>
                    </ul>
                </div>
                <p><span class="meta-label">Priority:</span><br>
                    <span class="badge bg-<?= $ticket['priority']=='High'?'danger':($ticket['priority']=='Medium'?'warning text-dark':'secondary') ?>">
                        <?= htmlspecialchars($ticket['priority']) ?>
                    </span>
                </p>
                <?php if (!empty($ticket['ticket_type'])): ?>
                    <p><span class="meta-label">Ticket Type:</span><br>
                        <span class="badge bg-secondary"><?= htmlspecialchars($ticket['ticket_type']) ?></span>
                    </p>
                <?php endif; ?>
                <p><span class="meta-label">Status:</span><br>
                    <span class="badge bg-<?= $ticket['status'] == 'closed' ? 'danger' : ($ticket['status'] == 'in_progress' ? 'warning' : 'info') ?>">
                        <?= htmlspecialchars($ticket['status']) ?>
                    </span>
                </p>
                <p><span class="meta-label">Created At:</span><br><?= htmlspecialchars($ticket['created_at']) ?></p>
                <p><span class="meta-label">Last Updated:</span><br><?= htmlspecialchars($ticket['updated_at']) ?></p>

                <?php if (in_array($_SESSION['role'] ?? '', ['admin', 'staff', 'engineer'])): ?>
                    <hr>
                    <p><span class="meta-label">Assigned To:</span><br>
                        <?php if (!empty($ticket['assigned_username'])): ?>
                            <strong><?= htmlspecialchars($ticket['assigned_username']) ?></strong>
                        <?php else: ?>
                            <span class="text-muted">Unassigned</span>
                        <?php endif; ?>
                    </p>
                    
                    <?php if (!$isClosed): ?>
                        <div class="mb-3">
                            <?php if ($ticket['assigned_to'] != $_SESSION['user_id']): ?>
                                <form method="post" class="assign-form d-inline w-100">
                                    <input type="hidden" name="assign_action" value="assign_me">
                                    <button type="submit" class="btn btn-sm btn-outline-primary w-100 mb-2 assign-btn">
                                        <i class="bi bi-person-check"></i> Assign To Me
                                    </button>
                                </form>
                            <?php endif; ?>
                            
                            <button type="button" class="btn btn-sm btn-outline-secondary w-100" onclick="toggleAssignBox()">
                                <i class="bi bi-person-plus"></i> Assign To Another
                            </button>
                            
                            <div id="assignSearchBox" class="mt-2" style="display:none;">
                                <form method="post" class="assign-form">
                                    <input type="hidden" name="assign_action" value="assign_other">
                                    <div class="position-relative">
                                        <input type="text" id="userSearchInput" class="form-control form-control-sm" placeholder="Search user..." autocomplete="off">
                                        <input type="hidden" name="assign_user_id" id="assignUserId">
                                        <div id="userSearchResults" class="list-group position-absolute w-100 shadow" style="display:none; z-index:1000; max-height:200px; overflow-y:auto;"></div>
                                    </div>
                                    <button type="submit" class="btn btn-sm btn-primary w-100 mt-1 assign-btn" disabled id="btnAssignSubmit">
                                        <i class="bi bi-check-lg"></i> Assign
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="mb-3">
                            <div class="alert alert-secondary mb-0 text-center small">
                                <i class="bi bi-lock"></i> Assignment disabled for closed tickets
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <p><span class="meta-label">Description:</span><br><?= nl2br(htmlspecialchars($ticket['description'])) ?></p>
                <?php if (!empty($ticket['attachment'])): ?>
                    <p><span class="meta-label">Attachment:</span><br>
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
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <!-- RIGHT: Conversation -->
        <div class="col-md-8">
            <div class="o-card">
                <h5 class="mb-3"><i class="bi bi-chat-dots"></i> Conversation</h5>
                <div class="conversation" style="max-height:500px; overflow-y:auto;">
                    <?php if ($replies->num_rows > 0): ?>
                        <?php while ($reply = $replies->fetch_assoc()): ?>
                            <div class="card conversation-card mb-3 <?= $reply['replied_by']==$_SESSION['username']?'chat-right':'chat-left' ?>">
                                <div class="card-body">
                                    <strong><i class="bi bi-person-circle"></i> <?= htmlspecialchars($reply['replied_by']) ?>:</strong>
                                    <p class="mt-2 mb-1"><?= nl2br(htmlspecialchars($reply['message'])) ?></p>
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
                                            <a href="view_attachment.php?file=<?= urlencode($reply['attachment']) ?>" target="_blank" class="small">
                                                <i class="bi bi-paperclip"></i> View Attachment
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                    <small class="text-muted"><i class="bi bi-clock"></i> <?= htmlspecialchars($reply['created_at']) ?></small>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <p class="text-muted text-center">No replies yet. Be the first to reply!</p>
                    <?php endif; ?>
                </div>

                <!-- Reply Form - DISABLED when ticket is closed -->
                <div class="reply-box mt-4">
                    <h6 class="mb-3"><i class="bi bi-reply-fill"></i> Post a Reply</h6>
                    
                    <?php if ($isClosed): ?>
                        <div class="reply-disabled-message">
                            <i class="bi bi-lock-fill me-2"></i>
                            <strong>Ticket Closed</strong><br>
                            This ticket has been closed. To add a reply, please change the status to "Open" or "In Progress" first.
                        </div>
                        <form method="post" enctype="multipart/form-data" class="reply-disabled">
                            <div class="mb-3">
                                <textarea name="message" class="form-control" rows="4" placeholder="Cannot reply to closed ticket..." disabled></textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Attachment (optional)</label>
                                <input type="file" name="attachment" class="form-control" disabled>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Update Status:</label>
                                <select name="status" class="form-select" disabled>
                                    <option value="">-- Keep Current --</option>
                                    <option value="open">Open</option>
                                    <option value="in_progress">In Progress</option>
                                    <option value="closed" selected>Closed</option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-secondary" disabled>
                                <i class="bi bi-lock"></i> Reply Disabled - Ticket Closed
                            </button>
                        </form>
                    <?php else: ?>
                        <form method="post" enctype="multipart/form-data" id="replyForm">
                            <div class="mb-3">
                                <textarea name="message" class="form-control" rows="4" placeholder="Type your reply here..." required></textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label"><i class="bi bi-paperclip"></i> Attachment (optional)</label>
                                <input type="file" name="attachment" class="form-control">
                                <small class="text-muted">Max file size: 2MB. Allowed: jpg, png, gif, pdf, txt</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label"><i class="bi bi-tag"></i> Update Status:</label>
                                <select name="status" class="form-select" id="statusSelect">
                                    <option value="">-- Keep Current (<?= htmlspecialchars($ticket['status']) ?>) --</option>
                                    <option value="open" <?= $ticket['status'] == 'open' ? 'selected' : '' ?>>Open</option>
                                    <option value="in_progress" <?= $ticket['status'] == 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                                    <option value="closed">Close Ticket</option>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary" id="sendReplyBtn">
                                <i class="bi bi-send"></i> Send Reply
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Professional Modal for Close Confirmation -->
<div class="modal fade modal-confirm" id="closeTicketModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>
                    Close Ticket
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-3">
                    <i class="bi bi-lock-fill" style="font-size: 48px; color: #f59e0b;"></i>
                </div>
                <p class="text-center mb-0 fw-bold">Are you sure you want to close this ticket?</p>
                <p class="text-center text-muted small mt-2">
                    <i class="bi bi-info-circle"></i> Once closed, you will not be able to add further replies.
                </p>
            </div>
            <div class="modal-footer justify-content-center">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="bi bi-x-circle"></i> Cancel
                </button>
                <button type="button" class="btn btn-warning" id="confirmCloseBtn">
                    <i class="bi bi-check-circle"></i> Yes, Close Ticket
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// Toggle assign search box
function toggleAssignBox() {
    const box = document.getElementById('assignSearchBox');
    if (box) {
        box.style.display = box.style.display === 'none' ? 'block' : 'none';
    }
}

function showSpinner() {
    document.getElementById('loadingSpinner').classList.add('active');
}

function showAssignSpinner() {
    document.getElementById('assignSpinner').classList.add('active');
}

function hideAssignSpinner() {
    document.getElementById('assignSpinner').classList.remove('active');
}

document.addEventListener('DOMContentLoaded', function() {
    const statusSelect = document.getElementById('statusSelect');
    const replyForm = document.getElementById('replyForm');
    let pendingClose = false;
    
    // Handle assignment form submissions with spinner
    const assignForms = document.querySelectorAll('.assign-form');
    assignForms.forEach(function(form) {
        form.addEventListener('submit', function(e) {
            // Show assignment spinner
            showAssignSpinner();
            // Disable all assign buttons
            const assignBtns = document.querySelectorAll('.assign-btn');
            assignBtns.forEach(function(btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Processing...';
            });
        });
    });
    
    <?php if (!$isClosed): ?>
        if (statusSelect && replyForm) {
            // When user selects "Close Ticket" from dropdown, show confirmation modal
            statusSelect.addEventListener('change', function(e) {
                if (this.value === 'closed') {
                    pendingClose = true;
                    const modal = new bootstrap.Modal(document.getElementById('closeTicketModal'));
                    modal.show();
                    this.value = '<?= $ticket['status'] ?>';
                }
            });
            
            // Handle confirm close button
            document.getElementById('confirmCloseBtn')?.addEventListener('click', function() {
                if (pendingClose) {
                    statusSelect.value = 'closed';
                    const modal = bootstrap.Modal.getInstance(document.getElementById('closeTicketModal'));
                    if (modal) modal.hide();
                    pendingClose = false;
                }
            });
            
            // Handle form submission for reply
            if (replyForm) {
                replyForm.addEventListener('submit', function(e) {
                    showSpinner();
                });
            }
        }
    <?php endif; ?>
    
    // Search users for assignment
    const searchInput = document.getElementById('userSearchInput');
    const resultsDiv = document.getElementById('userSearchResults');
    const assignIdInput = document.getElementById('assignUserId');
    const submitBtn = document.getElementById('btnAssignSubmit');
    let debounceTimer;
    
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const query = this.value.trim();
            clearTimeout(debounceTimer);
            
            if (query.length < 2) {
                resultsDiv.style.display = 'none';
                return;
            }
            
            debounceTimer = setTimeout(() => {
                fetch('search_users.php?q=' + encodeURIComponent(query))
                    .then(response => response.json())
                    .then(data => {
                        resultsDiv.innerHTML = '';
                        if (data.length > 0) {
                            data.forEach(user => {
                                const item = document.createElement('a');
                                item.href = '#';
                                item.className = 'list-group-item list-group-item-action';
                                item.innerHTML = `<i class="bi bi-person"></i> <strong>${escapeHtml(user.username)}</strong> <small class="text-muted">(${escapeHtml(user.role)})</small>`;
                                item.onclick = function(e) {
                                    e.preventDefault();
                                    searchInput.value = user.username;
                                    assignIdInput.value = user.id;
                                    resultsDiv.style.display = 'none';
                                    submitBtn.disabled = false;
                                };
                                resultsDiv.appendChild(item);
                            });
                            resultsDiv.style.display = 'block';
                        } else {
                            resultsDiv.style.display = 'none';
                        }
                    })
                    .catch(err => console.error(err));
            }, 300);
        });
        
        // Hide results when clicking outside
        document.addEventListener('click', function(e) {
            if (searchInput && !searchInput.contains(e.target) && resultsDiv && !resultsDiv.contains(e.target)) {
                resultsDiv.style.display = 'none';
            }
        });
    }
    
    function escapeHtml(str) {
        if (!str) return '';
        return str.replace(/[&<>]/g, function(m) {
            if (m === '&') return '&amp;';
            if (m === '<') return '&lt;';
            if (m === '>') return '&gt;';
            return m;
        });
    }
});
</script>

<?php include 'layout_footer.php'; ?>