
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
