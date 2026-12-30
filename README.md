# Nexa Studio

A full-stack content-managed website built using Next.js, WordPress, PHP and MariaDB.

## Source history

The repository was first populated from the completed Phase 6 workspace.
The baseline commits group final files by responsibility. No earlier Git
objects were available. Individual commits can reference later files and
do not represent original milestones or independently runnable releases.
Local backups, environment files and credential-bearing fixtures stay outside Git.

The complete Phase 6 baseline ends at `aa885f4`. Use
`git log --reverse --format="%H %s" aa885f4..HEAD` to list subsequent work
and `git diff --stat aa885f4 HEAD` to review the changes by file.

## Technology Stack

### Frontend
- Next.js 16
- React 19
- TypeScript
- Tailwind CSS
- React Hook Form
- Zod

### Backend
- WordPress 7.2
- PHP 8.3
- Custom Nexa CMS plugin

### Database
- MariaDB 10.11

### Development
- Docker Compose
- Git
- Node.js and npm

## Project Structure

- `frontend/` - Next.js application
- `backend/plugins/nexa-cms/` - Custom WordPress plugin
- `database/` - Database documentation and migrations
- `docker/` - Container-related configuration
- `docs/` - Project documentation

## Prerequisites

- **Docker** and **Docker Compose** (for MariaDB, WordPress, and the database migrator)
- **Node.js** (v24 recommended) and **npm**
- **Git**

## Environment Setup

Before starting the backend or frontend, create the required local environment files (all secret/local env files are gitignored).

### 1. Root backend environment (`.env`)

Copy `.env.example` to `.env` in the repository root and replace the placeholder passwords:

```bash
cp .env.example .env
```

Required variables in `.env`:

```env
DB_NAME=nexa_db
DB_USER=nexa_app
DB_PASSWORD=replace_with_local_secret
DB_ROOT_PASSWORD=replace_with_local_secret
```

### 2. Database migrator environment (`.secrets/migrator-compose.env`)

The `migrator` service in `compose.yaml` (`migration` profile) reads `./.secrets/migrator-compose.env`. Create `.secrets/migrator-compose.env` with privileged database credentials for running schema migrations:

```env
WORDPRESS_DB_HOST=database:3306
WORDPRESS_DB_NAME=nexa_db
WORDPRESS_DB_USER=root
WORDPRESS_DB_PASSWORD=replace_with_local_root_secret
WORDPRESS_TABLE_PREFIX=nexa_
WORDPRESS_DEBUG=1
```

Make sure `WORDPRESS_DB_NAME` and `WORDPRESS_DB_PASSWORD` match `DB_NAME` and `DB_ROOT_PASSWORD` (or your dedicated migrator account) in `.env`.

### 3. Frontend environment (`frontend/.env.local`)

The Next.js frontend requires `NEXA_WORDPRESS_URL` (see `frontend/src/lib/api/config.ts`). Create `frontend/.env.local`:

```env
NEXA_WORDPRESS_URL=http://localhost:8085
```

## Local Development

### 1. Start backend services

From the repository root:

```bash
docker compose up -d
```

- WordPress: http://localhost:8085
- MariaDB runs inside the Compose network (`database:3306`) with a healthcheck.

### 2. Initial WordPress & plugin setup (fresh install only)

1. Open http://localhost:8085 in your browser and complete the WordPress installation wizard.
2. Log in to WordPress Admin (`/wp-admin`), go to **Plugins**, and activate **Nexa CMS**.
3. Run the database migrator check and apply pending schema migrations:

```bash
docker compose run --rm --no-deps migrator --check
docker compose run --rm --no-deps migrator --apply
docker compose run --rm --no-deps migrator --check
```

4. Provision Nexa CMS roles (append `--editors` if you also want to enable submission for all Nexa Page Editors):

```bash
docker compose exec -T wordpress php wp-content/plugins/nexa-cms/bin/provision.php
```

