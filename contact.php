<?php
declare(strict_types=1);

ob_start();
header('X-Content-Type-Options: nosniff');

$configFile = __DIR__ . '/mail-config.php';
$config = file_exists($configFile) ? require $configFile : [];

$recipientEmail = $config['recipient_email'] ?? 'sadanandanmandal6207@gmail.com';
$recipientName  = $config['recipient_name'] ?? 'Sadanandan Kumar';
$smtpHost       = trim((string)($config['smtp_host'] ?? 'smtp.gmail.com'));
$smtpPort       = (int)($config['smtp_port'] ?? 465);
$smtpUser       = trim((string)($config['smtp_user'] ?? $recipientEmail));
$smtpPass       = (string)($config['smtp_pass'] ?? '');
$smtpTimeout    = max(5, (int)($config['smtp_timeout'] ?? 15));

$wantsJson = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
    || stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false
    || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');

function respond(array $payload, int $statusCode, bool $wantsJson): void
{
    if (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($statusCode);
    if ($wantsJson) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } else {
        header('Content-Type: text/html; charset=UTF-8');
        $msg = htmlspecialchars((string)($payload['message'] ?? 'Request processed.'), ENT_QUOTES, 'UTF-8');
        $title = !empty($payload['success']) ? 'Message Sent' : 'Unable to Send Message';
        echo "<!doctype html><html lang=\"en\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>{$title}</title>"
            . "<style>body{font-family:system-ui,sans-serif;background:#070b16;color:#f1f5f9;display:grid;place-items:center;min-height:100vh;margin:0;padding:24px;}"
            . ".box{max-width:460px;background:#121a2e;border:1px solid rgba(148,163,184,.2);border-radius:16px;padding:28px;text-align:center;}"
            . "a{display:inline-block;margin-top:16px;padding:10px 18px;border-radius:999px;background:#3b82f6;color:#fff;text-decoration:none;font-weight:600;}</style></head>"
            . "<body><div class=\"box\"><h2>{$title}</h2><p>{$msg}</p><a href=\"index.html#contact\">← Back to Portfolio</a></div></body></html>";
    }
    exit;
}

function clean_header_value(string $value): string
{
    return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
}

function encode_mime_header(string $value): string
{
    $clean = clean_header_value($value);
    return '=?UTF-8?B?' . base64_encode($clean) . '?=';
}

