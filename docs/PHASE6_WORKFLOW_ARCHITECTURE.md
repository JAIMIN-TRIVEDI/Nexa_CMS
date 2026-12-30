# Nexa Studio — Phase 6 Workflow Architecture

**Document:** PHASE6_WORKFLOW_ARCHITECTURE.md  
**Phase:** 6 — Draft, Review, Approval and Publishing  
**Tickets:** PH6-01 through PH6-10  
**Status:** Phase 6 implemented with Phase 7 security review and local verification

**Version:** 1.2

**Authority:** Nexa Studio project architecture

---

## 1. Purpose and scope

This document defines the architecture, workflow lifecycle, permissions,
data relationships, publication invariants, API contracts and acceptance
criteria for Phase 6.

Phase 6 introduces controlled content publication without replacing the
existing WordPress CMS, page builder, account system or Next.js frontend.

PH6-01 defined architecture only. It did not authorize database
migrations, application code changes, capability grants or publication.

## 2. Architectural authority

WordPress remains the authority for:

- User accounts and authentication.
- Native page identity and page records.
- Administrative account management.
- Existing page-level editor assignments.
- WordPress publication status.

The Nexa CMS plugin becomes the authority for:

- Working draft persistence.
- Immutable structured-content revisions.
- Workflow state and transitions.
- Revision-bound review and approval.
- Publisher authorization.
- Publication and withdrawal orchestration.
- Workflow audit events.

Next.js remains the public presentation layer.

Next.js must never become an independent workflow, approval,
authentication or publication authority.

The existing `_nexa_sections` and `_nexa_schema_version` metadata
must no longer be the mutable working-draft storage for the Phase 6
public publication path.

## 3. Core architecture decisions

1. Maintain one mutable working draft per WordPress page.
2. Submission creates a new immutable revision snapshot.
3. Submitted revisions cannot be edited or overwritten.
4. Reviewers review a specific revision identity.
5. Approval binds to the exact revision ID and content hash.
6. Publication requires a valid approval for the exact revision.
7. Publication cannot silently substitute a newer draft or revision.
8. Draft saves never modify the public content projection.
9. Public responses read the published revision, not working-draft data.
10. Withdrawal preserves historical revisions and audit events.
11. Restoration requires explicit authorization and an eligible
    previously published revision.
12. Every successful workflow transition records an audit event.
13. Failed transitions must not partially modify workflow state.
14. All write operations enforce authorization on the server.
15. Existing editor permissions must not acquire reviewer or publisher
    privileges automatically.

## 4. Workflow lifecycle

The lifecycle consists of:

1. Draft
2. Submitted for review
3. Under review
4. Changes requested
5. Approved
6. Published
7. Withdrawn
8. Restored

### 4.1 State definitions

| State | Meaning |
|---|---|
| draft | Mutable working content exists and is not submitted |
| submitted_for_review | An immutable revision has been created and awaits review |
| under_review | An authorized reviewer has taken responsibility for reviewing the revision |
| changes_requested | Review identified required corrections |
| approved | An exact immutable revision has been approved |
| published | An approved revision is the active public revision |
| withdrawn | Public access has been withdrawn |
| restored | A previously published revision has been explicitly restored; operational state returns to published |

Restoration is represented as a distinct workflow event and audit action.
The resulting operational state is `published`, with the restored revision
recorded as the active published revision.

### 4.2 Permitted transitions

| Current state | Action | Next state | Authorized actor |
|---|---|---|---|
| draft | Submit | submitted_for_review | Editor or Administrator |
| changes_requested | Resubmit | submitted_for_review | Editor or Administrator |
| submitted_for_review | Claim review | under_review | Assigned Reviewer or Administrator |
| submitted_for_review | Cancel submission | draft | Authorized submitting Editor or Administrator |
| under_review | Request changes | changes_requested | Reviewer or Administrator |
| under_review | Approve | approved | Reviewer or Administrator |
| under_review | Release review | submitted_for_review | Assigned Reviewer or Administrator |
| approved | Publish | published | Publisher or Administrator |
| approved | Return for changes | changes_requested | Administrator or authorized workflow authority |
| published | Save replacement | draft with active publication | Editor or Administrator |
| Any active publication including replacement cycles | Withdraw | withdrawn | Publisher or Administrator |
| withdrawn | Restore | published | Publisher or Administrator |

Invalid transitions must be rejected by the server.

A reviewer cannot publish merely because they approved a revision.

A publisher cannot approve a revision merely because they can publish it.

No submitter may self-approve. Only an administrator may publish their own independently approved submission.

An administrator may perform all workflow actions, subject to integrity
and revision-binding requirements.

### 4.3 Repeated and concurrent operations

Every transition must verify the current state and expected revision
identity before writing.

Repeated submission, approval, publication, withdrawal and restoration
requests must not produce duplicate state changes or inconsistent events.

