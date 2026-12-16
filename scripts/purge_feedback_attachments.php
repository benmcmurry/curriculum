<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/bootstrap.php';
require_once (getenv('APP_PRIVATE_ROOT') ? rtrim(trim((string) getenv('APP_PRIVATE_ROOT')), '/') : dirname(__DIR__, 2) . '/private-config') . '/connectFiles/connect_cis.php';
require_once dirname(__DIR__) . '/includes/feedback.php';

$result = $elc_db->query("SELECT id, screenshot_path FROM curriculum_feedback_reports WHERE screenshot_path IS NOT NULL AND status IN ('resolved', 'dismissed') AND resolved_at IS NOT NULL AND resolved_at <= DATE_SUB(NOW(), INTERVAL 90 DAY)");
if (!$result) {
    fwrite(STDERR, "Unable to find expired Curriculum feedback screenshots.\n");
    exit(1);
}

$purged = 0;
while ($row = $result->fetch_assoc()) {
    $path = curriculum_feedback_screenshot_absolute_path(array('screenshot_path' => $row['screenshot_path']));
    if ($path === null) {
        continue;
    }
    if (is_file($path) && !@unlink($path)) {
        fwrite(STDERR, "Could not remove screenshot for report " . $row['id'] . ".\n");
        continue;
    }
    $statement = $elc_db->prepare('UPDATE curriculum_feedback_reports SET screenshot_path = NULL, screenshot_sha256 = NULL, screenshot_bytes = NULL WHERE id = ?');
    if (!$statement) {
        fwrite(STDERR, "Could not clear screenshot metadata for report " . $row['id'] . ".\n");
        continue;
    }
    $statement->bind_param('s', $row['id']);
    $statement->execute();
    if ($statement->affected_rows >= 0) { $purged++; }
    $statement->close();
}

fwrite(STDOUT, "Purged screenshots for {$purged} resolved or dismissed Curriculum reports.\n");
