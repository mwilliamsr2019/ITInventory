# Security Audit

**Assessment date:** 2026-12-27

**Reviewed revision:** `39644d0`

**Assessment result:** Compliance has **not** been established. The findings below
include confirmed gaps that require remediation and further assessment.

**Subsequent remediation:** Source changes address findings 1, 2, 3, and 5
for the reviewed paths. Existing deployments require the authentication-audit
migration described in the README and must be retested after deployment.
Findings 4, 6, and 7 remain open. Audit coverage of other configuration changes,
log protection, retention, and monitoring still require assessment.

## Scope and limitations

This is a repository-focused security review of the PHP application, Python
collector, SQL schema and migrations, Docker deployment, ingestion proxy,
configuration, and available tests. It examined authentication and authorization,
sessions, logging, ingestion, uploads, deployment exposure, and selected
inventory and administrative workflows. Syntax checks covered all 40 tracked PHP
files; manual inspection and functional tests were selective and are not an
exhaustive review of every execution path or dependency.

The assessment used an isolated Docker Compose project and database, not the
production database. It did not assess the live infrastructure, client devices,
identity-provider policy, certificates in use, organizational policies, or
third-party components in depth. No independent penetration test, full
control-by-control assessment, or independent certification was performed.
Passing application tests does not establish NIST compliance.

## Standards and applicability