A retry must return a safe representation of the existing result or
a conflict response. It must not silently operate on a different revision.

## 5. Actors and authorization

### 5.1 Page Editor

The Page Editor:

- Edits assigned pages.
- Saves working drafts.
- Submits working drafts for review.
- Receives review feedback.
- Updates drafts after requested changes.
- Resubmits corrected content.

The Page Editor cannot review, approve, publish or withdraw content
through editor permissions alone.

### 5.2 Reviewer

The Reviewer:

- Accesses revisions assigned or available to their authorized review scope.
- Claims submitted revisions.
- Examines immutable revision content.
- Requests changes with feedback.
- Approves the exact revision under review.

The Reviewer cannot modify the submitted snapshot or publish it.

### 5.3 Publisher

The Publisher:

- Accesses approved revisions within their authorized page scope.
- Verifies approval and revision integrity.
- Publishes an eligible approved revision.
- Withdraws an existing publication.
- Restores an eligible previously published revision.

The Publisher cannot change the approved content or approve a revision
through publisher permissions alone.

### 5.4 Administrator

An Administrator with the existing WordPress `manage_options`
administrative authority may perform all workflow operations.

The administrator bypass must not bypass:

- Revision integrity verification.
- Hash verification.
- Transition validation.
- Audit recording.
- Publication safety checks.
- Database consistency requirements.

## 6. Capability matrix

Use dedicated Nexa capabilities rather than treating native
WordPress editing or publication capabilities as workflow authority.

| Capability | Editor | Reviewer | Publisher | Administrator |
|---|---:|---:|---:|---:|
| nexa_save_draft | Yes | No | No | Yes |
| nexa_submit_revision | Yes | No | No | Yes |
| nexa_view_review_queue | No | Yes | No | Yes |
| nexa_claim_review | No | Yes | No | Yes |
| nexa_request_changes | No | Yes | No | Yes |
| nexa_approve_revision | No | Yes | No | Yes |
| nexa_view_approved_queue | No | No | Yes | Yes |
| nexa_publish_revision | No | No | Yes | Yes |
| nexa_withdraw_publication | No | No | Yes | Yes |
| nexa_restore_publication | No | No | Yes | Yes |
| nexa_view_workflow_history | Assigned scope only | Assigned scope only | Assigned scope only | Yes |
| nexa_manage_workflow_assignments | No | No | No | Yes |

The capability matrix defines action types. It does not grant unrestricted
access to every page.

### 6.1 Page-level authorization

All workflow capabilities must be combined with page-level authorization.

The server must verify:

- Authenticated WordPress user identity.
- Required Nexa workflow capability.
- Page assignment or authorized administrative scope.
- Revision ownership and page relationship.
- Current workflow state.
- Required transition authority.

Existing `nexa_page_editor` users must retain their existing restrictions.

Reviewer and Publisher roles must be provisioned explicitly.
Do not automatically grant capabilities to existing users.

Section 19.7 defines administrator-managed reviewer and publisher scopes.

### 6.2 Separation of duties

Approval and publication are separate actions.

The default policy must prevent an ordinary editor from approving
their own submitted revision.

A reviewer and publisher may be the same person only where the
account independently possesses both explicitly granted capabilities.
Such dual-role activity must be visible in the audit trail.

## 7. Immutable revision architecture

### 7.1 Revision creation

Submission creates a revision containing:

- Unique revision ID.
- WordPress page ID.
- Snapshot of complete validated structured content.
- Schema version.
- Content hash.
- Submitting user ID.
- Creation timestamp.
- Parent or preceding revision reference where applicable.
- Submission event reference.

The revision is a complete snapshot, not a collection of mutable
references to the working draft.

### 7.2 Immutability

After creation:

- Revision payload cannot be updated.
- Revision identity cannot be reassigned.
- Revision hash cannot be changed.
- Submission identity cannot be changed.
- Approval history cannot be rewritten.
- Published revision content cannot be edited in place.

Corrections require a new working-draft save and a new revision submission.

Historical revisions must remain available to authorized users.

## 8. Content hashes and concurrency

### 8.1 Canonical serialization

Content hashing must use deterministic canonical serialization.

The implementation must define:

- UTF-8 encoding.
- Stable object-key ordering.
- Consistent numeric and boolean representation.
- Consistent treatment of null values.
- Stable array ordering.
- Explicit schema-version inclusion.
- Exclusion of volatile transport fields.

Use SHA-256 for revision integrity.

The exact canonicalization algorithm must be shared and tested
across revision creation and later verification.

### 8.2 Hash verification

Before approval and publication:

1. Load the immutable revision.
2. Reconstruct its canonical payload.
3. Calculate SHA-256.
4. Compare with the stored revision hash.
5. Reject the operation if verification fails.

Approval must store the approved revision identity and hash.

Publication must compare both values against the approved record.

