<?php
require_once __DIR__ . '/../bootstrap.php';
require_once (getenv('APP_PRIVATE_ROOT') ? rtrim(trim((string) getenv('APP_PRIVATE_ROOT')), '/') : dirname(__DIR__, 2) . '/private-config') . '/connectFiles/connect_cis.php';
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../includes/feedback.php';

if (!curriculum_feedback_admin_authorized()) {
    http_response_code(403);
    exit('You do not have access to this page.');
}

$statusFilter = trim((string) ($_GET['status'] ?? 'open'));
if ($statusFilter !== 'all' && !array_key_exists($statusFilter, curriculum_feedback_statuses())) {
    $statusFilter = 'open';
}
$id = trim((string) ($_GET['id'] ?? ''));
$report = $id !== '' ? curriculum_feedback_report($id) : null;
$notice = '';
$errorMessage = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $token = trim((string) ($_POST['csrf_token'] ?? ''));
    if ($token === '' || !hash_equals(curriculum_feedback_csrf_token(), $token)) {
        $errorMessage = 'This form expired. Reload the page and try again.';
    } else {
        $reportId = trim((string) ($_POST['report_id'] ?? ''));
        $newStatus = trim((string) ($_POST['status'] ?? ''));
        $notes = trim((string) ($_POST['admin_notes'] ?? ''));
        $existingReport = curriculum_feedback_report($reportId);
        if (!$existingReport || !array_key_exists($newStatus, curriculum_feedback_statuses())) {
            $errorMessage = 'The report or status could not be found.';
        } else {
            global $elc_db, $net_id;
            $resolvedAt = in_array($newStatus, array('resolved', 'dismissed'), true)
                ? (!empty($existingReport['resolved_at']) ? $existingReport['resolved_at'] : date('Y-m-d H:i:s'))
                : null;
            $statement = $elc_db->prepare('UPDATE curriculum_feedback_reports SET status = ?, admin_notes = ?, reviewed_by_netid = ?, resolved_at = ?, updated_at = NOW() WHERE id = ?');
            if ($statement) {
                $statement->bind_param('sssss', $newStatus, $notes, $net_id, $resolvedAt, $reportId);
                if ($statement->execute()) {
                    $notice = 'Report updated.';
                    $id = $reportId;
                    $report = curriculum_feedback_report($id);
                } else {
                    $errorMessage = 'The report could not be updated.';
                }
                $statement->close();
            } else {
                $errorMessage = 'The report could not be updated.';
            }
        }
    }
}

