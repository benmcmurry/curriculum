<?php

const CURRICULUM_FEEDBACK_MAX_SCREENSHOT_BYTES = 4000000;

if (!class_exists('CurriculumFeedbackRateLimitException')) {
    class CurriculumFeedbackRateLimitException extends RuntimeException {}
}

function curriculum_feedback_escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function curriculum_feedback_categories()
{
    return array(
        'visual' => 'Visual problem',
        'activity' => 'Activity problem',
        'content' => 'Incorrect content',
        'other' => 'Other',
    );
}

function curriculum_feedback_statuses()
{
    return array('open' => 'Open', 'in_review' => 'In review', 'resolved' => 'Resolved', 'dismissed' => 'Dismissed');
}

function curriculum_feedback_csrf_token()
{
    if (empty($_SESSION['curriculum_feedback_csrf'])) {
        $_SESSION['curriculum_feedback_csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['curriculum_feedback_csrf'];
}

function curriculum_feedback_csrf_valid()
{
    $submitted = trim((string) ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_FEEDBACK_CSRF'] ?? '')));
    return $submitted !== '' && hash_equals(curriculum_feedback_csrf_token(), $submitted);
}

function curriculum_feedback_storage_root()
{
    $configured = getenv('CURRICULUM_FEEDBACK_STORAGE_ROOT');
    $root = $configured !== false && trim($configured) !== ''
        ? rtrim(trim($configured), '/')
        : dirname(__DIR__, 3) . '/private-storage/curriculum-feedback';
    if ($root === '' || $root[0] !== '/') {
        throw new RuntimeException('Feedback screenshot storage must use an absolute private path.');
    }
    return $root;
}

function curriculum_feedback_request_text($key, $maxLength)
{
    $value = trim((string) ($_POST[$key] ?? ''));
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $maxLength, 'UTF-8');
    }
    return substr($value, 0, $maxLength);
}

function curriculum_feedback_current_netid()
{
    $user = function_exists('shared_auth_current_session_user') ? shared_auth_current_session_user() : null;
    return is_array($user) && !empty($user['netid']) ? trim((string) $user['netid']) : null;
}

function curriculum_feedback_ip_hash()
{
    return hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . '|curriculum');
}

function curriculum_feedback_guest_rate_limited($ipHash)
{
    global $elc_db;
    $statement = $elc_db->prepare('SELECT COUNT(*) AS report_count FROM curriculum_feedback_reports WHERE reporter_netid IS NULL AND reporter_ip_hash = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)');
    if (!$statement) {
        return false;
    }
    $statement->bind_param('s', $ipHash);
    $statement->execute();
    $result = $statement->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $statement->close();
    return (int) ($row['report_count'] ?? 0) >= 5;
}

