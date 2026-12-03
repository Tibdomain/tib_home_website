<?php
declare(strict_types=1);

ini_set('display_errors', '0');

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/vendor/phpmailer/Exception.php';
require_once __DIR__ . '/vendor/phpmailer/PHPMailer.php';
require_once __DIR__ . '/vendor/phpmailer/SMTP.php';

const REDIRECT_THANK_YOU = './thank-you.html';
const FALLBACK_CONTACT_EMAIL = 'anuj.singh@tibeipower.com';

/**
 * Emit a JSON response and terminate.
 */
function respondJson(int $status, array $payload): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Respond with an error either as JSON (fetch) or an accessible HTML page (native POST).
 */
function respondError(bool $wantsJson, int $status, string $message): void
{
    if ($wantsJson) {
        respondJson($status, ['ok' => false, 'error' => $message]);
    }

    http_response_code($status);
    header('Content-Type: text/html; charset=UTF-8');
    $safeMsg = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Enquiry Error | TIBE Innovations</title>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600&display=swap" rel="stylesheet">
</head>
<body style="margin:0; font-family:Outfit, Arial, sans-serif; background:#F5F6F4; color:#101412; display:flex; min-height:100vh; align-items:center; justify-content:center; padding:24px;">
  <div style="max-width:560px; background:#FFFFFF; border:1px solid #E4E6E3; border-radius:12px; padding:36px; text-align:center;">
    <h1 style="margin:0 0 12px; font-size:28px; font-weight:600;">Could not send enquiry</h1>
    <p style="margin:0 0 24px; color:#5C625F; font-size:16px; line-height:1.6;">{$safeMsg}</p>
    <a href="./index.html#contact-form" style="display:inline-block; padding:13px 26px; background:#14B557; color:#FFFFFF; text-decoration:none; border-radius:999px; font-size:15px; font-weight:600;">Back to Contact Form</a>
  </div>
</body>
</html>
HTML;
    exit;
}

/**
 * Respond with success either as JSON (fetch) or a 303 redirect (native POST).
 */
function respondSuccess(bool $wantsJson): void
{
    if ($wantsJson) {
        respondJson(200, ['ok' => true, 'redirect' => REDIRECT_THANK_YOU]);
    }

    header('Location: ' . REDIRECT_THANK_YOU, true, 303);
    exit;
}

/**
 * Sanitize single-line text and strip CR/LF to prevent email header injection.
 */
function cleanSingleLine(string $value, int $maxLen): string
{
    $cleaned = str_replace(["\r", "\n", "\0"], ' ', trim($value));
    return function_exists('mb_substr')
        ? mb_substr($cleaned, 0, $maxLen, 'UTF-8')
        : substr($cleaned, 0, $maxLen);
}

/**
 * Sanitize multi-line message content.
 */
function cleanMultiLine(string $value, int $maxLen): string
{
    $cleaned = str_replace("\0", '', trim($value));
    return function_exists('mb_substr')
        ? mb_substr($cleaned, 0, $maxLen, 'UTF-8')
        : substr($cleaned, 0, $maxLen);
}

/**
 * Load SMTP config from contact-config.php (outside or inside httpdocs) or environment variables.
 */
function loadMailConfig(): array
{
    $candidates = [
        dirname(__DIR__) . DIRECTORY_SEPARATOR . 'contact-config.php',
        __DIR__ . DIRECTORY_SEPARATOR . 'contact-config.php',
    ];

    $config = [];
    foreach ($candidates as $path) {
        if (@is_file($path) && @is_readable($path)) {
            $loaded = require $path;
            if (is_array($loaded)) {
                $config = $loaded;
                break;
            }
        }
    }

    $envMap = [
        'smtp_host'       => 'SMTP_HOST',
        'smtp_port'       => 'SMTP_PORT',
        'smtp_encryption' => 'SMTP_ENCRYPTION',
        'smtp_auth'       => 'SMTP_AUTH',
        'smtp_username'   => 'SMTP_USERNAME',
        'smtp_password'   => 'SMTP_PASSWORD',
        'from_email'      => 'CONTACT_FROM_EMAIL',
        'from_name'       => 'CONTACT_FROM_NAME',
        'to_email'        => 'CONTACT_TO_EMAIL',
        'to_name'         => 'CONTACT_TO_NAME',
    ];

    foreach ($envMap as $key => $envName) {
        $envVal = getenv($envName);
        if ($envVal !== false && $envVal !== '') {
            if ($key === 'smtp_port') {
                $config[$key] = (int) $envVal;
            } elseif ($key === 'smtp_auth') {
                $config[$key] = filter_var($envVal, FILTER_VALIDATE_BOOLEAN);
            } else {
                $config[$key] = $envVal;
            }
        }
    }

    return $config;
}

