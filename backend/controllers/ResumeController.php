
<?php

require_once __DIR__ . '/../services/ResumeAIService.php';

class ResumeController
{
    private static function getStudentId(): ?int
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (
            !isset($_SESSION['user_id']) ||
            ($_SESSION['role'] ?? '') !== 'STUDENT'
        ) {
            http_response_code(401);

            echo json_encode([
                'success' => false,
                'message' => 'Please login as a student'
            ]);

            return null;
        }

        try {
            $db = Database::connect();

            $stmt = $db->prepare(
                "SELECT student_id
                 FROM student_profiles
                 WHERE user_id = :user_id"
            );

            $stmt->execute([
                ':user_id' => $_SESSION['user_id']
            ]);

            $student = $stmt->fetch();

            if (!$student) {
                http_response_code(404);

                echo json_encode([
                    'success' => false,
                    'message' => 'Student profile not found'
                ]);

                return null;
            }

            return (int) $student['student_id'];

        } catch (Throwable $e) {
            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to verify student account'
            ]);

            return null;
        }
    }


    // Extract a section between headings
    private static function extractSection(
        string $text,
        array $headings
    ): array {
        $lines = preg_split('/\r\n|\r|\n/', $text);

        $collecting = false;
        $result = [];

        $normalizedHeadings = array_map(
            fn($heading) => strtoupper(trim($heading)),
            $headings
        );

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $normalizedLine = strtoupper(
                preg_replace('/[:\s]+$/', '', $line)
            );

            if (in_array($normalizedLine, $normalizedHeadings, true)) {
                $collecting = true;
                continue;
            }

            // Stop collecting when another major section starts
            if (
                $collecting &&
                preg_match(
                    '/^(EDUCATION|SKILLS|PROJECTS|EXPERIENCE|WORK EXPERIENCE|INTERNSHIPS|CERTIFICATIONS|ACHIEVEMENTS|SUMMARY|OBJECTIVE)$/i',
                    $line
                )
            ) {
                break;
            }

            if ($collecting) {
                $result[] = $line;
            }
        }

        return $result;
    }


    // Extract basic details from resume text
    private static function extractDetails(
        string $text,
        PDO $db
    ): array {
        $name = null;
        $email = null;
        $phone = null;

        $lines = preg_split('/\r\n|\r|\n/', $text);

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line !== '') {
                $name = $line;
                break;
            }
        }

        if (
            preg_match(
                '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',
                $text,
                $matches
            )
        ) {
            $email = $matches[0];
        }

        if (
            preg_match(
                '/(?:\+?\d[\d\s().-]{7,}\d)/',
                $text,
                $matches
            )
        ) {
            $phone = trim($matches[0]);
        }

        // Match extracted skills against the master skills table
        $skillStmt = $db->query(
            "SELECT skill_name FROM skills"
        );

        $masterSkills = $skillStmt->fetchAll(PDO::FETCH_COLUMN);

        $extractedSkills = [];

        foreach ($masterSkills as $skill) {
            if (
                preg_match(
                    '/(?<![a-z0-9+#.])' .
                    preg_quote($skill, '/') .
                    '(?![a-z0-9+#.])/i',
                    $text
                )
            ) {
                $extractedSkills[] = $skill;
            }
        }

        $education = self::extractSection(
            $text,
            ['EDUCATION', 'ACADEMIC QUALIFICATIONS']
        );

        $experience = self::extractSection(
            $text,
            ['EXPERIENCE', 'WORK EXPERIENCE', 'INTERNSHIPS']
        );

        $projects = self::extractSection(
            $text,
            ['PROJECTS', 'ACADEMIC PROJECTS']
        );

        return [
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'education' => $education,
            'experience' => $experience,
            'projects' => $projects,
            'skills' => $extractedSkills
        ];
    }


    // ========================================
    // UPLOAD AND ANALYZE RESUME
    // POST /api/resume/upload
    // ========================================

    public static function uploadResume(): void
    {
        $studentId = self::getStudentId();

        if ($studentId === null) {
            return;
        }

        if (!isset($_FILES['resume'])) {
            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Please select a resume file'
            ]);

            return;
        }

        $file = $_FILES['resume'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'File upload failed'
            ]);

            return;
        }

        $maxSize = 5 * 1024 * 1024;

        if ($file['size'] <= 0 || $file['size'] > $maxSize) {
            http_response_code(413);

            echo json_encode([
                'success' => false,
                'message' => 'Resume must be between 1 byte and 5 MB'
            ]);

            return;
        }

        $originalFilename = basename($file['name']);
        $extension = strtolower(
            pathinfo($originalFilename, PATHINFO_EXTENSION)
        );

        if (!in_array($extension, ['pdf', 'docx'], true)) {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Only PDF and DOCX files are supported'
            ]);

            return;
        }

        // Validate actual uploaded file type
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($file['tmp_name']);

        $validPdf = (
            $extension === 'pdf' &&
            $mimeType === 'application/pdf'
        );

        $validDocx = (
            $extension === 'docx' &&
            in_array($mimeType, [
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/zip'
            ], true)
        );

        if (!$validPdf && !$validDocx) {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Invalid resume file format'
            ]);

            return;
        }

        $db = null;
        $storedPath = null;
        $resumeId = null;

        try {
            $db = Database::connect();

            // Store files outside the public directory
            $storageDirectory = dirname(__DIR__) .
                '/storage/resumes';

            if (
                !is_dir($storageDirectory) &&
                !mkdir($storageDirectory, 0750, true) &&
                !is_dir($storageDirectory)
            ) {
                throw new RuntimeException(
                    'Unable to create resume storage directory'
                );
            }

            $storedFilename = bin2hex(random_bytes(24)) .
                '.' . $extension;

            $absolutePath = $storageDirectory .
                '/' . $storedFilename;

            if (!move_uploaded_file(
                $file['tmp_name'],
                $absolutePath
            )) {
                throw new RuntimeException(
                    'Unable to store uploaded resume'
                );
            }

            $storedPath = $absolutePath;

            $relativePath = 'storage/resumes/' .
                $storedFilename;

            // Create resume version record
            $insert = $db->prepare(
                "INSERT INTO resume_versions (
                    student_id,
                    original_filename,
                    stored_filename,
                    file_path,
                    file_type,
                    file_size,
                    analysis_status,
                    is_current
                ) VALUES (
                    :student_id,
                    :original_filename,
                    :stored_filename,
                    :file_path,
                    :file_type,
                    :file_size,
                    'PROCESSING',
                    0
                )"
            );

            $insert->execute([
                ':student_id' => $studentId,
                ':original_filename' => $originalFilename,
                ':stored_filename' => $storedFilename,
                ':file_path' => $relativePath,
                ':file_type' => strtoupper($extension),
                ':file_size' => $file['size']
            ]);

            $resumeId = (int) $db->lastInsertId();

            // Send resume to Python AI service
            $aiService = new ResumeAIService();

            $aiResult = $aiService->analyzeResume($absolutePath);

            $resumeText = $aiResult['text'] ?? '';

            if (trim($resumeText) === '') {
                throw new RuntimeException(
                    'No readable text found in resume'
                );
            }

            // Extract basic information
            $details = self::extractDetails(
                $resumeText,
                $db
            );

            $db->beginTransaction();

            // Save parsed resume text
            $updateResume = $db->prepare(
                "UPDATE resume_versions
                 SET parsed_text = :parsed_text
                 WHERE resume_id = :resume_id
                   AND student_id = :student_id"
            );

            $updateResume->execute([
                ':parsed_text' => $resumeText,
                ':resume_id' => $resumeId,
                ':student_id' => $studentId
            ]);

            // Save extracted analysis
            $analysis = $db->prepare(
                "INSERT INTO resume_analysis (
                    resume_id,
                    extracted_name,
                    extracted_email,
                    extracted_phone,
                    extracted_education,
                    extracted_experience,
                    extracted_projects,
                    extracted_skills,
                    analysis_summary
                ) VALUES (
                    :resume_id,
                    :name,
                    :email,
                    :phone,
                    :education,
                    :experience,
                    :projects,
                    :skills,
                    :summary
                )"
            );

            $analysis->execute([
                ':resume_id' => $resumeId,
                ':name' => $details['name'],
                ':email' => $details['email'],
                ':phone' => $details['phone'],
                ':education' => json_encode(
                    $details['education'],
                    JSON_UNESCAPED_UNICODE
                ),
                ':experience' => json_encode(
                    $details['experience'],
                    JSON_UNESCAPED_UNICODE
                ),
                ':projects' => json_encode(
                    $details['projects'],
                    JSON_UNESCAPED_UNICODE
                ),
                ':skills' => json_encode(
                    $details['skills'],
                    JSON_UNESCAPED_UNICODE
                ),
                ':summary' => substr($resumeText, 0, 5000)
            ]);

            // Only mark the new resume current after successful analysis
            $oldResume = $db->prepare(
                "UPDATE resume_versions
                 SET is_current = 0
                 WHERE student_id = :student_id"
            );

            $oldResume->execute([
                ':student_id' => $studentId
            ]);

            $complete = $db->prepare(
                "UPDATE resume_versions
                 SET analysis_status = 'COMPLETED',
                     is_current = 1
                 WHERE resume_id = :resume_id
                   AND student_id = :student_id"
            );

            $complete->execute([
                ':resume_id' => $resumeId,
                ':student_id' => $studentId
            ]);

            $db->commit();

            http_response_code(201);

            echo json_encode([
                'success' => true,
                'message' => 'Resume uploaded and analyzed successfully',
                'data' => [
                    'resume_id' => $resumeId,
                    'filename' => $originalFilename,
                    'file_type' => strtoupper($extension),
                    'file_size' => (int) $file['size'],
                    'analysis_status' => 'COMPLETED',
                    'is_current' => true,
                    'extracted_details' => $details
                ]
            ]);

        } catch (Throwable $e) {
            if ($db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }

            error_log($e->getMessage());

            if ($resumeId !== null && $db instanceof PDO) {
                try {
                    $failed = $db->prepare(
                        "UPDATE resume_versions
                         SET analysis_status = 'FAILED'
                         WHERE resume_id = :resume_id
                           AND student_id = :student_id"
                    );

                    $failed->execute([
                        ':resume_id' => $resumeId,
                        ':student_id' => $studentId
                    ]);
                } catch (Throwable $updateError) {
                    error_log($updateError->getMessage());
                }
            }

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Resume upload or analysis failed'
            ]);
        }
    }

    // ========================================