5. (Optional) Install the REST routing rule if using plain permalinks:

```bash
docker compose exec -T -u www-data wordpress php wp-content/plugins/nexa-cms/bin/rest-routing.php
```

6. Create and publish the top-level pages (`home`, `about`, `services`, `contact`) using **Pages → Nexa Page Builder** and **Nexa Workflow** so the Next.js frontend has published content to render.

### 3. Start frontend

```bash
cd frontend
npm install
npm run dev
```

Frontend: http://localhost:3000

### Frontend verification

```bash
cd frontend
npx tsc --noEmit
npm run lint
npm run build
```

## Stop backend

```bash
docker compose down
```

This stops and removes the Compose containers and network. It does not remove named volumes.

**Important:** Do not use `docker compose down -v` during normal development because it removes persistent volumes and can destroy local database and WordPress data.

## Implemented Features

### Public website

- Four-page Next.js public website:
  - Home
  - About
  - Services
  - Contact
- Shared navigation and footer.
- Responsive frontend.
- Typed frontend API integration.
- Next.js server rendering and partial prerendering where applicable.

### WordPress CMS

- Headless WordPress integration.
- Custom Nexa CMS plugin.
- Structured WordPress page content.
- Versioned content schema.
- Seven supported section types:
  - Hero
  - Intro
  - Services
  - Story
  - Values
  - Call to action
  - Contact details
- Compact and expanded service-item formats.
- Server-side content validation and sanitization.
- Public REST API restricted to published pages.
- Authenticated structured-content retrieval and update endpoints.
- Protected structured page metadata.

### Accounts and permissions

- WordPress-managed Nexa Page Editor role.
- Administrator-managed page-level editor assignments.
- Server-side page authorization through WordPress capability mapping.
- Explicit page assignments required for editor accounts.
- Editor capability restrictions for publishing, deletion and user management.
- Administrator access retained.

### WordPress administrative page builder

The Nexa CMS plugin provides a dedicated administrative page builder inside WordPress.

Implemented functionality:

- Permission-aware page selection.
- Structured section editing.
- Section creation and deletion.
- Section visibility controls.
- Section reordering.
- Dynamic editing forms for all seven supported section types.
- Services and Values item management.
- Compact and expanded service-item editing.
- Expanded service subtitles and capabilities.
- Add and remove service/value items.
- Add and remove service capabilities.
- Client-side validation and save feedback.
- Authenticated REST API integration using WordPress credentials and REST nonces.
- Unsaved-change indication.
- Navigation warning for unsaved changes.
- Server-side schema validation before persistence.

The builder uses the existing WordPress account and permission system. Next.js remains the public presentation layer and does not become a second content-management authority.

### Contact

- Contact form integration.
- React Hook Form and Zod validation.
- Next.js API route integration with the WordPress backend.
- Contact submission persistence in MariaDB.

## Phase 5 — Browser Verification

The following checks were performed against the local WordPress installation:

- Builder opened for the four Nexa content pages.
- Existing structured content loaded.
- Temporary section creation and persistence verified.
- Section deletion and persistence verified.
- Services section editing exercised.
- Compact and expanded service formats exercised.
- Service subtitle and capability editing exercised.
- Unsaved service edits preserved when adding another service after the serialization correction.
- Service item removal exercised.
- Capability addition and removal exercised.
- Changes saved and verified after refreshing.
- Section reordering verified.
- Section visibility changes verified.
- Ordering and visibility persistence verified.
- Existing WordPress publication states preserved.

Two defects discovered during browser regression were corrected:

1. Adding an item previously discarded unsaved form edits. The builder now captures the current form state before re-rendering.
2. Item-level fields were initially included in top-level section serialization, causing the backend to reject unsupported fields. Serialization now separates section-level fields from item-level data.

Capability event handlers were also corrected to avoid repeatedly registering duplicate click handlers.

## Phase 5 Verification Results