### 8.3 Optimistic concurrency

Draft saving must use an expected draft version or equivalent
concurrency token.

The server must reject stale writes rather than silently overwrite
another editor's more recent changes.

Revision creation and workflow transitions must verify expected
workflow state and revision pointers.

Concurrent approval or publication requests must be serialized
using database transactions and appropriate row locking.

A conflict must return an explicit conflict response without
partially applying the operation.

## 9. Database entities and relationships

Schema 3 implements the four workflow tables below.

### 9.1 nexa_page_drafts

One mutable working-draft record per WordPress page.

Responsibilities:

- Current working payload.
- Schema version.
- Draft version.
- Last editor.
- Creation and modification timestamps.
- Concurrency token.

The page relationship must be unique.

### 9.2 nexa_page_revisions

Immutable submitted snapshots.

Responsibilities:

- Revision identity.
- Page identity.
- Complete content snapshot.
- Content hash.
- Schema version.
- Submission identity and timestamp.
- Revision lineage.

Revision payloads must not be updated after insertion.

### 9.3 nexa_page_workflow

One authoritative workflow record per page.

Responsibilities:

- Current workflow state.
- Current submitted revision pointer.
- Approved revision pointer.
- Published revision pointer.
- Workflow version.
- Review assignment or claim information where required.
- Withdrawal information.
- Restoration information.
- Updated timestamps.

Pointers must reference revisions belonging to the same page.

### 9.4 nexa_workflow_events

Append-only workflow history.

Responsibilities:

- Event identity.
- Page and revision references.
- Actor identity.
- Action and resulting state.
- Timestamp.
- Relevant reason or feedback.
- Integrity and concurrency context.

Events must not be silently updated or deleted through ordinary
application operations.

### 9.5 Relationships and constraints

- One page has at most one working draft.
- One page has one workflow record.
- One page can have multiple immutable revisions.
- One revision belongs to exactly one page.
- Workflow revision pointers must refer to revisions for that page.
- Workflow events must identify the relevant page and actor.
- Revision and event records must preserve historical identity.
- Foreign-key and WordPress deletion behavior must be explicitly
  designed in PH6-02.
- Unique constraints must prevent duplicate page workflow records.

If additional approval evidence or assignment entities are required,
they must be documented and justified during PH6-02.

## 10. Publication safety invariants

These requirements are mandatory.

1. Draft writes never modify public content.
2. Submission never changes public content.
3. Review never changes public content.
4. Approval never changes public content.
5. Only an authorized publisher or administrator can publish.
6. Publication requires an approved revision.
7. Approval must match the exact revision being published.
8. The stored content hash must verify successfully.
9. A page's published revision must belong to that page.
10. Public API responses must not read working drafts.
11. Public API responses must not read unapproved revisions.
12. A withdrawn page must not be publicly accessible.
13. A failed publication must not expose partial content.
14. Cache invalidation must occur after successful publication.
15. Stale cache content must not bypass withdrawal or publication policy.
16. Existing page publication states must be preserved during migration.
17. No automatic publication may occur during draft saving or migration.

### 10.1 Published content projection

The workflow's published revision pointer identifies the exact
structured-content snapshot served publicly.

The public API must read this revision rather than mutable
`_nexa_sections` working data.

WordPress native page publication status remains an additional
public-access gate.

Both conditions must be satisfied:

- The WordPress page is published.
- The Nexa workflow has a valid active published revision.

### 10.2 Atomic publication

Publication must:

1. Verify publisher authorization.
2. Lock or otherwise serialize the workflow record.
3. Verify the current state is approved.
4. Verify the approved revision identity.
5. Verify the revision hash.
6. Verify page and revision relationships.
7. Update the published revision pointer and native publication
   state through the controlled publication service.
8. Record the publication event.
9. Commit the consistent database operation.
10. Invalidate or refresh relevant caches after successful commit.

The implementation must establish safe rollback behavior.
A failure must not leave a page publicly serving an unapproved
or partially written revision.

## 11. Withdrawal and restoration

### 11.1 Withdrawal

Withdrawal requires publisher or administrator authority.

It must:

- Verify the currently published page and revision.
- Record the withdrawing actor and reason.
- Disable public access.
- Preserve all revision snapshots.
- Preserve approval and publication history.
- Record an append-only withdrawal event.
- Invalidate public caches.

Withdrawal must not delete the WordPress page or revision history.

### 11.2 Restoration

Restoration requires publisher or administrator authority.

It must:

- Select an eligible previously published revision.
- Verify the revision hash.
- Verify page ownership.
- Verify historical publication evidence.
- Explicitly record the restoration target.
- Re-enable publication through the controlled service.
- Update the published revision pointer.
- Record a restoration event.
- Invalidate public caches.

Restoration must not mutate the historical revision.

Restoring an old revision must not silently approve a different
or newly modified working draft.