// GET CURRENT RESUME
// GET /api/resume/current
// ========================================

public static function getCurrentResume(): void
{
    $studentId = self::getStudentId();

    if ($studentId === null) {
        return;
    }

    try {
        $db = Database::connect();

        $stmt = $db->prepare(
            "SELECT
                resume_id,
                original_filename,
                file_type,
                file_size,
                analysis_status,
                is_current,
                uploaded_at
             FROM resume_versions
             WHERE student_id = :student_id
               AND is_current = 1
             LIMIT 1"
        );

        $stmt->execute([
            ':student_id' => $studentId
        ]);

        $resume = $stmt->fetch();

        if (!$resume) {
            http_response_code(404);

            echo json_encode([
                'success' => false,
                'message' => 'No current resume found'
            ]);

            return;
        }

        echo json_encode([
            'success' => true,
            'message' => 'Current resume retrieved successfully',
            'data' => $resume
        ]);

    } catch (Throwable $e) {
        error_log($e->getMessage());

        http_response_code(500);

        echo json_encode([
            'success' => false,
            'message' => 'Unable to retrieve current resume'
        ]);
    }
}


// ========================================
// GET CURRENT RESUME ANALYSIS
// GET /api/resume/analysis
// ========================================

public static function getResumeAnalysis(): void
{
    $studentId = self::getStudentId();

    if ($studentId === null) {
        return;
    }

    try {
        $db = Database::connect();

        $stmt = $db->prepare(
            "SELECT
                ra.analysis_id,
                ra.resume_id,
                ra.extracted_name,
                ra.extracted_email,
                ra.extracted_phone,
                ra.extracted_education,
                ra.extracted_experience,
                ra.extracted_projects,
                ra.extracted_skills,
                ra.analysis_summary,
                ra.analyzed_at
             FROM resume_analysis ra
             INNER JOIN resume_versions rv
                ON ra.resume_id = rv.resume_id
             WHERE rv.student_id = :student_id
               AND rv.is_current = 1
             LIMIT 1"
        );

        $stmt->execute([
            ':student_id' => $studentId
        ]);

        $analysis = $stmt->fetch();

        if (!$analysis) {
            http_response_code(404);

            echo json_encode([
                'success' => false,
                'message' => 'Resume analysis not found'
            ]);

            return;
        }

        // Convert JSON database fields into PHP arrays
        $jsonFields = [
            'extracted_education',
            'extracted_experience',
            'extracted_projects',
            'extracted_skills'
        ];

        foreach ($jsonFields as $field) {
            $analysis[$field] = json_decode(
                $analysis[$field] ?? '[]',
                true
            );
        }

        echo json_encode([
            'success' => true,
            'message' => 'Resume analysis retrieved successfully',
            'data' => $analysis
        ]);

    } catch (Throwable $e) {
        error_log($e->getMessage());

        http_response_code(500);

        echo json_encode([
            'success' => false,
            'message' => 'Unable to retrieve resume analysis'
        ]);
    }
}


