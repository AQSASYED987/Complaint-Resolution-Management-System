<?php
require __DIR__ . '/vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
if (getenv('SMTP_TEST_ENABLED') !== 'true') { http_response_code(404); exit; }
if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) { http_response_code(500); exit; }
$fromEmail = getenv('SMTP_FROM') ?: 'aqsa.syed@dawoodfoundation.org';
$fromName  = getenv('SMTP_FROM_NAME') ?: 'Helpdesk';
$smtpUser  = getenv('SMTP_USER') ?: 'test.dps@dps.edu.pk';
$smtpPass  = getenv('SMTP_PASS') ?: 'piwk dlbw jsnh wxlg';
$smtpHost  = getenv('SMTP_HOST') ?: 'smtp.gmail.com';
$smtpPort  = (int)(getenv('SMTP_PORT') ?: 587);
$to       = $_POST['to'] ?? getenv('SMTP_TEST_TO') ?? '';
$subject  = $_POST['subject'] ?? 'SMTP Test';
$body     = $_POST['body'] ?? 'This is a test email.';
$mail = new PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->Host       = $smtpHost;
    $mail->SMTPAuth   = true;
    $mail->Username   = $smtpUser;
    $mail->Password   = $smtpPass;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = $smtpPort;
    $mail->setFrom($fromEmail, $fromName);
    if ($to !== '') {
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $body;
        $mail->AltBody = strip_tags($body);
        $mail->send();
        echo 'ok';
    } else {
        http_response_code(400);
    }
} catch (\Exception $e) {
    http_response_code(500);
}