| Verification | Result |
|---|---|
| Builder JavaScript `node --check` | Passed |
| Frontend TypeScript `npx tsc --noEmit` | Passed |
| Frontend ESLint | Passed |
| Next.js production build | Passed |
| PHP syntax checks — 11 listed plugin files | Passed |

The Next.js production build completed successfully and generated the expected routes:

- `/`
- `/about`
- `/contact`
- `/services`
- `/api/contact`

The production build also completed its TypeScript validation.

All 11 listed Nexa CMS plugin PHP files passed `php -l` inside the running WordPress container.

The initial recursive PHP lint command encountered a Windows PowerShell quoting issue. The subsequent explicit-file checks passed.

These are local verification results. They do not represent a complete automated backend integration or security test suite.

## Project Status

| Phase | Scope | Status |
|---|---|---|
| Phase 1 | Project foundation and environment | Complete |
| Phase 2 | Public website and shared UI | Complete |
| Phase 3 | CMS architecture and Next.js integration | Implemented and locally verified |
| Phase 4 | User accounts and page-level permissions | Implemented and locally verified |
| Phase 5 | Admin editing experience and content APIs | Complete — implementation and listed local verification passed |
| Phase 6 | Draft, review, approval and publishing workflow | PH6-02 through PH6-10 implemented and locally verified |
| Phase 7 | Security and comprehensive testing | PH7-01 through PH7-09 implemented and locally verified |
| Phase 8 | Production preparation and deployment | Upcoming |

## Permission Model

WordPress is the authority for user accounts and page-editing authorization.

Nexa Page Editor accounts require explicit page assignments. Administrators retain their administrative access.

Page assignments are checked server-side and are not merely a user-interface restriction. The structured-content API uses WordPress page-edit capabilities and the Nexa page-permission service.

A page stays private until an authorized publisher activates an approved revision.

## Documentation

- `README.md` - Project overview, development instructions and implementation status.
- `docs/CMS_CONTENT_MODEL-v1.2.md` - Structured content model, section definitions, validation, permissions and page-builder behavior.
- `docs/PHASE6_WORKFLOW_ARCHITECTURE.md` - Phase 6 workflow lifecycle, permissions, immutable revisions, approval, publication, withdrawal and audit architecture.

Project documentation must be updated whenever implementation or architectural decisions change.

## Phase 6 workflow

All four Nexa development pages were already published when Phase 7 began. Open **Pages → Nexa Page Builder** to edit a working copy. Pages without a working copy initially load preserved legacy sections. Save a draft before submitting it. The first save creates a separate working copy. Reload on a conflict and reconcile edits before retrying.

An operator can explicitly provision the roles with the following commands. The second command also enables submission for **all** Nexa Page Editors. Omit it to keep existing editor privileges unchanged. Neither command assigns a user to a page.

```powershell
docker compose exec -T wordpress php wp-content/plugins/nexa-cms/bin/provision.php
docker compose exec -T wordpress php wp-content/plugins/nexa-cms/bin/provision.php --editors
```

Use **Users** to select the appropriate role and **Nexa CMS** to grant the corresponding page responsibility. An editor assignment never grants review or publication scope. Administrators can operate across pages. Even an administrator needs another account to approve their own submission.

1. Use a top-level WordPress page with a unique lowercase slug, empty native body and excerpt, and no password. Managed pages have native edits, deletion and direct structured metadata writes blocked.
2. In the builder, save and submit. In **Nexa Workflow**, inspect the immutable revision and claim it. Release, request changes with feedback, or approve. The builder shows feedback for corrections.
3. In the publishing queue, inspect the approved revision before publication. Withdraw with a reason or select a previously published revision for restoration. Page history includes actors, reasons and hash evidence.
4. Public clients keep using `/?rest_route=/nexa/v1/pages/{slug}`. WordPress publication and verified Nexa publication are both required. Unpublished pages return 404.

### Database and routing