$reports = array();
$sql = 'SELECT id, reporter_netid, reporter_email, category, description, page_url, page_title, screenshot_path, status, created_at FROM curriculum_feedback_reports';
if ($statusFilter !== 'all') {
    $statement = $elc_db->prepare($sql . ' WHERE status = ? ORDER BY created_at DESC LIMIT 100');
    if ($statement) {
        $statement->bind_param('s', $statusFilter);
        $statement->execute();
        $result = $statement->get_result();
        while ($result && ($row = $result->fetch_assoc())) { $reports[] = $row; }
        $statement->close();
    }
} else {
    $result = $elc_db->query($sql . ' ORDER BY created_at DESC LIMIT 100');
    while ($result && ($row = $result->fetch_assoc())) { $reports[] = $row; }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Feedback Reports | Curriculum Portfolio</title>
    <?php require_once dirname(__DIR__) . '/content/shared-shell.php'; ?>
    <link href="<?php echo shared_ui_asset_url('theme.css'); ?>" rel="stylesheet">
    <link href="../style.css" rel="stylesheet">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<?php curriculum_render_editor_header(array('home_path_prefix' => '..', 'editor_path_prefix' => '')); ?>
<main id="main-content" class="container portfolio-main">
    <section class="hero-card portfolio-hero content-card-spotlight">
        <h1 class="portfolio-title">Feedback Reports</h1>
        <p class="portfolio-subtitle">Review reports sent from the cougar feedback button.</p>
    </section>
    <?php if ($notice !== '') { ?><p class="alert alert-success" role="status"><?php echo curriculum_feedback_escape($notice); ?></p><?php } ?>
    <?php if ($errorMessage !== '') { ?><p class="alert alert-danger" role="alert"><?php echo curriculum_feedback_escape($errorMessage); ?></p><?php } ?>

    <?php if ($report) { ?>
        <section class="content-card mb-4">
            <a href="feedback.php">Back to report list</a>
            <h2 class="mt-3"><?php echo curriculum_feedback_escape($report['page_title'] ?: 'Report'); ?></h2>
            <dl class="feedback-report-details">
                <dt>Submitted</dt><dd><?php echo curriculum_feedback_escape($report['created_at']); ?></dd>
                <dt>Category</dt><dd><?php echo curriculum_feedback_escape(curriculum_feedback_categories()[$report['category']] ?? $report['category']); ?></dd>
                <dt>Reporter</dt><dd><?php echo curriculum_feedback_escape($report['reporter_netid'] ?: ($report['reporter_email'] ?: 'Anonymous')); ?></dd>
                <dt>Page</dt><dd><a href="<?php echo curriculum_feedback_escape($report['page_url']); ?>"><?php echo curriculum_feedback_escape($report['page_url']); ?></a></dd>
                <dt>Viewport</dt><dd><?php echo curriculum_feedback_escape($report['viewport']); ?></dd>
                <dt>Browser</dt><dd><?php echo curriculum_feedback_escape($report['user_agent']); ?></dd>
                <dt>Report</dt><dd><?php echo nl2br(curriculum_feedback_escape($report['description'])); ?></dd>
            </dl>
            <?php if (curriculum_feedback_screenshot_absolute_path($report)) { ?>
                <h3>Screenshot</h3>
                <img class="feedback-admin-screenshot" src="feedback_screenshot.php?id=<?php echo rawurlencode($report['id']); ?>" alt="Screenshot submitted with this report">
            <?php } ?>
            <form method="post" class="mt-4">
                <input type="hidden" name="csrf_token" value="<?php echo curriculum_feedback_escape(curriculum_feedback_csrf_token()); ?>">
                <input type="hidden" name="report_id" value="<?php echo curriculum_feedback_escape($report['id']); ?>">
                <label class="form-label" for="report-status">Status</label>
                <select class="form-select" id="report-status" name="status">
                    <?php foreach (curriculum_feedback_statuses() as $key => $label) { ?><option value="<?php echo curriculum_feedback_escape($key); ?>" <?php echo $report['status'] === $key ? 'selected' : ''; ?>><?php echo curriculum_feedback_escape($label); ?></option><?php } ?>
                </select>
                <label class="form-label mt-3" for="report-notes">Admin notes</label>
                <textarea class="form-control" id="report-notes" name="admin_notes" rows="4"><?php echo curriculum_feedback_escape($report['admin_notes']); ?></textarea>
                <button class="btn btn-byu mt-3" type="submit">Save report</button>
            </form>
        </section>
    <?php } elseif ($id !== '') { ?><p class="alert alert-warning">That report could not be found.</p><?php } ?>

    <section class="content-card">
        <nav class="feedback-filter-links" aria-label="Report status">
            <?php foreach (array('open' => 'Open', 'in_review' => 'In review', 'resolved' => 'Resolved', 'dismissed' => 'Dismissed', 'all' => 'All') as $key => $label) { ?>
                <a href="feedback.php?status=<?php echo rawurlencode($key); ?>" <?php echo $statusFilter === $key ? 'aria-current="page"' : ''; ?>><?php echo curriculum_feedback_escape($label); ?></a>
            <?php } ?>
        </nav>
        <?php if (!$reports) { ?><p class="mt-3">No reports in this view.</p><?php } else { ?>
        <div class="table-responsive mt-3">
            <table class="table align-middle">
                <thead><tr><th>Submitted</th><th>Category</th><th>Page</th><th>Report</th><th>Status</th></tr></thead>
                <tbody><?php foreach ($reports as $row) { ?>
                    <tr>
                        <td><a href="feedback.php?id=<?php echo rawurlencode($row['id']); ?>&amp;status=<?php echo rawurlencode($statusFilter); ?>"><?php echo curriculum_feedback_escape($row['created_at']); ?></a></td>
                        <td><?php echo curriculum_feedback_escape(curriculum_feedback_categories()[$row['category']] ?? $row['category']); ?></td>
                        <td><?php echo curriculum_feedback_escape($row['page_title'] ?: $row['page_url']); ?></td>
                        <td><?php echo curriculum_feedback_escape(substr($row['description'], 0, 140)); ?></td>
                        <td><?php echo curriculum_feedback_escape(curriculum_feedback_statuses()[$row['status']] ?? $row['status']); ?></td>
                    </tr>
                <?php } ?></tbody>
            </table>
        </div><?php } ?>
    </section>
</main>
<?php curriculum_render_footer(array('path_prefix' => '..', 'include_bootstrap_bundle' => false)); ?>
</body>
</html>
