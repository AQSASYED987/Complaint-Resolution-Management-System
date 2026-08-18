$fromEmail = 'rauf.khan@dawoodfoundation.org';
$fromName  = 'Helpdesk';
$smtpUser  = 'test.dps@dps.edu.pk';
$smtpPass  = 'piwk dlbw jsnh wxlg';
$smtpHost  = 'smtp.gmail.com';
//smtpPort:;
$smtpPort  = 587;

// $to       = $_GET['to'] ?? getenv('SMTP_TEST_TO') ?? '';
$to       = 'nabeel.ahmed@dawoodfoundation.org';

// $subject  = $_GET['subject'] ?? 'SMTP Test';
$subject  =  'SMTP Test';

// $body     = $_GET['body'] ?? 'This is a test email.';
$body     =  'This is a test email.';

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
        echo 'ready';
    }
} catch (Exception $e) {
    http_response_code(500);
    echo (string)$mail->ErrorInfo;
}