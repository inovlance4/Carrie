<?php
declare(strict_types=1);

const CONTACT_MAILBOX = 'hello@souljourneywithcarrie.com';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, string $message): void
{
    http_response_code($status);
    echo json_encode(['success' => $status === 200, 'message' => $message]);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, 'method_not_allowed');
}

if (!in_array($_SERVER['HTTP_ORIGIN'] ?? '', ['https://souljourneywithcarrie.com', 'https://www.souljourneywithcarrie.com'], true)) {
    respond(403, 'origin_not_allowed');
}

$body = file_get_contents('php://input', false, null, 0, 32769);
if ($body === false || strlen($body) > 32768) {
    respond(413, 'request_too_large');
}
$input = json_decode($body, true);
if (!is_array($input)) {
    respond(400, 'invalid_request');
}

function field(array $input, string $key): string
{
    return is_string($input[$key] ?? null) ? trim($input[$key]) : '';
}

$name = field($input, 'name');
$email = field($input, 'email');
$topic = field($input, 'topic');
$message = field($input, 'message');
$topics = ['Private sessions', 'Oracle and spiritual experiences', 'REALity Shift Academy', 'Something else'];
if ($name === '' || strlen($name) > 480 || strlen($email) > 254 ||
    preg_match('/[\r\n]/', $email) || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !in_array($topic, $topics, true) || $message === '' || strlen($message) > 12000) {
    respond(422, 'invalid_fields');
}

$passwordFile = dirname(__DIR__, 2) . '/carrie-contact-smtp.secret';
$password = getenv('CONTACT_SMTP_PASSWORD');
if (!$password && is_readable($passwordFile)) {
    $password = rtrim((string) file_get_contents($passwordFile), "\r\n");
}
if (!$password || !function_exists('curl_init')) {
    respond(503, 'mail_unavailable');
}

$consent = field($input, 'marketing_email_consent') === 'Yes, I consent to promotional email' ? 'Yes' : 'No';
$text = "Name: $name\nEmail: $email\nTopic: $topic\nPromotional email opt-in: $consent\n\n$message";
$payload = implode("\r\n", [
    'Date: ' . date(DATE_RFC2822),
    'From: Soul Journey Healing <' . CONTACT_MAILBOX . '>',
    'To: <' . CONTACT_MAILBOX . '>',
    'Reply-To: <' . $email . '>',
    'Subject: New Soul Journey Healing inquiry',
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: base64',
    '',
    chunk_split(base64_encode($text)),
]);
$stream = fopen('php://temp', 'w+');
fwrite($stream, $payload);
rewind($stream);

$request = curl_init('smtps://smtp.hostinger.com:465');
curl_setopt_array($request, [
    CURLOPT_USERNAME => CONTACT_MAILBOX,
    CURLOPT_PASSWORD => $password,
    CURLOPT_MAIL_FROM => CONTACT_MAILBOX,
    CURLOPT_MAIL_RCPT => [CONTACT_MAILBOX],
    CURLOPT_UPLOAD => true,
    CURLOPT_INFILE => $stream,
    CURLOPT_INFILESIZE => strlen($payload),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_TIMEOUT => 12,
]);
$result = curl_exec($request);
$smtpStatus = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
curl_close($request);
fclose($stream);
if ($result === false || $smtpStatus < 200 || $smtpStatus >= 300) {
    respond(502, 'delivery_unconfirmed');
}
respond(200, 'accepted');
