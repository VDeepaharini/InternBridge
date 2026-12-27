
<?php

// ========================================
// INTERNBRIDGE - API ROUTES
// ========================================


// CSRF token bootstrap (also used before login and registration).
$router->get('/api/csrf-token', function () {
    echo json_encode(['success' => true, 'data' => ['csrf_token' => CsrfProtection::token()]]);
});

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

// Admin Student Certificate Verification
$router->get('/api/admin/certificates', [AdminCertificateController::class, 'getCertificates']);
$router->get('/api/admin/certificates/view', [AdminCertificateController::class, 'getCertificateDetails']);
$router->get('/api/admin/certificates/download', [AdminCertificateController::class, 'downloadCertificate']);
$router->put('/api/admin/certificates/review', [AdminCertificateController::class, 'reviewCertificate']);


$router->get('/api/recommendations', function () {
    (new RecommendationController())->getRecommendations();
});

// ========================================
// STUDENT PROJECT API
// ========================================

$router->get('/api/projects', function () {
    (new StudentPortfolioController())->getProjects();
});

$router->post('/api/projects', function () {
    (new StudentPortfolioController())->addProject();
});

$router->put('/api/projects', function () {
    (new StudentPortfolioController())->updateProject();
});

$router->delete('/api/projects', function () {
    (new StudentPortfolioController())->deleteProject();
});

// ========================================
// STUDENT EXPERIENCE API
// ========================================

$router->get('/api/experiences', function () {
    (new StudentPortfolioController())->getExperiences();
});

$router->post('/api/experiences', function () {
    (new StudentPortfolioController())->addExperience();
});

$router->put('/api/experiences', function () {
    (new StudentPortfolioController())->updateExperience();
});

$router->delete('/api/experiences', function () {
    (new StudentPortfolioController())->deleteExperience();
});


// ========================================
// COMPANY AUTHENTICATION API
// ========================================

// Company registration
$router->post('/api/company/register', [
    CompanyAuthController::class,
    'register'
]);

// ========================================
// COMPANY PROFILE API
// ========================================

// Get company profile
$router->get('/api/company/profile', [
    CompanyAuthController::class,
    'getProfile'
]);

// Update company profile
$router->put('/api/company/profile', [
    CompanyAuthController::class,
    'updateProfile'
]);

// Get company verification status
$router->get('/api/company/verification-status', [
    CompanyAuthController::class,
    'getVerificationStatus'
]);

// ========================================
// COMPANY OFFICE MANAGEMENT API
// ========================================

// Add office
$router->post('/api/company/offices', [
    CompanyOfficeController::class,
    'addOffice'
]);

// Get all offices
$router->get('/api/company/offices', [
    CompanyOfficeController::class,
    'getOffices'
]);

// Update office
$router->put('/api/company/offices', [
    CompanyOfficeController::class,
    'updateOffice'
]);

// Delete office
$router->delete('/api/company/offices', [
    CompanyOfficeController::class,
    'deleteOffice'
]);


// ========================================
// COMPANY VERIFICATION DOCUMENT API
// ========================================

// Upload verification document
$router->post('/api/company/verification-documents/upload', [
    CompanyVerificationController::class,
    'uploadDocument'
]);

// List company verification documents
$router->get('/api/company/verification-documents', [
    CompanyVerificationController::class,
    'getDocuments'
]);

// Download company's own verification document
$router->get('/api/company/verification-documents/download', [
    CompanyVerificationController::class,
    'downloadDocument'
]);


// ========================================
// SUPER ADMIN VERIFICATION API
// ========================================

// List all companies or filter by status
$router->get('/api/admin/companies', [
    AdminVerificationController::class,
    'getCompanies'
]);

// List verification documents
$router->get('/api/admin/verification-documents', [
    AdminVerificationController::class,
    'getDocuments'
]);

// Download company verification document
$router->get('/api/admin/verification-documents/download', [
    AdminVerificationController::class,
    'downloadDocument'
]);

// Approve or reject verification document
$router->put('/api/admin/verification-documents/review', [
    AdminVerificationController::class,
    'reviewDocument'
]);

// Approve or reject company
$router->put('/api/admin/companies/verify', [
    AdminVerificationController::class,
    'verifyCompany'
]);

// ========================================
// COMPANY INTERNSHIP MANAGEMENT API
// ========================================

// Create internship draft
$router->post('/api/company/internships', function () { (new InternshipController)->createInternship(); });

// List company's internships
$router->get('/api/company/internships', function () { (new InternshipController)->getCompanyInternships(); });

// Update internship draft
$router->put('/api/company/internships', function () { (new InternshipController)->updateInternship(); });

// Delete internship draft
$router->delete('/api/company/internships', function () { (new InternshipController)->deleteInternship(); });

// Publish internship
$router->put('/api/company/internships/publish', function () { (new InternshipController)->publishInternship(); });

// ========================================
// PUBLIC INTERNSHIP LISTING API
// ========================================

$router->get('/api/internships', function () { (new InternshipController)->getPublishedInternships(); });

// ========================================
// APPLICATION MANAGEMENT API
// ========================================

// Student: submit application
$router->post('/api/applications', function () { (new ApplicationController)->apply(); });

// Student: view applications
$router->get('/api/applications', function () { (new ApplicationController)->getStudentApplications(); });