// ========================================
// GET RESUME VERSION HISTORY
// GET /api/resume/history
// ========================================

public static function getResumeHistory(): void
{
    $studentId = self::getStudentId();

    if ($studentId === null) {
        return;
    }

    try {
        $db = Database::connect();

        $stmt = $db->prepare(
            "SELECT
                resume_id,
                original_filename,
                file_type,
                file_size,
                analysis_status,
                is_current,
                uploaded_at
             FROM resume_versions
             WHERE student_id = :student_id
             ORDER BY uploaded_at DESC"
        );

        $stmt->execute([
            ':student_id' => $studentId
        ]);

        echo json_encode([
            'success' => true,
            'message' => 'Resume history retrieved successfully',
            'data' => $stmt->fetchAll()
        ]);

    } catch (Throwable $e) {
        error_log($e->getMessage());

        http_response_code(500);

        echo json_encode([
            'success' => false,
            'message' => 'Unable to retrieve resume history'
        ]);
    }
}


// ========================================
// DOWNLOAD RESUME
// GET /api/resume/download?id=1
// ========================================

public static function downloadResume(): void
{
    $studentId = self::getStudentId();

    if ($studentId === null) {
        return;
    }

    $resumeId = filter_input(
        INPUT_GET,
        'id',
        FILTER_VALIDATE_INT
    );

    if (!$resumeId) {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => 'Valid resume ID is required'
        ]);
        return;
    }

    try {
        $db = Database::connect();

        $stmt = $db->prepare(
            "SELECT original_filename, file_path, file_type
             FROM resume_versions
             WHERE resume_id = :resume_id
               AND student_id = :student_id
             LIMIT 1"
        );

        $stmt->execute([
            ':resume_id' => $resumeId,
            ':student_id' => $studentId
        ]);

        $resume = $stmt->fetch();

        if (!$resume) {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'message' => 'Resume not found'
            ]);
            return;
        }

        $storageDirectory = realpath(
            dirname(__DIR__) . '/storage/resumes'
        );

        $filePath = realpath(
            dirname(__DIR__) . '/' . $resume['file_path']
        );

        if (
            !$storageDirectory ||
            !$filePath ||
            !str_starts_with(
                $filePath,
                $storageDirectory . DIRECTORY_SEPARATOR
            ) ||
            !is_file($filePath)
        ) {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'message' => 'Resume file is unavailable'
            ]);
            return;
        }

        $mimeType = $resume['file_type'] === 'PDF'
            ? 'application/pdf'
            : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

        header('Content-Type: ' . $mimeType);
        header(
            'Content-Disposition: attachment; filename="' .
            str_replace('"', '', basename($resume['original_filename'])) .
            '"'
        );
        header('Content-Length: ' . filesize($filePath));
        header('X-Content-Type-Options: nosniff');

        readfile($filePath);
        exit;

    } catch (Throwable $e) {
        error_log($e->getMessage());

        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Unable to download resume'
        ]);
    }
}


    // ========================================
    // COMPANY: DOWNLOAD APPLICANT RESUME
    // GET /api/company/applications/resume?id=1
    // ========================================

    public static function downloadApplicantResume(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        // Only company administrators can access applicant resumes.
        if (
            !isset($_SESSION['user_id']) ||
            ($_SESSION['role'] ?? '') !== 'COMPANY_ADMIN'
        ) {
            http_response_code(403);

            echo json_encode([
                'success' => false,
                'message' => 'Company administrator access required'
            ]);

            return;
        }

        $applicationId = filter_input(
            INPUT_GET,
            'id',
            FILTER_VALIDATE_INT
        );

        if (!$applicationId || $applicationId <= 0) {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Valid application ID is required'
            ]);

            return;
        }

        try {
            $db = Database::connect();

            /*
             * Security checks:
             * 1. Application must exist.
             * 2. Internship must belong to the logged-in company.
             * 3. Resume must belong to the applicant.
             */
            $stmt = $db->prepare(
                "SELECT
                    rv.resume_id,
                    rv.student_id,
                    rv.original_filename,
                    rv.file_path,
                    rv.file_type
                 FROM applications a
                 INNER JOIN internships i
                    ON i.internship_id = a.internship_id
                 INNER JOIN companies c
                    ON c.company_id = i.company_id
                 INNER JOIN resume_versions rv
                    ON rv.resume_id = a.resume_id
                   AND rv.student_id = a.student_id
                 WHERE a.application_id = :application_id
                   AND c.owner_user_id = :company_user_id
                 LIMIT 1"
            );

            $stmt->execute([
                ':application_id' => $applicationId,
                ':company_user_id' => (int) $_SESSION['user_id']
            ]);

            $resume = $stmt->fetch(PDO::FETCH_ASSOC);

            // Do not reveal whether another company's application exists.
            if (!$resume) {
                http_response_code(404);

                echo json_encode([
                    'success' => false,
                    'message' => 'Application or resume not found'
                ]);

                return;
            }

            // Resolve the protected storage directory.
            $storageDirectory = realpath(
                dirname(__DIR__) . '/storage/resumes'
            );

            $filePath = realpath(
                dirname(__DIR__) . '/' . $resume['file_path']
            );

            // Prevent path traversal and unauthorized file access.
            if (
                !$storageDirectory ||
                !$filePath ||
                !str_starts_with(
                    $filePath,
                    $storageDirectory . DIRECTORY_SEPARATOR
                ) ||
                !is_file($filePath) ||
                !is_readable($filePath)
            ) {
                http_response_code(404);

                echo json_encode([
                    'success' => false,
                    'message' => 'Resume file is unavailable'
                ]);

                return;
            }

            // Allow only supported resume formats.
            $fileType = strtoupper($resume['file_type']);

            if ($fileType === 'PDF') {
                $mimeType = 'application/pdf';
            } elseif ($fileType === 'DOCX') {
                $mimeType =
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
            } else {
                http_response_code(415);

                echo json_encode([
                    'success' => false,
                    'message' => 'Unsupported resume format'
                ]);

                return;
            }

            // Sanitize the original filename for download headers.
            $filename = basename($resume['original_filename']);
            $filename = preg_replace('/[\r\n"]/', '', $filename);

            if ($filename === '') {
                $filename = 'applicant-resume.' .
                    strtolower($fileType);
            }

            // Download response.
            header('Content-Type: ' . $mimeType);
            header(
                'Content-Disposition: attachment; filename="' .
                $filename . '"'
            );
            header('Content-Length: ' . filesize($filePath));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store, private');
            header('Pragma: no-cache');

            readfile($filePath);
            exit;

        } catch (Throwable $e) {
            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to download applicant resume'
            ]);
        }
    }

}