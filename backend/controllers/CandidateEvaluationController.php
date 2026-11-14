
<?php

class CandidateEvaluationController
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connect();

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
     * GET /api/company/applications/candidate?id=1
     *
     * Returns the complete evaluation profile for an applicant.
     * Access is restricted to the company that owns the internship.
     */
    public function getCandidateEvaluation(): void
    {
        $companyUserId = $this->requireCompany();

        if ($companyUserId === null) {
            return;
        }

        $applicationId = filter_input(
            INPUT_GET,
            'id',
            FILTER_VALIDATE_INT
        );

        if (!$applicationId || $applicationId < 1) {
            $this->respond(400, [
                'success' => false,
                'message' => 'A valid application id is required.'
            ]);
            return;
        }

        try {
            /*
             * 1. Verify application ownership and retrieve
             *    the applicant's basic profile.
             */
            $stmt = $this->db->prepare(
                'SELECT
                    a.application_id,
                    a.student_id,
                    a.internship_id,
                    a.resume_id,
                    a.application_status,
                    a.cover_letter,
                    a.applied_at,
                    a.updated_at,

                    i.title AS internship_title,
                    i.work_mode,
                    i.employment_type,

                    c.company_id,
                    c.company_name,

                    u.full_name,
                    u.email,
                    u.phone,

                    sp.college_name,
                    sp.degree,
                    sp.department,
                    sp.graduation_year,
                    sp.current_city,
                    sp.current_state,
                    sp.current_country,
                    sp.profile_completed

                 FROM applications a

                 INNER JOIN internships i
                    ON i.internship_id = a.internship_id

                 INNER JOIN companies c
                    ON c.company_id = i.company_id

                 INNER JOIN users u
                    ON u.user_id = a.student_id

                 LEFT JOIN student_profiles sp
                    ON sp.student_id = a.student_id

                 WHERE a.application_id = ?
                   AND c.owner_user_id = ?

                 LIMIT 1'
            );

            $stmt->execute([
                $applicationId,
                $companyUserId
            ]);

            $candidate = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$candidate) {
                $this->respond(404, [
                    'success' => false,
                    'message' => 'Application not found for your company.'
                ]);
                return;
            }

            $studentId = (int) $candidate['student_id'];
            $resumeId = (int) $candidate['resume_id'];

            /*
             * 2. Education details.
             */
            $stmt = $this->db->prepare(
                'SELECT
                    education_id,
                    institution,
                    qualification,
                    field_of_study,
                    start_date,
                    end_date,
                    grade
                 FROM student_education
                 WHERE student_id = ?
                 ORDER BY end_date DESC, start_date DESC'
            );

            $stmt->execute([$studentId]);
            $education = $stmt->fetchAll(PDO::FETCH_ASSOC);

            /*
             * 3. Skills and proficiency.
             */
            $stmt = $this->db->prepare(
                'SELECT
                    s.skill_id,
                    s.skill_name,
                    s.skill_category,
                    ss.proficiency,
                    ss.evidence_status
                 FROM student_skills ss
                 INNER JOIN skills s
                    ON s.skill_id = ss.skill_id
                 WHERE ss.student_id = ?
                 ORDER BY s.skill_name ASC'
            );

            $stmt->execute([$studentId]);
            $skills = $stmt->fetchAll(PDO::FETCH_ASSOC);

            /*
             * 4. Resume version and parsed analysis.
             *    Never return internal storage paths.
             */
            $stmt = $this->db->prepare(
                'SELECT
                    rv.resume_id,
                    rv.original_filename,
                    rv.file_type,
                    rv.file_size,
                    rv.analysis_status,
                    rv.uploaded_at,
                    ra.extracted_name,
                    ra.extracted_email,
                    ra.extracted_phone,
                    ra.extracted_education,
                    ra.extracted_experience,
                    ra.extracted_projects,
                    ra.extracted_skills,
                    ra.analysis_summary,
                    ra.analyzed_at
                 FROM resume_versions rv
                 LEFT JOIN resume_analysis ra
                    ON ra.resume_id = rv.resume_id
                 WHERE rv.resume_id = ?
                   AND rv.student_id = ?
                 LIMIT 1'
            );

            $stmt->execute([
                $resumeId,
                $studentId
            ]);

            $resume = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($resume) {
                $resume['download_endpoint'] =
                    '/api/company/applications/resume?id=' .
                    (int) $candidate['application_id'];
            }

            /*
             * 5. Student projects.
             */
            $stmt = $this->db->prepare(
                'SELECT
                    project_id,
                    project_title,
                    description,
                    technologies,
                    project_url,
                    start_date,
                    end_date
                 FROM student_projects
                 WHERE student_id = ?
                 ORDER BY end_date DESC, start_date DESC'
            );

            $stmt->execute([$studentId]);
            $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);

            /*
             * 6. Student experience.
             */
            $stmt = $this->db->prepare(
                'SELECT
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
                 WHERE student_id = ?
                 ORDER BY is_current DESC, end_date DESC, start_date DESC'
            );

            $stmt->execute([$studentId]);
            $experiences = $stmt->fetchAll(PDO::FETCH_ASSOC);

            /*
             * 7. Certificate evidence.
             *    Verification status is displayed as stored.
             *    OCR extraction is not treated as proof of authenticity.
             */
            $stmt = $this->db->prepare(
                'SELECT
                    c.certificate_id,
                    c.original_filename,
                    c.issuer_name,
                    c.certificate_title,
                    c.certificate_number,
                    c.issue_date,
                    c.verification_url,
                    c.verification_status,
                    c.verification_notes,
                    c.uploaded_at
                 FROM certificates c
                 WHERE c.student_id = ?
                 ORDER BY c.uploaded_at DESC'
            );

            $stmt->execute([$studentId]);
            $certificates = $stmt->fetchAll(PDO::FETCH_ASSOC);

            /*
             * 8. Skills associated with each certificate.
             */
            $certificateSkillsStmt = $this->db->prepare(
                'SELECT
                    cs.certificate_id,
                    s.skill_id,
                    s.skill_name
                 FROM certificate_skills cs
                 INNER JOIN skills s
                    ON s.skill_id = cs.skill_id
                 INNER JOIN certificates c
                    ON c.certificate_id = cs.certificate_id
                 WHERE c.student_id = ?
                 ORDER BY s.skill_name ASC'
            );

            $certificateSkillsStmt->execute([$studentId]);
            $certificateSkills = $certificateSkillsStmt->fetchAll(PDO::FETCH_ASSOC);

            $skillsByCertificate = [];

            foreach ($certificateSkills as $item) {
                $certificateId = (int) $item['certificate_id'];

                if (!isset($skillsByCertificate[$certificateId])) {
                    $skillsByCertificate[$certificateId] = [];
                }

                $skillsByCertificate[$certificateId][] = [
                    'skill_id' => (int) $item['skill_id'],
                    'skill_name' => $item['skill_name']
                ];
            }

            foreach ($certificates as &$certificate) {
                $certificateId = (int) $certificate['certificate_id'];

                $certificate['skills'] =
                    $skillsByCertificate[$certificateId] ?? [];
            }
            unset($certificate);

            /*
             * 9. Assessment attempts and results.
             */
            $stmt = $this->db->prepare(
                'SELECT
                    aa.attempt_id,
                    aa.assessment_id,
                    ia.title AS assessment_title,
                    ia.total_marks,
                    ia.passing_marks,
                    aa.started_at,
                    aa.submitted_at,
                    aa.score,
                    aa.attempt_status,

                    COUNT(ans.answer_id) AS total_answers,

                    SUM(
                        CASE
                            WHEN ans.answer_id IS NOT NULL
                             AND ans.evaluated = 0
                            THEN 1
                            ELSE 0
                        END
                    ) AS pending_answers

                 FROM assessment_attempts aa

                 INNER JOIN internship_assessments ia
                    ON ia.assessment_id = aa.assessment_id

                 LEFT JOIN assessment_answers ans
                    ON ans.attempt_id = aa.attempt_id

                 WHERE aa.application_id = ?

                 GROUP BY
                    aa.attempt_id,
                    aa.assessment_id,
                    ia.title,
                    ia.total_marks,
                    ia.passing_marks,
                    aa.started_at,
                    aa.submitted_at,
                    aa.score,
                    aa.attempt_status

                 ORDER BY aa.started_at DESC'
            );

            $stmt->execute([$applicationId]);
            $assessmentAttempts = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($assessmentAttempts as &$attempt) {
                $attempt['result'] = 'PENDING';

                if ($attempt['attempt_status'] === 'EVALUATED') {
                    $attempt['result'] =
                        (float) $attempt['score'] >=
                        (float) $attempt['passing_marks']
                            ? 'PASS'
                            : 'FAIL';
                }

                /*
                 * Include written answers and marks awarded,
                 * but never expose MCQ correct-answer keys.
                 */
                $answerStmt = $this->db->prepare(
                    'SELECT
                        q.question_id,
                        q.question_text,
                        q.question_type,
                        q.marks AS maximum_marks,
                        ans.answer_text,
                        ans.marks_awarded,
                        ans.evaluated

                     FROM assessment_answers ans

                     INNER JOIN assessment_questions q
                        ON q.question_id = ans.question_id

                     WHERE ans.attempt_id = ?
                       AND q.question_type = "TEXT"

                     ORDER BY q.question_order ASC'
                );

                $answerStmt->execute([
                    (int) $attempt['attempt_id']
                ]);

                $attempt['written_answers'] =
                    $answerStmt->fetchAll(PDO::FETCH_ASSOC);
            }
            unset($attempt);

            /*
             * 10. Application status history.
             */
            $stmt = $this->db->prepare(
                'SELECT
                    h.history_id,
                    h.old_status,
                    h.new_status,
                    h.remarks,
                    h.changed_at,
                    u.full_name AS changed_by_name
                 FROM application_status_history h
                 LEFT JOIN users u
                    ON u.user_id = h.changed_by
                 WHERE h.application_id = ?
                 ORDER BY h.changed_at ASC'
            );

            $stmt->execute([$applicationId]);
            $statusHistory = $stmt->fetchAll(PDO::FETCH_ASSOC);

            /*
             * 11. Existing candidate ranking, if generated.
             */
            $stmt = $this->db->prepare(
                'SELECT
                    ranking_id,
                    skill_score,
                    certificate_score,
                    project_score,
                    experience_score,
                    total_score,
                    ranking_explanation,
                    generated_at
                 FROM candidate_rankings
                 WHERE application_id = ?
                 LIMIT 1'
            );

            $stmt->execute([$applicationId]);
            $ranking = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($ranking && !empty($ranking['ranking_explanation'])) {
                $decoded = json_decode(
                    $ranking['ranking_explanation'],
                    true
                );

                $ranking['ranking_explanation'] =
                    json_last_error() === JSON_ERROR_NONE
                        ? $decoded
                        : null;
            }

            /*
             * 12. Prepare the response.
             */
            $this->respond(200, [
                'success' => true,
                'message' => 'Candidate evaluation retrieved successfully.',
                'data' => [
                    'candidate' => [
                        'student_id' => $studentId,
                        'full_name' => $candidate['full_name'],
                        'email' => $candidate['email'],
                        'phone' => $candidate['phone'],
                        'college_name' => $candidate['college_name'],
                        'degree' => $candidate['degree'],
                        'department' => $candidate['department'],
                        'graduation_year' => $candidate['graduation_year'],
                        'location' => [
                            'city' => $candidate['current_city'],
                            'state' => $candidate['current_state'],
                            'country' => $candidate['current_country']
                        ],
                        'profile_completed' =>
                            (bool) $candidate['profile_completed']
                    ],

                    'application' => [
                        'application_id' =>
                            (int) $candidate['application_id'],
                        'application_status' =>
                            $candidate['application_status'],
                        'cover_letter' => $candidate['cover_letter'],
                        'applied_at' => $candidate['applied_at'],
                        'updated_at' => $candidate['updated_at']
                    ],

                    'internship' => [
                        'internship_id' =>
                            (int) $candidate['internship_id'],
                        'title' => $candidate['internship_title'],
                        'work_mode' => $candidate['work_mode'],
                        'employment_type' => $candidate['employment_type'],
                        'company_name' => $candidate['company_name']
                    ],

                    'education' => $education,
                    'skills' => $skills,
                    'resume' => $resume,
                    'projects' => $projects,
                    'experiences' => $experiences,
                    'certificates' => $certificates,

                    'assessments' => [
                        'total_attempts' => count($assessmentAttempts),
                        'attempts' => $assessmentAttempts
                    ],

                    'application_history' => $statusHistory,

                    'candidate_ranking' => $ranking
                ]
            ]);

        } catch (Throwable $e) {
            error_log(
                'Candidate evaluation error: ' . $e->getMessage()
            );

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to retrieve candidate evaluation.'
            ]);
        }
    }
}
