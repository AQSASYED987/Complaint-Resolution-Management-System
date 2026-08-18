<?php
// send_email_async.php - Runs in background
ignore_user_abort(true);
set_time_limit(0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['data'])) {
    $data = json_decode(base64_decode($_POST['data']), true);
    
    if ($data && !empty($data['recipients'])) {
        // Include your mail function
        include 'db.php';
        
        // Send email with very short timeout
        app_mail($data['recipients'], $data['subject'], $data['html'], $data['text']);
        
        // Log for debugging
        error_log("Async email sent to " . count($data['recipients']) . " recipients for ticket: " . $data['subject']);
    }
}
?>