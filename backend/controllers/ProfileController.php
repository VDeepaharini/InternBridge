
<?php

class ProfileController
{
    // ----------------------------------------
    // AUTHENTICATION CHECK
    // ----------------------------------------

    private static function getStudentUserId(): ?int
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (
            !isset($_SESSION['user_id']) ||
            ($_SESSION['role'] ?? '') !== 'STUDENT'
        ) {
            http_response_code(401);

            echo json_encode([
                'success' => false,
                'message' => 'Please login as a student'
            ]);

            return null;
        }

        return (int) $_SESSION['user_id'];
    }


    // ----------------------------------------
    // GET STUDENT PROFILE
    // GET /api/profile
    // ----------------------------------------

    public static function getProfile(): void
    {
        $userId = self::getStudentUserId();

        if ($userId === null) {
            return;
        }

        try {
            $db = Database::connect();

            $stmt = $db->prepare(
                "SELECT
                    u.user_id,
                    u.full_name,
                    u.email,
                    u.phone,
                    s.*
                 FROM users u
                 INNER JOIN student_profiles s
                    ON u.user_id = s.user_id
                 WHERE u.user_id = :user_id"
            );

            $stmt->execute([
                ':user_id' => $userId
            ]);

            $profile = $stmt->fetch();

            if (!$profile) {
                http_response_code(404);

                echo json_encode([
                    'success' => false,
                    'message' => 'Student profile not found'
                ]);

                return;
            }

            $profile['preferred_locations'] =
                $profile['preferred_locations']
                    ? json_decode($profile['preferred_locations'], true)
                    : [];

            echo json_encode([
                'success' => true,
                'message' => 'Student profile retrieved successfully',
                'data' => $profile
            ]);

        } catch (Throwable $e) {

            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to retrieve profile'
            ]);
        }
    }


    // ----------------------------------------
    // UPDATE STUDENT PROFILE
    // PUT /api/profile
    // ----------------------------------------

    public static function updateProfile(): void
    {
        $userId = self::getStudentUserId();

        if ($userId === null) {
            return;
        }

        $data = json_decode(file_get_contents('php://input'), true);

        if (!is_array($data)) {
            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Invalid JSON request'
            ]);

            return;
        }

        $allowedFields = [
            'date_of_birth',
            'gender',
            'college_name',
            'degree',
            'department',
            'graduation_year',
            'current_city',
            'current_state',
            'current_country',
            'latitude',
            'longitude',
            'preferred_locations',
            'about_me',
            'preferred_compensation',
            'preferred_employment_type',
            'max_commute_distance_km'
        ];

        $updates = [];

        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $data)) {
                $updates[$field] = $data[$field];
            }
        }

        if (empty($updates)) {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'No valid profile fields provided'
            ]);

            return;
        }

        // Validate preferred locations
        if (isset($updates['preferred_locations'])) {
            if (!is_array($updates['preferred_locations'])) {
                http_response_code(422);

                echo json_encode([
                    'success' => false,
                    'message' => 'Preferred locations must be an array'
                ]);

                return;
            }

            $updates['preferred_locations'] =
                json_encode($updates['preferred_locations']);
        }

        // Validate graduation year
        if (isset($updates['graduation_year'])) {
            $year = filter_var(
                $updates['graduation_year'],
                FILTER_VALIDATE_INT
            );

            if (!$year || $year < 2000 || $year > 2100) {
                http_response_code(422);

                echo json_encode([
                    'success' => false,
                    'message' => 'Invalid graduation year'
                ]);

                return;
            }

            $updates['graduation_year'] = $year;
        }

        // Validate commuting distance
        if (isset($updates['max_commute_distance_km'])) {
            $distance = filter_var(
                $updates['max_commute_distance_km'],
                FILTER_VALIDATE_FLOAT
            );

            if ($distance === false || $distance < 0 || $distance > 500) {
                http_response_code(422);

                echo json_encode([
                    'success' => false,
                    'message' => 'Invalid commuting distance'
                ]);

                return;
            }

            $updates['max_commute_distance_km'] = $distance;
        }

        // Validate coordinates
        foreach (['latitude', 'longitude'] as $coordinate) {
            if (isset($updates[$coordinate])) {
                if (!is_numeric($updates[$coordinate])) {
                    http_response_code(422);

                    echo json_encode([
                        'success' => false,
                        'message' => "Invalid {$coordinate}"
                    ]);

                    return;
                }

                $value = (float) $updates[$coordinate];

                $minimum = $coordinate === 'latitude' ? -90 : -180;
                $maximum = $coordinate === 'latitude' ? 90 : 180;

                if ($value < $minimum || $value > $maximum) {
                    http_response_code(422);

                    echo json_encode([
                        'success' => false,
                        'message' => "Invalid {$coordinate} range"
                    ]);

                    return;
                }

                $updates[$coordinate] = $value;
            }
        }

        try {
            $db = Database::connect();

            // Update only allowed fields
            $setParts = [];

            foreach (array_keys($updates) as $field) {
                $setParts[] = "`$field` = :$field";
            }

            $sql = "UPDATE student_profiles SET "
                 . implode(', ', $setParts)
                 . " WHERE user_id = :user_id";

            $stmt = $db->prepare($sql);

            foreach ($updates as $field => $value) {
                $stmt->bindValue(':' . $field, $value);
            }

            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);

            $stmt->execute();

            // Calculate profile completion on the server
            $check = $db->prepare(
                "SELECT
                    college_name,
                    degree,
                    department,
                    graduation_year,
                    current_city,
                    current_state,
                    current_country
                 FROM student_profiles
                 WHERE user_id = :user_id"
            );

            $check->execute([
                ':user_id' => $userId
            ]);

            $profile = $check->fetch();

            $requiredFields = [
                'college_name',
                'degree',
                'department',
                'graduation_year',
                'current_city',
                'current_state',
                'current_country'
            ];

            $completed = true;

            foreach ($requiredFields as $field) {
                if (
                    $profile[$field] === null ||
                    $profile[$field] === ''
                ) {
                    $completed = false;
                    break;
                }
            }

            $completionUpdate = $db->prepare(
                "UPDATE student_profiles
                 SET profile_completed = :completed
                 WHERE user_id = :user_id"
            );

            $completionUpdate->execute([
                ':completed' => $completed ? 1 : 0,
                ':user_id' => $userId
            ]);

            echo json_encode([
                'success' => true,
                'message' => 'Student profile updated successfully',
                'profile_completed' => $completed
            ]);

        } catch (Throwable $e) {

            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to update profile'
            ]);
        }
    }


    // ----------------------------------------
    // ADD EDUCATION
    // POST /api/profile/education
    // ----------------------------------------

    public static function addEducation(): void
    {
        $userId = self::getStudentUserId();

        if ($userId === null) {
            return;
        }

        $data = json_decode(file_get_contents('php://input'), true);

        if (!is_array($data)) {
            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Invalid JSON request'
            ]);

            return;
        }

        $institution = trim($data['institution'] ?? '');
        $qualification = trim($data['qualification'] ?? '');
        $fieldOfStudy = trim($data['field_of_study'] ?? '');

        if ($institution === '') {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Institution name is required'
            ]);

            return;
        }

        try {
            $db = Database::connect();

            $studentQuery = $db->prepare(
                "SELECT student_id
                 FROM student_profiles
                 WHERE user_id = :user_id"
            );

            $studentQuery->execute([
                ':user_id' => $userId
            ]);

            $student = $studentQuery->fetch();

            if (!$student) {
                http_response_code(404);

                echo json_encode([
                    'success' => false,
                    'message' => 'Student profile not found'
                ]);

                return;
            }

            $stmt = $db->prepare(
                "INSERT INTO student_education
                (
                    student_id,
                    institution,
                    qualification,
                    field_of_study,
                    start_date,
                    end_date,
                    grade
                )
                VALUES
                (
                    :student_id,
                    :institution,
                    :qualification,
                    :field_of_study,
                    :start_date,
                    :end_date,
                    :grade
                )"
            );

            $stmt->execute([
                ':student_id' => $student['student_id'],
                ':institution' => $institution,
                ':qualification' => $qualification ?: null,
                ':field_of_study' => $fieldOfStudy ?: null,
                ':start_date' => $data['start_date'] ?? null,
                ':end_date' => $data['end_date'] ?? null,
                ':grade' => $data['grade'] ?? null
            ]);

            http_response_code(201);

            echo json_encode([
                'success' => true,
                'message' => 'Education record added successfully',
                'education_id' => (int) $db->lastInsertId()
            ]);

        } catch (Throwable $e) {

            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to add education record'
            ]);
        }
    }


    // ----------------------------------------
    // GET EDUCATION RECORDS
    // GET /api/profile/education
    // ----------------------------------------

    public static function getEducation(): void
    {
        $userId = self::getStudentUserId();

        if ($userId === null) {
            return;
        }

        try {
            $db = Database::connect();

            $stmt = $db->prepare(
                "SELECT
                    e.education_id,
                    e.institution,
                    e.qualification,
                    e.field_of_study,
                    e.start_date,
                    e.end_date,
                    e.grade
                 FROM student_education e
                 INNER JOIN student_profiles s
                    ON e.student_id = s.student_id
                 WHERE s.user_id = :user_id
                 ORDER BY e.education_id DESC"
            );

            $stmt->execute([
                ':user_id' => $userId
            ]);

            echo json_encode([
                'success' => true,
                'message' => 'Education records retrieved successfully',
                'data' => $stmt->fetchAll()
            ]);

        } catch (Throwable $e) {

            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to retrieve education records'
            ]);
        }
    }
}
