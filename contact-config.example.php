<?php
declare(strict_types=1);

// Prevent direct HTTP access to this file
if (basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === basename(__FILE__)) {
    http_response_code(403);
    exit;
}

/**
 * Copy this file to `contact-config.php` on your Plesk server
 * (either directly in `httpdocs/` or one folder above `httpdocs/`).
 * Never commit `contact-config.php` to Git.
 */
return [
    // SMTP server host:
    // - If using Plesk Mail on the same server: 'localhost' or 'mail.tibeipower.com'
    // - If using Google Workspace / Zoho / Microsoft 365: use their SMTP host
    'smtp_host'       => 'mail.tibeipower.com',
    'smtp_port'       => 587,               // 587 for 'tls' (STARTTLS), 465 for 'ssl' (SMTPS)
    'smtp_encryption' => 'tls',             // 'tls' or 'ssl'
    'smtp_username'   => 'noreply@tibeipower.com',
    'smtp_password'   => 'REPLACE_WITH_MAILBOX_PASSWORD',

    // Sender & recipient
    'from_email'      => 'noreply@tibeipower.com',
    'from_name'       => 'tibe innovations Website',
    'to_email'        => 'anuj.singh@tibeipower.com',
    'to_name'         => 'Anuj Singh',
];
