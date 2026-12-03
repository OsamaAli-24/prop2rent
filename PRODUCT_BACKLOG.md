# Prop2Rent SaaS and On-Premises Backlog

Prop2Rent runs one billing product in two forms. The hosted SaaS isolates property owners in separate workspaces. On-premises customers operate their own installation, with core billing available locally. The three product roles are installation super admin, property-owner admin and tenant.

The current app already supports landlord and tenant screens, lease records, monthly rent drafts, manual utility amounts, equal lift allocation, invoice PDFs, transfer-proof uploads, partial payments, reminders and live draft insights. The launch work carries those flows into workspace isolation and production deployments. Checked tasks have been implemented and verified.

## Release sequence

1. Build workspace isolation, role enforcement and migration rehearsal under E01. Prove access with two owners and at least two tenants.
2. Run a full billing pilot under E02–E05. Migrate one sample owner and complete a rent, utilities, lift, invoice and payment cycle.
3. Release hosted SaaS and on-premises under E06–E07. Test the same core workflow in both, including recovery. Manual payments are enough for the pilot. Provider onboarding can follow.
4. Add AI and metering under E08. Start with document extraction. Automated utility cutoff and lift button tracking are outside this backlog.

## Decisions before launch

- Confirm SaaS plans, grace periods and whether the pilot needs automated subscription collection.
- Confirm which tenants share the lift charge, how vacancy and mid-month changes are handled, and who covers any unallocated share. Preserve the current equal split as the pilot default for eligible invoices.
- Confirm supported on-premises server requirements, upgrade ownership, and whether customers need a completely disconnected installation.
- Choose the hosted payment and AI providers separately. Confirm which deployments may send documents to an external service and for how long uploaded files may be kept.

## E01 Workspace isolation and migration

Launch. Every property, tenant record, invoice and file belongs to an owner workspace.

Depends on the existing application and a migration rehearsal dataset.

### E01-01 Create and scope workspaces

As a property owner, I want one workspace for my buildings so my team can manage them together.

**Acceptance.** A user with access to two workspaces can switch explicitly. A user with access to one cannot read, write, or download records from the other, even by using a direct URL.

- [x] E01-01-T1 Add workspace and membership tables with unique membership rules.
- [ ] E01-01-T2 Require workspace context in routes, policies and database queries.
- [ ] E01-01-T3 Scope proofs, exports, cache keys and background jobs to the same workspace.

### E01-02 Migrate existing owners and records

As an existing owner, I want my current buildings and invoices available after the upgrade.

**Acceptance.** A rehearsal accounts for every building, lease, invoice, payment and attachment. Ambiguous ownership blocks cutover and produces an exception list.

- [x] E01-02-T1 Inventory ownership paths for managed and legacy records.
- [x] E01-02-T2 Build a repeatable backfill with a dry run and orphan report.
- [ ] E01-02-T3 Compare record counts, invoice totals, balances and file access before enabling enforcement.

### E01-03 Enforce the three roles

As an installation operator, I want permissions tied to a user's role and workspace.

**Acceptance.** Super admins can manage the installation. Owner admins can manage their workspaces. Tenants can only access their own records. Removing a membership revokes existing access.

- [x] E01-03-T1 Separate installation-level super admin from workspace admin and tenant membership.
- [ ] E01-03-T2 Apply policies to web routes, file downloads, exports and queued jobs.
- [ ] E01-03-T3 Add cross-workspace and cross-tenant tests for reads, writes and direct links.

## E02 Super admin and owner onboarding

Launch. Super admins can onboard and operate customers while ordinary tenant data remains private.

Depends on E01.

### E02-01 Provision an owner workspace

As a super admin, I want to create a workspace and invite its first owner admin.

**Acceptance.** An expiring, single-use invite grants access only to the intended workspace and role. Repeating provisioning does not create another workspace or owner membership.

- [x] E02-01-T1 Build workspace provisioning and lifecycle screens with audit events.
- [x] E02-01-T2 Implement invite creation, acceptance, resend and revocation.
- [x] E02-01-T3 Add an installation bootstrap command for the first super admin with no default password.

### E02-02 Manage workspace status

As a super admin, I want to see workspace health and set access status without losing customer data.

**Acceptance.** The dashboard shows workspace status and operational health. A suspension has the documented access effect and is reversible. Customer financial records stay intact.

- [x] E02-02-T1 Build workspace list, search and status detail.
- [x] E02-02-T2 Implement active and suspended modes with documented portal, export and background-job behavior.
- [x] E02-02-T3 Test suspension, reactivation and existing session behavior.

### E02-03 Authorize support access

As a property owner, I want any support access to my records to be limited and visible.

**Acceptance.** Customer content is unavailable by default to a super admin. An approved support session applies to one workspace, expires, and records the actor, reason and actions.

- [x] E02-03-T1 Implement scoped, time-limited support grants and owner-visible history.
- [x] E02-03-T2 Require a reason and explicit approval before granting access.
- [x] E02-03-T3 Record high-risk actions and test automatic expiry and revocation.

