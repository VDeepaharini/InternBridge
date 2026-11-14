
<?php

require_once __DIR__ . '/../core/Database.php';

class AdminInternshipController
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    private function respond(int $status, array $data): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data);
    }

    private function getAdminId(): ?int
    {
        if (
            !isset($_SESSION['user_id']) ||
            ($_SESSION['role'] ?? '') !== 'SUPER_ADMIN'
        ) {
            $this->respond(403, [
                'success' => false,
                'message' => 'Super Admin access required.'
            ]);

            return null;
        }

        return (int) $_SESSION['user_id'];
    }

    private function getJsonInput(): array
    {
        $input = json_decode(
            file_get_contents('php://input'),
            true
        );

        return is_array($input) ? $input : [];
    }

    private function getInternshipId(): ?int
    {
        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

        if (!$id || $id < 1) {
            $this->respond(400, [
                'success' => false,
                'message' => 'A valid internship ID is required.'
            ]);

            return null;
        }

        return (int) $id;
    }

    /**
     * GET /api/admin/internships
     *
     * Optional query parameters:
     * status, company_id, search, page, limit
     */
    public function getInternships(): void
    {
        if ($this->getAdminId() === null) {
            return;
        }

        $status = strtoupper(trim($_GET['status'] ?? ''));
        $search = trim($_GET['search'] ?? '');
        $companyId = filter_var(
            $_GET['company_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = (int) ($_GET['limit'] ?? 10);
        $limit = max(1, min(100, $limit));
        $offset = ($page - 1) * $limit;

        $allowedStatuses = [
            'DRAFT',
            'PUBLISHED',
            'CLOSED',
            'CANCELLED'
        ];

        if ($status !== '' && !in_array($status, $allowedStatuses, true)) {
            $this->respond(400, [
                'success' => false,
                'message' => 'Invalid internship status.'
            ]);
            return;
        }

        if (
            isset($_GET['company_id']) &&
            $_GET['company_id'] !== '' &&
            (!$companyId || $companyId < 1)
        ) {
            $this->respond(400, [
                'success' => false,
                'message' => 'Invalid company ID.'
            ]);
            return;
        }

        $where = [];
        $params = [];

        if ($status !== '') {
            $where[] = 'i.status = ?';
            $params[] = $status;
        }

        if ($companyId) {
            $where[] = 'i.company_id = ?';
            $params[] = $companyId;
        }

        if ($search !== '') {
            $where[] = '(
                i.title LIKE ?
                OR c.company_name LIKE ?
                OR CAST(i.internship_id AS CHAR) LIKE ?
            )';

            $term = '%' . $search . '%';
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        $whereSql = $where
            ? 'WHERE ' . implode(' AND ', $where)
            : '';

        $countStmt = $this->db->prepare(
            "SELECT COUNT(*)
             FROM internships i
             INNER JOIN companies c
                ON c.company_id = i.company_id
             $whereSql"
        );

        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "
            SELECT
                i.internship_id,
                i.company_id,
                i.office_id,
                i.title,
                i.compensation_type,
                i.compensation_amount,
                i.employment_type,
                i.work_mode,
                i.duration_weeks,
                i.application_deadline,
                i.status,
                i.vacancies,
                i.created_at,
                i.updated_at,

                c.company_name,
                c.verification_status,
                u.account_status AS company_account_status,

                o.office_name,
                o.city,
                o.state,
                o.country,

                COUNT(DISTINCT a.application_id) AS total_applications

            FROM internships i

            INNER JOIN companies c
                ON c.company_id = i.company_id

            INNER JOIN users u
                ON u.user_id = c.owner_user_id

            LEFT JOIN company_offices o
                ON o.office_id = i.office_id

            LEFT JOIN applications a
                ON a.internship_id = i.internship_id

            $whereSql

            GROUP BY i.internship_id

            ORDER BY i.created_at DESC

            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->db->prepare($sql);

        foreach ($params as $index => $value) {
            $stmt->bindValue($index + 1, $value);
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

        $stmt->execute();

        $internships = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->respond(200, [
            'success' => true,
            'message' => 'Internships retrieved successfully.',
            'data' => [
                'internships' => $internships,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'total_pages' => (int) ceil($total / $limit)
                ]
            ]
        ]);
    }

    /**
     * GET /api/admin/internships/view?id=1
     */
    public function getInternshipDetails(): void
    {
        if ($this->getAdminId() === null) {
            return;
        }

        $internshipId = $this->getInternshipId();

        if ($internshipId === null) {
            return;
        }

        $stmt = $this->db->prepare(
            'SELECT
                i.*,

                c.company_name,
                c.website,
                c.industry,
                c.description AS company_description,
                c.verification_status,

                u.full_name AS company_owner_name,
                u.email AS company_owner_email,
                u.account_status AS company_account_status,

                o.office_name,
                o.address AS office_address,
                o.city,
                o.state,
                o.country,
                o.postal_code,

                (
                    SELECT COUNT(*)
                    FROM applications a
                    WHERE a.internship_id = i.internship_id
                ) AS total_applications,

                (
                    SELECT COUNT(*)
                    FROM applications a
                    WHERE a.internship_id = i.internship_id
                      AND a.application_status = "SELECTED"
                ) AS selected_applications

             FROM internships i

             INNER JOIN companies c
                ON c.company_id = i.company_id

             INNER JOIN users u
                ON u.user_id = c.owner_user_id

             LEFT JOIN company_offices o
                ON o.office_id = i.office_id

             WHERE i.internship_id = ?'
        );

        $stmt->execute([$internshipId]);

        $internship = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$internship) {
            $this->respond(404, [
                'success' => false,
                'message' => 'Internship not found.'
            ]);
            return;
        }

        $skillStmt = $this->db->prepare(
            'SELECT
                s.skill_id,
                s.skill_name,
                s.skill_category,
                irs.importance

             FROM internship_required_skills irs

             INNER JOIN skills s
                ON s.skill_id = irs.skill_id

             WHERE irs.internship_id = ?

             ORDER BY irs.importance, s.skill_name'
        );

        $skillStmt->execute([$internshipId]);

        $internship['required_skills'] =
            $skillStmt->fetchAll(PDO::FETCH_ASSOC);

        $this->respond(200, [
            'success' => true,
            'message' => 'Internship details retrieved successfully.',
            'data' => $internship
        ]);
    }

    /**
     * PUT /api/admin/internships/status?id=1
     *
     * JSON body:
     * {
     *   "status": "CLOSED",
     *   "remarks": "Reason for moderation"
     * }
     */
    public function updateInternshipStatus(): void
    {
        $adminId = $this->getAdminId();

        if ($adminId === null) {
            return;
        }

        $internshipId = $this->getInternshipId();

        if ($internshipId === null) {
            return;
        }

        $input = $this->getJsonInput();

        $newStatus = strtoupper(
            trim($input['status'] ?? '')
        );

        $remarks = trim($input['remarks'] ?? '');

        if (strlen($remarks) > 1000) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Remarks cannot exceed 1000 characters.'
            ]);
            return;
        }

        $allowedStatuses = [
            'PUBLISHED',
            'CLOSED',
            'CANCELLED'
        ];

        if (!in_array($newStatus, $allowedStatuses, true)) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Invalid moderation status. Allowed values: PUBLISHED, CLOSED, CANCELLED.'
            ]);
            return;
        }

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                'SELECT
                    i.internship_id,
                    i.company_id,
                    i.title,
                    i.status,
                    c.verification_status,
                    u.account_status

                 FROM internships i

                 INNER JOIN companies c
                    ON c.company_id = i.company_id

                 INNER JOIN users u
                    ON u.user_id = c.owner_user_id

                 WHERE i.internship_id = ?

                 FOR UPDATE'
            );

            $stmt->execute([$internshipId]);

            $internship = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$internship) {
                $this->db->rollBack();

                $this->respond(404, [
                    'success' => false,
                    'message' => 'Internship not found.'
                ]);
                return;
            }

            $oldStatus = $internship['status'];

            $allowedTransitions = [
                'PUBLISHED' => ['CLOSED', 'CANCELLED'],
                'CLOSED' => ['PUBLISHED', 'CANCELLED'],
                'CANCELLED' => []
            ];

            if (
                !isset($allowedTransitions[$oldStatus]) ||
                !in_array(
                    $newStatus,
                    $allowedTransitions[$oldStatus],
                    true
                )
            ) {
                $this->db->rollBack();

                $this->respond(409, [
                    'success' => false,
                    'message' => "The internship cannot be changed from {$oldStatus} to {$newStatus}."
                ]);
                return;
            }

            if (
                $newStatus === 'PUBLISHED' &&
                (
                    $internship['verification_status'] !== 'APPROVED' ||
                    $internship['account_status'] !== 'ACTIVE'
                )
            ) {
                $this->db->rollBack();

                $this->respond(422, [
                    'success' => false,
                    'message' => 'The internship cannot be reopened because its company is not approved or its account is not active.'
                ]);
                return;
            }

            $updateStmt = $this->db->prepare(
                'UPDATE internships
                 SET status = ?
                 WHERE internship_id = ?'
            );

            $updateStmt->execute([
                $newStatus,
                $internshipId
            ]);

            $details = json_encode([
                'internship_title' => $internship['title'],
                'company_id' => (int) $internship['company_id'],
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'remarks' => $remarks !== '' ? $remarks : null
            ]);

            $auditStmt = $this->db->prepare(
                'INSERT INTO audit_logs
                    (
                        user_id,
                        action,
                        entity_type,
                        entity_id,
                        details,
                        ip_address
                    )
                 VALUES (?, ?, ?, ?, ?, ?)'
            );

            $auditStmt->execute([
                $adminId,
                'ADMIN_INTERNSHIP_STATUS_UPDATED',
                'INTERNSHIP',
                $internshipId,
                $details,
                $_SERVER['REMOTE_ADDR'] ?? null
            ]);

            $this->db->commit();

            $this->respond(200, [
                'success' => true,
                'message' => 'Internship status updated successfully.',
                'data' => [
                    'internship_id' => $internshipId,
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                    'company_id' => (int) $internship['company_id']
                ]
            ]);

        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log(
                'Admin internship moderation error: ' . $e->getMessage()
            );

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to update internship status.'
            ]);
        }
    }
}
