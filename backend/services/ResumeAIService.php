
<?php

class ResumeAIService
{
    private string $aiServiceUrl = 'http://127.0.0.1:8000/analyze-resume';

    public function analyzeResume(string $filePath): array
    {
        if (!file_exists($filePath)) {
            throw new Exception('Resume file not found.');
        }

        $mimeType = mime_content_type($filePath);

        $file = new CURLFile(
            $filePath,
            $mimeType,
            basename($filePath)
        );

        $curl = curl_init($this->aiServiceUrl);

        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => [
                'file' => $file
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 60
        ]);

        $response = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);

        curl_close($curl);

        if ($response === false || $error) {
            throw new Exception('AI service connection failed: ' . $error);
        }

        $result = json_decode($response, true);

        if ($httpCode !== 200 || !is_array($result) || empty($result['success'])) {
            throw new Exception(
                $result['detail'] ?? 'Resume analysis failed.'
            );
        }

        return $result['data'];
    }
}
