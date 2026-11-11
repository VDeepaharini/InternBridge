
<?php

class ApiController
{
    public static function health(): void
    {
        try {
            $db = Database::connect();

            $stmt = $db->query(
                "SELECT DATABASE() AS database_name"
            );

            $result = $stmt->fetch();

            http_response_code(200);

            echo json_encode([
                'success' => true,
                'message' => 'INTERNBRIDGE API is running',
                'database' => $result['database_name'],
                'status' => 'CONNECTED'
            ]);

        } catch (Throwable $e) {

            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Database connection failed'
            ]);
        }
    }
}