## 12. Audit trail

Every successful workflow operation must generate an append-only event.

Events must capture, as applicable:

- Submission.
- Review claim.
- Review release.
- Changes requested.
- Approval.
- Publication.
- Withdrawal.
- Restoration.
- Administrative workflow actions.
- Assignment changes.

Each event should include:

- Unique event ID.
- Page ID.
- Revision ID when relevant.
- Actor user ID.
- Action.
- Previous and resulting state.
- Timestamp.
- Reason or feedback where applicable.
- Relevant content hash.
- Request or correlation identifier where available.

Failed authorization and integrity checks must not generate
misleading success events.

Security-relevant denied operations may be recorded separately
where safely supported.

Audit history must not expose private information through public APIs.

## 13. REST API contracts

Section 19.8 specifies the final request and response fields for these routes.

All write operations require authenticated WordPress requests,
valid REST nonce where applicable, capability checks, page-level
authorization and server-side validation.

### 13.1 PH6-02 — Revision and workflow services

Internal services:

- Draft repository.
- Revision repository.
- Workflow repository.
- Workflow transition service.
- Revision integrity service.
- Audit event service.

These services must centralize database writes and integrity checks.

### 13.2 PH6-03 — Draft saving and submission

Endpoints:

- GET `/nexa/v1/pages/{page_id}/draft`
- PUT `/nexa/v1/pages/{page_id}/draft`
- POST `/nexa/v1/pages/{page_id}/submit`

Draft saving must return the current draft version.

Submission must return the newly created immutable revision identity,
hash and workflow state.

Stale draft versions must be rejected.

### 13.3 PH6-04 — Review interface

Endpoints:

- GET `/nexa/v1/workflow/review-queue`
- GET `/nexa/v1/workflow/revisions/{revision_id}`
- POST `/nexa/v1/workflow/revisions/{revision_id}/claim`
- POST `/nexa/v1/workflow/revisions/{revision_id}/release`

Review access must be authorized independently of editor permissions.

### 13.4 PH6-05 — Approval and rejection

Endpoints:

- POST `/nexa/v1/workflow/revisions/{revision_id}/approve`
- POST `/nexa/v1/workflow/revisions/{revision_id}/request-changes`

Approval must bind to the revision ID and hash.

Changes-requested responses must preserve reviewer feedback.

### 13.5 PH6-06 — Publication

Endpoints:

- GET `/nexa/v1/workflow/publishing-queue`
- POST `/nexa/v1/workflow/revisions/{revision_id}/publish`

Publication must reject unapproved revisions, altered hashes,
unauthorized actors and stale workflow states.

### 13.6 PH6-07 — Withdrawal and restoration

Endpoints:

- POST `/nexa/v1/pages/{page_id}/withdraw`
- POST `/nexa/v1/pages/{page_id}/restore`

Both actions require explicit authorization and an audit event.

### 13.7 PH6-08 — Audit history

Proposed endpoint:

- GET `/nexa/v1/pages/{page_id}/workflow-history`

History access must be restricted to authorized workflow actors
and administrators.

Events returned to clients must be read-only.

### 13.8 PH6-09 — Public API

Existing public route remains:

- GET `/nexa/v1/pages/{slug}`

The public endpoint must:

- Require an eligible published WordPress page.
- Resolve the workflow's published revision.
- Verify the revision belongs to the page.
- Return validated published snapshot content.
- Exclude draft, review and approval metadata.
- Exclude private workflow and audit information.
- Return not-found for withdrawn or unpublished pages.
- Use safe cache behavior and publication-aware invalidation.

Existing frontend response compatibility must be preserved unless
a documented and tested contract change is necessary.

## 14. Security requirements

- Enforce authorization on every server-side operation.
- Never trust submitted user IDs or role claims from clients.
- Never trust client-provided revision hashes without server verification.
- Prevent insecure direct object references across page assignments.
- Validate page, revision and workflow relationships.
- Prevent cross-page revision publication.
- Use prepared database operations.
- Validate and sanitize structured content using the existing
  authoritative section schema.
- Protect against CSRF using WordPress REST authentication and nonces.
- Reject unauthorized direct metadata writes.
- Prevent privilege escalation through role or capability manipulation.
- Prevent approval bypass through direct REST or native WordPress actions.
- Protect audit history from ordinary modification.
- Avoid leaking unpublished content in errors, logs and caches.
- Ensure safe behavior when dependencies or database operations fail.

Existing WordPress administrator and editor security boundaries
must remain intact.

## 15. Migration requirements

PH6-02 must use additive, safe database migrations.

Requirements:

