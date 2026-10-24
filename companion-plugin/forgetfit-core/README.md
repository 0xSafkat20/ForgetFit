# ForgetFit Core

The operational companion plugin for the ForgetFit theme. Version **0.3.0** uses schema **1.3.0**. Business records remain in the WordPress database independently of the theme's presentation.

## Installation

Copy this folder to `wp-content/plugins/forgetfit-core/`, activate **ForgetFit Core**, and open **ForgetFit** in WordPress admin. During theme development, a directory junction can link that installed location to this source folder.

The theme is required for the full public-site integration and its program/trainer/review content types. The plugin registers the operational screens and `[forgetfit_member_dashboard]` shortcode.

## Features and workflows

- Dashboard with real enquiries, pipeline, plans, recent audit events and content/operations shortcuts.
- Lead inbox with filtering, notes, assignment, CSV export and conversion to a gym member account.
- Membership offers feeding public pricing cards.
- Member profiles, membership terms, renewals, pauses, cancellations and date-based expiry.
- Manual received-payment ledger, partial payments, balances, printable receipts and retained void corrections.
- Class scheduling, trainer assignment, capacity limits, conflict checks and staff/member bookings.
- Daily and class check-ins, duplicate prevention and member progress records.
- Private member portal with own records, available classes and booking cancellation.
- Capability/nonce checks, member ownership checks, advisory-lock serialization and audit logging.

No online charging, automated recurring billing, refunds or invitation emails are performed. WordPress password recovery requires configured email delivery. A dedicated trainer workspace is not yet implemented.

## Source map

| Location | Responsibility |
| --- | --- |
| `forgetfit-core.php` | Entry point, versions, activation and public APIs |
| `includes/class-plugin.php` | Runtime hook registration |
| `includes/class-activator.php` | Activation tasks |
| `includes/class-schema.php` | Tables and additive migrations |
| `includes/class-roles.php` | Roles and capability upgrades |
| `includes/class-seeder.php` | Starter plans |
| `includes/class-audit-log.php` | Change-event persistence |
| `includes/class-lead-repository.php` | Lead queries, persistence, notes and status updates |
| `includes/class-plan-repository.php` | Membership offers and public pricing models |
| `includes/class-admin-foundation.php` | Dashboard queries, navigation, assets and toolbar |
| `includes/views/dashboard.php` | Overview markup |
| `includes/class-admin-leads.php` | Lead admin UI and handlers |
| `includes/class-admin-plans.php` | Plan admin UI and handlers |
| `includes/class-operations.php` | Member/payment/schedule/attendance business rules |
| `includes/class-admin-operations.php` | Staff operations UI, forms, handlers and receipts |
| `includes/class-member-portal.php` | Private member shortcode and page |
| `assets/css/admin.css` | Staff and member portal styles |
| `uninstall.php` | Opt-in data removal |
| `tests/` | PHPUnit integration tests and standalone operations checks |
| `composer.json`, `phpunit.xml.dist` | Test dependencies and configuration |

See the [project README](../../README.md) for every source/test file, page route, data table and deployment workflow, and the [operations plan](../../OPERATIONS-PLAN.md) for implementation scope.

## Tests

Run the offline checks from this directory:

```sh
php tests/operations-domain.php
```

For PHPUnit, install Composer dependencies and the standard WordPress test library, set `WP_TESTS_DIR`, then run `composer test`.

`tests/operations-smoke.php` requires `FORGETFIT_SMOKE_BOOTSTRAP` pointing to an isolated WordPress installation with the plugin installed, an administrator selected, `FORGETFIT_TEST_ISOLATED=true`, and a prefix beginning `fftest_`. It creates test records and must not run against production.

PHP lint and offline checks passed during implementation. Database integration and live browser checks remain pending because the agent environment blocked local service access.

## Data retention

Deactivating or uninstalling retains business data by default. Defining `FORGETFIT_CORE_REMOVE_DATA=true` before uninstall explicitly opts into permanent removal of Core tables, roles and options. Back up first. WordPress member accounts and public content are not removed by that routine.
