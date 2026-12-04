
<?php

require_once __DIR__ . '/../core/Database.php';

class AdminVerificationController
{
    /**
     * Authenticate Super Admin.
     */
    private static function getAdminId(): ?int
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (
            empty($_SESSION['user_id']) ||
            ($_SESSION['role'] ?? '') !== 'SUPER_ADMIN'
        ) {
            self::respond(403, false, 'Super Admin access required.');
            return null;
        }

        return (int) $_SESSION['user_id'];
    }

    /**
     * JSON response helper.
     */
    private static function respond(
        int $status,
        bool $success,
        string $message,
        array $data = []
    ): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');

        $response = [
            'success' => $success,
            'message' => $message
        ];

        if ($data !== []) {
            $response['data'] = $data;
        }

        echo json_encode($response);
    }

    /**
     * Read JSON request body.
     */
    private static function getJsonInput(): array
    {
        $input = json_decode(
            file_get_contents('php://input'),
            true
        );

        return is_array($input) ? $input : [];
    }

    /**
     * Record administrative action.
     */
    private static function logAction(
        PDO $db,
        int $adminId,
        string $action,
        string $entityType,
        int $entityId,
        array $details
    ): void {
        $stmt = $db->prepare(
            "INSERT INTO audit_logs (
                user_id,
                action,
                entity_type,
                entity_id,
                details,
                ip_address
            ) VALUES (?, ?, ?, ?, ?, ?)"
        );

        $stmt->execute([
            $adminId,
            $action,
            $entityType,
            $entityId,
            json_encode($details),
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    }

    /**
     * GET /api/admin/companies
     */
    public static function getCompanies(): void
    {
        $adminId = self::getAdminId();

        if ($adminId === null) {
            return;
        }

        try {
            $status = strtoupper(trim($_GET['status'] ?? ''));

            $allowedStatuses = [
                '',
                'PENDING',
                'APPROVED',
                'REJECTED'
            ];

            if (!in_array($status, $allowedStatuses, true)) {
                self::respond(
                    422,
                    false,
                    'Invalid company verification status.'
                );
                return;
            }

            $db = Database::connect();

            $sql = "
                SELECT
                    c.company_id,
                    c.owner_user_id,
                    c.company_name,
                    c.website,
                    c.industry,
                    c.description,
                    c.logo_path,
                    c.verification_status,
                    c.created_at,
                    c.updated_at,
                    u.full_name AS owner_name,
                    u.email AS owner_email,
                    u.phone AS owner_phone,
                    (
                        SELECT COUNT(*)
                        FROM company_verification_documents d
                        WHERE d.company_id = c.company_id
                    ) AS total_documents,
                    (
                        SELECT COUNT(*)
                        FROM company_verification_documents d
                        WHERE d.company_id = c.company_id
                          AND d.verification_status = 'PENDING'
                    ) AS pending_documents
                FROM companies c
                INNER JOIN users u
                    ON u.user_id = c.owner_user_id
            ";

            $params = [];

            if ($status !== '') {
                $sql .= " WHERE c.verification_status = ?";
                $params[] = $status;
            }

            $sql .= "
                ORDER BY c.created_at DESC, c.company_id DESC
            ";

            $stmt = $db->prepare($sql);
            $stmt->execute($params);

            $companies = $stmt->fetchAll(PDO::FETCH_ASSOC);

            self::respond(
                200,
                true,
                'Companies retrieved successfully.',
                [
                    'total' => count($companies),
                    'companies' => $companies
                ]
            );

        } catch (Throwable $e) {
            error_log('Admin get companies error: ' . $e->getMessage());

            self::respond(
                500,
                false,
                'Unable to retrieve companies.'
            );
        }
    }

    /**
     * GET /api/admin/verification-documents
     */
    public static function getDocuments(): void
    {
        $adminId = self::getAdminId();

        if ($adminId === null) {
            return;
        }

        try {
            $status = strtoupper(trim($_GET['status'] ?? ''));

            $allowedStatuses = [
                '',
                'PENDING',
                'APPROVED',
                'REJECTED'
            ];

            if (!in_array($status, $allowedStatuses, true)) {
                self::respond(
                    422,
                    false,
                    'Invalid document verification status.'
                );
                return;
            }

            $companyId = null;

            if (isset($_GET['company_id'])) {
                $companyId = filter_var(
                    $_GET['company_id'],
                    FILTER_VALIDATE_INT
                );

                if ($companyId === false || $companyId < 1) {
                    self::respond(
                        422,
                        false,
                        'Invalid company ID.'
                    );
                    return;
                }
            }

            $db = Database::connect();

            $sql = "
                SELECT
                    d.document_id,
                    d.company_id,
                    d.document_type,
                    d.original_filename,
                    d.verification_status,
                    d.review_notes,
                    d.reviewed_by,
                    d.uploaded_at,
                    d.reviewed_at,
                    c.company_name,
                    u.full_name AS reviewer_name
                FROM company_verification_documents d
                INNER JOIN companies c
                    ON c.company_id = d.company_id
                LEFT JOIN users u
                    ON u.user_id = d.reviewed_by
                WHERE 1 = 1
            ";

            $params = [];

            if ($status !== '') {
                $sql .= " AND d.verification_status = ?";
                $params[] = $status;
            }

            if ($companyId !== null) {
                $sql .= " AND d.company_id = ?";
                $params[] = $companyId;
            }

            $sql .= "
                ORDER BY
                    CASE
                        WHEN d.verification_status = 'PENDING'
                        THEN 0 ELSE 1
                    END,
                    d.uploaded_at DESC
            ";

            $stmt = $db->prepare($sql);
            $stmt->execute($params);

            $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

            self::respond(
                200,
                true,
                'Verification documents retrieved successfully.',
                [
                    'total' => count($documents),
                    'documents' => $documents
                ]
            );

        } catch (Throwable $e) {
            error_log('Admin get documents error: ' . $e->getMessage());

            self::respond(
                500,
                false,
                'Unable to retrieve verification documents.'
            );
        }
    }

    /**
     * GET /api/admin/verification-documents/download?id=1
     */
    public static function downloadDocument(): void
    {
        $adminId = self::getAdminId();

        if ($adminId === null) {
            return;
        }

        $documentId = filter_var(
            $_GET['id'] ?? null,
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
                "SELECT original_filename, file_path
                 FROM company_verification_documents
                 WHERE document_id = ?
                 LIMIT 1"
            );

            $stmt->execute([$documentId]);

            $document = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$document) {
                self::respond(
                    404,
                    false,
                    'Verification document not found.'
                );
                return;
            }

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
                    'Unsupported document type.'
                );
                return;
            }

            if (!is_readable($absolutePath)) {
                self::respond(
                    500,
                    false,
                    'Document is not readable.'
                );
                return;
            }

            $fileSize = filesize($absolutePath);

            $downloadName = str_replace(
                ["\r", "\n", '"', '\\'],
                '_',
                $document['original_filename']
            );

            while (ob_get_level() > 0) {
                if (!ob_end_clean()) {
                    break;
                }
            }

            @ini_set('zlib.output_compression', '0');

            header_remove('Content-Encoding');
            header_remove('Content-Type');
            header_remove('Content-Length');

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

            $bytesSent = readfile($absolutePath);

            if ($bytesSent === false || $bytesSent !== $fileSize) {
                error_log('Admin document download incomplete.');
            }

            exit;

        } catch (Throwable $e) {
            error_log('Admin document download error: ' . $e->getMessage());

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

    /**
     * PUT /api/admin/verification-documents/review?id=1
     */
    public static function reviewDocument(): void
    {
        $adminId = self::getAdminId();

        if ($adminId === null) {
            return;
        }

        $documentId = filter_var(
            $_GET['id'] ?? null,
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

        $input = self::getJsonInput();

        $status = strtoupper(trim($input['status'] ?? ''));

        $reviewNotes = trim($input['review_notes'] ?? '');

        if (!in_array($status, ['APPROVED', 'REJECTED'], true)) {
            self::respond(
                422,
                false,
                'Status must be APPROVED or REJECTED.'
            );
            return;
        }

        if ($status === 'REJECTED' && $reviewNotes === '') {
            self::respond(
                422,
                false,
                'Review notes are required when rejecting a document.'
            );
            return;
        }

        if (strlen($reviewNotes) > 5000) {
            self::respond(
                422,
                false,
                'Review notes must not exceed 5000 characters.'
            );
            return;
        }

        try {
            $db = Database::connect();
            $db->beginTransaction();

            $stmt = $db->prepare(
                "SELECT document_id, company_id, verification_status
                 FROM company_verification_documents
                 WHERE document_id = ?
                 FOR UPDATE"
            );

            $stmt->execute([$documentId]);

            $document = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$document) {
                $db->rollBack();

                self::respond(
                    404,
                    false,
                    'Verification document not found.'
                );
                return;
            }

            if ($document['verification_status'] !== 'PENDING') {
                $db->rollBack();

                self::respond(
                    409,
                    false,
                    'Only pending documents can be reviewed.'
                );
                return;
            }

            $stmt = $db->prepare(
                "UPDATE company_verification_documents
                 SET
                    verification_status = ?,
                    review_notes = ?,
                    reviewed_by = ?,
                    reviewed_at = NOW()
                 WHERE document_id = ?"
            );

            $stmt->execute([
                $status,
                $reviewNotes !== '' ? $reviewNotes : null,
                $adminId,
                $documentId
            ]);

            self::logAction(
                $db,
                $adminId,
                'COMPANY_DOCUMENT_' . $status,
                'COMPANY_VERIFICATION_DOCUMENT',
                (int) $documentId,
                [
                    'company_id' => (int) $document['company_id'],
                    'status' => $status,
                    'review_notes' => $reviewNotes
                ]
            );

            $db->commit();

            self::respond(
                200,
                true,
                'Verification document reviewed successfully.',
                [
                    'document_id' => (int) $documentId,
                    'company_id' => (int) $document['company_id'],
                    'verification_status' => $status,
                    'reviewed_by' => $adminId,
                    'review_notes' => $reviewNotes
                ]
            );

        } catch (Throwable $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }

            error_log('Admin review document error: ' . $e->getMessage());

            self::respond(
                500,
                false,
                'Unable to review verification document.'
            );
        }
    }

    /**
     * PUT /api/admin/companies/verify?id=2
     *
     * Allows:
     * PENDING  -> APPROVED or REJECTED
     * REJECTED -> APPROVED (after an approved document exists)
     *
     * APPROVED companies cannot be reviewed again.
     */
    public static function verifyCompany(): void
    {
        $adminId = self::getAdminId();

        if ($adminId === null) {
            return;
        }

        $companyId = filter_var(
            $_GET['id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$companyId || $companyId < 1) {
            self::respond(
                422,
                false,
                'A valid company ID is required.'
            );
            return;
        }

        $input = self::getJsonInput();

        $status = strtoupper(trim($input['status'] ?? ''));

        $reviewNotes = trim($input['review_notes'] ?? '');

        if (!in_array($status, ['APPROVED', 'REJECTED'], true)) {
            self::respond(
                422,
                false,
                'Status must be APPROVED or REJECTED.'
            );
            return;
        }

        if ($status === 'REJECTED' && $reviewNotes === '') {
            self::respond(
                422,
                false,
                'Review notes are required when rejecting a company.'
            );
            return;
        }

        if (strlen($reviewNotes) > 5000) {
            self::respond(
                422,
                false,
                'Review notes must not exceed 5000 characters.'
            );
            return;
        }

        try {
            $db = Database::connect();
            $db->beginTransaction();

            $stmt = $db->prepare(
                "SELECT company_id, company_name, verification_status
                 FROM companies
                 WHERE company_id = ?
                 FOR UPDATE"
            );

            $stmt->execute([$companyId]);

            $company = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$company) {
                $db->rollBack();

                self::respond(
                    404,
                    false,
                    'Company not found.'
                );
                return;
            }

            /*
             * PENDING companies can be approved or rejected.
             * REJECTED companies can be approved again.
             * Already APPROVED companies cannot be reviewed again.
             */
            $allowedPreviousStatuses = ['PENDING'];

            if ($status === 'APPROVED') {
                $allowedPreviousStatuses[] = 'REJECTED';
            }

            if (
                !in_array(
                    $company['verification_status'],
                    $allowedPreviousStatuses,
                    true
                )
            ) {
                $db->rollBack();

                self::respond(
                    409,
                    false,
                    'This company cannot be reviewed from its current status.'
                );
                return;
            }

            /*
             * Before approving a company, verify that at least one
             * company verification document has been approved.
             */
            if ($status === 'APPROVED') {
                $documentStmt = $db->prepare(
                    "SELECT COUNT(*)
                     FROM company_verification_documents
                     WHERE company_id = ?
                       AND verification_status = 'APPROVED'"
                );

                $documentStmt->execute([$companyId]);

                $approvedDocumentCount = (int) $documentStmt->fetchColumn();

                if ($approvedDocumentCount < 1) {
                    $db->rollBack();

                    self::respond(
                        409,
                        false,
                        'Company must have at least one approved verification document.'
                    );
                    return;
                }
            }

            $previousStatus = $company['verification_status'];

            $stmt = $db->prepare(
                "UPDATE companies
                 SET verification_status = ?
                 WHERE company_id = ?"
            );

            $stmt->execute([
                $status,
                $companyId
            ]);

            self::logAction(
                $db,
                $adminId,
                'COMPANY_VERIFICATION_' . $status,
                'COMPANY',
                (int) $companyId,
                [
                    'company_name' => $company['company_name'],
                    'previous_status' => $previousStatus,
                    'new_status' => $status,
                    'review_notes' => $reviewNotes
                ]
            );

            $db->commit();

            self::respond(
                200,
                true,
                'Company verification decision saved successfully.',
                [
                    'company_id' => (int) $companyId,
                    'company_name' => $company['company_name'],
                    'previous_status' => $previousStatus,
                    'verification_status' => $status,
                    'reviewed_by' => $adminId,
                    'review_notes' => $reviewNotes
                ]
            );

        } catch (Throwable $e) {
            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }

            error_log('Admin company verification error: ' . $e->getMessage());

            self::respond(
                500,
                false,
                'Unable to update company verification.'
            );
        }
    }
}
