<?php
session_start();
include 'db.php';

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
$user_email = '';
if (!isset($_SESSION['schema_login_email_checked'])) {
    $colEmail = $conn->query("SHOW COLUMNS FROM login_crd LIKE 'email'");
    $_SESSION['schema_login_email_checked'] = ($colEmail && $colEmail->num_rows > 0) ? 1 : 0;
}
if (!empty($_SESSION['schema_login_email_checked'])) {
    $ue = $conn->prepare("SELECT email FROM login_crd WHERE id = ?");
    $ue->bind_param('i', $user_id);
    $ue->execute();
    $ue->bind_result($user_email);
    $ue->fetch();
    $ue->close();
}

// Get selected department ID from URL (if any)
$selectedDeptId = $_GET['dept_id'] ?? '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name       = $_POST['name'] ?? '';
    $email      = $_POST['email'] ?? '';
    $deptid     = $_POST['deptid'] ?? '';
    $priority   = $_POST['urgency'] ?? 'Medium';
    $ticket_type = $_POST['ticket_type'] ?? 'Incident';
    $subdeptId  = $_POST['subdept'] ?? '';
    $subject    = $_POST['subject'] ?? '';
    $message    = $_POST['message'] ?? '';

    // Handle file upload (optional) - Increased to 10MB (10485760 bytes)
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
        
        // Pass 10MB (10485760 bytes) as max size
        $uploadResult = processFileUpload($file, "uploads/", 10485760);
        if ($uploadResult['success']) {
            $attachment = $uploadResult['filename'];
        } else {
            $errorMsg = urlencode($uploadResult['error']);
            header("Location: open_ticket.php?error=1&msg=$errorMsg");
            exit;
        }
    }

    if (!isset($_SESSION['schema_tickets_checked'])) {
        $colCheck = $conn->query("SHOW COLUMNS FROM tickets LIKE 'sub_department'");
        if ($colCheck && $colCheck->num_rows === 0) {
            $conn->query("ALTER TABLE tickets ADD COLUMN sub_department VARCHAR(255) NULL AFTER department");
        }

        $colCheckType = $conn->query("SHOW COLUMNS FROM tickets LIKE 'ticket_type'");
        if ($colCheckType && $colCheckType->num_rows === 0) {
            $conn->query("ALTER TABLE tickets ADD COLUMN ticket_type VARCHAR(50) DEFAULT 'Incident' AFTER priority");
        }

        $_SESSION['schema_tickets_checked'] = 1;
    }

    if (!empty($subject) && !empty($message) && !empty($deptid)) {
        // ✅ Get department name instead of ID
        $deptName = '';
        $deptStmt = $conn->prepare("SELECT DepartmentName FROM departments WHERE DepartmentId = ? AND location_id = ?");
        $deptStmt->bind_param("ii", $deptid, $locationId);
        $deptStmt->execute();
        $deptStmt->bind_result($deptName);
        $deptStmt->fetch();
        $deptStmt->close();

        // Get sub-department name (optional)
        $subDeptName = null;
        if (!empty($subdeptId)) {
            $sdStmt = $conn->prepare("SELECT SubDepartmentName FROM sub_departments WHERE SubDepartmentId = ? AND location_id = ?");
            $sdStmt->bind_param("ii", $subdeptId, $locationId);
            $sdStmt->execute();
            $sdStmt->bind_result($subDeptName);
            $sdStmt->fetch();
            $sdStmt->close();
        }

        // Insert ticket with department and sub-department name
        $stmt = $conn->prepare("INSERT INTO tickets 
            (user_id, location_id, name, email, department, sub_department, subject, description, priority, ticket_type, attachment) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("iisssssssss", $user_id, $locationId, $name, $email, $deptName, $subDeptName, $subject, $message, $priority, $ticket_type, $attachment);

        if ($stmt->execute()) {
            $ticket_id = $stmt->insert_id;

            // First message also goes into ticket_replies
            $stmt2 = $conn->prepare("INSERT INTO ticket_replies (ticket_id, location_id, message, replied_by) VALUES (?, ?, ?, ?)");
            $stmt2->bind_param("iiss", $ticket_id, $locationId, $message, $username);
            $stmt2->execute();

            // Notify department or sub-department staff
            $staffIds = [];
            if (!empty($subdeptId)) {
                // If sub-department is selected, notify ONLY users in that sub-department
                $notifyQ = $conn->prepare("
                    SELECT u.id 
                    FROM login_crd u 
                    JOIN user_subdepartments us ON u.id = us.user_id 
                    WHERE us.subdept_id = ? AND u.role = 'staff' AND u.location_id = ? AND us.location_id = ?
                ");
                $notifyQ->bind_param("iii", $subdeptId, $locationId, $locationId);
            } else {
                // If no sub-department, notify ALL staff in the department
                $notifyQ = $conn->prepare("SELECT id FROM login_crd WHERE department_id = ? AND role = 'staff' AND location_id = ?");
                $notifyQ->bind_param("ii", $deptid, $locationId);
            }
            
            $notifyQ->execute();
            $notifyQ->bind_result($staff_id);
            while ($notifyQ->fetch()) {
                $staffIds[] = $staff_id;
            }
            $notifyQ->close();
            
            $notifMsg = "Your Department received a new ticket from " . $username;
            if (!empty($staffIds)) {
                $notif = $conn->prepare("INSERT INTO notifications (user_id, location_id, message, link) VALUES (?, ?, ?, ?)");
                $link = "view_ticket.php?id=" . $ticket_id;
                foreach ($staffIds as $sid) {
                    $notif->bind_param("iiss", $sid, $locationId, $notifMsg, $link);
                    $notif->execute();
                }
                $notif->close();
            }

            // Notify Creator
            $creatorMsg = "Your ticket #" . $ticket_id . " has been created successfully.";
            $creatorLink = "view_ticket.php?id=" . $ticket_id;
            $notifCreator = $conn->prepare("INSERT INTO notifications (user_id, location_id, message, link) VALUES (?, ?, ?, ?)");
            $notifCreator->bind_param("iiss", $user_id, $locationId, $creatorMsg, $creatorLink);
            $notifCreator->execute();
            $notifCreator->close();

            // ============================================
            // PREPARE EMAIL - WITH WORKING BUTTON STYLE
            // ============================================
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $base = $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
            $ticketLink = rtrim($base, '/') . '/view_ticket.php?id=' . $ticket_id;
            
            // Prepare email subject
            $subjectLine = "New Ticket #$ticket_id: $subject";
            
            // Enhanced HTML email body with opened by information and working button
            $htmlBody = "<h3> New Ticket Created</h3>";
            $htmlBody .= "<p><strong> Opened By:</strong> " . htmlspecialchars($username) . " (" . htmlspecialchars($email) . ")</p>";
            $htmlBody .= "<p><strong> Ticket #:</strong> $ticket_id</p>";
            $htmlBody .= "<p><strong>Department:</strong> " . htmlspecialchars($deptName) . "</p>";
            if (!empty($subDeptName)) {
                $htmlBody .= "<p><strong>📂 Sub-Department:</strong> " . htmlspecialchars($subDeptName) . "</p>";
            }
            $htmlBody .= "<p><strong> Subject:</strong> " . htmlspecialchars($subject) . "</p>";
            $htmlBody .= "<p><strong> Priority:</strong> " . htmlspecialchars($priority) . "</p>";
            $htmlBody .= "<p><strong> Type:</strong> " . htmlspecialchars($ticket_type) . "</p>";
            $htmlBody .= "<p><strong>Message from " . htmlspecialchars($username) . ":</strong></p>";
            $htmlBody .= "<p>" . nl2br(htmlspecialchars($message)) . "</p>";
            // Working button style - exactly like your original working version
            $htmlBody .= '<p><a href="' . htmlspecialchars($ticketLink) . '" style="display:inline-block;padding:10px 16px;background:#0d6efd;color:#fff;text-decoration:none;border-radius:6px;">View Ticket</a></p>';
            
            $textBody = " NEW TICKET #$ticket_id\n";
            $textBody .= "==================\n\n";
            $textBody .= " Opened By: " . $username . " (" . $email . ")\n";
            $textBody .= " Department: " . $deptName . "\n";
            if (!empty($subDeptName)) $textBody .= "📂 Sub-Department: " . $subDeptName . "\n";
            $textBody .= " Subject: " . $subject . "\n";
            $textBody .= " Priority: " . $priority . "\n";
            $textBody .= " Type: " . $ticket_type . "\n\n";
            $textBody .= " Message:\n" . $message . "\n\n";
            $textBody .= " View Ticket: " . $ticketLink;
            
            // Collect recipients
            $recipients = [];
            if (!empty($email)) { 
                $recipients[] = $email; 
            }
            
            // Get department staff emails
            if (!empty($subdeptId)) {
                // Email sub-department users
                $emailStmt = $conn->prepare("
                    SELECT u.email 
                    FROM login_crd u 
                    JOIN user_subdepartments us ON u.id = us.user_id 
                    WHERE us.subdept_id = ? AND u.email IS NOT NULL AND u.email != '' AND u.location_id = ? AND us.location_id = ?
                ");
                $emailStmt->bind_param("iii", $subdeptId, $locationId, $locationId);
            } else {
                // Email all department users
                $emailStmt = $conn->prepare("SELECT email FROM login_crd WHERE department_id = ? AND email IS NOT NULL AND email != '' AND location_id = ?");
                $emailStmt->bind_param("ii", $deptid, $locationId);
            }

            $emailStmt->execute();
            $emailResult = $emailStmt->get_result();
            while ($row = $emailResult->fetch_assoc()) {
                if (!empty($row['email'])) {
                    $recipients[] = $row['email'];
                }
            }
            $emailStmt->close();
            
            // Also get admin emails as fallback
            $adminStmt = $conn->prepare("SELECT email FROM login_crd WHERE role = 'admin' AND email IS NOT NULL AND email != '' AND location_id = ?");
            $adminStmt->bind_param("i", $locationId);
            $adminStmt->execute();
            $adminResult = $adminStmt->get_result();
            while ($row = $adminResult->fetch_assoc()) {
                if (!empty($row['email'])) {
                    $recipients[] = $row['email'];
                }
            }
            $adminStmt->close();
            
            // Remove duplicates and empty values
            $recipients = array_values(array_unique(array_filter($recipients)));
            
            // SEND EMAILS
            if (!empty($recipients)) { 
                error_log("Sending email to " . count($recipients) . " recipients for ticket #$ticket_id");
                // Use app_mail function (which should exist from your db.php or other included file)
                if (function_exists('app_mail')) {
                    app_mail($recipients, $subjectLine, $htmlBody, $textBody);
                    error_log("Email sent using app_mail() function");
                } else {
                    // Fallback to direct mail() function if app_mail doesn't exist
                    error_log("app_mail() function not found, using fallback mail()");
                    foreach ($recipients as $recipient) {
                        $headers = "MIME-Version: 1.0\r\n";
                        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
                        $headers .= "From: noreply@" . $_SERVER['HTTP_HOST'] . "\r\n";
                        @mail($recipient, $subjectLine, $htmlBody, $headers);
                    }
                }
            } else {
                error_log("WARNING: No recipients found for ticket #$ticket_id");
            }

            header("Location: open_ticket.php?success=1&ticket_id=$ticket_id");
            exit;
        } else {
            error_log("Ticket insert failed: " . $stmt->error);
            header("Location: open_ticket.php?error=1&msg=" . urlencode("Database error: " . $stmt->error));
            exit;
        }
    } else {
        header("Location: open_ticket.php?error=1&msg=" . urlencode("Please fill all required fields"));
        exit;
    }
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

<div class="o-card">
    <h2 class="mb-3">Open Ticket</h2>

    <?php if (isset($_GET['success']) && $_GET['success'] == 1): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <strong>✅ Success!</strong> Ticket created successfully! (Ticket ID: <?= htmlspecialchars($_GET['ticket_id']) ?>)
            <br>Email notifications have been sent to the concerned department.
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
            <strong>❌ Error!</strong> <?= isset($_GET['msg']) ? htmlspecialchars($_GET['msg']) : 'Error creating ticket. Please try again.' ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <style>
        .o-page-loader {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            z-index: 2200;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .o-page-loader.is-visible { display: flex; }
        .o-page-loader .o-page-loader-card {
            background: rgba(255,255,255,0.95);
            border: 1px solid rgba(0,0,0,0.08);
            border-radius: 14px;
            padding: 18px 18px;
            max-width: 420px;
            width: 100%;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        }
        .o-page-loader .o-page-loader-title { font-weight: 800; margin: 10px 0 4px; }
        .o-page-loader .o-page-loader-sub { color: #4b5563; font-size: 13px; margin: 0; }
    </style>

    <div id="oPageLoader" class="o-page-loader" aria-hidden="true">
        <div class="o-page-loader-card" role="status" aria-live="polite">
            <div class="spinner-border text-primary" role="status" aria-hidden="true"></div>
            <div class="o-page-loader-title">Submitting ticket…</div>
            <p class="o-page-loader-sub">Please wait. Do not refresh the page.</p>
        </div>
    </div>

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
                                $selected = ($deptId == $selectedDeptId) ? "selected" : "";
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
        const res = await fetch('subdepartments_api.php?dept_id=' + encodeURIComponent(deptId));
        if (!res.ok) return;
        const data = await res.json();
        data.forEach(function(item){
            const opt = document.createElement('option');
            opt.value = item.SubDepartmentId;
            opt.textContent = item.SubDepartmentName;
            subSelect.appendChild(opt);
        });
    } catch(e) { /* ignore */ }
});

document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('openTicketForm');
    if (!form) return;
    var submitBtn = document.getElementById('openTicketSubmitBtn') || form.querySelector('button[type="submit"], input[type="submit"]');
    var loader = document.getElementById('oPageLoader');
    var submitting = false;

    function showLoader() {
        if (!loader) return;
        loader.classList.add('is-visible');
        loader.setAttribute('aria-hidden', 'false');
    }

    function setSubmitDisabled(disabled) {
        if (!submitBtn) return;
        submitBtn.disabled = !!disabled;
        submitBtn.setAttribute('aria-disabled', disabled ? 'true' : 'false');
        if (submitBtn.tagName === 'INPUT') {
            if (disabled) submitBtn.dataset.originalValue = submitBtn.value;
            submitBtn.value = disabled ? 'Submitting…' : (submitBtn.dataset.originalValue || 'Submit');
        } else {
            if (disabled) submitBtn.dataset.originalText = submitBtn.textContent;
            submitBtn.textContent = disabled ? 'Submitting…' : (submitBtn.dataset.originalText || 'Submit');
        }
    }

    form.addEventListener('submit', function (e) {
        if (submitting) {
            e.preventDefault();
            return;
        }
        submitting = true;
        setSubmitDisabled(true);
        requestAnimationFrame(showLoader);
    });

    window.addEventListener('pageshow', function (ev) {
        if (ev && ev.persisted) {
            submitting = false;
            setSubmitDisabled(false);
            if (loader) {
                loader.classList.remove('is-visible');
                loader.setAttribute('aria-hidden', 'true');
            }
        }
    });
});
</script>

<?php include 'layout_footer.php'; ?>