<?php

class StorageService
{
    private static function driver(): string
    {
        return strtolower(getenv('STORAGE_DRIVER') ?: 'local');
    }

    /**
     * Return the backend directory because database storage keys already
     * begin with "storage/". This resolves to backend/storage/... .
     */
    private static function localRoot(): string
    {
        return dirname(__DIR__);
    }

    private static function relativeKey(string $relativePath): string
    {
        $path = str_replace('\\', '/', trim($relativePath));

        if (
            $path === '' ||
            str_starts_with($path, '/') ||
            preg_match('/(^|\/)\.\.?($|\/)/', $path)
        ) {
            throw new RuntimeException('Invalid storage path.');
        }

        $allowed = [
            'storage/resumes/',
            'storage/certificates/',
            'storage/company_documents/'
        ];

        $valid = false;

        foreach ($allowed as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $valid = true;
                break;
            }
        }

        if (!$valid) {
            throw new RuntimeException('Unsupported storage category.');
        }

        return $path;
    }

    private static function client()
    {
        require_once dirname(__DIR__) . '/vendor/autoload.php';

        $accountId = getenv('R2_ACCOUNT_ID');
        $accessKey = getenv('R2_ACCESS_KEY_ID');
        $secretKey = getenv('R2_SECRET_ACCESS_KEY');

        if (!$accountId || !$accessKey || !$secretKey) {
            throw new RuntimeException('R2 configuration is incomplete.');
        }

        return new \Aws\S3\S3Client([
            'version' => 'latest',
            'region' => 'auto',
            'endpoint' => "https://{$accountId}.r2.cloudflarestorage.com",
            'use_path_style_endpoint' => true,
            'credentials' => [
                'key' => $accessKey,
                'secret' => $secretKey
            ]
        ]);
    }

    private static function bucket(): string
    {
        $bucket = getenv('R2_BUCKET');

        if (!$bucket) {
            throw new RuntimeException('R2 bucket is not configured.');
        }

        return $bucket;
    }

    public static function upload(
        string $sourcePath,
        string $relativePath,
        ?string $contentType = null
    ): void {
        if (!is_file($sourcePath) || !is_readable($sourcePath)) {
            throw new RuntimeException('Source file is unavailable.');
        }

        $key = self::relativeKey($relativePath);

        if (self::driver() === 'local') {
            $destination = self::localRoot() . DIRECTORY_SEPARATOR .
                str_replace('/', DIRECTORY_SEPARATOR, $key);

            $directory = dirname($destination);

            if (
                !is_dir($directory) &&
                !mkdir($directory, 0750, true) &&
                !is_dir($directory)
            ) {
                throw new RuntimeException('Unable to create storage directory.');
            }

            if (!copy($sourcePath, $destination)) {
                throw new RuntimeException('Unable to store uploaded file.');
            }

            return;
        }

        if (self::driver() !== 'r2') {
            throw new RuntimeException('Unsupported storage driver.');
        }

        self::client()->putObject([
            'Bucket' => self::bucket(),
            'Key' => $key,
            'SourceFile' => $sourcePath,
            'ContentType' => $contentType ?: 'application/octet-stream'
        ]);
    }

    public static function getLocalPath(string $relativePath): string
    {
        $key = self::relativeKey($relativePath);

        if (self::driver() === 'local') {
            $root = realpath(self::localRoot());

            if ($root === false) {
                throw new RuntimeException('Local storage root is unavailable.');
            }

            $relative = str_replace('/', DIRECTORY_SEPARATOR, $key);

            // Current layout: backend/storage/resumes/<file>.
            $candidates = [
                $root . DIRECTORY_SEPARATOR . $relative,

                // Backward compatibility for files uploaded by an earlier
                // storage-root implementation: backend/storage/storage/resumes/<file>.
                $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . $relative
            ];

            foreach ($candidates as $candidate) {
                $path = realpath($candidate);

                // realpath() plus this boundary check prevents traversal and
                // symlink escapes outside the backend storage root.
                if (
                    $path !== false &&
                    str_starts_with($path, $root . DIRECTORY_SEPARATOR) &&
                    is_file($path) &&
                    is_readable($path)
                ) {
                    return $path;
                }
            }

            throw new RuntimeException('Stored file not found.');
        }

        if (self::driver() !== 'r2') {
            throw new RuntimeException('Unsupported storage driver.');
        }

        $result = self::client()->getObject([
            'Bucket' => self::bucket(),
            'Key' => $key
        ]);

        $temporaryPath = tempnam(sys_get_temp_dir(), 'ib_');

        if ($temporaryPath === false) {
            throw new RuntimeException('Unable to create temporary file.');
        }

        try {
            $body = $result['Body'];
            $contents = $body->getContents();

            if (file_put_contents($temporaryPath, $contents) === false) {
                throw new RuntimeException('Unable to write downloaded file.');
            }

            if (!is_readable($temporaryPath)) {
                throw new RuntimeException('Unable to read downloaded file.');
            }

            return $temporaryPath;
        } catch (Throwable $e) {
            @unlink($temporaryPath);
            throw $e;
        }
    }

    public static function delete(string $relativePath): bool
    {
        $key = self::relativeKey($relativePath);

        if (self::driver() === 'local') {
            $path = self::getLocalPath($relativePath);
            return @unlink($path);
        }

        if (self::driver() !== 'r2') {
            throw new RuntimeException('Unsupported storage driver.');
        }

        self::client()->deleteObject([
            'Bucket' => self::bucket(),
            'Key' => $key
        ]);

        return true;
    }

    public static function isCloud(): bool
    {
        return self::driver() === 'r2';
    }
}
