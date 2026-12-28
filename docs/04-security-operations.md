# Security, privacy and operations

Identity documents, bank details, pay, attendance and work reports are sensitive. Inventory purpose, access, processors, region, retention, deletion and legal basis before collecting real data. No biometric collection is required. Do not assert a deletion deadline or residency rule without review. Minimize patient/case information and assess clinic integration separately.

Encrypt sensitive fields and private objects with managed keys, least privilege and rotation; keep keys separate from database backups. Mask identifiers in ordinary views and logs. Protect data in transit and backups. Per-object authorization and short-lived downloads prevent public links. Restrict and audit exports. Apply approved retention and legal holds to backups and vendor copies; test deletion.

Require MFA for HR/admin; implement OTP expiration, throttling, replay prevention and recovery if OTP is used. No attendance device binding is required. Enforce scoped grants and separation of duties. Offboarding revokes sessions promptly. Audit changes and sensitive access with tamper-resistant storage, excluding secrets and unnecessary personal data. Review dependencies, uploads, transport, sessions, CSRF, rate limiting, injection and access control.

## Operational readiness

- Separate environments and use synthetic data. Do not commit secrets or expose them in logs.
- Monitor job failures, queues, punch failures, payroll and security events with actionable thresholds and owners. Avoid sensitive alert payloads.
- Encrypt backups, protect against deletion, define RPO/RTO and retention with owners, and test point-in-time recovery and restoration of objects and keys.
- Document deployment, migration rollback/forward, incident contacts, access revocation, evidence preservation, notification decisions and recovery. Run a tabletop exercise.
- Establish continuity for connectivity outages, payroll correction and manual fallback. Deduplicate external sends and retries.
- Obtain jurisdiction-specific legal/HR review for employment, leave, tax, records and transfers. Payroll specialists must validate each country pack and bank export. No statutory figures here are certified.
