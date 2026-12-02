# Deployment checklist (staging and production)

Settings each environment must have before it goes live. Claude Code keeps this updated as each step adds requirements. **Values never go in this file or in the repository.** They live in Dashlane and in Laravel Cloud's encrypted environment settings.

## Secrets (generate once per environment, store in Dashlane)

| Setting | How to create it | Why |
|---|---|---|
| `APP_KEY` | `php artisan key:generate --show` | Sessions and general app encryption |
| `FIELD_ENCRYPTION_KEY` | `php artisan finevents:generate-field-key` | Encrypts budgets now; bank details, rates, salaries and tokens later. Without it, production refuses to read or write those fields. |
| `AUDIT_CHAIN_KEY` | `php artisan finevents:generate-field-key` (same format, **different value**) | Seals the audit log. Without it, production refuses to write audit entries. |

Changing either key later makes existing encrypted fields, or existing audit seals, unverifiable until they are re-processed. Treat both as permanent.

## Google sign-in

1. In the FinEvents Google Cloud project, create an **OAuth client** (type *Web application*) under an **Internal** consent screen, so only FinEvents Workspace accounts can use it. Scopes: `openid`, `email`, `profile` only.
2. **Authorised redirect URI:** `https://<environment address>/auth/google/callback`. Each environment (staging, production) gets its own URI, or its own client.
3. Settings: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` (in Dashlane), `GOOGLE_REDIRECT_URI`, and `GOOGLE_WORKSPACE_DOMAIN` (the FinEvents email domain). If the domain is missing, every sign-in is refused.
4. **Google Workspace admin (required, decided 1 Dec 2026):** everyday ERP sign-in is Google only, so Google's 2-Step Verification is the second factor. In Admin → Security → Authentication → 2-Step Verification:
   - **Enforcement on** for everyone, including freelancers.
   - **Trusted devices off.**
   - **Methods:** no text-message or phone-call codes.
   - Later, **security keys only** for a leadership group (Owner and Super Admins).
   - Also set **Google session length** to 12 hours or less (Admin → Security → Access and data control → Google session control), so everyone repeats 2-Step Verification at least daily.

   **Status (2 Dec 2026):** 2-Step Verification is enforced from **10 January 2027**, with 1 week for new starters. The session length is set to 12 hours. Until 10 January, don't put real client data into the ERP unless everyone using it is already enrolled (check Admin → Reporting → User reports → Security).

   **Known limit:** the 12-hour Google session applies only to Business Plus licences, which the full-time team has. Freelancers' licences have a fixed 14-day Google session. The ERP still ends every session after 12 hours. Freelancers see only their assigned projects, with nothing sensitive, and their access expires automatically. Accepted by Max on 2 Dec 2026; revisit if a client requires shorter sessions for all users.

   Keep a screenshot of these settings as evidence for client security reviews. The ERP can't check them itself: Google's sign-in doesn't say when or how someone last proved who they are.
   The ERP's own check is asked only before sensitive actions (role changes, permission grants, exports, offboarding, access-review sign-off), at most once every 10 minutes. Admins use an authenticator app; the Owner and Super Admins use a passkey or security key.

## Passkeys, alerts and the break-glass account

1. **`APP_URL` must be the exact public address** (for example `https://erp.<FinEvents domain>`). Passkeys are tied to it, so changing it later means everyone re-registers their keys.
2. **Email sending:** set up the transactional email provider (Postmark or Resend, EU) with SPF, DKIM and DMARC on a FinEvents subdomain. Security alerts depend on it. Optional: `SECURITY_ALERT_EMAILS` for extra recipients besides the Owner.
3. **The Owner's own account, once per environment:** run `php artisan finevents:owner:create <your FinEvents email> "<your name>"`. Nobody can sign in until it exists. Then sign in and invite Solene, Sarah and Elodie from **People**.
4. **Break-glass, once per environment, by the Owner only:** run `php artisan finevents:break-glass:setup` in the Laravel Cloud console. Print the passphrase and authenticator key it shows, seal them in an envelope, and store it offline (a safe). Never save them on a computer or in Dashlane. Running it again replaces the credentials.
5. **Owner and Super Admins:** at your first sensitive action, register a passkey or hardware key, then add a second one as a backup.

## Monitoring and alerts

1. **Country of each sign-in** (for "new country" alerts): confirm that Laravel Cloud's network edge adds a country header to every request (Cloudflare's is `CF-IPCountry`), and that the app can **only** be reached through that edge. Only then set `TRUST_COUNTRY_HEADER=true` (and `COUNTRY_HEADER` if the name differs). Until then, new-country alerts stay off, because a visitor could otherwise fake their country.
2. **Scheduler on** (see below). It also runs the weekly access-review reminder on Mondays at 07:40 UTC.
3. **Alert thresholds** are in `config/finevents.php` (`alert_thresholds`). The defaults: 5 wrong codes in 15 minutes per person, 10 refused sign-ins in an hour per IP, and 10 refused pages in 10 minutes per person.

## Laravel Cloud specifics (checked against its documentation, 30 Nov 2026)

