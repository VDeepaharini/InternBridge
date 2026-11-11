
<?php

// ========================================
// INTERNBRIDGE - API ROUTES
// ========================================


// 1. HEALTH CHECK
$router->get('/api/health', [
    ApiController::class,
    'health'
]);


// 2. STUDENT REGISTRATION
$router->post('/api/register', [
    StudentController::class,
    'register'
]);


// 3. USER LOGIN
$router->post('/api/login', [
    AuthController::class,
    'login'
]);


// 4. USER LOGOUT
$router->post('/api/logout', [
    AuthController::class,
    'logout'
]);


// 5. GET STUDENT PROFILE
$router->get('/api/profile', [
    ProfileController::class,
    'getProfile'
]);


// 6. UPDATE STUDENT PROFILE
$router->put('/api/profile', [
    ProfileController::class,
    'updateProfile'
]);


// 7. ADD EDUCATION
$router->post('/api/profile/education', [
    ProfileController::class,
    'addEducation'
]);


// 8. GET EDUCATION RECORDS
$router->get('/api/profile/education', [
    ProfileController::class,
    'getEducation'
]);


// ========================================
// STUDENT SKILLS API
// ========================================

// Add a skill
$router->post('/api/skills', [
    SkillController::class,
    'addSkill'
]);

// View student skills
$router->get('/api/skills', [
    SkillController::class,
    'getSkills'
]);

// Update skill proficiency
$router->put('/api/skills', [
    SkillController::class,
    'updateSkill'
]);

// Delete a student skill
$router->delete('/api/skills', [
    SkillController::class,
    'deleteSkill'
]);

// ========================================
// STUDENT RESUME API
// ========================================

$router->post('/api/resume/upload', [
    ResumeController::class,
    'uploadResume'
]);

// Get current resume
$router->get('/api/resume/current', [
    ResumeController::class,
    'getCurrentResume'
]);

// Get current resume analysis
$router->get('/api/resume/analysis', [
    ResumeController::class,
    'getResumeAnalysis'
]);

// Get all resume versions
$router->get('/api/resume/history', [
    ResumeController::class,
    'getResumeHistory'
]);

$router->get('/api/resume/download', [
    ResumeController::class,
    'downloadResume'
]);

// ========================================
// CERTIFICATE UPLOAD API
// ========================================

$router->post('/api/certificates/upload', [
    CertificateController::class,
    'uploadCertificate'
]);

$router->get('/api/certificates', [
    CertificateController::class,
    'getCertificates'
]);

$router->get('/api/certificates/view', [
    CertificateController::class,
    'getCertificateDetails'
]);

$router->delete('/api/certificates/delete', [
    CertificateController::class,
    'deleteCertificate'
]);