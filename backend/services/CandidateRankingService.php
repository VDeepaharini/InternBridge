
<?php

require_once __DIR__ . '/../core/Database.php';

class CandidateRankingService
{
    private PDO $db;

    private const SKILL_WEIGHT = 40;
    private const CERTIFICATE_WEIGHT = 25;
    private const PROJECT_WEIGHT = 20;
    private const EXPERIENCE_WEIGHT = 15;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    /**
     * Generate and save a ranking for one application.
     */
    public function rankApplication(int $applicationId): array
    {
        // 1. Get application and student.
        $stmt = $this->db->prepare(
            'SELECT application_id, student_id, internship_id
             FROM applications
             WHERE application_id = ?
             LIMIT 1'
        );

        $stmt->execute([$applicationId]);
        $application = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$application) {
            throw new Exception('Application not found.');
        }

        $studentId = (int) $application['student_id'];
        $internshipId = (int) $application['internship_id'];

        // 2. Get required and preferred internship skills.
        $stmt = $this->db->prepare(
            'SELECT
                s.skill_id,
                s.skill_name,
                irs.importance
             FROM internship_required_skills irs
             INNER JOIN skills s
                ON s.skill_id = irs.skill_id
             WHERE irs.internship_id = ?'
        );

        $stmt->execute([$internshipId]);
        $requiredSkills = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($requiredSkills)) {
            throw new Exception(
                'Add required skills to this internship before ranking applicants.'
            );
        }

        // 3. Get student skills.
        $stmt = $this->db->prepare(
            'SELECT
                s.skill_id,
                s.skill_name,
                ss.proficiency,
                ss.evidence_status
             FROM student_skills ss
             INNER JOIN skills s
                ON s.skill_id = ss.skill_id
             WHERE ss.student_id = ?'
        );

        $stmt->execute([$studentId]);
        $studentSkills = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $studentSkillIds = array_map(
            'intval',
            array_column($studentSkills, 'skill_id')
        );

        // 4. Get skills from VERIFIED certificates only.
        $stmt = $this->db->prepare(
            'SELECT DISTINCT cs.skill_id
             FROM certificates c
             INNER JOIN certificate_skills cs
                ON cs.certificate_id = c.certificate_id
             WHERE c.student_id = ?
               AND c.verification_status = "VERIFIED"'
        );

        $stmt->execute([$studentId]);

        $verifiedSkillIds = array_map(
            'intval',
            $stmt->fetchAll(PDO::FETCH_COLUMN)
        );

        // 5. Get student projects.
        $stmt = $this->db->prepare(
            'SELECT
                project_title,
                description,
                technologies
             FROM student_projects
             WHERE student_id = ?'
        );

        $stmt->execute([$studentId]);
        $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // 6. Get student experiences.
        $stmt = $this->db->prepare(
            'SELECT
                job_title,
                organization,
                description,
                technologies
             FROM student_experiences
             WHERE student_id = ?'
        );

        $stmt->execute([$studentId]);
        $experiences = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // 7. Calculate the four component scores.
        $skillResult = $this->calculateSkillScore(
            $requiredSkills,
            $studentSkillIds
        );

        $certificateResult = $this->calculateCertificateScore(
            $requiredSkills,
            $verifiedSkillIds
        );

        $projectResult = $this->calculateEvidenceScore(
            $requiredSkills,
            $projects,
            ['project_title', 'description', 'technologies']
        );

        $experienceResult = $this->calculateEvidenceScore(
            $requiredSkills,
            $experiences,
            ['job_title', 'organization', 'description', 'technologies']
        );

        // 8. Calculate weighted total.
        $totalScore = round(
            ($skillResult['score'] * self::SKILL_WEIGHT / 100)
            + ($certificateResult['score'] * self::CERTIFICATE_WEIGHT / 100)
            + ($projectResult['score'] * self::PROJECT_WEIGHT / 100)
            + ($experienceResult['score'] * self::EXPERIENCE_WEIGHT / 100),
            2
        );

        // 9. Prepare explanation.
        $explanation = [
            'scoring_method' => 'Weighted evidence-based matching',

            'weights' => [
                'skills' => self::SKILL_WEIGHT,
                'verified_certificates' => self::CERTIFICATE_WEIGHT,
                'projects' => self::PROJECT_WEIGHT,
                'experience' => self::EXPERIENCE_WEIGHT
            ],

            'scores' => [
                'skill_score' => $skillResult['score'],
                'certificate_score' => $certificateResult['score'],
                'project_score' => $projectResult['score'],
                'experience_score' => $experienceResult['score'],
                'total_score' => $totalScore
            ],

            'matched_skills' => $skillResult['matched'],
            'missing_skills' => $skillResult['missing'],

            'verified_certificate_skills' =>
                $certificateResult['matched'],

            'project_evidence_skills' =>
                $projectResult['matched'],

            'experience_evidence_skills' =>
                $experienceResult['matched'],

            'evidence_counts' => [
                'declared_skills' => count($studentSkills),
                'projects' => count($projects),
                'experiences' => count($experiences)
            ],

            'notes' => [
                'Declared skills contribute to skill matching but are not independently verified.',
                'Certificate evidence counts only when certificate verification status is VERIFIED.',
                'Project and experience matching uses keyword matching against saved student records.',
                'This score supports recruiter review and does not make an automatic hiring decision.'
            ]
        ];

        // 10. Save or update candidate ranking.
        $this->saveRanking(
            $applicationId,
            $skillResult['score'],
            $certificateResult['score'],
            $projectResult['score'],
            $experienceResult['score'],
            $totalScore,
            $explanation
        );

        return [
            'application_id' => $applicationId,
            'student_id' => $studentId,
            'internship_id' => $internshipId,
            'skill_score' => $skillResult['score'],
            'certificate_score' => $certificateResult['score'],
            'project_score' => $projectResult['score'],
            'experience_score' => $experienceResult['score'],
            'total_score' => $totalScore,
            'ranking_explanation' => $explanation
        ];
    }

    /**
     * Calculate required/preferred skill matching.
     */
    private function calculateSkillScore(
        array $requiredSkills,
        array $studentSkillIds
    ): array {
        $totalWeight = 0;
        $matchedWeight = 0;
        $matched = [];
        $missing = [];

        foreach ($requiredSkills as $skill) {
            $weight = $skill['importance'] === 'REQUIRED'
                ? 1.0
                : 0.5;

            $totalWeight += $weight;

            if (in_array((int) $skill['skill_id'], $studentSkillIds, true)) {
                $matchedWeight += $weight;
                $matched[] = $skill['skill_name'];
            } else {
                $missing[] = $skill['skill_name'];
            }
        }

        return [
            'score' => $totalWeight > 0
                ? round(($matchedWeight / $totalWeight) * 100, 2)
                : 0,
            'matched' => $matched,
            'missing' => $missing
        ];
    }

    /**
     * Only VERIFIED certificate evidence contributes.
     */
    private function calculateCertificateScore(
        array $requiredSkills,
        array $verifiedSkillIds
    ): array {
        $totalWeight = 0;
        $matchedWeight = 0;
        $matched = [];

        foreach ($requiredSkills as $skill) {
            $weight = $skill['importance'] === 'REQUIRED'
                ? 1.0
                : 0.5;

            $totalWeight += $weight;

            if (in_array((int) $skill['skill_id'], $verifiedSkillIds, true)) {
                $matchedWeight += $weight;
                $matched[] = $skill['skill_name'];
            }
        }

        return [
            'score' => $totalWeight > 0
                ? round(($matchedWeight / $totalWeight) * 100, 2)
                : 0,
            'matched' => $matched
        ];
    }

    /**
     * Match required skills against project or experience text.
     */
    private function calculateEvidenceScore(
        array $requiredSkills,
        array $records,
        array $fields
    ): array {
        $totalWeight = 0;
        $matchedWeight = 0;
        $matched = [];

        $evidenceText = '';

        foreach ($records as $record) {
            foreach ($fields as $field) {
                if (!empty($record[$field])) {
                    $evidenceText .= ' ' . $record[$field];
                }
            }
        }

        foreach ($requiredSkills as $skill) {
            $weight = $skill['importance'] === 'REQUIRED'
                ? 1.0
                : 0.5;

            $totalWeight += $weight;

            $skillName = trim($skill['skill_name']);

            if ($skillName === '') {
                continue;
            }

            $pattern = '/(?<![\p{L}\p{N}_])'
                . preg_quote($skillName, '/')
                . '(?![\p{L}\p{N}_])/iu';

            if (preg_match($pattern, $evidenceText)) {
                $matchedWeight += $weight;
                $matched[] = $skillName;
            }
        }

        return [
            'score' => $totalWeight > 0
                ? round(($matchedWeight / $totalWeight) * 100, 2)
                : 0,
            'matched' => $matched
        ];
    }

    /**
     * Insert or update one ranking per application.
     */
    private function saveRanking(
        int $applicationId,
        float $skillScore,
        float $certificateScore,
        float $projectScore,
        float $experienceScore,
        float $totalScore,
        array $explanation
    ): void {
        $stmt = $this->db->prepare(
            'INSERT INTO candidate_rankings (
                application_id,
                skill_score,
                certificate_score,
                project_score,
                experience_score,
                total_score,
                ranking_explanation,
                generated_at
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                skill_score = VALUES(skill_score),
                certificate_score = VALUES(certificate_score),
                project_score = VALUES(project_score),
                experience_score = VALUES(experience_score),
                total_score = VALUES(total_score),
                ranking_explanation = VALUES(ranking_explanation),
                generated_at = CURRENT_TIMESTAMP'
        );

        $stmt->execute([
            $applicationId,
            $skillScore,
            $certificateScore,
            $projectScore,
            $experienceScore,
            $totalScore,
            json_encode(
                $explanation,
                JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
            )
        ]);
    }
}
