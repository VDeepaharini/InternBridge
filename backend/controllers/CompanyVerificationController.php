
<?php

require_once __DIR__ . '/../core/Database.php';

class CompanyVerificationController
{
    private const MAX_FILE_SIZE = 10 * 1024 * 1024;

    /**
     * Authenticate company administrator and get company ID.
     */
    private static function getCompanyId(): ?int
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (
            empty($_SESSION['user_id']) ||
            ($_SESSION['role'] ?? '') !== 'COMPANY_ADMIN'
        ) {
            self::respond(
                403,
                false,
                'Company administrator access required.'
            );

            return null;
        }

        try {
            $db = Database::connect();

            $stmt = $db->prepare(
                "SELECT company_id
                 FROM companies
                 WHERE owner_user_id = ?
                 LIMIT 1"
            );

            $stmt->execute([
                (int) $_SESSION['user_id']
            ]);

            $companyId = $stmt->fetchColumn();

            if (!$companyId) {
                self::respond(
                    404,
                    false,
                    'Company profile not found.'
                );

                return null;
            }

            return (int) $companyId;

        } catch (Throwable $e) {
            error_log(
                'Company verification authentication error: ' .
                $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to verify company account.'
            );

            return null;
        }
    }

    /**
     * JSON response helper.
     */
    private static function respond(
        int $statusCode,
        bool $success,
        string $message,
        array $data = []
    ): void {

        http_response_code($statusCode);

        header('Content-Type: application/json; charset=utf-8');

        $response = [
            'success' => $success,
            'message' => $message
        ];

        if (!empty($data)) {
            $response['data'] = $data;
        }

        echo json_encode($response);
    }

    /**
     * UPLOAD COMPANY VERIFICATION DOCUMENT
     *
     * POST /api/company/verification-documents/upload
     *
     * Multipart fields:
     * document_type
     * document (PDF/JPG/PNG)
     */
    public static function uploadDocument(): void
    {
        $companyId = self::getCompanyId();

        if ($companyId === null) {
            return;
        }

        // Validate document type.
        $documentType = trim(
            $_POST['document_type'] ?? ''
        );

        if ($documentType === '') {
            self::respond(
                422,
                false,
                'Document type is required.'
            );
            return;
        }

        if (strlen($documentType) > 100) {
            self::respond(
                422,
                false,
                'Document type must not exceed 100 characters.'
            );
            return;
        }

        // Check uploaded file.
        if (!isset($_FILES['document'])) {
            self::respond(
                422,
                false,
                'Please select a verification document.'
            );
            return;
        }

        $file = $_FILES['document'];

        if (is_array($file['error'])) {
            self::respond(
                422,
                false,
                'Invalid file upload.'
            );
            return;
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {

            $message = match ($file['error']) {
                UPLOAD_ERR_INI_SIZE,
                UPLOAD_ERR_FORM_SIZE =>
                    'The uploaded file exceeds the allowed size.',

                UPLOAD_ERR_PARTIAL =>
                    'The file was only partially uploaded.',

                UPLOAD_ERR_NO_FILE =>
                    'Please select a document.',

                default =>
                    'File upload failed.'
            };

            self::respond(
                422,
                false,
                $message
            );

            return;
        }

        if (
            !is_uploaded_file($file['tmp_name']) ||
            !is_file($file['tmp_name'])
        ) {
            self::respond(
                422,
                false,
                'Invalid uploaded file.'
            );
            return;
        }

        if (
            $file['size'] <= 0 ||
            $file['size'] > self::MAX_FILE_SIZE
        ) {
            self::respond(
                422,
                false,
                'Document size must be between 1 byte and 10 MB.'
            );
            return;
        }

        // Validate MIME type.
        $finfo = new finfo(FILEINFO_MIME_TYPE);

        $mimeType = $finfo->file($file['tmp_name']);

        $allowedTypes = [
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png'
        ];

        if (!isset($allowedTypes[$mimeType])) {
            self::respond(
                422,
                false,
                'Only PDF, JPG and PNG documents are allowed.'
            );
            return;
        }

        $extension = $allowedTypes[$mimeType];

        $originalFilename = basename(
            str_replace('\\', '/', $file['name'])
        );

        if (strlen($originalFilename) > 255) {
            self::respond(
                422,
                false,
                'Original filename is too long.'
            );
            return;
        }

        // Create secure storage directory.
        $storageDirectory =
            dirname(__DIR__) .
            DIRECTORY_SEPARATOR .
            'storage' .
            DIRECTORY_SEPARATOR .
            'company_documents';

        if (
            !is_dir($storageDirectory) &&
            !mkdir($storageDirectory, 0750, true) &&
            !is_dir($storageDirectory)
        ) {
            self::respond(
                500,
                false,
                'Unable to create document storage directory.'
            );
            return;
        }

        // Generate random filename.
        try {
            $storedFilename =
                bin2hex(random_bytes(24)) . '.' . $extension;

        } catch (Throwable $e) {
            error_log($e->getMessage());

            self::respond(
                500,
                false,
                'Unable to generate secure filename.'
            );
            return;
        }

        $absolutePath =
            $storageDirectory .
            DIRECTORY_SEPARATOR .
            $storedFilename;

        $relativePath =
            'storage/company_documents/' . $storedFilename;

        // Move file into secure storage.
        if (!move_uploaded_file(
            $file['tmp_name'],
            $absolutePath
        )) {
            self::respond(
                500,
                false,
                'Unable to store uploaded document.'
            );
            return;
        }

        try {
            $db = Database::connect();

            $stmt = $db->prepare(
                "INSERT INTO company_verification_documents (
                    company_id,
                    document_type,
                    original_filename,
                    stored_filename,
                    file_path,
                    verification_status
                )
                VALUES (?, ?, ?, ?, ?, 'PENDING')"
            );

            $stmt->execute([
                $companyId,
                $documentType,
                $originalFilename,
                $storedFilename,
                $relativePath
            ]);

            $documentId = (int) $db->lastInsertId();

            self::respond(
                201,
                true,
                'Verification document uploaded successfully. It is awaiting review.',
                [
                    'document_id' => $documentId,
                    'company_id' => $companyId,
                    'document_type' => $documentType,
                    'original_filename' => $originalFilename,
                    'verification_status' => 'PENDING',
                    'file_size' => $file['size']
                ]
            );

        } catch (Throwable $e) {

            // Remove stored file if database insertion fails.
            if (is_file($absolutePath)) {
                unlink($absolutePath);
            }

            error_log(
                'Company document upload error: ' .
                $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to save verification document.'
            );
        }
    }

    /**
     * LIST COMPANY VERIFICATION DOCUMENTS
     *
     * GET /api/company/verification-documents
     */
    public static function getDocuments(): void
    {
        $companyId = self::getCompanyId();

        if ($companyId === null) {
            return;
        }

        try {
            $db = Database::connect();

            $stmt = $db->prepare(
                "SELECT
                    document_id,
                    company_id,
                    document_type,
                    original_filename,
                    verification_status,
                    review_notes,
                    uploaded_at,
                    reviewed_at
                 FROM company_verification_documents
                 WHERE company_id = ?
                 ORDER BY uploaded_at DESC, document_id DESC"
            );

            $stmt->execute([$companyId]);

            $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

            self::respond(
                200,
                true,
                'Company verification documents retrieved successfully.',
                [
                    'total' => count($documents),
                    'documents' => $documents
                ]
            );

        } catch (Throwable $e) {
            error_log(
                'Get company documents error: ' .
                $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to retrieve verification documents.'
            );
        }
    }

    /**
     * DOWNLOAD COMPANY'S OWN VERIFICATION DOCUMENT
     *
     * GET /api/company/verification-documents/download?id=1
     */
    public static function downloadDocument(): void
    {
        $companyId = self::getCompanyId();

        if ($companyId === null) {
            return;
        }

        $documentId = filter_input(
            INPUT_GET,
            'id',
            FILTER_VALIDATE_INT
        );

        if (!$documentId || $documentId < 1) {
            self::respond(
                422,
                false,
                'A valid document ID is required.'
            );
            return;
        }

        try {
            $db = Database::connect();

            $stmt = $db->prepare(
                "SELECT
                    original_filename,
                    file_path
                 FROM company_verification_documents
                 WHERE document_id = ?
                   AND company_id = ?
                 LIMIT 1"
            );

            $stmt->execute([
                $documentId,
                $companyId
            ]);

            $document = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$document) {
                self::respond(
                    404,
                    false,
                    'Verification document not found.'
                );
                return;
            }

            // Resolve storage directory safely.
            $storageRoot = realpath(
                dirname(__DIR__) . '/storage/company_documents'
            );

            $absolutePath = realpath(
                dirname(__DIR__) . '/' . $document['file_path']
            );

            if (
                $storageRoot === false ||
                $absolutePath === false ||
                !is_file($absolutePath) ||
                !str_starts_with(
                    $absolutePath,
                    $storageRoot . DIRECTORY_SEPARATOR
                )
            ) {
                self::respond(
                    404,
                    false,
                    'Stored document file not found.'
                );
                return;
            }

            // Detect actual MIME type.
            $finfo = new finfo(FILEINFO_MIME_TYPE);

            $mimeType = $finfo->file($absolutePath);

            $allowedTypes = [
                'application/pdf',
                'image/jpeg',
                'image/png'
            ];

            if (!in_array($mimeType, $allowedTypes, true)) {
                self::respond(
                    415,
                    false,
                    'Unsupported stored document type.'
                );
                return;
            }

            // Check whether file is readable.
            if (!is_readable($absolutePath)) {
                self::respond(
                    500,
                    false,
                    'Document file is not readable.'
                );
                return;
            }

            $fileSize = filesize($absolutePath);

            if ($fileSize === false) {
                self::respond(
                    500,
                    false,
                    'Unable to determine document size.'
                );
                return;
            }

            // Prepare safe download filename.
            $downloadName = str_replace(
                ["\r", "\n", '"', '\\'],
                '_',
                $document['original_filename']
            );

            /*
             * Clear all active PHP output buffers.
             * This prevents accidental output from being
             * included before the binary document.
             */
            while (ob_get_level() > 0) {
                if (!ob_end_clean()) {
                    break;
                }
            }

            // Disable output compression.
            @ini_set('zlib.output_compression', '0');

            // Remove conflicting response headers.
            header_remove('Content-Encoding');
            header_remove('Content-Type');
            header_remove('Content-Length');

            // Send download response.
            http_response_code(200);

            header('Content-Type: ' . $mimeType);

            header('Content-Length: ' . $fileSize);

            header(
                'Content-Disposition: attachment; filename="' .
                $downloadName . '"'
            );

            header('X-Content-Type-Options: nosniff');

            header('Cache-Control: private, no-store');

            header('Pragma: no-cache');

            // Stream the original stored document.
            $bytesSent = readfile($absolutePath);

            if ($bytesSent === false || $bytesSent !== $fileSize) {
                error_log(
                    'Company document download: incomplete file transfer.'
                );
            }

            exit;

        } catch (Throwable $e) {

            error_log(
                'Company document download error: ' .
                $e->getMessage()
            );

            if (!headers_sent()) {
                self::respond(
                    500,
                    false,
                    'Unable to download verification document.'
                );
            }

            exit;
        }
    }
}