1. Preserve all existing WordPress records and metadata.
2. Preserve contact submissions and page assignments.
3. Preserve existing user roles and capabilities.
4. Do not automatically publish draft pages.
5. Do not modify existing publication states.
6. Do not delete existing structured metadata during migration.
7. Establish an explicit migration and rollback strategy.
8. Make schema upgrades repeatable and version-controlled.
9. Verify existing pages and content remain accessible.
10. Ensure partially completed migrations fail safely.
11. Do not use destructive database operations.
12. Do not remove existing content until its replacement is
    independently verified.

A migration must not silently treat legacy mutable metadata
as an approved immutable revision.

## 16. Implementation ticket dependencies

| Ticket | Responsibility | Dependency |
|---|---|---|
| PH6-01 | Architecture and permission specification | Existing CMS |
| PH6-02 | Database and immutable revision service | PH6-01 |
| PH6-03 | Draft saving and submission | PH6-02 |
| PH6-04 | Reviewer queue and interface | PH6-02, PH6-03 |
| PH6-05 | Approval and rejection | PH6-04 |
| PH6-06 | Authorized publication | PH6-05 |
| PH6-07 | Withdrawal and restoration | PH6-06 |
| PH6-08 | Immutable workflow audit trail | PH6-02 through PH6-07 |
| PH6-09 | Public API and cache safety | PH6-02, PH6-06, PH6-07 |
| PH6-10 | Integration, regression and acceptance | PH6-02 through PH6-09 |

Independent test preparation may proceed in parallel where it does
not compromise implementation dependencies.

## 17. PH6-01 acceptance criteria

PH6-01 is complete when:

- [x] All workflow states are defined.
- [x] Every permitted state transition is documented.
- [x] Invalid transitions are explicitly prohibited.
- [x] All actors and their responsibilities are defined.
- [x] Exact workflow capabilities are documented.
- [x] Page-level authorization is specified.
- [x] Existing editor restrictions are preserved.
- [x] Separation of duties is specified.
- [x] Immutable revision requirements are defined.
- [x] Canonical hashing and revision integrity are defined.
- [x] Optimistic concurrency requirements are defined.
- [x] Database entities and relationships are documented.
- [x] Publication safety invariants are defined.
- [x] Withdrawal and restoration behavior is defined.
- [x] Audit event requirements are documented.
- [x] REST API contracts for PH6-02 through PH6-09 are documented.
- [x] Security requirements are documented.
- [x] Migration requirements are documented.
- [x] Ticket dependencies are documented.
- [x] README and CMS content-model documentation reference this
      architecture without contradicting it.
- [x] No application behavior or database schema has been changed
      as part of PH6-01.

## 18. Explicit non-goals of PH6-01

This ticket does not:

- Create workflow database tables.
- Modify the Nexa CMS plugin.
- Modify the existing page builder.
- Change existing WordPress roles or capabilities.
- Publish or withdraw any WordPress page.
- Migrate existing page content.
- Change Next.js public API behavior.
- Claim Phase 6 implementation or security verification is complete.

These actions belong to subsequent implementation tickets.

---

**PH6-01 deliverable:** Approved workflow architecture specification.

Section 19 records the subsequent implementation and local verification.


## 19. Implementation status and verification record

This section records implementation progress and verification evidence
separately from the PH6-01 architectural requirements.

The existence of an implemented repository or database mechanism does
not establish completion of its corresponding workflow ticket.

### 19.1 PH6-02 implementation status

**Status: Implemented and locally verified.**

Implemented components:

- Payload canonicalization with deterministic associative-array ordering.
- SHA-256 payload hashing and integrity verification.
- Transaction manager with rollback handling.
- Draft repository with optimistic version checking.
- Immutable revision repository with per-page workflow-row locking.
- Workflow repository with state transitions and workflow-version checks.
- Revision integrity verification during approval and publication.
- Reviewer claim ownership enforcement.
- Separation-of-duties enforcement against self-approval.
- Revision-linked workflow events.
- Database schema migration runner.

Service orchestration, authorization, integration and verification are recorded below.

### 19.2 Database schema and immutability

The installed Nexa CMS database schema version is **3**.

The migration establishes and verifies the required Nexa CMS tables,
columns and indexes.

Database-level immutable-record triggers have been installed and
independently verified:

- `nexa_page_revisions_block_update`
- `nexa_page_revisions_block_delete`
- `nexa_workflow_events_block_update`
- `nexa_workflow_events_block_delete`

Disposable-record tests confirmed that UPDATE and DELETE operations
against both immutable tables are rejected. The test records were
confirmed absent afterward.

### 19.3 Database privilege separation

The WordPress runtime and migration accounts are separated.

The WordPress runtime account `nexa_app` has:

- SELECT
- INSERT
- UPDATE
- DELETE

The dedicated migration account `nexa_migrator` retains the privileges
required for schema migration.

Verified results:

- WordPress runtime identity: `nexa_app@%`.
- Migration identity: `nexa_migrator@%`.
- WordPress runtime CRUD probe: all six checks passed.
- Migration runner read-only schema check: passed.
- Installed schema version reported by migration runner: 3.

