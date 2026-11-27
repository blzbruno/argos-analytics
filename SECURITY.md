# Security policy

## Supported versions

Security fixes are released for the latest version on the `main` branch.

## Reporting a vulnerability

**Please do not open public issues for security problems.**

Report vulnerabilities privately through GitHub: open the repository's **Security** tab and click **Report a vulnerability**. Include:

- the affected version or commit;
- steps to reproduce, or a proof of concept;
- the impact you expect (data exposure, privilege escalation…).

You will get an acknowledgement within 5 business days. We will keep you updated while the fix is prepared, and credit you in the release notes unless you prefer otherwise.

## Scope

In scope: this repository's code, the default configuration, and the JavaScript SDK served by `/tag/{key}.js`.

Out of scope: issues that require a misconfigured server (for example, a document root that is not `public/`), `SHOW_ERRORS = true` in production, or outdated dependencies with no exploitable path in Argos.

## Hardening checklist for operators

- Serve only the `public/` directory, over HTTPS.
- Keep `SHOW_ERRORS = false` in production.
- Use long random values for `JWT_SECRET_KEY` and `CRON_TOKEN`, and keep `App/Config.php` out of version control.
- Keep `TWO_FACTOR_REQUIRED = true`.
- Restrict database users to the Argos databases.
