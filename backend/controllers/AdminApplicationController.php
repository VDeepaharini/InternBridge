
<?php

require_once __DIR__ . '/../core/Database.php';

class AdminApplicationController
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

    private function getApplicationId(): ?int
    {
        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

        if (!$id || $id < 1) {
            $this->respond(400, [
                'success' => false,
                'message' => 'A valid application ID is required.'
            ]);

            return null;
        }

        return (int) $id;
    }

    /**
     * GET /api/admin/applications
     */
    public function getApplications(): void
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

        $internshipId = filter_var(
            $_GET['internship_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = max(1, min(100, (int) ($_GET['limit'] ?? 10)));
        $offset = ($page - 1) * $limit;

        $allowedStatuses = [
            'APPLIED',
            'UNDER_REVIEW',
            'SHORTLISTED',
            'SELECTED',
            'REJECTED',
            'WITHDRAWN'
        ];

        if (
            $status !== '' &&
            !in_array($status, $allowedStatuses, true)
        ) {
            $this->respond(400, [
                'success' => false,
                'message' => 'Invalid application status.'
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

        if (
            isset($_GET['internship_id']) &&
            $_GET['internship_id'] !== '' &&
            (!$internshipId || $internshipId < 1)
        ) {
            $this->respond(400, [
                'success' => false,
                'message' => 'Invalid internship ID.'
            ]);
            return;
        }

        $where = [];
        $params = [];

        if ($status !== '') {
            $where[] = 'a.application_status = :status';
            $params[':status'] = $status;
        }

        if ($companyId) {
            $where[] = 'i.company_id = :company_id';
            $params[':company_id'] = $companyId;
        }

        if ($internshipId) {
            $where[] = 'i.internship_id = :internship_id';
            $params[':internship_id'] = $internshipId;
        }

        if ($search !== '') {
            $where[] = '(
                u.full_name LIKE :search_name
                OR u.email LIKE :search_email
                OR c.company_name LIKE :search_company
                OR i.title LIKE :search_title
                OR CAST(a.application_id AS CHAR) LIKE :search_id
            )';

            $term = '%' . $search . '%';

            $params[':search_name'] = $term;
            $params[':search_email'] = $term;
            $params[':search_company'] = $term;
            $params[':search_title'] = $term;
            $params[':search_id'] = $term;
        }

        $whereSql = $where
            ? 'WHERE ' . implode(' AND ', $where)
            : '';

        $countStmt = $this->db->prepare(
            "SELECT COUNT(*)
             FROM applications a
             INNER JOIN users u
                ON u.user_id = a.student_id
             INNER JOIN internships i
                ON i.internship_id = a.internship_id
             INNER JOIN companies c
                ON c.company_id = i.company_id
             $whereSql"
        );

        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "
            SELECT
                a.application_id,
                a.student_id,
                a.internship_id,
                a.resume_id,
                a.application_status,
                a.applied_at,
                a.updated_at,

                u.full_name AS student_name,
                u.email AS student_email,

                sp.college_name,
                sp.degree,
                sp.department,
                sp.graduation_year,

                i.title AS internship_title,
                i.work_mode,
                i.compensation_type,

                c.company_id,
                c.company_name,
                c.verification_status,

                rv.original_filename AS resume_filename,
                rv.file_type AS resume_file_type,
                rv.analysis_status AS resume_analysis_status,

                (
                    SELECT COUNT(*)
                    FROM assessment_attempts aa
                    WHERE aa.application_id = a.application_id
                ) AS total_assessment_attempts,

                (
                    SELECT MAX(aa.score)
                    FROM assessment_attempts aa
                    WHERE aa.application_id = a.application_id
                      AND aa.attempt_status = 'EVALUATED'
                ) AS best_assessment_score

            FROM applications a

            INNER JOIN users u
                ON u.user_id = a.student_id

            INNER JOIN internships i
                ON i.internship_id = a.internship_id

            INNER JOIN companies c
                ON c.company_id = i.company_id

            LEFT JOIN student_profiles sp
                ON sp.student_id = a.student_id

            LEFT JOIN resume_versions rv
                ON rv.resume_id = a.resume_id
               AND rv.student_id = a.student_id

            $whereSql

            ORDER BY a.applied_at DESC

            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->db->prepare($sql);

        foreach ($params as $placeholder => $value) {
            $stmt->bindValue($placeholder, $value);
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

        $stmt->execute();

        $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->respond(200, [
            'success' => true,
            'message' => 'Applications retrieved successfully.',
            'data' => [
                'applications' => $applications,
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
     * GET /api/admin/applications/view?id=1
     */
    public function getApplicationDetails(): void
    {
        if ($this->getAdminId() === null) {
            return;
        }

        $applicationId = $this->getApplicationId();

        if ($applicationId === null) {
            return;
        }

        $stmt = $this->db->prepare(
            'SELECT
                a.application_id,
                a.student_id,
                a.internship_id,
                a.resume_id,
                a.application_status,
                a.cover_letter,
                a.applied_at,
                a.updated_at,

                u.full_name AS student_name,
                u.email AS student_email,
                u.phone AS student_phone,
                u.account_status AS student_account_status,

                sp.college_name,
                sp.degree,
                sp.department,
                sp.graduation_year,
                sp.current_city,
                sp.current_state,

                i.title AS internship_title,
                i.description AS internship_description,
                i.work_mode,
                i.employment_type,
                i.compensation_type,
                i.compensation_amount,
                i.duration_weeks,
                i.application_deadline,
                i.status AS internship_status,

                c.company_id,
                c.company_name,
                c.website,
                c.industry,
                c.verification_status,

                rv.original_filename AS resume_filename,
                rv.file_type AS resume_file_type,
                rv.analysis_status AS resume_analysis_status,
                rv.uploaded_at AS resume_uploaded_at

             FROM applications a

             INNER JOIN users u
                ON u.user_id = a.student_id

             LEFT JOIN student_profiles sp
                ON sp.student_id = a.student_id

             INNER JOIN internships i
                ON i.internship_id = a.internship_id

             INNER JOIN companies c
                ON c.company_id = i.company_id

             LEFT JOIN resume_versions rv
                ON rv.resume_id = a.resume_id
               AND rv.student_id = a.student_id

             WHERE a.application_id = ?'
        );

        $stmt->execute([$applicationId]);

        $application = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$application) {
            $this->respond(404, [
                'success' => false,
                'message' => 'Application not found.'
            ]);
            return;
        }

        $historyStmt = $this->db->prepare(
            'SELECT
                h.history_id,
                h.old_status,
                h.new_status,
                h.changed_by,
                h.remarks,
                h.changed_at,
                u.full_name AS changed_by_name,
                u.email AS changed_by_email,
                u.role AS changed_by_role

             FROM application_status_history h

             LEFT JOIN users u
                ON u.user_id = h.changed_by

             WHERE h.application_id = ?

             ORDER BY h.changed_at ASC, h.history_id ASC'
        );

        $historyStmt->execute([$applicationId]);

        $application['status_history'] =
            $historyStmt->fetchAll(PDO::FETCH_ASSOC);

        $assessmentStmt = $this->db->prepare(
            'SELECT
                aa.attempt_id,
                aa.assessment_id,
                aa.started_at,
                aa.submitted_at,
                aa.score,
                aa.attempt_status,
                ia.title AS assessment_title,
                ia.total_marks,
                ia.passing_marks

             FROM assessment_attempts aa

             INNER JOIN internship_assessments ia
                ON ia.assessment_id = aa.assessment_id

             WHERE aa.application_id = ?

             ORDER BY aa.started_at DESC'
        );

        $assessmentStmt->execute([$applicationId]);

        $application['assessment_attempts'] =
            $assessmentStmt->fetchAll(PDO::FETCH_ASSOC);

        $this->respond(200, [
            'success' => true,
            'message' => 'Application details retrieved successfully.',
            'data' => $application
        ]);
    }

    /**
     * PUT /api/admin/applications/status?id=1
     *
     * JSON:
     * {
     *   "application_status": "UNDER_REVIEW",
     *   "remarks": "Application restored for review."
     * }
     */
    public function updateApplicationStatus(): void
    {
        $adminId = $this->getAdminId();

        if ($adminId === null) {
            return;
        }

        $applicationId = $this->getApplicationId();

        if ($applicationId === null) {
            return;
        }

        $input = $this->getJsonInput();

        $newStatus = strtoupper(
            trim($input['application_status'] ?? '')
        );

        $remarks = trim($input['remarks'] ?? '');

        $allowedStatuses = [
            'UNDER_REVIEW',
            'REJECTED'
        ];

        if (!in_array($newStatus, $allowedStatuses, true)) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Admin can only move an eligible application to UNDER_REVIEW or REJECTED.'
            ]);
            return;
        }

        if ($remarks === '' || mb_strlen($remarks) > 5000) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Remarks are required and must not exceed 5000 characters.'
            ]);
            return;
        }

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                'SELECT
                    a.application_id,
                    a.application_status,
                    a.student_id,
                    a.internship_id,
                    i.title AS internship_title

                 FROM applications a

                 INNER JOIN internships i
                    ON i.internship_id = a.internship_id

                 WHERE a.application_id = ?

                 FOR UPDATE'
            );

            $stmt->execute([$applicationId]);

            $application = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$application) {
                $this->db->rollBack();

                $this->respond(404, [
                    'success' => false,
                    'message' => 'Application not found.'
                ]);
                return;
            }

            $oldStatus = $application['application_status'];

            // SELECTED and WITHDRAWN remain final.
            // REJECTED can be restored only to UNDER_REVIEW.
            $finalStatuses = [
                'SELECTED',
                'WITHDRAWN'
            ];

            if (in_array($oldStatus, $finalStatuses, true)) {
                $this->db->rollBack();

                $this->respond(409, [
                    'success' => false,
                    'message' => 'This application is already in a final status and cannot be changed.'
                ]);
                return;
            }

            if (
                $oldStatus === 'REJECTED' &&
                $newStatus !== 'UNDER_REVIEW'
            ) {
                $this->db->rollBack();

                $this->respond(409, [
                    'success' => false,
                    'message' => 'Rejected applications can only be restored to UNDER_REVIEW.'
                ]);
                return;
            }

            if ($oldStatus === $newStatus) {
                $this->db->rollBack();

                $this->respond(409, [
                    'success' => false,
                    'message' => 'The application already has this status.'
                ]);
                return;
            }

            $updateStmt = $this->db->prepare(
                'UPDATE applications
                 SET application_status = ?
                 WHERE application_id = ?'
            );

            $updateStmt->execute([
                $newStatus,
                $applicationId
            ]);

            $historyStmt = $this->db->prepare(
                'INSERT INTO application_status_history
                    (
                        application_id,
                        old_status,
                        new_status,
                        changed_by,
                        remarks
                    )
                 VALUES (?, ?, ?, ?, ?)'
            );

            $historyRemarks = $oldStatus === 'REJECTED'
                ? '[ADMIN RESTORATION] ' . $remarks
                : '[ADMIN INTERVENTION] ' . $remarks;

            $historyStmt->execute([
                $applicationId,
                $oldStatus,
                $newStatus,
                $adminId,
                $historyRemarks
            ]);

            $details = json_encode([
                'student_id' => (int) $application['student_id'],
                'internship_id' => (int) $application['internship_id'],
                'internship_title' => $application['internship_title'],
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'remarks' => $remarks,
                'intervention_type' => $oldStatus === 'REJECTED'
                    ? 'ADMIN_RESTORATION'
                    : 'ADMIN'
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

            $auditAction = $oldStatus === 'REJECTED'
                ? 'ADMIN_APPLICATION_RESTORED'
                : 'ADMIN_APPLICATION_STATUS_UPDATED';

            $auditStmt->execute([
                $adminId,
                $auditAction,
                'APPLICATION',
                $applicationId,
                $details,
                $_SERVER['REMOTE_ADDR'] ?? null
            ]);

            $this->db->commit();

            $this->respond(200, [
                'success' => true,
                'message' => $oldStatus === 'REJECTED'
                    ? 'Rejected application restored to Under Review successfully.'
                    : 'Administrative application status update completed.',
                'data' => [
                    'application_id' => $applicationId,
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                    'changed_by' => $adminId,
                    'intervention_type' => $oldStatus === 'REJECTED'
                        ? 'ADMIN_RESTORATION'
                        : 'ADMIN'
                ]
            ]);

        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log(
                'Admin application update error: ' . $e->getMessage()
            );

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to update application status.'
            ]);
        }
    }
}
