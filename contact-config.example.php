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
    // 'smtp' (default) or 'mail' (uses PHP/IIS built-in mail() configuration)
    'transport'       => 'smtp',

    // SMTP server host:
    // - If using Plesk Mail on the same server: 'localhost' or 'mail.tibeipower.com'
    // - If on GoDaddy shared hosting relay (no auth): 'relay-hosting.secureserver.net', port 25, encryption 'none', smtp_auth false
    // - If using Google Workspace / Zoho / Microsoft 365: use their SMTP host
    'smtp_host'       => 'smtpout.secureserver.net',
    'smtp_port'       => 465,               // 587 for 'tls' (STARTTLS), 465 for 'ssl' (SMTPS), 25 for 'none'
    'smtp_encryption' => 'ssl',             // 'tls', 'ssl', or 'none'
    'smtp_auth'       => true,              // set false only for unauthenticated hosting relay
    'smtp_username'   => 'noreply@tibeipower.com',
    'smtp_password'   => 'REPLACE_WITH_MAILBOX_PASSWORD',

    // Sender & recipient (from_email should normally match smtp_username)
    'from_email'      => 'noreply@tibeipower.com',
    'from_name'       => 'tibe innovations Website contact form',
    'to_email'        => 'anuj.singh@tibeipower.com',
    'to_name'         => 'Anuj Singh',
];