The development site uses schema 3, four immutability triggers and the CRUD-only `nexa_app` account. Keep the separate migrator environment outside source control. Verify first. Apply only for an installation or upgrade after a new backup and a successful isolated trial.

```powershell
docker compose run --rm --no-deps migrator --check
docker compose run --rm --no-deps migrator --apply
docker compose run --rm --no-deps migrator --check
```

For the Compose Apache site on plain permalinks, install the optional REST rule once. It preserves the existing directives and creates a uniquely named backup. Verify that the REST index returns JSON. Leave the existing permalink setting unchanged.

```powershell
docker compose exec -T -u www-data wordpress php wp-content/plugins/nexa-cms/bin/rest-routing.php
curl.exe -I http://localhost:8085/wp-json/
```

See [Section 19](docs/PHASE6_WORKFLOW_ARCHITECTURE.md#19-implementation-status-and-verification-record) for API fields, recovery, migration safeguards and limitations.

## Phase 7 security and testing

See [the security review](docs/PHASE6_WORKFLOW_ARCHITECTURE.md#20-phase-7-security-review-and-acceptance) for controls, corrected issues, evidence and operational limits. The database stays on schema 3. No existing site migration or user provisioning is needed for this update.

WordPress revokes existing sessions when stored role membership or privileges change. Assignment checks remain live. API writes require JSON and reject unknown fields. Send only the two expected versions on submit. Contact requests are limited to 32 KiB and other Nexa requests to 1 MiB. Contact and page responses never need workflow metadata on the public frontend.

### Reproduce the local acceptance suite

Use Docker Compose, Node 24, installed frontend dependencies and Edge. Run from the repository root. Build the frontend first using the commands above. The separate `nexa-ph6-fixture` project uses synthetic credentials, temporary filesystems and localhost ports 18085 and 18086. The frontend security test uses 18087 and an ephemeral loopback port for its mock upstream. The setup helper creates missing test configuration on a fresh checkout and leaves an existing pair untouched. Keep local fixture files and database logs private. Run the render test once per fresh fixture because it creates a page named `home`. Omit `--render` for repeat runs using random slugs.

```powershell
npm.cmd ci --prefix tests --ignore-scripts
.\tests\initialize-fixture.ps1
docker compose -f tests/compose.yaml up -d --wait
docker compose -f tests/compose.yaml logs setup | Select-String 'verification|Schema version'
docker compose -f tests/compose.yaml exec -T wordpress php /tests/workflow.php
docker compose -f tests/compose.yaml exec -T wordpress php /tests/security.php
node tests/database.mjs
node tests/session.mjs
node tests/http.mjs --render
node tests/browser.mjs
node tests/frontend-security.mjs
docker compose -f tests/compose.yaml down
```

The final command discards only the test project's temporary site and database. Keep the explicit Compose file argument.

Phase 7 passed **464 checks** across these suites. This includes the original 211 Phase 6 checks and 253 additions. The HTTP total includes production rendering and the contact round trip. The PHP submission helper now sends just the documented tokens. Reruns are counted once.

| Local check | Result |
|---|---|
| PHP repository, service, permissions, REST and database checks | 161 passed |
| PHP validation, identity, authorization and evidence consistency | 96 passed |
| Runtime and migration accounts, schema, triggers and CLI guards | 31 passed |
| Real WordPress sessions, scopes, revocation and expiry | 70 passed |
| HTTP, concurrent operations, contact, TypeScript client and production rendering | 53 passed |
| Next.js security with isolated upstream responses | 36 passed |
| Headless Edge builder and workflow assertions | 17 passed |
| Fresh migration, repeat migration and schema check | Passed |
| PHP lint and JavaScript syntax | 24 plugin PHP files, 7 test PHP files and 7 scripts passed |
| Frontend type check, lint and production build | Passed |

## Remaining work

Production operations include backup restore drills, monitoring, independent security review and deployment cache configuration.
