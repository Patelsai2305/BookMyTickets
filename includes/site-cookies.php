<?php
declare(strict_types=1);

function bmtRequestScheme(): string
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return 'https';
    }

    // Render terminates TLS at its proxy, so PHP may only see the internal HTTP connection.
    $forwardedProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';
    if (is_string($forwardedProto)) {
        $forwardedProto = strtolower(trim(explode(',', $forwardedProto, 2)[0]));
        if ($forwardedProto === 'https' || $forwardedProto === 'http') {
            return $forwardedProto;
        }
    }

    $cloudflareVisitor = $_SERVER['HTTP_CF_VISITOR'] ?? '';
    if (is_string($cloudflareVisitor)) {
        $visitorData = json_decode($cloudflareVisitor, true);
        $visitorScheme = is_array($visitorData) ? ($visitorData['scheme'] ?? '') : '';
        if ($visitorScheme === 'https' || $visitorScheme === 'http') {
            return $visitorScheme;
        }
    }

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $originParts = is_string($origin) ? parse_url($origin) : false;
    $requestParts = is_string($host) ? parse_url('http://' . $host) : false;
    $originScheme = is_array($originParts) ? strtolower((string) ($originParts['scheme'] ?? '')) : '';
    if (
        ($originScheme === 'https' || $originScheme === 'http')
        && is_array($originParts)
        && is_array($requestParts)
        && isset($originParts['host'], $requestParts['host'])
        && is_string($originParts['host'])
        && is_string($requestParts['host'])
        && strcasecmp($originParts['host'], $requestParts['host']) === 0
    ) {
        return $originScheme;
    }

    return 'http';
}

function bmtAppBasePath(): string
{
    $documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $projectRoot = realpath(dirname(__DIR__));
    if ($documentRoot === false || $projectRoot === false) {
        return '/';
    }

    $documentRoot = rtrim(str_replace('\\', '/', $documentRoot), '/');
    $projectRoot = rtrim(str_replace('\\', '/', $projectRoot), '/');
    if (strcasecmp($projectRoot, $documentRoot) === 0) {
        return '/';
    }

    $rootPrefix = $documentRoot . '/';
    if (stripos($projectRoot, $rootPrefix) !== 0) {
        return '/';
    }

    return '/' . trim(substr($projectRoot, strlen($rootPrefix)), '/') . '/';
}

function bmtCookieConsent(): array
{
    $cookieValue = $_COOKIE['bmt_cookie_consent'] ?? '';
    $choices = [
        'v1-necessary' => [false, false],
        'v1-all' => [true, true],
        'v1-custom-none' => [false, false],
        'v1-custom-preferences' => [true, false],
        'v1-custom-analytics' => [false, true],
        'v1-custom-both' => [true, true],
    ];

    if (!is_string($cookieValue) || !isset($choices[$cookieValue])) {
        return [
            'saved' => false,
            'preferences' => false,
            'analytics' => false,
        ];
    }

    return [
        'saved' => true,
        'preferences' => $choices[$cookieValue][0],
        'analytics' => $choices[$cookieValue][1],
    ];
}
