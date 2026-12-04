# Phase 2 plan: CRM (for Max's approval)

Status: **proposed 3 Dec 2026, waiting for Max's approval.** Nothing in this plan is built yet.

Phase 2 from CLAUDE.md §3.1 and §7:
- clients, contacts and deals;
- the pipeline with its metrics;
- logging outreach emails from each person's Gmail;
- follow-up alerts and a weekly digest.

Added at Max's request (3 Dec 2026): **importing the existing data**, meaning the contact list (spreadsheets, Google Contacts, the Claude CRM prototype) and existing projects with their current codes.

**Real data goes into production, not staging.** Staging holds test data only (CLAUDE.md §6). Production is set up the same way as staging before the first real import, with Max's explicit approval. Google 2-Step Verification is enforced from 10 Jan 2027; real data goes in before then only if everyone using the ERP is already enrolled.

## A. Database tables

All the usual rules apply:
- every table has a record filter (layer 2), a policy (layer 1), audit logging and a classification;
- sensitive values live in the separate `sensitive` database (layer 3);
- existing tables from Phase 1 are extended, never replaced.

| Table | What it holds | Who sees it |
|---|---|---|
| `clients` (extended) | adds website, status (prospect / client / former), source, and LinkedIn URL | Unchanged from Phase 1: entity scope, plus client members |
| `contacts` | client, name, job title, email(s), phone(s), LinkedIn, notes, owner, source (import / manual / Gmail), opt-out flag | Anyone who can see the contact's client |
| `deal_stages` | the pipeline steps and their order, plus won/lost flags. The default list is in question 1 | Everyone signed in (names only) |
| `deals` | client, title, stage, expected date, event or project link, owner, next step and its date | Anyone who can see the client |
| `deal_financials` *(sensitive database)* | deal value, currency, probability, expected margin | **Deal-values permission** for that entity, as with project budgets |
| `activities` | the timeline: email, call, meeting or note, with who, when, a subject or summary, and the related client, contact and deal | Anyone who can see the client. Email bodies are **not** stored (see C) |
| `google_connections` *(sensitive database)* | each person's own Google connection: the scopes granted and an encrypted refresh token; plus connected and revoked dates | Only the person themselves; admins see "connected yes/no" and can revoke |
| `import_batches`, `import_rows` | each upload: the file's fingerprint (not the file), the column mapping, and each row's result (new / matched / duplicate / skipped / error) | Whoever ran the import, plus leadership |

## B. Screens

1. **Clients** (extended): a status filter; on each client, the contacts, deals and an activity timeline.
2. **Contacts**: a searchable list, a contact page with its timeline, and add or edit. Duplicate warning on matching email.
3. **Pipeline**: a board with one column per stage, where cards are moved between stages (each move is audited), plus a list view. Amounts appear only for people with the deal-values permission; everyone else sees the cards without amounts.
4. **Deal page**: details, next step, linked event or project, and timeline.
5. **Metrics**: deal counts by stage, event and owner. Pipeline and won value by stage, event and month appear only with the deal-values permission.
6. **Import wizard** (Admins and above):
   1. upload a CSV (from Google Sheets, Excel or a Google Contacts export);
   2. match its columns to ERP fields;
   3. preview: new rows, likely duplicates (same email, or same company plus name) and errors;
   4. confirm.

   One batch at a time; each batch is audited and can be undone until someone edits the imported records. Uses: clients and contacts, and **existing projects with their current codes**. Imported codes are kept, and new projects continue each entity's numbering after them.
7. **Connect my Google account**: each person chooses to connect their own Gmail; they can disconnect at any time. Admins see who is connected and can revoke it. Offboarding revokes it automatically.
8. **Follow-ups**: "my next steps due". A daily alert to the owner when a deal's next step is overdue, plus a weekly digest email to each person (their deals, overdue steps, new activity). **These need the email set-up (Resend) from Phase 1.**

## C. Gmail outreach logging (how it works, and what it doesn't do)

- **Each person connects their own Gmail.** The ERP never reads anyone's mailbox without their own click.
- **Narrowest permission:** Google's "metadata" access. This covers who, to whom, when and the subject line, but **never the message body or attachments**. Because our Google app is "Internal" to the FinEvents Workspace, Google doesn't require an external security review for it.
- **Only emails with known client contacts are logged.** A message is logged only if one of its addresses matches a contact in the ERP. Private and internal mail is ignored, and nothing about it is stored.
- **Logged:** date, direction (sent/received), the FinEvents person, the contact, the subject, and Gmail's message ID (so it can be opened in Gmail).
- **Schedule:** every 15 minutes, by a background job, which can be switched off per person.
- **Retention:** subjects older than the retention period (question 4) are removed automatically, as CLAUDE.md §5.3 requires. The rest of the timeline entry stays.
- **Out of scope here:** drafting client emails from the ERP needs a wider Gmail permission. It's proposed as a later, separate step (2f), so this phase stays read-only.

