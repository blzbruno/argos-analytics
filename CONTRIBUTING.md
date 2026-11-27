# Contributing to Argos

Thanks for helping! Bug reports, documentation fixes, translations and code are all welcome.

- [Ways to contribute](#ways-to-contribute)
- [Development setup](#development-setup)
- [Code conventions](#code-conventions)
- [Database changes](#database-changes)
- [Tests](#tests)
- [Pull requests](#pull-requests)

## Ways to contribute

- **Report a bug:** open an issue with the steps to reproduce, what you expected and what happened. Include PHP, MySQL/MariaDB and PostgreSQL versions.
- **Suggest a feature:** open an issue describing the problem first, before the solution. Big changes are easier to merge when discussed early.
- **Security issues:** never in public issues. See [SECURITY.md](SECURITY.md).
- **Good first issues:** translating the UI (currently Portuguese only), documentation, tests.

## Development setup

Follow [docs/self-hosting.md](docs/self-hosting.md) with a local virtual host (for example `argos.localhost`), then:

```bash
composer install
cp App/Config.example.php App/Config.php   # SHOW_ERRORS = true is handy locally
./vendor/bin/phinx migrate
./vendor/bin/phinx migrate -c phinx-pg.php
php scripts/create-admin.php
php scripts/seed-demo.php                  # fake project with 30 days of events
```

To test the SDK, create an HTML page on another local host, paste the project snippet and open it in the browser.

## Code conventions

The codebase is small and deliberately framework-free. Please keep these rules:

1. **Routes** are registered only in `public/index.php`.
2. **Thin controllers.** A controller reads the request, calls one model and returns JSON or a view. Business rules, validation and queries belong in models (`App/Models`).
3. **Persistence goes through `CrudInit`** (MySQL) **or `CrudInitPg`** (PostgreSQL). Do not open PDO connections elsewhere.
   - Use `where` for simple equality filters.
   - For JOINs or complex filters, use `custom_where_query` with **named placeholders** and pass the values in `params`. Never interpolate request data into SQL.
     ```php
     $conditions['custom_where_query'] = "INNER JOIN funnels ON phases.funnel_id = funnels.id WHERE funnels.project_id = :project_id";
     $conditions['params'] = ['project_id' => $projectId];
     $rows = $this->getRows('phases', $conditions);
     ```
   - With native prepared statements, each placeholder can appear only once per query (`:term_name`, `:term_email`, not `:term` twice).
4. **No `try/catch` for flow control, no `error_log`/`var_dump`/`echo` debugging.** Let exceptions propagate: `Core\Error` logs them and renders the error page or JSON. Throw `\Exception($message, 400|401|403|404|429)` for client errors that should reach the user.
5. **Views** are Twig templates extending `daisyUI/base.html` (panel) or `Auth/layout.html` (login pages). Front-end code is plain JavaScript/jQuery, with no build step.
6. Write docblocks for public methods. Comments explain *why*, not *what*.

## Database changes

- **Never edit or delete an existing migration.** Create a new one:
  ```bash
  ./vendor/bin/phinx create AddSomethingToProjects                 # MySQL
  ./vendor/bin/phinx create -c phinx-pg.php AddSomethingToEvents   # PostgreSQL
  ```
- Implement both `up()` and `down()`.
- Every new MySQL table ends with these two columns:
  ```sql
  `created`  DATETIME DEFAULT CURRENT_TIMESTAMP,
  `modified` DATETIME NULL DEFAULT NULL
  ```
  Do not use `created_at` / `updated_at`.
- Migrations must be safe on existing installations: guard with `hasTable()` / `hasColumn()` when needed.

## Tests

```bash
composer test          # or ./vendor/bin/phpunit
```

Unit tests live in `App/Tests/UnitTests` and must not need a database. Inject a fake `CrudInit` when a class persists something (see `TwoFactorApiTest`). New pure logic (classifiers, validators, statistics) should come with tests.

## Pull requests

1. Fork, create a branch from `main` (`feat/insights-export`, `fix/funnel-timezone`…).
2. Keep the PR focused. Describe the problem, the solution and how you tested it, and add screenshots for UI changes.
3. Make sure `composer test` passes; CI runs it on every PR.
4. Use clear commit messages, for example `feat: add CSV export to insights` or `fix: keep funnel order when cloning`.

By contributing you agree that your contributions are licensed under the [MIT License](LICENSE).
