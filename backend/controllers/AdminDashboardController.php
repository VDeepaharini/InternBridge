<?php

require_once __DIR__ . '/../core/Database.php';

class AdminDashboardController
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    private function getAdminId(): ?int
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (
            empty($_SESSION['user_id']) ||
            ($_SESSION['role'] ?? '') !== 'SUPER_ADMIN'
        ) {
            $this->respond(403, false, 'Super Admin access required.');
            return null;
        }

        return (int) $_SESSION['user_id'];
    }

    private function respond(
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

    private function fetchAll(string $sql): array
    {
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    private function fetchValue(string $sql): int
    {
        return (int) $this->db->query($sql)->fetchColumn();
    }

    /**
     * GET /api/admin/dashboard/overview
     * Main platform statistics and status breakdowns.
     */
    public function getOverview(): void
    {
        if ($this->getAdminId() === null) {
            return;
        }

        try {
            $users = [
                'total' => $this->fetchValue(
                    "SELECT COUNT(*) FROM users
                     WHERE role IN ('STUDENT', 'COMPANY_ADMIN')"
                ),
                'students' => $this->fetchValue(
                    "SELECT COUNT(*) FROM users WHERE role = 'STUDENT'"
                ),
                'companies' => $this->fetchValue(
                    "SELECT COUNT(*) FROM companies"
                ),
                'active_students' => $this->fetchValue(
                    "SELECT COUNT(*) FROM users
                     WHERE role = 'STUDENT' AND account_status = 'ACTIVE'"
                ),
                'active_company_accounts' => $this->fetchValue(
                    "SELECT COUNT(*) FROM users
                     WHERE role = 'COMPANY_ADMIN' AND account_status = 'ACTIVE'"
                )
            ];

            $companyVerification = [
                'pending' => 0,
                'approved' => 0,
                'rejected' => 0
            ];

            foreach ($this->fetchAll(
                "SELECT verification_status, COUNT(*) AS total
                 FROM companies
                 GROUP BY verification_status"
            ) as $row) {
                $key = strtolower((string) $row['verification_status']);
                if (array_key_exists($key, $companyVerification)) {
                    $companyVerification[$key] = (int) $row['total'];
                }
            }

            $internshipStatuses = [
                'draft' => 0,
                'published' => 0,
                'closed' => 0,
                'cancelled' => 0
            ];

            foreach ($this->fetchAll(
                "SELECT status, COUNT(*) AS total
                 FROM internships
                 GROUP BY status"
            ) as $row) {
                $key = strtolower((string) $row['status']);
                if (array_key_exists($key, $internshipStatuses)) {
                    $internshipStatuses[$key] = (int) $row['total'];
                }
            }

            $applicationStatuses = [
                'applied' => 0,
                'under_review' => 0,
                'shortlisted' => 0,
                'selected' => 0,
                'rejected' => 0,
                'withdrawn' => 0
            ];

            foreach ($this->fetchAll(
                "SELECT application_status, COUNT(*) AS total
                 FROM applications
                 GROUP BY application_status"
            ) as $row) {
                $key = strtolower((string) $row['application_status']);
                if (array_key_exists($key, $applicationStatuses)) {
                    $applicationStatuses[$key] = (int) $row['total'];
                }
            }

            $assessmentRow = $this->db->query(
                "SELECT
                    COUNT(*) AS total_attempts,
                    SUM(CASE WHEN attempt_status = 'STARTED' THEN 1 ELSE 0 END) AS started,
                    SUM(CASE WHEN attempt_status = 'SUBMITTED' THEN 1 ELSE 0 END) AS submitted,
                    SUM(CASE WHEN attempt_status = 'EVALUATED' THEN 1 ELSE 0 END) AS evaluated,
                    SUM(CASE WHEN attempt_status = 'EXPIRED' THEN 1 ELSE 0 END) AS expired,
                    AVG(CASE
                        WHEN attempt_status = 'EVALUATED' THEN score
                        ELSE NULL
                    END) AS average_evaluated_score
                 FROM assessment_attempts"
            )->fetch(PDO::FETCH_ASSOC);

            $assessmentStats = [
                'total_attempts' => (int) ($assessmentRow['total_attempts'] ?? 0),
                'started' => (int) ($assessmentRow['started'] ?? 0),
                'submitted' => (int) ($assessmentRow['submitted'] ?? 0),
                'evaluated' => (int) ($assessmentRow['evaluated'] ?? 0),
                'expired' => (int) ($assessmentRow['expired'] ?? 0),
                'average_evaluated_score' => $assessmentRow['average_evaluated_score'] !== null
                    ? round((float) $assessmentRow['average_evaluated_score'], 2)
                    : null
            ];

            $data = [
                'generated_at' => date('Y-m-d H:i:s'),
                'users' => $users,
                'companies' => [
                    'total' => $users['companies'],
                    'verification' => $companyVerification
                ],
                'internships' => [
                    'total' => array_sum($internshipStatuses),
                    'published' => $internshipStatuses['published'],
                    'status_breakdown' => $internshipStatuses
                ],
                'applications' => [
                    'total' => array_sum($applicationStatuses),
                    'status_breakdown' => $applicationStatuses
                ],
                'assessments' => $assessmentStats
            ];

            $this->respond(
                200,
                true,
                'Dashboard overview retrieved successfully.',
                $data
            );
        } catch (Throwable $e) {
            error_log('Admin dashboard overview error: ' . $e->getMessage());

            $this->respond(
                500,
                false,
                'Unable to retrieve dashboard overview.'
            );
        }
    }

    /**
     * GET /api/admin/dashboard/trends
     * Monthly student registrations, company registrations and applications.
     * Optional query parameter: months (1-24), defaults to 6.
     */
    public function getTrends(): void
    {
        if ($this->getAdminId() === null) {
            return;
        }

        $months = filter_var(
            $_GET['months'] ?? 6,
            FILTER_VALIDATE_INT
        );

        if ($months === false || $months < 1 || $months > 24) {
            $this->respond(400, false, 'Months must be between 1 and 24.');
            return;
        }

        try {
            $startDate = new DateTime('first day of this month');
            $startDate->modify('-' . ($months - 1) . ' months');
            $startDateValue = $startDate->format('Y-m-d');

            $studentStmt = $this->db->prepare(
                "SELECT
                    DATE_FORMAT(created_at, '%Y-%m') AS month,
                    COUNT(*) AS total
                 FROM users
                 WHERE role = 'STUDENT'
                   AND created_at >= :start_date
                 GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                 ORDER BY month ASC"
            );
            $studentStmt->bindValue(':start_date', $startDateValue);
            $studentStmt->execute();
            $studentRows = $studentStmt->fetchAll(PDO::FETCH_KEY_PAIR);

            $companyStmt = $this->db->prepare(
                "SELECT
                    DATE_FORMAT(created_at, '%Y-%m') AS month,
                    COUNT(*) AS total
                 FROM companies
                 WHERE created_at >= :start_date
                 GROUP BY DATE_FORMAT(created_at, '%Y-%m')
                 ORDER BY month ASC"
            );
            $companyStmt->bindValue(':start_date', $startDateValue);
            $companyStmt->execute();
            $companyRows = $companyStmt->fetchAll(PDO::FETCH_KEY_PAIR);

            $applicationStmt = $this->db->prepare(
                "SELECT
                    DATE_FORMAT(applied_at, '%Y-%m') AS month,
                    COUNT(*) AS total
                 FROM applications
                 WHERE applied_at >= :start_date
                 GROUP BY DATE_FORMAT(applied_at, '%Y-%m')
                 ORDER BY month ASC"
            );
            $applicationStmt->bindValue(':start_date', $startDateValue);
            $applicationStmt->execute();
            $applicationRows = $applicationStmt->fetchAll(PDO::FETCH_KEY_PAIR);

            $trendData = [];
            $start = clone $startDate;

            for ($i = 0; $i < $months; $i++) {
                $monthKey = $start->format('Y-m');

                $trendData[] = [
                    'month' => $monthKey,
                    'students' => (int) ($studentRows[$monthKey] ?? 0),
                    'companies' => (int) ($companyRows[$monthKey] ?? 0),
                    'applications' => (int) ($applicationRows[$monthKey] ?? 0)
                ];

                $start->modify('+1 month');
            }

            $this->respond(
                200,
                true,
                'Dashboard trends retrieved successfully.',
                [
                    'months' => $months,
                    'trends' => $trendData
                ]
            );
        } catch (Throwable $e) {
            error_log('Admin dashboard trends error: ' . $e->getMessage());

            $this->respond(
                500,
                false,
                'Unable to retrieve dashboard trends.'
            );
        }
    }

    /**
     * GET /api/admin/dashboard/recent-activity
     * Optional query parameter: limit (1-50), defaults to 10.
     */
    public function getRecentActivity(): void
    {
        if ($this->getAdminId() === null) {
            return;
        }

        $limit = filter_var(
            $_GET['limit'] ?? 10,
            FILTER_VALIDATE_INT
        );

        if ($limit === false || $limit < 1 || $limit > 50) {
            $this->respond(400, false, 'Limit must be between 1 and 50.');
            return;
        }

        try {
            $registrationStmt = $this->db->prepare(
                "SELECT
                    user_id,
                    full_name,
                    email,
                    role,
                    account_status,
                    created_at
                 FROM users
                 WHERE role IN ('STUDENT', 'COMPANY_ADMIN')
                 ORDER BY created_at DESC
                 LIMIT :limit"
            );
            $registrationStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $registrationStmt->execute();

            $applicationStmt = $this->db->prepare(
                "SELECT
                    a.application_id,
                    a.application_status,
                    a.applied_at,
                    u.full_name AS student_name,
                    i.title AS internship_title,
                    c.company_name
                 FROM applications a
                 INNER JOIN users u
                    ON u.user_id = a.student_id
                 INNER JOIN internships i
                    ON i.internship_id = a.internship_id
                 INNER JOIN companies c
                    ON c.company_id = i.company_id
                 ORDER BY a.applied_at DESC
                 LIMIT :limit"
            );
            $applicationStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $applicationStmt->execute();

            $auditStmt = $this->db->prepare(
                "SELECT
                    al.log_id,
                    al.action,
                    al.entity_type,
                    al.entity_id,
                    al.details,
                    al.ip_address,
                    al.created_at,
                    u.full_name AS admin_name,
                    u.email AS admin_email
                 FROM audit_logs al
                 LEFT JOIN users u
                    ON u.user_id = al.user_id
                 ORDER BY al.created_at DESC, al.log_id DESC
                 LIMIT :limit"
            );
            $auditStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $auditStmt->execute();

            $auditLogs = $auditStmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($auditLogs as &$log) {
                if (isset($log['details']) && is_string($log['details'])) {
                    $decoded = json_decode($log['details'], true);
                    $log['details'] = is_array($decoded) ? $decoded : null;
                }
            }
            unset($log);

            $this->respond(
                200,
                true,
                'Recent dashboard activity retrieved successfully.',
                [
                    'recent_registrations' => $registrationStmt->fetchAll(PDO::FETCH_ASSOC),
                    'recent_applications' => $applicationStmt->fetchAll(PDO::FETCH_ASSOC),
                    'recent_admin_activity' => $auditLogs
                ]
            );
        } catch (Throwable $e) {
            error_log('Admin dashboard activity error: ' . $e->getMessage());

            $this->respond(
                500,
                false,
                'Unable to retrieve recent dashboard activity.'
            );
        }
    }
}
