
<?php

require_once __DIR__ . '/../services/CertificateAIService.php';

class CertificateController
{
    // ========================================
    // GET AUTHENTICATED STUDENT ID
    // ========================================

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

            $student = $stmt->fetch(PDO::FETCH_ASSOC);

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

    // ========================================
    // AUTOMATIC CERTIFICATE SKILL MAPPING
    // ========================================

    private static function mapCertificateSkills(
        PDO $db,
        int $certificateId,
        string $extractedText
    ): array {
        $skillQuery = $db->query(
            "SELECT skill_id, skill_name
             FROM skills"
        );

        $availableSkills = $skillQuery->fetchAll(
            PDO::FETCH_ASSOC
        );

        $mappingInsert = $db->prepare(
            "INSERT IGNORE INTO certificate_skills
             (certificate_id, skill_id)
             VALUES (:certificate_id, :skill_id)"
        );

        $matchedSkills = [];

        foreach ($availableSkills as $skill) {
            $skillName = trim($skill['skill_name']);

            if ($skillName === '') {
                continue;
            }

            $pattern = '~(?<![\p{L}\p{N}])'
                . preg_quote($skillName, '~')
                . '(?![\p{L}\p{N}])~iu';

            if (preg_match($pattern, $extractedText)) {

                $mappingInsert->execute([
                    ':certificate_id' => $certificateId,
                    ':skill_id' => $skill['skill_id']
                ]);

                $matchedSkills[] = [
                    'skill_id' => (int) $skill['skill_id'],
                    'skill_name' => $skillName
                ];
            }
        }

        return $matchedSkills;
    }

    // ========================================
    // AUTOMATIC ISSUER AND TITLE EXTRACTION
    // ========================================

    private static function extractCertificateDetails(
        string $extractedText
    ): array {

        $issuerName = null;
        $certificateTitle = null;

        // Normalize OCR text.
        $lines = preg_split(
            '/\r\n|\r|\n/',
            $extractedText
        );

        $cleanLines = [];

        foreach ($lines as $line) {

            $line = trim(
                preg_replace('/\s+/', ' ', $line)
            );

            if ($line !== '') {
                $cleanLines[] = $line;
            }
        }

        // Common certificate text to ignore.
        $ignoredPatterns = [
            '/^certificate\b/i',
            '/^this certificate\b/i',
            '/^presented to\b/i',
            '/^awarded to\b/i',
            '/^proudly presented\b/i',
            '/^for successfully\b/i',
            '/^successfully completed\b/i',
            '/^authorized signatory\b/i',
            '/^authorised signatory\b/i',
            '/^signature\b/i',
            '/^date\b/i',
            '/^issued on\b/i',
            '/^certificate number\b/i',
            '/^verification\b/i',
            '/^sample only\b/i',
            '/^not an official certificate\b/i',
            '/^internship training program\b/i'
        ];

        // STEP 1: Find explicitly labelled issuer.
        $issuerLabels = [
            'issuer',
            'issued by',
            'organization',
            'organisation',
            'company',
            'institution',
            'provider'
        ];

        foreach ($cleanLines as $line) {

            $labels = implode('|', array_map(
                fn($label) => preg_quote($label, '/'),
                $issuerLabels
            ));

            if (preg_match(
                '/^(?:' . $labels . ')\s*[:\-]\s*(.+)$/i',
                $line,
                $matches
            )) {

                $candidate = trim($matches[1]);

                if ($candidate !== '') {
                    $issuerName = $candidate;
                    break;
                }
            }
        }

        // STEP 2: Detect organization name automatically.
        if ($issuerName === null) {

            $organizationKeywords = [
                'technologies',
                'technology',
                'tech',
                'solutions',
                'systems',
                'software',
                'services',
                'company',
                'corporation',
                'corporate',
                'institute',
                'university',
                'college',
                'academy',
                'foundation',
                'limited',
                'ltd',
                'inc',
                'llp',
                'pvt',
                'school',
                'organisation',
                'organization',
                'industries',
                'consultancy',
                'consultants',
                'labs',
                'laboratories',
                'group'
            ];

            foreach ($cleanLines as $line) {

                $isIgnored = false;

                foreach ($ignoredPatterns as $pattern) {
                    if (preg_match($pattern, $line)) {
                        $isIgnored = true;
                        break;
                    }
                }

                if ($isIgnored) {
                    continue;
                }

                // Ignore very long sentences.
                if (str_word_count($line) > 8) {
                    continue;
                }

                // Ignore lines containing only numbers.
                if (preg_match('/^[\d\s\/.,-]+$/', $line)) {
                    continue;
                }

                foreach ($organizationKeywords as $keyword) {

                    $pattern = '/\b'
                        . preg_quote($keyword, '/')
                        . '\b/i';

                    if (preg_match($pattern, $line)) {

                        $issuerName = trim($line);
                        break 2;
                    }
                }
            }
        }

        // STEP 3: Fallback for organization names without suffixes.
        // Look near the beginning of the certificate.
        if ($issuerName === null) {

            $checkedLines = 0;

            foreach ($cleanLines as $line) {

                if ($checkedLines >= 5) {
                    break;
                }

                $checkedLines++;

                $isIgnored = false;

                foreach ($ignoredPatterns as $pattern) {
                    if (preg_match($pattern, $line)) {
                        $isIgnored = true;
                        break;
                    }
                }

                if ($isIgnored) {
                    continue;
                }

                // Avoid selecting personal names or long sentences.
                if (
                    str_word_count($line) <= 4 &&
                    strlen($line) >= 3 &&
                    !preg_match('/\d{2,}/', $line)
                ) {
                    $issuerName = trim($line);
                    break;
                }
            }
        }

        // STEP 4: Extract certificate title.
        foreach ($cleanLines as $line) {

            if (preg_match(
                '/^(CERTIFICATE OF [A-Z ]+|CERTIFICATE)$/i',
                $line,
                $matches
            )) {

                $certificateTitle = trim($matches[1]);
                break;
            }
        }

        return [
            'issuer_name' => $issuerName,
            'certificate_title' => $certificateTitle
        ];
    }

