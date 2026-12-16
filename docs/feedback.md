# Curriculum feedback reports

The shared cougar feedback widget appears on pages that use the Curriculum shared footer. Reports can be submitted by visitors and signed-in users. Screenshots are opt-in and are reviewed before sending.

## Setup

Apply `migrations/001_feedback_reports.sql` to the Curriculum database. The report table is separate from curriculum content and review tables.

Screenshots are stored outside the web root. The default location is `private-storage/curriculum-feedback` beside the `Web` directory. Set `CURRICULUM_FEEDBACK_STORAGE_ROOT` to an absolute private directory when the deployment uses a different layout. Create it writable by the web server, with private permissions (directories `0700`, images `0600`).

Schedule `php scripts/purge_feedback_attachments.php` daily. It removes screenshots 90 days after a report is resolved or dismissed while retaining the report text and status.

## Review

Curriculum administrators with `User_access.access = 'admin'` can review reports from the account menu's **Feedback reports** link or `/editors/feedback.php`. The queue retains reports by status and serves screenshots through an admin-checked endpoint.

To verify deployment, submit a text-only report and one report with a screenshot, confirm both appear in the queue, confirm a non-admin cannot open the queue or retrieve an image, resolve one report, and run the purge script only after the retention period has elapsed.