/**
 * Simple file-based per-IP rate limiter (5 requests per 10 minutes).
 * Fails open if temp storage is unavailable.
 */
function isRateLimited(string $ip, int $maxRequests = 5, int $windowSeconds = 600): bool
{
    $tmpDir = sys_get_temp_dir();
    if ($tmpDir === '' || !@is_writable($tmpDir)) {
        return false;
    }

    $file = $tmpDir . DIRECTORY_SEPARATOR . 'tibe_contact_' . hash('sha256', $ip) . '.json';
    $now = time();

    $fh = @fopen($file, 'c+');
    if ($fh === false) {
        return false;
    }

    $limited = false;
    if (@flock($fh, LOCK_EX)) {
        $raw = stream_get_contents($fh);
        $timestamps = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
        if (!is_array($timestamps)) {
            $timestamps = [];
        }

        $recent = [];
        foreach ($timestamps as $ts) {
            if (is_int($ts) && ($now - $ts) < $windowSeconds) {
                $recent[] = $ts;
            }
        }

        if (count($recent) >= $maxRequests) {
            $limited = true;
        } else {
            $recent[] = $now;
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, (string) json_encode($recent));
        }

        fflush($fh);
        flock($fh, LOCK_UN);
    }

    fclose($fh);
    return $limited;
}

/**
 * Build the HTML email body.
 */
