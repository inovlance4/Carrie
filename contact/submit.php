<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, string $message): void
{
    http_response_code($status);
    echo json_encode(['success' => $status === 200, 'message' => $message]);
    exit;
}

function postForm(string $url, array $fields, bool $json = false): ?array
{
    $headers = ['Accept: application/json', 'Content-Type: ' . ($json ? 'application/json' : 'application/x-www-form-urlencoded')];
    if ($json) {
        $headers[] = 'Origin: https://souljourneywithcarrie.com';
        $headers[] = 'Referer: https://souljourneywithcarrie.com/contact/';
    }
    $request = curl_init($url);
    curl_setopt_array($request, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $json ? json_encode($fields) : http_build_query($fields),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => $json ? 14 : 5,
    ]);
    $body = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_HTTP_CODE);
    curl_close($request);
    if (!is_string($body) || $status < 200 || $status >= 300) {
        return null;
    }
    $data = json_decode($body, true);
    return is_array($data) ? $data : null;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, 'method_not_allowed');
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
$token = field($input, 'g-recaptcha-response');
$topics = ['Private sessions', 'Oracle and spiritual experiences', 'REALity Shift Academy', 'Something else'];
if ($name === '' || strlen($name) > 480 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !in_array($topic, $topics, true) || $message === '' || strlen($message) > 12000) {
    respond(422, 'invalid_fields');
}
if ($token === '' || strlen($token) > 8000) {
    respond(422, 'captcha_failed');
}

$secret = getenv('RECAPTCHA_SECRET');
$secretFile = dirname(__DIR__, 2) . '/carrie-recaptcha.secret';
if (!$secret && is_readable($secretFile)) {
    $secret = trim((string) file_get_contents($secretFile));
}
if (!$secret || !function_exists('curl_init')) {
    respond(503, 'verification_unavailable');
}

$check = postForm('https://www.google.com/recaptcha/api/siteverify', ['secret' => $secret, 'response' => $token]);
if (!$check || array_intersect($check['error-codes'] ?? [], ['invalid-input-secret', 'missing-input-secret'])) {
    respond(503, 'verification_unavailable');
}
if (($check['success'] ?? false) !== true ||
    !in_array($check['hostname'] ?? '', ['souljourneywithcarrie.com', 'www.souljourneywithcarrie.com'], true)) {
    respond(422, 'captcha_failed');
}

$consent = field($input, 'marketing_email_consent');
$delivery = postForm('https://formsubmit.co/ajax/souljourneywithcarrie@gmail.com', [
    'name' => $name,
    'email' => $email,
    'topic' => $topic,
    'message' => $message,
    'marketing_email_consent' => $consent === 'Yes, I consent to promotional email' ? $consent : 'No',
    '_subject' => 'New Soul Journey Healing inquiry',
    '_template' => 'table',
    '_captcha' => 'false',
    '_url' => 'https://souljourneywithcarrie.com/contact/',
], true);
if (!in_array($delivery['success'] ?? null, [true, 'true'], true)) {
    respond(502, 'delivery_unconfirmed');
}
respond(200, 'accepted');