The migration runner supports explicit `--check` and `--apply` operations.
Schema migration is no longer automatically initiated during normal
plugin bootstrap.

### 19.4 PHP and REST verification

All 22 plugin PHP files passed syntax checks. The original six BOM corrections remain intact. The homepage, query REST index and pretty REST index returned HTTP 200. The plain-permalink Apache rule runs before any generic WordPress catch-all. The pretty index returned JSON, the Nexa namespace returned 200 and the draft home page returned 404. The installer was idempotent. A separate plugin .htaccess denies HTTP access to preserved PHP and JavaScript backup copies. Sample requests returned 403 while both active scripts returned 200.

### 19.5 Backup and preservation record

Before runtime privilege restriction, a database dump was created:

- File: `nexa-before-runtime-privilege-restriction-20261229-234303.sql`
- Size: 1,277,131 bytes.
- SHA-256:
  `71A8618DCCB08E5E96BE9709CF521F00DE5C7348C6817902958DAB95F05F27C5`

Six original BOM-prefixed PHP file copies were also preserved as
`.before-bom-fix` files.

The earlier pre-PH6-02 repository database backup was retained separately.

Backup creation and checksum verification do not constitute a
demonstrated restore test.

### 19.6 Service boundaries and storage

PH6-02 through PH6-09 run in Nexa CMS 1.2.0 on schema 3. No data conversion, schema bump, publication or role rollout was needed on the existing site.

- The controller obtains identities from route parameters and the authenticated WordPress session. Core checks REST nonces for cookie authentication. JSON cannot select an actor. Dedicated action capabilities and the corresponding page scope are checked again by services.
- The workflow service locks the native page before reading scope and workflow state. Assignment operations use the same ordering. Repository writes participate in one outer InnoDB transaction and keep their per-page mutex and expected-version checks. A returned error or exception aborts the operation. Direct repository APIs are internal to trusted server code.
- The draft and revision payload has exactly `schemaVersion` and `sections`. UTF-8 JSON uses recursive string-key sorting, ordered lists, native booleans and null, finite numbers with zero fractions preserved, unescaped Unicode and slashes. SHA-256 covers the canonical bytes including schema version. A verified revision must reserialize identically, validate unchanged through SectionSchema, match the page and have submission evidence.
- Unique page plus revision number supplies lineage. The previous number identifies the predecessor. The immutable submit event references the snapshot by revision ID. The approval event stores the approved hash and ID. Publication checks that event and both current submitted and approved pointers. Restoration checks submission, approval and actual prior publication evidence for the selected ID and hash.
- The mutable workflow row selects the projection. Native status and modification timestamps change through a constrained SQL update inside the same transaction as the pointer and event. This avoids firing external WordPress hooks before commit. The service cleans post caches after commit. Plugins relying on native status-transition hooks need a separate post-commit integration.
- Public reads resolve native publish status, unprotected top-level slug, active pointer and the latest publish/withdraw/restore event together, then verify immutable evidence. The API sends private no-store headers including errors and filters hidden sections. Next.js uses no-store. Disable shared caches for these paths in deployment.
- The schema deliberately avoids cascading WordPress foreign keys. Application checks bind page, revision and actor. Managed page edits, trash, hard deletion and legacy meta mutations including by metadata ID are blocked. Native scheduled publication uses a guard matching the installed core SQL form. Retest it after WordPress upgrades. Historical numeric identities remain even if accounts are retired. Database administrators and arbitrary code with direct database access are outside the WordPress authorization boundary.

### 19.7 Lifecycle clarifications and authorization

The original table lacked a replacement cycle. Saving after publication starts a draft and preserves the active pointer. Review, return and cancellation leave that projection intact. A publisher must still be able to withdraw during replacement. Withdrawal cancels any pending submission and claim, retains the working copy and historical events, and switches native status to draft. Restoration explicitly selects a historical revision, returns native status to publish and leaves the working copy untouched. A new save is required to start another cycle.

The service supports native draft, pending and published pages. Before enrolling a page and on activation it checks for a unique top-level slug matching `[a-z0-9-]+`, an empty body and excerpt, and no password. This avoids activating native content that reviewers never inspected. Title and slug stay native and locked on managed pages. Existing structured metadata is a read-only initial view at draft version zero. The builder never converts legacy data into approval evidence.

Administrator scope comes from `manage_options`. Assignment management maps to it. Existing assigned editors retain save and scoped history via capability mapping without changing stored grants. Submission requires explicit provisioning. Reviewer and publisher roles are created only by the operator command in README. An editor uses the original permissions table. Review and publication scope derive independently from the newest immutable grant or revoke event for that page, responsibility and exact `user_id=N` reason. The event actor is the administrator. This reuses schema 3 without overloading editor assignments. Revoke stale scopes before changing responsibilities. Repeated identical assignment decisions are no-ops.

