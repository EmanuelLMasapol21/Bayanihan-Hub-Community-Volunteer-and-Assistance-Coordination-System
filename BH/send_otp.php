<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/PHPMailer/src/Exception.php';
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';

function createBayanihanMailer(): PHPMailer {
    $senderEmail = 'adminbayanihanhub@gmail.com';
    $appPassword = 'yhhghjdokgilghpr'; // Replace with a newly generated 16-char Google App Password
    $senderName  = 'Bayanihan Hub';

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = $senderEmail;
    $mail->Password   = $appPassword;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;
    $mail->Timeout    = 15;
    $mail->CharSet    = 'UTF-8';

    // Needed on shared/local hosting where CA bundles may differ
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
    if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $safeName = trim($recipientName) !== '' ? $recipientName : 'Community User';

    try {
        $mail = createBayanihanMailer();
        $mail->addAddress($recipientEmail, $safeName);
        $mail->isHTML(true);
        $mail->Subject = 'Bayanihan Hub - Password Reset Verification Code';
        $mail->Body    = "
            <div style='font-family:Arial,sans-serif; max-width:480px; margin:0 auto; border:1px solid #e0e0e0; border-radius:8px; padding:24px;'>
                <h2 style='color:#07539b; margin-top:0;'>Bayanihan Hub Account Recovery</h2>
                <p>Hi <strong>" . htmlspecialchars($safeName) . "</strong>,</p>
                <p>Use the 6-digit One-Time Password (OTP) below to reset your password:</p>
                <div style='font-size:30px; font-weight:bold; letter-spacing:8px; text-align:center; padding:14px; background:#f0f8ff; border-left:4px solid #0872bd; color:#07539b; margin:20px 0;'>
                    " . htmlspecialchars($otpCode) . "
                </div>
                <p style='font-size:14px; color:#555;'>Valid for <strong>15 minutes</strong>. Do not share this code with anyone.</p>
            </div>
        ";
        $mail->AltBody = "Hi {$safeName},\n\nYour Bayanihan Hub password reset verification code is: {$otpCode}\n\nThis code is valid for 15 minutes. Do not share it with anyone.";

        return $mail->send();
    } catch (Exception $e) {
        error_log('Bayanihan OTP Mailer Error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Sends a notification email to one or more user IDs via PHPMailer.
 * Returns the number of emails successfully sent.
 */
function sendBulkNotificationEmails(mysqli $conn, array $userIds, string $notifType, string $subject, string $messageBody): int {
    $cleanIds = array_values(array_unique(array_filter(array_map('intval', $userIds), fn($id) => $id > 0)));
    if (empty($cleanIds)) {
        return 0;
    }

    $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
    $types = str_repeat('i', count($cleanIds));

    $stmt = $conn->prepare("SELECT first_name, last_name, email FROM users WHERE id IN ({$placeholders}) AND email IS NOT NULL AND email != ''");
    if (!$stmt) {
        return 0;
    }
    $stmt->bind_param($types, ...$cleanIds);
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
            $greetingName = trim($rec['first_name'] ?? '') !== '' ? $rec['first_name'] : 'Community User';

            $mail->clearAddresses();
            $mail->addAddress($rec['email'], $fullName !== '' ? $fullName : 'Community User');

            $mail->Body = "
                <div style='font-family:Arial,sans-serif; max-width:540px; margin:0 auto; border:1px solid #e0e0e0; border-radius:8px; padding:24px;'>
                    <div style='font-size:12px; font-weight:bold; color:#168b50; text-transform:uppercase; letter-spacing:1px; margin-bottom:6px;'>
                        " . htmlspecialchars($notifType) . "
                    </div>
                    <h2 style='color:#07539b; margin-top:0;'>" . htmlspecialchars($subject) . "</h2>
                    <p>Hi <strong>" . htmlspecialchars($greetingName) . "</strong>,</p>
                    <div style='background:#f7fbfe; border-left:4px solid #168b50; padding:14px 16px; margin:16px 0; white-space:pre-line; color:#222; line-height:1.6;'>"
                        . htmlspecialchars($messageBody) .
                    "</div>
                    <hr style='border:none; border-top:1px solid #eee; margin:20px 0;'>
                    <p style='font-size:12px; color:#777; margin-bottom:0;'>
                        Bayanihan Hub: Community Volunteer and Assistance Coordination System
                    </p>
                </div>
            ";
            $mail->AltBody = "Hi {$greetingName},\n\n{$subject}\n\n{$messageBody}";

            try {
                if ($mail->send()) {
                    $sentCount++;
                }
            } catch (Exception $singleEx) {
                error_log('Bayanihan Single Recipient Error (' . $rec['email'] . '): ' . $singleEx->getMessage());
            }
        }
        $mail->smtpClose();
    } catch (Exception $e) {
        error_log('Bayanihan Bulk Mailer Error: ' . $e->getMessage());
    }

    return $sentCount;
}