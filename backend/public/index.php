
<?php

header('Content-Type: application/json; charset=utf-8');
set_exception_handler(static function (Throwable $exception): void {
    error_log('Unhandled API exception: ' . $exception->getMessage());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(['success' => false, 'message' => 'An internal server error occurred.']);
});

// Environment-specific CORS and session-cookie policy.
$environment = strtolower((string) (getenv('APP_ENV') ?: 'development'));
$isProduction = $environment === 'production';
$allowedOrigins = array_values(array_filter(array_map('trim', explode(',', (string) (getenv('APP_FRONTEND_ORIGINS') ?: 'http://localhost,http://127.0.0.1,http://localhost:5500,http://127.0.0.1:5500')))));
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Credentials: true');
}
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-CSRF-Token, X-Internal-Service-Token');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    if ($origin !== '' && !in_array($origin, $allowedOrigins, true)) {
        http_response_code(403);
        exit;
    }
    http_response_code(204);
    exit;
}

$directHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
$trustedProxyHttps = getenv('APP_TRUST_PROXY') === '1'
    && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
$isHttps = $directHttps || $trustedProxyHttps;
$secureCookies = $isProduction || $isHttps;
if ($isProduction) { ini_set('display_errors', '0'); }
if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secureCookies,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Idle session expiry (30 minutes).
$now = time();
if (isset($_SESSION['_last_activity']) && ($now - (int) $_SESSION['_last_activity']) > 1800) {
    $_SESSION = [];
    session_regenerate_id(true);
}
$_SESSION['_last_activity'] = $now;

// Optional HTTPS enforcement behind a correctly configured TLS proxy/web server.
if ($isProduction && getenv('APP_FORCE_HTTPS') === '1') {
    $forwardedHttps = getenv('APP_TRUST_PROXY') === '1' && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    if (!$isHttps && !$forwardedHttps) {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($host !== '' && !preg_match('/[\r\n]/', $host)) {
            header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 308);
            exit;
        }
        http_response_code(400);
        exit;
    }
}

// Load required classes
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/Router.php';
require_once __DIR__ . '/../core/CsrfProtection.php';
require_once __DIR__ . '/../controllers/ApiController.php';
require_once __DIR__ . '/../controllers/StudentController.php';
require_once __DIR__ . '/../controllers/AuthController.php';
require_once __DIR__ . '/../controllers/ProfileController.php';
require_once __DIR__ . '/../controllers/SkillController.php';
require_once __DIR__ . '/../controllers/ResumeController.php';
require_once __DIR__ . '/../controllers/CertificateController.php';
require_once __DIR__ . '/../controllers/RecommendationController.php';
require_once __DIR__ . '/../controllers/StudentPortfolioController.php';
require_once __DIR__ . '/../controllers/CompanyAuthController.php';
require_once __DIR__ . '/../controllers/CompanyOfficeController.php';
require_once __DIR__ . '/../controllers/CompanyVerificationController.php';
require_once __DIR__ . '/../controllers/AdminVerificationController.php';
require_once __DIR__ . '/../controllers/CompanyVerificationController.php';
require_once __DIR__ . '/../controllers/AdminVerificationController.php';
require_once __DIR__ . '/../controllers/AdminCertificateController.php';
require_once __DIR__ . '/../controllers/InternshipController.php';
require_once __DIR__ . '/../controllers/InternshipController.php';
require_once __DIR__ . '/../controllers/ApplicationController.php';
require_once __DIR__ . '/../controllers/AssessmentController.php';
require_once __DIR__ . '/../controllers/CandidateEvaluationController.php';
require_once __DIR__ . '/../controllers/CandidateRankingController.php';
require_once __DIR__ . '/../controllers/AdminManagementController.php';
require_once __DIR__ . '/../controllers/AdminInternshipController.php';
require_once __DIR__ . '/../controllers/AdminApplicationController.php';
require_once __DIR__ . '/../controllers/AdminDashboardController.php';
require_once __DIR__ . '/../controllers/AdminAuditController.php';

// Create router
$router = new Router();

// Load API routes
require_once __DIR__ . '/../routes/api.php';

// Get request details
$method = $_SERVER['REQUEST_METHOD'];

$requestUri = parse_url(
    $_SERVER['REQUEST_URI'],
    PHP_URL_PATH
);

// Remove the application base path
$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');

$path = substr($requestUri, strlen($basePath));

if ($path === false || $path === '') {
    $path = '/';
}

$path = '/' . trim($path, '/');

// Dispatch request
$router->dispatch($method, $path);