function curriculum_feedback_store_screenshot($reportId)
{
    if (!isset($_FILES['screenshot']) || !is_array($_FILES['screenshot']) || (int) ($_FILES['screenshot']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $upload = $_FILES['screenshot'];
    if ((int) ($upload['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || (int) ($upload['size'] ?? 0) < 1 || (int) $upload['size'] > CURRICULUM_FEEDBACK_MAX_SCREENSHOT_BYTES) {
        throw new RuntimeException('The screenshot could not be accepted. Please use a PNG under 4 MB.');
    }

    $temporaryPath = (string) ($upload['tmp_name'] ?? '');
    $imageInfo = $temporaryPath !== '' ? @getimagesize($temporaryPath) : false;
    if (!$imageInfo || ($imageInfo['mime'] ?? '') !== 'image/png' || (int) ($imageInfo[0] ?? 0) > 5000 || (int) ($imageInfo[1] ?? 0) > 5000) {
        throw new RuntimeException('The screenshot must be a valid PNG no larger than 5000 pixels in either direction.');
    }

    $relativePath = gmdate('Y/m') . '/' . $reportId . '.png';
    $storageRoot = curriculum_feedback_storage_root();
    if (!is_dir($storageRoot) && !mkdir($storageRoot, 0700, true) && !is_dir($storageRoot)) {
        throw new RuntimeException('The screenshot could not be stored.');
    }
    @chmod($storageRoot, 0700);
    $absolutePath = $storageRoot . '/' . $relativePath;
    $directory = dirname($absolutePath);
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('The screenshot could not be stored.');
    }
    @chmod($directory, 0700);
    $documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $resolvedStorageRoot = realpath($storageRoot);
    if ($resolvedStorageRoot === false || ($documentRoot && ($resolvedStorageRoot === $documentRoot || strpos($resolvedStorageRoot, rtrim($documentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) === 0))) {
        throw new RuntimeException('Feedback screenshot storage must be outside the web directory.');
    }
    if (!move_uploaded_file($temporaryPath, $absolutePath)) {
        throw new RuntimeException('The screenshot could not be stored.');
    }
    @chmod($absolutePath, 0600);

    return array('path' => $relativePath, 'sha256' => hash_file('sha256', $absolutePath), 'bytes' => (int) filesize($absolutePath));
}

function curriculum_feedback_submit()
{
    global $elc_db;
    if (!isset($elc_db) || !($elc_db instanceof mysqli)) {
        throw new RuntimeException('Feedback is temporarily unavailable.');
    }

    $category = curriculum_feedback_request_text('category', 40);
    $description = curriculum_feedback_request_text('description', 2000);
    $email = curriculum_feedback_request_text('contact_email', 191);
    $pageUrl = curriculum_feedback_request_text('page_url', 2000);
    $pageTitle = curriculum_feedback_request_text('page_title', 255);
    $viewport = curriculum_feedback_request_text('viewport', 64);
    $userAgent = curriculum_feedback_request_text('user_agent', 1000);

    $descriptionLength = function_exists('mb_strlen') ? mb_strlen($description, 'UTF-8') : strlen($description);
    if ($descriptionLength < 20) {
        throw new InvalidArgumentException('Please describe the problem in at least 20 characters.');
    }
    if (!array_key_exists($category, curriculum_feedback_categories())) {
        throw new InvalidArgumentException('Choose a feedback category.');
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Enter a valid email address or leave it blank.');
    }
    $pageParts = parse_url($pageUrl);
    if (!is_array($pageParts) || !isset($pageParts['scheme'], $pageParts['host']) || !in_array(strtolower($pageParts['scheme']), array('http', 'https'), true)) {
        throw new InvalidArgumentException('The reported page must be a valid Curriculum Portfolio page.');
    }
    $siteParts = parse_url(curriculum_public_origin());
    if (!is_array($siteParts) || !isset($siteParts['scheme'], $siteParts['host'])
        || strcasecmp((string) $pageParts['scheme'], (string) $siteParts['scheme']) !== 0
        || strcasecmp((string) $pageParts['host'], (string) $siteParts['host']) !== 0
        || (int) ($pageParts['port'] ?? (strtolower((string) $pageParts['scheme']) === 'https' ? 443 : 80)) !== (int) ($siteParts['port'] ?? (strtolower((string) $siteParts['scheme']) === 'https' ? 443 : 80))) {
        throw new InvalidArgumentException('The reported page must belong to the Curriculum Portfolio.');
    }

    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/feedback/submit.php'));
    $sitePath = rtrim(dirname(dirname($scriptName)), '/');
    $pagePath = (string) ($pageParts['path'] ?? '/');
    if ($sitePath !== '' && $sitePath !== '/' && $pagePath !== $sitePath && strpos($pagePath, $sitePath . '/') !== 0) {
        throw new InvalidArgumentException('The reported page must belong to the Curriculum Portfolio.');
    }

    $netid = curriculum_feedback_current_netid();
    $ipHash = $netid === null ? curriculum_feedback_ip_hash() : null;
    if ($netid === null && curriculum_feedback_guest_rate_limited($ipHash)) {
        throw new CurriculumFeedbackRateLimitException('Too many reports were submitted recently. Please try again in an hour.');
    }

    $reportId = sprintf('%s-%s-%s-%s-%s', bin2hex(random_bytes(4)), bin2hex(random_bytes(2)), bin2hex(random_bytes(2)), bin2hex(random_bytes(2)), bin2hex(random_bytes(6)));
    $screenshot = null;
    $screenshotWarning = false;
    try {
        $screenshot = curriculum_feedback_store_screenshot($reportId);
    } catch (Throwable $error) {
        $screenshotWarning = true;
        error_log('Curriculum feedback screenshot could not be included: ' . $error->getMessage());
    }
    try {
        $statement = $elc_db->prepare('INSERT INTO curriculum_feedback_reports (id, reporter_netid, reporter_email, reporter_ip_hash, category, description, page_url, page_title, viewport, user_agent, screenshot_path, screenshot_sha256, screenshot_bytes, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'open\', NOW(), NOW())');
        if (!$statement) {
            throw new RuntimeException('The report could not be saved. Please try again.');
        }
        $emailValue = $email !== '' ? $email : null;
        $screenshotPath = $screenshot['path'] ?? null;
        $screenshotHash = $screenshot['sha256'] ?? null;
        $screenshotBytes = $screenshot['bytes'] ?? null;
        $statement->bind_param('ssssssssssssi', $reportId, $netid, $emailValue, $ipHash, $category, $description, $pageUrl, $pageTitle, $viewport, $userAgent, $screenshotPath, $screenshotHash, $screenshotBytes);
        if (!$statement->execute()) {
            throw new RuntimeException('The report could not be saved. Please try again.');
        }
        $statement->close();
    } catch (Throwable $error) {
        if (!empty($screenshot['path'])) {
            $storedPath = curriculum_feedback_storage_root() . '/' . $screenshot['path'];
            if (is_file($storedPath)) {
                @unlink($storedPath);
            }
        }
        throw $error;
    }

    return array('ok' => true, 'message' => 'Thank you. Your feedback was sent to the Curriculum Portfolio administrators.' . ($screenshotWarning ? ' The report was saved without its screenshot.' : ''));
}

function curriculum_feedback_admin_authorized()
{
    global $elc_db, $net_id;
    if (!isset($elc_db) || !($elc_db instanceof mysqli) || !isset($net_id) || trim((string) $net_id) === '') {
        return false;
    }
    $statement = $elc_db->prepare("SELECT 1 FROM User_access WHERE net_id = ? AND access = 'admin' LIMIT 1");
    if (!$statement) {
        return false;
    }
    $statement->bind_param('s', $net_id);
    $statement->execute();
    $result = $statement->get_result();
    $allowed = $result && $result->num_rows > 0;
    $statement->close();
    return $allowed;
}

function curriculum_feedback_report($id)
{
    global $elc_db;
    $statement = $elc_db->prepare('SELECT * FROM curriculum_feedback_reports WHERE id = ? LIMIT 1');
    if (!$statement) { return null; }
    $statement->bind_param('s', $id);
    $statement->execute();
    $result = $statement->get_result();
    $report = $result ? $result->fetch_assoc() : null;
    $statement->close();
    return $report ?: null;
}

function curriculum_feedback_screenshot_absolute_path(array $report)
{
    $relative = (string) ($report['screenshot_path'] ?? '');
    if (!preg_match('#^\d{4}/\d{2}/[a-f0-9-]{36}\.png$#', $relative)) { return null; }
    $root = realpath(curriculum_feedback_storage_root());
    $path = realpath(curriculum_feedback_storage_root() . '/' . $relative);
    return $root && $path && strpos($path, $root . DIRECTORY_SEPARATOR) === 0 && is_file($path) ? $path : null;
}
