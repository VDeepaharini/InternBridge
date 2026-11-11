
<?php

class StudentController
{
    public static function register(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        // Read JSON request body
        $data = json_decode(
            file_get_contents('php://input'),
            true
        );

        if (!is_array($data)) {
            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Invalid JSON request'
            ]);
            return;
        }

        // Read and validate input
        $fullName = trim($data['full_name'] ?? '');
        $email = strtolower(trim($data['email'] ?? ''));
        $password = $data['password'] ?? '';
        $phone = trim($data['phone'] ?? '');

        if ($fullName === '' || $email === '' || $password === '') {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Name, email and password are required'
            ]);
            return;
        }

        if (strlen($fullName) > 150) {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Name must not exceed 150 characters'
            ]);
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 150) {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Please enter a valid email address'
            ]);
            return;
        }

        if (strlen($password) < 8) {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Password must contain at least 8 characters'
            ]);
            return;
        }

        if (strlen($password) > 72) {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Password is too long'
            ]);
            return;
        }

        if (strlen($phone) > 20) {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Phone number must not exceed 20 characters'
            ]);
            return;
        }

        try {
            $db = Database::connect();

            // Check duplicate email
            $check = $db->prepare(
                "SELECT user_id FROM users WHERE email = :email LIMIT 1"
            );

            $check->execute([
                ':email' => $email
            ]);

            if ($check->fetch()) {
                http_response_code(409);

                echo json_encode([
                    'success' => false,
                    'message' => 'Email address is already registered'
                ]);
                return;
            }

            // Hash password
            $passwordHash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Start transaction
            $db->beginTransaction();

            // Create student user account
            $stmt = $db->prepare(
                "INSERT INTO users
                (full_name, email, password_hash, phone, role)
                VALUES
                (:full_name, :email, :password_hash, :phone, 'STUDENT')"
            );

            $stmt->execute([
                ':full_name' => $fullName,
                ':email' => $email,
                ':password_hash' => $passwordHash,
                ':phone' => $phone !== '' ? $phone : null
            ]);

            $userId = (int) $db->lastInsertId();

            // Create empty student profile
            $profile = $db->prepare(
                "INSERT INTO student_profiles (user_id)
                 VALUES (:user_id)"
            );

            $profile->execute([
                ':user_id' => $userId
            ]);

            $studentId = (int) $db->lastInsertId();

            // Save both records together
            $db->commit();

            http_response_code(201);

            echo json_encode([
                'success' => true,
                'message' => 'Student registered successfully',
                'data' => [
                    'user_id' => $userId,
                    'student_id' => $studentId,
                    'full_name' => $fullName,
                    'email' => $email,
                    'role' => 'STUDENT'
                ]
            ]);

        } catch (Throwable $e) {

            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }

            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Registration failed due to a server error'
            ]);
        }
    }
}
