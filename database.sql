USE internbridge;

-- 1. USERS: Login and role management
CREATE TABLE users (
    user_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    phone VARCHAR(20),
    role ENUM('STUDENT', 'COMPANY_ADMIN', 'SUPER_ADMIN') NOT NULL,
    account_status ENUM('ACTIVE', 'INACTIVE', 'SUSPENDED') DEFAULT 'ACTIVE',
    email_verified BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. STUDENT PROFILES
CREATE TABLE student_profiles (
    student_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL UNIQUE,
    date_of_birth DATE,
    gender VARCHAR(30),
    college_name VARCHAR(200),
    degree VARCHAR(100),
    department VARCHAR(100),
    graduation_year YEAR,
    current_city VARCHAR(100),
    current_state VARCHAR(100),
    current_country VARCHAR(100),
    latitude DECIMAL(10,7),
    longitude DECIMAL(10,7),
    preferred_locations TEXT,
    max_commute_distance_km DECIMAL(8,2) DEFAULT 25,
    profile_completed BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_student_user FOREIGN KEY (user_id)
        REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. STUDENT EDUCATION
CREATE TABLE student_education (
    education_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    institution VARCHAR(200) NOT NULL,
    qualification VARCHAR(150),
    field_of_study VARCHAR(150),
    start_date DATE,
    end_date DATE,
    grade VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_education_student FOREIGN KEY (student_id)
        REFERENCES student_profiles(student_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. SKILLS MASTER
CREATE TABLE skills (
    skill_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    skill_name VARCHAR(100) NOT NULL UNIQUE,
    skill_category VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 5. STUDENT SKILLS
CREATE TABLE student_skills (
    student_skill_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    skill_id BIGINT UNSIGNED NOT NULL,
    proficiency ENUM('BEGINNER', 'INTERMEDIATE', 'ADVANCED', 'EXPERT')
        DEFAULT 'BEGINNER',
    evidence_status ENUM('SELF_DECLARED', 'PENDING', 'VERIFIED', 'REJECTED')
        DEFAULT 'SELF_DECLARED',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_student_skill (student_id, skill_id),
    CONSTRAINT fk_student_skill_student FOREIGN KEY (student_id)
        REFERENCES student_profiles(student_id) ON DELETE CASCADE,
    CONSTRAINT fk_student_skill_skill FOREIGN KEY (skill_id)
        REFERENCES skills(skill_id)
) ENGINE=InnoDB;

-- 6. RESUME VERSIONS
CREATE TABLE resume_versions (
    resume_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    stored_filename VARCHAR(255) NOT NULL UNIQUE,
    file_path VARCHAR(500) NOT NULL,
    file_type ENUM('PDF', 'DOCX') NOT NULL,
    file_size BIGINT UNSIGNED,
    parsed_text LONGTEXT,
    analysis_status ENUM('PENDING', 'PROCESSING', 'COMPLETED', 'FAILED')
        DEFAULT 'PENDING',
    is_current BOOLEAN DEFAULT TRUE,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_resume_student FOREIGN KEY (student_id)
        REFERENCES student_profiles(student_id) ON DELETE CASCADE,
    INDEX idx_resume_student_current (student_id, is_current)
) ENGINE=InnoDB;

-- 7. RESUME ANALYSIS
CREATE TABLE resume_analysis (
    analysis_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    resume_id BIGINT UNSIGNED NOT NULL UNIQUE,
    extracted_name VARCHAR(150),
    extracted_email VARCHAR(150),
    extracted_phone VARCHAR(30),
    extracted_education JSON,
    extracted_experience JSON,
    extracted_projects JSON,
    extracted_skills JSON,
    analysis_summary TEXT,
    analyzed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_analysis_resume FOREIGN KEY (resume_id)
        REFERENCES resume_versions(resume_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 8. CERTIFICATES
CREATE TABLE certificates (
    certificate_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    stored_filename VARCHAR(255) NOT NULL UNIQUE,
    file_path VARCHAR(500) NOT NULL,
    issuer_name VARCHAR(200),
    certificate_title VARCHAR(200),
    certificate_number VARCHAR(150),
    issue_date DATE,
    verification_url VARCHAR(500),
    extracted_text LONGTEXT,
    verification_status ENUM(
        'PENDING', 'PROCESSING', 'VERIFIED', 'REJECTED', 'NEEDS_REVIEW'
    ) DEFAULT 'PENDING',
    verification_notes TEXT,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_certificate_student FOREIGN KEY (student_id)
        REFERENCES student_profiles(student_id) ON DELETE CASCADE,
    INDEX idx_certificate_status (verification_status)
) ENGINE=InnoDB;

-- 9. CERTIFICATE SKILLS
CREATE TABLE certificate_skills (
    certificate_skill_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    certificate_id BIGINT UNSIGNED NOT NULL,
    skill_id BIGINT UNSIGNED NOT NULL,
    CONSTRAINT fk_cert_skill_certificate FOREIGN KEY (certificate_id)
        REFERENCES certificates(certificate_id) ON DELETE CASCADE,
    CONSTRAINT fk_cert_skill_skill FOREIGN KEY (skill_id)
        REFERENCES skills(skill_id),
    UNIQUE KEY uq_certificate_skill (certificate_id, skill_id)
) ENGINE=InnoDB;

-- 10. COMPANIES
CREATE TABLE companies (
    company_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_user_id BIGINT UNSIGNED NOT NULL,
    company_name VARCHAR(200) NOT NULL,
    website VARCHAR(255),
    industry VARCHAR(150),
    description TEXT,
    logo_path VARCHAR(500),
    verification_status ENUM('PENDING', 'APPROVED', 'REJECTED')
        DEFAULT 'PENDING',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_company_owner FOREIGN KEY (owner_user_id)
        REFERENCES users(user_id),
    INDEX idx_company_verification (verification_status)
) ENGINE=InnoDB;

-- 11. COMPANY OFFICE BRANCHES
CREATE TABLE company_offices (
    office_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    office_name VARCHAR(150) NOT NULL,
    address TEXT NOT NULL,
    city VARCHAR(100) NOT NULL,
    state VARCHAR(100),
    country VARCHAR(100) NOT NULL,
    postal_code VARCHAR(20),
    latitude DECIMAL(10,7),
    longitude DECIMAL(10,7),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_office_company FOREIGN KEY (company_id)
        REFERENCES companies(company_id) ON DELETE CASCADE,
    INDEX idx_office_city (city, state, country)
) ENGINE=InnoDB;

-- 12. INTERNSHIP OFFERS
CREATE TABLE internships (
    internship_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    office_id BIGINT UNSIGNED NULL,
    title VARCHAR(200) NOT NULL,
    description LONGTEXT NOT NULL,
    responsibilities TEXT,
    eligibility TEXT,
    vacancies INT UNSIGNED DEFAULT 1,
    compensation_type ENUM('PAID', 'UNPAID', 'STIPEND') NOT NULL,
    compensation_amount DECIMAL(12,2) NULL,
    compensation_period ENUM('HOURLY', 'WEEKLY', 'MONTHLY', 'TOTAL') NULL,
    employment_type ENUM('FULL_TIME', 'PART_TIME') NOT NULL,
    work_mode ENUM('REMOTE', 'HYBRID', 'ON_SITE') NOT NULL,
    duration_weeks INT UNSIGNED,
    application_deadline DATE,
    status ENUM('DRAFT', 'PUBLISHED', 'CLOSED', 'CANCELLED')
        DEFAULT 'DRAFT',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_internship_company FOREIGN KEY (company_id)
        REFERENCES companies(company_id),
    CONSTRAINT fk_internship_office FOREIGN KEY (office_id)
        REFERENCES company_offices(office_id) ON DELETE SET NULL,
    INDEX idx_internship_status_deadline (status, application_deadline),
    INDEX idx_internship_company (company_id)
) ENGINE=InnoDB;

-- 13. INTERNSHIP REQUIRED SKILLS
CREATE TABLE internship_required_skills (
    internship_skill_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    internship_id BIGINT UNSIGNED NOT NULL,
    skill_id BIGINT UNSIGNED NOT NULL,
    importance ENUM('REQUIRED', 'PREFERRED') DEFAULT 'REQUIRED',
    UNIQUE KEY uq_internship_skill (internship_id, skill_id),
    CONSTRAINT fk_required_skill_internship FOREIGN KEY (internship_id)
        REFERENCES internships(internship_id) ON DELETE CASCADE,
    CONSTRAINT fk_required_skill_skill FOREIGN KEY (skill_id)
        REFERENCES skills(skill_id)
) ENGINE=InnoDB;

-- 14. APPLICATIONS
CREATE TABLE applications (
    application_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    internship_id BIGINT UNSIGNED NOT NULL,
    resume_id BIGINT UNSIGNED NOT NULL,
    application_status ENUM(
        'APPLIED', 'UNDER_REVIEW', 'SHORTLISTED',
        'SELECTED', 'REJECTED', 'WITHDRAWN'
    ) DEFAULT 'APPLIED',
    cover_letter TEXT,
    applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_student_internship (student_id, internship_id),
    CONSTRAINT fk_application_student FOREIGN KEY (student_id)
        REFERENCES student_profiles(student_id),
    CONSTRAINT fk_application_internship FOREIGN KEY (internship_id)
        REFERENCES internships(internship_id),
    CONSTRAINT fk_application_resume FOREIGN KEY (resume_id)
        REFERENCES resume_versions(resume_id),
    INDEX idx_application_internship_status (internship_id, application_status)
) ENGINE=InnoDB;

-- 15. APPLICATION STATUS HISTORY
CREATE TABLE application_status_history (
    history_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    application_id BIGINT UNSIGNED NOT NULL,
    old_status VARCHAR(30),
    new_status VARCHAR(30) NOT NULL,
    changed_by BIGINT UNSIGNED NULL,
    remarks TEXT,
    changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_history_application FOREIGN KEY (application_id)
        REFERENCES applications(application_id) ON DELETE CASCADE,
    CONSTRAINT fk_history_user FOREIGN KEY (changed_by)
        REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 16. AI INTERNSHIP RECOMMENDATIONS
CREATE TABLE ai_recommendations (
    recommendation_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    internship_id BIGINT UNSIGNED NOT NULL,
    match_score DECIMAL(5,2) NOT NULL,
    skill_match_score DECIMAL(5,2),
    certificate_score DECIMAL(5,2),
    project_score DECIMAL(5,2),
    experience_score DECIMAL(5,2),
    distance_km DECIMAL(10,2),
    explanation JSON,
    generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_student_recommendation (student_id, internship_id),
    CONSTRAINT fk_recommendation_student FOREIGN KEY (student_id)
        REFERENCES student_profiles(student_id) ON DELETE CASCADE,
    CONSTRAINT fk_recommendation_internship FOREIGN KEY (internship_id)
        REFERENCES internships(internship_id) ON DELETE CASCADE,
    INDEX idx_recommendation_score (student_id, match_score)
) ENGINE=InnoDB;

USE internbridge;

-- 17. INTERNSHIP ASSESSMENTS
CREATE TABLE IF NOT EXISTS internship_assessments (
    assessment_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    internship_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    duration_minutes INT UNSIGNED NOT NULL,
    total_marks DECIMAL(8,2) DEFAULT 100,
    passing_marks DECIMAL(8,2),
    status ENUM('DRAFT', 'PUBLISHED', 'CLOSED') DEFAULT 'DRAFT',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (internship_id)
        REFERENCES internships(internship_id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- 18. ASSESSMENT QUESTIONS
CREATE TABLE IF NOT EXISTS assessment_questions (
    question_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assessment_id BIGINT UNSIGNED NOT NULL,
    question_text TEXT NOT NULL,
    question_type ENUM('MCQ', 'TEXT', 'CODING') DEFAULT 'MCQ',
    marks DECIMAL(8,2) NOT NULL,
    question_order INT DEFAULT 1,

    FOREIGN KEY (assessment_id)
        REFERENCES internship_assessments(assessment_id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- 19. ASSESSMENT OPTIONS
CREATE TABLE IF NOT EXISTS assessment_options (
    option_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    question_id BIGINT UNSIGNED NOT NULL,
    option_text TEXT NOT NULL,
    is_correct BOOLEAN DEFAULT FALSE,

    FOREIGN KEY (question_id)
        REFERENCES assessment_questions(question_id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- 20. ASSESSMENT ATTEMPTS
CREATE TABLE IF NOT EXISTS assessment_attempts (
    attempt_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    assessment_id BIGINT UNSIGNED NOT NULL,
    application_id BIGINT UNSIGNED NOT NULL,
    started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    submitted_at DATETIME,
    score DECIMAL(8,2),
    attempt_status ENUM('STARTED', 'SUBMITTED', 'EVALUATED', 'EXPIRED')
        DEFAULT 'STARTED',

    FOREIGN KEY (assessment_id)
        REFERENCES internship_assessments(assessment_id),
    FOREIGN KEY (application_id)
        REFERENCES applications(application_id),
    INDEX idx_attempt_application (application_id)
) ENGINE=InnoDB;


-- 21. ASSESSMENT ANSWERS
CREATE TABLE IF NOT EXISTS assessment_answers (
    answer_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attempt_id BIGINT UNSIGNED NOT NULL,
    question_id BIGINT UNSIGNED NOT NULL,
    selected_option_id BIGINT UNSIGNED NULL,
    answer_text LONGTEXT,
    marks_awarded DECIMAL(8,2) DEFAULT 0,
    evaluated BOOLEAN DEFAULT FALSE,

    FOREIGN KEY (attempt_id)
        REFERENCES assessment_attempts(attempt_id) ON DELETE CASCADE,
    FOREIGN KEY (question_id)
        REFERENCES assessment_questions(question_id),
    FOREIGN KEY (selected_option_id)
        REFERENCES assessment_options(option_id),
    UNIQUE KEY uq_attempt_question (attempt_id, question_id)
) ENGINE=InnoDB;

-- 22. CANDIDATE RANKINGS
CREATE TABLE IF NOT EXISTS candidate_rankings (
    ranking_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    application_id BIGINT UNSIGNED NOT NULL UNIQUE,
    skill_score DECIMAL(5,2) DEFAULT 0,
    certificate_score DECIMAL(5,2) DEFAULT 0,
    project_score DECIMAL(5,2) DEFAULT 0,
    experience_score DECIMAL(5,2) DEFAULT 0,
    total_score DECIMAL(5,2) DEFAULT 0,
    ranking_explanation JSON,
    generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (application_id)
        REFERENCES applications(application_id) ON DELETE CASCADE,
    INDEX idx_candidate_score (total_score)
) ENGINE=InnoDB;

-- 23. NOTIFICATIONS
CREATE TABLE IF NOT EXISTS notifications (
    notification_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    notification_type VARCHAR(50),
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id)
        REFERENCES users(user_id) ON DELETE CASCADE,
    INDEX idx_user_notifications (user_id, is_read, created_at)
) ENGINE=InnoDB;

-- 24. COMPANY VERIFICATION DOCUMENTS
CREATE TABLE IF NOT EXISTS company_verification_documents (
    document_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    document_type VARCHAR(100) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    stored_filename VARCHAR(255) NOT NULL UNIQUE,
    file_path VARCHAR(500) NOT NULL,
    verification_status ENUM('PENDING', 'APPROVED', 'REJECTED')
        DEFAULT 'PENDING',
    review_notes TEXT,
    reviewed_by BIGINT UNSIGNED NULL,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,

    FOREIGN KEY (company_id)
        REFERENCES companies(company_id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by)
        REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 25. AUDIT LOGS
CREATE TABLE IF NOT EXISTS audit_logs (
    log_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    action VARCHAR(150) NOT NULL,
    entity_type VARCHAR(100),
    entity_id BIGINT UNSIGNED,
    details JSON,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id)
        REFERENCES users(user_id) ON DELETE SET NULL,
    INDEX idx_audit_user (user_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS student_projects (
    project_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    project_title VARCHAR(200) NOT NULL,
    description TEXT,
    technologies TEXT,
    project_url VARCHAR(500),
    start_date DATE NULL,
    end_date DATE NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_student_projects_student
        FOREIGN KEY (student_id)
        REFERENCES student_profiles(student_id)
        ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS student_experiences (
    experience_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NOT NULL,
    job_title VARCHAR(200) NOT NULL,
    organization VARCHAR(200) NOT NULL,
    employment_type VARCHAR(50),
    description TEXT,
    technologies TEXT,
    start_date DATE NULL,
    end_date DATE NULL,
    is_current TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_student_experiences_student
        FOREIGN KEY (student_id)
        REFERENCES student_profiles(student_id)
        ON DELETE CASCADE
);