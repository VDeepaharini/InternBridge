
<?php

class ApplicationController
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connect();

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    private function respond(int $status, array $data): void
    {
        http_response_code($status);
        echo json_encode($data);
    }

    private function input(): array
    {
        $data = json_decode(file_get_contents('php://input'), true);
        return is_array($data) ? $data : [];
    }

    private function requireRole(string $role): ?int
    {
        if (
            empty($_SESSION['user_id']) ||
            ($_SESSION['role'] ?? '') !== $role
        ) {
            $this->respond(403, [
                'success' => false,
                'message' => 'You are not authorized to access this resource.'
            ]);
            return null;
        }

        return (int) $_SESSION['user_id'];
    }

    // ------------------------------------------------
    // STUDENT: APPLY FOR AN INTERNSHIP
    // POST /api/applications
    // ------------------------------------------------

    public function apply(): void
    {
        $studentId = $this->requireRole('STUDENT');

        if ($studentId === null) {
            return;
        }

        $data = $this->input();

        $internshipId = filter_var(
            $data['internship_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $coverLetter = trim($data['cover_letter'] ?? '');

        if (!$internshipId || $internshipId < 1) {
            $this->respond(422, [
                'success' => false,
                'message' => 'A valid internship_id is required.'
            ]);
            return;
        }

        if (mb_strlen($coverLetter) > 10000) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Cover letter must not exceed 10000 characters.'
            ]);
            return;
        }

        try {
            // Only published internships from approved companies are eligible.
            $internshipStmt = $this->db->prepare(
                'SELECT i.internship_id, i.application_deadline
                 FROM internships i
                 INNER JOIN companies c ON c.company_id = i.company_id
                 WHERE i.internship_id = ?
                   AND i.status = "PUBLISHED"
                   AND c.verification_status = "APPROVED"
                 LIMIT 1'
            );

            $internshipStmt->execute([$internshipId]);
            $internship = $internshipStmt->fetch(PDO::FETCH_ASSOC);

            if (!$internship) {
                $this->respond(404, [
                    'success' => false,
                    'message' => 'Internship not found or is not available.'
                ]);
                return;
            }

            if (
                !empty($internship['application_deadline']) &&
                $internship['application_deadline'] < date('Y-m-d')
            ) {
                $this->respond(409, [
                    'success' => false,
                    'message' => 'The application deadline has passed.'
                ]);
                return;
            }

            // Attach the student's current resume version.
            $resumeStmt = $this->db->prepare(
                'SELECT resume_id
                 FROM resume_versions
                 WHERE student_id = ?
                   AND is_current = 1
                 ORDER BY uploaded_at DESC
                 LIMIT 1'
            );

            $resumeStmt->execute([$studentId]);
            $resumeId = $resumeStmt->fetchColumn();

            if (!$resumeId) {
                $this->respond(409, [
                    'success' => false,
                    'message' => 'Upload and select a current resume before applying.'
                ]);
                return;
            }

            // Prevent duplicate applications.
            $duplicateStmt = $this->db->prepare(
                'SELECT application_id
                 FROM applications
                 WHERE student_id = ? AND internship_id = ?
                 LIMIT 1'
            );

            $duplicateStmt->execute([$studentId, $internshipId]);

            if ($duplicateStmt->fetchColumn()) {
                $this->respond(409, [
                    'success' => false,
                    'message' => 'You have already applied for this internship.'
                ]);
                return;
            }

            $this->db->beginTransaction();

            $insert = $this->db->prepare(
                'INSERT INTO applications
                 (student_id, internship_id, resume_id,
                  application_status, cover_letter)
                 VALUES (?, ?, ?, "APPLIED", ?)'
            );

            $insert->execute([
                $studentId,
                $internshipId,
                $resumeId,
                $coverLetter !== '' ? $coverLetter : null
            ]);

            $applicationId = (int) $this->db->lastInsertId();

            $history = $this->db->prepare(
                'INSERT INTO application_status_history
                 (application_id, old_status, new_status, changed_by, remarks)
                 VALUES (?, NULL, "APPLIED", ?, ?)'
            );

            $history->execute([
                $applicationId,
                $studentId,
                'Application submitted by student.'
            ]);

            $this->db->commit();

            $this->respond(201, [
                'success' => true,
                'message' => 'Internship application submitted successfully.',
                'data' => [
                    'application_id' => $applicationId,
                    'internship_id' => (int) $internshipId,
                    'resume_id' => (int) $resumeId,
                    'application_status' => 'APPLIED'
                ]
            ]);

        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            // Also handles a duplicate-key race condition.
            if ($e->getCode() === '23000') {
                $this->respond(409, [
                    'success' => false,
                    'message' => 'An application already exists or a referenced record is invalid.'
                ]);
                return;
            }

            error_log('Apply internship error: ' . $e->getMessage());

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to submit application.'
            ]);

        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log('Apply internship error: ' . $e->getMessage());

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to submit application.'
            ]);
        }
    }

    // ------------------------------------------------
    // STUDENT: VIEW OWN APPLICATIONS
    // GET /api/applications
    // ------------------------------------------------

    public function getStudentApplications(): void
    {
        $studentId = $this->requireRole('STUDENT');

        if ($studentId === null) {
            return;
        }

        $stmt = $this->db->prepare(
            'SELECT
                a.application_id,
                a.internship_id,
                a.resume_id,
                a.application_status,
                a.cover_letter,
                a.applied_at,
                a.updated_at,
                i.title AS internship_title,
                i.work_mode,
                i.compensation_type,
                i.compensation_amount,
                i.duration_weeks,
                c.company_name
             FROM applications a
             INNER JOIN internships i
                ON i.internship_id = a.internship_id
             INNER JOIN companies c
                ON c.company_id = i.company_id
             WHERE a.student_id = ?
             ORDER BY a.applied_at DESC'
        );

        $stmt->execute([$studentId]);
        $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->respond(200, [
            'success' => true,
            'message' => 'Student applications retrieved successfully.',
            'data' => [
                'total' => count($applications),
                'applications' => $applications
            ]
        ]);
    }

    // ------------------------------------------------
    // STUDENT: WITHDRAW APPLICATION
    // PUT /api/applications/withdraw?id=1
    // ------------------------------------------------

    public function withdraw(): void
    {
        $studentId = $this->requireRole('STUDENT');

        if ($studentId === null) {
            return;
        }

        $applicationId = filter_input(
            INPUT_GET,
            'id',
            FILTER_VALIDATE_INT
        );

        if (!$applicationId || $applicationId < 1) {
            $this->respond(400, [
                'success' => false,
                'message' => 'A valid application id is required.'
            ]);
            return;
        }

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                'SELECT application_id, application_status
                 FROM applications
                 WHERE application_id = ? AND student_id = ?
                 FOR UPDATE'
            );

            $stmt->execute([$applicationId, $studentId]);
            $application = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$application) {
                $this->db->rollBack();

                $this->respond(404, [
                    'success' => false,
                    'message' => 'Application not found.'
                ]);
                return;
            }

            if (!in_array(
                $application['application_status'],
                ['APPLIED', 'UNDER_REVIEW'],
                true
            )) {
                $this->db->rollBack();

                $this->respond(409, [
                    'success' => false,
                    'message' => 'This application cannot be withdrawn in its current status.'
                ]);
                return;
            }

            $update = $this->db->prepare(
                'UPDATE applications
                 SET application_status = "WITHDRAWN"
                 WHERE application_id = ? AND student_id = ?'
            );

            $update->execute([$applicationId, $studentId]);

            $history = $this->db->prepare(
                'INSERT INTO application_status_history
                 (application_id, old_status, new_status, changed_by, remarks)
                 VALUES (?, ?, "WITHDRAWN", ?, ?)'
            );

            $history->execute([
                $applicationId,
                $application['application_status'],
                $studentId,
                'Application withdrawn by student.'
            ]);

            $this->db->commit();

            $this->respond(200, [
                'success' => true,
                'message' => 'Application withdrawn successfully.',
                'data' => [
                    'application_id' => (int) $applicationId,
                    'application_status' => 'WITHDRAWN'
                ]
            ]);

        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log('Withdraw application error: ' . $e->getMessage());

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to withdraw application.'
            ]);
        }
    }

    // ------------------------------------------------
    // COMPANY: VIEW APPLICANTS
    // GET /api/company/applications
    // ------------------------------------------------

    public function getCompanyApplications(): void
    {
        $companyUserId = $this->requireRole('COMPANY_ADMIN');

        if ($companyUserId === null) {
            return;
        }

        $companyStmt = $this->db->prepare(
            'SELECT company_id
             FROM companies
             WHERE owner_user_id = ?
             LIMIT 1'
        );

        $companyStmt->execute([$companyUserId]);
        $companyId = $companyStmt->fetchColumn();

        if (!$companyId) {
            $this->respond(404, [
                'success' => false,
                'message' => 'Company profile not found.'
            ]);
            return;
        }

        $stmt = $this->db->prepare(
            'SELECT
                a.application_id,
                a.application_status,
                a.cover_letter,
                a.applied_at,
                a.updated_at,
                i.internship_id,
                i.title AS internship_title,
                u.user_id AS student_id,
                u.full_name AS student_name,
                u.email AS student_email,
                u.phone AS student_phone,
                sp.college_name,
                sp.degree,
                sp.department,
                sp.graduation_year,
                sp.current_city,
                sp.current_state,
                rv.resume_id,
                rv.original_filename AS resume_filename,
                rv.file_type AS resume_file_type,
                rv.analysis_status AS resume_analysis_status
             FROM applications a
             INNER JOIN internships i
                ON i.internship_id = a.internship_id
             INNER JOIN users u
                ON u.user_id = a.student_id
             LEFT JOIN student_profiles sp
                ON sp.student_id = a.student_id
             INNER JOIN resume_versions rv
                ON rv.resume_id = a.resume_id
             WHERE i.company_id = ?
             ORDER BY a.applied_at DESC'
        );

        $stmt->execute([$companyId]);
        $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->respond(200, [
            'success' => true,
            'message' => 'Company applications retrieved successfully.',
            'data' => [
                'total' => count($applications),
                'applications' => $applications
            ]
        ]);
    }

    // ------------------------------------------------
    // COMPANY: UPDATE APPLICATION STATUS
    // PUT /api/company/applications/status?id=1
    // ------------------------------------------------

    public function updateApplicationStatus(): void
    {
        $companyUserId = $this->requireRole('COMPANY_ADMIN');

        if ($companyUserId === null) {
            return;
        }

        $applicationId = filter_input(
            INPUT_GET,
            'id',
            FILTER_VALIDATE_INT
        );

        if (!$applicationId || $applicationId < 1) {
            $this->respond(400, [
                'success' => false,
                'message' => 'A valid application id is required.'
            ]);
            return;
        }

        $data = $this->input();

        $newStatus = strtoupper(trim($data['application_status'] ?? ''));
        $remarks = trim($data['remarks'] ?? '');

        $allowedStatuses = [
            'UNDER_REVIEW',
            'SHORTLISTED',
            'SELECTED',
            'REJECTED'
        ];

        if (!in_array($newStatus, $allowedStatuses, true)) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Invalid application status.'
            ]);
            return;
        }

        if (mb_strlen($remarks) > 5000) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Remarks must not exceed 5000 characters.'
            ]);
            return;
        }

        try {
            $this->db->beginTransaction();

            // Lock the application and verify company ownership.
            $stmt = $this->db->prepare(
                'SELECT a.application_id, a.application_status
                 FROM applications a
                 INNER JOIN internships i
                    ON i.internship_id = a.internship_id
                 INNER JOIN companies c
                    ON c.company_id = i.company_id
                 WHERE a.application_id = ?
                   AND c.owner_user_id = ?
                 FOR UPDATE'
            );

            $stmt->execute([$applicationId, $companyUserId]);
            $application = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$application) {
                $this->db->rollBack();

                $this->respond(404, [
                    'success' => false,
                    'message' => 'Application not found for your company.'
                ]);
                return;
            }

            $oldStatus = $application['application_status'];

            if (in_array($oldStatus, ['WITHDRAWN', 'REJECTED', 'SELECTED'], true)) {
                $this->db->rollBack();

                $this->respond(409, [
                    'success' => false,
                    'message' => 'This application is already in a final status.'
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

            $update = $this->db->prepare(
                'UPDATE applications
                 SET application_status = ?
                 WHERE application_id = ?'
            );

            $update->execute([$newStatus, $applicationId]);

            $history = $this->db->prepare(
                'INSERT INTO application_status_history
                 (application_id, old_status, new_status, changed_by, remarks)
                 VALUES (?, ?, ?, ?, ?)'
            );

            $history->execute([
                $applicationId,
                $oldStatus,
                $newStatus,
                $companyUserId,
                $remarks !== '' ? $remarks : null
            ]);

            $this->db->commit();

            $this->respond(200, [
                'success' => true,
                'message' => 'Application status updated successfully.',
                'data' => [
                    'application_id' => (int) $applicationId,
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus
                ]
            ]);

        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log('Update application status error: ' . $e->getMessage());

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to update application status.'
            ]);
        }
    }

    // ------------------------------------------------
    // STUDENT: VIEW APPLICATION STATUS HISTORY
    // GET /api/applications/history?id=1
    // ------------------------------------------------

    public function getApplicationHistory(): void
    {
        $studentId = $this->requireRole('STUDENT');

        if ($studentId === null) {
            return;
        }

        $applicationId = filter_input(
            INPUT_GET,
            'id',
            FILTER_VALIDATE_INT
        );

        if (!$applicationId || $applicationId < 1) {
            $this->respond(400, [
                'success' => false,
                'message' => 'A valid application id is required.'
            ]);
            return;
        }

        $stmt = $this->db->prepare(
            'SELECT
                h.history_id,
                h.old_status,
                h.new_status,
                h.remarks,
                h.changed_at,
                u.full_name AS changed_by_name
             FROM application_status_history h
             INNER JOIN applications a
                ON a.application_id = h.application_id
             LEFT JOIN users u
                ON u.user_id = h.changed_by
             WHERE a.application_id = ?
               AND a.student_id = ?
             ORDER BY h.changed_at ASC'
        );

        $stmt->execute([$applicationId, $studentId]);
        $history = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->respond(200, [
            'success' => true,
            'message' => 'Application history retrieved successfully.',
            'data' => [
                'history' => $history
            ]
        ]);
    }
}
