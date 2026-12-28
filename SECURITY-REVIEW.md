# Security Review Summary

**Original review:** 2026-12-27, revision `39644d0`

**Remediation revision:** `e513ec2`

**Summary updated:** 2026-12-27, repository revision `0089b3a`

The original review identified seven findings. Four were addressed in the
reviewed paths; three remain open. The status update checks those existing
findings against the current source, not every subsequent code change. See
the [security audit](SECURITY-AUDIT.md) for detailed evidence, NIST mappings,
recommendations, and assessment limitations. **NIST compliance has not been
established.**

## Findings

Original finding numbers, severity, and confidence are retained. Remediation
status applies only to the paths described, not to an entire NIST control.

| # | Severity | Status | Current evidence | Finding and follow-up | Original confidence |
|---|---|---|---|---|---|
| 1 | High | Remediated | `classes/User.php:372-403,430-440`; `users.php:243-261` | Account activity and role are checked on authenticated requests; administrator deactivation revokes sessions. Verify external identity-provider and account-lifecycle controls. | 10/10 |
| 2 | Medium | Remediated in code and the then-current database | `includes/functions.php:256-267`; `sql/migrations/2026-12-27-authentication-audit.sql:15-20` | User audit values use an allowlist and the migration removes top-level password hashes from existing user audit values. Older backups and exports require separate handling. | 10/10 |
| 3 | Medium | Remediated for reviewed paths; residual work | `classes/Inventory.php:136,368,462`; `users.php:149-188,243-294,318-388`; `classes/User.php:347-370,405-419` | The reviewed inventory and administrator account changes roll back on audit failure, and authentication events are recorded. Complete event coverage, failed-log alerting, protection, retention, and monitoring remain to be assessed. | 9/10 |
| 4 | Medium | **Open** | `api/ingest.php:20-29,43-45`; `classes/AssetIngestion.php:97-115` | Collectors share one token and audit actor. Use individually attributable, scoped, and revocable collector credentials. | 9/10 |
| 5 | Medium | Remediated | `classes/User.php:443-475`; `profile.php:55-68`; `includes/functions.php:91-127` | Self-service password changes now use the existing validator and require an audit write. The system owner must approve the applicable password policy. | 10/10 |
| 6 | Low | **Open** | `test.php:1-16,47-58`; `validate.php:1-5`; `Dockerfile:17` | Unauthenticated diagnostic scripts are present in the web root and disclose results when reachable. Exclude them from production or restrict them to CLI use. | 10/10 |
| 7 | Low | **Open** | `logout.php:1-10` | Logout accepts GET requests without CSRF validation. Require a CSRF-protected POST and reject other methods. | 10/10 |

## Verification and limitations

- The original findings were reviewed using an isolated Docker database and
  selective source inspection; this was not an exhaustive security assessment.
- At remediation, 22 Python tests, four PHP integration tests, PHP syntax
  checks, and isolated application validation passed. Audit tests included
  simulated logging failures. The new authentication-audit migration and
  removal of legacy test password hashes were verified in isolation.
- On 2026-12-27, the then-current production database was backed up, the audit
  migration applied, and the app rebuilt. The app and database were healthy,
  the login page returned HTTP 200, and production `php validate.php` passed
  119/119 checks. A post-migration check found no top-level password hashes
  in the then-current user audit records. This does not cover older backups.
- Sign-out remains available if audit logging fails; failed audit writes are
  reported to the application error log. Other configuration changes and
  operational logging controls require further assessment.
- Live LDAP/Active Directory and Okta/PIV sign-in, identity-provider policies,
  certificate management, backup restoration, organizational controls, and
  full control-baseline applicability were not assessed.

This update is not a new penetration test, independent certification, or
complete NIST assessment. Address findings 4, 6, and 7 and the residual audit
work; then assess the selected and tailored controls against deployment and
organizational evidence.
