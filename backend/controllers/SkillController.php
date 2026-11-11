
<?php

class SkillController
{
    // ========================================
    // AUTHENTICATION
    // ========================================

    private static function getStudentId(): ?int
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

        try {
            $db = Database::connect();

            $stmt = $db->prepare(
                "SELECT student_id
                 FROM student_profiles
                 WHERE user_id = :user_id"
            );

            $stmt->execute([
                ':user_id' => $_SESSION['user_id']
            ]);

            $student = $stmt->fetch();

            if (!$student) {
                http_response_code(404);

                echo json_encode([
                    'success' => false,
                    'message' => 'Student profile not found'
                ]);

                return null;
            }

            return (int) $student['student_id'];

        } catch (Throwable $e) {
            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to verify student account'
            ]);

            return null;
        }
    }


    // ========================================
    // 1. ADD STUDENT SKILL
    // POST /api/skills
    // ========================================

    public static function addSkill(): void
    {
        $studentId = self::getStudentId();

        if ($studentId === null) {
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

        $skillName = trim($data['skill_name'] ?? '');
        $category = trim($data['skill_category'] ?? '');

        $proficiency = strtoupper(
            trim($data['proficiency'] ?? 'BEGINNER')
        );

        $allowedLevels = [
            'BEGINNER',
            'INTERMEDIATE',
            'ADVANCED',
            'EXPERT'
        ];

        if ($skillName === '' || strlen($skillName) > 100) {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'A valid skill name is required'
            ]);

            return;
        }

        if (!in_array($proficiency, $allowedLevels, true)) {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Invalid proficiency level'
            ]);

            return;
        }

        if (strlen($category) > 100) {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Skill category is too long'
            ]);

            return;
        }

        try {
            $db = Database::connect();

            $db->beginTransaction();

            // Find existing skill in master skills table
            $check = $db->prepare(
                "SELECT skill_id
                 FROM skills
                 WHERE LOWER(skill_name) = LOWER(:skill_name)
                 LIMIT 1"
            );

            $check->execute([
                ':skill_name' => $skillName
            ]);

            $skill = $check->fetch();

            if ($skill) {

                $skillId = (int) $skill['skill_id'];

            } else {

                // Create new master skill
                $insertSkill = $db->prepare(
                    "INSERT INTO skills
                     (skill_name, skill_category)
                     VALUES (:skill_name, :skill_category)"
                );

                $insertSkill->execute([
                    ':skill_name' => $skillName,
                    ':skill_category' => $category !== ''
                        ? $category
                        : null
                ]);

                $skillId = (int) $db->lastInsertId();
            }


            // Check for duplicate student-skill combination
            $duplicateCheck = $db->prepare(
                "SELECT student_skill_id
                 FROM student_skills
                 WHERE student_id = :student_id
                   AND skill_id = :skill_id
                 LIMIT 1"
            );

            $duplicateCheck->execute([
                ':student_id' => $studentId,
                ':skill_id' => $skillId
            ]);

            if ($duplicateCheck->fetch()) {

                $db->rollBack();

                http_response_code(409);

                echo json_encode([
                    'success' => false,
                    'message' => 'This skill is already added to your profile'
                ]);

                return;
            }


            // Insert student skill
            $insertStudentSkill = $db->prepare(
                "INSERT INTO student_skills
                 (student_id, skill_id, proficiency, evidence_status)
                 VALUES
                 (:student_id, :skill_id, :proficiency, 'SELF_DECLARED')"
            );

            $insertStudentSkill->execute([
                ':student_id' => $studentId,
                ':skill_id' => $skillId,
                ':proficiency' => $proficiency
            ]);

            $studentSkillId = (int) $db->lastInsertId();

            $db->commit();

            http_response_code(201);

            echo json_encode([
                'success' => true,
                'message' => 'Student skill added successfully',
                'data' => [
                    'student_skill_id' => $studentSkillId,
                    'skill_id' => $skillId,
                    'skill_name' => $skillName,
                    'proficiency' => $proficiency,
                    'evidence_status' => 'SELF_DECLARED'
                ]
            ]);

        } catch (PDOException $e) {

            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }

            // Handle database duplicate constraint
            if ($e->getCode() === '23000') {

                http_response_code(409);

                echo json_encode([
                    'success' => false,
                    'message' => 'This skill is already added to your profile'
                ]);

                return;
            }

            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to add student skill'
            ]);

        } catch (Throwable $e) {

            if (isset($db) && $db->inTransaction()) {
                $db->rollBack();
            }

            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to add student skill'
            ]);
        }
    }


    // ========================================
    // 2. GET ALL STUDENT SKILLS
    // GET /api/skills
    // ========================================

    public static function getSkills(): void
    {
        $studentId = self::getStudentId();

        if ($studentId === null) {
            return;
        }

        try {
            $db = Database::connect();

            $stmt = $db->prepare(
                "SELECT
                    ss.student_skill_id,
                    ss.skill_id,
                    s.skill_name,
                    s.skill_category,
                    ss.proficiency,
                    ss.evidence_status,
                    ss.created_at
                 FROM student_skills ss
                 INNER JOIN skills s
                    ON ss.skill_id = s.skill_id
                 WHERE ss.student_id = :student_id
                 ORDER BY ss.created_at DESC"
            );

            $stmt->execute([
                ':student_id' => $studentId
            ]);

            echo json_encode([
                'success' => true,
                'message' => 'Student skills retrieved successfully',
                'data' => $stmt->fetchAll()
            ]);

        } catch (Throwable $e) {

            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to retrieve student skills'
            ]);
        }
    }


    // ========================================
    // 3. UPDATE SKILL PROFICIENCY
    // PUT /api/skills
    // ========================================

    public static function updateSkill(): void
    {
        $studentId = self::getStudentId();

        if ($studentId === null) {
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

        $studentSkillId = filter_var(
            $data['student_skill_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $proficiency = strtoupper(
            trim($data['proficiency'] ?? '')
        );

        $allowedLevels = [
            'BEGINNER',
            'INTERMEDIATE',
            'ADVANCED',
            'EXPERT'
        ];

        if (
            !$studentSkillId ||
            !in_array($proficiency, $allowedLevels, true)
        ) {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Valid skill ID and proficiency are required'
            ]);

            return;
        }

        try {
            $db = Database::connect();

            $stmt = $db->prepare(
                "UPDATE student_skills
                 SET proficiency = :proficiency
                 WHERE student_skill_id = :student_skill_id
                   AND student_id = :student_id"
            );

            $stmt->execute([
                ':proficiency' => $proficiency,
                ':student_skill_id' => $studentSkillId,
                ':student_id' => $studentId
            ]);

            if ($stmt->rowCount() === 0) {

                $check = $db->prepare(
                    "SELECT student_skill_id
                     FROM student_skills
                     WHERE student_skill_id = :skill_id
                       AND student_id = :student_id"
                );

                $check->execute([
                    ':skill_id' => $studentSkillId,
                    ':student_id' => $studentId
                ]);

                if (!$check->fetch()) {

                    http_response_code(404);

                    echo json_encode([
                        'success' => false,
                        'message' => 'Student skill not found'
                    ]);

                    return;
                }
            }

            echo json_encode([
                'success' => true,
                'message' => 'Skill proficiency updated successfully'
            ]);

        } catch (Throwable $e) {

            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to update skill'
            ]);
        }
    }


    // ========================================
    // 4. DELETE STUDENT SKILL
    // DELETE /api/skills
    // ========================================

    public static function deleteSkill(): void
    {
        $studentId = self::getStudentId();

        if ($studentId === null) {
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

        $studentSkillId = filter_var(
            $data['student_skill_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$studentSkillId) {
            http_response_code(422);

            echo json_encode([
                'success' => false,
                'message' => 'Valid student_skill_id is required'
            ]);

            return;
        }

        try {
            $db = Database::connect();

            $stmt = $db->prepare(
                "DELETE FROM student_skills
                 WHERE student_skill_id = :skill_id
                   AND student_id = :student_id"
            );

            $stmt->execute([
                ':skill_id' => $studentSkillId,
                ':student_id' => $studentId
            ]);

            if ($stmt->rowCount() === 0) {

                http_response_code(404);

                echo json_encode([
                    'success' => false,
                    'message' => 'Student skill not found'
                ]);

                return;
            }

            echo json_encode([
                'success' => true,
                'message' => 'Student skill deleted successfully'
            ]);

        } catch (Throwable $e) {

            error_log($e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to delete student skill'
            ]);
        }
    }
}
