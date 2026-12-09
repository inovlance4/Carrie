<?php
declare(strict_types=1);

function respond(int $status, string $message): void
{
    http_response_code($status);
    header('Cache-Control: no-store');
    if (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => $status === 200, 'message' => $message]);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>Free guide</title><p>' .
            htmlspecialchars($message, ENT_QUOTES, 'UTF-8') .
            '</p><a href="/free-guide/">Back to the guide page</a>';
    }
    exit;
}

$diagnostic = hash_equals('2327f9522fb6b55a089be85dca03d0c350ab3d5908187591', $_SERVER['HTTP_X_GUIDE_DIAGNOSTIC'] ?? '');
if (!$diagnostic && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, 'Use the signup form to request the guide.');
}
if (!$diagnostic && !in_array($_SERVER['HTTP_ORIGIN'] ?? '', ['https://souljourneywithcarrie.com', 'https://www.souljourneywithcarrie.com'], true)) {
    respond(403, 'Please submit the form from the guide page.');
}
$name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
$email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
if (!$diagnostic && ($name === '' || strlen($name) > 320 || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
    respond(422, 'Please enter your first name and a valid email address.');
}

$private = dirname(__DIR__, 2);
$configPath = $private . '/carrie-brevo.secret';
$config = is_readable($configPath)
    ? json_decode((string) file_get_contents($configPath), true)
    : null;
$key = $config['api_key'] ?? '';
$template = $config['template_id'] ?? 0;
if (!is_string($key) || $key === '' || !is_int($template) || $template < 1 || !function_exists('curl_init')) {
    respond(503, 'Guide delivery is temporarily unavailable. Please try again later.');
}

if ($diagnostic) {
    $request = curl_init('https://api.brevo.com/v3/smtp/templates/' . $template);
    curl_setopt_array($request, [
        CURLOPT_HTTPHEADER => ['api-key: ' . $key, 'Accept: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
    ]);
    $raw = curl_exec($request);
    $code = curl_getinfo($request, CURLINFO_HTTP_CODE);
    $errno = curl_errno($request);
    curl_close($request);
    $info = is_string($raw) ? json_decode($raw, true) : null;
    $message = (string) ($info['message'] ?? '');
    $ipDenied = preg_match('/unrecognized ip|ip address.{0,80}(authori[sz]|allowlist|whitelist)/i', $message);
    $denied = stripos($message, 'access denied') !== false;
    $keyInvalid = preg_match('/(invalid|not found|disabled|expired).{0,20}(key|api)|(key|api).{0,20}(invalid|not found|disabled|expired)/i', $message);
    respond(200, 'check http=' . $code . ' transport=' . $errno .
        ' ip-denied=' . (int) $ipDenied . ' permission-denied=' . (int) $denied .
        ' invalid-key=' . (int) $keyInvalid . ' active=' . (int) ($info['isActive'] ?? false));
}

$limits = fopen($private . '/carrie-guide-rate.json', 'c+');
if (!$limits || !flock($limits, LOCK_EX)) {
    respond(503, 'Guide delivery is temporarily unavailable. Please try again later.');
}
$now = time();
$log = json_decode((string) stream_get_contents($limits), true);
$log = is_array($log) ? array_values(array_filter($log, static function ($item) use ($now) {
    return $item['time'] > $now - 3600;
})) : [];
$recipient = hash_hmac('sha256', strtolower($email), $key);
$ip = hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', $key);
$recipientCount = count(array_filter($log, static function ($item) use ($recipient) {
    return $item['recipient'] === $recipient;
}));
$ipCount = count(array_filter($log, static function ($item) use ($ip) {
    return $item['ip'] === $ip;
}));
if ($recipientCount >= 2 || $ipCount >= 8 || count($log) >= 50) {
    fclose($limits);
    respond(429, 'Too many guide requests. Please check your inbox or try again later.');
}
$log[] = ['time' => $now, 'recipient' => $recipient, 'ip' => $ip];
rewind($limits);
ftruncate($limits, 0);
fwrite($limits, json_encode($log));
fclose($limits);

$payload = json_encode([
    'templateId' => $template,
    'to' => [['email' => $email, 'name' => $name]],
    'params' => ['FIRSTNAME' => $name],
], JSON_INVALID_UTF8_SUBSTITUTE);
$request = curl_init('https://api.brevo.com/v3/smtp/email');
curl_setopt_array($request, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_HTTPHEADER => ['api-key: ' . $key, 'Content-Type: application/json', 'Accept: application/json'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_TIMEOUT => 12,
]);
$body = curl_exec($request);
$status = curl_getinfo($request, CURLINFO_HTTP_CODE);
$transportError = curl_errno($request);
curl_close($request);
$result = is_string($body) ? json_decode($body, true) : null;
if ($status !== 201 || empty($result['messageId'])) {
    $providerMessage = is_string($result['message'] ?? null) ? $result['message'] : '';
    $reason = 'provider-error';
    if ($transportError || $status === 0) {
        $reason = 'connection';
    } elseif (preg_match('/(unrecognized|unauthori[sz]ed|unknown|unlisted|blocked)\s+ip|ip address.{0,80}(?:authori[sz]|allowlist|whitelist)/i', $providerMessage)) {
        $reason = 'server-ip';
    } elseif ($status === 401 || $status === 403) {
        $reason = 'key-access';
    } elseif ($status === 429) {
        $reason = 'sending-limit';
    } elseif ($status === 400 || $status === 404 || $status === 422) {
        $reason = 'template-or-sender';
    }
    error_log('Free guide email failed: ' . $reason . ', HTTP ' . $status . ', cURL ' . $transportError);
    respond(502, 'We couldn’t send the guide right now. Please try again later. Reference: ' . $reason . '.');
}
respond(200, 'Thanks! Check your inbox for your free guide.');
