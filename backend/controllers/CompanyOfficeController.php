
<?php

require_once __DIR__ . '/../core/Database.php';

class CompanyOfficeController
{
    /**
     * Start the existing PHP session.
     */
    private static function startSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    /**
     * Check company administrator authentication
     * and return the associated company ID.
     */
    private static function getCompanyId(): ?int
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

        try {
            $db = Database::connect();

            $stmt = $db->prepare(
                "SELECT company_id
                 FROM companies
                 WHERE owner_user_id = ?
                 LIMIT 1"
            );

            $stmt->execute([
                (int) $_SESSION['user_id']
            ]);

            $companyId = $stmt->fetchColumn();

            if (!$companyId) {
                self::respond(
                    404,
                    false,
                    'Company profile not found.'
                );

                return null;
            }

            return (int) $companyId;

        } catch (Throwable $e) {
            error_log(
                'Company office authentication error: ' .
                $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to verify company account.'
            );

            return null;
        }
    }

    /**
     * Read JSON request body.
     */
    private static function getInput(): array
    {
        $data = json_decode(
            file_get_contents('php://input'),
            true
        );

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
     * Validate office input.
     */
    private static function validateOffice(
        array $data
    ): ?array {

        $officeName = trim($data['office_name'] ?? '');
        $address = trim($data['address'] ?? '');
        $city = trim($data['city'] ?? '');
        $state = trim($data['state'] ?? '');
        $country = trim($data['country'] ?? '');
        $postalCode = trim($data['postal_code'] ?? '');

        if (
            $officeName === '' ||
            $address === '' ||
            $city === '' ||
            $country === ''
        ) {
            self::respond(
                422,
                false,
                'Office name, address, city and country are required.'
            );

            return null;
        }

        if (strlen($officeName) > 150) {
            self::respond(
                422,
                false,
                'Office name must not exceed 150 characters.'
            );

            return null;
        }

        if (strlen($city) > 100 || strlen($country) > 100) {
            self::respond(
                422,
                false,
                'City and country must not exceed 100 characters.'
            );

            return null;
        }

        if (strlen($state) > 100) {
            self::respond(
                422,
                false,
                'State must not exceed 100 characters.'
            );

            return null;
        }

        if (strlen($postalCode) > 20) {
            self::respond(
                422,
                false,
                'Postal code must not exceed 20 characters.'
            );

            return null;
        }

        $latitude = $data['latitude'] ?? null;
        $longitude = $data['longitude'] ?? null;

        if (
            ($latitude === null) !== ($longitude === null) ||
            ($latitude === '') !== ($longitude === '')
        ) {
            self::respond(
                422,
                false,
                'Latitude and longitude must both be provided or both be empty.'
            );

            return null;
        }

        if ($latitude === '' && $longitude === '') {
            $latitude = null;
            $longitude = null;
        }

        if ($latitude !== null && $longitude !== null) {

            if (
                !is_numeric($latitude) ||
                !is_numeric($longitude)
            ) {
                self::respond(
                    422,
                    false,
                    'Latitude and longitude must be numeric.'
                );

                return null;
            }

            $latitude = (float) $latitude;
            $longitude = (float) $longitude;

            if ($latitude < -90 || $latitude > 90) {
                self::respond(
                    422,
                    false,
                    'Latitude must be between -90 and 90.'
                );

                return null;
            }

            if ($longitude < -180 || $longitude > 180) {
                self::respond(
                    422,
                    false,
                    'Longitude must be between -180 and 180.'
                );

                return null;
            }
        }

        return [
            'office_name' => $officeName,
            'address' => $address,
            'city' => $city,
            'state' => $state !== '' ? $state : null,
            'country' => $country,
            'postal_code' => $postalCode !== '' ? $postalCode : null,
            'latitude' => $latitude,
            'longitude' => $longitude
        ];
    }

    /**
     * ADD COMPANY OFFICE
     *
     * POST /api/company/offices
     */
    public static function addOffice(): void
    {
        $companyId = self::getCompanyId();

        if ($companyId === null) {
            return;
        }

        $office = self::validateOffice(self::getInput());

        if ($office === null) {
            return;
        }

        try {
            $db = Database::connect();

            $stmt = $db->prepare(
                "INSERT INTO company_offices (
                    company_id,
                    office_name,
                    address,
                    city,
                    state,
                    country,
                    postal_code,
                    latitude,
                    longitude
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $stmt->execute([
                $companyId,
                $office['office_name'],
                $office['address'],
                $office['city'],
                $office['state'],
                $office['country'],
                $office['postal_code'],
                $office['latitude'],
                $office['longitude']
            ]);

            $officeId = (int) $db->lastInsertId();

            self::respond(
                201,
                true,
                'Company office added successfully.',
                [
                    'office_id' => $officeId,
                    'company_id' => $companyId,
                    ...$office
                ]
            );

        } catch (Throwable $e) {
            error_log(
                'Add company office error: ' . $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to add company office.'
            );
        }
    }

    /**
     * GET ALL COMPANY OFFICES
     *
     * GET /api/company/offices
     */
    public static function getOffices(): void
    {
        $companyId = self::getCompanyId();

        if ($companyId === null) {
            return;
        }

        try {
            $db = Database::connect();

            $stmt = $db->prepare(
                "SELECT
                    office_id,
                    company_id,
                    office_name,
                    address,
                    city,
                    state,
                    country,
                    postal_code,
                    latitude,
                    longitude,
                    created_at
                 FROM company_offices
                 WHERE company_id = ?
                 ORDER BY created_at DESC, office_id DESC"
            );

            $stmt->execute([$companyId]);

            $offices = $stmt->fetchAll(PDO::FETCH_ASSOC);

            self::respond(
                200,
                true,
                'Company offices retrieved successfully.',
                [
                    'total' => count($offices),
                    'offices' => $offices
                ]
            );

        } catch (Throwable $e) {
            error_log(
                'Get company offices error: ' . $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to retrieve company offices.'
            );
        }
    }

    /**
     * UPDATE COMPANY OFFICE
     *
     * PUT /api/company/offices?id=1
     */
    public static function updateOffice(): void
    {
        $companyId = self::getCompanyId();

        if ($companyId === null) {
            return;
        }

        $officeId = filter_input(
            INPUT_GET,
            'id',
            FILTER_VALIDATE_INT
        );

        if (!$officeId || $officeId < 1) {
            self::respond(
                422,
                false,
                'A valid office ID is required.'
            );
            return;
        }

        $office = self::validateOffice(self::getInput());

        if ($office === null) {
            return;
        }

        try {
            $db = Database::connect();

            $checkStmt = $db->prepare(
                "SELECT office_id
                 FROM company_offices
                 WHERE office_id = ?
                   AND company_id = ?
                 LIMIT 1"
            );

            $checkStmt->execute([
                $officeId,
                $companyId
            ]);

            if (!$checkStmt->fetchColumn()) {
                self::respond(
                    404,
                    false,
                    'Company office not found.'
                );
                return;
            }

            $stmt = $db->prepare(
                "UPDATE company_offices
                 SET office_name = ?,
                     address = ?,
                     city = ?,
                     state = ?,
                     country = ?,
                     postal_code = ?,
                     latitude = ?,
                     longitude = ?
                 WHERE office_id = ?
                   AND company_id = ?"
            );

            $stmt->execute([
                $office['office_name'],
                $office['address'],
                $office['city'],
                $office['state'],
                $office['country'],
                $office['postal_code'],
                $office['latitude'],
                $office['longitude'],
                $officeId,
                $companyId
            ]);

            self::respond(
                200,
                true,
                'Company office updated successfully.',
                [
                    'office_id' => (int) $officeId,
                    ...$office
                ]
            );

        } catch (Throwable $e) {
            error_log(
                'Update company office error: ' . $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to update company office.'
            );
        }
    }

    /**
     * DELETE COMPANY OFFICE
     *
     * DELETE /api/company/offices?id=1
     */
    public static function deleteOffice(): void
    {
        $companyId = self::getCompanyId();

        if ($companyId === null) {
            return;
        }

        $officeId = filter_input(
            INPUT_GET,
            'id',
            FILTER_VALIDATE_INT
        );

        if (!$officeId || $officeId < 1) {
            self::respond(
                422,
                false,
                'A valid office ID is required.'
            );
            return;
        }

        try {
            $db = Database::connect();

            $checkStmt = $db->prepare(
                "SELECT office_id
                 FROM company_offices
                 WHERE office_id = ?
                   AND company_id = ?
                 LIMIT 1"
            );

            $checkStmt->execute([
                $officeId,
                $companyId
            ]);

            if (!$checkStmt->fetchColumn()) {
                self::respond(
                    404,
                    false,
                    'Company office not found.'
                );
                return;
            }

            $deleteStmt = $db->prepare(
                "DELETE FROM company_offices
                 WHERE office_id = ?
                   AND company_id = ?"
            );

            $deleteStmt->execute([
                $officeId,
                $companyId
            ]);

            self::respond(
                200,
                true,
                'Company office deleted successfully.',
                [
                    'office_id' => (int) $officeId
                ]
            );

        } catch (PDOException $e) {
            error_log(
                'Delete company office error: ' . $e->getMessage()
            );

            // An office may be referenced by an internship.
            if ($e->getCode() === '23000') {
                self::respond(
                    409,
                    false,
                    'This office is being used by an internship and cannot be deleted.'
                );
                return;
            }

            self::respond(
                500,
                false,
                'Unable to delete company office.'
            );

        } catch (Throwable $e) {
            error_log(
                'Delete company office error: ' . $e->getMessage()
            );

            self::respond(
                500,
                false,
                'Unable to delete company office.'
            );
        }
    }
}
