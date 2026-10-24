# Gym operations implementation plan

## Data and security
- Reuse WordPress member accounts and existing membership, session, booking, attendance and progress tables.
- Add an append-only payment ledger with voids, unique submission tokens and membership price/currency snapshots. Existing memberships need an explicit agreed amount before payment recording.
- Validate permissions and nonces on every mutation; members can only act on their own records.
- Serialize operational writes with a database advisory lock to prevent overbooking and duplicate check-ins/payments.
- Store timestamps in UTC; accept/display dates in the WordPress site timezone.

## Connected workflows
1. Members: create a member or convert a lead without changing existing staff roles; edit name/phone; retain lead linkage.
2. Memberships: assign an active plan, explicit term dates and agreed amount; renew with a new history row; pause, resume or cancel. Derive expiry from dates, with no cron dependency.
3. Payments: record cash/bank/card-terminal payments already received, show balances and printable receipts, and void erroneous entries with a reason. No online payment processing or card data storage.
4. Schedule: create/edit classes, assign a trainer, set capacity, reject conflicts, and cancel future classes with their bookings.
5. Bookings: staff booking and member self-service; require a membership covering the class, enforce capacity, allow cancellation before class start.
6. Attendance/progress: staff daily or booked-session check-in with duplicate prevention; record member progress metrics.
7. Member portal: authenticated membership history, balance, receipts, bookings, available sessions, attendance and progress. Use a plugin-owned shortcode page and expose a logged-in toolbar link.

## Verification
- PHP lint and repository whitespace checks.
- Isolated domain-rule checks for money, dates, membership windows and authorization.
- WordPress integration tests for membership assignment, payments, booking capacity, cancellation and account isolation where test dependencies are available.
- Live browser and database checks require reachable Apache/MySQL; report unavailable checks honestly.

## Deployment scope
Automatic additive schema upgrade; no deletion or replacement of existing records. Back up the database before production activation. Email transport and automated external backups remain deployment configuration; the application provides account recovery through WordPress and does not send invitations automatically.

## Completion record
All seven workflow stages are implemented. Offline validation covers amounts, timezone boundaries, permissions, lock contention, record ownership and rollback. The database smoke test is included; its execution was blocked by local socket permissions in the agent sandbox. Live browser layout and end-to-end XAMPP checks remain pending. External email delivery, backup destinations and an online payment gateway require deployment configuration.
