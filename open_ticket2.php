<?php
session_start();
include 'db.php';

// ============================================
// EMAIL FUNCTION - Enhanced with debugging
// ============================================
function sendEmailDirect($recipient, $subject, $htmlBody) {
    // Validate email
    if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
        error_log("❌ Invalid email address: $recipient");
        return false;
    }
    
    // Get server information
    $serverName = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost';
    $fromEmail = "noreply@$serverName";
    
    // Email headers
    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: $fromEmail\r\n";
    $headers .= "Reply-To: $fromEmail\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion() . "\r\n";
    $headers .= "X-Priority: 3\r\n";
    
    // Try to send email
    $result = @mail($recipient, $subject, $htmlBody, $headers);
    
    if ($result) {
        error_log("✅ Email sent successfully to: $recipient");
    } else {
        error_log("❌ Failed to send email to: $recipient");
        $error = error_get_last();
        if ($error) {
            error_log("Error details: " . print_r($error, true));
        }
    }
    
    return $result;
}
// ============================================

// Make sure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$username = $_SESSION['username'];
$user_id  = $_SESSION['user_id'];
$locationId = (int)($_SESSION['location_id'] ?? 0);
if ($locationId <= 0) {
    header("Location: login.php");
    exit;
}

// Get user email once and cache in session
if (!isset($_SESSION['user_email_' . $user_id])) {
    $ue = $conn->prepare("SELECT email FROM login_crd WHERE id = ?");
    $ue->bind_param('i', $user_id);
    $ue->execute();
    $ue->bind_result($user_email);
    $ue->fetch();
    $ue->close();
    $_SESSION['user_email_' . $user_id] = $user_email;
}
$user_email = $_SESSION['user_email_' . $user_id];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $start_time = microtime(true);
    
    $name       = $_POST['name'] ?? '';
    $email      = $_POST['email'] ?? '';
    $deptid     = (int)($_POST['deptid'] ?? 0);
    $priority   = $_POST['urgency'] ?? 'Medium';
    $ticket_type = $_POST['ticket_type'] ?? 'Incident';
    $subdeptId  = (int)($_POST['subdept'] ?? 0);
    $subject    = $_POST['subject'] ?? '';
    $message    = $_POST['message'] ?? '';

    // Validate required fields
    if (empty($subject) || empty($message) || empty($deptid)) {
        header("Location: open_ticket.php?error=1&msg=" . urlencode("Subject, message, and department are required"));
        exit;
    }

    // Handle file upload (optimized) - Increased to 10MB
    $attachment = null;
    if (!empty($_FILES['attachments']['name'][0])) {
        include_once 'upload_helper.php';
        $file = [
            'name' => $_FILES['attachments']['name'][0],
            'type' => $_FILES['attachments']['type'][0],
            'tmp_name' => $_FILES['attachments']['tmp_name'][0],
            'error' => $_FILES['attachments']['error'][0],
            'size' => $_FILES['attachments']['size'][0]
        ];
        
        $uploadResult = processFileUpload($file, "uploads/", 10485760);
        if ($uploadResult['success']) {
            $attachment = $uploadResult['filename'];
        } else {
            header("Location: open_ticket.php?error=1&msg=" . urlencode($uploadResult['error']));
            exit;
        }
    }

    // Get department and sub-department names in ONE query
    $deptName = '';
    $subDeptName = null;
    
    if ($subdeptId > 0) {
        $stmt = $conn->prepare("
            SELECT d.DepartmentName, sd.SubDepartmentName 
            FROM departments d
            LEFT JOIN sub_departments sd ON sd.SubDepartmentId = ? AND sd.location_id = ?
            WHERE d.DepartmentId = ? AND d.location_id = ?
            LIMIT 1
        ");
        $stmt->bind_param("iiii", $subdeptId, $locationId, $deptid, $locationId);
        $stmt->execute();
        $stmt->bind_result($deptName, $subDeptName);
        $stmt->fetch();
        $stmt->close();
    } else {
        $stmt = $conn->prepare("SELECT DepartmentName FROM departments WHERE DepartmentId = ? AND location_id = ? LIMIT 1");
        $stmt->bind_param("ii", $deptid, $locationId);
        $stmt->execute();
        $stmt->bind_result($deptName);
        $stmt->fetch();
        $stmt->close();
    }

    // Insert ticket with all data in ONE query
    $stmt = $conn->prepare("INSERT INTO tickets 
        (user_id, location_id, name, email, department, sub_department, subject, description, priority, ticket_type, attachment, created_at) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    $stmt->bind_param("iisssssssss", $user_id, $locationId, $name, $email, $deptName, $subDeptName, $subject, $message, $priority, $ticket_type, $attachment);
    
    if (!$stmt->execute()) {
        error_log("Ticket insert failed: " . $stmt->error);
        header("Location: open_ticket.php?error=1&msg=" . urlencode("Database error: " . $stmt->error));
        exit;
    }
    
    $ticket_id = $stmt->insert_id;
    $stmt->close();

    // Insert reply in ONE query
    $stmt2 = $conn->prepare("INSERT INTO ticket_replies (ticket_id, location_id, message, replied_by, created_at) VALUES (?, ?, ?, ?, NOW())");
    $stmt2->bind_param("iiss", $ticket_id, $locationId, $message, $username);
    $stmt2->execute();
    $stmt2->close();

    // ============================================
    // GET STAFF EMAILS - IMPORTANT PART
    // ============================================
    $staffEmails = [];
    $staffNames = [];
    
    error_log("=== DEBUG: Looking for staff emails ===");
    error_log("Department ID: $deptid, Sub-Department ID: $subdeptId");
    error_log("Location ID: $locationId");
    
    if ($subdeptId > 0) {
        // Get staff for sub-department
        $staffQ = $conn->prepare("
            SELECT DISTINCT u.email, u.username 
            FROM login_crd u 
            JOIN user_subdepartments us ON u.id = us.user_id 
            WHERE us.subdept_id = ? AND u.role IN ('staff', 'admin') AND u.location_id = ?
        ");
        $staffQ->bind_param("ii", $subdeptId, $locationId);
        error_log("Querying staff for sub-department ID: $subdeptId");
    } else {
        // Get staff for main department
        $staffQ = $conn->prepare("
            SELECT email, username 
            FROM login_crd 
            WHERE department_id = ? AND role IN ('staff', 'admin') AND location_id = ?
        ");
        $staffQ->bind_param("ii", $deptid, $locationId);
        error_log("Querying staff for department ID: $deptid");
    }
    
    $staffQ->execute();
    $staffResult = $staffQ->get_result();
    
    error_log("Number of staff found: " . $staffResult->num_rows);
    
    while ($row = $staffResult->fetch_assoc()) {
        if (!empty($row['email'])) {
            $staffEmails[] = $row['email'];
            $staffNames[] = $row['username'];
            error_log("Found staff: " . $row['username'] . " - " . $row['email']);
        }
    }
    $staffQ->close();
    
    // If no staff found, try to get admin emails as fallback
    if (empty($staffEmails)) {
        error_log("No staff found, fetching admin emails as fallback...");
        $adminQ = $conn->prepare("
            SELECT email, username 
            FROM login_crd 
            WHERE role = 'admin' AND location_id = ?
        ");
        $adminQ->bind_param("i", $locationId);
        $adminQ->execute();
        $adminResult = $adminQ->get_result();
        while ($row = $adminResult->fetch_assoc()) {
            if (!empty($row['email'])) {
                $staffEmails[] = $row['email'];
                $staffNames[] = $row['username'];
                error_log("Found admin: " . $row['username'] . " - " . $row['email']);
            }
        }
        $adminQ->close();
    }
    
    error_log("Total staff emails collected: " . count($staffEmails));
    error_log("Staff emails: " . print_r($staffEmails, true));
    
    // Create notifications for staff
    if (!empty($staffEmails)) {
        // Get staff IDs for notifications
        if ($subdeptId > 0) {
            $staffIdQ = $conn->prepare("
                SELECT DISTINCT u.id 
                FROM login_crd u 
                JOIN user_subdepartments us ON u.id = us.user_id 
                WHERE us.subdept_id = ? AND u.role IN ('staff', 'admin') AND u.location_id = ?
            ");
            $staffIdQ->bind_param("ii", $subdeptId, $locationId);
        } else {
            $staffIdQ = $conn->prepare("
                SELECT id 
                FROM login_crd 
                WHERE department_id = ? AND role IN ('staff', 'admin') AND location_id = ?
            ");
            $staffIdQ->bind_param("ii", $deptid, $locationId);
        }
        
        $staffIdQ->execute();
        $staffIdResult = $staffIdQ->get_result();
        $staffIds = [];
        while ($row = $staffIdResult->fetch_assoc()) {
            $staffIds[] = $row['id'];
        }
        $staffIdQ->close();
        
        // Bulk insert notifications
        if (!empty($staffIds)) {
            $notifMsg = "New ticket #" . $ticket_id . " opened by " . $username . " in " . $deptName;
            $link = "view_ticket.php?id=" . $ticket_id;
            $values = [];
            $params = [];
            $types = "";
            foreach ($staffIds as $sid) {
                $values[] = "(?, ?, ?, ?, NOW())";
                $params[] = $sid;
                $params[] = $locationId;
                $params[] = $notifMsg;
                $params[] = $link;
                $types .= "iiss";
            }
            $sql = "INSERT INTO notifications (user_id, location_id, message, link, created_at) VALUES " . implode(',', $values);
            $bulkStmt = $conn->prepare($sql);
            $bulkStmt->bind_param($types, ...$params);
            $bulkStmt->execute();
            $bulkStmt->close();
        }
    }

    // Notify creator
    $creatorMsg = "Your ticket #" . $ticket_id . " has been created successfully.";
    $creatorLink = "view_ticket.php?id=" . $ticket_id;
    $notifCreator = $conn->prepare("INSERT INTO notifications (user_id, location_id, message, link, created_at) VALUES (?, ?, ?, ?, NOW())");
    $notifCreator->bind_param("iiss", $user_id, $locationId, $creatorMsg, $creatorLink);
    $notifCreator->execute();
    $notifCreator->close();

    // ============================================
    // SEND EMAILS - WITH DEBUGGING
    // ============================================
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $base = $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
    $ticketLink = rtrim($base, '/') . '/view_ticket.php?id=' . $ticket_id;
    
    $emailSubject = "🔔 NEW TICKET #$ticket_id: $subject";
    
    // Email body for staff - Professional format
    $staffEmailBody = "
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset='UTF-8'>
        <title>New Ticket #$ticket_id</title>
        <style>
            body { font-family: 'Segoe UI', Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; border-radius: 10px 10px 0 0; }
            .content { padding: 20px; background: #f8f9fa; border: 1px solid #e0e0e0; }
            .info-box { background: white; padding: 15px; margin: 10px 0; border-radius: 8px; border-left: 4px solid #667eea; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
            .info-box strong { color: #667eea; }
            .button { display: inline-block; padding: 12px 24px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; text-decoration: none; border-radius: 6px; margin-top: 15px; }
            .footer { margin-top: 20px; padding: 15px; font-size: 11px; color: #999; text-align: center; background: #f0f0f0; border-radius: 0 0 10px 10px; }
            .urgent { background: #fee; border-left-color: #dc3545; }
            .high-priority { color: #dc3545; font-weight: bold; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>🔔 New Ticket Opened</h2>
                <p>Attention Required</p>
            </div>
            <div class='content'>
                <p>Dear <strong>" . htmlspecialchars($deptName) . " Support Team</strong>,</p>
                <p>A new ticket has been opened and requires your immediate attention.</p>
                
                <div class='info-box'>
                    <p><strong>📌 Ticket ID:</strong> #$ticket_id</p>
                    <p><strong>👤 Opened By:</strong> " . htmlspecialchars($username) . " (" . htmlspecialchars($email) . ")</p>
                    <p><strong>🏢 Department:</strong> " . htmlspecialchars($deptName) . "</p>
                    <p><strong>📝 Subject:</strong> " . htmlspecialchars($subject) . "</p>
                    <p><strong>⚡ Priority:</strong> <span class='" . ($priority == 'High' ? 'high-priority' : '') . "'>" . htmlspecialchars($priority) . "</span></p>
                    <p><strong>🏷️ Type:</strong> " . htmlspecialchars($ticket_type) . "</p>
                    <p><strong>📅 Created:</strong> " . date('Y-m-d H:i:s') . "</p>
                </div>
                
                <div class='info-box'>
                    <p><strong>💬 Message from " . htmlspecialchars($username) . ":</strong></p>
                    <p style='background: #f5f5f5; padding: 12px; border-radius: 6px;'>" . nl2br(htmlspecialchars($message)) . "</p>
                </div>
                
                <div style='text-align: center;'>
                    <a href='$ticketLink' class='button'>📋 View & Respond to Ticket</a>
                </div>
                
                <p style='margin-top: 20px; font-size: 13px;'><strong>Please respond to this ticket at your earliest convenience.</strong></p>
            </div>
            <div class='footer'>
                <p>This is an automated notification from the Ticket Support System.<br>
                Please do not reply to this email. Click the button above to respond.</p>
                <p>&copy; " . date('Y') . " Support System</p>
            </div>
        </div>
    </body>
    </html>";
    
    // SEND EMAILS TO ALL STAFF
    $emailSent = false;
    error_log("=== SENDING EMAILS TO STAFF ===");
    error_log("Number of staff to notify: " . count($staffEmails));
    
    if (!empty($staffEmails)) {
        foreach ($staffEmails as $staffEmail) {
            error_log("Attempting to send email to: $staffEmail");
            if (sendEmailDirect($staffEmail, $emailSubject, $staffEmailBody)) {
                $emailSent = true;
                error_log("✅ Email sent to: $staffEmail");
            } else {
                error_log("❌ Failed to send to: $staffEmail");
            }
        }
        error_log("Total staff emails sent: " . count($staffEmails));
    } else {
        error_log("⚠️ WARNING: No staff emails found! Check department assignments.");
        // Send to admin as fallback
        $adminEmail = "admin@" . $_SERVER['HTTP_HOST'];
        error_log("Sending fallback email to admin: $adminEmail");
        sendEmailDirect($adminEmail, "⚠️ NO STAFF FOUND - " . $emailSubject, $staffEmailBody . "<p><strong>Note:</strong> No staff members were found for department ID: $deptid. Please check department assignments.</p>");
    }
    
    // Send confirmation email to ticket creator
    $creatorEmailBody = "
    <!DOCTYPE html>
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #28a745; color: white; padding: 15px; border-radius: 10px 10px 0 0; }
            .content { padding: 20px; background: #f8f9fa; }
            .info-box { background: white; padding: 15px; border-radius: 8px; border-left: 4px solid #28a745; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>✅ Ticket Created Successfully</h2>
            </div>
            <div class='content'>
                <p>Dear " . htmlspecialchars($username) . ",</p>
                <p>Your ticket has been created successfully. Our support team has been notified and will respond shortly.</p>
                
                <div class='info-box'>
                    <p><strong>🎫 Ticket Number:</strong> #$ticket_id</p>
                    <p><strong>📝 Subject:</strong> " . htmlspecialchars($subject) . "</p>
                    <p><strong>⚡ Priority:</strong> " . htmlspecialchars($priority) . "</p>
                    <p><strong>🏢 Department:</strong> " . htmlspecialchars($deptName) . "</p>
                </div>
                
                <div style='text-align: center; margin: 20px 0;'>
                    <a href='$ticketLink' style='display: inline-block; padding: 12px 24px; background: #28a745; color: white; text-decoration: none; border-radius: 6px;'>📋 View Your Ticket</a>
                </div>
                
                <p>You can track the status of your ticket by clicking the link above.</p>
                <p>Thank you for using our support system.</p>
            </div>
        </div>
    </body>
    </html>";
    
    error_log("Sending confirmation email to creator: $email");
    sendEmailDirect($email, "✅ Ticket #$ticket_id Created Successfully", $creatorEmailBody);
    
    $end_time = microtime(true);
    error_log("Ticket #$ticket_id created in " . round(($end_time - $start_time) * 1000) . "ms");
    
    // Add debug info to success message
    $debugInfo = "&emails_sent=" . count($staffEmails);
    header("Location: open_ticket.php?success=1&ticket_id=$ticket_id$debugInfo");
    exit;
}

// Fetch all departments for dropdown
$deptStmt = $conn->prepare("SELECT DepartmentId, DepartmentName FROM departments WHERE location_id = ? ORDER BY DepartmentName ASC");
$deptStmt->bind_param('i', $locationId);
$deptStmt->execute();
$deptResult = $deptStmt->get_result();

$pageTitle = 'Open Ticket';
$activeMenu = 'open_ticket';
include 'layout.php';
?>

<!-- Your HTML form remains the same as before -->
<div class="o-card">
    <h2 class="mb-3">Open Ticket</h2>

    <?php if (isset($_GET['success']) && $_GET['success'] == 1): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <strong>Success!</strong> Ticket created successfully! (Ticket ID: <?= htmlspecialchars($_GET['ticket_id']) ?>)
            <br>Email notifications sent to <?= isset($_GET['emails_sent']) ? intval($_GET['emails_sent']) : 0 ?> department staff members.
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <div class="modal fade" id="ticketSuccessModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Ticket Created</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p>Your ticket has been created successfully.</p>
                        <p><strong>Ticket Number:</strong> <span id="createdTicketId"><?= htmlspecialchars($_GET['ticket_id']) ?></span></p>
                        <p>Email notifications have been sent to the concerned department.</p>
                    </div>
                    <div class="modal-footer">
                        <a href="view_ticket.php?id=<?= htmlspecialchars($_GET['ticket_id']) ?>" class="btn btn-primary">View Ticket</a>
                        <a href="my_tickets.php" class="btn btn-secondary">My Tickets</a>
                        <button type="button" class="btn btn-outline-secondary" id="copyTicketIdBtn">Copy Number</button>
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            var modalEl = document.getElementById('ticketSuccessModal');
            if (modalEl && typeof bootstrap !== 'undefined') {
                var m = new bootstrap.Modal(modalEl);
                m.show();
            }
            var copyBtn = document.getElementById('copyTicketIdBtn');
            if (copyBtn) {
                copyBtn.addEventListener('click', function() {
                    var idEl = document.getElementById('createdTicketId');
                    if (!idEl) return;
                    var text = idEl.textContent;
                    navigator.clipboard && navigator.clipboard.writeText(text).then(function(){
                        copyBtn.textContent = 'Copied';
                        setTimeout(function(){ copyBtn.textContent = 'Copy Number'; }, 1500);
                    });
                });
            }
        });
        </script>
    <?php elseif (isset($_GET['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <strong>Error!</strong> <?= isset($_GET['msg']) ? htmlspecialchars($_GET['msg']) : 'Error creating ticket. Please try again.' ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <form method="post" action="" enctype="multipart/form-data" id="openTicketForm">
        <div class="mb-3">
            <div class="section-title">Ticket Information</div>
            <div class="row">
                <div class="form-group col-md-6">
                    <label for="inputName">Name</label>
                    <input type="text" name="name" id="inputName" class="form-control o-input" value="<?= htmlspecialchars($username) ?>" readonly>
                </div>
                <div class="form-group col-md-6">
                    <label for="inputEmail">Email Address</label>
                    <input type="email" name="email" id="inputEmail" class="form-control o-input" value="<?= htmlspecialchars($user_email) ?>" required <?= !empty($user_email) ? 'readonly' : '' ?>>
                </div>
            </div>
            <div class="row mt-2">
                <div class="form-group col-md-6">
                    <label for="inputDepartment">Department</label>
                    <select name="deptid" id="inputDepartment" class="form-control o-select" required>
                        <option value="">-- Select Department --</option>
                        <?php
                        if ($deptResult && $deptResult->num_rows > 0) {
                            while ($row = $deptResult->fetch_assoc()) {
                                $deptId = $row['DepartmentId'];
                                $deptName = $row['DepartmentName'];
                                $selected = ($deptId == ($_GET['dept_id'] ?? '')) ? "selected" : "";
                                echo "<option value=\"" . htmlspecialchars($deptId) . "\" $selected>" . htmlspecialchars($deptName) . "</option>";
                            }
                        }
                        ?>
                    </select>
                </div>
                <div class="form-group col-md-6">
                    <label for="inputSubDepartment">Sub-Department</label>
                    <select name="subdept" id="inputSubDepartment" class="form-control o-select">
                        <option value="">-- Select Sub-Department --</option>
                    </select>
                    <small class="text-muted">Optional, based on the selected department</small>
                </div>
                <div class="form-group col-md-6">
                    <label for="inputPriority">Priority</label>
                    <select name="urgency" id="inputPriority" class="form-control o-select">
                        <option value="High">High</option>
                        <option value="Medium" selected>Medium</option>
                        <option value="Low">Low</option>
                    </select>
                </div>
                <div class="form-group col-md-6">
                    <label for="inputTicketType">Ticket Type</label>
                    <select name="ticket_type" id="inputTicketType" class="form-control o-select">
                        <option value="Incident">Incident</option>
                        <option value="Request">Request</option>
                        <option value="Problem">Problem</option>
                    </select>
                </div>
            </div>
        </div>

        <div class="mb-3">
            <div class="section-title">Message</div>
            <div class="form-group">
                <label for="inputSubject">Subject</label>
                <input type="text" name="subject" id="inputSubject" class="form-control o-input" required>
            </div>
            <div class="form-group mt-2">
                <label for="inputMessage">Message</label>
                <textarea name="message" id="inputMessage" rows="8" class="form-control o-textarea" required></textarea>
            </div>
        </div>

        <div class="mb-3">
            <div class="section-title">Attachments</div>
            <div class="row">
                <div class="col-md-9">
                    <input type="file" name="attachments[]" class="form-control o-input">
                </div>
                <div class="col-md-3">
                    <button type="button" class="btn btn-secondary btn-block" onclick="addAttachment()">Add More</button>
                </div>
            </div>
            <p>Allowed: .jpg, .gif, .jpeg, .png, .txt, .pdf (Max size: 10MB)</p>
            <div id="fileUploadsContainer"></div>
        </div>

        <div class="form-actions">
            <input type="submit" value="Submit" class="btn btn-primary" id="openTicketSubmitBtn">
            <a href="tickets.php" class="btn btn-secondary">Cancel</a>
        </div>
    </form>
</div>

<script>
function addAttachment() {
    let container = document.getElementById("fileUploadsContainer");
    let input = document.createElement("input");
    input.type = "file";
    input.name = "attachments[]";
    input.className = "form-control mt-2";
    container.appendChild(input);
}

// Load sub-departments when department changes
document.getElementById('inputDepartment').addEventListener('change', async function() {
    const deptId = this.value;
    const subSelect = document.getElementById('inputSubDepartment');
    subSelect.innerHTML = '<option value="">-- Select Sub-Department --</option>';
    if (!deptId) return;
    try {
        const res = await fetch('subdepartments_api.php?dept_id=' + encodeURIComponent(deptId) + '&t=' + Date.now());
        if (!res.ok) return;
        const data = await res.json();
        data.forEach(function(item){
            const opt = document.createElement('option');
            opt.value = item.SubDepartmentId;
            opt.textContent = item.SubDepartmentName;
            subSelect.appendChild(opt);
        });
    } catch(e) { console.error(e); }
});

// Disable double submission
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('openTicketForm');
    var submitBtn = document.getElementById('openTicketSubmitBtn');
    var submitted = false;
    
    if (form && submitBtn) {
        form.addEventListener('submit', function(e) {
            if (submitted) {
                e.preventDefault();
                return false;
            }
            submitted = true;
            submitBtn.disabled = true;
            submitBtn.value = 'Submitting...';
            
            setTimeout(function() {
                if (submitted) {
                    submitBtn.disabled = false;
                    submitBtn.value = 'Submit';
                    submitted = false;
                }
            }, 30000);
        });
    }
});
</script>

<?php include 'layout_footer.php'; ?>