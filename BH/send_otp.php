<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/PHPMailer/src/Exception.php';
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';

function createBayanihanMailer(): PHPMailer {
    $senderEmail = 'adminbayanihanhub@gmail.com';
    $appPassword = 'yhhghjdokgilghpr'; // 16-char Google App Password (no spaces)
    $senderName  = 'Bayanihan Hub';

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = $senderEmail;
    $mail->Password   = $appPassword;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;
    $mail->CharSet    = 'UTF-8';

    // Required on many Windows/XAMPP setups where local CA bundle is missing
    $mail->SMTPOptions = [
        'ssl' => [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true,
        ],
    ];

    $mail->setFrom($senderEmail, $senderName);

    return $mail;
}

function sendEmailOtp(string $recipientEmail, string $recipientName, string $otpCode): bool {
    try {
        $mail = createBayanihanMailer();
        $mail->addAddress($recipientEmail, $recipientName);
        $mail->isHTML(true);
        $mail->Subject = 'Bayanihan Hub - Password Reset Verification Code';
        $mail->Body    = "
            <div style='font-family:Arial,sans-serif; max-width:480px; margin:0 auto; border:1px solid #e0e0e0; border-radius:8px; padding:24px;'>
                <h2 style='color:#1b5e20; margin-top:0;'>Bayanihan Hub Account Recovery</h2>
                <p>Hi <strong>" . htmlspecialchars($recipientName) . "</strong>,</p>
                <p>Use the 6-digit One-Time Password (OTP) below to reset your password:</p>
                <div style='font-size:30px; font-weight:bold; letter-spacing:8px; text-align:center; padding:14px; background:#f1f8e9; border-left:4px solid #2e7d32; color:#1b5e20; margin:20px 0;'>
                    {$otpCode}
                </div>
                <p style='font-size:14px; color:#555;'>Valid for <strong>15 minutes</strong>. Do not share this code with anyone.</p>
            </div>
        ";
        return $mail->send();
    } catch (Exception $e) {
        die('SMTP ERROR: ' . htmlspecialchars($mail->ErrorInfo));
    }
}

/**
 * Sends a notification email to one or more user IDs via PHPMailer.
 * Returns the number of emails successfully sent.
 */
function sendBulkNotificationEmails(mysqli $conn, array $userIds, string $notifType, string $subject, string $messageBody): int {
    if (empty($userIds)) {
        return 0;
    }

    $placeholders = implode(',', array_fill(0, count($userIds), '?'));
    $types = str_repeat('i', count($userIds));

    $stmt = $conn->prepare("SELECT first_name, last_name, email FROM users WHERE id IN ({$placeholders}) AND email IS NOT NULL AND email != ''");
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param($types, ...$userIds);
    $stmt->execute();
    $res = $stmt->get_result();

    $recipients = [];
    while ($row = $res->fetch_assoc()) {
        if (filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
            $recipients[] = $row;
        }
    }
    $stmt->close();

    if (empty($recipients)) {
        return 0;
    }

    $sentCount = 0;
    try {
        $mail = createBayanihanMailer();
        $mail->SMTPKeepAlive = true;
        $mail->isHTML(true);
        $mail->Subject = "[Bayanihan Hub - {$notifType}] {$subject}";

        foreach ($recipients as $rec) {
            $fullName = trim(($rec['first_name'] ?? '') . ' ' . ($rec['last_name'] ?? ''));
            $mail->clearAddresses();
            $mail->addAddress($rec['email'], $fullName !== '' ? $fullName : 'Community Member');

            $mail->Body = "
                <div style='font-family:Arial,sans-serif; max-width:540px; margin:0 auto; border:1px solid #e0e0e0; border-radius:8px; padding:24px;'>
                    <div style='font-size:12px; font-weight:bold; color:#2e7d32; text-transform:uppercase; letter-spacing:1px; margin-bottom:6px;'>
                        " . htmlspecialchars($notifType) . "
                    </div>
                    <h2 style='color:#1b5e20; margin-top:0;'>" . htmlspecialchars($subject) . "</h2>
                    <p>Hi <strong>" . htmlspecialchars($rec['first_name'] ?: 'Community Member') . "</strong>,</p>
                    <div style='background:#f9fbf9; border-left:4px solid #2e7d32; padding:14px 16px; margin:16px 0; white-space:pre-line; color:#222; line-height:1.6;'>"
                        . htmlspecialchars($messageBody) .
                    "</div>
                    <hr style='border:none; border-top:1px solid #eee; margin:20px 0;'>
                    <p style='font-size:12px; color:#777; margin-bottom:0;'>
                        Bayanihan Hub: Community Volunteer and Assistance Coordination System
                    </p>
                </div>
            ";
            $mail->AltBody = "Hi {$rec['first_name']},\n\n{$subject}\n\n{$messageBody}";

            if ($mail->send()) {
                $sentCount++;
            }
        }
        $mail->smtpClose();
    } catch (Exception $e) {
        error_log('Bayanihan Bulk Mailer Error: ' . $e->getMessage());
    }

    return $sentCount;
}