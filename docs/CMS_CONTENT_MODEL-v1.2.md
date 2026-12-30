# Nexa Studio — CMS Content Model

**Status:** Structured content, page-level permissions and administrative page builder implemented; revision workflow implemented and locally verified  
**Version:** 1.6

## 1. Objective

Define the structured content model and content ownership boundaries for the Nexa Studio public website.

WordPress is the authoritative content management system. Next.js retrieves eligible public content through the Nexa CMS REST API and renders the website.

The administrative editing experience is implemented inside WordPress. Next.js is not a second content-management authority.

## 2. Content Architecture

Native WordPress Pages represent the four public routes.

| WordPress slug | Public route |
|---|---|
| `home` | `/` |
| `about` | `/about` |
| `services` | `/services` |
| `contact` | `/contact` |

The WordPress page record is the canonical page identity and publication record.

## 3. Structured Metadata

The Nexa CMS plugin owns the following page metadata:

- `_nexa_sections`: structured section data.
- `_nexa_schema_version`: structured content schema version.

The plugin validates content on the server before saving or returning it through the content service.

The current schema version is `1`. Both metadata fields are registered with `show_in_rest` disabled and use server-side authorization callbacks.


### 3.1 Phase 6 Draft and Publication Separation

The legacy metadata is read-only. A first authenticated draft read validates
the original sections and returns version zero. A page with no metadata
starts empty. Saving writes the dedicated draft table with both version
tokens. Submission snapshots the schema version and all sections, including
hidden ones, into the immutable revision table. Review and approval operate
on that exact ID and SHA-256 hash.

The public API requires a native published page, an active workflow pointer
and matching immutable publication and approval evidence. Only visible
sections are returned. The previous publication remains visible during
replacement editing and review. Withdrawal disables access immediately.
See Sections 19.6 to 19.9 of PHASE6_WORKFLOW_ARCHITECTURE.md.

## 4. Section Model

Each section contains:

- `id`: stable unique identifier.
- `type`: supported section type.
- `visible`: boolean visibility flag.
- `order`: integer controlling section sequence.
- `data`: validated section-specific content.

Supported section types:

- `hero`
- `intro`
- `services`
- `story`
- `values`
- `cta`
- `contact_details`

Section types have explicit validation rules. Unknown section types, unsupported fields and malformed values must be rejected.

### 4.1 Service Item Formats

The `services` section supports two formats.

**Compact service item**

Used for homepage service summaries.

- `title`: string.
- `description`: string.

**Expanded service item**

Used for detailed service presentations.

- `title`: string.
- `subtitle`: string.
- `description`: string.
- `capabilities`: list containing 1–20 non-empty strings.

The PHP validator and TypeScript API schema support both formats. Unknown or mixed fields are rejected.

### 4.2 Values Item Format

Each Values item contains:

- `title`: string.
- `description`: string.

Values items do not use the expanded services format.

## 5. Page Section Mapping

### Home

1. Hero
2. Introduction
3. Services (compact items)
4. Call to action

### About

1. Hero
2. Story
3. Values
4. Call to action

### Services

1. Hero
2. Services (expanded items)
3. Call to action

### Contact

1. Hero
2. Introduction
3. Contact Details

The contact submission form is an operational frontend feature and is not stored as an ordinary page section.

## 6. Publication Rules

- Only published WordPress pages may be returned by the public content API.
- Only visible sections may be included in public responses.
- Draft and unpublished content must not be exposed publicly.
- Public responses must not expose internal WordPress metadata or permission information.
- The public API returns a not-found response for pages that are not published.

The four initial Nexa WordPress page records were created as drafts. Publication requires an approved revision and explicit publisher authority. The page-editor role does not receive the `publish_pages` capability.

The administrative builder edits structured content. It does not publish pages as part of the structured-content save operation.

## 7. Ownership and Security

- WordPress owns page records and user accounts.
- Nexa CMS owns structured content validation and custom content APIs.
- Content validation runs on the server, regardless of frontend validation.
- Public read access and authenticated editing access remain separate.
- Content write requests use the WordPress `edit_post` capability and Nexa page-assignment authorization.
- Nexa Page Editor accounts require an explicit assignment for each page they edit.
- Administrators with `manage_options` retain the administrator bypass.
- The `map_meta_cap` filter applies page-assignment restrictions to native WordPress page-edit capability checks.
- The `_nexa_sections` and `_nexa_schema_version` metadata fields are not exposed through the standard REST metadata interface and reject metadata writes, including through by-ID APIs.
- Assignment grant and revoke operations require administrator capability and are handled through nonce-protected WordPress admin actions.
- Next.js must not become a second authentication authority.