Only the claimant may approve or request changes. An administrator may release a stranded claim. The submitter can never approve, even as administrator. Only administrators can return an approved revision for changes or publish their own independently approved submission. A dual-role account may approve and publish another person's submission with separate explicit grants. Audit rows identify the actor on both operations.

### 19.8 Final REST contract

Use the Section 13 routes with JSON, WordPress authentication and `X-WP-Nonce` for cookie requests. All versions and IDs in JSON are integers. Status 400 indicates malformed input, 401/403 indicates access failure, 409 indicates stale or ineligible operations, and 500 indicates internal failure. Public failures conceal content behind 404.

| Operation | Input and result |
|---|---|
| GET draft | `{success,page}` includes sections, schemaVersion, draftVersion, workflowVersion, state, revisionId, contentHash, feedback and allowed builder controls. Initial versions are 0 and 1. |
| PUT draft | Supply sections, expectedDraftVersion and expectedWorkflowVersion. Returns the updated draft envelope. The Phase 5 /content alias accepts the same required tokens for writes. |
| POST submit | Supply both expected versions. Returns revisionId, contentHash, workflowVersion, state, pageId, eventUuid and action. |
| GET review-queue or publishing-queue | Scoped items with pageId, title, state, workflowVersion, revisionId, claimedBy, publishedRevisionId and actions. |
| GET revision | Returns revision with verified payload, identity, submitter and hash to a scoped history viewer. |
| POST revision action | Append claim, release, cancel, request-changes, approve, return or publish to the revision URL. Supply expectedWorkflowVersion and contentHash. Include a nonblank reason for request-changes and return. Return is administrator-only. Responses use the submission transition fields. |
| POST withdraw or restore | Page URL with revisionId, expectedWorkflowVersion and contentHash. Withdrawal also requires a reason. |
| GET workflow-history | Read-only events in descending ID order with actor_user_id, revision_id where relevant, action, states, reason, hash, UTC time, event and correlation identifiers. Draft saves include version in reason. |
| GET public slug | Unchanged success/page envelope with id, slug, title, schemaVersion and visible sections. |

### 19.9 PH6-10 evidence and recovery

See README for exact commands. A fresh tmpfs WordPress and MariaDB fixture applied schema 3 twice and passed verification. The suite passed 161 PHP checks, 33 real HTTP/client/rendering checks and 17 headless Edge assertions. Coverage includes rollback after injected SQL failures, trigger rejection, assignment revocation, self-approval denial, wrong claims and hashes, historical restoration, withdrawal during replacement, simultaneous saves, approvals and publications, real REST nonce failures, all seven frontend section types and a production Next.js home page through approval, publication, withdrawal and restoration. TypeScript, ESLint, production build, PHP lint and JavaScript syntax checks passed.

At Phase 6 verification time the persistent migrator passed --check. The runtime identity was refused by the migration runner. All four development pages remained drafts with unchanged structured metadata hashes. Four assignments, three accounts and two contacts remained. All four workflow tables remained empty. Development role provisioning was intentionally left to an operator.

Before a future upgrade, take a unique consistent database backup including triggers and retain the matching plugin, WordPress volume and configuration securely. Verify the backup by restoring to an isolated server under the expected database name. Confirm trigger definers, schema, privileges and content before cutover. Run the explicit migrator only after a successful trial. DDL can commit independently. On interruption, suspend writes, inspect schema and triggers as the migrator, correct the cause and rerun --apply then --check. Never weaken runtime privileges or drop immutable evidence. For uncertain request outcomes reload history and versions before retrying. If rollback is necessary, keep the original database intact and validate a compatible recovery copy before switching. Reconcile any later events before cutover. Do not revert to metadata-backed public reads.

To reverse plain-permalink routing remove only the marked Nexa REST block, or use the installer backup if the file has had no other edits. The local install created `.htaccess.nexa-12c7aee5cdab9a8d.bak`. The existing SQL backup restore was not exercised. Queues and history currently read complete scoped collections. Assess pagination and cache infrastructure before large deployments.

## 20. Phase 7 security review and acceptance

### 20.1 Findings and changes

