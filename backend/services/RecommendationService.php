
<?php

require_once __DIR__ . '/../core/Database.php';

class RecommendationService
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
     * Generate filtered recommendations for a student.
     */
    public function generateRecommendations(
        int $studentId,
        array $filters = []
    ): array {

        // =====================================
        // 1. GET STUDENT PROFILE
        // =====================================

        $profileStmt = $this->db->prepare(
            "SELECT *
             FROM student_profiles
             WHERE student_id = ?
             LIMIT 1"
        );

        $profileStmt->execute([$studentId]);
        $profile = $profileStmt->fetch(PDO::FETCH_ASSOC);

        if (!$profile) {
            throw new Exception('Student profile not found.');
        }

        // =====================================
        // 2. GET STUDENT PREFERRED LOCATIONS
        // =====================================

        $preferredLocations = [];

        if (!empty($profile['preferred_locations'])) {

            $rawLocations = trim(
                $profile['preferred_locations']
            );

            // Support JSON arrays and comma-separated values.
            $decodedLocations = json_decode($rawLocations, true);

            if (
                json_last_error() === JSON_ERROR_NONE &&
                is_array($decodedLocations)
            ) {
                $preferredLocations = $decodedLocations;
            } else {
                $preferredLocations = explode(',', $rawLocations);
            }

            $preferredLocations = array_values(
                array_filter(
                    array_map(
                        fn($location) => strtolower(
                            trim((string) $location)
                        ),
                        $preferredLocations
                    ),
                    fn($location) => $location !== ''
                )
            );
        }

        // =====================================
        // 3. GET STUDENT DECLARED SKILLS
        // =====================================

        $skillStmt = $this->db->prepare(
            "SELECT
                s.skill_id,
                s.skill_name,
                ss.proficiency,
                ss.evidence_status
             FROM student_skills ss
             JOIN skills s ON s.skill_id = ss.skill_id
             WHERE ss.student_id = ?"
        );

        $skillStmt->execute([$studentId]);
        $studentSkills = $skillStmt->fetchAll(PDO::FETCH_ASSOC);

        $studentSkillIds = array_map(
            'intval',
            array_column($studentSkills, 'skill_id')
        );

        // =====================================
        // 4. GET VERIFIED CERTIFICATE SKILLS
        // =====================================

        $certificateStmt = $this->db->prepare(
            "SELECT DISTINCT cs.skill_id
             FROM certificates c
             JOIN certificate_skills cs
                ON cs.certificate_id = c.certificate_id
             WHERE c.student_id = ?
               AND c.verification_status = 'VERIFIED'"
        );

        $certificateStmt->execute([$studentId]);

        $verifiedCertificateSkillIds = array_map(
            'intval',
            $certificateStmt->fetchAll(PDO::FETCH_COLUMN)
        );

        // =====================================
        // 5. GET STUDENT PROJECTS
        // =====================================

        $projectStmt = $this->db->prepare(
            "SELECT
                project_id,
                project_title,
                description,
                technologies,
                project_url,
                start_date,
                end_date
             FROM student_projects
             WHERE student_id = ?"
        );

        $projectStmt->execute([$studentId]);
        $studentProjects = $projectStmt->fetchAll(PDO::FETCH_ASSOC);

        // =====================================
        // 6. GET STUDENT EXPERIENCES
        // =====================================

        $experienceStmt = $this->db->prepare(
            "SELECT
                experience_id,
                job_title,
                organization,
                employment_type,
                description,
                technologies,
                start_date,
                end_date,
                is_current
             FROM student_experiences
             WHERE student_id = ?"
        );

        $experienceStmt->execute([$studentId]);
        $studentExperiences = $experienceStmt->fetchAll(PDO::FETCH_ASSOC);

        // =====================================
        // 7. GET PUBLISHED INTERNSHIPS
        // =====================================

        $internshipStmt = $this->db->prepare(
            "SELECT
                i.internship_id,
                i.company_id,
                i.office_id,
                i.title,
                i.description,
                i.compensation_type,
                i.compensation_amount,
                i.compensation_period,
                i.employment_type,
                i.work_mode,
                i.duration_weeks,
                i.application_deadline,
                i.vacancies,
                c.company_name,
                o.city,
                o.state,
                o.latitude AS office_latitude,
                o.longitude AS office_longitude
             FROM internships i
             JOIN companies c
                ON c.company_id = i.company_id
             LEFT JOIN company_offices o
                ON o.office_id = i.office_id
             WHERE i.status = 'PUBLISHED'
               AND c.verification_status = 'APPROVED'
               AND (
                    i.application_deadline IS NULL
                    OR i.application_deadline >= CURDATE()
               )
               AND (i.vacancies IS NULL OR i.vacancies > 0)
             ORDER BY i.created_at DESC"
        );

        $internshipStmt->execute();
        $internships = $internshipStmt->fetchAll(PDO::FETCH_ASSOC);

        $recommendations = [];

        // =====================================
        // 8. PROCESS EACH INTERNSHIP
        // =====================================

        foreach ($internships as $internship) {

            // =====================================
            // 8.1 COMPENSATION FILTER
            // =====================================

            if (
                isset($filters['compensation_type']) &&
                $internship['compensation_type'] !==
                    $filters['compensation_type']
            ) {
                continue;
            }

            // =====================================
            // 8.2 WORK MODE FILTER
            // =====================================

            if (
                isset($filters['work_mode']) &&
                $internship['work_mode'] !== $filters['work_mode']
            ) {
                continue;
            }

            // =====================================
            // 8.3 CITY FILTER
            // =====================================

            if (isset($filters['city'])) {

                if (
                    empty($internship['city']) ||
                    strcasecmp(
                        trim($internship['city']),
                        trim($filters['city'])
                    ) !== 0
                ) {
                    continue;
                }
            }

            // =====================================
            // 8.4 MINIMUM DURATION FILTER
            // =====================================

            if (isset($filters['min_weeks'])) {

                if (
                    $internship['duration_weeks'] === null ||
                    (int) $internship['duration_weeks'] <
                        $filters['min_weeks']
                ) {
                    continue;
                }
            }

            // =====================================
            // 8.5 MAXIMUM DURATION FILTER
            // =====================================

            if (isset($filters['max_weeks'])) {

                if (
                    $internship['duration_weeks'] === null ||
                    (int) $internship['duration_weeks'] >
                        $filters['max_weeks']
                ) {
                    continue;
                }
            }

            // =====================================
            // 8.6 GET REQUIRED INTERNSHIP SKILLS
            // =====================================

            $requiredStmt = $this->db->prepare(
                "SELECT
                    s.skill_id,
                    s.skill_name,
                    irs.importance
                 FROM internship_required_skills irs
                 JOIN skills s
                    ON s.skill_id = irs.skill_id
                 WHERE irs.internship_id = ?"
            );

            $requiredStmt->execute([
                $internship['internship_id']
            ]);

            $requiredSkills = $requiredStmt->fetchAll(PDO::FETCH_ASSOC);

            // =====================================
            // 8.7 CALCULATE SKILL SCORE
            // =====================================

            $skillResult = $this->calculateSkillScore(
                $requiredSkills,
                $studentSkillIds
            );

            // =====================================
            // 8.8 CALCULATE CERTIFICATE SCORE
            // =====================================

            $certificateScore = $this->calculateCertificateScore(
                $requiredSkills,
                $verifiedCertificateSkillIds
            );

            // =====================================
            // 8.9 CALCULATE PROJECT SCORE
            // =====================================

            $projectScore = $this->calculateEvidenceScore(
                $requiredSkills,
                $studentProjects,
                [
                    'project_title',
                    'description',
                    'technologies'
                ]
            );

            // =====================================
            // 8.10 CALCULATE EXPERIENCE SCORE
            // =====================================

            $experienceScore = $this->calculateEvidenceScore(
                $requiredSkills,
                $studentExperiences,
                [
                    'job_title',
                    'organization',
                    'description',
                    'technologies'
                ]
            );

            // =====================================
            // 8.11 CALCULATE OFFICE DISTANCE
            // =====================================

            $distance = null;

            $isRemote = $internship['work_mode'] === 'REMOTE';

            if (
                !$isRemote &&
                $profile['latitude'] !== null &&
                $profile['longitude'] !== null &&
                $internship['office_latitude'] !== null &&
                $internship['office_longitude'] !== null
            ) {

                $distance = $this->calculateDistance(
                    (float) $profile['latitude'],
                    (float) $profile['longitude'],
                    (float) $internship['office_latitude'],
                    (float) $internship['office_longitude']
                );

                // Student's saved commute preference.
                $maxDistance = (float) (
                    $profile['max_commute_distance_km'] ?? 25
                );

                // Apply requested distance as an additional limit.
                if (isset($filters['max_distance_km'])) {

                    $maxDistance = min(
                        $maxDistance,
                        (float) $filters['max_distance_km']
                    );
                }

                // Exclude internships beyond commute limit.
                if ($distance > $maxDistance) {
                    continue;
                }

            } elseif (
                !$isRemote &&
                isset($filters['max_distance_km'])
            ) {

                // Cannot verify distance without both coordinates.
                continue;
            }

            // =====================================
            // 8.12 PREFERRED LOCATION MATCHING
            // =====================================

            $preferredLocationMatch = null;

            if (
                !$isRemote &&
                !empty($internship['city']) &&
                !empty($preferredLocations)
            ) {

                $internshipCity = strtolower(
                    trim($internship['city'])
                );

                $internshipState = strtolower(
                    trim($internship['state'] ?? '')
                );

                $cityState = $internshipCity;

                if ($internshipState !== '') {
                    $cityState .= ', ' . $internshipState;
                }

                $preferredLocationMatch = false;

                foreach ($preferredLocations as $preferredLocation) {

                    if (
                        $internshipCity === $preferredLocation ||
                        $cityState === $preferredLocation
                    ) {
                        $preferredLocationMatch = true;
                        break;
                    }
                }
            }

            // =====================================
            // 8.13 CALCULATE OVERALL MATCH SCORE
            // =====================================

            $matchScore =
                ($skillResult['score'] * self::SKILL_WEIGHT / 100)
                + ($certificateScore * self::CERTIFICATE_WEIGHT / 100)
                + ($projectScore * self::PROJECT_WEIGHT / 100)
                + ($experienceScore * self::EXPERIENCE_WEIGHT / 100);

            $matchScore = round($matchScore, 2);

            // =====================================
            // 8.14 MINIMUM MATCH SCORE FILTER
            // =====================================

            if (
                isset($filters['min_score']) &&
                $matchScore < $filters['min_score']
            ) {
                continue;
            }

            // =====================================
            // 8.15 BUILD LOCATION EXPLANATION
            // =====================================

            if ($isRemote) {

                $locationExplanation =
                    'This is a remote internship. No office commute is required.';

            } elseif (empty($preferredLocations)) {

                $locationExplanation =
                    'No preferred locations have been saved in your profile.';

            } elseif ($preferredLocationMatch === true) {

                $locationExplanation =
                    'This internship is in one of your preferred locations.';

            } elseif ($preferredLocationMatch === false) {

                $locationExplanation =
                    'This internship is outside your saved preferred locations.';

            } else {

                $locationExplanation =
                    'Preferred-location matching is not available for this internship.';
            }

            // =====================================
            // 8.16 BUILD MATCH EXPLANATION
            // =====================================

            $explanation = [

                'skill_score' => $skillResult['score'],

                'certificate_score' => $certificateScore,

                'project_score' => $projectScore,

                'experience_score' => $experienceScore,

                'matched_skills' =>
                    $skillResult['matched_skills'],

                'missing_skills' =>
                    $skillResult['missing_skills'],

                'verified_certificate_skills' =>
                    $this->getVerifiedMatches(
                        $requiredSkills,
                        $verifiedCertificateSkillIds
                    ),

                'distance_km' => $distance,

                'work_mode' => $internship['work_mode'],

                'preferred_locations' => $preferredLocations,

                'preferred_location_match' =>
                    $preferredLocationMatch,

                'location_explanation' =>
                    $locationExplanation,

                'match_summary' =>
                    $this->buildMatchSummary(
                        $skillResult,
                        $certificateScore,
                        $projectScore,
                        $experienceScore
                    ),

                'scoring_note' =>
                    'Project and experience scores use keyword matching against student records. Certificate evidence counts only after verification. Preferred locations affect the explanation, not the numerical match score.'
            ];

            // =====================================
            // 8.17 SAVE RECOMMENDATION
            // =====================================

            $this->saveRecommendation(
                $studentId,
                (int) $internship['internship_id'],
                $matchScore,
                $skillResult['score'],
                $certificateScore,
                $projectScore,
                $experienceScore,
                $distance,
                $explanation
            );

            // =====================================
            // 8.18 ADD RECOMMENDATION RESPONSE
            // =====================================

            $recommendations[] = [

                'internship_id' =>
                    (int) $internship['internship_id'],

                'company_name' =>
                    $internship['company_name'],

                'title' =>
                    $internship['title'],

                'description' =>
                    $internship['description'],

                'compensation_type' =>
                    $internship['compensation_type'],

                'compensation_amount' =>
                    $internship['compensation_amount'],

                'compensation_period' =>
                    $internship['compensation_period'],

                'employment_type' =>
                    $internship['employment_type'],

                'work_mode' =>
                    $internship['work_mode'],

                'duration_weeks' =>
                    $internship['duration_weeks'],

                'application_deadline' =>
                    $internship['application_deadline'],

                'city' =>
                    $internship['city'],

                'state' =>
                    $internship['state'],

                'distance_km' =>
                    $distance,

                'preferred_location_match' =>
                    $preferredLocationMatch,

                'location_explanation' =>
                    $locationExplanation,

                'match_score' =>
                    $matchScore,

                'score_breakdown' =>
                    $explanation
            ];
        }

        // =====================================
        // 9. SORT BY HIGHEST MATCH SCORE
        // =====================================

        usort(
            $recommendations,
            fn($a, $b) =>
                $b['match_score'] <=> $a['match_score']
        );

        return $recommendations;
    }

    /**
     * Build a readable summary of the student's matching evidence.
     */
    private function buildMatchSummary(
        array $skillResult,
        float $certificateScore,
        float $projectScore,
        float $experienceScore
    ): string {

        $parts = [];

        if (!empty($skillResult['matched_skills'])) {
            $parts[] = 'Matching skills: ' .
                implode(', ', $skillResult['matched_skills']) . '.';
        } else {
            $parts[] = 'No required skills currently match your declared skills.';
        }

        if (!empty($skillResult['missing_skills'])) {
            $parts[] = 'Skills to improve: ' .
                implode(', ', $skillResult['missing_skills']) . '.';
        }

        if ($certificateScore > 0) {
            $parts[] = 'Verified certificate evidence supports this internship.';
        } else {
            $parts[] = 'No verified certificate evidence currently matches the required skills.';
        }

        if ($projectScore > 0) {
            $parts[] = 'Your project records contain relevant skill evidence.';
        }

        if ($experienceScore > 0) {
            $parts[] = 'Your experience records contain relevant skill evidence.';
        }

        return implode(' ', $parts);
    }

    /**
     * Calculate required/preferred skill matching.
     */
    private function calculateSkillScore(
        array $requiredSkills,
        array $studentSkillIds
    ): array {

        if (empty($requiredSkills)) {
            return [
                'score' => 0,
                'matched_skills' => [],
                'missing_skills' => []
            ];
        }

        $totalWeight = 0;
        $matchedWeight = 0;

        $matchedSkills = [];
        $missingSkills = [];

        foreach ($requiredSkills as $skill) {

            $weight = $skill['importance'] === 'REQUIRED'
                ? 1.0
                : 0.5;

            $totalWeight += $weight;

            if (in_array(
                (int) $skill['skill_id'],
                $studentSkillIds,
                true
            )) {

                $matchedWeight += $weight;

                $matchedSkills[] = $skill['skill_name'];

            } else {

                $missingSkills[] = $skill['skill_name'];
            }
        }

        $score = $totalWeight > 0
            ? ($matchedWeight / $totalWeight) * 100
            : 0;

        return [
            'score' => round($score, 2),
            'matched_skills' => $matchedSkills,
            'missing_skills' => $missingSkills
        ];
    }

    /**
     * Certificate evidence only counts after verification.
     */
    private function calculateCertificateScore(
        array $requiredSkills,
        array $verifiedSkillIds
    ): float {

        if (empty($requiredSkills)) {
            return 0;
        }

        $totalWeight = 0;
        $verifiedWeight = 0;

        foreach ($requiredSkills as $skill) {

            $weight = $skill['importance'] === 'REQUIRED'
                ? 1.0
                : 0.5;

            $totalWeight += $weight;

            if (in_array(
                (int) $skill['skill_id'],
                $verifiedSkillIds,
                true
            )) {

                $verifiedWeight += $weight;
            }
        }

        if ($totalWeight === 0) {
            return 0;
        }

        return round(
            ($verifiedWeight / $totalWeight) * 100,
            2
        );
    }

    /**
     * Calculate project or experience evidence.
     */
    private function calculateEvidenceScore(
        array $requiredSkills,
        array $records,
        array $fields
    ): float {

        if (empty($requiredSkills) || empty($records)) {
            return 0;
        }

        $totalWeight = 0;
        $matchedWeight = 0;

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
            }
        }

        if ($totalWeight === 0) {
            return 0;
        }

        return round(
            ($matchedWeight / $totalWeight) * 100,
            2
        );
    }

    /**
     * Return verified certificate skill names.
     */
    private function getVerifiedMatches(
        array $requiredSkills,
        array $verifiedSkillIds
    ): array {

        $matches = [];

        foreach ($requiredSkills as $skill) {

            if (in_array(
                (int) $skill['skill_id'],
                $verifiedSkillIds,
                true
            )) {

                $matches[] = $skill['skill_name'];
            }
        }

        return $matches;
    }

    /**
     * Haversine distance calculation in kilometres.
     */
    private function calculateDistance(
        float $lat1,
        float $lon1,
        float $lat2,
        float $lon2
    ): float {

        $earthRadius = 6371;

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a =
            sin($dLat / 2) ** 2
            + cos(deg2rad($lat1))
            * cos(deg2rad($lat2))
            * sin($dLon / 2) ** 2;

        $c = 2 * atan2(
            sqrt($a),
            sqrt(1 - $a)
        );

        return round($earthRadius * $c, 2);
    }

    /**
     * Insert or update a recommendation.
     */
    private function saveRecommendation(
        int $studentId,
        int $internshipId,
        float $matchScore,
        float $skillScore,
        float $certificateScore,
        float $projectScore,
        float $experienceScore,
        ?float $distance,
        array $explanation
    ): void {

        $checkStmt = $this->db->prepare(
            "SELECT recommendation_id
             FROM ai_recommendations
             WHERE student_id = ?
               AND internship_id = ?
             LIMIT 1"
        );

        $checkStmt->execute([
            $studentId,
            $internshipId
        ]);

        $existingId = $checkStmt->fetchColumn();

        if ($existingId) {

            $stmt = $this->db->prepare(
                "UPDATE ai_recommendations
                 SET match_score = ?,
                     skill_match_score = ?,
                     certificate_score = ?,
                     project_score = ?,
                     experience_score = ?,
                     distance_km = ?,
                     explanation = ?,
                     generated_at = CURRENT_TIMESTAMP
                 WHERE recommendation_id = ?"
            );

            $stmt->execute([
                $matchScore,
                $skillScore,
                $certificateScore,
                $projectScore,
                $experienceScore,
                $distance,
                json_encode($explanation),
                $existingId
            ]);

        } else {

            $stmt = $this->db->prepare(
                "INSERT INTO ai_recommendations (
                    student_id,
                    internship_id,
                    match_score,
                    skill_match_score,
                    certificate_score,
                    project_score,
                    experience_score,
                    distance_km,
                    explanation
                 )
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $stmt->execute([
                $studentId,
                $internshipId,
                $matchScore,
                $skillScore,
                $certificateScore,
                $projectScore,
                $experienceScore,
                $distance,
                json_encode($explanation)
            ]);
        }
    }
}