## E03 Properties leases and tenant portal

Launch. Owners can manage actual occupancy, and tenants retain their own history when they move.

Depends on E01 and E02-01.

### E03-01 Manage buildings floors and units

As an owner admin, I want to model an entire floor or individual units so billing reflects what tenants rent.

**Acceptance.** A workspace can have several buildings. A whole-floor lease conflicts with overlapping unit leases on that floor, and stable unit IDs preserve links through renames.

- [ ] E03-01-T1 Add stable unit records and migrate existing floor and room labels.
- [x] E03-01-T2 Build workspace-scoped building, floor and unit screens.
- [ ] E03-01-T3 Validate occupancy conflicts and prevent deletion of locations referenced by history.

### E03-02 Invite tenants and manage leases

As an owner admin, I want to invite a tenant and record when their tenancy starts or ends.

**Acceptance.** An invite takes the tenant to the right account. Move-out releases the location while existing invoices remain available to the prior tenant.

- [x] E03-02-T1 Reuse scoped invite flows for tenant accounts and password setup.
- [x] E03-02-T2 Connect effective-dated leases to buildings, floors or units and tenant membership.
- [ ] E03-02-T3 Verify move-in, overlapping leases, transfer and move-out across billing periods.

### E03-03 View and download private history

As a tenant, I want to see my active lease, past invoices and payments in one place.

**Acceptance.** The portal shows my own current and historical leases, balances and receipts. I can download my invoice PDF. Another tenant's invoice and proof are inaccessible.

- [x] E03-03-T1 Update portal queries and invoice PDFs for lease and workspace context.
- [ ] E03-03-T2 Show balances by invoice and currency, with mobile-friendly filters.
- [x] E03-03-T3 Test historical access after a move and access to the same URL from other accounts.

## E04 Rent utilities and shared lift billing

Launch. Owners can close a billing cycle without hardware.

Depends on E01 and E03.

### E04-01 Prepare recurring rent drafts

As an owner admin, I want monthly rent drafts based on lease terms so I can review exceptions.

**Acceptance.** An eligible lease produces one draft per month, retries create no duplicates, and an approved rent adjustment is traceable. Short months honor the documented due-day rule.

- [x] E04-01-T1 Move the existing draft generator and scheduler into a workspace-scoped job.
- [ ] E04-01-T2 Keep lease terms and billed values distinct and record adjustment reasons.
- [ ] E04-01-T3 Test reruns, month boundaries, missing leases and mid-month handling.

### E04-02 Enter utility charges and split lift cost

As an owner admin, I want to enter utility charges and a single lift electricity total so the app can calculate each share.

**Acceptance.** Missing amounts are distinct from explicit zero. The lift shares sum to the entered total under the configured eligibility rule. Tenants can see the lift line separately from maintenance.

- [x] E04-02-T1 Carry forward draft saving, live previews and rule-based billing insights.
- [x] E04-02-T2 Add manual start and end meter readings with a rate, alongside direct amount entry.
- [x] E04-02-T3 Record eligible shares, rounding and the allocation inputs on published invoices.

### E04-03 Publish and correct invoices

As an owner admin, I want to approve a billing cycle and correct mistakes while preserving an audit trail.

**Acceptance.** Drafts are private. Publishing makes each invoice visible once and queues a notice when configured. Corrections retain the original record and have a reason.

- [x] E04-03-T1 Revalidate draft inputs and eligibility in the publish transaction.
- [x] E04-03-T2 Reuse the confirmation screen, invoice PDF and notification queue.
- [x] E04-03-T3 Add credit or adjustment records and verify audit history and balance recalculation.

## E05 Collections and overdue handling

Launch for manual payments, then integrations. Owners can verify payments and follow up on overdue balances.

Depends on E04.

### E05-01 Verify transfer proofs and partial payments

As an owner admin, I want to reconcile tenant transfers with invoices so the ledger reflects money received.

**Acceptance.** The tenant can upload private proof. An owner can accept or reject it with a reason and record a partial payment. A repeated reference does not credit the invoice twice.

- [x] E05-01-T1 Move proofs and payments to workspace-scoped private storage and policies.
- [x] E05-01-T2 Add proof review outcomes, receipt details and correction or reversal records.
- [ ] E05-01-T3 Test duplicate submissions, concurrent reviews, partial payments and wrong amounts.

### E05-02 Send notices and review overdue balances

As a tenant, I want clear reminders that reflect what I actually owe.

**Acceptance.** Overdue notices follow the workspace schedule. Disputed or pending items follow a review policy. Staff can see notice history and failed deliveries.

- [ ] E05-02-T1 Scope templates, timezone, mail settings and reminder jobs by workspace.
- [x] E05-02-T2 Add notice history, dispute holds and an overdue review queue.
- [x] E05-02-T3 Test duplicate scheduling, delivery failures and a payment received before a reminder runs.

### E05-03 Connect bank or payment provider reconciliation

