<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';

/*
 * Log mode captures a message on disk instead of handing it to an SMTP
 * server. It exists so the call-for-donation flow can be exercised end to
 * end — queued, delivered, counted — without reaching a real donor's inbox.
 * Switch it on in config/mail.local.php while building, and off for the
 * demonstration.
 */
function writeMailLog(
    string $toEmail,
    string $toName,
    string $subject,
    string $message
): void {
    $directory = __DIR__ . '/../storage';

    if (!is_dir($directory)) {
        mkdir($directory, 0775, true);
    }

    $entry =
        '[' . date('Y-m-d H:i:s') . '] ' .
        $toName . ' <' . $toEmail . '>' . "\n" .
        'Subject: ' . $subject . "\n\n" .
        $message . "\n" .
        str_repeat('-', 72) . "\n\n";

    file_put_contents(
        $directory . '/mail.log',
        $entry,
        FILE_APPEND | LOCK_EX
    );
}

function sendEmail(
    string $toEmail,
    string $toName,
    string $subject,
    string $message
): array {

    $config = require __DIR__ . '/../config/mail.php';

    if (!empty($config['log_only'])) {
        writeMailLog(
            $toEmail,
            $toName,
            $subject,
            $message
        );

        return [
            'success' => true,
            'message' => 'Email captured in storage/mail.log (log mode)',
            'logged' => true
        ];
    }

    $mail = new PHPMailer(true);

    try {

        $mail->isSMTP();

        $mail->Host = $config['host'];
        $mail->SMTPAuth = true;

        $mail->Username = $config['username'];
        $mail->Password = $config['password'];

        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = $config['port'];

        $mail->CharSet = 'UTF-8';

        $mail->setFrom(
            $config['from_email'],
            $config['from_name']
        );

        $mail->addAddress(
            $toEmail,
            $toName
        );

        $mail->isHTML(true);

        $mail->Subject = $subject;

        $mail->Body = nl2br(
            htmlspecialchars(
                $message,
                ENT_QUOTES,
                'UTF-8'
            )
        );

        $mail->AltBody = $message;

        $mail->send();

        return [
            'success' => true,
            'message' => 'Email sent successfully'
        ];

    } catch (Exception $e) {

        return [
            'success' => false,
            'message' => $mail->ErrorInfo
        ];
    }
}