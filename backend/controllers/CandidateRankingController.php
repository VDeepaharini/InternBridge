
<?php

require_once __DIR__ . '/../services/CandidateRankingService.php';

class CandidateRankingController
{
    private PDO $db;
    private CandidateRankingService $rankingService;

    public function __construct()
    {
        $this->db = Database::connect();
        $this->rankingService = new CandidateRankingService();

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    private function respond(int $status, array $data): void
    {
        http_response_code($status);
        echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function requireCompany(): ?int
    {
        if (
            empty($_SESSION['user_id']) ||
            ($_SESSION['role'] ?? '') !== 'COMPANY_ADMIN'
        ) {
            $this->respond(403, [
                'success' => false,
                'message' => 'Company access is required.'
            ]);

            return null;
        }

        return (int) $_SESSION['user_id'];
    }

    /**
     * Verify internship ownership.
     */
    private function getOwnedInternship(
        int $internshipId,
        int $companyUserId
    ): ?array {
        $stmt = $this->db->prepare(
            'SELECT
                i.internship_id,
                i.title,
                i.company_id
             FROM internships i
             INNER JOIN companies c
                ON c.company_id = i.company_id
             WHERE i.internship_id = ?
               AND c.owner_user_id = ?
             LIMIT 1'
        );

        $stmt->execute([
            $internshipId,
            $companyUserId
        ]);

        $internship = $stmt->fetch(PDO::FETCH_ASSOC);

        return $internship ?: null;
    }

    /**
     * POST /api/company/applications/rank?internship_id=1
     *
     * Generate or refresh ranking for all eligible applicants.
     */
    public function generateRankings(): void
    {
        $companyUserId = $this->requireCompany();

        if ($companyUserId === null) {
            return;
        }

        $internshipId = filter_input(
            INPUT_GET,
            'internship_id',
            FILTER_VALIDATE_INT
        );

        if (!$internshipId || $internshipId < 1) {
            $this->respond(400, [
                'success' => false,
                'message' => 'A valid internship_id is required.'
            ]);

            return;
        }

        $internship = $this->getOwnedInternship(
            $internshipId,
            $companyUserId
        );

        if (!$internship) {
            $this->respond(404, [
                'success' => false,
                'message' => 'Internship not found for your company.'
            ]);

            return;
        }

        try {
            /*
             * Only active applications are ranked.
             * Withdrawn applications are excluded.
             */
            $stmt = $this->db->prepare(
                'SELECT application_id
                 FROM applications
                 WHERE internship_id = ?
                   AND application_status <> "WITHDRAWN"
                 ORDER BY applied_at ASC'
            );

            $stmt->execute([$internshipId]);

            $applicationIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

            if (empty($applicationIds)) {
                $this->respond(200, [
                    'success' => true,
                    'message' => 'No applicants are available for ranking.',
                    'data' => [
                        'internship_id' => (int) $internshipId,
                        'internship_title' => $internship['title'],
                        'total_ranked' => 0,
                        'rankings' => []
                    ]
                ]);

                return;
            }

            $rankings = [];
            $errors = [];

            foreach ($applicationIds as $applicationId) {
                try {
                    $rankings[] = $this->rankingService
                        ->rankApplication((int) $applicationId);
                } catch (Throwable $e) {
                    error_log(
                        'Candidate ranking failed for application '
                        . $applicationId . ': ' . $e->getMessage()
                    );

                    $errors[] = [
                        'application_id' => (int) $applicationId,
                        'message' => 'Unable to rank this applicant.'
                    ];
                }
            }

            usort(
                $rankings,
                fn($a, $b) =>
                    $b['total_score'] <=> $a['total_score']
            );

            foreach ($rankings as $index => &$ranking) {
                $ranking['rank'] = $index + 1;
            }
            unset($ranking);

            $this->respond(200, [
                'success' => true,
                'message' => 'Candidate rankings generated.',
                'data' => [
                    'internship_id' => (int) $internshipId,
                    'internship_title' => $internship['title'],
                    'total_applicants' => count($applicationIds),
                    'total_ranked' => count($rankings),
                    'failed_count' => count($errors),
                    'rankings' => $rankings,
                    'errors' => $errors
                ]
            ]);

        } catch (Throwable $e) {
            error_log(
                'Generate candidate rankings error: ' . $e->getMessage()
            );

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to generate candidate rankings.'
            ]);
        }
    }

    /**
     * GET /api/company/applications/rankings?internship_id=1
     *
     * Retrieve saved applicant rankings.
     */
    public function getRankings(): void
    {
        $companyUserId = $this->requireCompany();

        if ($companyUserId === null) {
            return;
        }

        $internshipId = filter_input(
            INPUT_GET,
            'internship_id',
            FILTER_VALIDATE_INT
        );

        if (!$internshipId || $internshipId < 1) {
            $this->respond(400, [
                'success' => false,
                'message' => 'A valid internship_id is required.'
            ]);

            return;
        }

        $internship = $this->getOwnedInternship(
            $internshipId,
            $companyUserId
        );

        if (!$internship) {
            $this->respond(404, [
                'success' => false,
                'message' => 'Internship not found for your company.'
            ]);

            return;
        }

        try {
            $stmt = $this->db->prepare(
                'SELECT
                    a.application_id,
                    a.application_status,
                    a.applied_at,

                    u.full_name AS student_name,
                    sp.college_name,
                    sp.degree,
                    sp.department,

                    cr.skill_score,
                    cr.certificate_score,
                    cr.project_score,
                    cr.experience_score,
                    cr.total_score,
                    cr.ranking_explanation,
                    cr.generated_at

                 FROM applications a

                 INNER JOIN internships i
                    ON i.internship_id = a.internship_id

                 INNER JOIN companies c
                    ON c.company_id = i.company_id

                 INNER JOIN users u
                    ON u.user_id = a.student_id

                 LEFT JOIN student_profiles sp
                    ON sp.student_id = a.student_id

                 INNER JOIN candidate_rankings cr
                    ON cr.application_id = a.application_id

                 WHERE i.internship_id = ?
                   AND c.owner_user_id = ?
                   AND a.application_status <> "WITHDRAWN"

                 ORDER BY cr.total_score DESC, a.applied_at ASC'
            );

            $stmt->execute([
                $internshipId,
                $companyUserId
            ]);

            $rankings = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rankings as &$ranking) {
                $ranking['ranking_explanation'] =
                    !empty($ranking['ranking_explanation'])
                        ? json_decode(
                            $ranking['ranking_explanation'],
                            true
                        )
                        : null;
            }
            unset($ranking);

            foreach ($rankings as $index => &$ranking) {
                $ranking['rank'] = $index + 1;
            }
            unset($ranking);

            $this->respond(200, [
                'success' => true,
                'message' => 'Candidate rankings retrieved successfully.',
                'data' => [
                    'internship_id' => (int) $internshipId,
                    'internship_title' => $internship['title'],
                    'total_ranked' => count($rankings),
                    'rankings' => $rankings
                ]
            ]);

        } catch (Throwable $e) {
            error_log(
                'Get candidate rankings error: ' . $e->getMessage()
            );

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to retrieve candidate rankings.'
            ]);
        }
    }
}
