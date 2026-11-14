
<?php

require_once __DIR__ . '/../core/Database.php';

class StudentPortfolioController
{
    private function getStudentId(): int
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (
            empty($_SESSION['user_id']) ||
            ($_SESSION['role'] ?? '') !== 'STUDENT'
        ) {
            http_response_code(401);
            echo json_encode([
                'success' => false,
                'message' => 'Student login required.'
            ]);
            exit;
        }

        $db = Database::connect();

        $stmt = $db->prepare(
            "SELECT student_id FROM student_profiles
             WHERE user_id = ? LIMIT 1"
        );
        $stmt->execute([$_SESSION['user_id']]);

        $studentId = $stmt->fetchColumn();

        if (!$studentId) {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'message' => 'Student profile not found.'
            ]);
            exit;
        }

        return (int) $studentId;
    }

    private function input(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?? [];
    }

    private function respond(
        int $status,
        array $data
    ): void {
        http_response_code($status);
        echo json_encode($data);
    }

    // =====================================
    // STUDENT PROJECTS
    // =====================================

    public function getProjects(): void
    {
        try {
            $studentId = $this->getStudentId();
            $db = Database::connect();

            $stmt = $db->prepare(
                "SELECT * FROM student_projects
                 WHERE student_id = ?
                 ORDER BY created_at DESC"
            );
            $stmt->execute([$studentId]);

            $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $this->respond(200, [
                'success' => true,
                'total' => count($projects),
                'projects' => $projects
            ]);
        } catch (Throwable $e) {
            error_log('Get projects error: ' . $e->getMessage());
            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to retrieve projects.'
            ]);
        }
    }

    public function addProject(): void
    {
        try {
            $studentId = $this->getStudentId();
            $data = $this->input();

            $title = trim($data['project_title'] ?? '');

            if ($title === '') {
                $this->respond(422, [
                    'success' => false,
                    'message' => 'Project title is required.'
                ]);
                return;
            }

            $db = Database::connect();

            $stmt = $db->prepare(
                "INSERT INTO student_projects
                (student_id, project_title, description,
                 technologies, project_url, start_date, end_date)
                VALUES (?, ?, ?, ?, ?, ?, ?)"
            );

            $stmt->execute([
                $studentId,
                $title,
                $data['description'] ?? null,
                $data['technologies'] ?? null,
                $data['project_url'] ?? null,
                $data['start_date'] ?: null,
                $data['end_date'] ?: null
            ]);

            $this->respond(201, [
                'success' => true,
                'message' => 'Project added successfully.',
                'project_id' => (int) $db->lastInsertId()
            ]);
        } catch (Throwable $e) {
            error_log('Add project error: ' . $e->getMessage());
            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to add project.'
            ]);
        }
    }

    public function updateProject(): void
    {
        try {
            $studentId = $this->getStudentId();
            $data = $this->input();

            $projectId = (int) ($data['project_id'] ?? 0);
            $title = trim($data['project_title'] ?? '');

            if ($projectId <= 0 || $title === '') {
                $this->respond(422, [
                    'success' => false,
                    'message' => 'Valid project ID and title are required.'
                ]);
                return;
            }

            $db = Database::connect();

            $stmt = $db->prepare(
                "UPDATE student_projects
                 SET project_title = ?, description = ?,
                     technologies = ?, project_url = ?,
                     start_date = ?, end_date = ?
                 WHERE project_id = ? AND student_id = ?"
            );

            $stmt->execute([
                $title,
                $data['description'] ?? null,
                $data['technologies'] ?? null,
                $data['project_url'] ?? null,
                $data['start_date'] ?: null,
                $data['end_date'] ?: null,
                $projectId,
                $studentId
            ]);

            if ($stmt->rowCount() === 0) {
                $check = $db->prepare(
                    "SELECT project_id FROM student_projects
                     WHERE project_id = ? AND student_id = ?"
                );
                $check->execute([$projectId, $studentId]);

                if (!$check->fetch()) {
                    $this->respond(404, [
                        'success' => false,
                        'message' => 'Project not found.'
                    ]);
                    return;
                }
            }

            $this->respond(200, [
                'success' => true,
                'message' => 'Project updated successfully.'
            ]);
        } catch (Throwable $e) {
            error_log('Update project error: ' . $e->getMessage());
            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to update project.'
            ]);
        }
    }

    public function deleteProject(): void
    {
        try {
            $studentId = $this->getStudentId();
            $data = $this->input();
            $projectId = (int) ($data['project_id'] ?? 0);

            if ($projectId <= 0) {
                $this->respond(422, [
                    'success' => false,
                    'message' => 'Valid project ID is required.'
                ]);
                return;
            }

            $db = Database::connect();

            $stmt = $db->prepare(
                "DELETE FROM student_projects
                 WHERE project_id = ? AND student_id = ?"
            );
            $stmt->execute([$projectId, $studentId]);

            if ($stmt->rowCount() === 0) {
                $this->respond(404, [
                    'success' => false,
                    'message' => 'Project not found.'
                ]);
                return;
            }

            $this->respond(200, [
                'success' => true,
                'message' => 'Project deleted successfully.'
            ]);
        } catch (Throwable $e) {
            error_log('Delete project error: ' . $e->getMessage());
            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to delete project.'
            ]);
        }
    }

    // =====================================
    // STUDENT EXPERIENCE
    // =====================================

    public function getExperiences(): void
    {
        try {
            $studentId = $this->getStudentId();
            $db = Database::connect();

            $stmt = $db->prepare(
                "SELECT * FROM student_experiences
                 WHERE student_id = ?
                 ORDER BY created_at DESC"
            );
            $stmt->execute([$studentId]);

            $experiences = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $this->respond(200, [
                'success' => true,
                'total' => count($experiences),
                'experiences' => $experiences
            ]);
        } catch (Throwable $e) {
            error_log('Get experiences error: ' . $e->getMessage());
            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to retrieve experiences.'
            ]);
        }
    }

    public function addExperience(): void
    {
        try {
            $studentId = $this->getStudentId();
            $data = $this->input();

            $jobTitle = trim($data['job_title'] ?? '');
            $organization = trim($data['organization'] ?? '');

            if ($jobTitle === '' || $organization === '') {
                $this->respond(422, [
                    'success' => false,
                    'message' => 'Job title and organization are required.'
                ]);
                return;
            }

            $db = Database::connect();

            $stmt = $db->prepare(
                "INSERT INTO student_experiences
                (student_id, job_title, organization,
                 employment_type, description, technologies,
                 start_date, end_date, is_current)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $stmt->execute([
                $studentId,
                $jobTitle,
                $organization,
                $data['employment_type'] ?? null,
                $data['description'] ?? null,
                $data['technologies'] ?? null,
                $data['start_date'] ?: null,
                $data['end_date'] ?: null,
                !empty($data['is_current']) ? 1 : 0
            ]);

            $this->respond(201, [
                'success' => true,
                'message' => 'Experience added successfully.',
                'experience_id' => (int) $db->lastInsertId()
            ]);
        } catch (Throwable $e) {
            error_log('Add experience error: ' . $e->getMessage());
            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to add experience.'
            ]);
        }
    }

    public function updateExperience(): void
    {
        try {
            $studentId = $this->getStudentId();
            $data = $this->input();

            $experienceId = (int) ($data['experience_id'] ?? 0);
            $jobTitle = trim($data['job_title'] ?? '');
            $organization = trim($data['organization'] ?? '');

            if (
                $experienceId <= 0 ||
                $jobTitle === '' ||
                $organization === ''
            ) {
                $this->respond(422, [
                    'success' => false,
                    'message' => 'Experience ID, job title and organization are required.'
                ]);
                return;
            }

            $db = Database::connect();

            $stmt = $db->prepare(
                "UPDATE student_experiences
                 SET job_title = ?, organization = ?,
                     employment_type = ?, description = ?,
                     technologies = ?, start_date = ?,
                     end_date = ?, is_current = ?
                 WHERE experience_id = ? AND student_id = ?"
            );

            $stmt->execute([
                $jobTitle,
                $organization,
                $data['employment_type'] ?? null,
                $data['description'] ?? null,
                $data['technologies'] ?? null,
                $data['start_date'] ?: null,
                $data['end_date'] ?: null,
                !empty($data['is_current']) ? 1 : 0,
                $experienceId,
                $studentId
            ]);

            $check = $db->prepare(
                "SELECT experience_id FROM student_experiences
                 WHERE experience_id = ? AND student_id = ?"
            );
            $check->execute([$experienceId, $studentId]);

            if (!$check->fetch()) {
                $this->respond(404, [
                    'success' => false,
                    'message' => 'Experience not found.'
                ]);
                return;
            }

            $this->respond(200, [
                'success' => true,
                'message' => 'Experience updated successfully.'
            ]);
        } catch (Throwable $e) {
            error_log('Update experience error: ' . $e->getMessage());
            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to update experience.'
            ]);
        }
    }

    public function deleteExperience(): void
    {
        try {
            $studentId = $this->getStudentId();
            $data = $this->input();

            $experienceId = (int) ($data['experience_id'] ?? 0);

            if ($experienceId <= 0) {
                $this->respond(422, [
                    'success' => false,
                    'message' => 'Valid experience ID is required.'
                ]);
                return;
            }

            $db = Database::connect();

            $stmt = $db->prepare(
                "DELETE FROM student_experiences
                 WHERE experience_id = ? AND student_id = ?"
            );
            $stmt->execute([$experienceId, $studentId]);

            if ($stmt->rowCount() === 0) {
                $this->respond(404, [
                    'success' => false,
                    'message' => 'Experience not found.'
                ]);
                return;
            }

            $this->respond(200, [
                'success' => true,
                'message' => 'Experience deleted successfully.'
            ]);
        } catch (Throwable $e) {
            error_log('Delete experience error: ' . $e->getMessage());
            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to delete experience.'
            ]);
        }
    }
}