### 7.1 Verified Permission Behavior

The local editor account used for verification had the `nexa_page_editor` role.

| Page | ID | Verified editor result |
|---|---:|---|
| Home | 5 | Allowed |
| About | 6 | Allowed |
| Services | 7 | Denied |
| Contact | 8 | Denied |

The editor role was also checked for capability restrictions. It had page-editing capabilities but did not have:

- `publish_pages`
- `delete_pages`
- `delete_others_pages`
- `manage_options`
- `edit_users`
- `create_users`
- `delete_users`

The custom content REST endpoint was exercised under the editor user context with an empty JSON payload. Assigned pages 5 and 6 returned HTTP 400 at payload validation; unassigned pages 7 and 8 returned HTTP 403 at authorization.

This verifies the endpoint's permission callback behavior in the local WordPress request harness.

A separate browser-based read-only REST authorization check was performed during Phase 5. Exact HTTP response codes were not recorded in the project verification log, so this check is not used as independent evidence of the endpoint's HTTP status behavior.

Phase 6 regression coverage verifies direct add, update and delete denial and metadata-by-ID protection.

## 8. Administrative Page Builder

### 8.1 Location and Authority

The Nexa CMS administrative page builder is implemented inside WordPress.

It uses the existing WordPress user session and the Nexa CMS authenticated content API. It does not introduce a separate account system or authentication authority.

The builder is available to users who are authorized to edit the selected page. Administrators retain their administrative access.

### 8.2 Implemented Functionality

The builder supports:

- Selecting pages the current user is authorized to manage.
- Retrieving structured content through the authenticated content endpoint.
- Creating sections.
- Editing section-specific content.
- Deleting sections.
- Hiding and showing sections.
- Reordering sections.
- Editing all seven supported section types.
- Managing service items.
- Managing Values items.
- Switching service items between compact and expanded formats.
- Editing expanded service subtitles.
- Adding and removing capabilities.
- Saving structured content through the existing REST endpoint.
- Displaying save status and validation errors.
- Indicating unsaved changes.
- Warning about navigation with unsaved changes.

The builder uses the server-side PHP section schema as the authoritative validation boundary. Client-side validation improves the editing experience but does not replace server validation.

### 8.3 Item Serialization and Unsaved Edits

The builder captures current form values before operations that re-render the section editor.

This prevents unsaved user input from being lost when adding or removing service/value items.

Section-level fields are serialized separately from item-level fields. Item-level fields are serialized into the `items` array rather than being added to the top-level section data.

Expanded service capabilities are serialized as an array of strings.

The capability event binding uses replacement-safe handlers to avoid repeatedly registering duplicate click listeners.

### 8.4 Save and Persistence Behavior

The builder uses GET and PUT /nexa/v1/pages/{id}/draft with WordPress cookie and nonce authentication. Saves send sections, expectedDraftVersion and expectedWorkflowVersion. Stale writes return 409. The /content alias requires the same tokens.

The backend validates submitted structured content before persistence. Unsupported fields and invalid section data are rejected.

The browser regression checks confirmed:

- Existing page content loads in the builder.
- A temporary section can be created and persisted.
- A section can be deleted and its deletion persisted.
- Service item edits survive adding another service.
- Service items can be added and removed.
- Expanded service capabilities can be added and removed.
- Changes can be applied and saved.
- Saved service changes remain after refreshing and reopening the editor.
- Section order changes persist after saving and refreshing.
- Section visibility changes persist after saving and refreshing.

### 8.5 Page Publication Safety

The builder edits only the working draft. It does not publish a WordPress page as part of the structured-content save operation.

The initial Nexa pages retain their existing publication states. No publication transition is authorized by the page-builder implementation.

## 9. Versioning and Compatibility

- Every structured page document has a schema version.
- The current supported schema version is `1`.
- Incompatible or malformed content must fail safely.
- Schema changes must preserve existing content through documented migrations.
- Backend and frontend schemas must remain compatible.

## 10. Separation of Concerns

Contact submissions remain in the existing `nexa_contact_submissions` table.

They are not part of the page content model.

Next.js must not become a second source of truth for page content.

WordPress remains responsible for content editing, accounts, permissions and publication status. Next.js remains responsible for public presentation and frontend interaction.

## 11. Implemented Baseline

The current implementation includes:

1. WordPress page metadata registration.
2. Explicit section schemas and server-side validation.
3. Structured content read and write services.
4. Public API restricted to published pages.
5. Next.js integration through a typed REST API client.
6. Support for compact and expanded service-item formats.
7. Contact form integration with the WordPress backend.
8. Nexa Page Editor role registration.
9. Administrator-managed page assignment and revocation.
10. WordPress page capability mapping for assigned-page restrictions.
11. Permission-enforced structured-content write API.
12. Authorization callbacks for structured page metadata.
13. Dedicated WordPress administrative page builder.
14. Section creation, editing and deletion.
15. Section visibility and ordering controls.
16. Dynamic editing forms for all seven section types.
17. Service and Values item management.
18. Compact and expanded service-item editing.
19. Expanded service subtitle and capability management.
20. Form serialization that preserves unsaved item edits during editor re-rendering.
21. Save feedback and unsaved-change indication.
22. Browser-verified structured-content persistence.

## 12. Phase 5 Verification Record

### 12.1 Frontend and JavaScript

| Verification | Result |
|---|---|
| Builder JavaScript `node --check` | Passed |
| Frontend TypeScript `npx tsc --noEmit` | Passed |
| Frontend ESLint `npm run lint` | Passed |
| Next.js production build `npm run build` | Passed |

The Next.js production build completed successfully and generated the expected routes:

- `/`
- `/about`
- `/contact`
- `/services`
- `/api/contact`

The production build also completed its TypeScript validation.

### 12.2 PHP

All 11 listed Nexa CMS plugin PHP files passed syntax validation using `php -l` inside the running WordPress container.

The verified files were:

1. `nexa-cms.php`
2. `includes/Database/Schema.php`
3. `includes/API/ContactController.php`
4. `includes/API/ContentController.php`
5. `includes/Admin/PagePermissionsAdmin.php`
6. `includes/Admin/PageBuilderAdmin.php`
7. `includes/Security/PagePermissionService.php`
8. `includes/Security/RoleManager.php`
9. `includes/Content/SectionSchema.php`
10. `includes/Content/PageMetadata.php`
11. `includes/Content/PageContentService.php`

The initial recursive PHP lint command encountered a Windows PowerShell quoting issue. The explicit-file checks were subsequently executed successfully.

### 12.3 Browser Regression

The following interactions were exercised in the local WordPress administrative interface:

- Section creation and persistence.
- Section deletion and persistence.
- Services section item editing.
- Compact and expanded service formats.
- Service subtitle and capability editing.
- Preservation of unsaved edits when adding an item.
- Service item removal.
- Capability addition and removal.
- Save and reload persistence.
- Section reordering.
- Section visibility changes.
- Reload verification of ordering and visibility.

A serialization defect discovered during regression was corrected. The final implementation separates section-level fields from item-level fields to prevent unsupported fields from being submitted to the server.

The frontend and PHP syntax checks passed as recorded above.

These checks are local browser and syntax verification. They are not a replacement for a complete automated WordPress integration test suite or comprehensive security assessment.

## 13. Phase 6 verification

The isolated PHP, real HTTP and Edge suites exercise version conflicts,
authorization, legacy metadata preservation, service editing, ordering,
visibility, review and publication. The production Next.js client accepted
all seven section types and both service formats. Rendering checks verified
the home page before and after publication, withdrawal and restoration.
README contains commands and counts. Production hardening and recovery
drills remain operational work.

## 14. Phase 7 validation boundaries

Content schema version 1 is unchanged. The authenticated builder sends
JSON objects with a list of sections. Items and capabilities must also be
JSON lists, including when empty. Objects with numeric keys are rejected.
Section IDs must match the entire 1–80 character identifier. Text is
validated as UTF-8 and bounded at 10,000 Unicode characters per field,
including nested items. The phone field allows 128 characters. Binary
controls are rejected, with tab, carriage return and newline allowed in
text. WordPress sanitizes section text before canonical serialization.

CTA destinations allow a single leading slash or an HTTPS destination
with a host, up to 2,048 bytes. Network-relative links, credentials,
backslashes, whitespace, control characters and encoded CR, LF, NUL or
backslash are rejected. The frontend validates the public slug, schema,
section visibility, item limits and link destinations independently.
Text is rendered with React escaping or escaped WordPress output.

The contact form accepts name, email, subject and message in a JSON
object up to 32 KiB. Next.js counts streamed bytes before parsing. PHP
validates the same field set independently and rejects an invalid email
or subject instead of converting it into a different accepted value.
Contact records remain separate from content snapshots.

See Section 20 of the workflow architecture and README for security
testing, API limits and production considerations.