| Publication | How it applies |
|---|---|
| [NIST SP 1800-16](https://csrc.nist.gov/pubs/sp/1800/16/final) | A practice guide for TLS server certificate management, not a general application control baseline. Certificate inventory, ownership, issuance, renewal, revocation, key custody, and monitoring require deployment evidence. |
| [NIST SP 800-53 Rev. 5](https://csrc.nist.gov/pubs/sp/800/53/r5/upd1/final) | Catalog of security and privacy controls. Control references below indicate relevant topics, not a determination that a complete control is satisfied or deficient in every deployment. |
| [NIST SP 800-53B](https://csrc.nist.gov/pubs/sp/800/53/b/upd1/final) | Provides low, moderate, high, and privacy control baselines. The system owner must categorize the system, select and tailor the baseline, and document common and inherited controls. No baseline was selected for this review. |
| [NIST SP 800-171 Rev. 3](https://csrc.nist.gov/pubs/sp/800/171/r3/final) | Applies where specified for protecting controlled unclassified information in nonfederal systems. CUI scope, contractual applicability, and the required revision were not established. |
| [SP 800-53A Rev. 5](https://csrc.nist.gov/pubs/sp/800/53/a/r5/final) and [SP 800-171A Rev. 3](https://csrc.nist.gov/pubs/sp/800/171/a/r3/final) | Assessment procedures to use for a formal, scoped evaluation with organizational and deployment evidence. |

Mappings below are illustrative and do not imply that the cited controls are in
every applicable baseline. Organization-defined parameters and compensating
controls must be evaluated by the system owner.

## Findings

Severity reflects potential impact in a typical deployment; confidence reflects
the evidence available for the finding, not the probability of exploitation.

| # | Severity | Evidence | Finding | Confidence |
|---|---|---|---|---|
| 1 | High | `classes/User.php:341-344,360-386,408-418`; `users.php:9,235-243` | A disabled or demoted user's existing session retains its cached role and can continue accessing pages protected by that role. | 10/10 |
| 2 | Medium | `users.php:199-201,266,290-305`; `includes/functions.php:273-275` | Full user rows, including password hashes, are copied into audit records on updates and deletions. | 10/10 |
| 3 | Medium | `includes/functions.php:256-304`; `classes/Inventory.php:136,366,458`; `classes/User.php:21-60,390-399` | Some writes succeed when audit logging fails, and application login/logout events are not written to the audit log. | 9/10 |
| 4 | Medium | `api/ingest.php:20-29,43-45`; `classes/AssetIngestion.php:97-115` | Collectors share one persistent bearer token and one audit actor; a holder can submit inventory changes without individual attribution or per-collector revocation. | 9/10 |
| 5 | Medium | `classes/User.php:421-439`; `includes/functions.php:91-127`; `profile.php:55-67` | Self-service password changes enforce only minimum length, bypassing the application's other password validation rules. | 10/10 |
| 6 | Low | `test.php:1-16,47-58`; `validate.php:1-5`; `Dockerfile:17` | Unauthenticated diagnostic scripts are present in the web root and disclose application and configuration test results. | 10/10 |
| 7 | Low | `logout.php:1-10` | Logout accepts GET requests without CSRF validation, allowing a cross-site navigation to log out a user. | 10/10 |

### 1. Sessions survive role changes and account deactivation

Session creation caches the user's role. Subsequent requests validate the
session record and expiration but do not reload account status or role before
`requireRole()` uses that cached value. Some settings pages perform additional
database checks, but this is not consistently enforced. In the isolated test,
an administrator was demoted and disabled through user management, yet the
same session still received HTTP 200 from `users.php`.

**Recommendation:** Recheck active status and current authorization on every
authenticated request, or invalidate all affected sessions atomically on
deactivation and role changes. Cover local, directory, and OIDC accounts and
test privilege removal and account disablement.

**Relevant controls:** 800-53 AC-2, AC-3, AC-12; 800-171 03.01.01 and 03.01.02.

### 2. Password hashes retained in audit records

User updates and deletions load complete user rows and pass them to `logAudit`,
which serializes the values. An isolated user update confirmed that
`old_values.password_hash` was stored. This unnecessarily duplicates sensitive
credential material into logs and backups and broadens access and retention
exposure; this finding does not assume that audit logs are publicly readable.

**Recommendation:** Audit an explicit allowlist of non-secret fields. Address
existing audit records and backups under the organization's retention and
incident-handling policies, and rotate affected credentials if warranted.

**Relevant controls:** 800-53 AU-9, IA-5, SI-12; 800-171 03.03.08 and 03.05.07.

### 3. Incomplete and fail-open auditing

`logAudit()` returns false on failure, but account and inventory operations
generally ignore that result. Ingestion explicitly checks it. Login and logout
paths update session/account data but do not call `logAudit()` for those
events. External web-server or identity-provider logs may supplement this but
were not assessed. The failure behavior was identified by source inspection,
not by inducing a production logging failure.

**Recommendation:** Define auditable events and failure handling, record
successful and failed authentication and logout as appropriate, and
transactionally couple high-value changes to audit writes or apply a documented
alternative. Protect and monitor audit storage and alert on failures.

**Relevant controls:** 800-53 AU-2, AU-3, AU-5, AU-9, AU-12; 800-171 03.03.01
and 03.03.08.

### 4. Shared ingestion credential and actor

One environment-configured bearer token authenticates all collectors and
attributes writes to one configured user. Rotation of the shared token can
revoke it globally, but individual collectors cannot be independently revoked,
scoped, or distinguished by the application audit actor. A token holder can
create or update matching inventory records within the ingestion validation
rules.

**Recommendation:** Issue independently revocable, scoped credentials per
collector, establish rotation and expiration policies, and record a verified
collector identity in each audit event. Until then, protect the token and rotate
it for all collectors after suspected exposure.

**Relevant controls:** 800-53 AC-2, AC-3, IA-2, IA-5, AU-3; 800-171 03.01.01,
03.01.02, and 03.03.01.

### 5. Inconsistent self-service password validation

The password change path checks `PASSWORD_MIN_LENGTH` but does not call
`validatePassword()`, whose default rules also check maximum length and
character categories. A test account was able to set an eight-character
single-character password in the isolated deployment.

**Recommendation:** Define an organization-approved password policy and enforce
it consistently in every local-password creation and change path. Do not treat
the existing character-composition rules as universally required by NIST;
evaluate current applicable identity guidance and the organization's policy.

**Relevant controls:** 800-53 IA-5; 800-171 03.05.07.

### 6. Public diagnostic endpoints

In the isolated default app, unauthenticated requests to `test.php` and
`validate.php` returned HTTP 200 and exposed diagnostic results, including
database connectivity and installed feature checks. The impact depends on
network exposure; the default Compose app port binds to loopback. The included
ingestion proxy only forwards `/gather`.

**Recommendation:** Exclude diagnostic scripts from production images or
restrict them to CLI use, and verify that the production web server denies
them. Keep operational health checks minimal.

**Relevant controls:** 800-53 CM-7, SI-11; assess applicable 800-171 requirements.

### 7. Logout CSRF

`logout.php` destroys the session regardless of request method or CSRF token.
An isolated GET request logged out the test user. SameSite cookie settings
limit some cross-site requests but do not prevent all top-level navigations.

**Recommendation:** Require a POST with a valid CSRF token and reject other
methods. Preserve the existing logout form's token.

**Relevant controls:** 800-53 AC-12, SC-23; assess applicable 800-171 requirements.

## Selected control evidence and remaining work

| Area | Observed implementation | Status and remaining evidence |
|---|---|---|
| Access and identity | Roles, local login lockout, optional LDAP and Okta, session regeneration, and administrator checks exist. | **Gap:** finding 1. MFA/PIV enforcement depends on deployment and identity-provider configuration. Verify provisioning, approvals, revocation, and all applicable accounts. |
| Audit and accountability | Database audit records exist for inventory and user changes; ingestion rejects failed audit writes. | **Gap:** findings 2-4. Assess event coverage, reliable delivery, retention, access separation, monitoring, and incident response. |
| Session and web protections | Session cookies use HttpOnly and SameSite=Lax; form CSRF protections, prepared queries, output encoding, and security headers are present in reviewed paths. | **Partial:** secure cookies depend on HTTPS or `SESSION_COOKIE_SECURE`; findings 1 and 7 remain. Review all routes and the actual reverse-proxy configuration. |
| Ingestion and transport | The API checks a configured bearer token and validates request shape and size. The optional proxy provides TLS for `/gather`. | **Gap:** finding 4. The default UI uses loopback HTTP; the supplied proxy is not a general UI TLS proxy. Verify remote TLS termination, trust, and network restrictions for each deployment. |
| Configuration and operations | The default app port binds to loopback, and secrets are configured separately from source. | **Unassessed:** host and container hardening, database privileges, backups and restoration, vulnerability and dependency management, monitoring, and supply-chain controls. Finding 6 applies to the supplied image. |
| TLS certificate management | The optional proxy reads a certificate and private key from local files. | **Unassessed:** SP 1800-16 lifecycle practices, including certificate inventory, approved issuance, renewal, revocation, key protection, ownership, and expiry alerting. |
| Organizational and inherited controls | Cannot be established from the repository. | **Unassessed:** system categorization, CUI boundary, policies, personnel, physical security, risk assessment, supplier agreements, continuity, incident response, and inherited platform controls. |

## Verification performed

- All 40 tracked PHP files passed `php -l`.
- In the isolated container, `php validate.php` passed 119/119 checks and
  `php test.php` passed 104/104 checks. On the host, `validate.php` reported
  118/119 because the host PHP cURL extension was absent; the Docker image
  includes it.
- The isolated ingestion and location PHP integration tests passed. The Python
  suite passed 19 tests, including the web integration tests against the
  isolated app.
- Isolated checks confirmed findings 1, 2, 5, 6, and 7 as described above.
  Findings 3 and 4 are based on source inspection. None of these checks proves
  a complete control implementation.

## Recommended assessment sequence

1. Remediate and regression-test the findings, prioritizing session revocation.
2. Establish the system boundary, deployment architecture, information types,
   CUI applicability, contractual revision, and 800-53B baseline and tailoring.
3. Inventory and assign responsibility for inherited and organizational
   controls; gather policy, configuration, operational, and test evidence.
4. Assess applicable requirements using 800-53A and/or 800-171A, and review
   TLS certificate management against the relevant SP 1800-16 practices.
5. Record residual risks, owners, milestones, and independent assessment
   results. Do not assert compliance until the appropriate authority accepts
   the complete assessment.
