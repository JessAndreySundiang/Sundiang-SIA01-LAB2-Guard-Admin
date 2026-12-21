# SIA01 Laboratory 2 — Guard the Admin Door

University admin authentication built with plain PHP 8.1+ and MySQL/MariaDB: staff signup, login, logout, a protected audit dashboard, and one-time password reset links. No framework, no Composer, no JavaScript frontend, no extra tables or pages.

> Synthetic data only. Use addresses ending in `@university.example`. Never enter real credentials or personal data.

## Requirements

- PHP 8.1+ with `pdo_mysql` (application runtime) and `pdo_sqlite` (unit tests)
- MySQL 8 or MariaDB, with a database named `sia01_admin` (`utf8mb4` / `utf8mb4_unicode_ci`)
- A browser and, optionally, the MySQL command-line client

## 1. Check PHP and extensions

```powershell
php -v
php -m | Select-String -Pattern 'pdo_mysql|pdo_sqlite'
```

Linux/macOS: `php -m | grep -iE 'pdo_mysql|pdo_sqlite'`. Both `pdo_mysql` and `pdo_sqlite` must be listed.

## 2. Create the database (once)

```powershell
# If mysql is on PATH:
mysql -u root -p -e "CREATE DATABASE sia01_admin CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# XAMPP on Windows (default local root account has an empty password):
& 'C:\xampp\mysql\bin\mysql.exe' -u root -e "CREATE DATABASE sia01_admin CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

Tables are created automatically from `schema.sql` on the first request (`db.php` runs the schema with `CREATE TABLE IF NOT EXISTS`).

## 3. Environment variables (optional overrides)

| Variable | Default | Purpose |
| --- | --- | --- |
| `DB_HOST` | `127.0.0.1` | MySQL/MariaDB host |
| `DB_PORT` | `3306` | MySQL/MariaDB port |
| `DB_NAME` | `sia01_admin` | Database name |
| `DB_USER` | `root` | Database user |
| `DB_PASS` | *(empty)* | Database password |

PowerShell example (session only, do not commit credentials):

```powershell
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3306'
$env:DB_NAME = 'sia01_admin'
$env:DB_USER = 'root'
$env:DB_PASS = ''
```

Linux/macOS example: `export DB_PASS='your-local-password'`.

For anything beyond a local lab, create a dedicated least-privilege database user instead of `root`, and never commit that password.

## 4. Start the development server

```powershell
cd "C:\xampp\htdocs\SIA01 - Lab 2 Guard Admin"
php -S 127.0.0.1:8080
```

Open <http://127.0.0.1:8080/>. `index.php` redirects to `admin.php` when signed in, otherwise to `login.php`.

## 5. Run the automated tests

```powershell
php tests/run.php
```

- Uses an in-memory SQLite database (`tests/schema.sqlite.sql`); it never touches MySQL.
- Prints one `PASS` line per test and ends with `All 16 tests passed.`
- Exits with code `0` only when all 16 tests pass.

## 6. Clean-slate reset

```powershell
& 'C:\xampp\mysql\bin\mysql.exe' -u root -e "DROP DATABASE IF EXISTS sia01_admin; CREATE DATABASE sia01_admin CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

Or, with `mysql` on PATH:

