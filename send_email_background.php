<?php
// send_email_background.php - Runs asynchronously
ignore_user_abort(true);
set_time_limit(30);

// Get the email data
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data && isset($_POST['data'])) {
    $data = json_decode($_POST['data'], true);
}

if ($data && !empty($data['recipients'])) {
    include 'db.php';
    
    // Send email with timeout
    if (function_exists('app_mail')) {
        app_mail($data['recipients'], $data['subject'], $data['html'], $data['text']);
    }
    
    // Log for debugging
    error_log("Background email sent to " . count($data['recipients']) . " recipients: " . $data['subject']);
}
?>