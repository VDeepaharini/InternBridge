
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

// Admin Student Certificate Verification
$router->get('/api/admin/certificates', [AdminCertificateController::class, 'getCertificates']);
$router->get('/api/admin/certificates/view', [AdminCertificateController::class, 'getCertificateDetails']);
$router->get('/api/admin/certificates/download', [AdminCertificateController::class, 'downloadCertificate']);
$router->put('/api/admin/certificates/review', [AdminCertificateController::class, 'reviewCertificate']);


$recommendationController = new RecommendationController();

$router->get('/api/recommendations', function () use ($recommendationController) {
    $recommendationController->getRecommendations();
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

$internshipController = new InternshipController();

// Create internship draft
$router->post('/api/company/internships', [
    $internshipController,
    'createInternship'
]);

// List company's internships
$router->get('/api/company/internships', [
    $internshipController,
    'getCompanyInternships'
]);

// Update internship draft
$router->put('/api/company/internships', [
    $internshipController,
    'updateInternship'
]);

// Delete internship draft
$router->delete('/api/company/internships', [
    $internshipController,
    'deleteInternship'
]);

// Publish internship
$router->put('/api/company/internships/publish', [
    $internshipController,
    'publishInternship'
]);

// ========================================
// PUBLIC INTERNSHIP LISTING API
// ========================================

$router->get('/api/internships', [
    $internshipController,
    'getPublishedInternships'
]);

// ========================================
// APPLICATION MANAGEMENT API
// ========================================

$applicationController = new ApplicationController();

// Student: submit application
$router->post('/api/applications', [
    $applicationController,
    'apply'
]);

// Student: view applications
$router->get('/api/applications', [
    $applicationController,
    'getStudentApplications'
]);

// Student: withdraw application
$router->put('/api/applications/withdraw', [
    $applicationController,
    'withdraw'
]);

// Student: application status history
$router->get('/api/applications/history', [
    $applicationController,
    'getApplicationHistory'
]);

// Company: view applicants
$router->get('/api/company/applications', [
    $applicationController,
    'getCompanyApplications'
]);

// Company: update applicant status
$router->put('/api/company/applications/status', [
    $applicationController,
    'updateApplicationStatus'
]);

// Company: securely download an applicant's resume
$router->get('/api/company/applications/resume', [
    ResumeController::class,
    'downloadApplicantResume'
]);

// ========================================
// ASSESSMENT MANAGEMENT API
// ========================================

$assessmentController = new AssessmentController();

// Company: create assessment
$router->post('/api/company/assessments', [
    $assessmentController,
    'createAssessment'
]);

// Company: list assessments
$router->get('/api/company/assessments', [
    $assessmentController,
    'getCompanyAssessments'
]);

// Company: add question and options
$router->post('/api/company/assessments/questions', [
    $assessmentController,
    'addQuestion'
]);

// Company: view questions including correct answers
$router->get('/api/company/assessments/questions', [
    $assessmentController,
    'getCompanyQuestions'
]);

// Company: delete question
$router->delete('/api/company/assessments/questions', [
    $assessmentController,
    'deleteQuestion'
]);

// Company: publish assessment
$router->put('/api/company/assessments/publish', [
    $assessmentController,
    'publishAssessment'
]);

// ========================================
// STUDENT ASSESSMENT ROUTES
// ========================================

$router->get(
    '/api/student/assessments',
    [$assessmentController, 'getStudentAssessments']
);

$router->post(
    '/api/student/assessments/start',
    [$assessmentController, 'startStudentAttempt']
);

$router->get(
    '/api/student/assessments/attempt',
    [$assessmentController, 'getStudentAttempt']
);

$router->post(
    '/api/student/assessments/submit',
    [$assessmentController, 'submitStudentAttempt']
);

$router->get(
    '/api/student/assessments/results',
    [$assessmentController, 'getStudentAssessmentResults']
);


// ========================================
// COMPANY ASSESSMENT RESULTS
// ========================================

$router->get(
    '/api/company/assessments/results',
    [$assessmentController, 'getCompanyAssessmentResults']
);

$router->get(
    '/api/company/assessments/answers',
    [$assessmentController, 'getCompanyAssessmentAnswers']
);

$router->put(
    '/api/company/assessments/evaluate-answer',
    [$assessmentController, 'evaluateTextAnswer']
);

// ========================================
// COMPANY: COMPLETE CANDIDATE EVALUATION
// GET /api/company/applications/candidate?id=1
// ========================================

$candidateEvaluationController = new CandidateEvaluationController();

$router->get('/api/company/applications/candidate', [
    $candidateEvaluationController,
    'getCandidateEvaluation'
]);

// COMPANY: CANDIDATE RANKING
$candidateRankingController = new CandidateRankingController();

$router->post('/api/company/applications/rank', [
    $candidateRankingController,
    'generateRankings'
]);

$router->get('/api/company/applications/rankings', [
    $candidateRankingController,
    'getRankings'
]);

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

$adminInternshipController = new AdminInternshipController();

$router->get('/api/admin/internships', [
    $adminInternshipController,
    'getInternships'
]);

$router->get('/api/admin/internships/view', [
    $adminInternshipController,
    'getInternshipDetails'
]);

$router->put('/api/admin/internships/status', [
    $adminInternshipController,
    'updateInternshipStatus'
]);

// SUPER ADMIN: APPLICATION MONITORING

$adminApplicationController = new AdminApplicationController();

$router->get('/api/admin/applications', [
    $adminApplicationController,
    'getApplications'
]);

$router->get('/api/admin/applications/view', [
    $adminApplicationController,
    'getApplicationDetails'
]);

$router->put('/api/admin/applications/status', [
    $adminApplicationController,
    'updateApplicationStatus'
]);

// SUPER ADMIN DASHBOARD ANALYTICS

$adminDashboardController = new AdminDashboardController();

$router->get('/api/admin/dashboard/overview', [
    $adminDashboardController,
    'getOverview'
]);

$router->get('/api/admin/dashboard/trends', [
    $adminDashboardController,
    'getTrends'
]);

$router->get('/api/admin/dashboard/recent-activity', [
    $adminDashboardController,
    'getRecentActivity'
]);

// SUPER ADMIN AUDIT LOGS

$adminAuditController = new AdminAuditController();

$router->get('/api/admin/audit-logs', [
    $adminAuditController,
    'getAuditLogs'
]);

$router->get('/api/admin/audit-logs/view', [
    $adminAuditController,
    'getAuditLogDetails'
]);