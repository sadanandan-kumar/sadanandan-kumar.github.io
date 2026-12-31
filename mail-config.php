<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Contact Form Mail Configuration
 *
 * For direct email delivery from XAMPP / any PHP server without third-party services:
 * 1. Turn on 2-Step Verification on your Google Account.
 * 2. Create a 16-character App Password at https://myaccount.google.com/apppasswords
 * 3. Paste it into 'smtp_pass' below (or set the PORTFOLIO_SMTP_PASS env variable).
 */
return [
    'recipient_email' => 'sadanandanmandal6207@gmail.com',
    'recipient_name'  => 'Sadanandan Kumar',
    'smtp_host'       => getenv('PORTFOLIO_SMTP_HOST') ?: 'smtp.gmail.com',
    'smtp_port'       => (int)(getenv('PORTFOLIO_SMTP_PORT') ?: 465),
    'smtp_user'       => getenv('PORTFOLIO_SMTP_USER') ?: 'sadanandanmandal6207@gmail.com',
    'smtp_pass'       => getenv('PORTFOLIO_SMTP_PASS') ?: '',
    'smtp_timeout'    => 15,
];