```powershell
mysql -u root -p -e "DROP DATABASE IF EXISTS sia01_admin; CREATE DATABASE sia01_admin CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

Dropping the database removes all synthetic admins, reset tokens and audit rows. The next HTTP request recreates the three tables from `schema.sql`. Use this before capturing final evidence.

## 7. Manual smoke path

1. **Sign up** at `signup.php` with a synthetic address ending in `@university.example` and a password of at least 12 characters containing a letter and a digit. A duplicate address is rejected with one message regardless of letter case.
2. **Log in** at `login.php`. The dashboard (`admin.php`) shows the signed-in email and the latest 20 `audit_log` rows (UTC timestamps).
3. **Log out** with the POST + CSRF button in the header. Opening `admin.php` afterwards redirects to `login.php`.
4. **Forgot password** at `forgot.php`. The public message is always: "If an account exists for that address, a password reset link has been generated."
   - **Teaching mode only:** there is no mail server. For a registered address the page also shows a clearly labelled local link `reset.php?token=...`. The raw token is never written to `audit_log`; only its SHA-256 hash is stored.
5. **Reset** at the local link with a new password and confirmation. The password changes once, the token is marked used, any signed-in admin session is cleared, and you are redirected to `login.php`. Reusing, expiring or guessing the link fails with "This reset link is invalid or has expired."
6. **Dashboard without login:** visiting `admin.php` directly redirects to `login.php` with a flash message; the audit table is not queried.

## File map

| File | Responsibility |
| --- | --- |
| `schema.sql` | MySQL tables `admins`, `password_resets`, `audit_log` with keys, indexes and `ON DELETE CASCADE` FK |
| `db.php` | `open_database(): PDO` from environment variables, exception mode, `FETCH_ASSOC`, applies `schema.sql`, sets `$pdo` |
| `helpers.php` | Constants, session setup, `h()`, CSRF token/field/check, redirect, flash, auth guards, client IP, audit logger, email/password validators |
| `auth.php` | Pure service functions: `create_admin`, `verify_credentials`, `issue_reset_token`, `reset_password_with_token` |
| `layout.php` | `page_header()` / `page_footer()` with nav, CSRF logout form and flash rendering |
| `bootstrap.php` | Requires the four shared files, sends security headers, starts the session |
| `index.php` | Redirects authenticated admins to `admin.php`, others to `login.php` |
| `signup.php` | Staff signup form + POST handler |
| `login.php` | Login form + POST handler; regenerates session ID; generic failure message |
| `forgot.php` | Reset request form + POST handler; teaching-mode local link |
| `reset.php` | One-time reset form + POST handler; invalidates admin session on success |
| `admin.php` | Protected dashboard; `require_admin()` runs before the latest-20 `audit_log` query |
| `logout.php` | POST-only CSRF-protected logout; audits, clears session, expires cookie, destroys session |
| `style.css` | Minimal stylesheet using the lab design tokens |
| `tests/schema.sqlite.sql` | SQLite mirror of `schema.sql` for the in-memory test database |
| `tests/run.php` | 16-test dependency-free suite |
| `docs/diagrams.md` | Context, component/container, sequence and data-model Mermaid diagrams |
| `docs/submission-sheet.md` | Part A answer sheet, Part C 13-case matrix, Part D reflection, security review checklist |

## Security controls implemented

- **Passwords:** `password_hash(..., PASSWORD_DEFAULT)` at rest; `password_verify()` at login; never stored or logged in plaintext.
- **Reset tokens:** 32 random bytes (`bin2hex(random_bytes(32))`), only `hash('sha256', $token)` stored, 30-minute UTC expiry, `used_at` single-use marker; consumed inside a transaction that selects by `token_hash = ? AND used_at IS NULL AND expires_at > ?` (bound UTC now), updates the password and `used_at`, commits, and rolls back on any `Throwable`.
- **CSRF:** 32-byte session token, hidden `csrf` field in every form, `hash_equals()` check on every POST; failure returns HTTP 419 with "Request rejected: invalid or missing security token. Go back and reload the form." and changes nothing.
- **Sessions:** `HttpOnly`, `SameSite=Lax`, `Secure` when HTTPS is active; `session_regenerate_id(true)` before storing the admin on login and again on successful reset; logout clears `$_SESSION`, expires the cookie and calls `session_destroy()`.
- **Authorization:** `admin.php` calls `require_admin()` before reading any audit data.
- **Validation:** only `@university.example` addresses (normalised lowercase, trimmed), password >= 12 characters with at least one letter and one digit, `filter_var(..., FILTER_VALIDATE_EMAIL)`.
- **Database:** PDO prepared statements with bound parameters for every query containing input; exceptions on error; `utf8mb4`.
- **Output:** every dynamic value passes through `h()` (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`).
- **Headers:** `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: same-origin`.
- **Audit:** `admin_signup`, `login_success`, `login_failure`, `reset_requested`, `reset_completed`, `logout`; never contains passwords or raw reset tokens.
- **Generic errors:** `'Invalid email or password.'` for both unknown email and wrong password; one generic forgot-password message.
