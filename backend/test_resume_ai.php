
<?php

require_once __DIR__ . '/services/ResumeAIService.php';

// Use the sample resume created in the previous step
$resumePath = __DIR__ . '/../ai-service/test_files/sample_resume.docx';

try {
    $aiService = new ResumeAIService();

    $result = $aiService->analyzeResume($resumePath);

    echo "PHP TO PYTHON CONNECTION SUCCESSFUL!\n";
    echo "------------------------------------\n";

    echo "Filename: " . $result['filename'] . "\n";
    echo "File Type: " . $result['file_type'] . "\n";
    echo "Character Count: " . $result['character_count'] . "\n";

    echo "\nEXTRACTED RESUME TEXT:\n";
    echo "------------------------------------\n";

    echo $result['text'] . "\n";

} catch (Exception $error) {
    echo "ERROR: " . $error->getMessage() . "\n";
}
