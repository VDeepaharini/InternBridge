
<?php

require_once __DIR__ . '/../core/Database.php';

class AdminManagementController
{
    /* =========================================================
       COMMON ADMIN HELPERS
    ========================================================= */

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
            self::respond(
                403,
                false,
                'Super Admin access required.'
            );

            return null;
        }

        return (int) $_SESSION['user_id'];
    }

    /**
     * Standard JSON response.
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
     * Record administrative activity.
     */
    private static function logAction(
        PDO $db,
        int $adminId,
        string $action,
        int $studentId,
        array $details
    ): void {
        $stmt = $db->prepare("
            INSERT INTO audit_logs (
                user_id,
                action,
                entity_type,
                entity_id,
                details,
                ip_address
            ) VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $adminId,
            $action,
            'STUDENT',
            $studentId,
            json_encode($details),
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    }

    /**
     * Record company administrative activity.
     */
    private static function logCompanyAction(
        PDO $db,
        int $adminId,
        string $action,
        int $companyId,
        array $details
    ): void {
        $stmt = $db->prepare("
            INSERT INTO audit_logs (
                user_id,
                action,
                entity_type,
                entity_id,
                details,
                ip_address
            ) VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $adminId,
            $action,
            'COMPANY',
            $companyId,
            json_encode($details),
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);
    }


    /* =========================================================
       PHASE 24A: STUDENT MANAGEMENT
    ========================================================= */

    /**
     * GET /api/admin/students
     *
     * Optional filters:
     * ?status=ACTIVE
     * ?search=Alex
     * ?page=1&limit=10
     */
    public static function getStudents(): void
    {
        $adminId = self::getAdminId();

        if ($adminId === null) {
            return;
        }

        try {
            $status = strtoupper(trim($_GET['status'] ?? ''));
            $search = trim($_GET['search'] ?? '');

            $allowedStatuses = [
                '',
                'ACTIVE',
                'INACTIVE',
                'SUSPENDED'
            ];

            if (!in_array($status, $allowedStatuses, true)) {
                self::respond(
                    422,
                    false,
                    'Invalid student status.'
                );
                return;
            }

            $page = max(1, (int) ($_GET['page'] ?? 1));
            $limit = (int) ($_GET['limit'] ?? 10);
            $limit = max(1, min(100, $limit));
            $offset = ($page - 1) * $limit;

            $db = Database::connect();

            $where = ["u.role = 'STUDENT'"];
            $params = [];

            if ($status !== '') {
                $where[] = 'u.account_status = ?';
                $params[] = $status;
            }

            if ($search !== '') {
                $where[] = "(
                    u.full_name LIKE ?
                    OR u.email LIKE ?
                    OR u.phone LIKE ?
                    OR sp.college_name LIKE ?
                )";

                $term = '%' . $search . '%';

                array_push(
                    $params,
                    $term,
                    $term,
                    $term,
                    $term
                );
            }

            $whereSql = implode(' AND ', $where);

            $countStmt = $db->prepare("
                SELECT COUNT(*)
                FROM users u
                LEFT JOIN student_profiles sp
                    ON sp.user_id = u.user_id
                WHERE $whereSql
            ");

            $countStmt->execute($params);
            $total = (int) $countStmt->fetchColumn();

            $sql = "
                SELECT
                    u.user_id,
                    u.full_name,
                    u.email,
                    u.phone,
                    u.account_status,
                    u.email_verified,
                    u.created_at,
                    sp.student_id,
                    sp.college_name,
                    sp.degree,
                    sp.department,
                    sp.graduation_year,
                    sp.current_city,
                    sp.current_state,
                    sp.profile_completed
                FROM users u
                LEFT JOIN student_profiles sp
                    ON sp.user_id = u.user_id
                WHERE $whereSql
                ORDER BY u.created_at DESC, u.user_id DESC
                LIMIT $limit OFFSET $offset
            ";

            $stmt = $db->prepare($sql);
            $stmt->execute($params);

            $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

            self::respond(
                200,
                true,
                'Students retrieved successfully.',
                [
                    'total' => $total,
                    'page' => $page,
                    'limit' => $limit,
                    'total_pages' => (int) ceil($total / $limit),
                    'students' => $students
                ]
            );

        } catch (Throwable $e) {
            error_log(
                'Admin get students error: ' . $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to retrieve students.'
            );
        }
    }

    /**
     * GET /api/admin/students/view?id=1
     */
    public static function getStudentDetails(): void
    {
        $adminId = self::getAdminId();

        if ($adminId === null) {
            return;
        }

        try {
            $studentId = (int) ($_GET['id'] ?? 0);

            if ($studentId <= 0) {
                self::respond(
                    422,
                    false,
                    'Valid student ID is required.'
                );
                return;
            }

            $db = Database::connect();

            $stmt = $db->prepare("
                SELECT
                    u.user_id,
                    u.full_name,
                    u.email,
                    u.phone,
                    u.account_status,
                    u.email_verified,
                    u.created_at,
                    sp.student_id,
                    sp.date_of_birth,
                    sp.gender,
                    sp.college_name,
                    sp.degree,
                    sp.department,
                    sp.graduation_year,
                    sp.current_city,
                    sp.current_state,
                    sp.current_country,
                    sp.preferred_locations,
                    sp.max_commute_distance_km,
                    sp.profile_completed
                FROM users u
                INNER JOIN student_profiles sp
                    ON sp.user_id = u.user_id
                WHERE sp.student_id = ?
                  AND u.role = 'STUDENT'
                LIMIT 1
            ");

            $stmt->execute([$studentId]);

            $student = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$student) {
                self::respond(
                    404,
                    false,
                    'Student not found.'
                );
                return;
            }

            self::respond(
                200,
                true,
                'Student details retrieved successfully.',
                ['student' => $student]
            );

        } catch (Throwable $e) {
            error_log(
                'Admin student details error: ' . $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to retrieve student details.'
            );
        }
    }

    /**
     * PUT /api/admin/students/status?id=1
     *
     * JSON:
     * {
     *   "account_status": "SUSPENDED"
     * }
     */
    public static function updateStudentStatus(): void
    {
        $adminId = self::getAdminId();

        if ($adminId === null) {
            return;
        }

        $db = null;

        try {
            $studentId = (int) ($_GET['id'] ?? 0);
            $input = self::getJsonInput();

            $newStatus = strtoupper(
                trim($input['account_status'] ?? '')
            );

            $allowedStatuses = [
                'ACTIVE',
                'INACTIVE',
                'SUSPENDED'
            ];

            if ($studentId <= 0) {
                self::respond(
                    422,
                    false,
                    'Valid student ID is required.'
                );
                return;
            }

            if (!in_array($newStatus, $allowedStatuses, true)) {
                self::respond(
                    422,
                    false,
                    'Invalid account status.'
                );
                return;
            }

            $db = Database::connect();
            $db->beginTransaction();

            $stmt = $db->prepare("
                SELECT
                    u.user_id,
                    u.account_status
                FROM users u
                INNER JOIN student_profiles sp
                    ON sp.user_id = u.user_id
                WHERE sp.student_id = ?
                  AND u.role = 'STUDENT'
                LIMIT 1
                FOR UPDATE
            ");

            $stmt->execute([$studentId]);

            $student = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$student) {
                $db->rollBack();

                self::respond(
                    404,
                    false,
                    'Student not found.'
                );
                return;
            }

            $oldStatus = $student['account_status'];

            if ($oldStatus === $newStatus) {
                $db->rollBack();

                self::respond(
                    200,
                    true,
                    'Student already has this account status.',
                    [
                        'student_id' => $studentId,
                        'account_status' => $newStatus
                    ]
                );
                return;
            }

            $update = $db->prepare("
                UPDATE users
                SET account_status = ?
                WHERE user_id = ?
                  AND role = 'STUDENT'
            ");

            $update->execute([
                $newStatus,
                $student['user_id']
            ]);

            self::logAction(
                $db,
                $adminId,
                'STUDENT_STATUS_UPDATED',
                $studentId,
                [
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus
                ]
            );

            $db->commit();

            self::respond(
                200,
                true,
                'Student account status updated successfully.',
                [
                    'student_id' => $studentId,
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus
                ]
            );

        } catch (Throwable $e) {
            if ($db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }

            error_log(
                'Admin update student status error: ' . $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to update student account status.'
            );
        }
    }


    /* =========================================================
       PHASE 24B: COMPANY MANAGEMENT
    ========================================================= */

    /**
     * GET /api/admin/managed-companies
     *
     * Optional filters:
     * ?status=ACTIVE
     * ?verification_status=APPROVED
     * ?search=Demo
     * ?page=1&limit=10
     */
    public static function getManagedCompanies(): void
    {
        $adminId = self::getAdminId();

        if ($adminId === null) {
            return;
        }

        try {
            $status = strtoupper(
                trim($_GET['status'] ?? '')
            );

            $verification = strtoupper(
                trim($_GET['verification_status'] ?? '')
            );

            $search = trim($_GET['search'] ?? '');

            $allowedStatuses = [
                '',
                'ACTIVE',
                'INACTIVE',
                'SUSPENDED'
            ];

            $allowedVerification = [
                '',
                'PENDING',
                'APPROVED',
                'REJECTED'
            ];

            if (!in_array($status, $allowedStatuses, true)) {
                self::respond(
                    422,
                    false,
                    'Invalid account status.'
                );
                return;
            }

            if (!in_array(
                $verification,
                $allowedVerification,
                true
            )) {
                self::respond(
                    422,
                    false,
                    'Invalid verification status.'
                );
                return;
            }

            $page = max(1, (int) ($_GET['page'] ?? 1));
            $limit = max(
                1,
                min(100, (int) ($_GET['limit'] ?? 10))
            );

            $offset = ($page - 1) * $limit;

            $db = Database::connect();

            $where = ["u.role = 'COMPANY_ADMIN'"];
            $params = [];

            if ($status !== '') {
                $where[] = 'u.account_status = ?';
                $params[] = $status;
            }

            if ($verification !== '') {
                $where[] = 'c.verification_status = ?';
                $params[] = $verification;
            }

            if ($search !== '') {
                $where[] = "(
                    c.company_name LIKE ?
                    OR u.full_name LIKE ?
                    OR u.email LIKE ?
                )";

                $term = '%' . $search . '%';

                array_push(
                    $params,
                    $term,
                    $term,
                    $term
                );
            }

            $whereSql = implode(' AND ', $where);

            $count = $db->prepare("
                SELECT COUNT(*)
                FROM companies c
                INNER JOIN users u
                    ON u.user_id = c.owner_user_id
                WHERE $whereSql
            ");

            $count->execute($params);

            $total = (int) $count->fetchColumn();

            $sql = "
                SELECT
                    c.company_id,
                    c.owner_user_id,
                    c.company_name,
                    c.website,
                    c.industry,
                    c.description,
                    c.verification_status,
                    c.created_at,
                    u.full_name AS owner_name,
                    u.email AS owner_email,
                    u.phone AS owner_phone,
                    u.account_status,
                    (
                        SELECT COUNT(*)
                        FROM internships i
                        WHERE i.company_id = c.company_id
                    ) AS total_internships,
                    (
                        SELECT COUNT(*)
                        FROM internships i
                        WHERE i.company_id = c.company_id
                          AND i.status = 'PUBLISHED'
                    ) AS published_internships
                FROM companies c
                INNER JOIN users u
                    ON u.user_id = c.owner_user_id
                WHERE $whereSql
                ORDER BY c.created_at DESC, c.company_id DESC
                LIMIT $limit OFFSET $offset
            ";

            $stmt = $db->prepare($sql);
            $stmt->execute($params);

            $companies = $stmt->fetchAll(PDO::FETCH_ASSOC);

            self::respond(
                200,
                true,
                'Companies retrieved successfully.',
                [
                    'total' => $total,
                    'page' => $page,
                    'limit' => $limit,
                    'total_pages' => (int) ceil($total / $limit),
                    'companies' => $companies
                ]
            );

        } catch (Throwable $e) {
            error_log(
                'Admin managed companies error: ' . $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to retrieve companies.'
            );
        }
    }

    /**
     * GET /api/admin/managed-companies/view?id=1
     */
    public static function getManagedCompanyDetails(): void
    {
        $adminId = self::getAdminId();

        if ($adminId === null) {
            return;
        }

        try {
            $companyId = (int) ($_GET['id'] ?? 0);

            if ($companyId <= 0) {
                self::respond(
                    422,
                    false,
                    'Valid company ID is required.'
                );
                return;
            }

            $db = Database::connect();

            $stmt = $db->prepare("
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
                    u.account_status,
                    u.email_verified
                FROM companies c
                INNER JOIN users u
                    ON u.user_id = c.owner_user_id
                WHERE c.company_id = ?
                  AND u.role = 'COMPANY_ADMIN'
                LIMIT 1
            ");

            $stmt->execute([$companyId]);

            $company = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$company) {
                self::respond(
                    404,
                    false,
                    'Company not found.'
                );
                return;
            }

            $officeStmt = $db->prepare("
                SELECT COUNT(*)
                FROM company_offices
                WHERE company_id = ?
            ");

            $officeStmt->execute([$companyId]);

            $documentStmt = $db->prepare("
                SELECT COUNT(*)
                FROM company_verification_documents
                WHERE company_id = ?
            ");

            $documentStmt->execute([$companyId]);

            $internshipStmt = $db->prepare("
                SELECT
                    COUNT(*) AS total,
                    COALESCE(
                        SUM(status = 'PUBLISHED'),
                        0
                    ) AS published
                FROM internships
                WHERE company_id = ?
            ");

            $internshipStmt->execute([$companyId]);

            $company['total_offices'] =
                (int) $officeStmt->fetchColumn();

            $company['total_documents'] =
                (int) $documentStmt->fetchColumn();

            $company['internship_summary'] =
                $internshipStmt->fetch(PDO::FETCH_ASSOC);

            self::respond(
                200,
                true,
                'Company details retrieved successfully.',
                [
                    'company' => $company
                ]
            );

        } catch (Throwable $e) {
            error_log(
                'Admin company details error: ' . $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to retrieve company details.'
            );
        }
    }

    /**
     * PUT /api/admin/managed-companies/status?id=1
     *
     * JSON:
     * {
     *   "account_status": "SUSPENDED"
     * }
     *
     * Does not change verification_status.
     */
    public static function updateCompanyStatus(): void
    {
        $adminId = self::getAdminId();

        if ($adminId === null) {
            return;
        }

        $db = null;

        try {
            $companyId = (int) ($_GET['id'] ?? 0);

            $input = self::getJsonInput();

            $newStatus = strtoupper(
                trim($input['account_status'] ?? '')
            );

            $allowedStatuses = [
                'ACTIVE',
                'INACTIVE',
                'SUSPENDED'
            ];

            if ($companyId <= 0) {
                self::respond(
                    422,
                    false,
                    'Valid company ID is required.'
                );
                return;
            }

            if (!in_array($newStatus, $allowedStatuses, true)) {
                self::respond(
                    422,
                    false,
                    'Invalid account status.'
                );
                return;
            }

            $db = Database::connect();
            $db->beginTransaction();

            $stmt = $db->prepare("
                SELECT
                    u.user_id,
                    u.account_status,
                    c.verification_status
                FROM companies c
                INNER JOIN users u
                    ON u.user_id = c.owner_user_id
                WHERE c.company_id = ?
                  AND u.role = 'COMPANY_ADMIN'
                LIMIT 1
                FOR UPDATE
            ");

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

            $oldStatus = $company['account_status'];

            if ($oldStatus === $newStatus) {
                $db->rollBack();

                self::respond(
                    200,
                    true,
                    'Company already has this account status.',
                    [
                        'company_id' => $companyId,
                        'account_status' => $newStatus,
                        'verification_status' =>
                            $company['verification_status']
                    ]
                );
                return;
            }

            $update = $db->prepare("
                UPDATE users
                SET account_status = ?
                WHERE user_id = ?
                  AND role = 'COMPANY_ADMIN'
            ");

            $update->execute([
                $newStatus,
                $company['user_id']
            ]);

            self::logCompanyAction(
                $db,
                $adminId,
                'COMPANY_STATUS_UPDATED',
                $companyId,
                [
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                    'verification_status' =>
                        $company['verification_status']
                ]
            );

            $db->commit();

            self::respond(
                200,
                true,
                'Company account status updated successfully.',
                [
                    'company_id' => $companyId,
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                    'verification_status' =>
                        $company['verification_status']
                ]
            );

        } catch (Throwable $e) {
            if (
                $db instanceof PDO &&
                $db->inTransaction()
            ) {
                $db->rollBack();
            }

            error_log(
                'Admin company status error: ' . $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to update company account status.'
            );
        }
    }
}
