
<?php

require_once __DIR__ . '/../core/Database.php';

class CompanyAuthController
{
    /**
     * Read JSON request data.
     */
    private static function getInput(): array
    {
        $data = json_decode(file_get_contents('php://input'), true);

        return is_array($data) ? $data : [];
    }

    /**
     * Send JSON response.
     */
    private static function respond(
        int $statusCode,
        bool $success,
        string $message,
        array $data = []
    ): void {

        http_response_code($statusCode);

        $response = [
            'success' => $success,
            'message' => $message
        ];

        if (!empty($data)) {
            $response['data'] = $data;
        }

        echo json_encode($response);
    }

    /**
     * Start PHP session if required.
     */
    private static function startSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {

            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'secure' => false, // Local HTTP development only
                'httponly' => true,
                'samesite' => 'Lax'
            ]);

            session_start();
        }
    }

    /**
     * Verify that the current user is a company administrator.
     */
    private static function requireCompany(): ?int
    {
        self::startSession();

        if (
            empty($_SESSION['user_id']) ||
            ($_SESSION['role'] ?? '') !== 'COMPANY_ADMIN'
        ) {
            self::respond(
                403,
                false,
                'Company administrator access required.'
            );

            return null;
        }

        return (int) $_SESSION['user_id'];
    }

    /**
     * COMPANY REGISTRATION
     *
     * POST /api/company/register
     */
    public static function register(): void
    {
        $data = self::getInput();

        $fullName = trim($data['full_name'] ?? '');
        $email = strtolower(trim($data['email'] ?? ''));
        $password = $data['password'] ?? '';
        $phone = trim($data['phone'] ?? '');

        $companyName = trim($data['company_name'] ?? '');
        $website = trim($data['website'] ?? '');
        $industry = trim($data['industry'] ?? '');
        $description = trim($data['description'] ?? '');

        // =====================================
        // VALIDATION
        // =====================================

        if (
            $fullName === '' ||
            $email === '' ||
            $password === '' ||
            $companyName === ''
        ) {
            self::respond(
                422,
                false,
                'Full name, email, password and company name are required.'
            );
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            self::respond(
                422,
                false,
                'Please provide a valid email address.'
            );
            return;
        }

        if (strlen($password) < 8) {
            self::respond(
                422,
                false,
                'Password must contain at least 8 characters.'
            );
            return;
        }

        if (strlen($fullName) > 150) {
            self::respond(
                422,
                false,
                'Full name must not exceed 150 characters.'
            );
            return;
        }

        if (strlen($email) > 150) {
            self::respond(
                422,
                false,
                'Email must not exceed 150 characters.'
            );
            return;
        }

        if (strlen($phone) > 20) {
            self::respond(
                422,
                false,
                'Phone number must not exceed 20 characters.'
            );
            return;
        }

        if (strlen($companyName) > 200) {
            self::respond(
                422,
                false,
                'Company name must not exceed 200 characters.'
            );
            return;
        }

        if (strlen($website) > 255) {
            self::respond(
                422,
                false,
                'Website URL must not exceed 255 characters.'
            );
            return;
        }

        if ($website !== '' && !filter_var($website, FILTER_VALIDATE_URL)) {
            self::respond(
                422,
                false,
                'Please provide a valid website URL.'
            );
            return;
        }

        if (strlen($industry) > 150) {
            self::respond(
                422,
                false,
                'Industry must not exceed 150 characters.'
            );
            return;
        }

        // =====================================
        // DATABASE TRANSACTION
        // =====================================

        $db = null;

        try {

            $db = Database::connect();

            $db->beginTransaction();

            // Check whether email already exists.
            $checkStmt = $db->prepare(
                "SELECT user_id
                 FROM users
                 WHERE email = ?
                 LIMIT 1"
            );

            $checkStmt->execute([$email]);

            if ($checkStmt->fetchColumn()) {

                $db->rollBack();

                self::respond(
                    409,
                    false,
                    'An account with this email already exists.'
                );

                return;
            }

            // Hash password securely.
            $passwordHash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Create company administrator account.
            $userStmt = $db->prepare(
                "INSERT INTO users (
                    full_name,
                    email,
                    password_hash,
                    phone,
                    role,
                    account_status,
                    email_verified
                )
                VALUES (?, ?, ?, ?, 'COMPANY_ADMIN', 'ACTIVE', 0)"
            );

            $userStmt->execute([
                $fullName,
                $email,
                $passwordHash,
                $phone !== '' ? $phone : null
            ]);

            $userId = (int) $db->lastInsertId();

            // Create associated company record.
            $companyStmt = $db->prepare(
                "INSERT INTO companies (
                    owner_user_id,
                    company_name,
                    website,
                    industry,
                    description,
                    verification_status
                )
                VALUES (?, ?, ?, ?, ?, 'PENDING')"
            );

            $companyStmt->execute([
                $userId,
                $companyName,
                $website !== '' ? $website : null,
                $industry !== '' ? $industry : null,
                $description !== '' ? $description : null
            ]);

            $companyId = (int) $db->lastInsertId();

            $db->commit();

            self::respond(
                201,
                true,
                'Company registration successful. Your account is awaiting company verification.',
                [
                    'user_id' => $userId,
                    'company_id' => $companyId,
                    'full_name' => $fullName,
                    'email' => $email,
                    'role' => 'COMPANY_ADMIN',
                    'company_name' => $companyName,
                    'verification_status' => 'PENDING'
                ]
            );

        } catch (Throwable $e) {

            if ($db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }

            error_log(
                'Company registration error: ' . $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Company registration failed due to a server error.'
            );
        }
    }

    /**
     * GET COMPANY PROFILE
     *
     * GET /api/company/profile
     */
    public static function getProfile(): void
    {
        $userId = self::requireCompany();

        if ($userId === null) {
            return;
        }

        try {

            $db = Database::connect();

            $stmt = $db->prepare(
                "SELECT
                    c.company_id,
                    c.owner_user_id,
                    c.company_name,
                    c.website,
                    c.industry,
                    c.description,
                    c.logo_path,
                    c.verification_status,
                    c.created_at,
                    c.updated_at,
                    u.full_name,
                    u.email,
                    u.phone
                 FROM companies c
                 JOIN users u
                    ON u.user_id = c.owner_user_id
                 WHERE c.owner_user_id = ?
                 LIMIT 1"
            );

            $stmt->execute([$userId]);

            $company = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$company) {
                self::respond(
                    404,
                    false,
                    'Company profile not found.'
                );
                return;
            }

            self::respond(
                200,
                true,
                'Company profile retrieved successfully.',
                $company
            );

        } catch (Throwable $e) {

            error_log(
                'Get company profile error: ' . $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to retrieve company profile.'
            );
        }
    }

    /**
     * UPDATE COMPANY PROFILE
     *
     * PUT /api/company/profile
     */
    public static function updateProfile(): void
    {
        $userId = self::requireCompany();

        if ($userId === null) {
            return;
        }

        $data = self::getInput();

        $companyName = trim($data['company_name'] ?? '');
        $website = trim($data['website'] ?? '');
        $industry = trim($data['industry'] ?? '');
        $description = trim($data['description'] ?? '');

        if ($companyName === '') {
            self::respond(
                422,
                false,
                'Company name is required.'
            );
            return;
        }

        if (strlen($companyName) > 200) {
            self::respond(
                422,
                false,
                'Company name must not exceed 200 characters.'
            );
            return;
        }

        if (strlen($website) > 255) {
            self::respond(
                422,
                false,
                'Website URL must not exceed 255 characters.'
            );
            return;
        }

        if ($website !== '' && !filter_var($website, FILTER_VALIDATE_URL)) {
            self::respond(
                422,
                false,
                'Please provide a valid website URL.'
            );
            return;
        }

        if (strlen($industry) > 150) {
            self::respond(
                422,
                false,
                'Industry must not exceed 150 characters.'
            );
            return;
        }

        try {

            $db = Database::connect();

            // Check whether the company exists.
            $checkStmt = $db->prepare(
                "SELECT company_id, company_name
                 FROM companies
                 WHERE owner_user_id = ?
                 LIMIT 1"
            );

            $checkStmt->execute([$userId]);

            $company = $checkStmt->fetch(PDO::FETCH_ASSOC);

            if (!$company) {
                self::respond(
                    404,
                    false,
                    'Company profile not found.'
                );
                return;
            }

            $companyNameChanged =
                $company['company_name'] !== $companyName;

            if ($companyNameChanged) {

                // A changed company name needs re-verification.
                $stmt = $db->prepare(
                    "UPDATE companies
                     SET company_name = ?,
                         website = ?,
                         industry = ?,
                         description = ?,
                         verification_status = 'PENDING'
                     WHERE owner_user_id = ?"
                );

            } else {

                $stmt = $db->prepare(
                    "UPDATE companies
                     SET company_name = ?,
                         website = ?,
                         industry = ?,
                         description = ?
                     WHERE owner_user_id = ?"
                );
            }

            $stmt->execute([
                $companyName,
                $website !== '' ? $website : null,
                $industry !== '' ? $industry : null,
                $description !== '' ? $description : null,
                $userId
            ]);

            self::respond(
                200,
                true,
                $companyNameChanged
                    ? 'Company profile updated. Company verification has returned to PENDING.'
                    : 'Company profile updated successfully.'
            );

        } catch (Throwable $e) {

            error_log(
                'Update company profile error: ' . $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to update company profile.'
            );
        }
    }

    /**
     * GET COMPANY VERIFICATION STATUS
     *
     * GET /api/company/verification-status
     */
    public static function getVerificationStatus(): void
    {
        $userId = self::requireCompany();

        if ($userId === null) {
            return;
        }

        try {

            $db = Database::connect();

            $stmt = $db->prepare(
                "SELECT
                    company_id,
                    company_name,
                    verification_status
                 FROM companies
                 WHERE owner_user_id = ?
                 LIMIT 1"
            );

            $stmt->execute([$userId]);

            $company = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$company) {
                self::respond(
                    404,
                    false,
                    'Company profile not found.'
                );
                return;
            }

            self::respond(
                200,
                true,
                'Verification status retrieved successfully.',
                $company
            );

        } catch (Throwable $e) {

            error_log(
                'Company verification status error: ' . $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to retrieve verification status.'
            );
        }
    }
}
