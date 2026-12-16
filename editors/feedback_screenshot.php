<?php
require_once __DIR__ . '/../bootstrap.php';
require_once (getenv('APP_PRIVATE_ROOT') ? rtrim(trim((string) getenv('APP_PRIVATE_ROOT')), '/') : dirname(__DIR__, 2) . '/private-config') . '/connectFiles/connect_cis.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../includes/feedback.php';

if (!curriculum_feedback_admin_authorized()) {
    http_response_code(403);
    exit;
}
$report = curriculum_feedback_report(trim((string) ($_GET['id'] ?? '')));
$path = $report ? curriculum_feedback_screenshot_absolute_path($report) : null;
if (!$path) {
    http_response_code(404);
    exit;
}
header('Content-Type: image/png');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($path);
