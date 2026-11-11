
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

        // Maximum size: 10 MB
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

        // Validate actual MIME type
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

            // Store outside the public directory
            $storageDirectory = dirname(__DIR__) .
                '/storage/certificates';

            if (
                !is_dir($storageDirectory) &&
                !mkdir($storageDirectory, 0750, true) &&
                !is_dir($storageDirectory)
            ) {
                throw new RuntimeException(
                    'Unable to create certificate storage directory'
                );
            }

            // Generate a random filename
            $storedFilename = bin2hex(random_bytes(24)) .
                '.' . $extension;

            $absolutePath = $storageDirectory .
                '/' . $storedFilename;

            if (!move_uploaded_file(
                $file['tmp_name'],
                $absolutePath
            )) {
                throw new RuntimeException(
                    'Unable to store uploaded certificate'
                );
            }

            $storedPath = $absolutePath;

            $relativePath = 'storage/certificates/' .
                $storedFilename;

            // Send certificate to Python OCR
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

            // Basic extraction of issuer and certificate title
            $issuerName = null;
            $certificateTitle = null;

            if (
                preg_match(
                    '/^Issuer\s*:\s*(.+)$/im',
                    $extractedText,
                    $matches
                )
            ) {
                $issuerName = trim($matches[1]);
            }

            if (
                preg_match(
                    '/^(CERTIFICATE OF [A-Z ]+|CERTIFICATE)$/im',
                    $extractedText,
                    $matches
                )
            ) {
                $certificateTitle = trim($matches[1]);
            }

            // Save certificate record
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
                    'extracted_text' => $extractedText
                ]
            ]);

        } catch (Throwable $e) {
            error_log($e->getMessage());

            // Remove stored file if database/OCR processing fails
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


public static function getCertificates(): void
{
    try {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (
            !isset($_SESSION['user_id']) ||
            ($_SESSION['role'] ?? '') !== 'STUDENT'
        ) {
            http_response_code(401);

            echo json_encode([
                'success' => false,
                'message' => 'Student authentication required.'
            ]);
            return;
        }

        $pdo = Database::connect();

        $stmt = $pdo->prepare("
            SELECT
                certificate_id,
                original_filename,
                issuer_name,
                certificate_title,
                certificate_number,
                issue_date,
                verification_url,
                verification_status,
                verification_notes,
                uploaded_at
            FROM certificates
            WHERE student_id = (
                SELECT student_id
                FROM student_profiles
                WHERE user_id = ?
            )
            ORDER BY uploaded_at DESC
        ");

        $stmt->execute([$_SESSION['user_id']]);

        $certificates = $stmt->fetchAll(PDO::FETCH_ASSOC);

        http_response_code(200);

        echo json_encode([
            'success' => true,
            'message' => 'Certificates retrieved successfully.',
            'total' => count($certificates),
            'data' => $certificates
        ]);

    } catch (Throwable $e) {
        http_response_code(500);

        echo json_encode([
            'success' => false,
            'message' => 'Unable to retrieve certificates.'
        ]);
    }
}


public static function getCertificateDetails(): void
{
    try {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (
            !isset($_SESSION['user_id']) ||
            ($_SESSION['role'] ?? '') !== 'STUDENT'
        ) {
            http_response_code(401);
            echo json_encode([
                'success' => false,
                'message' => 'Student authentication required.'
            ]);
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

        $stmt = $pdo->prepare("
            SELECT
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
            AND student_id = (
                SELECT student_id
                FROM student_profiles
                WHERE user_id = ?
            )
            LIMIT 1
        ");

        $stmt->execute([
            $certificateId,
            $_SESSION['user_id']
        ]);

        $certificate = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$certificate) {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'message' => 'Certificate not found.'
            ]);
            return;
        }

        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Certificate details retrieved successfully.',
            'data' => $certificate
        ]);

    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Unable to retrieve certificate details.'
        ]);
    }
}


public static function deleteCertificate(): void
{
    try {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (
            !isset($_SESSION['user_id']) ||
            ($_SESSION['role'] ?? '') !== 'STUDENT'
        ) {
            http_response_code(401);
            echo json_encode([
                'success' => false,
                'message' => 'Student authentication required.'
            ]);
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

        $stmt = $pdo->prepare("
            SELECT certificate_id, file_path
            FROM certificates
            WHERE certificate_id = ?
            AND student_id = (
                SELECT student_id
                FROM student_profiles
                WHERE user_id = ?
            )
            FOR UPDATE
        ");

        $stmt->execute([
            $certificateId,
            $_SESSION['user_id']
        ]);

        $certificate = $stmt->fetch(PDO::FETCH_ASSOC);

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

        $filePath = __DIR__ . '/../' . $certificate['file_path'];
        $realFilePath = realpath($filePath);

        if (
            $storageDirectory === false ||
            $realFilePath === false ||
            strpos(
                $realFilePath,
                $storageDirectory . DIRECTORY_SEPARATOR
            ) !== 0
        ) {
            throw new Exception('Invalid certificate storage path.');
        }

        $delete = $pdo->prepare("
            DELETE FROM certificates
            WHERE certificate_id = ?
            AND student_id = (
                SELECT student_id
                FROM student_profiles
                WHERE user_id = ?
            )
        ");

        $delete->execute([
            $certificateId,
            $_SESSION['user_id']
        ]);

        if ($delete->rowCount() !== 1) {
            throw new Exception('Certificate deletion failed.');
        }

        $pdo->commit();

        $fileDeleted = @unlink($realFilePath);

        http_response_code(200);

        echo json_encode([
            'success' => true,
            'message' => 'Certificate record deleted successfully.',
            'file_deleted' => $fileDeleted
        ]);

    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        http_response_code(500);

        echo json_encode([
            'success' => false,
            'message' => 'Unable to delete certificate.'
        ]);
    }
}


}
