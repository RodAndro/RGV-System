# Mobile app and Supabase boundary

The Flutter employee app connects **directly** to the same Supabase project as
Laravel. It does not call Laravel at runtime and contains no database password
or privileged Supabase key.

## Request path

```text
Flutter app --HTTPS Auth/RPC/Realtime--> Supabase Auth + PostgreSQL
Laravel -------------------------------> Shared Supabase PostgreSQL
```

## Rules

- Supabase Auth, row-level security, and restricted RPCs enforce identity and
  access; the app only decides which controls to show.
- The client uses only the public project URL and publishable key. PostgreSQL
  credentials and the server-only Auth key remain in Laravel configuration.
- Profile, dashboard, inventory, borrowing, cancellation, and return workflows
  use direct Supabase RPCs and Realtime subscriptions.
- Auth sessions, MFA, and password changes are managed by Supabase Auth.

## Account provisioning

An administrator creates or updates an employee at `/admin/users/create`.
Laravel links the employee row with the matching Supabase Auth identity and
synchronizes account changes. A Supabase trigger keeps the Laravel password
hash current when an employee changes their password from the native app. The
trigger normalizes Auth's bcrypt prefix for Laravel while leaving the Supabase
Auth password unchanged.

## Database interface used by the app

| Action | Supabase interface |
|---|---|
| Sign-in, MFA, sign-out, password | Supabase Auth |
| Profile and dashboard | Restricted profile and dashboard RPCs |
| Inventory and QR lookup | Restricted search and lookup RPCs |
| Borrowing and cancellation | Borrow request RPCs |
| Returns | Returnable-request and return RPCs |

## Live updates

The app subscribes to Supabase Realtime for supported employee data changes
and still supports pull-to-refresh.

MFA enrollment and verification are managed by Supabase Auth. Configure the
project URL and publishable key with `SUPABASE_URL` and `SUPABASE_ANON_KEY` Dart
defines when building; the app defaults to the shared project URL.
