<?php
if (!defined('DB_INCLUDED')) {
    define('DB_INCLUDED', true);

    $autoload = __DIR__ . '/vendor/autoload.php';
    // if (file_exists($autoload)) {
    //     require_once $autoload;
    //     if (class_exists('Dotenv\\Dotenv')) {
    //         Dotenv\Dotenv::createImmutable(__DIR__)->safeLoad();
    //     }
    // }
    $host = getenv('MYSQL_HOST') ?: "localhost";
    $user = getenv('MYSQL_USER') ?: "root";
    $pass = getenv('MYSQL_PASS') ?: "";
    $db   = getenv('MYSQL_DB')   ?: "ticket_system";
    $port = (int)(getenv('MYSQL_PORT') ?: 3306);

    $conn = @new mysqli($host, $user, $pass, $db, $port);
    if ($conn && !$conn->connect_error) {
        $conn->set_charset('utf8mb4');
    } else {
        $tmp = @new mysqli($host, $user, $pass, null, $port);
        if ($tmp->connect_error) {
            die("Connection failed: " . $tmp->connect_error);
        }
        $tmp->query("CREATE DATABASE IF NOT EXISTS `" . $db . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
        $tmp->close();
        $conn = new mysqli($host, $user, $pass, $db, $port);
        if ($conn->connect_error) {
            die("Connection failed: " . $conn->connect_error);
        }
        $conn->set_charset('utf8mb4');
    }

    if (!function_exists('app_mail')) {
        function app_mail($to, $subject, $html, $text = '', $cc = [], $bcc = [], $attachments = [])
        {
            $recipients = is_array($to) ? $to : [$to];
            $ccList = is_array($cc) ? $cc : [$cc];
            $bccList = is_array($bcc) ? $bcc : [$bcc];
            $recipients = array_values(array_unique(array_filter($recipients, function ($v) { return !empty($v); })));
            $ccList = array_values(array_unique(array_filter($ccList, function ($v) { return !empty($v); })));
            $bccList = array_values(array_unique(array_filter($bccList, function ($v) { return !empty($v); })));
            if (empty($recipients) && empty($ccList) && empty($bccList)) {
                return;
            }
            $autoload = __DIR__ . '/vendor/autoload.php';
            // $fromEmail = getenv('SMTP_FROM') ?: 'no-reply@example.com';
            // $fromName  = getenv('SMTP_FROM_NAME') ?: 'Helpdesk';
            // $smtpUser  = getenv('SMTP_USER') ?: '';
            // $smtpPass  = getenv('SMTP_PASS') ?: '';
            // $smtpHost  = getenv('SMTP_HOST') ?: 'smtp.office365.com';
            $fromEmail = getenv('SMTP_FROM') ?: 'aqsa.syed@dawoodfoundation.org';
            $fromName  = getenv('SMTP_FROM_NAME') ?: 'Helpdesk';
            $smtpUser  = getenv('SMTP_USER') ?: 'test.dps@dps.edu.pk';
            $smtpPass  = getenv('SMTP_PASS') ?: 'piwk dlbw jsnh wxlg';
            $smtpHost  = getenv('SMTP_HOST') ?: 'smtp.gmail.com';

            $smtpPort  = (int)(getenv('SMTP_PORT') ?: 587);
            if (file_exists($autoload)) {
                require_once $autoload;
                if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
                    $m = new \PHPMailer\PHPMailer\PHPMailer(true);
                    try {
                        $m->isSMTP();
                        $m->Host = $smtpHost;
                        $m->SMTPAuth = true;
                        $m->Username = $smtpUser;
                        $m->Password = $smtpPass;
                        $m->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                        $m->Port = $smtpPort;
                        $m->Timeout = 5;
                        $m->CharSet = 'UTF-8';
                        $m->setFrom($fromEmail, $fromName);
                        $m->addAddress($fromEmail);
                        foreach ($recipients as $addr) {
                            $m->addBCC($addr);
                        }
                        foreach ($ccList as $c) {
                            $m->addCC($c);
                        }
                        foreach ($bccList as $b) {
                            $m->addBCC($b);
                        }
                        foreach ($attachments as $path) {
                            if ($path) {
                                $m->addAttachment($path);
                            }
                        }
                        $m->isHTML(true);
                        $m->Subject = $subject;
                        $m->Body = $html;
                        $m->AltBody = $text ?: strip_tags($html);
                        $m->send();
                    } catch (\Exception $e) {
                    }
                    return;
                }
            }
            $headers = "MIME-Version: 1.0\r\nContent-type:text/html; charset=UTF-8\r\nFrom: " . $fromName . " <" . $fromEmail . ">\r\n";
            $allBcc = array_values(array_unique(array_filter(array_merge($recipients, $bccList), function ($v) { return !empty($v); })));
            if (!empty($ccList)) {
                $headers .= "Cc: " . implode(',', $ccList) . "\r\n";
            }
            if (!empty($allBcc)) {
                $headers .= "Bcc: " . implode(',', $allBcc) . "\r\n";
            }
            @mail($fromEmail, $subject, $html, $headers);
        }
    }
}
?>