function send_via_smtp(array $params): array
{
    $host = $params['host'];
    $port = (int)$params['port'];
    $user = $params['user'];
    $pass = $params['pass'];
    $timeout = (int)$params['timeout'];
    $fromEmail = $params['from_email'];
    $fromName = $params['from_name'];
    $replyToEmail = $params['reply_to_email'];
    $replyToName = $params['reply_to_name'];
    $toEmail = $params['to_email'];
    $toName = $params['recipient_name'] ?? 'Recipient';
    $subject = $params['subject'];
    $textBody = $params['text_body'];
    $htmlBody = $params['html_body'];

    if ($host === 'smtp.gmail.com') {
        $pass = preg_replace('/\s+/', '', $pass) ?? $pass;
    }

    $transport = ($port === 465) ? "ssl://{$host}:{$port}" : "tcp://{$host}:{$port}";
    $sslOptions = [
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
        ],
    ];
    if (!empty($params['allow_self_signed'])) {
        $sslOptions['ssl']['verify_peer'] = false;
        $sslOptions['ssl']['verify_peer_name'] = false;
        $sslOptions['ssl']['allow_self_signed'] = true;
    }

    $context = stream_context_create($sslOptions);
    $socket = @stream_socket_client($transport, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        return ['ok' => false, 'error' => "SMTP connect failed: {$errstr} ({$errno})"];
    }

    stream_set_timeout($socket, $timeout);

    $readResponse = static function () use ($socket): array {
        $lines = [];
        $code = 0;
        while (($line = fgets($socket, 2048)) !== false) {
            $lines[] = rtrim($line, "\r\n");
            if (strlen($line) >= 3 && ctype_digit(substr($line, 0, 3))) {
                $code = (int)substr($line, 0, 3);
                if (strlen($line) < 4 || $line[3] === ' ') {
                    break;
                }
            } else {
                break;
            }
        }
        return ['code' => $code, 'text' => implode("\n", $lines)];
    };

    $expect = static function (array $allowedCodes) use ($readResponse): array {
        $res = $readResponse();
        if (!in_array($res['code'], $allowedCodes, true)) {
            throw new RuntimeException("SMTP unexpected response ({$res['code']}): {$res['text']}");
        }
        return $res;
    };

    $write = static function (string $cmd) use ($socket): void {
        if (fwrite($socket, $cmd . "\r\n") === false) {
            throw new RuntimeException('SMTP write failed.');
        }
    };

    try {
        $expect([220]);

        $ehloHost = preg_replace('/[^a-zA-Z0-9.\-]/', '', $_SERVER['SERVER_NAME'] ?? 'localhost') ?: 'localhost';
        $write("EHLO {$ehloHost}");
        $expect([250]);

        if ($port === 587) {
            $write('STARTTLS');
            $expect([220]);
            $cryptoOk = @stream_socket_enable_crypto(
                $socket,
                true,
                STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT
            );
            if ($cryptoOk !== true) {
                throw new RuntimeException('Failed to establish TLS encryption.');
            }
            $write("EHLO {$ehloHost}");
            $expect([250]);
        }

        $write('AUTH LOGIN');
        $expect([334]);
        $write(base64_encode($user));
        $expect([334]);
        $write(base64_encode($pass));
        $expect([235]);

        $write("MAIL FROM:<{$fromEmail}>");
        $expect([250]);
        $write("RCPT TO:<{$toEmail}>");
        $expect([250, 251]);

        $write('DATA');
        $expect([354]);

        $boundary = 'bnd_' . bin2hex(random_bytes(12));
        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . encode_mime_header($fromName) . " <{$fromEmail}>",
            'To: ' . encode_mime_header($toName) . " <{$toEmail}>",
            'Reply-To: ' . encode_mime_header($replyToName) . " <{$replyToEmail}>",
            'Subject: ' . encode_mime_header($subject),
            'MIME-Version: 1.0',
            "Content-Type: multipart/alternative; boundary=\"{$boundary}\"",
        ];

        $messageBody = implode("\r\n", $headers) . "\r\n\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($textBody)) . "\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($htmlBody)) . "\r\n"
            . "--{$boundary}--";

        // Normalize CRLF and apply RFC 5321 dot-stuffing
        $messageBody = preg_replace("/\r\n|\r|\n/", "\r\n", $messageBody) ?? $messageBody;
        $messageBody = preg_replace('/^\./m', '..', $messageBody) ?? $messageBody;

        $write($messageBody . "\r\n.");
        $expect([250]);

        $write('QUIT');
        fclose($socket);
        return ['ok' => true];
    } catch (Throwable $e) {
        @fclose($socket);
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(['success' => false, 'message' => 'Method not allowed.'], 405, $wantsJson);
}

$input = $_POST;
if (empty($input)) {
    $raw = file_get_contents('php://input');
    if ($raw !== false && $raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $input = $decoded;
        }
    }
}

$name     = trim((string)($input['name'] ?? ''));
$email    = trim((string)($input['email'] ?? ''));
$message  = trim((string)($input['message'] ?? ($input['requirement'] ?? '')));
$honeypot = trim((string)($input['_honey'] ?? ''));

if ($honeypot !== '') {
    respond(['success' => true, 'message' => 'Thank you — your inquiry was received.'], 200, $wantsJson);
}

if (mb_strlen($name) < 2) {
    respond(['success' => false, 'message' => 'Please enter your name (at least 2 characters).'], 422, $wantsJson);
}

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(['success' => false, 'message' => 'Please enter a valid email address.'], 422, $wantsJson);
}

if (mb_strlen($message) < 5) {
    respond(['success' => false, 'message' => 'Please share a few details about your requirement.'], 422, $wantsJson);
}

$safeName  = clean_header_value($name);
$safeEmail = clean_header_value($email);
$subject   = 'New Portfolio Requirement from ' . $safeName;

$tz = new DateTimeZone('Asia/Kolkata');
$submittedAt = (new DateTimeImmutable('now', $tz))->format('d M Y, h:i A T');

$textBody = "New Portfolio Contact Submission\n"
    . "================================\n"
    . "Name: {$safeName}\n"
    . "Email: {$safeEmail}\n"
    . "Submitted: {$submittedAt}\n\n"
    . "Requirement / Message:\n{$message}\n";

$escapedName = htmlspecialchars($safeName, ENT_QUOTES, 'UTF-8');
$escapedEmail = htmlspecialchars($safeEmail, ENT_QUOTES, 'UTF-8');
$escapedMsg = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
$escapedTime = htmlspecialchars($submittedAt, ENT_QUOTES, 'UTF-8');

