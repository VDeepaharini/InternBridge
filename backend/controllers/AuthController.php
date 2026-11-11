
<?php

class AuthController
{
    // STUDENT / COMPANY / ADMIN LOGIN
    public static function login(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);

        if (!is_array($data)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid JSON request'
            ]);
            return;
        }

        $email = strtolower(trim($data['email'] ?? ''));
        $password = $data['password'] ?? '';

        if ($email === '' || $password === '') {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Email and password are required'
            ]);
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Invalid email address'
            ]);
            return;
        }

        try {
            $db = Database::connect();

            $stmt = $db->prepare(
                "SELECT user_id, full_name, email, password_hash,
                        role, account_status
                 FROM users
                 WHERE email = :email
                 LIMIT 1"
            );

            $stmt->execute([':email' => $email]);

            $user = $stmt->fetch();

            // Use the same response for unknown email and wrong password
            if (!$user || !password_verify($password, $user['password_hash'])) {
                http_response_code(401);
                echo json_encode([
                    'success' => false,
                    'message' => 'Invalid email or password'
                ]);
                return;
            }

            if ($user['account_status'] !== 'ACTIVE') {
                http_response_code(403);
                echo json_encode([
                    'success' => false,
                    'message' => 'Your account is not active'
                ]);
                return;
            }

            // Configure and start the PHP session
            if (session_status() !== PHP_SESSION_ACTIVE) {
                session_set_cookie_params([
                    'lifetime' => 0,
                    'path' => '/',
                    'secure' => false, // Local HTTP development only
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);

                session_start();
            }

            // Prevent session fixation
            session_regenerate_id(true);

            $_SESSION['user_id'] = (int) $user['user_id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $user['role'];

            http_response_code(200);

            echo json_encode([
                'success' => true,
                'message' => 'Login successful',
                'data' => [
                    'user_id' => (int) $user['user_id'],
                    'full_name' => $user['full_name'],
                    'email' => $user['email'],
                    'role' => $user['role']
                ]
            ]);

        } catch (Throwable $e) {
            error_log($e->getMessage());

            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Login failed due to a server error'
            ]);
        }
    }

    // LOGOUT
    public static function logout(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => $params['samesite'] ?? 'Lax'
                ]
            );
        }

        session_destroy();

        http_response_code(200);

        echo json_encode([
            'success' => true,
            'message' => 'Logout successful'
        ]);
    }
}
