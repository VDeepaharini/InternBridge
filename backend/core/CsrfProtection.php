<?php

final class CsrfProtection
{
    public static function token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }

    public static function validateRequest(): bool
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return true;
        }
        $expected = $_SESSION['_csrf_token'] ?? '';
        $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!is_string($expected) || strlen($expected) !== 64 || !is_string($provided)) {
            return false;
        }
        if (!hash_equals($expected, $provided)) {
            return false;
        }
        // Reject cross-site browser submissions even if a token is accidentally leaked.
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($origin !== '') {
            $originHost = parse_url($origin, PHP_URL_HOST);
            $originScheme = strtolower((string) parse_url($origin, PHP_URL_SCHEME));
            $originPort = parse_url($origin, PHP_URL_PORT);
            $requestHost = (string) ($_SERVER['HTTP_HOST'] ?? '');
            $requestHostName = (string) preg_replace('/:\d+$/', '', $requestHost);
            $requestPort = parse_url('http://' . $requestHost, PHP_URL_PORT);
            $requestScheme = ((!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') ? 'https' : 'http');
            $forwardedProto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
            if ($forwardedProto === 'https' && getenv('APP_TRUST_PROXY') === '1') {
                $requestScheme = 'https';
            }
            $effectiveOriginPort = $originPort ?? ($originScheme === 'https' ? 443 : 80);
            $effectiveRequestPort = $requestPort ?? ($requestScheme === 'https' ? 443 : 80);
            if (!is_string($originHost) || strcasecmp($originHost, $requestHostName) !== 0
                || $originScheme !== $requestScheme || $effectiveOriginPort !== $effectiveRequestPort) {
                return false;
            }
        }
        return true;
    }
}