    // ========================================
    // UPLOAD AND ANALYZE CERTIFICATE
    // POST /api/certificates/upload
    // ========================================

    public static function uploadCertificate(): void
    {
        $studentId = self::getStudentId();

        if ($studentId === null) {
            return;
        }

        if (!isset($_FILES['certificate'])) {
            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Please select a certificate file'
            ]);

            return;
        }

        $file = $_FILES['certificate'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Certificate upload failed'
            ]);

            return;
        }

        $maxSize = 10 * 1024 * 1024;

        if ($file['size'] <= 0 || $file['size'] > $maxSize) {
            http_response_code(413);

            echo json_encode([
                'success' => false,
                'message' => 'Certificate must be between 1 byte and 10 MB'
            ]);

            return;
        }

        $originalFilename = basename($file['name']);

        $extension = strtolower(
            pathinfo($originalFilename, PATHINFO_EXTENSION)
        );

        $allowedExtensions = [
            'pdf',
            'png',
            'jpg',
            'jpeg'
        ];

        if (!in_array($extension, $allowedExtensions, true)) {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Only PDF, PNG, JPG and JPEG files are supported'
            ]);

            return;
        }

        // Validate actual MIME type.
        $finfo = new finfo(FILEINFO_MIME_TYPE);

        $mimeType = $finfo->file($file['tmp_name']);

        $validTypes = [
            'pdf' => ['application/pdf'],
            'png' => ['image/png'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg']
        ];

        if (
            !in_array(
                $mimeType,
                $validTypes[$extension],
                true
            )
        ) {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Invalid certificate file format'
            ]);

            return;
        }

        $storedPath = null;
        $db = null;

        try {
            $db = Database::connect();

            $storageDirectory = dirname(__DIR__)
                . '/storage/certificates';

            if (
                !is_dir($storageDirectory) &&
                !mkdir($storageDirectory, 0750, true) &&
                !is_dir($storageDirectory)
            ) {
                throw new RuntimeException(
                    'Unable to create certificate storage directory'
                );
            }

            // Generate random filename.
            $storedFilename = bin2hex(random_bytes(24))
                . '.' . $extension;

            $absolutePath = $storageDirectory
                . '/' . $storedFilename;

            if (!move_uploaded_file(
                $file['tmp_name'],
                $absolutePath
            )) {
                throw new RuntimeException(
                    'Unable to store uploaded certificate'
                );
            }

            $storedPath = $absolutePath;

            $relativePath = 'storage/certificates/'
                . $storedFilename;

            // Send certificate to Python OCR service.
            $aiService = new CertificateAIService();

            $aiResult = $aiService->analyzeCertificate(
                $absolutePath
            );

            $extractedText = trim(
                $aiResult['text'] ?? ''
            );

            if ($extractedText === '') {
                throw new RuntimeException(
                    'No readable certificate text was extracted'
                );
            }

            // Extract issuer and certificate title.
            $certificateDetails = self::extractCertificateDetails(
                $extractedText
            );

            $issuerName = $certificateDetails['issuer_name'];

            $certificateTitle = $certificateDetails['certificate_title'];

            // Begin database transaction.
            $db->beginTransaction();

            // Save certificate record.
            $insert = $db->prepare(
                "INSERT INTO certificates (
                    student_id,
                    original_filename,
                    stored_filename,
                    file_path,
                    issuer_name,
                    certificate_title,
                    extracted_text,
                    verification_status
                ) VALUES (
                    :student_id,
                    :original_filename,
                    :stored_filename,
                    :file_path,
                    :issuer_name,
                    :certificate_title,
                    :extracted_text,
                    'PENDING'
                )"
            );

            $insert->execute([
                ':student_id' => $studentId,
                ':original_filename' => $originalFilename,
                ':stored_filename' => $storedFilename,
                ':file_path' => $relativePath,
                ':issuer_name' => $issuerName,
                ':certificate_title' => $certificateTitle,
                ':extracted_text' => $extractedText
            ]);

            $certificateId = (int) $db->lastInsertId();

            // Automatically match OCR text with master skills.
            $matchedSkills = self::mapCertificateSkills(
                $db,
                $certificateId,
                $extractedText
            );

            // Commit certificate and skill mappings.
            $db->commit();

            http_response_code(201);

            echo json_encode([
                'success' => true,
                'message' => 'Certificate uploaded and analyzed successfully',

                'data' => [
                    'certificate_id' => $certificateId,
                    'filename' => $originalFilename,
                    'file_type' => strtoupper($extension),
                    'file_size' => (int) $file['size'],
                    'issuer_name' => $issuerName,
                    'certificate_title' => $certificateTitle,
                    'verification_status' => 'PENDING',
                    'extracted_text' => $extractedText,
                    'matched_skills' => $matchedSkills
                ]
            ]);

        } catch (Throwable $e) {

            if ($db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }

            error_log($e->getMessage());

            if (
                $storedPath !== null &&
                file_exists($storedPath)
            ) {
                unlink($storedPath);
            }

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Certificate upload or OCR processing failed'
            ]);
        }
    }

    // ========================================
    // GET STUDENT CERTIFICATES
    // GET /api/certificates
    // ========================================

    public static function getCertificates(): void
    {
        try {
            $studentId = self::getStudentId();

            if ($studentId === null) {
                return;
            }

            $pdo = Database::connect();

            $stmt = $pdo->prepare(
                "SELECT
                    c.certificate_id,
                    c.original_filename,
                    c.issuer_name,
                    c.certificate_title,
                    c.certificate_number,
                    c.issue_date,
                    c.verification_url,
                    c.verification_status,
                    c.verification_notes,
                    c.uploaded_at
                 FROM certificates c
                 WHERE c.student_id = ?
                 ORDER BY c.uploaded_at DESC"
            );

            $stmt->execute([$studentId]);

            $certificates = $stmt->fetchAll(
                PDO::FETCH_ASSOC
            );

            http_response_code(200);

            echo json_encode([
                'success' => true,
                'message' => 'Certificates retrieved successfully.',
                'total' => count($certificates),
                'data' => $certificates
            ]);

        } catch (Throwable $e) {
            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to retrieve certificates.'
            ]);
        }
    }

    // ========================================
    // GET CERTIFICATE DETAILS
    // GET /api/certificates/view?id=1
    // ========================================

    public static function getCertificateDetails(): void
    {
        try {
            $studentId = self::getStudentId();

            if ($studentId === null) {
                return;
            }

            $certificateId = filter_var(
                $_GET['id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$certificateId || $certificateId <= 0) {
                http_response_code(400);

                echo json_encode([
                    'success' => false,
                    'message' => 'Valid certificate ID is required.'
                ]);

                return;
            }

            $pdo = Database::connect();

            $stmt = $pdo->prepare(
                "SELECT
                    certificate_id,
                    original_filename,
                    issuer_name,
                    certificate_title,
                    certificate_number,
                    issue_date,
                    verification_url,
                    extracted_text,
                    verification_status,
                    verification_notes,
                    uploaded_at
                 FROM certificates
                 WHERE certificate_id = ?
                 AND student_id = ?
                 LIMIT 1"
            );

            $stmt->execute([
                $certificateId,
                $studentId
            ]);

            $certificate = $stmt->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$certificate) {
                http_response_code(404);

                echo json_encode([
                    'success' => false,
                    'message' => 'Certificate not found.'
                ]);

                return;
            }

            // Retrieve matched skills.
            $skillStmt = $pdo->prepare(
                "SELECT
                    s.skill_id,
                    s.skill_name,
                    s.skill_category
                 FROM certificate_skills cs
                 INNER JOIN skills s
                    ON cs.skill_id = s.skill_id
                 WHERE cs.certificate_id = ?"
            );

            $skillStmt->execute([$certificateId]);

            $certificate['matched_skills'] =
                $skillStmt->fetchAll(PDO::FETCH_ASSOC);

            http_response_code(200);

            echo json_encode([
                'success' => true,
                'message' => 'Certificate details retrieved successfully.',
                'data' => $certificate
            ]);

        } catch (Throwable $e) {
            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to retrieve certificate details.'
            ]);
        }
    }

    // ========================================
    // DELETE CERTIFICATE
    // DELETE /api/certificates/delete?id=1
    // ========================================

    public static function deleteCertificate(): void
    {
        $pdo = null;

        try {
            $studentId = self::getStudentId();

            if ($studentId === null) {
                return;
            }

            $certificateId = filter_var(
                $_GET['id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$certificateId || $certificateId <= 0) {
                http_response_code(400);

                echo json_encode([
                    'success' => false,
                    'message' => 'Valid certificate ID is required.'
                ]);

                return;
            }

            $pdo = Database::connect();

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT certificate_id, file_path
                 FROM certificates
                 WHERE certificate_id = ?
                 AND student_id = ?
                 FOR UPDATE"
            );

            $stmt->execute([
                $certificateId,
                $studentId
            ]);

            $certificate = $stmt->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$certificate) {
                $pdo->rollBack();

                http_response_code(404);

                echo json_encode([
                    'success' => false,
                    'message' => 'Certificate not found.'
                ]);

                return;
            }

            $storageDirectory = realpath(
                __DIR__ . '/../storage/certificates'
            );

            $filePath = __DIR__ . '/../'
                . $certificate['file_path'];

            $realFilePath = realpath($filePath);

            if (
                $storageDirectory === false ||
                $realFilePath === false ||
                strpos(
                    $realFilePath,
                    $storageDirectory . DIRECTORY_SEPARATOR
                ) !== 0
            ) {
                throw new Exception(
                    'Invalid certificate storage path.'
                );
            }

            // Delete relationship records first.
            $deleteMappings = $pdo->prepare(
                "DELETE FROM certificate_skills
                 WHERE certificate_id = ?"
            );

            $deleteMappings->execute([$certificateId]);

            // Delete certificate database record.
            $delete = $pdo->prepare(
                "DELETE FROM certificates
                 WHERE certificate_id = ?
                 AND student_id = ?"
            );

            $delete->execute([
                $certificateId,
                $studentId
            ]);

            if ($delete->rowCount() !== 1) {
                throw new Exception(
                    'Certificate deletion failed.'
                );
            }

            $pdo->commit();

            // Delete physical file after database commit.
            $fileDeleted = @unlink($realFilePath);

            http_response_code(200);

            echo json_encode([
                'success' => true,
                'message' => 'Certificate record deleted successfully.',
                'file_deleted' => $fileDeleted
            ]);

        } catch (Throwable $e) {

            if ($pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to delete certificate.'
            ]);
        }
    }
}
