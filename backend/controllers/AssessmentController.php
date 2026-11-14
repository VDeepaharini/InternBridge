
<?php

class AssessmentController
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
        echo json_encode($data);
    }

    private function input(): array
    {
        $data = json_decode(file_get_contents('php://input'), true);
        return is_array($data) ? $data : [];
    }

    // ========================================
    // COMPANY AUTHENTICATION
    // ========================================

    private function requireCompany(): ?int
    {
        if (
            empty($_SESSION['user_id']) ||
            ($_SESSION['role'] ?? '') !== 'COMPANY_ADMIN'
        ) {
            $this->respond(403, [
                'success' => false,
                'message' => 'Company account access required.'
            ]);
            return null;
        }

        $stmt = $this->db->prepare(
            'SELECT company_id
             FROM companies
             WHERE owner_user_id = ?
             LIMIT 1'
        );

        $stmt->execute([$_SESSION['user_id']]);
        $companyId = $stmt->fetchColumn();

        if (!$companyId) {
            $this->respond(404, [
                'success' => false,
                'message' => 'Company profile not found.'
            ]);
            return null;
        }

        return (int) $companyId;
    }

    private function requireStudent(): ?int
    {
        if (
            empty($_SESSION['user_id']) ||
            ($_SESSION['role'] ?? '') !== 'STUDENT'
        ) {
            $this->respond(403, [
                'success' => false,
                'message' => 'Student account access required.'
            ]);
            return null;
        }

        $stmt = $this->db->prepare(
            'SELECT student_id
             FROM student_profiles
             WHERE user_id = ?
             LIMIT 1'
        );

        $stmt->execute([$_SESSION['user_id']]);
        $studentId = $stmt->fetchColumn();

        if (!$studentId) {
            $this->respond(404, [
                'success' => false,
                'message' => 'Student profile not found.'
            ]);
            return null;
        }

        return (int) $studentId;
    }

    private function findOwnedAssessment(
        int $assessmentId,
        int $companyId
    ): ?array {
        $stmt = $this->db->prepare(
            'SELECT ia.*
             FROM internship_assessments ia
             INNER JOIN internships i
                ON i.internship_id = ia.internship_id
             WHERE ia.assessment_id = ?
               AND i.company_id = ?
             LIMIT 1'
        );

        $stmt->execute([$assessmentId, $companyId]);
        $assessment = $stmt->fetch(PDO::FETCH_ASSOC);

        return $assessment ?: null;
    }

    // ========================================
    // COMPANY: CREATE ASSESSMENT
    // POST /api/company/assessments
    // ========================================

    public function createAssessment(): void
    {
        $companyId = $this->requireCompany();

        if ($companyId === null) {
            return;
        }

        $data = $this->input();

        $internshipId = filter_var(
            $data['internship_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $title = trim($data['title'] ?? '');
        $description = trim($data['description'] ?? '');

        $duration = filter_var(
            $data['duration_minutes'] ?? null,
            FILTER_VALIDATE_INT
        );

        $passingMarks = isset($data['passing_marks'])
            && $data['passing_marks'] !== ''
            ? filter_var($data['passing_marks'], FILTER_VALIDATE_FLOAT)
            : null;

        if (!$internshipId || $internshipId < 1) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Valid internship_id is required.'
            ]);
            return;
        }

        if ($title === '' || mb_strlen($title) > 200) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Assessment title is required and must not exceed 200 characters.'
            ]);
            return;
        }

        if ($duration === false || $duration < 1 || $duration > 600) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Duration must be between 1 and 600 minutes.'
            ]);
            return;
        }

        if (
            $passingMarks !== null &&
            ($passingMarks === false || $passingMarks < 0)
        ) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Passing marks must be a non-negative number.'
            ]);
            return;
        }

        try {
            $internshipStmt = $this->db->prepare(
                'SELECT internship_id
                 FROM internships
                 WHERE internship_id = ?
                   AND company_id = ?
                 LIMIT 1'
            );

            $internshipStmt->execute([
                $internshipId,
                $companyId
            ]);

            if (!$internshipStmt->fetchColumn()) {
                $this->respond(404, [
                    'success' => false,
                    'message' => 'Internship not found in your company account.'
                ]);
                return;
            }

            $stmt = $this->db->prepare(
                "INSERT INTO internship_assessments
                    (
                        internship_id,
                        title,
                        description,
                        duration_minutes,
                        total_marks,
                        passing_marks,
                        status
                    )
                 VALUES (?, ?, ?, ?, 0, ?, 'DRAFT')"
            );

            $stmt->execute([
                $internshipId,
                $title,
                $description !== '' ? $description : null,
                $duration,
                $passingMarks
            ]);

            $assessmentId = (int) $this->db->lastInsertId();

            $this->respond(201, [
                'success' => true,
                'message' => 'Assessment draft created successfully.',
                'data' => [
                    'assessment_id' => $assessmentId,
                    'internship_id' => (int) $internshipId,
                    'title' => $title,
                    'duration_minutes' => $duration,
                    'total_marks' => 0,
                    'passing_marks' => $passingMarks,
                    'status' => 'DRAFT'
                ]
            ]);

        } catch (Throwable $e) {
            error_log('Create assessment error: ' . $e->getMessage());

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to create assessment.'
            ]);
        }
    }

    // ========================================
    // COMPANY: LIST ASSESSMENTS
    // GET /api/company/assessments
    // ========================================

    public function getCompanyAssessments(): void
    {
        $companyId = $this->requireCompany();

        if ($companyId === null) {
            return;
        }

        try {
            $stmt = $this->db->prepare(
                'SELECT
                    ia.*,
                    i.title AS internship_title,
                    (
                        SELECT COUNT(*)
                        FROM assessment_questions q
                        WHERE q.assessment_id = ia.assessment_id
                    ) AS question_count
                 FROM internship_assessments ia
                 INNER JOIN internships i
                    ON i.internship_id = ia.internship_id
                 WHERE i.company_id = ?
                 ORDER BY ia.created_at DESC'
            );

            $stmt->execute([$companyId]);

            $assessments = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $this->respond(200, [
                'success' => true,
                'message' => 'Company assessments retrieved successfully.',
                'data' => [
                    'total' => count($assessments),
                    'assessments' => $assessments
                ]
            ]);

        } catch (Throwable $e) {
            error_log('Get assessments error: ' . $e->getMessage());

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to retrieve assessments.'
            ]);
        }
    }

    // ========================================
    // COMPANY: ADD QUESTION
    // POST /api/company/assessments/questions?id=1
    //
    // MCQ options:
    // [
    //   {"option_text":"A","is_correct":false},
    //   {"option_text":"B","is_correct":true}
    // ]
    // ========================================

    public function addQuestion(): void
    {
        $companyId = $this->requireCompany();

        if ($companyId === null) {
            return;
        }

        $assessmentId = filter_input(
            INPUT_GET,
            'id',
            FILTER_VALIDATE_INT
        );

        if (!$assessmentId || $assessmentId < 1) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Valid assessment ID is required.'
            ]);
            return;
        }

        $assessment = $this->findOwnedAssessment(
            $assessmentId,
            $companyId
        );

        if (!$assessment) {
            $this->respond(404, [
                'success' => false,
                'message' => 'Assessment not found.'
            ]);
            return;
        }

        if ($assessment['status'] !== 'DRAFT') {
            $this->respond(409, [
                'success' => false,
                'message' => 'Questions can only be added to draft assessments.'
            ]);
            return;
        }

        $data = $this->input();

        $questionText = trim($data['question_text'] ?? '');
        $questionType = strtoupper(
            trim($data['question_type'] ?? 'MCQ')
        );

        $marks = filter_var(
            $data['marks'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        $questionOrder = isset($data['question_order'])
            ? filter_var(
                $data['question_order'],
                FILTER_VALIDATE_INT
            )
            : 1;

        $options = $data['options'] ?? [];

        if ($questionText === '') {
            $this->respond(422, [
                'success' => false,
                'message' => 'Question text is required.'
            ]);
            return;
        }

        if (!in_array(
            $questionType,
            ['MCQ', 'TEXT', 'CODING'],
            true
        )) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Question type must be MCQ, TEXT or CODING.'
            ]);
            return;
        }

        if ($marks === false || $marks <= 0) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Question marks must be greater than zero.'
            ]);
            return;
        }

        if ($questionOrder === false || $questionOrder < 1) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Question order must be a positive integer.'
            ]);
            return;
        }

        if ($questionType === 'MCQ') {
            if (
                !is_array($options) ||
                count($options) < 2 ||
                count($options) > 6
            ) {
                $this->respond(422, [
                    'success' => false,
                    'message' => 'MCQ questions require between 2 and 6 options.'
                ]);
                return;
            }

            $correctCount = 0;

            foreach ($options as $option) {
                if (
                    !is_array($option) ||
                    trim($option['option_text'] ?? '') === ''
                ) {
                    $this->respond(422, [
                        'success' => false,
                        'message' => 'Every MCQ option must have option_text.'
                    ]);
                    return;
                }

                if (
                    filter_var(
                        $option['is_correct'] ?? false,
                        FILTER_VALIDATE_BOOLEAN
                    )
                ) {
                    $correctCount++;
                }
            }

            if ($correctCount !== 1) {
                $this->respond(422, [
                    'success' => false,
                    'message' => 'Exactly one MCQ option must be correct.'
                ]);
                return;
            }
        } elseif (!empty($options)) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Options are only supported for MCQ questions.'
            ]);
            return;
        }

        try {
            $this->db->beginTransaction();

            $questionStmt = $this->db->prepare(
                'INSERT INTO assessment_questions
                    (
                        assessment_id,
                        question_text,
                        question_type,
                        marks,
                        question_order
                    )
                 VALUES (?, ?, ?, ?, ?)'
            );

            $questionStmt->execute([
                $assessmentId,
                $questionText,
                $questionType,
                $marks,
                $questionOrder
            ]);

            $questionId = (int) $this->db->lastInsertId();

            if ($questionType === 'MCQ') {
                $optionStmt = $this->db->prepare(
                    'INSERT INTO assessment_options
                        (question_id, option_text, is_correct)
                     VALUES (?, ?, ?)'
                );

                foreach ($options as $option) {
                    $isCorrect = filter_var(
                        $option['is_correct'] ?? false,
                        FILTER_VALIDATE_BOOLEAN
                    ) ? 1 : 0;

                    $optionStmt->execute([
                        $questionId,
                        trim($option['option_text']),
                        $isCorrect
                    ]);
                }
            }

            // Recalculate total marks from all questions.
            $totalStmt = $this->db->prepare(
                'SELECT COALESCE(SUM(marks), 0)
                 FROM assessment_questions
                 WHERE assessment_id = ?'
            );

            $totalStmt->execute([$assessmentId]);
            $totalMarks = (float) $totalStmt->fetchColumn();

            $updateTotal = $this->db->prepare(
                'UPDATE internship_assessments
                 SET total_marks = ?
                 WHERE assessment_id = ?'
            );

            $updateTotal->execute([
                $totalMarks,
                $assessmentId
            ]);

            $this->db->commit();

            $this->respond(201, [
                'success' => true,
                'message' => 'Assessment question added successfully.',
                'data' => [
                    'question_id' => $questionId,
                    'assessment_id' => (int) $assessmentId,
                    'question_type' => $questionType,
                    'marks' => (float) $marks,
                    'total_marks' => $totalMarks
                ]
            ]);

        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log('Add assessment question error: ' . $e->getMessage());

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to add assessment question.'
            ]);
        }
    }

    // ========================================
    // COMPANY: VIEW QUESTIONS
    // GET /api/company/assessments/questions?id=1
    // ========================================

    public function getCompanyQuestions(): void
    {
        $companyId = $this->requireCompany();

        if ($companyId === null) {
            return;
        }

        $assessmentId = filter_input(
            INPUT_GET,
            'id',
            FILTER_VALIDATE_INT
        );

        if (!$assessmentId || $assessmentId < 1) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Valid assessment ID is required.'
            ]);
            return;
        }

        if (!$this->findOwnedAssessment($assessmentId, $companyId)) {
            $this->respond(404, [
                'success' => false,
                'message' => 'Assessment not found.'
            ]);
            return;
        }

        $stmt = $this->db->prepare(
            'SELECT
                question_id,
                assessment_id,
                question_text,
                question_type,
                marks,
                question_order
             FROM assessment_questions
             WHERE assessment_id = ?
             ORDER BY question_order, question_id'
        );

        $stmt->execute([$assessmentId]);
        $questions = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($questions as &$question) {
            $optionStmt = $this->db->prepare(
                'SELECT option_id, option_text, is_correct
                 FROM assessment_options
                 WHERE question_id = ?
                 ORDER BY option_id'
            );

            $optionStmt->execute([$question['question_id']]);
            $question['options'] = $optionStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        unset($question);

        $this->respond(200, [
            'success' => true,
            'message' => 'Assessment questions retrieved successfully.',
            'data' => [
                'questions' => $questions
            ]
        ]);
    }

    // ========================================
    // COMPANY: DELETE QUESTION
    // DELETE /api/company/assessments/questions?id=1
    // ========================================

    public function deleteQuestion(): void
    {
        $companyId = $this->requireCompany();

        if ($companyId === null) {
            return;
        }

        $questionId = filter_input(
            INPUT_GET,
            'id',
            FILTER_VALIDATE_INT
        );

        if (!$questionId || $questionId < 1) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Valid question ID is required.'
            ]);
            return;
        }

        $stmt = $this->db->prepare(
            'SELECT q.assessment_id
             FROM assessment_questions q
             INNER JOIN internship_assessments ia
                ON ia.assessment_id = q.assessment_id
             INNER JOIN internships i
                ON i.internship_id = ia.internship_id
             WHERE q.question_id = ?
               AND i.company_id = ?
             LIMIT 1'
        );

        $stmt->execute([$questionId, $companyId]);
        $assessmentId = $stmt->fetchColumn();

        if (!$assessmentId) {
            $this->respond(404, [
                'success' => false,
                'message' => 'Question not found.'
            ]);
            return;
        }

        $assessment = $this->findOwnedAssessment(
            (int) $assessmentId,
            $companyId
        );

        if ($assessment['status'] !== 'DRAFT') {
            $this->respond(409, [
                'success' => false,
                'message' => 'Questions can only be deleted from draft assessments.'
            ]);
            return;
        }

        try {
            $this->db->beginTransaction();

            $deleteOptions = $this->db->prepare(
                'DELETE FROM assessment_options
                 WHERE question_id = ?'
            );
            $deleteOptions->execute([$questionId]);

            $deleteQuestion = $this->db->prepare(
                'DELETE FROM assessment_questions
                 WHERE question_id = ?'
            );
            $deleteQuestion->execute([$questionId]);

            $totalStmt = $this->db->prepare(
                'SELECT COALESCE(SUM(marks), 0)
                 FROM assessment_questions
                 WHERE assessment_id = ?'
            );
            $totalStmt->execute([$assessmentId]);

            $totalMarks = (float) $totalStmt->fetchColumn();

            $updateTotal = $this->db->prepare(
                'UPDATE internship_assessments
                 SET total_marks = ?
                 WHERE assessment_id = ?'
            );
            $updateTotal->execute([
                $totalMarks,
                $assessmentId
            ]);

            $this->db->commit();

            $this->respond(200, [
                'success' => true,
                'message' => 'Question deleted successfully.',
                'data' => [
                    'assessment_id' => (int) $assessmentId,
                    'total_marks' => $totalMarks
                ]
            ]);

        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log('Delete question error: ' . $e->getMessage());

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to delete question.'
            ]);
        }
    }

    // ========================================
    // COMPANY: PUBLISH ASSESSMENT
    // PUT /api/company/assessments/publish?id=1
    // ========================================

    public function publishAssessment(): void
    {
        $companyId = $this->requireCompany();

        if ($companyId === null) {
            return;
        }

        $assessmentId = filter_input(
            INPUT_GET,
            'id',
            FILTER_VALIDATE_INT
        );

        if (!$assessmentId || $assessmentId < 1) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Valid assessment ID is required.'
            ]);
            return;
        }

        $assessment = $this->findOwnedAssessment(
            $assessmentId,
            $companyId
        );

        if (!$assessment) {
            $this->respond(404, [
                'success' => false,
                'message' => 'Assessment not found.'
            ]);
            return;
        }

        if ($assessment['status'] !== 'DRAFT') {
            $this->respond(409, [
                'success' => false,
                'message' => 'Only draft assessments can be published.'
            ]);
            return;
        }

        $companyStmt = $this->db->prepare(
            'SELECT verification_status
             FROM companies
             WHERE company_id = ?'
        );
        $companyStmt->execute([$companyId]);

        if ($companyStmt->fetchColumn() !== 'APPROVED') {
            $this->respond(403, [
                'success' => false,
                'message' => 'Your company must be approved before publishing assessments.'
            ]);
            return;
        }

        $internshipStmt = $this->db->prepare(
            'SELECT status
             FROM internships
             WHERE internship_id = ?'
        );
        $internshipStmt->execute([$assessment['internship_id']]);

        if ($internshipStmt->fetchColumn() !== 'PUBLISHED') {
            $this->respond(409, [
                'success' => false,
                'message' => 'The internship must be published before its assessment.'
            ]);
            return;
        }

        $questionStmt = $this->db->prepare(
            'SELECT COUNT(*)
             FROM assessment_questions
             WHERE assessment_id = ?'
        );
        $questionStmt->execute([$assessmentId]);

        if ((int) $questionStmt->fetchColumn() < 1) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Add at least one question before publishing.'
            ]);
            return;
        }

        // MCQ is auto-graded and TEXT is manually evaluated by the company.
        // CODING remains disabled until a secure code-execution service exists.
        $unsupportedStmt = $this->db->prepare(
            "SELECT COUNT(*)
             FROM assessment_questions
             WHERE assessment_id = ?
               AND question_type = 'CODING'"
        );
        $unsupportedStmt->execute([$assessmentId]);

        if ((int) $unsupportedStmt->fetchColumn() > 0) {
            $this->respond(422, [
                'success' => false,
                'message' => 'CODING questions are not supported yet. MCQ and TEXT questions are allowed.'
            ]);
            return;
        }

        $totalStmt = $this->db->prepare(
            'SELECT COALESCE(SUM(marks), 0)
             FROM assessment_questions
             WHERE assessment_id = ?'
        );
        $totalStmt->execute([$assessmentId]);

        $totalMarks = (float) $totalStmt->fetchColumn();

        if ($totalMarks <= 0) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Assessment must have positive total marks.'
            ]);
            return;
        }

        if (
            $assessment['passing_marks'] !== null &&
            (float) $assessment['passing_marks'] > $totalMarks
        ) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Passing marks cannot exceed total marks.'
            ]);
            return;
        }

        $update = $this->db->prepare(
            "UPDATE internship_assessments
             SET total_marks = ?, status = 'PUBLISHED'
             WHERE assessment_id = ?
               AND status = 'DRAFT'"
        );

        $update->execute([
            $totalMarks,
            $assessmentId
        ]);

        $this->respond(200, [
            'success' => true,
            'message' => 'Assessment published successfully.',
            'data' => [
                'assessment_id' => (int) $assessmentId,
                'total_marks' => $totalMarks,
                'status' => 'PUBLISHED'
            ]
        ]);
    }


    // ========================================
    // STUDENT: LIST AVAILABLE ASSESSMENTS
    // GET /api/student/assessments
    // ========================================

    public function getStudentAssessments(): void
    {
        $studentId = $this->requireStudent();

        if ($studentId === null) {
            return;
        }

        try {
            $stmt = $this->db->prepare(
                "SELECT
                    ia.assessment_id,
                    ia.internship_id,
                    ia.title,
                    ia.description,
                    ia.duration_minutes,
                    ia.total_marks,
                    ia.passing_marks,
                    i.title AS internship_title,
                    a.application_id,
                    a.application_status,
                    at.attempt_id,
                    at.attempt_status,
                    at.score
                 FROM applications a
                 INNER JOIN internships i
                    ON i.internship_id = a.internship_id
                 INNER JOIN internship_assessments ia
                    ON ia.internship_id = i.internship_id
                 LEFT JOIN assessment_attempts at
                    ON at.assessment_id = ia.assessment_id
                    AND at.application_id = a.application_id
                 WHERE a.student_id = ?
                   AND a.application_status = 'SHORTLISTED'
                   AND ia.status = 'PUBLISHED'
                 ORDER BY ia.created_at DESC"
            );

            $stmt->execute([$studentId]);
            $assessments = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $this->respond(200, [
                'success' => true,
                'message' => 'Available assessments retrieved.',
                'data' => [
                    'total' => count($assessments),
                    'assessments' => $assessments
                ]
            ]);

        } catch (Throwable $e) {
            error_log('Student assessment list error: ' . $e->getMessage());

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to retrieve assessments.'
            ]);
        }
    }


    // ========================================
    // STUDENT: START ASSESSMENT
    // POST /api/student/assessments/start?id=1
    // ========================================

    public function startStudentAttempt(): void
    {
        $studentId = $this->requireStudent();

        if ($studentId === null) {
            return;
        }

        $assessmentId = filter_input(
            INPUT_GET,
            'id',
            FILTER_VALIDATE_INT
        );

        if (!$assessmentId || $assessmentId < 1) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Valid assessment ID is required.'
            ]);
            return;
        }

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                "SELECT
                    ia.assessment_id,
                    ia.internship_id,
                    ia.duration_minutes,
                    a.application_id
                 FROM internship_assessments ia
                 INNER JOIN applications a
                    ON a.internship_id = ia.internship_id
                 WHERE ia.assessment_id = ?
                   AND ia.status = 'PUBLISHED'
                   AND a.student_id = ?
                   AND a.application_status = 'SHORTLISTED'
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->execute([$assessmentId, $studentId]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$record) {
                $this->db->rollBack();

                $this->respond(404, [
                    'success' => false,
                    'message' => 'Published assessment not found for your shortlisted application.'
                ]);
                return;
            }

            $applicationId = (int) $record['application_id'];

            $existingStmt = $this->db->prepare(
                'SELECT attempt_id, attempt_status
                 FROM assessment_attempts
                 WHERE assessment_id = ?
                   AND application_id = ?
                 LIMIT 1'
            );

            $existingStmt->execute([
                $assessmentId,
                $applicationId
            ]);

            $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                $this->db->rollBack();

                $this->respond(409, [
                    'success' => false,
                    'message' => 'An attempt already exists. Retaking this assessment is not allowed.',
                    'data' => [
                        'attempt_id' => (int) $existing['attempt_id'],
                        'attempt_status' => $existing['attempt_status']
                    ]
                ]);
                return;
            }

            $insert = $this->db->prepare(
                "INSERT INTO assessment_attempts
                    (assessment_id, application_id, started_at, attempt_status)
                 VALUES (?, ?, NOW(), 'STARTED')"
            );

            $insert->execute([
                $assessmentId,
                $applicationId
            ]);

            $attemptId = (int) $this->db->lastInsertId();

            $timeStmt = $this->db->prepare(
                'SELECT
                    started_at,
                    DATE_ADD(started_at, INTERVAL ? MINUTE) AS expires_at
                 FROM assessment_attempts
                 WHERE attempt_id = ?'
            );

            $timeStmt->execute([
                $record['duration_minutes'],
                $attemptId
            ]);

            $time = $timeStmt->fetch(PDO::FETCH_ASSOC);

            $this->db->commit();

            $this->respond(201, [
                'success' => true,
                'message' => 'Assessment attempt started successfully.',
                'data' => [
                    'attempt_id' => $attemptId,
                    'assessment_id' => (int) $assessmentId,
                    'duration_minutes' => (int) $record['duration_minutes'],
                    'started_at' => $time['started_at'],
                    'expires_at' => $time['expires_at'],
                    'attempt_status' => 'STARTED'
                ]
            ]);

        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log('Start assessment attempt error: ' . $e->getMessage());

            if ($e->getCode() === '23000') {
                $this->respond(409, [
                    'success' => false,
                    'message' => 'An attempt already exists for this assessment.'
                ]);
                return;
            }

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to start assessment.'
            ]);

        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log('Start assessment error: ' . $e->getMessage());

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to start assessment.'
            ]);
        }
    }


    // ========================================
    // STUDENT: GET ATTEMPT QUESTIONS
    // GET /api/student/assessments/attempt?id=1
    // ========================================

    public function getStudentAttempt(): void
    {
        $studentId = $this->requireStudent();

        if ($studentId === null) {
            return;
        }

        $attemptId = filter_input(
            INPUT_GET,
            'id',
            FILTER_VALIDATE_INT
        );

        if (!$attemptId || $attemptId < 1) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Valid attempt ID is required.'
            ]);
            return;
        }

        try {
            $stmt = $this->db->prepare(
                "SELECT
                    at.attempt_id,
                    at.assessment_id,
                    at.attempt_status,
                    ia.title,
                    ia.duration_minutes,
                    TIMESTAMPDIFF(
                        SECOND,
                        at.started_at,
                        NOW()
                    ) AS elapsed_seconds,
                    GREATEST(
                        0,
                        ia.duration_minutes * 60 -
                        TIMESTAMPDIFF(SECOND, at.started_at, NOW())
                    ) AS remaining_seconds
                 FROM assessment_attempts at
                 INNER JOIN applications a
                    ON a.application_id = at.application_id
                 INNER JOIN student_profiles sp
                    ON sp.student_id = a.student_id
                 INNER JOIN internship_assessments ia
                    ON ia.assessment_id = at.assessment_id
                 WHERE at.attempt_id = ?
                   AND sp.student_id = ?
                 LIMIT 1"
            );

            $stmt->execute([$attemptId, $studentId]);
            $attempt = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$attempt) {
                $this->respond(404, [
                    'success' => false,
                    'message' => 'Assessment attempt not found.'
                ]);
                return;
            }

            if ($attempt['attempt_status'] !== 'STARTED') {
                $this->respond(409, [
                    'success' => false,
                    'message' => 'This assessment attempt is no longer active.',
                    'data' => [
                        'attempt_status' => $attempt['attempt_status']
                    ]
                ]);
                return;
            }

            if ((int) $attempt['remaining_seconds'] <= 0) {
                $expire = $this->db->prepare(
                    "UPDATE assessment_attempts
                     SET attempt_status = 'EXPIRED',
                         submitted_at = NOW()
                     WHERE attempt_id = ?
                       AND attempt_status = 'STARTED'"
                );

                $expire->execute([$attemptId]);

                $this->respond(410, [
                    'success' => false,
                    'message' => 'Assessment time has expired.'
                ]);
                return;
            }

            $questionStmt = $this->db->prepare(
                'SELECT
                    question_id,
                    question_text,
                    question_type,
                    marks,
                    question_order
                 FROM assessment_questions
                 WHERE assessment_id = ?
                 ORDER BY question_order, question_id'
            );

            $questionStmt->execute([$attempt['assessment_id']]);
            $questions = $questionStmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($questions as &$question) {
                $optionStmt = $this->db->prepare(
                    'SELECT option_id, option_text
                     FROM assessment_options
                     WHERE question_id = ?
                     ORDER BY option_id'
                );

                $optionStmt->execute([$question['question_id']]);

                // Never return is_correct to the student.
                $question['options'] = $optionStmt->fetchAll(PDO::FETCH_ASSOC);
            }

            unset($question);

            $this->respond(200, [
                'success' => true,
                'message' => 'Assessment questions retrieved.',
                'data' => [
                    'attempt_id' => (int) $attemptId,
                    'title' => $attempt['title'],
                    'duration_minutes' => (int) $attempt['duration_minutes'],
                    'remaining_seconds' => (int) $attempt['remaining_seconds'],
                    'questions' => $questions
                ]
            ]);

        } catch (Throwable $e) {
            error_log('Get student attempt error: ' . $e->getMessage());

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to retrieve assessment questions.'
            ]);
        }
    }


    // ========================================
    // STUDENT: SUBMIT MCQ ANSWERS
    // POST /api/student/assessments/submit?id=1
    //
    // Body:
    // {
    //   "answers": [
    //     {"question_id": 1, "selected_option_id": 2}
    //   ]
    // }
    // ========================================

    public function submitStudentAttempt(): void
    {
        $studentId = $this->requireStudent();
        if ($studentId === null) {
            return;
        }

        $attemptId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if (!$attemptId || $attemptId < 1) {
            $this->respond(422, ['success' => false, 'message' => 'Valid attempt ID is required.']);
            return;
        }

        $data = $this->input();
        $answers = $data['answers'] ?? [];
        if (!is_array($answers)) {
            $this->respond(422, ['success' => false, 'message' => 'Answers must be provided as an array.']);
            return;
        }

        try {
            $this->db->beginTransaction();

            $attemptStmt = $this->db->prepare(
                "SELECT at.attempt_id, at.assessment_id, at.attempt_status,
                        TIMESTAMPDIFF(SECOND, at.started_at, NOW()) AS elapsed_seconds,
                        ia.duration_minutes
                 FROM assessment_attempts at
                 INNER JOIN applications a ON a.application_id = at.application_id
                 INNER JOIN internship_assessments ia ON ia.assessment_id = at.assessment_id
                 WHERE at.attempt_id = ? AND a.student_id = ?
                 FOR UPDATE"
            );
            $attemptStmt->execute([$attemptId, $studentId]);
            $attempt = $attemptStmt->fetch(PDO::FETCH_ASSOC);

            if (!$attempt) {
                $this->db->rollBack();
                $this->respond(404, ['success' => false, 'message' => 'Assessment attempt not found.']);
                return;
            }
            if ($attempt['attempt_status'] !== 'STARTED') {
                $this->db->rollBack();
                $this->respond(409, ['success' => false, 'message' => 'This attempt has already been submitted or closed.']);
                return;
            }
            if ((int)$attempt['elapsed_seconds'] >= ((int)$attempt['duration_minutes'] * 60)) {
                $expire = $this->db->prepare(
                    "UPDATE assessment_attempts SET attempt_status = 'EXPIRED', submitted_at = NOW() WHERE attempt_id = ?"
                );
                $expire->execute([$attemptId]);
                $this->db->commit();
                $this->respond(410, ['success' => false, 'message' => 'Assessment time expired. Submission is not accepted.']);
                return;
            }

            $questionStmt = $this->db->prepare(
                'SELECT question_id, question_type, marks
                 FROM assessment_questions WHERE assessment_id = ? ORDER BY question_order, question_id'
            );
            $questionStmt->execute([$attempt['assessment_id']]);
            $questions = $questionStmt->fetchAll(PDO::FETCH_ASSOC);
            if (!$questions) {
                throw new InvalidArgumentException('This assessment has no questions.');
            }

            $questionMap = [];
            foreach ($questions as $question) {
                $questionMap[(int)$question['question_id']] = $question;
            }

            $submitted = [];
            foreach ($answers as $answer) {
                if (!is_array($answer)) {
                    throw new InvalidArgumentException('Invalid answer format.');
                }
                $questionId = filter_var($answer['question_id'] ?? null, FILTER_VALIDATE_INT);
                if (!$questionId || !isset($questionMap[$questionId])) {
                    throw new InvalidArgumentException('An answer contains an invalid question ID.');
                }
                if (array_key_exists($questionId, $submitted)) {
                    throw new InvalidArgumentException('Duplicate answer submitted for a question.');
                }
                $submitted[$questionId] = $answer;
            }

            $optionCheck = $this->db->prepare(
                'SELECT is_correct FROM assessment_options WHERE option_id = ? AND question_id = ? LIMIT 1'
            );
            $insertAnswer = $this->db->prepare(
                'INSERT INTO assessment_answers
                    (attempt_id, question_id, selected_option_id, answer_text, marks_awarded, evaluated)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );

            $partialScore = 0.0;
            $pendingManual = 0;

            foreach ($questions as $question) {
                $questionId = (int)$question['question_id'];
                $type = $question['question_type'];
                $answer = $submitted[$questionId] ?? [];
                $selectedOptionId = null;
                $answerText = null;
                $marksAwarded = 0.0;
                $evaluated = 1;

                if ($type === 'CODING') {
                    throw new InvalidArgumentException('CODING questions are not supported yet.');
                } elseif ($type === 'MCQ') {
                    if (isset($answer['answer_text']) && trim((string)$answer['answer_text']) !== '') {
                        throw new InvalidArgumentException('Text answers cannot be submitted for MCQ questions.');
                    }
                    if (isset($answer['selected_option_id']) && $answer['selected_option_id'] !== '') {
                        $optionId = filter_var($answer['selected_option_id'], FILTER_VALIDATE_INT);
                        if (!$optionId || $optionId < 1) {
                            throw new InvalidArgumentException('A valid selected_option_id is required for MCQ answers.');
                        }
                        $optionCheck->execute([$optionId, $questionId]);
                        $isCorrect = $optionCheck->fetchColumn();
                        if ($isCorrect === false) {
                            throw new InvalidArgumentException('Selected option does not belong to its question.');
                        }
                        $selectedOptionId = $optionId;
                        if ((int)$isCorrect === 1) {
                            $marksAwarded = (float)$question['marks'];
                        }
                    }
                } elseif ($type === 'TEXT') {
                    if (isset($answer['selected_option_id']) && $answer['selected_option_id'] !== '' && $answer['selected_option_id'] !== null) {
                        throw new InvalidArgumentException('TEXT questions do not accept selected_option_id.');
                    }
                    $answerText = trim((string)($answer['answer_text'] ?? ''));
                    if (mb_strlen($answerText) > 10000) {
                        throw new InvalidArgumentException('Text answers must not exceed 10000 characters.');
                    }
                    if ($answerText !== '') {
                        $evaluated = 0;
                        $pendingManual++;
                    } else {
                        $answerText = null;
                    }
                } else {
                    throw new InvalidArgumentException('Unsupported question type.');
                }

                $insertAnswer->execute([
                    $attemptId,
                    $questionId,
                    $selectedOptionId,
                    $answerText,
                    $marksAwarded,
                    $evaluated
                ]);
                $partialScore += $marksAwarded;
            }

            $attemptStatus = $pendingManual > 0 ? 'SUBMITTED' : 'EVALUATED';
            $updateAttempt = $this->db->prepare(
                'UPDATE assessment_attempts
                 SET score = ?, submitted_at = NOW(), attempt_status = ?
                 WHERE attempt_id = ?'
            );
            $updateAttempt->execute([$partialScore, $attemptStatus, $attemptId]);

            $this->db->commit();

            $resultStmt = $this->db->prepare(
                'SELECT ia.total_marks, ia.passing_marks
                 FROM assessment_attempts at
                 INNER JOIN internship_assessments ia ON ia.assessment_id = at.assessment_id
                 WHERE at.attempt_id = ?'
            );
            $resultStmt->execute([$attemptId]);
            $assessmentResult = $resultStmt->fetch(PDO::FETCH_ASSOC);
            $finalResult = 'PENDING';
            if ($attemptStatus === 'EVALUATED') {
                $finalResult = $assessmentResult['passing_marks'] !== null
                    && $partialScore >= (float)$assessmentResult['passing_marks'] ? 'PASS' : 'FAIL';
            }

            $this->respond(200, [
                'success' => true,
                'message' => $pendingManual > 0
                    ? 'Assessment submitted. Written answers are waiting for company evaluation.'
                    : 'Assessment submitted and evaluated successfully.',
                'data' => [
                    'attempt_id' => (int)$attemptId,
                    'score' => $partialScore,
                    'total_marks' => (float)$assessmentResult['total_marks'],
                    'passing_marks' => $assessmentResult['passing_marks'] !== null ? (float)$assessmentResult['passing_marks'] : null,
                    'pending_manual_evaluations' => $pendingManual,
                    'result' => $finalResult,
                    'attempt_status' => $attemptStatus
                ]
            ]);
        } catch (InvalidArgumentException $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            $this->respond(422, ['success' => false, 'message' => $e->getMessage()]);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Submit assessment error: ' . $e->getMessage());
            $this->respond(500, ['success' => false, 'message' => 'Unable to submit assessment.']);
        }
    }


    // ========================================
    // STUDENT: VIEW OWN RESULTS
    // GET /api/student/assessments/results
    // ========================================

    public function getStudentAssessmentResults(): void
    {
        $studentId = $this->requireStudent();
        if ($studentId === null) return;

        try {
            $stmt = $this->db->prepare(
                'SELECT at.attempt_id, at.assessment_id,
                        ia.title AS assessment_title, i.title AS internship_title,
                        at.score, ia.total_marks, ia.passing_marks,
                        at.attempt_status, at.started_at, at.submitted_at,
                        (SELECT COUNT(*) FROM assessment_answers aa
                         WHERE aa.attempt_id = at.attempt_id AND aa.evaluated = 0) AS pending_answers
                 FROM assessment_attempts at
                 INNER JOIN applications a ON a.application_id = at.application_id
                 INNER JOIN internship_assessments ia ON ia.assessment_id = at.assessment_id
                 INNER JOIN internships i ON i.internship_id = ia.internship_id
                 WHERE a.student_id = ?
                 ORDER BY at.started_at DESC'
            );
            $stmt->execute([$studentId]);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($results as &$result) {
                $result['result'] = $result['attempt_status'] !== 'EVALUATED'
                    ? 'PENDING'
                    : ($result['passing_marks'] !== null && (float)$result['score'] >= (float)$result['passing_marks'] ? 'PASS' : 'FAIL');
                $result['pending_answers'] = (int)$result['pending_answers'];
            }
            unset($result);

            $this->respond(200, [
                'success' => true,
                'message' => 'Assessment results retrieved.',
                'data' => ['total' => count($results), 'results' => $results]
            ]);
        } catch (Throwable $e) {
            error_log('Student assessment results error: ' . $e->getMessage());
            $this->respond(500, ['success' => false, 'message' => 'Unable to retrieve assessment results.']);
        }
    }


    // ========================================
    // COMPANY: VIEW ASSESSMENT RESULTS
    // GET /api/company/assessments/results?id=1
    // ========================================

    public function getCompanyAssessmentResults(): void
    {
        $companyId = $this->requireCompany();
        if ($companyId === null) return;

        $assessmentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if (!$assessmentId || $assessmentId < 1) {
            $this->respond(422, ['success' => false, 'message' => 'Valid assessment ID is required.']);
            return;
        }

        try {
            $assessment = $this->findOwnedAssessment($assessmentId, $companyId);
            if (!$assessment) {
                $this->respond(404, ['success' => false, 'message' => 'Assessment not found.']);
                return;
            }

            $stmt = $this->db->prepare(
                'SELECT at.attempt_id, at.application_id, at.score, at.attempt_status,
                        at.started_at, at.submitted_at, sp.student_id, u.full_name, u.email,
                        (SELECT COUNT(*) FROM assessment_answers aa
                         WHERE aa.attempt_id = at.attempt_id AND aa.evaluated = 0) AS pending_answers
                 FROM assessment_attempts at
                 INNER JOIN applications a ON a.application_id = at.application_id
                 INNER JOIN student_profiles sp ON sp.student_id = a.student_id
                 INNER JOIN users u ON u.user_id = sp.user_id
                 WHERE at.assessment_id = ?
                 ORDER BY at.started_at DESC'
            );
            $stmt->execute([$assessmentId]);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($results as &$result) {
                $result['result'] = $result['attempt_status'] !== 'EVALUATED'
                    ? 'PENDING'
                    : ($assessment['passing_marks'] !== null && (float)$result['score'] >= (float)$assessment['passing_marks'] ? 'PASS' : 'FAIL');
                $result['pending_answers'] = (int)$result['pending_answers'];
            }
            unset($result);

            $this->respond(200, [
                'success' => true,
                'message' => 'Company assessment results retrieved.',
                'data' => [
                    'assessment_id' => (int)$assessmentId,
                    'assessment_title' => $assessment['title'],
                    'total_marks' => (float)$assessment['total_marks'],
                    'passing_marks' => $assessment['passing_marks'] !== null ? (float)$assessment['passing_marks'] : null,
                    'total_attempts' => count($results),
                    'results' => $results
                ]
            ]);
        } catch (Throwable $e) {
            error_log('Company assessment results error: ' . $e->getMessage());
            $this->respond(500, ['success' => false, 'message' => 'Unable to retrieve company assessment results.']);
        }
    }

    // ========================================
    // COMPANY: VIEW SUBMITTED ANSWERS
    // GET /api/company/assessments/answers?id=ASSESSMENT_ID
    // ========================================
    public function getCompanyAssessmentAnswers(): void
    {
        $companyId = $this->requireCompany();
        if ($companyId === null) return;

        $assessmentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if (!$assessmentId || $assessmentId < 1) {
            $this->respond(422, ['success' => false, 'message' => 'Valid assessment ID is required.']);
            return;
        }

        try {
            if (!$this->findOwnedAssessment($assessmentId, $companyId)) {
                $this->respond(404, ['success' => false, 'message' => 'Assessment not found.']);
                return;
            }

            $stmt = $this->db->prepare(
                'SELECT aa.answer_id, aa.attempt_id, at.application_id,
                        sp.student_id, u.full_name AS student_name, u.email AS student_email,
                        q.question_id, q.question_text, q.question_type, q.marks AS question_marks,
                        aa.answer_text, aa.selected_option_id, ao.option_text AS selected_option_text,
                        aa.marks_awarded, aa.evaluated, at.attempt_status, at.submitted_at
                 FROM assessment_answers aa
                 INNER JOIN assessment_attempts at ON at.attempt_id = aa.attempt_id
                 INNER JOIN applications a ON a.application_id = at.application_id
                 INNER JOIN student_profiles sp ON sp.student_id = a.student_id
                 INNER JOIN users u ON u.user_id = sp.user_id
                 INNER JOIN assessment_questions q ON q.question_id = aa.question_id
                 LEFT JOIN assessment_options ao ON ao.option_id = aa.selected_option_id
                 WHERE at.assessment_id = ?
                 ORDER BY at.submitted_at DESC, sp.student_id, q.question_order, q.question_id'
            );
            $stmt->execute([$assessmentId]);
            $answers = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($answers as &$answer) {
                $answer['question_marks'] = (float)$answer['question_marks'];
                $answer['marks_awarded'] = (float)$answer['marks_awarded'];
                $answer['evaluated'] = (bool)$answer['evaluated'];
            }
            unset($answer);

            $this->respond(200, [
                'success' => true,
                'message' => 'Assessment answers retrieved.',
                'data' => [
                    'assessment_id' => (int)$assessmentId,
                    'total_answers' => count($answers),
                    'pending_manual_evaluations' => count(array_filter($answers, fn($a) => $a['question_type'] === 'TEXT' && !$a['evaluated'])),
                    'answers' => $answers
                ]
            ]);
        } catch (Throwable $e) {
            error_log('Get company assessment answers error: ' . $e->getMessage());
            $this->respond(500, ['success' => false, 'message' => 'Unable to retrieve assessment answers.']);
        }
    }

    // ========================================
    // COMPANY: EVALUATE A TEXT ANSWER
    // PUT /api/company/assessments/evaluate-answer?id=ANSWER_ID
    // Body: {"marks_awarded": 4}
    // ========================================
    public function evaluateTextAnswer(): void
    {
        $companyId = $this->requireCompany();
        if ($companyId === null) return;

        $answerId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if (!$answerId || $answerId < 1) {
            $this->respond(422, ['success' => false, 'message' => 'Valid answer ID is required.']);
            return;
        }

        $data = $this->input();
        $marks = filter_var($data['marks_awarded'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($marks === false || $marks === null || $marks < 0) {
            $this->respond(422, ['success' => false, 'message' => 'marks_awarded must be a non-negative number.']);
            return;
        }

        try {
            $this->db->beginTransaction();
            $lockStmt = $this->db->prepare(
                'SELECT aa.answer_id, aa.attempt_id, aa.evaluated, at.attempt_status,
                        q.question_type, q.marks AS question_marks, ia.assessment_id
                 FROM assessment_answers aa
                 INNER JOIN assessment_attempts at ON at.attempt_id = aa.attempt_id
                 INNER JOIN assessment_questions q ON q.question_id = aa.question_id
                 INNER JOIN internship_assessments ia ON ia.assessment_id = at.assessment_id
                 INNER JOIN internships i ON i.internship_id = ia.internship_id
                 WHERE aa.answer_id = ? AND i.company_id = ?
                 FOR UPDATE'
            );
            $lockStmt->execute([$answerId, $companyId]);
            $answer = $lockStmt->fetch(PDO::FETCH_ASSOC);

            if (!$answer) {
                $this->db->rollBack();
                $this->respond(404, ['success' => false, 'message' => 'Answer not found in your company assessments.']);
                return;
            }
            if ($answer['question_type'] !== 'TEXT') {
                $this->db->rollBack();
                $this->respond(422, ['success' => false, 'message' => 'Only TEXT answers can be manually evaluated.']);
                return;
            }
            if ($answer['attempt_status'] !== 'SUBMITTED') {
                $this->db->rollBack();
                $this->respond(409, ['success' => false, 'message' => 'This attempt is not awaiting manual evaluation.']);
                return;
            }
            if ((int)$answer['evaluated'] === 1) {
                $this->db->rollBack();
                $this->respond(409, ['success' => false, 'message' => 'This answer has already been evaluated.']);
                return;
            }
            if ((float)$marks > (float)$answer['question_marks']) {
                $this->db->rollBack();
                $this->respond(422, ['success' => false, 'message' => 'Awarded marks cannot exceed the question marks.']);
                return;
            }

            $updateAnswer = $this->db->prepare(
                'UPDATE assessment_answers SET marks_awarded = ?, evaluated = 1 WHERE answer_id = ?'
            );
            $updateAnswer->execute([$marks, $answerId]);

            $pendingStmt = $this->db->prepare(
                'SELECT COUNT(*) FROM assessment_answers WHERE attempt_id = ? AND evaluated = 0'
            );
            $pendingStmt->execute([$answer['attempt_id']]);
            $pending = (int)$pendingStmt->fetchColumn();

            $scoreStmt = $this->db->prepare(
                'SELECT COALESCE(SUM(marks_awarded), 0) FROM assessment_answers WHERE attempt_id = ?'
            );
            $scoreStmt->execute([$answer['attempt_id']]);
            $score = (float)$scoreStmt->fetchColumn();

            $newStatus = $pending === 0 ? 'EVALUATED' : 'SUBMITTED';
            $updateAttempt = $this->db->prepare(
                'UPDATE assessment_attempts SET score = ?, attempt_status = ? WHERE attempt_id = ?'
            );
            $updateAttempt->execute([$score, $newStatus, $answer['attempt_id']]);

            $assessmentStmt = $this->db->prepare(
                'SELECT total_marks, passing_marks FROM internship_assessments WHERE assessment_id = ?'
            );
            $assessmentStmt->execute([$answer['assessment_id']]);
            $assessment = $assessmentStmt->fetch(PDO::FETCH_ASSOC);

            $this->db->commit();

            $result = 'PENDING';
            if ($newStatus === 'EVALUATED') {
                $result = $assessment['passing_marks'] !== null && $score >= (float)$assessment['passing_marks'] ? 'PASS' : 'FAIL';
            }

            $this->respond(200, [
                'success' => true,
                'message' => $pending > 0 ? 'Answer evaluated. Other written answers are still pending.' : 'All answers evaluated. Final assessment result is ready.',
                'data' => [
                    'answer_id' => (int)$answerId,
                    'attempt_id' => (int)$answer['attempt_id'],
                    'marks_awarded' => (float)$marks,
                    'pending_manual_evaluations' => $pending,
                    'score' => $score,
                    'total_marks' => (float)$assessment['total_marks'],
                    'passing_marks' => $assessment['passing_marks'] !== null ? (float)$assessment['passing_marks'] : null,
                    'attempt_status' => $newStatus,
                    'result' => $result
                ]
            ]);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Evaluate text answer error: ' . $e->getMessage());
            $this->respond(500, ['success' => false, 'message' => 'Unable to evaluate text answer.']);
        }
    }

}