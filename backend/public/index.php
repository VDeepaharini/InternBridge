
<?php

header('Content-Type: application/json; charset=utf-8');

// Allow requests from the React development server
$allowedOrigins = [
    'http://localhost:5173',
    'http://127.0.0.1:5173',
    'http://localhost:3000',
    'http://127.0.0.1:3000',
    'http://localhost:5500',
    'http://127.0.0.1:5500'
];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: $origin");
    header('Vary: Origin');
}

header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Credentials: true');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Load required classes
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../core/Router.php';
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