## D. Security built in this phase

- Google tokens are encrypted and stored in the sensitive database. They're never logged, never shown, revocable per person, and revoked on offboarding.
- Deal values and margins sit in the sensitive database, behind the deal-values permission.
- Imports:
  - only CSV, up to 5 MB;
  - checked row by row;
  - cells beginning with `=`, `+`, `-` or `@` are defused (spreadsheet formula injection);
  - the uploaded file is deleted as soon as the import is confirmed or cancelled;
  - every import is audited.
- Exports of contacts (later) are Owner-only and alerted, like the audit export.
- Everything new goes into the permission tests: each role and each entity, for contacts, deals, values, activities, imports and Google connections.

## E. Delivery as small pull requests

| Step | What | Depends on |
|---|---|---|
| 2a | Contacts, extended clients, deals and stages, deal values (sensitive): screens and permission tests | none |
| 2b | Pipeline board, deal page, metrics | 2a |
| 2c | Import wizard: clients, contacts, existing projects with their codes | 2a |
| 2d | Google connection per person, plus Gmail outreach logging (metadata only) | 2a, plus the Google set-up below |
| 2e | Follow-up alerts and weekly digest | 2b, plus email (Resend) |
| 2f *(optional, later)* | Client email drafts via Gmail, sent only after a human click | 2d; needs a wider Gmail permission, so it gets its own approval |

## F. What Max needs to provide or set up

1. **Answers to the questions below.**
2. **Samples:** the **column headers only** (no real rows) of the contact spreadsheet(s) and the projects spreadsheet, plus how the Claude CRM prototype behaves: a screenshot, or its exported data format. CLAUDE.md says we rebuild the prototypes' behaviour, not their code.
3. **Google (for step 2d):** in the existing **FinEvents ERP** Google Cloud project, enable the **Gmail API**, and add the Gmail metadata scope to the sign-in screen. Claude gives the steps.
4. **Production environment** before the first real import: the same set-up as staging (about an hour, with guidance), with Max's approval.

## Questions for Max

1. **Pipeline stages:** is this list right? Lead → Contacted → Meeting → Proposal sent → Negotiation → Won / Lost.
2. **Client owner:** does each client have one owner, who gets the follow-up alerts?
3. **Margins:** should seeing margins need the same permission as deal values, or a separate "margins" permission? Separate is stricter: Sarah sees deal values, but should she see margins?
4. **Retention:** how long should email subject lines stay on the timeline? The suggestion is 24 months.
5. **Who may import:** Admins and above (suggested), or leadership only?

## Progress

| Step | Status | Notes |
|---|---|---|
| 2a. Contacts, client owners and co-owners, deals and stages, deal values and margins | In review | See the step 2a notes below. |

### Step 2a notes (decisions made while building)
- **Owners:** the existing client owner field stays the single **owner**. A new `client_co_owners` list holds the co-owners. Both can always see the client, and owner changes are audited (`client.co_owners_changed`). People can only be picked from those the person making the change can see.
- **Who may do what:** employees who can see a client may add and edit its contacts and deals, and move deals between stages (each move is audited). Freelancers can read contacts and deals on their own clients, but can't change them and never see amounts. Removing contacts or deals is for those who manage the client (Admins in scope, and leadership); the screens for it come later, with the data-protection (GDPR) tools.
- **Deal values and margins** are kept in the sensitive database, with value and margin encrypted, in `deal_financials` (added to `SensitiveDatabase::TABLES`). On the forms, money is saved only when the money fields were shown. The pipeline board comes in step 2b.
- **Colleagues' names** (deal owner, client owner) are shown through a names-only lookup (`App\People\Names`). Ordinary staff can only see their own person record, so without it they would see blanks. Nothing else about colleagues is shown.
- **Validation:**
  - LinkedIn links must be linkedin.com addresses;
  - websites must start with http or https;
  - phone numbers may contain only digits, spaces and `+ ( ) -`;
  - emails are stored in lower case. The contact page flags other contacts with the same email; the import step (2c) does full duplicate checks.
- **Project budgets:** still under the deal-values permission (Phase 1), until Max decides whether they follow the new "employees see values" rule.
