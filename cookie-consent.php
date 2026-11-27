<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/site-cookies.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode(bmtCookieConsent());
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$host = $_SERVER['HTTP_HOST'] ?? '';
$scheme = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off' ? 'https' : 'http';
$originParts = is_string($origin) ? parse_url($origin) : false;
$requestParts = is_string($host) ? parse_url($scheme . '://' . $host) : false;
$originScheme = is_array($originParts) ? ($originParts['scheme'] ?? '') : '';
$originHost = is_array($originParts) ? ($originParts['host'] ?? '') : '';
$originPort = is_array($originParts) ? ($originParts['port'] ?? ($originScheme === 'https' ? 443 : 80)) : 0;
$requestPort = is_array($requestParts) ? ($requestParts['port'] ?? ($scheme === 'https' ? 443 : 80)) : -1;
$sameOrigin = is_array($originParts)
    && is_array($requestParts)
    && $originScheme === $scheme
    && is_string($originHost)
    && strcasecmp($originHost, (string) ($requestParts['host'] ?? '')) === 0
    && $originPort === $requestPort;

if (!$sameOrigin) {
    http_response_code(403);
    exit('The request origin could not be verified.');
}

$choice = $_POST['choice'] ?? '';
$consentValue = '';
if ($choice === 'all') {
    $consentValue = 'v1-all';
} elseif ($choice === 'necessary') {
    $consentValue = 'v1-necessary';
} elseif ($choice === 'custom') {
    $preferences = ($_POST['preferences'] ?? '') === '1';
    $analytics = ($_POST['analytics'] ?? '') === '1';
    if ($preferences && $analytics) {
        $consentValue = 'v1-custom-both';
    } elseif ($preferences) {
        $consentValue = 'v1-custom-preferences';
    } elseif ($analytics) {
        $consentValue = 'v1-custom-analytics';
    } else {
        $consentValue = 'v1-custom-none';
    }
}

if ($consentValue === '') {
    http_response_code(400);
    exit('Choose a valid cookie preference.');
}

$isHttps = $scheme === 'https';
$cookieSaved = setcookie('bmt_cookie_consent', $consentValue, [
    'expires' => time() + (180 * 24 * 60 * 60),
    'path' => bmtAppBasePath(),
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);

if (!$cookieSaved) {
    http_response_code(500);
    exit('Unable to save cookie preferences.');
}

$returnTo = $_POST['return_to'] ?? bmtAppBasePath();
$returnPath = is_string($returnTo) ? parse_url($returnTo, PHP_URL_PATH) : false;
$basePath = bmtAppBasePath();
$safeReturn = is_string($returnTo)
    && !preg_match('/[\r\n\\\\]/', $returnTo)
    && strpos($returnTo, '//') !== 0
    && is_string($returnPath)
    && strpos($returnPath, $basePath) === 0;

if (!$safeReturn) {
    $returnTo = $basePath;
}

header('Location: ' . $returnTo, true, 303);
exit;
