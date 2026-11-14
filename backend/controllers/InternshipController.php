
<?php

class InternshipController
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
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);

        return is_array($data) ? $data : [];
    }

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
            'SELECT company_id FROM companies WHERE owner_user_id = ? LIMIT 1'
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

    private function requireApprovedCompany(int $companyId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT verification_status FROM companies WHERE company_id = ?'
        );
        $stmt->execute([$companyId]);
        $status = $stmt->fetchColumn();

        if ($status !== 'APPROVED') {
            $this->respond(403, [
                'success' => false,
                'message' => 'Your company must be approved before publishing internships.',
                'verification_status' => $status ?: null
            ]);
            return false;
        }

        return true;
    }

    private function validateOffice(
        int $companyId,
        ?int $officeId
    ): bool {
        if ($officeId === null) {
            return true;
        }

        $stmt = $this->db->prepare(
            'SELECT office_id FROM company_offices
             WHERE office_id = ? AND company_id = ?'
        );
        $stmt->execute([$officeId, $companyId]);

        return (bool) $stmt->fetchColumn();
    }

    private function validateSkills(array $skillIds): bool
    {
        if (count($skillIds) > 50) {
            return false;
        }

        $skillIds = array_values(array_unique(array_map('intval', $skillIds)));

        if (in_array(0, $skillIds, true)) {
            return false;
        }

        if (!$skillIds) {
            return true;
        }

        $placeholders = implode(',', array_fill(0, count($skillIds), '?'));
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM skills WHERE skill_id IN ($placeholders)"
        );
        $stmt->execute($skillIds);

        return (int) $stmt->fetchColumn() === count($skillIds);
    }

    private function saveRequiredSkills(
        int $internshipId,
        array $skills
    ): void {
        $delete = $this->db->prepare(
            'DELETE FROM internship_required_skills WHERE internship_id = ?'
        );
        $delete->execute([$internshipId]);

        $insert = $this->db->prepare(
            'INSERT INTO internship_required_skills
             (internship_id, skill_id, importance)
             VALUES (?, ?, ?)'
        );

        foreach ($skills as $item) {
            if (is_array($item)) {
                $skillId = (int) ($item['skill_id'] ?? 0);
                $importance = strtoupper(
                    trim($item['importance'] ?? 'REQUIRED')
                );
            } else {
                $skillId = (int) $item;
                $importance = 'REQUIRED';
            }

            if (!in_array($importance, ['REQUIRED', 'PREFERRED'], true)) {
                $importance = 'REQUIRED';
            }

            $insert->execute([
                $internshipId,
                $skillId,
                $importance
            ]);
        }
    }

    private function validateInternship(array $data): ?array
    {
        $title = trim($data['title'] ?? '');
        $description = trim($data['description'] ?? '');
        $compensationType = strtoupper(
            trim($data['compensation_type'] ?? '')
        );
        $employmentType = strtoupper(
            trim($data['employment_type'] ?? '')
        );
        $workMode = strtoupper(trim($data['work_mode'] ?? ''));

        if ($title === '' || mb_strlen($title) > 200) {
            return ['error' => 'Title is required and must be at most 200 characters.'];
        }

        if ($description === '') {
            return ['error' => 'Internship description is required.'];
        }

        if (!in_array(
            $compensationType,
            ['PAID', 'UNPAID', 'STIPEND'],
            true
        )) {
            return ['error' => 'Invalid compensation_type.'];
        }

        if (!in_array(
            $employmentType,
            ['FULL_TIME', 'PART_TIME'],
            true
        )) {
            return ['error' => 'Invalid employment_type.'];
        }

        if (!in_array(
            $workMode,
            ['REMOTE', 'HYBRID', 'ON_SITE'],
            true
        )) {
            return ['error' => 'Invalid work_mode.'];
        }

        $vacancies = (int) ($data['vacancies'] ?? 1);
        $durationWeeks = isset($data['duration_weeks'])
            ? (int) $data['duration_weeks']
            : null;

        if ($vacancies < 1 || $vacancies > 10000) {
            return ['error' => 'Vacancies must be between 1 and 10000.'];
        }

        if (
            $durationWeeks !== null &&
            ($durationWeeks < 1 || $durationWeeks > 260)
        ) {
            return ['error' => 'Duration must be between 1 and 260 weeks.'];
        }

        $compensationAmount = null;
        if (isset($data['compensation_amount']) &&
            $data['compensation_amount'] !== '') {
            if (!is_numeric($data['compensation_amount']) ||
                (float) $data['compensation_amount'] < 0) {
                return ['error' => 'Compensation amount must be a non-negative number.'];
            }
            $compensationAmount = (float) $data['compensation_amount'];
        }

        $compensationPeriod = null;
        if (!empty($data['compensation_period'])) {
            $compensationPeriod = strtoupper(
                trim($data['compensation_period'])
            );

            if (!in_array(
                $compensationPeriod,
                ['HOURLY', 'WEEKLY', 'MONTHLY', 'TOTAL'],
                true
            )) {
                return ['error' => 'Invalid compensation_period.'];
            }
        }

        if ($compensationType === 'UNPAID') {
            $compensationAmount = null;
            $compensationPeriod = null;
        }

        $deadline = null;
        if (!empty($data['application_deadline'])) {
            $date = DateTime::createFromFormat(
                'Y-m-d',
                $data['application_deadline']
            );

            if (!$date || $date->format('Y-m-d') !== $data['application_deadline']) {
                return ['error' => 'Application deadline must use YYYY-MM-DD format.'];
            }

            $deadline = $date->format('Y-m-d');
        }

        $officeId = null;
        if (isset($data['office_id']) && $data['office_id'] !== '') {
            $officeId = filter_var(
                $data['office_id'],
                FILTER_VALIDATE_INT
            );

            if ($officeId === false || $officeId < 1) {
                return ['error' => 'Invalid office_id.'];
            }
        }

        if ($workMode !== 'REMOTE' && $officeId === null) {
            return ['error' => 'An office must be selected for HYBRID or ON_SITE internships.'];
        }

        $skills = $data['required_skills'] ?? [];

        if (!is_array($skills)) {
            return ['error' => 'required_skills must be an array.'];
        }

        $normalizedSkillIds = [];
        foreach ($skills as $item) {
            $skillId = is_array($item)
                ? (int) ($item['skill_id'] ?? 0)
                : (int) $item;

            if ($skillId < 1) {
                return ['error' => 'Each required skill must have a valid skill_id.'];
            }

            $normalizedSkillIds[] = $skillId;
        }

        if (!$this->validateSkills($skills)) {
            return ['error' => 'One or more selected skills do not exist.'];
        }

        return [
            'title' => $title,
            'description' => $description,
            'responsibilities' => trim($data['responsibilities'] ?? ''),
            'eligibility' => trim($data['eligibility'] ?? ''),
            'vacancies' => $vacancies,
            'compensation_type' => $compensationType,
            'compensation_amount' => $compensationAmount,
            'compensation_period' => $compensationPeriod,
            'employment_type' => $employmentType,
            'work_mode' => $workMode,
            'duration_weeks' => $durationWeeks,
            'application_deadline' => $deadline,
            'office_id' => $officeId,
            'required_skills' => $skills
        ];
    }

    private function findOwnedInternship(
        int $internshipId,
        int $companyId
    ): ?array {
        $stmt = $this->db->prepare(
            'SELECT * FROM internships
             WHERE internship_id = ? AND company_id = ?
             LIMIT 1'
        );
        $stmt->execute([$internshipId, $companyId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    // POST /api/company/internships
    public function createInternship(): void
    {
        $companyId = $this->requireCompany();
        if ($companyId === null) {
            return;
        }

        $data = $this->validateInternship($this->input());

        if (isset($data['error'])) {
            $this->respond(422, [
                'success' => false,
                'message' => $data['error']
            ]);
            return;
        }

        if (!$this->validateOffice($companyId, $data['office_id'])) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Selected office does not belong to your company.'
            ]);
            return;
        }

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                'INSERT INTO internships
                (company_id, office_id, title, description, responsibilities,
                 eligibility, vacancies, compensation_type, compensation_amount,
                 compensation_period, employment_type, work_mode, duration_weeks,
                 application_deadline, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "DRAFT")'
            );

            $stmt->execute([
                $companyId,
                $data['office_id'],
                $data['title'],
                $data['description'],
                $data['responsibilities'],
                $data['eligibility'],
                $data['vacancies'],
                $data['compensation_type'],
                $data['compensation_amount'],
                $data['compensation_period'],
                $data['employment_type'],
                $data['work_mode'],
                $data['duration_weeks'],
                $data['application_deadline']
            ]);

            $internshipId = (int) $this->db->lastInsertId();

            $this->saveRequiredSkills(
                $internshipId,
                $data['required_skills']
            );

            $this->db->commit();

            $this->respond(201, [
                'success' => true,
                'message' => 'Internship draft created successfully.',
                'data' => [
                    'internship_id' => $internshipId,
                    'status' => 'DRAFT'
                ]
            ]);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log('Create internship error: ' . $e->getMessage());

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to create internship.'
            ]);
        }
    }

    // GET /api/company/internships
    public function getCompanyInternships(): void
    {
        $companyId = $this->requireCompany();
        if ($companyId === null) {
            return;
        }

        $stmt = $this->db->prepare(
            'SELECT i.*, o.office_name, o.city, o.state, o.country
             FROM internships i
             LEFT JOIN company_offices o ON i.office_id = o.office_id
             WHERE i.company_id = ?
             ORDER BY i.created_at DESC'
        );
        $stmt->execute([$companyId]);
        $internships = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($internships as &$internship) {
            $skillStmt = $this->db->prepare(
                'SELECT s.skill_id, s.skill_name, irs.importance
                 FROM internship_required_skills irs
                 INNER JOIN skills s ON s.skill_id = irs.skill_id
                 WHERE irs.internship_id = ?
                 ORDER BY s.skill_name'
            );
            $skillStmt->execute([$internship['internship_id']]);
            $internship['required_skills'] = $skillStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        unset($internship);

        $this->respond(200, [
            'success' => true,
            'message' => 'Company internships retrieved successfully.',
            'data' => [
                'total' => count($internships),
                'internships' => $internships
            ]
        ]);
    }

    // PUT /api/company/internships?id=1
    public function updateInternship(): void
    {
        $companyId = $this->requireCompany();
        if ($companyId === null) {
            return;
        }

        $internshipId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

        if (!$internshipId || $internshipId < 1) {
            $this->respond(400, [
                'success' => false,
                'message' => 'A valid internship id is required.'
            ]);
            return;
        }

        $existing = $this->findOwnedInternship($internshipId, $companyId);

        if (!$existing) {
            $this->respond(404, [
                'success' => false,
                'message' => 'Internship not found.'
            ]);
            return;
        }

        if ($existing['status'] !== 'DRAFT') {
            $this->respond(409, [
                'success' => false,
                'message' => 'Only draft internships can be edited.'
            ]);
            return;
        }

        $data = $this->validateInternship($this->input());

        if (isset($data['error'])) {
            $this->respond(422, [
                'success' => false,
                'message' => $data['error']
            ]);
            return;
        }

        if (!$this->validateOffice($companyId, $data['office_id'])) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Selected office does not belong to your company.'
            ]);
            return;
        }

        try {
            $this->db->beginTransaction();

            $stmt = $this->db->prepare(
                'UPDATE internships SET
                    office_id = ?, title = ?, description = ?,
                    responsibilities = ?, eligibility = ?, vacancies = ?,
                    compensation_type = ?, compensation_amount = ?,
                    compensation_period = ?, employment_type = ?,
                    work_mode = ?, duration_weeks = ?,
                    application_deadline = ?
                 WHERE internship_id = ? AND company_id = ?'
            );

            $stmt->execute([
                $data['office_id'],
                $data['title'],
                $data['description'],
                $data['responsibilities'],
                $data['eligibility'],
                $data['vacancies'],
                $data['compensation_type'],
                $data['compensation_amount'],
                $data['compensation_period'],
                $data['employment_type'],
                $data['work_mode'],
                $data['duration_weeks'],
                $data['application_deadline'],
                $internshipId,
                $companyId
            ]);

            $this->saveRequiredSkills(
                $internshipId,
                $data['required_skills']
            );

            $this->db->commit();

            $this->respond(200, [
                'success' => true,
                'message' => 'Internship draft updated successfully.',
                'data' => ['internship_id' => (int) $internshipId]
            ]);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log('Update internship error: ' . $e->getMessage());

            $this->respond(500, [
                'success' => false,
                'message' => 'Unable to update internship.'
            ]);
        }
    }

    // DELETE /api/company/internships?id=1
    public function deleteInternship(): void
    {
        $companyId = $this->requireCompany();
        if ($companyId === null) {
            return;
        }

        $internshipId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

        if (!$internshipId || $internshipId < 1) {
            $this->respond(400, [
                'success' => false,
                'message' => 'A valid internship id is required.'
            ]);
            return;
        }

        $existing = $this->findOwnedInternship($internshipId, $companyId);

        if (!$existing) {
            $this->respond(404, [
                'success' => false,
                'message' => 'Internship not found.'
            ]);
            return;
        }

        if ($existing['status'] !== 'DRAFT') {
            $this->respond(409, [
                'success' => false,
                'message' => 'Only draft internships can be deleted.'
            ]);
            return;
        }

        try {
            $this->db->beginTransaction();

            $this->db->prepare(
                'DELETE FROM internship_required_skills WHERE internship_id = ?'
            )->execute([$internshipId]);

            $this->db->prepare(
                'DELETE FROM internships WHERE internship_id = ? AND company_id = ?'
            )->execute([$internshipId, $companyId]);

            $this->db->commit();

            $this->respond(200, [
                'success' => true,
                'message' => 'Draft internship deleted successfully.'
            ]);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log('Delete internship error: ' . $e->getMessage());

            $this->respond(409, [
                'success' => false,
                'message' => 'Internship could not be deleted. It may be referenced by another record.'
            ]);
        }
    }

    // PUT /api/company/internships/publish?id=1
    public function publishInternship(): void
    {
        $companyId = $this->requireCompany();
        if ($companyId === null) {
            return;
        }

        if (!$this->requireApprovedCompany($companyId)) {
            return;
        }

        $internshipId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

        if (!$internshipId || $internshipId < 1) {
            $this->respond(400, [
                'success' => false,
                'message' => 'A valid internship id is required.'
            ]);
            return;
        }

        $internship = $this->findOwnedInternship($internshipId, $companyId);

        if (!$internship) {
            $this->respond(404, [
                'success' => false,
                'message' => 'Internship not found.'
            ]);
            return;
        }

        if ($internship['status'] !== 'DRAFT') {
            $this->respond(409, [
                'success' => false,
                'message' => 'Only draft internships can be published.'
            ]);
            return;
        }

        if (
            $internship['work_mode'] !== 'REMOTE' &&
            empty($internship['office_id'])
        ) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Select a company office before publishing.'
            ]);
            return;
        }

        if (
            !empty($internship['application_deadline']) &&
            $internship['application_deadline'] < date('Y-m-d')
        ) {
            $this->respond(422, [
                'success' => false,
                'message' => 'Application deadline cannot be in the past.'
            ]);
            return;
        }

        $stmt = $this->db->prepare(
            'UPDATE internships
             SET status = "PUBLISHED"
             WHERE internship_id = ? AND company_id = ? AND status = "DRAFT"'
        );
        $stmt->execute([$internshipId, $companyId]);

        $this->respond(200, [
            'success' => true,
            'message' => 'Internship published successfully.',
            'data' => [
                'internship_id' => (int) $internshipId,
                'status' => 'PUBLISHED'
            ]
        ]);
    }

    // GET /api/internships
    public function getPublishedInternships(): void
    {
        $stmt = $this->db->query(
            'SELECT i.internship_id, i.title, i.description,
                    i.responsibilities, i.eligibility, i.vacancies,
                    i.compensation_type, i.compensation_amount,
                    i.compensation_period, i.employment_type,
                    i.work_mode, i.duration_weeks, i.application_deadline,
                    i.created_at, c.company_id, c.company_name,
                    c.website, c.industry,
                    o.office_name, o.city, o.state, o.country
             FROM internships i
             INNER JOIN companies c ON c.company_id = i.company_id
             LEFT JOIN company_offices o ON o.office_id = i.office_id
             WHERE i.status = "PUBLISHED"
               AND c.verification_status = "APPROVED"
             ORDER BY i.created_at DESC'
        );

        $internships = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($internships as &$internship) {
            $skillStmt = $this->db->prepare(
                'SELECT s.skill_id, s.skill_name, irs.importance
                 FROM internship_required_skills irs
                 INNER JOIN skills s ON s.skill_id = irs.skill_id
                 WHERE irs.internship_id = ?
                 ORDER BY s.skill_name'
            );
            $skillStmt->execute([$internship['internship_id']]);
            $internship['required_skills'] = $skillStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        unset($internship);

        $this->respond(200, [
            'success' => true,
            'message' => 'Published internships retrieved successfully.',
            'data' => [
                'total' => count($internships),
                'internships' => $internships
            ]
        ]);
    }
}
