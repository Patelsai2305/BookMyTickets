<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/php-session.php';
$firebaseConfig = require dirname(__DIR__) . '/config/firebase-session.php';

function bmtJsonResponse(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function bmtRequestHasSameOrigin(): bool
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $requestHost = $_SERVER['HTTP_HOST'] ?? '';
    if (!is_string($origin) || $origin === '' || !is_string($requestHost) || $requestHost === '') {
        return false;
    }

    $requestScheme = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off'
        ? 'https'
        : 'http';
    $originParts = parse_url($origin);
    $requestParts = parse_url($requestScheme . '://' . $requestHost);
    if (!is_array($originParts) || !is_array($requestParts)) {
        return false;
    }

    $originScheme = $originParts['scheme'] ?? '';
    $originHost = $originParts['host'] ?? '';
    if (!in_array($originScheme, ['http', 'https'], true) || !is_string($originHost)) {
        return false;
    }

    $originPort = $originParts['port'] ?? ($originScheme === 'https' ? 443 : 80);
    $requestPort = $requestParts['port'] ?? ($requestScheme === 'https' ? 443 : 80);

    return $originScheme === $requestScheme
        && strcasecmp($originHost, (string) ($requestParts['host'] ?? '')) === 0
        && $originPort === $requestPort;
}

function bmtDecodeJwtPart(string $part): ?array
{
    $base64 = strtr($part, '-_', '+/');
    $padding = strlen($base64) % 4;
    if ($padding !== 0) {
        $base64 .= str_repeat('=', 4 - $padding);
    }

    $decoded = base64_decode($base64, true);
    if (!is_string($decoded)) {
        return null;
    }

    $value = json_decode($decoded, true);
    return is_array($value) ? $value : null;
}

function bmtFirebaseSigningCertificates(): ?array
{
    $curl = curl_init('https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com');
    if ($curl === false) {
        return null;
    }

    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $response = curl_exec($curl);
    $httpStatus = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if (!is_string($response) || $httpStatus !== 200) {
        error_log('Firebase signing certificate request failed.');
        curl_close($curl);
        return null;
    }

    curl_close($curl);
    $certificates = json_decode($response, true);
    return is_array($certificates) ? $certificates : null;
}

function bmtVerifyFirebaseIdToken(string $token, string $projectId): ?array
{
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return null;
    }

    $header = bmtDecodeJwtPart($parts[0]);
    $claims = bmtDecodeJwtPart($parts[1]);
    $signature = base64_decode(strtr($parts[2] . str_repeat('=', (4 - strlen($parts[2]) % 4) % 4), '-_', '+/'), true);
    if (
        !is_array($header)
        || !is_array($claims)
        || !is_string($signature)
        || ($header['alg'] ?? '') !== 'RS256'
        || !is_string($header['kid'] ?? null)
    ) {
        return null;
    }

    $certificates = bmtFirebaseSigningCertificates();
    $certificate = $certificates[$header['kid']] ?? null;
    if (!is_string($certificate)) {
        return null;
    }

    $publicKey = openssl_pkey_get_public($certificate);
    if ($publicKey === false) {
        return null;
    }

    $signedData = $parts[0] . '.' . $parts[1];
    $signatureValid = openssl_verify($signedData, $signature, $publicKey, OPENSSL_ALGO_SHA256) === 1;
    if (!$signatureValid) {
        return null;
    }

    $now = time();
    $uid = $claims['sub'] ?? '';
    $email = $claims['email'] ?? '';
    if (
        ($claims['iss'] ?? '') !== 'https://securetoken.google.com/' . $projectId
        || ($claims['aud'] ?? '') !== $projectId
        || !is_int($claims['exp'] ?? null)
        || $claims['exp'] <= $now
        || !is_int($claims['iat'] ?? null)
        || $claims['iat'] > $now + 60
        || !is_int($claims['auth_time'] ?? null)
        || $claims['auth_time'] > $now + 60
        || !is_string($uid)
        || $uid === ''
        || strlen($uid) > 128
        || !is_string($email)
        || filter_var($email, FILTER_VALIDATE_EMAIL) === false
        || ($claims['email_verified'] ?? false) !== true
    ) {
        return null;
    }

    return [
        'uid' => $uid,
        'email' => $email,
        'auth_time' => $claims['auth_time'],
    ];
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'GET') {
    if (!isset($_COOKIE[BMT_PHP_SESSION_NAME])) {
        bmtJsonResponse(200, ['authenticated' => false]);
    }

    bmtStartPhpSession();
    if (!bmtIsActivePhpSession()) {
        bmtJsonResponse(200, ['authenticated' => false]);
    }

    bmtJsonResponse(200, [
        'authenticated' => true,
        'uid' => $_SESSION['firebase_uid'],
        'expiresAt' => $_SESSION['expires_at'],
    ]);
}

if ($method !== 'POST') {
    header('Allow: GET, POST');
    bmtJsonResponse(405, ['error' => 'Method not allowed.']);
}

if (!bmtRequestHasSameOrigin()) {
    bmtJsonResponse(403, ['error' => 'The request origin could not be verified.']);
}

$contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
if (strpos($contentType, 'application/json') !== 0) {
    bmtJsonResponse(415, ['error' => 'Expected a JSON request.']);
}

$requestBody = file_get_contents('php://input');
$requestData = is_string($requestBody) ? json_decode($requestBody, true) : null;
if (!is_array($requestData)) {
    bmtJsonResponse(400, ['error' => 'Invalid request body.']);
}

$action = $requestData['action'] ?? '';
if ($action === 'logout') {
    try {
        bmtClearPhpSession();
    } catch (RuntimeException $error) {
        error_log('PHP session logout failed.');
        bmtJsonResponse(500, ['error' => 'Unable to end the server session.']);
    }

    bmtJsonResponse(200, ['authenticated' => false]);
}

if ($action !== 'login') {
    bmtJsonResponse(400, ['error' => 'Invalid session action.']);
}

$idToken = $requestData['idToken'] ?? '';
if (!is_string($idToken) || $idToken === '' || strlen($idToken) > 8192) {
    bmtJsonResponse(400, ['error' => 'A valid sign-in token is required.']);
}

$identity = bmtVerifyFirebaseIdToken($idToken, (string) ($firebaseConfig['project_id'] ?? ''));
if ($identity === null) {
    bmtJsonResponse(401, ['error' => 'The sign-in could not be verified. Please sign in again.']);
}

try {
    bmtStartPhpSession();
    $sameUser = ($_SESSION['firebase_uid'] ?? '') === $identity['uid']
        && is_int($_SESSION['expires_at'] ?? null)
        && $_SESSION['expires_at'] > time();

    if (!$sameUser && !session_regenerate_id(true)) {
        throw new RuntimeException('Unable to rotate the session identifier.');
    }

    if (!$sameUser) {
        $_SESSION = [];
        $_SESSION['created_at'] = time();
    }

    $_SESSION['firebase_uid'] = $identity['uid'];
    $_SESSION['email'] = $identity['email'];
    $_SESSION['email_verified'] = true;
    $_SESSION['auth_time'] = $identity['auth_time'];
    $_SESSION['expires_at'] = time() + BMT_PHP_SESSION_TTL;
} catch (RuntimeException $error) {
    error_log('PHP session creation failed.');
    bmtJsonResponse(500, ['error' => 'Unable to create the server session.']);
}

bmtJsonResponse(200, [
    'authenticated' => true,
    'uid' => $identity['uid'],
    'expiresAt' => $_SESSION['expires_at'],
]);