// Student: withdraw application
$router->put('/api/applications/withdraw', function () { (new ApplicationController)->withdraw(); });

// Student: application status history
$router->get('/api/applications/history', function () { (new ApplicationController)->getApplicationHistory(); });

// Company: view applicants
$router->get('/api/company/applications', function () { (new ApplicationController)->getCompanyApplications(); });

// Company: update applicant status
$router->put('/api/company/applications/status', function () { (new ApplicationController)->updateApplicationStatus(); });

// Company: securely download an applicant's resume
$router->get('/api/company/applications/resume', [
    ResumeController::class,
    'downloadApplicantResume'
]);

// ========================================
// ASSESSMENT MANAGEMENT API
// ========================================

// Company: create assessment
$router->post('/api/company/assessments', function () { (new AssessmentController)->createAssessment(); });

// Company: list assessments
$router->get('/api/company/assessments', function () { (new AssessmentController)->getCompanyAssessments(); });

// Company: add question and options
$router->post('/api/company/assessments/questions', function () { (new AssessmentController)->addQuestion(); });

// Company: view questions including correct answers
$router->get('/api/company/assessments/questions', function () { (new AssessmentController)->getCompanyQuestions(); });

// Company: delete question
$router->delete('/api/company/assessments/questions', function () { (new AssessmentController)->deleteQuestion(); });

// Company: publish assessment
$router->put('/api/company/assessments/publish', function () { (new AssessmentController)->publishAssessment(); });

// ========================================
// STUDENT ASSESSMENT ROUTES
// ========================================

$router->get(
    '/api/student/assessments',
    function () { (new AssessmentController)->getStudentAssessments(); }
);

$router->post(
    '/api/student/assessments/start',
    function () { (new AssessmentController)->startStudentAttempt(); }
);

$router->get(
    '/api/student/assessments/attempt',
    function () { (new AssessmentController)->getStudentAttempt(); }
);

$router->post(
    '/api/student/assessments/submit',
    function () { (new AssessmentController)->submitStudentAttempt(); }
);

$router->get(
    '/api/student/assessments/results',
    function () { (new AssessmentController)->getStudentAssessmentResults(); }
);


// ========================================
// COMPANY ASSESSMENT RESULTS
// ========================================

$router->get(
    '/api/company/assessments/results',
    function () { (new AssessmentController)->getCompanyAssessmentResults(); }
);

$router->get(
    '/api/company/assessments/answers',
    function () { (new AssessmentController)->getCompanyAssessmentAnswers(); }
);

$router->put(
    '/api/company/assessments/evaluate-answer',
    function () { (new AssessmentController)->evaluateTextAnswer(); }
);

// ========================================
// COMPANY: COMPLETE CANDIDATE EVALUATION
// GET /api/company/applications/candidate?id=1
// ========================================

$router->get('/api/company/applications/candidate', function () { (new CandidateEvaluationController)->getCandidateEvaluation(); });

// COMPANY: CANDIDATE RANKING
$router->post('/api/company/applications/rank', function () { (new CandidateRankingController)->generateRankings(); });

$router->get('/api/company/applications/rankings', function () { (new CandidateRankingController)->getRankings(); });

// SUPER ADMIN: STUDENT MANAGEMENT

$router->get('/api/admin/students', [
    AdminManagementController::class,
    'getStudents'
]);

$router->get('/api/admin/students/view', [
    AdminManagementController::class,
    'getStudentDetails'
]);

$router->put('/api/admin/students/status', [
    AdminManagementController::class,
    'updateStudentStatus'
]);


// SUPER ADMIN: COMPANY MANAGEMENT

$router->get('/api/admin/managed-companies', [
    AdminManagementController::class,
    'getManagedCompanies'
]);

$router->get('/api/admin/managed-companies/view', [
    AdminManagementController::class,
    'getManagedCompanyDetails'
]);

$router->put('/api/admin/managed-companies/status', [
    AdminManagementController::class,
    'updateCompanyStatus'
]);

// SUPER ADMIN: INTERNSHIP MODERATION

$router->get('/api/admin/internships', function () { (new AdminInternshipController)->getInternships(); });

$router->get('/api/admin/internships/view', function () { (new AdminInternshipController)->getInternshipDetails(); });

$router->put('/api/admin/internships/status', function () { (new AdminInternshipController)->updateInternshipStatus(); });

// SUPER ADMIN: APPLICATION MONITORING

$router->get('/api/admin/applications', function () { (new AdminApplicationController)->getApplications(); });

$router->get('/api/admin/applications/view', function () { (new AdminApplicationController)->getApplicationDetails(); });

$router->put('/api/admin/applications/status', function () { (new AdminApplicationController)->updateApplicationStatus(); });

// SUPER ADMIN DASHBOARD ANALYTICS

$router->get('/api/admin/dashboard/overview', function () { (new AdminDashboardController)->getOverview(); });

$router->get('/api/admin/dashboard/trends', function () { (new AdminDashboardController)->getTrends(); });

$router->get('/api/admin/dashboard/recent-activity', function () { (new AdminDashboardController)->getRecentActivity(); });

// SUPER ADMIN AUDIT LOGS

$router->get('/api/admin/audit-logs', function () { (new AdminAuditController)->getAuditLogs(); });

$router->get('/api/admin/audit-logs/view', function () { (new AdminAuditController)->getAuditLogDetails(); });