$htmlBody = <<<HTML
<!doctype html>
<html>
<body style="margin:0;padding:24px;background:#f4f7fb;font-family:Inter,Arial,sans-serif;color:#0f172a;">
  <div style="max-width:580px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;">
    <div style="padding:20px 24px;background:linear-gradient(135deg,#2563eb,#7c3aed);color:#ffffff;">
      <p style="margin:0;font-size:12px;letter-spacing:0.12em;text-transform:uppercase;opacity:0.9;">Portfolio Inquiry</p>
      <h2 style="margin:6px 0 0;font-size:20px;">New Requirement from {$escapedName}</h2>
    </div>
    <div style="padding:24px;">
      <table style="width:100%;border-collapse:collapse;margin-bottom:18px;">
        <tr>
          <td style="padding:8px 0;color:#64748b;width:110px;font-size:14px;">Name</td>
          <td style="padding:8px 0;font-weight:600;font-size:14px;">{$escapedName}</td>
        </tr>
        <tr>
          <td style="padding:8px 0;color:#64748b;font-size:14px;">Email</td>
          <td style="padding:8px 0;font-size:14px;"><a href="mailto:{$escapedEmail}" style="color:#2563eb;text-decoration:none;">{$escapedEmail}</a></td>
        </tr>
        <tr>
          <td style="padding:8px 0;color:#64748b;font-size:14px;">Received</td>
          <td style="padding:8px 0;font-size:14px;">{$escapedTime}</td>
        </tr>
      </table>
      <div style="padding:16px;background:#f8fafc;border-left:4px solid #2563eb;border-radius:8px;">
        <p style="margin:0 0 8px;font-size:12px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#475569;">Requirement / Message</p>
        <p style="margin:0;font-size:15px;line-height:1.6;color:#0f172a;">{$escapedMsg}</p>
      </div>
    </div>
  </div>
</body>
</html>
HTML;

// 1. Direct authenticated SMTP (works on local XAMPP & production hosting)
if ($smtpPass !== '' && $smtpUser !== '') {
    $smtpResult = send_via_smtp([
        'host'              => $smtpHost,
        'port'              => $smtpPort,
        'user'              => $smtpUser,
        'pass'              => $smtpPass,
        'timeout'           => $smtpTimeout,
        'from_email'        => $smtpUser,
        'from_name'         => 'Portfolio Contact (' . $safeName . ')',
        'reply_to_email'    => $safeEmail,
        'reply_to_name'     => $safeName,
        'to_email'          => $recipientEmail,
        'recipient_name'    => $recipientName,
        'subject'           => $subject,
        'text_body'         => $textBody,
        'html_body'         => $htmlBody,
        'allow_self_signed' => !empty($config['allow_self_signed']),
    ]);

    if ($smtpResult['ok']) {
        $firstName = explode(' ', $safeName)[0];
        respond([
            'success' => true,
            'transport' => 'smtp',
            'message' => "Thanks {$firstName} — your requirement has been sent directly to my inbox.",
        ], 200, $wantsJson);
    }

    error_log('Portfolio SMTP failed: ' . ($smtpResult['error'] ?? 'Unknown error'));
    respond([
        'success' => false,
        'fallback' => 'formsubmit',
        'message' => 'SMTP authentication failed. Falling back to web mailer.',
    ], 503, $wantsJson);
}

// 2. Native PHP mail() only if running on a configured non-local MTA (skip Windows default localhost:25 hang)
$isUnconfiguredLocalWindows = (DIRECTORY_SEPARATOR === '\\')
    && (strtolower((string)ini_get('SMTP')) === 'localhost')
    && (trim((string)ini_get('sendmail_path')) === '');

if (!$isUnconfiguredLocalWindows) {
    $headers = [
        'From: ' . encode_mime_header('Portfolio Contact') . ' <noreply@' . clean_header_value($_SERVER['HTTP_HOST'] ?? 'localhost') . '>',
        'Reply-To: ' . encode_mime_header($safeName) . " <{$safeEmail}>",
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
    ];
    if (@mail($recipientEmail, encode_mime_header($subject), $textBody, implode("\r\n", $headers))) {
        $firstName = explode(' ', $safeName)[0];
        respond([
            'success' => true,
            'transport' => 'mail',
            'message' => "Thanks {$firstName} — your requirement has been sent.",
        ], 200, $wantsJson);
    }
}

respond([
    'success' => false,
    'fallback' => 'formsubmit',
    'message' => 'Direct PHP SMTP is not configured yet.',
], 503, $wantsJson);
