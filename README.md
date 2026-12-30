# ForgetFit

A WordPress gym website and operations platform with a black-and-yellow interface. The theme presents the public website; the **ForgetFit Core** companion plugin stores club records and provides staff and member workflows.

**Current versions:** theme `3.6.1`, Core plugin `0.3.0`, database schema `1.3.0`.

![ForgetFit public website preview](screenshot.png)

> The preview shows the public website. The staff dashboard and member portal are separate interfaces. PHP syntax and offline domain/permission checks have passed; live browser and full database workflow verification remain pending because the development agent could not connect to the local services.

## Contents

- [Features](#features)
- [Requirements and installation](#requirements-and-installation)
- [Pages and access](#pages-and-access)
- [How the workflows connect](#how-the-workflows-connect)
- [File locations and responsibilities](#file-locations-and-responsibilities)
- [Data model and permissions](#data-model-and-permissions)
- [Local development](#local-development)
- [Tests and verification](#tests-and-verification)
- [Deployment notes and limitations](#deployment-notes-and-limitations)

## Features

### Public website

- Responsive homepage, club information, program listings, trainer profiles, membership pricing, showcase and reviews.
- Contact/free-pass form with validation, consent, duplicate protection and persistent lead capture when Core is active.
- Editable announcement, hero content, branding and contact details through the WordPress Customizer.
- Dedicated FAQ page, reusable membership answers and five editable starter training guides.
- WordPress posts, archives, search, comments, navigation menus and footer widgets.
- Header links to the staff dashboard or member portal according to the signed-in account.

### Staff dashboard

- Real enquiry totals, lead pipeline, recent enquiries, active offers and recent audit events.
- Shared navigation across the overview, leads, plans, members, payments, schedule and attendance.
- Permission-aware links to public-content editors and homepage settings.
- Empty states and database-table availability reporting; totals refresh when the page reloads.
- Responsive plan records that stack into labelled cards on narrow screens.

### Leads and membership plans

- Lead search, status/source/goal/date filters, staff assignment, internal notes and CSV export.
- Pipeline stages: new, contacted, visit booked, won and lost.
- Convert an enquiry into a member while retaining the source lead link.
- Create/edit plans, prices, currencies, billing periods, benefits, display order and featured status.
- Archive/reactivate offers; public homepage and membership cards read the active plans from Core.

### Members and membership terms

- Create member accounts or reuse existing gym accounts by email without changing staff roles.
- Edit member names and phone numbers; retain membership and progress history.
- Assign a plan with explicit start/expiry dates and an agreed fee for the whole term.
- Renew by creating a new term; reject overlaps with active or paused terms.
- Pause, resume or cancel memberships; derive expired/scheduled status from term dates.
- Cancel future bookings in a paused/cancelled term. Pausing does not extend its expiry.

### Payments and receipts

- Record payments already received by cash, bank transfer or an external card terminal.
- Support partial payments, outstanding balances and printable receipts.
- Store amounts as integer minor units; retain the agreed membership amount and currency independently of later plan-price changes.
- Reject overpayments and duplicate submission tokens.
- Void erroneous ledger entries with a correction reason while retaining the record.

### Classes, bookings, attendance and progress

- Schedule future classes with a trainer account, optional program, location, duration and capacity.
- Reject trainer time conflicts, overlapping member bookings and bookings beyond capacity.
- Require an active membership covering the entire class.
- Allow staff bookings and member self-service booking/cancellation before class start.
- Prevent moving an already-booked class without cancelling and recreating it.
- Record a daily gym visit or attendance for a confirmed booking today; prevent duplicate check-ins.
- Record weight, waist, squat, bench-press and running-distance measurements with member-visible notes.

### Member portal

- Authenticated access to the signed-in member's terms, balances, receipts, bookings, attendance and progress.
- Available classes with remaining places and booking controls.
- Sign-in, sign-out and WordPress password-recovery links.
- Plugin-owned `[forgetfit_member_dashboard]` shortcode and an automatically created portal page.
- No-cache headers for portal and receipt responses, plus ownership checks for private records.

## Requirements and installation

- WordPress 6.6 or later.
- PHP 7.4 or later.
- MySQL or MariaDB; transactional tables are needed for rollback guarantees.
- Apache or another WordPress-compatible web server. Local development uses XAMPP.
- Node.js/npm only for the optional BrowserSync development watcher.
- Composer and the WordPress test library only for PHPUnit integration tests.

### Install the theme

1. Place this repository in `wp-content/themes/forgetfit/`. The repository root is the theme root.
2. In WordPress, activate **ForgetFit** under **Appearance > Themes**.
3. Check the created pages, navigation, demo content and **Appearance > Customize** settings.
4. Replace sample contact details, images, prices and policies before real use.

A theme ZIP must contain a `forgetfit/` directory with `style.css`, `functions.php` and the other theme files directly inside it. Exclude local dependency folders from distribution archives.

### Install the operational companion plugin

1. Copy `companion-plugin/forgetfit-core/` into `wp-content/plugins/forgetfit-core/`.
2. Activate **ForgetFit Core** under **Plugins**.
3. Open **ForgetFit** in the WordPress admin menu.
4. Set the club timezone under **Settings > General**.
5. Open the member portal using the public header link.

For local development, the plugin directory can be a directory junction pointing to the repository's companion-plugin folder, so edits apply immediately. Use either a copy or a junction, not two active copies of the plugin. If you use a copy, copy plugin updates into the installed plugin folder after changing this repository.

### Local file locations

| Item | XAMPP location used by this project |
| --- | --- |
| WordPress installation | `C:\xampp\htdocs\wordpress\` |
| Theme / repository root | `C:\xampp\htdocs\wordpress\wp-content\themes\forgetfit\` |
| Plugin source | `C:\xampp\htdocs\wordpress\wp-content\themes\forgetfit\companion-plugin\forgetfit-core\` |
| Installed plugin or junction | `C:\xampp\htdocs\wordpress\wp-content\plugins\forgetfit-core\` |
| PHP executable | `C:\xampp\php\php.exe` |
| Public website | `http://localhost/wordpress/` |

WordPress configuration, uploads, live database files and XAMPP binaries are outside this repository and are not included in its Git history.

## Pages and access

Paths below are relative to the WordPress installation URL. For this local installation, prepend `http://localhost/wordpress`.

| Page | Path | Access / purpose |
| --- | --- | --- |
| Public homepage | `/` | Visitor-facing website |
| Admin overview | `/wp-admin/admin.php?page=forgetfit` | Staff reports and shortcuts |
| Lead inbox | `/wp-admin/admin.php?page=forgetfit-leads` | Lead-management permission |
| Membership plans | `/wp-admin/admin.php?page=forgetfit-plans` | Plan-management permission |
| Members | `/wp-admin/admin.php?page=forgetfit-members` | Member-management permission |
| Payments | `/wp-admin/admin.php?page=forgetfit-payments` | Payment-management permission |
| Schedule and bookings | `/wp-admin/admin.php?page=forgetfit-schedule` | Schedule-management permission |
| Attendance | `/wp-admin/admin.php?page=forgetfit-attendance` | Attendance-management permission |
| Member dashboard | `/member-dashboard/` normally | Member sign-in and personal records |
| Programs | `/wp-admin/edit.php?post_type=ff_program` | WordPress content-editing permissions |
| Trainer profiles | `/wp-admin/edit.php?post_type=ff_trainer` | Public coach biographies, not staff user accounts |
| Member reviews | `/wp-admin/edit.php?post_type=ff_review` | Public testimonials |
| Training guides | `/wp-admin/edit.php` | WordPress posts |
| Homepage settings | `/wp-admin/customize.php?autofocus[section]=forgetfit_home` | WordPress theme-editing permission |

WordPress may assign a different portal slug if an unrelated page already uses `member-dashboard`. The header uses the stored page ID to link to the actual portal. Public marketing pages use WordPress page/permalink settings rather than a fixed deployment domain. Receipts are opened from authenticated payment links containing a nonce; they are not public documents.

## How the workflows connect

1. **Visitor enquiry:** the public form sends a validated request to the theme handler, which calls Core's lead API. Staff see the persisted enquiry in the inbox and dashboard.
2. **Follow-up:** staff assign an owner, add notes and update the lead stage. **Convert to member** creates or reuses a gym member account and marks the lead won.
3. **Account access:** no invitation is sent automatically. The member uses their email and WordPress password recovery to set a password. Reliable email delivery must be configured first.
4. **Membership:** staff select an active plan, enter the full term dates and agreed total fee. A renewal creates another history row rather than replacing the old term.
5. **Payment:** staff enter the membership term ID and a payment already received. The ledger updates the balance and makes a printable receipt available to authorized staff and that member.
6. **Booking:** staff schedule a class and assign a trainer account. Staff or the member book a place, subject to membership validity, capacity and time conflicts.
7. **Attendance and progress:** staff record check-ins and measurements. Members see those records in their own dashboard.
8. **Public offer changes:** edits in Plans flow into the website pricing cards. Existing membership fee snapshots remain unchanged.

## File locations and responsibilities

All paths in this section are relative to the repository root. Dependency folders are generated locally and are not source files.

### Theme entry points and public templates

| File | Responsibility |
| --- | --- |
| [style.css](style.css) | Theme metadata and public website styling |
| [theme.json](theme.json) | WordPress editor design settings |
| [functions.php](functions.php) | Theme setup, assets, content types, Customizer, essential pages, trial-form processing and Core API integration |
| [header.php](header.php) | Announcement, branding, navigation and dashboard/login links |
| [footer.php](footer.php) | Shared footer, contact information and footer content |
| [front-page.php](front-page.php) | Public homepage sections |
| [index.php](index.php) | WordPress template fallback |
| [home.php](home.php) | Blog index fallback |
| [page.php](page.php) | General pages and shortcode content |
| [page-blog.php](page-blog.php) | Dedicated blog landing page |
| [single.php](single.php) | Single post/content display |
| [archive.php](archive.php) | Archive listings |
| [search.php](search.php) | Search results |
| [404.php](404.php) | Not-found page |
| [comments.php](comments.php) | Comment display and form |
| [template-about.php](template-about.php) | Club/about page |
| [template-contact.php](template-contact.php) | Contact and free-pass page |
| [template-faq.php](template-faq.php) | Frequently asked questions |
| [template-membership.php](template-membership.php) | Membership offers and supporting information |
| [template-programs.php](template-programs.php) | Training-program listing |
| [template-trainers.php](template-trainers.php) | Trainer-profile listing |
| [template-reviews.php](template-reviews.php) | Member testimonials |
| [template-showcase.php](template-showcase.php) | Club showcase |
| [template-privacy-policy.php](template-privacy-policy.php) | Privacy-policy template |
| [template-terms.php](template-terms.php) | Terms template |

### Shared content and assets

| File | Responsibility |
| --- | --- |
| [inc/starter-content.php](inc/starter-content.php) | Starter content and reusable FAQ/blog material |
| [template-parts/card-post.php](template-parts/card-post.php) | Reusable post card |
| [template-parts/form-trial.php](template-parts/form-trial.php) | Free-pass enquiry form markup |
| [template-parts/page-cta.php](template-parts/page-cta.php) | Reusable page call to action |
| [assets/js/main.js](assets/js/main.js) | Public interface interactions and form submission behaviour |
| `assets/images/forgetfit-site-logo-512.png` | Default site logo |
| `assets/images/gym-hero-v3.png`, `assets/images/gym-hero-male-v4.png` | Bundled hero artwork |
| `assets/images/gym-floor-v3.png`, `assets/images/group-training-v3.png` | Bundled gym and group-training artwork |
| [screenshot.png](screenshot.png) | Theme/public website preview image |

### ForgetFit Core plugin

The following paths are under [`companion-plugin/forgetfit-core/`](companion-plugin/forgetfit-core/).

| File | Responsibility |
| --- | --- |
| `forgetfit-core.php` | Plugin metadata, version constants, class loading, activation hook and theme-facing lead/plan APIs |
| `includes/class-plugin.php` | Runtime bootstrapping and feature registration |
| `includes/class-activator.php` | Initial schema, roles and starter-plan installation |
| `includes/class-schema.php` | Versioned table definitions and additive database upgrades |
| `includes/class-roles.php` | Member, trainer, manager and administrator capabilities |
| `includes/class-seeder.php` | Idempotent starter membership-plan seeding |
| `includes/class-audit-log.php` | Append-only operational audit events |
| `includes/class-lead-repository.php` | Lead persistence, queries, workflow changes and notes |
| `includes/class-plan-repository.php` | Plan validation, persistence and public pricing models |
| `includes/class-admin-foundation.php` | Overview registration, navigation, assets, toolbar shortcut and summary queries |
| `includes/views/dashboard.php` | Dashboard page markup and management shortcuts |
| `includes/class-admin-leads.php` | Lead inbox, detail view, filters, export and conversion entry point |
| `includes/class-admin-plans.php` | Membership-plan editor and archive/reactivate actions |
| `includes/class-operations.php` | Business rules for members, terms, payments, sessions, bookings, attendance and progress; permission checks and serialized writes |
| `includes/class-admin-operations.php` | Staff screens, operation forms/handlers and authenticated receipt rendering |
| `includes/class-member-portal.php` | Shortcode portal, page creation, private responses and member-only views |
| `assets/css/admin.css` | Dashboard, lead/plan, operations and member-portal styling |
| `uninstall.php` | Retains business data by default; explicit opt-in data removal |
| `README.md` | Plugin-specific installation and operation reference |
| `composer.json` | PHPUnit/polyfill development dependencies and test command |
| `phpunit.xml.dist` | PHPUnit configuration and test discovery |
| `tests/bootstrap.php` | Standard WordPress PHPUnit test bootstrap |
| `tests/test-schema.php` | Table/schema installation tests |
| `tests/test-roles.php` | Role/capability tests |
| `tests/test-seeder.php` | Starter-plan seeding tests |
| `tests/test-lead-repository.php` | Lead repository integration tests |
| `tests/test-plan-repository.php` | Plan repository integration tests |
| `tests/operations-domain.php` | Standalone offline validation, authorization, ownership and rollback checks using test doubles |
| `tests/operations-smoke.php` | Real WordPress/database workflow checks requiring an isolated test bootstrap |

### Documentation and development configuration

| File | Responsibility |
| --- | --- |
| [README.md](README.md) | Project guide, feature inventory and file map |
| [OPERATIONS-PLAN.md](OPERATIONS-PLAN.md) | Implementation stages, data decisions, scope and verification status |
| [CONTENT-PLAN.md](CONTENT-PLAN.md) | FAQ and starter training-guide content plan |
| [package.json](package.json) | BrowserSync dependency and development scripts |
| [package-lock.json](package-lock.json) | Locked npm dependency versions |
| [bs-config.js](bs-config.js) | Local WordPress proxy, port and watched source files |
| [.gitignore](.gitignore) | Excludes generated dependencies and test caches from Git |

## Data model and permissions

Core prefixes tables with the active WordPress table prefix, normally `wp_`.

| Table suffix | Stored information |
| --- | --- |
| `ff_leads` | Free-pass enquiries, consent, visit preferences, pipeline stage and assignment |
| `ff_lead_notes` | Internal follow-up notes |
| `ff_plans` | Public membership offers |
| `ff_memberships` | User/plan relationship, term dates, status, agreed fee and currency |
| `ff_payments` | Received-payment ledger, submission token and void information |
| `ff_sessions` | Classes, trainers, programs, times, location and capacity |
| `ff_bookings` | Unique member/class relationship and booking state |
| `ff_checkins` | Gym and class attendance |
| `ff_progress` | Member measurements and notes |
| `ff_audit_log` | Operational change events |

Member identities use WordPress users; `ff_phone` and `ff_lead_id` are user metadata. Public programs, trainer biographies and reviews are WordPress custom post types. A trainer biography and a trainer login account are separate records.

| Role | Current access |
| --- | --- |
| Administrator | Full WordPress access plus all ForgetFit capabilities |
| ForgetFit Manager | Club operations including members, payments, scheduling, attendance and reports; no automatic WordPress theme/content-editing privileges |
| ForgetFit Member | Own portal, bookings, receipts, attendance and progress |
| ForgetFit Trainer | Trainer-related capabilities and eligibility for session assignment; a dedicated trainer workspace is not implemented |

Operational mutations validate capabilities and nonces. Member actions derive ownership from the logged-in user rather than a submitted user ID. Booking, ledger and attendance writes share a database advisory lock. Times are stored in UTC and displayed in the WordPress site timezone.

## Local development

Start Apache and MySQL in XAMPP, then open `http://localhost/wordpress/`.

From the repository root:

```sh
npm ci
npm run dev
```

BrowserSync proxies `http://localhost/wordpress` at port `3000` and watches theme PHP/CSS/JavaScript/images and companion-plugin PHP/CSS/JavaScript. Use `npm run dev:no-open` to start without opening a browser. It does not replace WordPress, Apache or MySQL.

The database, uploads, credentials and other installed plugins are not synchronized by Git. Keep plugin copies aligned with the version in this repository when not using a junction.

## Tests and verification

### Offline checks

Run from the repository root:

```powershell
C:\xampp\php\php.exe companion-plugin\forgetfit-core\tests\operations-domain.php
Get-ChildItem companion-plugin\forgetfit-core -Recurse -Filter *.php | ForEach-Object { & C:\xampp\php\php.exe -l $_.FullName }
C:\xampp\php\php.exe -l header.php
git diff --check
```

Offline checks cover exact monetary conversion, date/time boundaries, impossible dates, membership states, denied capabilities, lock contention, booking ownership, commits and rollback on write failure. They use test doubles and do not prove database behaviour or browser layout.

### WordPress PHPUnit suite

In `companion-plugin/forgetfit-core/`, install Composer dependencies, install the standard WordPress test library, set `WP_TESTS_DIR`, and run:

```sh
composer install
composer test
```

### Full operations smoke test

Set `FORGETFIT_SMOKE_BOOTSTRAP` to a disposable WordPress bootstrap that loads the plugin, installs its schema/roles, selects an administrator, defines `FORGETFIT_TEST_ISOLATED=true`, and uses a table prefix beginning `fftest_`. Run:

```powershell
$env:FORGETFIT_SMOKE_BOOTSTRAP = 'C:\path\to\isolated-bootstrap.php'
C:\xampp\php\php.exe companion-plugin\forgetfit-core\tests\operations-smoke.php
```

The smoke test creates fixture members and operational records. Never point it at a live installation. It covers conversion, memberships, payment retries/overpayment/voiding, booking capacity, cancellation, attendance, portal isolation and staff-screen rendering.

**Verification status:** PHP syntax and offline checks passed during implementation. An isolated MariaDB integration run was attempted but local socket permissions blocked the connection. Full database, receipt/booking browser flows and responsive visual verification still need to run in an accessible local or staging installation.

## Deployment notes and limitations

- Back up the database before upgrading. Core applies additive schema changes; it does not replace existing business records.
- Configure and test reliable WordPress email delivery before using password recovery and enquiry notifications. Invitation emails are not sent automatically.
- Exclude authenticated member pages and receipt endpoints from CDN/full-page caches; the plugin sends no-cache responses but external cache configuration still matters.
- Replace demo branding, prices, contact details, testimonials and policy text. Review the [content plan](CONTENT-PLAN.md) against the actual club's services.
- Payment processing, automatic recurring billing, tax invoices, refunds and payment-provider integration are not implemented. The ledger records payments received elsewhere and supports two decimal places.
- A cancellation does not refund money. A void corrects a ledger entry and does not move money. Payment balances do not automatically suspend membership access.
- Legacy membership terms without an agreed amount remain visible; payments against those terms are rejected. Staff must establish a new agreed term rather than invent historical fees.
- Automatic email delivery services, external backups and recovery schedules are deployment configuration, not included integrations.
- Staff lists and portal histories use documented display limits; the Members list is paginated. A full reporting/export suite for all operational tables is not included.
- Deactivation/uninstall retains operational data by default. Only defining `FORGETFIT_CORE_REMOVE_DATA=true` before uninstall opts into permanent removal of Core tables/roles/options. This is not a backup mechanism and does not delete WordPress users or marketing content.

## Author and license

Created by **Safkat Khan**.

- [GitHub](https://github.com/0xSafkat20)
- [LinkedIn](https://linkedin.com/in/0xsafkat20/)

Licensed under GPLv2 or later, as declared in the theme/plugin metadata.


## Architecture at a Glance

```mermaid
flowchart LR
    Visitor[Public visitor] --> Theme[ForgetFit WordPress theme<br/>public website]
    Staff[Staff] --> Core[ForgetFit Core plugin<br/>staff dashboard]
    Member[Member] --> Portal[Member portal]
    Portal --> Core
    Theme --> WP[WordPress]
    Core --> WP
    WP --> DB[(MySQL / MariaDB<br/>club records, schema 1.3.0)]
```

The theme owns presentation; the Core companion plugin owns club data and staff/member workflows, so either side can evolve without rewriting the other.

## Why This Project

Most gym websites are brochure pages. ForgetFit explores the other half: the day-to-day operations behind the brochure — members, plans, payments, attendance, classes, and trainer assignments — inside the WordPress stack many small clubs already use, instead of forcing a separate SaaS tool.

## Current Status

- Theme `3.6.1`, Core plugin `0.3.0`, database schema `1.3.0`
- PHP syntax and offline domain/permission checks have passed
- 🚧 Still in progress: live browser verification and full database-workflow verification against a running WordPress/MySQL stack are pending; this is a portfolio project, not a system in production use at a real gym

## Roadmap

1. Verify the full member lifecycle (join → pay → attend → renew) on a live WordPress + MySQL stack and fix what that surfaces.
2. Add automated checks (PHP lint/tests) in CI.
3. Payment-gateway integration for membership renewals.
4. Reporting exports for attendance and revenue.
