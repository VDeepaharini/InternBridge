<?php

class CertificateAIService
{
    private string $aiServiceUrl;

    public function __construct()
    {
        $baseUrl = getenv('AI_SERVICE_URL');

        if ($baseUrl === false || trim($baseUrl) === '') {
            $baseUrl = 'http://127.0.0.1:8000';
        }

        $this->aiServiceUrl = rtrim($baseUrl, '/') . '/analyze-certificate';
    }

    public function analyzeCertificate(string $filePath): array
    {
        if (!file_exists($filePath)) {
            throw new Exception('Certificate file not found.');
        }

        $mimeType = mime_content_type($filePath);

        $file = new CURLFile(
            $filePath,
            $mimeType,
            basename($filePath)
        );

        $sharedSecret = getenv('AI_SERVICE_SHARED_SECRET');
        if ($sharedSecret === false || strlen($sharedSecret) < 32) {
            throw new RuntimeException('AI service authentication is not configured.');
        }

        $curl = curl_init($this->aiServiceUrl);

        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['X-Internal-Service-Token: ' . $sharedSecret],
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_POSTFIELDS => [
                'file' => $file
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 90
        ]);

        $response = curl_exec($curl);

        $httpCode = curl_getinfo(
            $curl,
            CURLINFO_HTTP_CODE
        );

        $error = curl_error($curl);

        curl_close($curl);

if ($response === false || $error) {
    error_log('Certificate AI connection failed: ' . $error);
    throw new RuntimeException(
        'Certificate AI service is temporarily unavailable.'
    );
}

        $result = json_decode($response, true);

        if (
            $httpCode !== 200 ||
            !is_array($result) ||
            empty($result['success'])
        ) {
            error_log('Certificate AI request failed with HTTP ' . $httpCode);
            throw new RuntimeException('Certificate OCR analysis failed.');
        }

        return $result['data'];
    }
}