function buildHtmlBody(array $fields): string
{
    $esc = static function (string $val): string {
        return htmlspecialchars($val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    };

    $rows = [
        'Name'              => $esc($fields['name']),
        'Company'           => $fields['company'] !== '' ? $esc($fields['company']) : '—',
        'Email'             => $esc($fields['email']),
        'Phone'             => $fields['phone'] !== '' ? $esc($fields['phone']) : '—',
        'Product / Service' => $fields['product'] !== '' ? $esc($fields['product']) : '—',
    ];

    $tableRows = '';
    foreach ($rows as $label => $value) {
        $tableRows .= "<tr>
            <td style=\"padding:10px 12px; border-bottom:1px solid #E4E6E3; font-weight:600; color:#5C625F; width:170px; vertical-align:top;\">{$label}</td>
            <td style=\"padding:10px 12px; border-bottom:1px solid #E4E6E3; color:#101412;\">{$value}</td>
        </tr>";
    }

    $messageHtml = nl2br($esc($fields['message']));

    return <<<HTML
<div style="font-family:Arial, sans-serif; color:#101412; max-width:640px; margin:0 auto;">
  <h2 style="margin:0 0 16px; color:#101412;">New Website Enquiry — TIBE Innovations</h2>
  <table style="width:100%; border-collapse:collapse; margin-bottom:20px; background:#FFFFFF; border:1px solid #E4E6E3;">
    {$tableRows}
  </table>
  <div style="padding:16px; background:#F5F6F4; border-radius:8px; border:1px solid #E4E6E3;">
    <p style="margin:0 0 8px; font-weight:600; color:#5C625F;">Message</p>
    <p style="margin:0; line-height:1.6; color:#101412;">{$messageHtml}</p>
  </div>
</div>
HTML;
}

/**
 * Build the plain-text email fallback body.
 */
function buildTextBody(array $fields): string
{
    return implode("\n", [
        'New Website Enquiry — TIBE Innovations',
        str_repeat('-', 42),
        'Name: ' . $fields['name'],
        'Company: ' . ($fields['company'] !== '' ? $fields['company'] : '—'),
        'Email: ' . $fields['email'],
        'Phone: ' . ($fields['phone'] !== '' ? $fields['phone'] : '—'),
        'Product / service: ' . ($fields['product'] !== '' ? $fields['product'] : '—'),
        '',
        'Message:',
        $fields['message'],
    ]);
}

$acceptHeader = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
$xhrHeader = (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
$wantsJson = (strpos($acceptHeader, 'application/json') !== false)
    || (strcasecmp($xhrHeader, 'XMLHttpRequest') === 0);

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    if ($wantsJson) {
        respondError(true, 405, 'Method not allowed.');
    }
    header('Location: ./index.html#contact-form', true, 303);
    exit;
}

// Honeypot check: bots often fill hidden fields; pretend success silently.
$honeypot = trim((string) ($_POST['website'] ?? ''));
if ($honeypot !== '') {
    respondSuccess($wantsJson);
}

$clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
if (isRateLimited($clientIp)) {
    respondError($wantsJson, 429, 'Too many enquiries submitted recently. Please wait a few minutes and try again.');
}

$fields = [
    'name'    => cleanSingleLine((string) ($_POST['name'] ?? ''), 120),
    'company' => cleanSingleLine((string) ($_POST['company'] ?? ''), 150),
    'email'   => cleanSingleLine((string) ($_POST['email'] ?? ''), 254),
    'phone'   => cleanSingleLine((string) ($_POST['phone'] ?? ''), 40),
    'product' => cleanSingleLine((string) ($_POST['product'] ?? ''), 200),
    'message' => cleanMultiLine((string) ($_POST['message'] ?? ''), 5000),
];

if ($fields['name'] === '') {
    respondError($wantsJson, 422, 'Please enter your full name.');
}
if ($fields['email'] === '' || filter_var($fields['email'], FILTER_VALIDATE_EMAIL) === false) {
    respondError($wantsJson, 422, 'Please enter a valid email address.');
}
if ($fields['message'] === '') {
    respondError($wantsJson, 422, 'Please enter your message.');
}

$config = loadMailConfig();
$transport = strtolower(trim((string) ($config['transport'] ?? 'smtp')));
$smtpHost = trim((string) ($config['smtp_host'] ?? ''));
$smtpPort = (int) ($config['smtp_port'] ?? 587);
$smtpEncryption = strtolower(trim((string) ($config['smtp_encryption'] ?? 'tls')));
$smtpAuth = array_key_exists('smtp_auth', $config) ? (bool) $config['smtp_auth'] : true;
$smtpUser = trim((string) ($config['smtp_username'] ?? ''));
$smtpPass = (string) ($config['smtp_password'] ?? '');
$fromEmail = trim((string) ($config['from_email'] ?? $smtpUser));
$fromName = cleanSingleLine((string) ($config['from_name'] ?? 'tibe innovations Website'), 120);
$toEmail = trim((string) ($config['to_email'] ?? FALLBACK_CONTACT_EMAIL));
$toName = cleanSingleLine((string) ($config['to_name'] ?? 'Anuj Singh'), 120);

$missingSmtp = $transport !== 'mail' && (
    $smtpHost === '' ||
    ($smtpAuth && ($smtpUser === '' || $smtpPass === '' || $smtpPass === 'REPLACE_WITH_MAILBOX_PASSWORD'))
);
if ($missingSmtp || $fromEmail === '' || $toEmail === '') {
    error_log('[contact.php] Mail configuration is missing or incomplete.');
    respondError(
        $wantsJson,
        500,
        'Contact email is not configured yet. Please email us directly at ' . FALLBACK_CONTACT_EMAIL . '.'
    );
}

$mail = new PHPMailer(true);

try {
    $mail->CharSet = 'UTF-8';
    if ($transport === 'mail') {
        $mail->isMail();
    } else {
        $mail->isSMTP();
        $mail->Host = $smtpHost;
        $mail->SMTPAuth = $smtpAuth;
        if ($smtpAuth) {
            $mail->Username = $smtpUser;
            $mail->Password = $smtpPass;
        }
        $mail->Port = $smtpPort;
        $mail->Timeout = 15;

        if ($smtpEncryption === 'none') {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        } elseif ($smtpEncryption === 'ssl' || $smtpEncryption === 'smtps' || $smtpPort === 465) {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        }
    }

    $mail->setFrom($fromEmail, $fromName);
    $mail->addAddress($toEmail, $toName);
    $mail->addReplyTo($fields['email'], $fields['name']);

    $mail->isHTML(true);
    $mail->Subject = 'Website enquiry from ' . $fields['name'];
    $mail->Body = buildHtmlBody($fields);
    $mail->AltBody = buildTextBody($fields);

    $mail->send();
    respondSuccess($wantsJson);
} catch (Exception $e) {
    error_log('[contact.php] PHPMailer error: ' . $mail->ErrorInfo);
    respondError(
        $wantsJson,
        500,
        'Unable to send your enquiry right now. Please try again or email ' . FALLBACK_CONTACT_EMAIL . '.'
    );
}
