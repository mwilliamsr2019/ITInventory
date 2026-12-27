# Security Review Summary

Reviewed revision `39644d0` on 2026-12-27. See the
[security audit](SECURITY-AUDIT.md) for evidence, recommendations, testing,
NIST mappings, and assessment limitations. Compliance has not been established.

Subsequent source changes address findings 1, 2, 3, and 5 for the reviewed
paths; deploying them to an existing database requires the migration documented
in the README. Findings 4, 6, and 7 remain open. Other audit coverage and
operational controls require further assessment.

| # | Severity | Evidence | Finding | Confidence |
|---|---|---|---|---|
| 1 | High | `classes/User.php:341-344,360-386,408-418`; `users.php:9,235-243` | Existing sessions retain cached privileges after account deactivation or demotion. Recheck account status and current roles or revoke affected sessions. | 10/10 |
| 2 | Medium | `users.php:199-201,266,290-305`; `includes/functions.php:273-275` | User updates and deletions copy password hashes into audit records. Log an explicit allowlist of non-secret fields. | 10/10 |
| 3 | Medium | `includes/functions.php:256-304`; `classes/Inventory.php:136,366,458`; `classes/User.php:21-60,390-399` | Some writes ignore audit failures, and application login/logout events are missing from the audit log. Define event coverage and reliable failure handling. | 9/10 |
| 4 | Medium | `api/ingest.php:20-29,43-45`; `classes/AssetIngestion.php:97-115` | Collectors share one bearer token and audit actor, preventing individual attribution and revocation. Use scoped, independently revocable collector credentials. | 9/10 |
| 5 | Medium | `classes/User.php:421-439`; `includes/functions.php:91-127`; `profile.php:55-67` | Self-service password changes bypass the application's additional password validation rules. Enforce an approved policy consistently. | 10/10 |
| 6 | Low | `test.php:1-16,47-58`; `validate.php:1-5`; `Dockerfile:17` | Unauthenticated diagnostic endpoints expose application test results when reachable. Exclude them from production or restrict them to CLI. | 10/10 |
| 7 | Low | `logout.php:1-10` | Logout accepts GET requests without CSRF validation. Require a CSRF-protected POST. | 10/10 |

The assessment used an isolated Docker database. All tracked PHP files passed
syntax checks, the container validation and functional checks passed, and the
isolated integration and Python suites passed. Manual inspection and tests were
selective; deployment and organizational controls remain unassessed.