- **Region:** EU Central (Frankfurt), `eu-central-1`, for the app and the database. They must be in the same region.
- **Database:** Laravel MySQL. Its default login (Laravel Cloud fills in `DB_USERNAME` / `DB_PASSWORD` automatically) becomes the **migrator**. Copy its credentials into `DB_MIGRATOR_USERNAME` / `DB_MIGRATOR_PASSWORD`.
- **App and sensitive logins:** create both under *Organization → Resources → Databases → (cluster) → Database users → New user*, as "Read-write" on the app database. Laravel Cloud shows each password once: save it in Dashlane immediately. Then set `DB_USERNAME` / `DB_PASSWORD` and `DB_SENSITIVE_USERNAME` / `DB_SENSITIVE_PASSWORD` as custom variables. Custom variables override the ones Laravel Cloud fills in, so the running app doesn't use the default (all-powerful) login. `finevents:db:privileges` then narrows both logins table by table.
- **Encrypted connection:** set `MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt`.
- **Keys:** store `APP_KEY`, `FIELD_ENCRYPTION_KEY`, `AUDIT_CHAIN_KEY`, the database passwords and `GOOGLE_CLIENT_SECRET` as Laravel Cloud **Secrets** (encrypted), linked to the environment, with Dashlane as the master copy.
- **Backups:** turn on backups for the database cluster (*Backups → Settings*). Staging: at least 2 days. Production: at least 7 days.
- **Edge network:** every request passes through Cloudflare, and the app can't be reached any other way. Laravel Cloud's documentation doesn't say whether the `CF-IPCountry` header reaches the app, so check this on staging before setting `TRUST_COUNTRY_HEADER=true`. Turn on HSTS in the Edge network settings.
- **First deployment on a new environment: run the hosting check before anything else.** Set the deploy command to:

```bash
php artisan finevents:db:check
```

It tries, for real, the five things permission layer 3 needs: (1) the app login connects, (2) the sensitive login connects, (3) the migrator can create triggers, (4) the migrator can grant table-by-table permissions, (5) the migrator can reset a login's permissions. It cleans up after itself and touches no FinEvents data. When all five pass, replace it with the normal deploy commands (below).

**Result on staging (30 Nov 2026, Laravel MySQL 8.4, Frankfurt):** 4 of 5 checks passed. Both logins connect, triggers work (`log_bin_trust_function_creators` is already 1), and logins can be reset. **Failed:** the default superuser has no `GRANT OPTION`, so table-by-table permissions can't be set. Laravel Cloud support was asked on 30 Nov 2026 to enable it, and whether it would keep our permission changes. The environment was renamed from "production" to "staging". Nothing has been migrated.

If any check fails on Laravel MySQL, the options are:
1. Ask Laravel Cloud support to enable the missing right (for example `log_bin_trust_function_creators`).
2. Use an AWS RDS MySQL database in Frankfurt, which we can configure fully. Laravel's "Private Cloud" offering includes RDS (sold through their sales team). Otherwise we run RDS in our own AWS account and connect to it over an encrypted connection.
3. Adapt layer 3 to whole-database logins (for example, sensitive tables in a separate database). This means a code change and Max's approval, because it weakens the audit-log protection if triggers aren't available.

## MySQL (managed, EU)

1. **Three logins** (permission layer 3):
   - **Migrator:** `DB_MIGRATOR_USERNAME` / `DB_MIGRATOR_PASSWORD`, with all privileges on the app database `WITH GRANT OPTION`, plus `CREATE USER`. Used only by deploy commands.
   - **App:** `DB_USERNAME` / `DB_PASSWORD`. Created empty. Its permissions come from the command below.
   - **Sensitive:** `DB_SENSITIVE_USERNAME` / `DB_SENSITIVE_PASSWORD`. Created empty, same as the app login. Also set `DB_SENSITIVE_CONNECTION=mysql_sensitive`.
2. **`log_bin_trust_function_creators = 1`** in the database's parameter settings. Managed MySQL keeps a binary log, and without this setting the migrator can't create the triggers that make the audit log append-only. The deploy fails loudly if it's missing.
3. **Point-in-time recovery switched on**, with daily encrypted backups (RPO ≤ 24 h).

## Deploy commands (Laravel Cloud → Deployments)

```bash
php artisan migrate --database=mysql_migrator --force
```

```bash
php artisan finevents:db:privileges --apply
```

The second command must run after **every** migration, because new tables need their permissions. To see exactly what it will grant without changing anything, run it without `--apply`.

## Audit log archive

- `AUDIT_ARCHIVE_DISK` must name a filesystem disk that is **write-once EU storage**, for example an S3 bucket in Frankfurt or Paris with **Object Lock in compliance mode** and a retention of at least 12 months. *(The S3 disk package and bucket are set up with the hosting; until then the archive writes to local storage, which is fine for development only.)*
- The scheduler must run, so that `finevents:audit:verify` runs at 02:10 UTC and `finevents:audit:archive` at 02:20 UTC every day. Laravel Cloud runs the scheduler when it's enabled for the environment.

## Before go-live (from CLAUDE.md)

- [ ] Penetration test
- [ ] Restore test from backup
- [ ] Security pack for clients
- [ ] Data migration from the prototypes, Toggl and Who's off
