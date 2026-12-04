
<?php


class AdminCertificateController
{
    private static function respond(
        bool $success,
        string $message,
        $data = null,
        int $statusCode = 200
    ): void {
        http_response_code($statusCode);
        header('Content-Type: application/json');

        echo json_encode([
            'success' => $success,
            'message' => $message,
            'data' => $data
        ]);

        exit;
    }

    private static function getAdminId(): int
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (
            !isset($_SESSION['role']) ||
            $_SESSION['role'] !== 'SUPER_ADMIN' ||
            !isset($_SESSION['user_id'])
        ) {
            self::respond(false, 'Super Admin access required.', null, 403);
        }

        return (int) $_SESSION['user_id'];
    }

    private static function getDatabase(): PDO
    {
        return Database::connect();
    }

    private static function getJsonInput(): array
    {
        $input = json_decode(file_get_contents('php://input'), true);
        return is_array($input) ? $input : [];
    }

    private static function logAction(
        PDO $db,
        int $adminId,
        string $action,
        int $certificateId,
        array $details
    ): void {
        $sql = "INSERT INTO audit_logs
                (user_id, action, entity_type, entity_id, details, ip_address)
                VALUES (?, ?, ?, ?, ?, ?)";

        $stmt = $db->prepare($sql);
        $stmt->execute([
            $adminId,
            $action,
            'STUDENT_CERTIFICATE',
            $certificateId,
            json_encode($details),
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    }

    /**
     * GET /api/admin/certificates
     * List student certificates.
     */
    public static function getCertificates(): void
    {
        self::getAdminId();

        try {
            $db = self::getDatabase();

            $status = strtoupper(trim($_GET['status'] ?? ''));
            $search = trim($_GET['search'] ?? '');

            $sql = "
                SELECT
                    c.certificate_id,
                    c.student_id,
                    c.original_filename,
                    c.certificate_title,
                    c.issuer_name,
                    c.verification_status,
                    c.uploaded_at,
                    u.full_name,
                    u.email
                FROM certificates c
                INNER JOIN student_profiles sp
                    ON sp.student_id = c.student_id
                INNER JOIN users u
                    ON u.user_id = sp.user_id
                WHERE 1 = 1
            ";

            $params = [];

            $allowedStatuses = [
                'PENDING',
                'PROCESSING',
                'VERIFIED',
                'REJECTED',
                'NEEDS_REVIEW'
            ];

            if ($status !== '' && in_array($status, $allowedStatuses, true)) {
                $sql .= " AND c.verification_status = ?";
                $params[] = $status;
            }

            if ($search !== '') {
                $sql .= " AND (
                    u.full_name LIKE ?
                    OR u.email LIKE ?
                    OR c.certificate_title LIKE ?
                    OR c.issuer_name LIKE ?
                )";

                $searchValue = '%' . $search . '%';

                array_push(
                    $params,
                    $searchValue,
                    $searchValue,
                    $searchValue,
                    $searchValue
                );
            }

            $sql .= " ORDER BY c.uploaded_at DESC";

            $stmt = $db->prepare($sql);
            $stmt->execute($params);

            $certificates = $stmt->fetchAll(PDO::FETCH_ASSOC);

            self::respond(
                true,
                'Certificates retrieved successfully.',
                [
                    'total' => count($certificates),
                    'certificates' => $certificates
                ]
            );

        } catch (Throwable $e) {
            error_log('Admin certificate list error: ' . $e->getMessage());
            self::respond(false, 'Unable to retrieve certificates.', null, 500);
        }
    }

    /**
     * GET /api/admin/certificates/view?id=2
     * Get certificate details.
     */
    public static function getCertificateDetails(): void
    {
        self::getAdminId();

        $certificateId = (int) ($_GET['id'] ?? 0);

        if ($certificateId <= 0) {
            self::respond(false, 'Invalid certificate ID.', null, 400);
        }

        try {
            $db = self::getDatabase();

            $sql = "
                SELECT
                    c.*,
                    sp.student_id,
                    u.full_name,
                    u.email,
                    sp.college_name,
                    sp.degree,
                    sp.department,
                    sp.graduation_year
                FROM certificates c
                INNER JOIN student_profiles sp
                    ON sp.student_id = c.student_id
                INNER JOIN users u
                    ON u.user_id = sp.user_id
                WHERE c.certificate_id = ?
                LIMIT 1
            ";

            $stmt = $db->prepare($sql);
            $stmt->execute([$certificateId]);

            $certificate = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$certificate) {
                self::respond(false, 'Certificate not found.', null, 404);
            }

            $skillStmt = $db->prepare("
                SELECT s.skill_name
                FROM certificate_skills cs
                INNER JOIN skills s ON s.skill_id = cs.skill_id
                WHERE cs.certificate_id = ?
            ");

            $skillStmt->execute([$certificateId]);

            $certificate['matched_skills'] = $skillStmt->fetchAll(
                PDO::FETCH_COLUMN
            );

            self::respond(
                true,
                'Certificate details retrieved successfully.',
                $certificate
            );

        } catch (Throwable $e) {
            error_log('Admin certificate details error: ' . $e->getMessage());
            self::respond(false, 'Unable to retrieve certificate details.', null, 500);
        }
    }

    /**
     * GET /api/admin/certificates/download?id=2
     * Secure certificate download.
     */
    public static function downloadCertificate(): void
    {
        self::getAdminId();

        $certificateId = (int) ($_GET['id'] ?? 0);

        if ($certificateId <= 0) {
            self::respond(false, 'Invalid certificate ID.', null, 400);
        }

        try {
            $db = self::getDatabase();

            $stmt = $db->prepare("
                SELECT original_filename, file_path
                FROM certificates
                WHERE certificate_id = ?
                LIMIT 1
            ");

            $stmt->execute([$certificateId]);
            $certificate = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$certificate) {
                self::respond(false, 'Certificate not found.', null, 404);
            }

            $storageRoot = realpath(dirname(__DIR__) . '/storage/certificates');

            if ($storageRoot === false) {
                self::respond(false, 'Certificate storage not found.', null, 404);
            }

            $relativePath = str_replace(
                ['/', '\\'],
                DIRECTORY_SEPARATOR,
                $certificate['file_path']
            );

            $filePath = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . $relativePath);

            if (
                $filePath === false ||
                !str_starts_with(
                    $filePath,
                    $storageRoot . DIRECTORY_SEPARATOR
                ) ||
                !is_file($filePath)
            ) {
                self::respond(false, 'Certificate file not found.', null, 404);
            }

            $mimeType = mime_content_type($filePath);

            $allowedMimeTypes = [
                'application/pdf',
                'image/jpeg',
                'image/png'
            ];

            if (!in_array($mimeType, $allowedMimeTypes, true)) {
                self::respond(false, 'Unsupported certificate file type.', null, 415);
            }

            $downloadName = basename($certificate['original_filename']);

            header('Content-Type: ' . $mimeType);
            header('Content-Length: ' . filesize($filePath));
            header(
                'Content-Disposition: attachment; filename="' .
                str_replace('"', '', $downloadName) . '"'
            );
            header('X-Content-Type-Options: nosniff');

            readfile($filePath);
            exit;

        } catch (Throwable $e) {
            error_log('Admin certificate download error: ' . $e->getMessage());
            self::respond(false, 'Unable to download certificate.', null, 500);
        }
    }

    /**
     * PUT /api/admin/certificates/review?id=2
     * Verify or reject a student certificate.
     */
    public static function reviewCertificate(): void
    {
        $adminId = self::getAdminId();

        $certificateId = (int) ($_GET['id'] ?? 0);
        $input = self::getJsonInput();

        $status = strtoupper(trim($input['status'] ?? ''));
        $notes = trim($input['notes'] ?? '');

        if ($certificateId <= 0) {
            self::respond(false, 'Invalid certificate ID.', null, 400);
        }

        if (!in_array($status, ['VERIFIED', 'REJECTED'], true)) {
            self::respond(false, 'Status must be VERIFIED or REJECTED.', null, 400);
        }

        if ($status === 'REJECTED' && $notes === '') {
            self::respond(
                false,
                'Please provide a rejection reason.',
                null,
                400
            );
        }

        try {
            $db = self::getDatabase();
            $db->beginTransaction();

            $stmt = $db->prepare("
                SELECT certificate_id, verification_status
                FROM certificates
                WHERE certificate_id = ?
                FOR UPDATE
            ");

            $stmt->execute([$certificateId]);
            $certificate = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$certificate) {
                $db->rollBack();
                self::respond(false, 'Certificate not found.', null, 404);
            }

            $currentStatus = $certificate['verification_status'];

            if (!in_array($currentStatus, ['PENDING', 'NEEDS_REVIEW'], true)) {
                $db->rollBack();

                self::respond(
                    false,
                    'Only pending or needs-review certificates can be reviewed.',
                    null,
                    409
                );
            }

            $update = $db->prepare("
                UPDATE certificates
                SET verification_status = ?,
                    verification_notes = ?
                WHERE certificate_id = ?
            ");

            $update->execute([
                $status,
                $notes !== '' ? $notes : null,
                $certificateId
            ]);

            $action = $status === 'VERIFIED'
                ? 'STUDENT_CERTIFICATE_VERIFIED'
                : 'STUDENT_CERTIFICATE_REJECTED';

            self::logAction(
                $db,
                $adminId,
                $action,
                $certificateId,
                [
                    'previous_status' => $currentStatus,
                    'new_status' => $status,
                    'notes' => $notes
                ]
            );

            $db->commit();

            self::respond(
                true,
                $status === 'VERIFIED'
                    ? 'Certificate verified successfully.'
                    : 'Certificate rejected successfully.',
                [
                    'certificate_id' => $certificateId,
                    'verification_status' => $status
                ]
            );

        } catch (Throwable $e) {
            if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }

            error_log('Admin certificate review error: ' . $e->getMessage());
            self::respond(false, 'Unable to review certificate.', null, 500);
        }
    }
}
