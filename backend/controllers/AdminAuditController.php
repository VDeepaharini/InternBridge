<?php

require_once __DIR__ . '/../core/Database.php';

class AdminAuditController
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

    private function validDate(string $date): bool
    {
        $parsed = DateTime::createFromFormat('!Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    /**
     * GET /api/admin/audit-logs
     *
     * Optional filters:
     * user_id, action, entity_type, start_date, end_date, search, page, limit
     */
    public function getAuditLogs(): void
    {
        if ($this->getAdminId() === null) {
            return;
        }

        $userId = filter_var(
            $_GET['user_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $action = trim((string) ($_GET['action'] ?? ''));
        $entityType = strtoupper(trim((string) ($_GET['entity_type'] ?? '')));
        $startDate = trim((string) ($_GET['start_date'] ?? ''));
        $endDate = trim((string) ($_GET['end_date'] ?? ''));
        $search = trim((string) ($_GET['search'] ?? ''));

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = max(1, min(100, (int) ($_GET['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;

        if (
            isset($_GET['user_id']) &&
            $_GET['user_id'] !== '' &&
            (!$userId || $userId < 1)
        ) {
            $this->respond(400, false, 'A valid user ID is required.');
            return;
        }

        if (strlen($action) > 150) {
            $this->respond(400, false, 'Action filter is too long.');
            return;
        }

        if (strlen($entityType) > 100) {
            $this->respond(400, false, 'Entity type filter is too long.');
            return;
        }

        if (
            ($startDate !== '' && !$this->validDate($startDate)) ||
            ($endDate !== '' && !$this->validDate($endDate))
        ) {
            $this->respond(400, false, 'Dates must use YYYY-MM-DD format.');
            return;
        }

        if (
            $startDate !== '' &&
            $endDate !== '' &&
            $startDate > $endDate
        ) {
            $this->respond(400, false, 'Start date cannot be after end date.');
            return;
        }

        if (mb_strlen($search) > 200) {
            $this->respond(400, false, 'Search text must not exceed 200 characters.');
            return;
        }

        $where = [];
        $params = [];

        if ($userId) {
            $where[] = 'al.user_id = :user_id';
            $params[':user_id'] = $userId;
        }

        if ($action !== '') {
            $where[] = 'al.action = :action';
            $params[':action'] = $action;
        }

        if ($entityType !== '') {
            $where[] = 'UPPER(al.entity_type) = :entity_type';
            $params[':entity_type'] = $entityType;
        }

        if ($startDate !== '') {
            $where[] = 'al.created_at >= :start_date';
            $params[':start_date'] = $startDate . ' 00:00:00';
        }

        if ($endDate !== '') {
            $where[] = 'al.created_at <= :end_date';
            $params[':end_date'] = $endDate . ' 23:59:59';
        }

        if ($search !== '') {
            $where[] = '(
                al.action LIKE :search_action
                OR al.entity_type LIKE :search_entity
                OR CAST(al.entity_id AS CHAR) LIKE :search_entity_id
                OR CAST(al.details AS CHAR) LIKE :search_details
                OR u.full_name LIKE :search_admin
                OR u.email LIKE :search_email
            )';

            $term = '%' . $search . '%';
            $params[':search_action'] = $term;
            $params[':search_entity'] = $term;
            $params[':search_entity_id'] = $term;
            $params[':search_details'] = $term;
            $params[':search_admin'] = $term;
            $params[':search_email'] = $term;
        }

        $whereSql = $where
            ? 'WHERE ' . implode(' AND ', $where)
            : '';

        try {
            $countSql = "
                SELECT COUNT(*)
                FROM audit_logs al
                LEFT JOIN users u
                    ON u.user_id = al.user_id
                $whereSql
            ";

            $countStmt = $this->db->prepare($countSql);

            foreach ($params as $placeholder => $value) {
                $countStmt->bindValue($placeholder, $value);
            }

            $countStmt->execute();
            $total = (int) $countStmt->fetchColumn();

            $sql = "
                SELECT
                    al.log_id,
                    al.user_id,
                    al.action,
                    al.entity_type,
                    al.entity_id,
                    al.details,
                    al.ip_address,
                    al.created_at,
                    u.full_name AS admin_name,
                    u.email AS admin_email,
                    u.role AS actor_role
                FROM audit_logs al
                LEFT JOIN users u
                    ON u.user_id = al.user_id
                $whereSql
                ORDER BY al.created_at DESC, al.log_id DESC
                LIMIT :limit OFFSET :offset
            ";

            $stmt = $this->db->prepare($sql);

            foreach ($params as $placeholder => $value) {
                $stmt->bindValue($placeholder, $value);
            }

            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();

            $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($logs as &$log) {
                if (is_string($log['details'])) {
                    $decoded = json_decode($log['details'], true);
                    $log['details'] = is_array($decoded) ? $decoded : null;
                }
            }
            unset($log);

            $this->respond(
                200,
                true,
                'Audit logs retrieved successfully.',
                [
                    'audit_logs' => $logs,
                    'filters' => [
                        'user_id' => $userId ?: null,
                        'action' => $action !== '' ? $action : null,
                        'entity_type' => $entityType !== '' ? $entityType : null,
                        'start_date' => $startDate !== '' ? $startDate : null,
                        'end_date' => $endDate !== '' ? $endDate : null,
                        'search' => $search !== '' ? $search : null
                    ],
                    'pagination' => [
                        'page' => $page,
                        'limit' => $limit,
                        'total' => $total,
                        'total_pages' => (int) ceil($total / $limit)
                    ]
                ]
            );
        } catch (Throwable $e) {
            error_log('Admin audit log list error: ' . $e->getMessage());

            $this->respond(500, false, 'Unable to retrieve audit logs.');
        }
    }

    /**
     * GET /api/admin/audit-logs/view?id=1
     * Returns one immutable audit record.
     */
    public function getAuditLogDetails(): void
    {
        if ($this->getAdminId() === null) {
            return;
        }

        $logId = filter_var(
            $_GET['id'] ?? '',
            FILTER_VALIDATE_INT
        );

        if (!$logId || $logId < 1) {
            $this->respond(400, false, 'A valid audit log ID is required.');
            return;
        }

        try {
            $stmt = $this->db->prepare(
                "SELECT
                    al.log_id,
                    al.user_id,
                    al.action,
                    al.entity_type,
                    al.entity_id,
                    al.details,
                    al.ip_address,
                    al.created_at,
                    u.full_name AS admin_name,
                    u.email AS admin_email,
                    u.role AS actor_role
                 FROM audit_logs al
                 LEFT JOIN users u
                    ON u.user_id = al.user_id
                 WHERE al.log_id = :log_id
                 LIMIT 1"
            );

            $stmt->bindValue(':log_id', $logId, PDO::PARAM_INT);
            $stmt->execute();

            $log = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$log) {
                $this->respond(404, false, 'Audit log not found.');
                return;
            }

            if (is_string($log['details'])) {
                $decoded = json_decode($log['details'], true);
                $log['details'] = is_array($decoded) ? $decoded : null;
            }

            $this->respond(
                200,
                true,
                'Audit log details retrieved successfully.',
                $log
            );
        } catch (Throwable $e) {
            error_log('Admin audit log detail error: ' . $e->getMessage());

            $this->respond(500, false, 'Unable to retrieve audit log details.');
        }
    }
}
