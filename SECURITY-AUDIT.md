# Security Audit

**Original assessment:** 2026-12-27, revision `39644d0`

**Remediation review:** 2026-12-27, application revision `e513ec2`

**Result:** NIST compliance has **not** been established. The original review
identified seven findings: four have been addressed for the reviewed paths,
and three remain open. Other application, infrastructure, and organizational
controls still require assessment.

## Scope and limitations

The original repository-focused review examined selected PHP and Python code,
authentication, authorization, sessions, logging, ingestion, uploads, SQL,
Docker configuration, and tests. The remediation review checked the changes
made after that assessment and their isolated test results. Neither review
examined every execution path, dependency, infrastructure component, or
organizational control.

The assessment is not an independent penetration test, a complete
control-by-control assessment, or a certification. Live LDAP/Active Directory
and Okta/PIV authentication, identity-provider policies, certificate
management, and the complete production infrastructure were not assessed.
Passing tests and implementing individual safeguards do not establish NIST
compliance.

## Standards and applicability

| Publication | Applicability |
|---|---|
| [NIST SP 1800-16](https://csrc.nist.gov/pubs/sp/1800/16/final) | TLS server certificate management practice guide, not a general application baseline. Certificate inventory, issuance, renewal, revocation, key custody, and monitoring require deployment evidence. |
| [NIST SP 800-53 Rev. 5](https://csrc.nist.gov/pubs/sp/800/53/r5/upd1/final) | Security and privacy control catalog. The mappings below identify relevant topics, not a determination that a complete control is satisfied. |
| [NIST SP 800-53B](https://csrc.nist.gov/pubs/sp/800/53/b/upd1/final) | Low, moderate, high, and privacy control baselines. The system owner must categorize the system, select and tailor a baseline, and document inherited controls. No baseline was selected here. |
| [NIST SP 800-171 Rev. 3](https://csrc.nist.gov/pubs/sp/800/171/r3/final) | Requirements for protecting controlled unclassified information in nonfederal systems where applicable. CUI scope, contractual applicability, and the required revision have not been established. |
| [SP 800-53A Rev. 5](https://csrc.nist.gov/pubs/sp/800/53/a/r5/final) and [SP 800-171A Rev. 3](https://csrc.nist.gov/pubs/sp/800/171/a/r3/final) | Assessment procedures for a formal, scoped evaluation using application, organizational, and deployment evidence. |

Control mappings are illustrative; they do not imply that a control is in the
applicable baseline or that its organization-defined parameters are satisfied.

## Findings and status

Finding numbers and original severity ratings are retained from the initial
review. Remediation status applies only to the described application paths.

| # | Severity | Status | Finding |
|---|---|---|---|
| 1 | High | Remediated | Disabled or demoted users retained session privileges. |
| 2 | Medium | Remediated in current database and code | User audit records retained password hashes. Older backups remain a separate concern. |
| 3 | Medium | Remediated for reviewed paths; residual audit work | Some audited writes ignored logging failures, and application login/logout events were not recorded. |
| 4 | Medium | **Open** | Collectors share one ingestion credential and audit actor. |
| 5 | Medium | Remediated | Self-service password changes bypassed existing validation rules. |
| 6 | Low | **Open** | Unauthenticated diagnostic scripts are present in the web root. |
| 7 | Low | **Open** | Logout accepts GET requests without CSRF validation. |

### 1. Session privileges after account changes — remediated

`classes/User.php:372-403` now checks the session against the current active
account and refreshes the session role from the database on authenticated
requests. `users.php:243-261` revokes all sessions when an administrator
disables an account, within the account-update transaction. Demoted users retain
their session but receive their current role; disabled users must sign in again
after reactivation.

Isolated tests exercised multiple sessions, role demotion and promotion,
deactivation, reactivation, and rollback of a failed account update. Direct
database deactivation was also checked at the next request.

**Remaining assessment:** Verify all provisioning and revocation processes,
including external identity providers and account changes outside the
application. MFA and PIV depend on deployment policy.

**Relevant controls:** 800-53 AC-2, AC-3, AC-12; 800-171 03.01.01 and 03.01.02.

### 2. Password hashes in user audit records — remediated

`includes/functions.php:256-267` limits user audit values to an allowlist that
excludes password hashes. The migration
`sql/migrations/2026-12-27-authentication-audit.sql:15-20` removes top-level
`password_hash` fields from existing user audit values. Isolated tests verified
both new-record filtering and migration redaction.

The migration was applied to the then-current Compose deployment on
2026-12-27 after a database backup; a post-migration count found no remaining
top-level password-hash fields in user audit values. Existing backups and
exports are not modified by the migration. Handle them under the applicable
retention and incident-response policies and rotate credentials if warranted.

**Relevant controls:** 800-53 AU-9, IA-5, SI-12; 800-171 03.03.08 and 03.05.07.

### 3. Incomplete and fail-open auditing — reviewed paths remediated

Inventory insert, update, and delete operations now reject failed audit
writes within their transactions (`classes/Inventory.php:136,368,462`).
Administrator user creation, modification, deletion, and password reset also
roll back when audit logging fails (`users.php:149-188,243-294,318-388`).
Ingestion already checked its audit result.

`authentication_audit_log` records application sign-in successes and failures,
sign-outs, and local password changes. A successful sign-in or local password
change requires its audit write; sign-out remains possible if logging fails,
with errors sent to the application error log (`classes/User.php:347-370,
405-419,443-475`; `includes/functions.php:316-332`). The audit migration creates
the new table for existing installations.

Isolated fault-injection tests verified rollback for the listed account and
inventory operations, rejection of an unaudited sign-in and password change,
and successful sign-out during an audit outage. **Residual work:** logging
failures during failed sign-ins or sign-out fall back to the error log; some
other configuration changes are not covered by these fixes. Event coverage,
error-log alerting, audit protection, separation of duties, retention, review,
and monitoring still require assessment and operational controls.

**Relevant controls:** 800-53 AU-2, AU-3, AU-5, AU-9, AU-12; 800-171 03.03.01
and 03.03.08.

### 4. Shared ingestion credential and actor — open

`api/ingest.php:20-29,43-45` uses one environment-configured bearer token and
one configured database actor for all collectors. A holder can submit inventory
changes within validation rules, while application audit records cannot
independently identify, scope, or revoke individual collectors. Global token
rotation remains possible.

**Recommendation:** Use independently revocable, scoped collector credentials
and record a verified collector identity. Protect and rotate the shared token
until an alternative is implemented.

**Relevant controls:** 800-53 AC-2, AC-3, IA-2, IA-5, AU-3; 800-171 03.01.01,
03.01.02, and 03.03.01.

### 5. Inconsistent self-service password validation — remediated

`classes/User.php:443-475` now applies the existing password validator to
self-service changes and requires an audit write for a successful change.
`profile.php` describes the policy, and administrator-generated temporary
passwords satisfy the current composition rules. Isolated PHP and web tests
confirmed that a weak password is rejected and a compliant password works.

**Remaining assessment:** The system owner must approve and maintain the
password policy. The application's composition rules should not be represented
as universally required by NIST; evaluate current applicable identity guidance.

**Relevant controls:** 800-53 IA-5; 800-171 03.05.07.

### 6. Public diagnostic endpoints — open

`test.php` and `validate.php` are copied into the application web root by
`Dockerfile:17`. The original isolated assessment received HTTP 200 without
authentication and observed diagnostic results. Exposure depends on network
configuration: the default app port binds to loopback and the included
ingestion proxy only forwards `/gather`.

**Recommendation:** Exclude these scripts from production images or restrict
them to CLI use, and verify web-server denial.

**Relevant controls:** 800-53 CM-7, SI-11; assess applicable 800-171 requirements.

### 7. Logout CSRF — open

`logout.php:1-10` destroys the session without checking request method or CSRF
token. The original isolated test confirmed logout through GET. SameSite cookie
settings limit some cross-site requests but not all top-level navigations.

**Recommendation:** Require a POST with a valid CSRF token and reject other
methods.

**Relevant controls:** 800-53 AC-12, SC-23; assess applicable 800-171 requirements.

## Selected control evidence and remaining work

| Area | Observed implementation | Remaining evidence or gap |
|---|---|---|
| Access and identity | Roles, local login lockout, active-account and current-role checks, session regeneration, and optional LDAP/Okta. | Validate provisioning, external identity-provider policy, MFA/PIV, and account lifecycle procedures. |
| Audit and accountability | User and inventory audit records, authentication events, audit-failure handling, and user-field redaction for the reviewed paths. | Findings 3 and 4 have residual or open work. Assess complete event coverage, failed-log delivery, protection, retention, monitoring, and incident response. |
| Sessions and web protections | HttpOnly and SameSite=Lax cookies, form CSRF protections, prepared queries, output encoding, and security headers in reviewed paths. | Finding 7 remains. Secure cookies depend on HTTPS or `SESSION_COOKIE_SECURE`; review all routes and proxy configuration. |
| Ingestion and transport | Bearer authentication, request validation, and an optional TLS ingestion proxy. | Finding 4 remains. The default UI uses loopback HTTP; the supplied proxy only forwards `/gather`. Verify remote TLS termination, trust, and network restrictions. |
| Configuration and operations | The default app port binds to loopback and secrets are configured separately from source. | Finding 6 remains. Host and container hardening, backup restoration, dependency management, and supply-chain controls were not comprehensively assessed. |
| TLS certificate management | The optional proxy reads a certificate and private key from local files. | Certificate inventory, issuance, renewal, revocation, key protection, ownership, and expiry alerting under SP 1800-16 are unassessed. |
| Organizational and inherited controls | Cannot be established from the repository. | System categorization, CUI boundary, policies, personnel, physical security, risk assessment, continuity, incident response, and inherited platform controls are unassessed. |

## Verification and deployment record

- The original review checked all 40 then-tracked PHP files for syntax and
  reproduced findings 1, 2, 5, 6, and 7 in an isolated deployment.
- After remediation, PHP syntax checks passed, 22 Python tests passed, and the
  isolated audit/password, session authorization, ingestion, and location PHP
  integration tests passed. The audit tests included simulated logging outages.
- In isolated Docker, `php validate.php` passed 119/119 checks and
  `php test.php` passed 104/104 checks. An existing-schema migration test
  verified audit-table creation and legacy test-data redaction.
- On 2026-12-27, the then-current Compose database was backed up, the audit
  migration applied, and the app container rebuilt. The app and database
  reported healthy; the login page returned HTTP 200, and an unauthenticated
  ingestion-proxy request returned HTTP 401. The deployed application files
  checked matched the workspace, and production `php validate.php` passed
  119/119 checks. These checks did not verify live LDAP/Okta sign-in, a backup
  restoration, or TLS certificate trust.

## Recommended assessment sequence

1. Address open findings 4, 6, and 7, and evaluate the residual audit work.
2. Establish the system boundary, deployment architecture, information types,
   CUI applicability, contractual revision, and 800-53B baseline and tailoring.
3. Assign inherited and organizational controls and gather policy,
   configuration, operational, and test evidence.
4. Assess applicable requirements using 800-53A and/or 800-171A, and review
   certificate management against relevant SP 1800-16 practices.
5. Record residual risks, owners, milestones, and independent results. Do not
   assert compliance until the appropriate authority accepts the assessment.
