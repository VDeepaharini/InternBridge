
<?php

require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/../services/RecommendationService.php';

class RecommendationController
{
    /**
     * Get the authenticated student's ID.
     */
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
            "SELECT student_id
             FROM student_profiles
             WHERE user_id = ?
             LIMIT 1"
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

    /**
     * Read and validate recommendation filters.
     */
    private function getFilters(): array
    {
        $filters = [];

        // Compensation filter
        if (isset($_GET['compensation_type'])) {
            $value = strtoupper(trim($_GET['compensation_type']));

            $allowed = ['PAID', 'UNPAID', 'STIPEND'];

            if (!in_array($value, $allowed, true)) {
                throw new InvalidArgumentException(
                    'Invalid compensation_type. Use PAID, UNPAID or STIPEND.'
                );
            }

            $filters['compensation_type'] = $value;
        }

        // Work mode filter
        if (isset($_GET['work_mode'])) {
            $value = strtoupper(trim($_GET['work_mode']));

            $allowed = ['REMOTE', 'HYBRID', 'ON_SITE'];

            if (!in_array($value, $allowed, true)) {
                throw new InvalidArgumentException(
                    'Invalid work_mode. Use REMOTE, HYBRID or ON_SITE.'
                );
            }

            $filters['work_mode'] = $value;
        }

        // Location filter
        if (isset($_GET['city'])) {
            $city = trim($_GET['city']);

            if ($city === '' || strlen($city) > 100) {
                throw new InvalidArgumentException(
                    'City must contain between 1 and 100 characters.'
                );
            }

            $filters['city'] = $city;
        }

        // Minimum commute distance
        if (isset($_GET['max_distance_km'])) {
            $distance = filter_var(
                $_GET['max_distance_km'],
                FILTER_VALIDATE_FLOAT
            );

            if ($distance === false || $distance < 0 || $distance > 500) {
                throw new InvalidArgumentException(
                    'max_distance_km must be between 0 and 500.'
                );
            }

            $filters['max_distance_km'] = (float) $distance;
        }

        // Minimum internship duration
        if (isset($_GET['min_weeks'])) {
            $weeks = filter_var(
                $_GET['min_weeks'],
                FILTER_VALIDATE_INT
            );

            if ($weeks === false || $weeks < 1 || $weeks > 104) {
                throw new InvalidArgumentException(
                    'min_weeks must be between 1 and 104.'
                );
            }

            $filters['min_weeks'] = $weeks;
        }

        // Maximum internship duration
        if (isset($_GET['max_weeks'])) {
            $weeks = filter_var(
                $_GET['max_weeks'],
                FILTER_VALIDATE_INT
            );

            if ($weeks === false || $weeks < 1 || $weeks > 104) {
                throw new InvalidArgumentException(
                    'max_weeks must be between 1 and 104.'
                );
            }

            $filters['max_weeks'] = $weeks;
        }

        if (
            isset($filters['min_weeks'], $filters['max_weeks']) &&
            $filters['min_weeks'] > $filters['max_weeks']
        ) {
            throw new InvalidArgumentException(
                'min_weeks cannot be greater than max_weeks.'
            );
        }

        // Minimum AI match score
        if (isset($_GET['min_score'])) {
            $score = filter_var(
                $_GET['min_score'],
                FILTER_VALIDATE_FLOAT
            );

            if ($score === false || $score < 0 || $score > 100) {
                throw new InvalidArgumentException(
                    'min_score must be between 0 and 100.'
                );
            }

            $filters['min_score'] = (float) $score;
        }

        return $filters;
    }

    /**
     * Generate filtered internship recommendations.
     */
    public function getRecommendations(): void
    {
        try {
            $studentId = $this->getStudentId();

            $filters = $this->getFilters();

            $service = new RecommendationService();

            $recommendations = $service->generateRecommendations(
                $studentId,
                $filters
            );

            http_response_code(200);

            echo json_encode([
                'success' => true,
                'message' => 'Internship recommendations generated successfully.',
                'filters_applied' => $filters,
                'total' => count($recommendations),
                'recommendations' => $recommendations
            ]);

        } catch (InvalidArgumentException $e) {

            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => $e->getMessage()
            ]);

        } catch (Throwable $e) {

            error_log(
                'Recommendation API error: ' . $e->getMessage()
            );

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to generate recommendations.'
            ]);
        }
    }
}