As an owner admin, I want provider transactions to match open invoices so I can verify payments faster.

**Acceptance.** Only verified provider events can post an eligible payment. Duplicate or unmatched events go through controlled handling. Manual payment remains available.

- [ ] E05-03-T1 Select a provider and define its events, credentials and settlement reports.
- [ ] E05-03-T2 Implement signature validation, event deduplication and invoice matching.
- [ ] E05-03-T3 Test out-of-order events, reversals and settlement discrepancies.

## E06 Hosted SaaS release

Launch. Prop2Rent can run a shared hosted service with isolated customer workspaces.

Depends on E01–E05 core paths.

### E06-01 Deploy and operate the hosted service

As a SaaS operator, I want repeatable deployments and a way to recover customer data.

**Acceptance.** A clean environment can deploy the app and run workers and schedules. A backup restores database records and attachments. Operational alerts identify failed jobs without exposing tenant documents.

- [ ] E06-01-T1 Package the web app, worker, scheduler, database and private storage configuration.
- [ ] E06-01-T2 Set up release checks, environment secrets, monitoring and backup automation.
- [ ] E06-01-T3 Rehearse restoration and an upgrade with two isolated sample workspaces.

### E06-02 Manage Prop2Rent subscriptions

As a super admin, I want to manage customer access by plan and subscription status.

**Acceptance.** A workspace shows its plan and status. Changes apply once and follow a defined grace policy. Subscription billing remains separate from tenant rental invoices.

- [ ] E06-02-T1 Define launch plans, trial or grace behavior and entitlement checks.
- [ ] E06-02-T2 Build owner subscription and operator management screens.
- [ ] E06-02-T3 Support manual assignment for the pilot and add provider webhooks only if automated SaaS billing is required at launch.

## E07 On-premises release

Launch. Customers can run the same product on their own infrastructure and operate core billing locally.

Depends on E01–E05 core paths.

### E07-01 Install and configure a local instance

As an on-premises operator, I want to install the app on my server and bootstrap my own super admin.

**Acceptance.** A fresh install can create a workspace, publish invoices and record manual payments with SaaS endpoints blocked. Optional email, payment and AI integrations are individually configurable.

- [ ] E07-01-T1 Publish a versioned deployment bundle with persistent database and file storage.
- [ ] E07-01-T2 Build documented bootstrap and health checks for the local installation.
- [ ] E07-01-T3 Test a fresh install with outbound access blocked and a local file and database backup.

### E07-02 Upgrade and restore an installation

As an on-premises operator, I want a predictable upgrade and recovery process.

**Acceptance.** A documented upgrade preserves roles, invoices and proof files. A tested restore recovers the database and files together while keeping local configuration.

- [ ] E07-02-T1 Ship version checks, preflight validation and migration instructions.
- [ ] E07-02-T2 Document backups, rollback or restoration, secrets and supported versions.
- [ ] E07-02-T3 Rehearse an upgrade and recovery using a populated local instance.

## E08 AI and metering extensions

Later, after the core release. Reduce manual entry and give staff and tenants explanations backed by their own records.

Depends on E01 through E05 and deployment configuration.

### E08-01 Extract utility bills and meter photos

As an owner admin, I want draft suggestions from documents so I can spend less time typing amounts.

**Acceptance.** Suggested dates, totals or readings show their source. A reviewer can correct or discard them, and published amounts require approval.

- [ ] E08-01-T1 Build private uploads and a configurable extraction provider.
- [ ] E08-01-T2 Map suggestions to draft fields with source evidence and validation.
- [ ] E08-01-T3 Evaluate against representative bills and meter photos and preserve manual entry.

### E08-02 Explain bills in Urdu and English

As a tenant, I want to ask why my bill changed so I can understand what I owe.

**Acceptance.** The assistant answers from my authorized invoice records and points to specific line items. It indicates when it lacks the information to answer.

- [ ] E08-02-T1 Implement a read-only, authorization-scoped invoice retrieval interface.
- [ ] E08-02-T2 Build the bilingual explanation panel with invoice references.
- [ ] E08-02-T3 Test charge attribution, insufficient data and isolation across tenants and workspaces.

### E08-03 Import meter readings and spot anomalies

As an owner admin, I want meter readings to populate drafts and surface unusual usage patterns.

**Acceptance.** A one-unit read-only pilot matches manual readings for a full billing cycle. Offline, repeated or reset readings are handled explicitly. Alerts show the evidence and prompt review.

- [ ] E08-03-T1 Validate one exact Tuya model or wired Modbus meter and document its measured values.
- [ ] E08-03-T2 Build normalized meter assignments and reading ingestion with duplicate handling.
- [ ] E08-03-T3 Add anomaly review and compare automated drafts against the manual billing record.

## First implementation slice

Start with E01-01 and E01-03 for one building and one private invoice download. Seed two owner workspaces and verify the same action succeeds for the right owner and fails for the other. Then run E01-02 on a copy of the existing data before routing all billing through the workspace boundary.
