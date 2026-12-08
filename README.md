# Wolf Auth

Standalone OpenID Connect provider written in plain PHP (no framework such as
Symfony or Laravel). It only relies on two small libraries:

- [`league/oauth2-server`](https://oauth2.thephpleague.com/) — implements the
  OAuth2 Authorization Code (+ PKCE) and Refresh Token grants.
- [`firebase/php-jwt`](https://github.com/firebase/php-jwt) — used to sign the
  OIDC `id_token`.

Everything else (routing, HTTP request/response, DB access, controllers,
session-based login page) is hand-written under [`src/`](src).

## Endpoints

| Method | Path                                   | Purpose                              |
|--------|-----------------------------------------|---------------------------------------|
| GET/HEAD | `/`                                   | Public account homepage               |
| GET    | `/.well-known/openid-configuration`     | OIDC discovery document               |
| GET    | `/.well-known/jwks.json`                | Public signing key (JWKS)             |
| GET    | `/oidc/authorize`                       | Authorization endpoint (code + PKCE)  |
| GET/POST | `/signin`                              | Login form                            |
| GET/POST | `/signin/otp`                          | Second sign-in step (OTP code)        |
| GET/POST | `/profile/edit`                         | Edit own first name, last name, email |
| GET    | `/auth/email/verify`                    | Email verification link target         |
| POST   | `/profile/email/verification`           | Send the verification email again      |
| GET/POST | `/profile/password`                     | Change own password (current required) |
| GET/POST | `/profile/otp`                         | Two-factor authentication settings    |
| GET/POST | `/auth/password/forgot`               | Request a password reset link         |
| GET/POST | `/auth/password/reset`                | Set a new password using a reset token |
| GET    | `/logout`                               | Clears the session (end_session)      |
| GET    | `/impersonate?ticket=…`                 | Start an impersonation (see below)    |
| GET    | `/impersonate/stop`                     | Back to the administrator's session   |
| POST   | `/oidc/token`                           | Token endpoint                        |
| GET/POST | `/oidc/userinfo`                      | OIDC UserInfo endpoint                |

### OIDC CORS

Set `OIDC_CORS_ALLOWED_ORIGINS` to a comma-separated list of exact frontend
origins, e.g. `http://localhost:4200,https://club.example.com`. Origins include
the scheme and optional port, without a path or trailing slash. Wildcards and
`null` origins are not supported. Development defaults to
`http://localhost:4200`; the example production configuration allows none until
configured. The Compose auth service forwards this variable; recreate that
service after changing its environment.

CORS applies only to the OIDC routes above, including discovery and JWKS, not
to account pages or external Google/Microsoft callbacks. Allowed origins receive
`Access-Control-Allow-Origin` on successful responses, redirects and errors,
with `Vary: Origin`. `WWW-Authenticate` is exposed for UserInfo error handling.
Cookies/credentialed cross-origin requests are not enabled: navigate to the
authorization endpoint normally, and use tokens for API requests.

`OPTIONS` preflights return 204 without invoking authentication or token
processing. Allowed methods match each endpoint (GET for authorize/discovery/
JWKS, POST for token, GET/POST for UserInfo); allowed request headers are
`Content-Type` and `Authorization`. An unapproved origin, method or header
returns 403 without CORS permission. Preflight permissions are cached for
600 seconds. Requests without an Origin continue to work normally.

Run the CORS and OIDC tests with:

```sh
php vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests/Oidc
```

### Homepage

The root route (`auth-home`) renders a responsive, translated Tailwind homepage.
Guests can sign in, create an account or request a password reset. Signed-in
users see links to their profile and sign out instead. The page does not consume
any pending OAuth authorization request and is served with `Cache-Control:
no-store` because its links depend on the session. Other methods return 405.

On an existing installation, remove the generated `cache/services.php` so the
new `auth.home` controller registration is loaded.

Run the homepage tests with:

```sh
php vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests/Auth/HomeControllerTest.php
```

### Password reset

The sign-in page links to the forgot-password form. Both forms require a session
CSRF token on POST. Reset links expire after one hour, are stored only as SHA-256
hashes and can be used once. A successful reset invalidates all password-reset
tokens for that user; it does not automatically log the user in. Passwords must
contain 8 to 72 bytes (the existing password encoder uses bcrypt).

The `auth_user_token` table is created by the database migrations (see
[Database migrations](#database-migrations)). Remove the generated
`cache/services.php` and `cache/entities.php` so the next request rebuilds the
service and entity definitions.

Email delivery uses the existing `mailer` service (`App\Core\Mail\Mailer`).
Configure `mail.from` and `mail.smtp` in the active parameters file, following
`config/parameters.example.php`: `MAIL_FROM_EMAIL`, `MAIL_FROM_NAME`, `SMTP_HOST`,
`SMTP_PORT`, `SMTP_USERNAME`, `SMTP_PASSWORD`, and `SMTP_ENCRYPTION`.
`app.name` (`APP_NAME`, "Wolf Auth" by default) is the server's name shown to
users: page titles, the header of every page (all use the auth layout), every email (also the sender name when `mail.from.name` is
empty) and authenticator apps when `auth.otp.issuer` (`OTP_ISSUER`) is empty.
`contact.email` (`CONTACT_EMAIL`) is the club address given in security emails
(the email change notice sent to the former address, the password change
alert, the email verification link and the password reset link, also as their Reply-To); when empty, `mail.from.email` is used.
The reset email has subject, HTML and text templates under
`views/mails/auth/password/`.

Without a configured sender and SMTP server, valid forgot-password submissions
return HTTP 503 without creating a token or claiming that an email was sent.
No account lookup occurs in this case. Failed delivery also revokes the newly
created token and returns HTTP 503.
Links use the configured `base_url` (never the incoming Host header).
With delivery enabled, known and unknown emails receive the same success message.
Requests are limited to one per minute per session; add IP-based rate limiting at
the reverse proxy before exposing this publicly. Delivery failures are logged
without including email addresses or tokens.

Run the password-reset tests with:

```sh
php vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests/Auth
```

### Two-factor authentication (OTP)

Users can protect their account with a time-based one-time password (TOTP,
RFC 6238: SHA-1, 6 digits, 30 seconds), generated by any authenticator app
(Google/Microsoft Authenticator, Aegis, 2FAS…).

- **Enrollment** (`/profile/otp`, linked from the profile): a QR code (and the
  key for manual entry) is shown; OTP is enabled once the user types a valid
  code. Ten single-use recovery codes are then shown, once.
- **Sign-in**: when OTP is enabled, a valid password redirects to
  `/signin/otp` instead of signing in. The user has 5 minutes to type a code
  from the app or a recovery code; the session then records
  `login_data = ['mfa' => 'otp']`.
- **Protection**: a code is accepted with ±30 s of clock drift and only once.
  After 5 consecutive wrong codes the OTP check of the account is locked for
  15 minutes (even for a valid code).
- **Management**: generating new recovery codes requires the password;
  disabling OTP requires the password and a code.
- **Lost phone and recovery codes**: an administrator disables OTP with
  `php bin/console user:otp-disable <email>`.

Storage: table `auth_user_otp` (migration `20261204000000_create_user_otp`),
the secret being encrypted with libsodium. Recovery codes are stored as keyed
hashes in `auth_user_token` (`token_type = 'otp-recovery'`). The key derives
from the `auth.otp.encryption_key` parameter, or `auth.oidc.encryption_key` when it is
not set: changing it makes the stored secrets unreadable, so users would have
to disable (via the command above) and enroll again.

Run the OTP tests with:

```sh
php vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests/Auth/OtpTest.php
```

### UserInfo

Send the access token (not the ID token) in the `Authorization: Bearer` header:

```sh
curl -H "Authorization: Bearer $ACCESS_TOKEN" \
  https://your-issuer.example/oidc/userinfo
```

The endpoint validates the token's signature, validity period and revocation
status, then loads the current user. The `openid` scope is required. The JSON
response always includes `sub`, matching the subject of the ID token:

- `profile` adds `name`, and `given_name` / `family_name` when available.
- `email` adds `email` and the boolean `email_verified` from the stored user
  verification status. An email is unverified unless explicitly marked as
  verified. The ID token uses the same status when the `email` scope is granted.

Missing, invalid, expired or revoked tokens, tokens without a user, and deleted
users return HTTP 401 with a Bearer challenge. Missing `openid` returns HTTP 403
with `insufficient_scope`. Other HTTP methods return 405. Responses are not cached.

Run the focused UserInfo tests with:

```sh
php vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests/Oidc
```

When updating service definitions in an existing installation, remove the
generated `cache/services.php` file so the next request rebuilds it.

### Roles and permissions

Permissions are defined in code (`App\User\Role\Permissions`): `users.manage`,
`roles.manage`, `billing.view`, `billing.edit`, `event.view`, `event.edit`, and
for memberships one `view`/`edit` pair per resource:
`membership.campaign.*` (campaigns, their periods, lessons and settings),
`membership.request.*` (membership requests) and `membership.subscription.*`
(members and their subscriptions), plus `membership.registration` and
`event.registration` (registration forms of the website). Roles group
permissions and are
managed from the club application; a user receives the permissions of all
their roles (`auth_role`, `auth_role_permission`, `auth_user_role`). The
`admin` system role always has every permission, including those added later
to the catalogue, and can be neither edited nor deleted.

With the `roles` scope (granted to the `club` client), the ID token and
UserInfo contain the `roles` and `permissions` claims. The ID token is renewed
with every token refresh, so role changes reach the club within one access
token lifetime. Clients use these claims to adapt their interface only.
Hiding a control is not a protection: the APIs check the permissions
themselves. For that, the access token (JWT) also carries:

- `permissions`: the permissions of the user's roles when the token was
  issued (renewed with every token refresh);
- `iss`: the issuer (`auth.oidc.issuer`);
- `email` and `email_verified` with the `email` scope (the club API finds the
  user's event registrations made with their verified address);
- the `kid` header, so that resource servers find the signing key in
  `/.well-known/jwks.json`.

OAuth clients acting on their own behalf (`client_credentials` grant, enabled
for the clients whose `grant_types` include it) get the permissions of their
roles (`auth_oauth_client_role`) in their access token, whose subject is the
client id. The WordPress site uses it to call the club API: the `wordpress`
client has the `site` role ("Site web"), with the `membership.registration`
and `event.registration` permissions (public registration forms), and the
`api` scope (migration `20261127200000_create_client_roles.php`).

To prevent privilege escalation, a user can only:

- grant or revoke roles, and create, edit or delete roles, whose permissions
  they all have themselves;
- modify or delete users who have no permission that they lack;
- not change their own roles nor delete their own account.

These operations return 403 `forbidden` otherwise. To make the first
administrator:

```sql
INSERT INTO auth_user_role (user_id, role_id)
SELECT id, 'admin' FROM auth_user WHERE email = 'admin@example.com';
```

The catalogue is also stored in the `auth_permission` table, which
`auth_role_permission` references (foreign key). The code stays the source of
truth: the `PermissionSeeder` synchronises the table with it, inserting new
permissions, updating descriptions and deleting the permissions removed from
the catalogue (which revokes them from every role). The Docker entrypoint runs
it after the migrations; elsewhere, run it after adding or removing a
permission, otherwise granting a new permission fails on the foreign key:

```sh
APP_ENV=development vendor/bin/phinx seed:run -s PermissionSeeder
```

The production deployment (`bin/deploy.sh`) runs the migrations but not the
seeder. Renaming or splitting a permission must therefore be done by a
migration that also moves the existing grants, otherwise the roles lose them
(see `20261127100000_split_membership_permissions.php`).

Default club roles are created by the `RoleSeeder` (it synchronises the
permissions first). It only creates the missing roles and never modifies an
existing one; it is not run on start, so that a deleted role does not come
back:

| Role | Permissions |
|------|-------------|
| `bureau` — Membre du bureau | `billing.view`, `event.view`, `membership.*.view` |
| `tresorier` — Trésorier | `billing.view`, `billing.edit`, `membership.*.view` |
| `secretaire` — Secrétaire | `event.view`, `membership.*.view`, `membership.*.edit` |
| `evenements` — Responsable événements | `event.view`, `event.edit` |

```sh
APP_ENV=development vendor/bin/phinx seed:run -s RoleSeeder
```

The `20261126000400_create_roles` migration creates the tables and the `admin`
role, gives it to the users flagged `is_admin` and drops that column; its
rollback restores the column from the `admin` role.

### User administration API

Used by the `club` application. Every request needs an access token
(`Authorization: Bearer …`) carrying the `users` scope, issued to a user with
the required permission. Otherwise the API returns 401 (`invalid_token`) or 403
(`insufficient_scope` / `access_denied`).

| Method | Path | Permission | Purpose |
|--------|------|------------|---------|
| GET | `/api/users?page=1&size=10&sort=lastname\|asc,firstname&search=jane` | `users.manage` | List: `{items, total, page, size}` (`size` ≤ 100) |
| POST | `/api/users` | `users.manage` | Create (201) |
| GET | `/api/users/{id}` | `users.manage` | Read |
| PUT / PATCH | `/api/users/{id}` | `users.manage` | Partial update: only the fields sent are changed |
| DELETE | `/api/users/{id}` | `users.manage` | Delete (204) and revoke the user's tokens and codes |
| POST | `/api/users/{id}/impersonation` | `users.impersonate` | Ticket to sign in as the user: `{redirect}` (see Impersonation) |
| GET | `/api/permissions` | `roles.manage` or `users.manage` | Catalogue of permissions |
| GET | `/api/roles` | `roles.manage` or `users.manage` | Every role with its permissions and `user_count` |
| POST | `/api/roles` | `roles.manage` | Create (201); the identifier is derived from `label` unless `id` is given |
| GET | `/api/roles/{id}` | `roles.manage` or `users.manage` | Read |
| PUT / PATCH | `/api/roles/{id}` | `roles.manage` | Partial update (`label`, `description`, `permissions`) |
| DELETE | `/api/roles/{id}` | `roles.manage` | Delete (204); its users lose it |

User fields (JSON): `email`, `firstname`, `lastname`, `name` (defaults to
"firstname lastname"), `password` (8–72 bytes), `email_verified`, `roles`
(list of role identifiers; responses contain `[{id, label}]`). On creation,
`email`, `firstname` and `lastname` are required. Without a `password`, the
account gets a random password and the user sets one through "forgot
password". Responses never contain the password hash; `created_at` is a Unix
timestamp. `search` matches email, name, firstname and lastname. Sort fields:
`email`, `name`, `firstname`, `lastname`, `created_at`, `email_verified`.

Errors: 404 `not_found`; 422 `validation_failed` with an `errors` object
(field → message); 403 `forbidden` (see the escalation rules above); 405 for
other methods.

Users must sign in again to the club app to get tokens with the `users` and
`roles` scopes. CORS uses the same `OIDC_CORS_ALLOWED_ORIGINS` list as the
OIDC routes. Remove `cache/services.php` and `cache/entities.php` on existing
installations.

```sh
php vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests/User
```

### Impersonation

Like Keycloak's *Impersonate*: an administrator with the `users.impersonate`
permission signs in as another user, e.g. to see what a member sees.

1. The client (club) calls `POST /api/users/{id}/impersonation` with
   `{"client_id": "club", "redirect_uri": "…"}`. The `redirect_uri` must be a
   registered redirect URI of the client (422 otherwise). The answer is
   `{"redirect": "https://auth…/impersonate?ticket=…"}`.
2. The client clears its own tokens and sends the browser to that URL. The
   ticket works once, for one minute, and only in a browser signed in as the
   administrator who asked for it (a guest signs in first). The auth session
   becomes the user's, the administrator's own sign-in being kept aside; the
   browser goes on to `redirect_uri`.
3. The client signs in again (silently, through the SSO session) and gets
   tokens for the user. The access token and the ID token carry
   `"impersonator": {"id": "…", "username": "<email>"}`, also after refreshes.
4. `GET /impersonate/stop?client_id=…&redirect_uri=…` restores the
   administrator's session, revokes the tokens issued during the
   impersonation and redirects (registered URIs only, otherwise `/profile`).
   `/signout` ends both sessions.

Rules: nobody impersonates themselves, nor a user having a permission they do
not have; no nested impersonation; the permissions are checked again when the
ticket is used. During an impersonation the account pages show a banner with a
"stop" link, and the password and two-factor pages are not available. Start and
stop are recorded in `auth_watchdog_log`.

## Local setup

Inside Docker, `docker-entrypoint.sh` runs `composer install`, waits for MySQL
and applies pending database migrations (`vendor/bin/phinx migrate`). The
container does not start if a migration fails. It also generates the RSA signing
keypair (`OIDC_PRIVATE_KEY` / matching `-public.key`) on first boot if it
doesn't already exist.

## Database migrations

The schema is managed with [Phinx](https://book.cakephp.org/phinx/0/en/index.html).
Migrations live in `db/migrations/`; applied versions are recorded in the
`auth_migrations` table (not the default `phinxlog`, because the API shares the
same database).

`phinx.php` reads the connection from the application's parameters file
(`config/parameters.<APP_ENV>.php`, key `db`), so set `APP_ENV` before running
a command:

```sh
APP_ENV=development vendor/bin/phinx status                    # list applied / pending migrations
APP_ENV=development vendor/bin/phinx migrate                   # apply pending migrations
APP_ENV=development vendor/bin/phinx rollback                  # revert the last migration
APP_ENV=development vendor/bin/phinx create AddSomethingToUser # new migration in db/migrations/
```

`20261126000000_initial_schema` is the former `db/schema.sql`. It only uses
`CREATE TABLE IF NOT EXISTS` / `INSERT IGNORE`, so it is safe on an installation
that was created before Phinx: running `migrate` simply records it and applies
the later migrations. It cannot be rolled back.

Prefer raw SQL (`$this->execute()`) for `CREATE TABLE` with foreign keys: MySQL
DDL is not transactional, and tables created through Phinx's table API get the
`utf8mb4_unicode_ci` collation, which does not match the existing tables and
breaks foreign keys.

## Configuration

### Translations

Translation keys stay in English in controllers and templates. French messages
are stored in `translations/default.fr_FR.php`. The translator follows the
current language (`language` service): for a language tag it loads the exact
catalogue (`fr-CA` → `fr_CA`), else the language's (`fr`), else one of its
regions (`fr` → `fr_FR`); without a catalogue the (English) keys are shown.
`setLocale()` or the `$locale` argument of `translate()` force a locale. This
includes form labels, errors, profile
links and password-reset email subjects and bodies. Placeholders such as
`{siteName}` must remain unchanged in the catalogue values.

Run the focused catalogue and placeholder tests with:

```sh
php vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests/Translation
```

### Language

The `language` service (`App\Core\Localization\Language`) holds the current
language: `get()`, `set('en')`. It is kept in the `session` service
(key `language`), so it lasts for the visitor's next requests; until it is
set, it is the `language` parameter (`APP_LANGUAGE`, `fr` when unset). It gives the `<html lang>` of the pages and HTML emails
(the `$lang` view variable; a page's `lang` block still wins) and the
`Content-Language` header of every email, text part included (the mailer's
`lang` option wins for one email) and the translations' catalogue.

### View globals

`view.globals` holds variables given to every template, layout and email,
e.g. `'view' => ['globals' => ['siteColor' => '#9e1c1c']]`. A template's own
data take precedence over the globals. Services tagged `view.global` (tag
value: the variable name) give one too: the service, or what it returns at
each rendering when it is invokable. `language` gives `$lang` and `app.name`
gives `$appName`. The `view.globals` parameter wins over these services.
In code: `$view->addGlobal('name', $value)`, `setGlobals([...])`,
`addGlobalProvider('name', $callable)`. Names must be valid PHP variable
names, other than the renderer's own (`this`, `template`, `data`,
`templatePath`, `content`).

### Frontend assets (Vite)

Vite requires Node.js 20.19+ or 22.12+; Compose uses Node.js 22.
The entry point is `assets/js/index.js`. Both web layouts load it through the
`vite` view helper; email templates do not load frontend scripts.

From the sibling `docker/` directory, start the development server with:

```sh
docker compose up -d auth auth-vite
```

Compose installs locked dependencies with `npm ci` in the dedicated
`auth_node_modules` volume and mounts the complete auth project, including the
Vite configuration. Traefik must be running on `traefik_webgateway` with HTTPS
and a locally trusted certificate for both hosts:

- Application: `https://auth-wolfzy.docker.localhost`
- Vite assets and WebSocket HMR: `https://auth-vite-wolfzy.docker.localhost`

`VITE_DEV_SERVER_URL` must match in the PHP and Vite containers.
`VITE_APP_ORIGIN` restricts asset CORS to the application origin.
`VITE_USE_POLLING=true` enables file watching for Docker/WSL bind mounts.
After adding the view helper on an existing installation, remove the generated
`cache/services.php` file to rebuild the service definitions.

Without Docker, run `npm ci && npm run dev` from the auth directory. The defaults
use `http://localhost:5173` for Vite and `http://localhost` for PHP; set
`VITE_APP_ORIGIN` if PHP uses a different origin and set `VITE_DEV_SERVER_URL`
in both processes if Vite uses a different public URL.

For production, run `npm ci && npm run build` before deploying with
`APP_ENV=production`. Deploy `public/dist/`, including `manifest.json`, alongside
the PHP application. Production pages load hashed files under `/dist/` and do
not require a running Vite server. Missing manifests or entries report an
explicit error.

The GitHub deployment workflow sets up Node.js 22, installs locked frontend
dependencies with `npm ci --include=dev` (including the Tailwind build plugin),
and runs `npm run build` before synchronizing files. A failed install or build
stops deployment. Rsync transfers `public/dist/` and its manifest, but excludes
`node_modules/`; the remote server does not need Node.js to serve the assets.

Run `npm run test:vite` to check the Docker dev-server settings, served assets,
CORS restrictions and production output configuration.

### Tailwind CSS

Tailwind CSS 4 is compiled by `@tailwindcss/vite`, without a CDN or a separate
CSS watcher. `assets/js/index.js` imports `assets/css/style.css`; the PHP Vite
helper loads the generated stylesheet from the production manifest.

Use complete, literal utility classes in the PHP web templates under
`views/auth/`, `views/layouts/` and `views/user/`, or in `assets/js/`.
These directories are explicitly scanned with `@source`; email templates are
excluded and keep their existing styling. Do not construct class names by
concatenating PHP strings, because Tailwind cannot detect them.

The auth forms and profile page use responsive cards and visible keyboard-focus
styles. Form actions, fields, validation and CSRF tokens remain unchanged.
After updating dependencies, restart the Compose `auth-vite` service so its
startup `npm ci` installs Tailwind. `npm run test:vite` also checks CSS generation
in development and production.

Configuration is read from `config/parameters.<APP_ENV>.php` (see
`config/parameters.example.php`), all values coming from environment
variables already declared in `docker/docker-compose.yml`:
`DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD`, `DB_NAME`,
`OIDC_ISSUER`, `OIDC_PRIVATE_KEY`, `OIDC_PASSPHRASE`,
`OIDC_ENCRYPTION_KEY`.

## Notes

- The `club` Angular app is pre-registered as a public (PKCE) client with
  redirect URI `http://localhost:4200` — see
  `db/migrations/20261126000000_initial_schema.php`.
- The OIDC `nonce` is carried from `/authorize` to the issued `id_token` via
  `App\OAuth\NonceContext`, a request-scoped static holder (safe because one
  PHP process handles exactly one HTTP request).
