<?php
// Safe, database-free CSRF middleware smoke test.
require_once __DIR__ . '/../../backend/core/CsrfProtection.php';
require_once __DIR__ . '/../../backend/core/Router.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$_SESSION = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
if (!CsrfProtection::validateRequest()) throw new RuntimeException('GET should not require CSRF.');
$token = CsrfProtection::token();
if (!preg_match('/^[a-f0-9]{64}$/', $token)) throw new RuntimeException('Token format invalid.');
$_SERVER['REQUEST_METHOD'] = 'POST';
unset($_SERVER['HTTP_X_CSRF_TOKEN'], $_SERVER['HTTP_ORIGIN']);
if (CsrfProtection::validateRequest()) throw new RuntimeException('Missing token was accepted.');
$_SERVER['HTTP_X_CSRF_TOKEN'] = $token;
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['HTTPS'] = 'off';
$_SERVER['HTTP_ORIGIN'] = 'http://localhost';
if (!CsrfProtection::validateRequest()) throw new RuntimeException('Valid same-origin token was rejected.');
$_SERVER['HTTP_ORIGIN'] = 'https://attacker.example';
if (CsrfProtection::validateRequest()) throw new RuntimeException('Cross-origin request was accepted.');
$_SERVER['HTTP_ORIGIN'] = 'http://localhost:9999';
if (CsrfProtection::validateRequest()) throw new RuntimeException('Cross-port request was accepted.');
$_SERVER['HTTP_ORIGIN'] = 'http://localhost';
$_SERVER['HTTP_X_CSRF_TOKEN'] = str_repeat('0', 64);
if (CsrfProtection::validateRequest()) throw new RuntimeException('Invalid token was accepted.');
// Exercise the router gate, not only the token helper.
$router = new Router();
$router->post('/mutate', function () { echo 'mutated'; });
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_ORIGIN'] = 'http://localhost';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['HTTPS'] = 'off';
$_SERVER['HTTP_X_CSRF_TOKEN'] = $token;
ob_start();
$router->dispatch('POST', '/mutate');
$validOutput = ob_get_clean();
if ($validOutput !== 'mutated') throw new RuntimeException('Router rejected a valid CSRF request.');
$_SERVER['HTTP_X_CSRF_TOKEN'] = '';
http_response_code(200);
ob_start();
$router->dispatch('POST', '/mutate');
$invalidOutput = ob_get_clean();
if (http_response_code() !== 403 || strpos($invalidOutput, 'CSRF token') === false) {
    throw new RuntimeException('Router did not reject a missing token with 403.');
}
echo "CSRF helper and router smoke tests: PASS\n";
