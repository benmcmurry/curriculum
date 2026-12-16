<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once (getenv('APP_PRIVATE_ROOT') ? rtrim(trim((string) getenv('APP_PRIVATE_ROOT')), '/') : dirname(__DIR__, 2) . '/private-config') . '/connectFiles/connect_cis.php';
require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/includes/feedback.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function curriculum_feedback_json_error($message, $status)
{
    http_response_code($status);
    echo json_encode(array('error' => $message));
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    curriculum_feedback_json_error('Submit this report using the feedback form.', 405);
}
if (!curriculum_feedback_csrf_valid()) {
    curriculum_feedback_json_error('This feedback form expired. Reload the page and try again.', 403);
}

try {
    echo json_encode(curriculum_feedback_submit());
} catch (CurriculumFeedbackRateLimitException $error) {
    curriculum_feedback_json_error($error->getMessage(), 429);
} catch (InvalidArgumentException $error) {
    curriculum_feedback_json_error($error->getMessage(), 422);
} catch (RuntimeException $error) {
    error_log('Curriculum feedback submission failed: ' . $error->getMessage());
    curriculum_feedback_json_error($error->getMessage(), 422);
} catch (Throwable $error) {
    error_log('Curriculum feedback submission failed: ' . $error->getMessage());
    curriculum_feedback_json_error('We could not save this report. Please try again.', 500);
}