| Ticket | Finding and correction | Verification |
|---|---|---|
| PH7-01 | Existing logins could persist across changes to stored capabilities. WordPress session tokens are now destroyed on account membership or direct capability changes and for affected role members on role definition changes. Common invalid credential messages share one response. | Real cookie logins, HttpOnly, account and session nonce binding, server-side expiry, token destruction, role and capability changes. Login messages use synthetic WP errors through the actual filter. |
| PH7-02 | Assignment forms previously coerced identifier and scope input. They now require positive decimal IDs and exact scopes. A current role never substitutes for a live page grant. | Administrator, editor, reviewer and publisher cases, unassigned pages, revocation during active review and publication, role restrictions and assignment rollback. |
| PH7-03 | Some endpoints ignored surplus properties or used merged query/body fields. Nexa writes now read JSON objects and validate allowed keys, numeric bounds, exact hash format and agreement between route and body IDs. | Wrong verbs, malformed input, missing and conflicting fields, oversize requests, cache and error response assertions. |
| PH7-04 | PHP associative decoding lost the distinction between empty lists and objects, and URL sanitization could turn malformed inputs into a different destination. Shape checks run before section validation. Field bounds, control checks and destination restrictions apply to structured data. | Nested objects, Unicode, inert markup, link formats, excess sizes, both service formats, all seven section types and contact validation. |
| PH7-05 | Index names and trigger fragments were insufficient evidence of integrity. Verification now compares full ordered unique keys and trigger rules. The CLI checks its exact account and required grants, serializes applies with a named lock and rejects unknown versions. A healthy schema skips DDL. | Runtime CRUD allowlist, account refusal, trigger definitions, schema drift simulations, actual immutable record protection, fresh and repeated migration. |
| PH7-06 | A historical approval could be mistaken for the current one if mutable pointers became inconsistent. Writes now compare workflow state, state-change count, publication pointer, review ownership and decision evidence. Draft reads and submission verify the last save actor, version and hash. Admin return feedback now survives clearing the active submission pointer. | Two revisions with identical content, mismatched pointers, ownership and version drift, administrator self-approval denial, concurrent saves, submissions, approvals and publications, failed SQL rollback. |
| PH7-07 | The frontend accepted some malformed projections and read the whole contact request before validating it. It now checks slug, schema, visibility, link safety and response shape, rejects redirects, limits streamed contact bytes and sanitizes upstream errors. | Production Next.js against isolated WordPress and a separate local response fixture. All four page routes, cache controls, headers, escaping, contact and publication visibility. |
| PH7-08 | The suite now shares PHP fixture helpers and adds dedicated security, database, session and frontend scenarios. | See README for the command sequence and counts. |
| PH7-09 | The baseline and local verification records are separate from deployment assumptions. | Live read-only comparisons and operational constraints below. |

### 20.2 Contracts and failure behavior

- Existing WordPress cookie lifetimes and core REST nonce checks remain authoritative. Page assignments are evaluated on requests, so scope revocation takes effect without expiring unrelated sessions. Role changes require a fresh login. Never cache authenticated Nexa routes.
- Send JSON writes with the Section 19.8 fields. Draft saves may include schemaVersion 1. Submission accepts only the two version fields. A revision action may repeat the same revisionId in JSON. Numeric tokens are safe JavaScript integers. Hashes are 64 lowercase hex characters. Unsupported media types return 415 and oversized requests return 413. A request can fail at WordPress routing or authentication before reaching the controller.
- Contact requests accept only name, email, subject and message, up to 32 KiB. The WordPress limit for other Nexa requests is 1 MiB. These application limits complement transport limits. WordPress already has the raw request buffer when the dispatch filter runs.
- All workflow state changes increment workflow_version once, starting at one. The service compares the stored counter with one plus the count of events that changed state. Grant, revoke and ordinary same-state draft saves do not advance the counter. Inconsistent evidence stops a transition. Investigate with read-only checks and backup comparisons before recovery. Never edit historical events to force agreement.
- The public projection additionally rejects unknown workflow states, mismatched slugs, withdrawal flags and invalid submitter or approval evidence. Draft edits still cannot replace a live projection. WordPress and Next.js responses are tested for cache behavior. Next.js adds nosniff, a referrer policy, framing, base URI, plugin-object and form restrictions. These controls do not constitute a strict script policy.

### 20.3 Verification boundary

The previous Section 19.9 inventory is historical. At the beginning of Phase 7, pages 5–8 were already published. The site had five accounts, four editor assignments, four drafts, four workflow records, four immutable revisions, 31 workflow events and two contacts. The work did not publish, withdraw, reseed, change assignments or provision roles on this site. All four public page responses retained their original SHA-256 digests. Both original SQL backup digests were preserved.

Schema 3 remains installed. The persistent migrator ran only --check. All mutating tests ran against the disposable project. Metadata drift tests substitute query results in the test process. The Edge suite uses two synthetic administrators, with individual role boundaries tested separately through PHP and HTTP. The frontend fixture deliberately supplies unusable upstream responses without touching production or development content.

Local HTTP cannot establish production HTTPS, Secure cookie forwarding, HSTS, proxy or CDN behavior. Configure TLS, request limits, abuse prevention for public forms and logins, private log handling and debug settings at deployment. Review retention and revoke obsolete page assignments when changing responsibilities. Restore the original SQL dumps only in an isolated recovery exercise. Database administrators, arbitrary trusted PHP, a compromised host, load testing and independent penetration testing are outside this local acceptance record.
