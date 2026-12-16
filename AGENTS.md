# English Language Center Curriculum Portfolio

## Purpose

This PHP/MySQL site is the English Language Center curriculum portfolio. It is
primarily a teacher-facing reference for curriculum principles, level
descriptors, courses, learning outcomes, learning experiences, and course
materials.

## Access model

- Treat the public portfolio as readable without signing in. Do not describe a
  public page as login-protected merely because it contains a Login control.
- Signing in adds teacher-specific course resources and, for authorized users,
  access to the editor. It is not a prerequisite for inspecting ordinary
  portfolio content.
- Editor authorization is database-backed through `User_access` (`access =
  'admin'`). Preserve the shared authentication flow in `bootstrap.php` and
  `auth.php`; do not add local authentication bypasses, test credentials, or
  secrets to the repository.
- If privileged UI must be tested, use an authorized development account or a
  safe, documented local configuration supplied by the project owner. Never
  weaken production authorization to make testing easier.

## Architecture and source of truth

- Public entry points live at the repository root: `index.php`, `levels.php`,
  `courses.php`, `course.php`, and `learning_experience.php`.
- The editor lives in `editors/`; shared public shell code is in `content/`.
- Levels and courses are data, not a fixed site structure. The `Levels` and
  `Courses` tables (including their ordering, active state, and review tables)
  drive the public lists and editor dashboard.
- Course and level changes currently use `Courses_review`/`Levels_review` and
  backup tables before publication. Preserve this review-and-backup behavior
  when extending the editor.
- Database connection details are loaded from the private configuration outside
  this repository. Keep credentials and environment-specific values out of git.

## Product direction

The editor must support administrators adding and maintaining levels and
courses over time, not only editing the preset records. New work in this area
should:

- create both the published and review records required by the existing
  workflow;
- provide stable ordering and safe active/inactive handling;
- make new records appear naturally in public navigation, course lists, and
  editor views without hard-coded level or course names;
- retain existing course relationships, especially learning experiences and
  teacher resources; and
- use transactions, validation, prepared statements, and clear failure
  messages for multi-table writes.

## Implementation standards

- Inspect the applicable public page and editor flow before changing behavior.
  Follow the existing shared shell and UI conventions rather than introducing a
  separate layout or authentication path.
- Escape text output with `htmlspecialchars`. Rich-text fields are an explicit
  exception only where the established editor deliberately stores rendered HTML;
  protect those paths carefully.
- Use prepared statements for request-derived database values. Do not construct
  SQL from form input.
- Preserve unrelated working-tree changes. Do not modify private configuration,
  production data, or external Box/Drive resources unless the task explicitly
  authorizes it.
- For database changes, identify the exact affected records first, back up or
  use a transaction, and verify counts and the public result afterward.

## Verification

- Lint every changed PHP file with `php -l`.
- Check public behavior while signed out first, then check the signed-in/editor
  experience when the change affects it.
- Verify responsive and keyboard-accessible behavior for navigation, forms,
  dialogs, and editor controls. Do not claim a visual browser check unless one
  was actually performed.
