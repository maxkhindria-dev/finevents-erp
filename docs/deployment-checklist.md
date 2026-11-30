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
4. **Google Workspace admin:** enforce 2-Step Verification for everyone, with security keys only for the leadership group. The ERP also asks for its own authenticator code at every sign-in.

## Passkeys, alerts and the break-glass account

1. **`APP_URL` must be the exact public address** (for example `https://erp.<FinEvents domain>`). Passkeys are tied to it, so changing it later means everyone re-registers their keys.
2. **Email sending:** set up the transactional email provider (Postmark or Resend, EU) with SPF, DKIM and DMARC on a FinEvents subdomain. Security alerts depend on it. Optional: `SECURITY_ALERT_EMAILS` for extra recipients besides the Owner.
3. **The Owner's own account, once per environment:** run `php artisan finevents:owner:create <your FinEvents email> "<your name>"`. Nobody can sign in until it exists. Then sign in and invite Solene, Sarah and Elodie from **People**.
4. **Break-glass, once per environment, by the Owner only:** run `php artisan finevents:break-glass:setup` in the Laravel Cloud console. Print the passphrase and authenticator key it shows, seal them in an envelope, and store it offline (a safe). Never save them on a computer or in Dashlane. Running it again replaces the credentials.
5. **Owner and Super Admins:** on first sign-in, register a passkey or hardware key, plus a second one as a backup.

## Monitoring and alerts

1. **Country of each sign-in** (for "new country" alerts): confirm that Laravel Cloud's network edge adds a country header to every request (Cloudflare's is `CF-IPCountry`), and that the app can **only** be reached through that edge. Only then set `TRUST_COUNTRY_HEADER=true` (and `COUNTRY_HEADER` if the name differs). Until then, new-country alerts stay off, because a visitor could otherwise fake their country.
2. **Scheduler on** (see below). It also runs the weekly access-review reminder on Mondays at 07:40 UTC.
3. **Alert thresholds** are in `config/finevents.php` (`alert_thresholds`). The defaults: 5 wrong codes in 15 minutes per person, 10 refused sign-ins in an hour per IP, and 10 refused pages in 10 minutes per person.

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
