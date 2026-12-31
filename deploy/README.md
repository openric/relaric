# Deploying RelaRiC

To install RelaRiC on a new server, follow `INSTALL.md` first. The code lives in `/usr/share/nginx/relaric` in this guide, a clone that only ever holds a tagged release. (The project's own demonstration was installed before version 1.4.5, so its folder, database and services still have the earlier name, `openric-workspace`.) Development and tests happen in a separate checkout; nothing there is live.

## Release and deploy

Every release goes through `bin/release VERSION KIND [KM-NOTE]`, run from the development clone on `main` by the owner of the live directory, with the release commit (`vVERSION ...`, its `VERSION` file the same) at HEAD. It does the three steps below in order and stops at the first that fails: pushes the commit, waits for CI on `main`, tags and signs it, waits for the tag's job, deploys, verifies the object store and the log of inferences, publishes the release's evidence with the tag, and drops the note for KM.

Before it changes anything it applies the feature freeze set by Dr Johan Pieterse on 23 November 2026: while `openric` is listed in `/var/lib/workbench/release-freeze`, it calls the workbench's `release-freeze-check`, refuses a release whose KIND is not `defect`, `security`, `hardening` or `conformance`, and refuses a commit subject that names a roadmap phase ("phase 27") or something new. A refused release prints `RELEASE REFUSED` and leaves `VERSION`, the commits and the tags as they were. Only Dr Johan Pieterse lifts the freeze.

By hand, the steps are:

1. Merge to `main`, and wait for every CI job to pass on that commit: the tests, accessibility, and dependencies, secrets and SBOM.
2. Tag it, signed with a key listed in `deploy/allowed_signers`: `git tag -s vX.Y.Z -m "what changed" && git push origin vX.Y.Z`, and wait for the tag's own job ("The tag is signed and its commit passed on main").
3. Deploy: `cd /usr/share/nginx/relaric && sudo deploy/deploy.sh vX.Y.Z`. As root, the script runs git, composer and `pg_dump` as the owner of the live directory and artisan as `www-data`, so nothing it writes belongs to root.

`deploy.sh` refuses a tag that is not annotated, is not the same tag object on GitHub, is not signed by a key in `deploy/allowed_signers` (the copy in the release already live, so a new release cannot vouch for itself) and verified by GitHub, or whose commit lacks a passing run of any of the four CI jobs, or has a later failure. It writes what it checked, with a link to each job's run, the backup, the preflight and the audit chain's verification, to `storage/app/releases/vX.Y.Z.md`, the release's evidence. It backs up the database with `pg_dump` to `storage/app/backups/` (the last ten are kept), puts the site in maintenance mode, checks out the tag, installs dependencies without development packages, runs the migrations, caches configuration, routes and views, and brings the site back. It then checks that `/sign-in` and `/vocab/permission/` answer 200.

During a deploy readers get a pre-rendered maintenance page (`artisan down --render=errors::503`), answered before Laravel starts, so no request boots the application while its caches are rebuilt. Before 31 December 2026 the page was not pre-rendered: each request still started Laravel, and one that came while `artisan optimize` rebuilt the route cache failed with a missing `bootstrap/cache/routes-v7.php` (seen on 26 and 31 December, in the error log under Operations). The change in `deploy.sh` takes effect from the deploy after the release that carries it, since a deploy is begun by the live release's own script.

## Releasing without a password prompt

The deploying user may run the live instance's artisan as `www-data` without a password with this one sudoers rule, in `/etc/sudoers.d/relaric-deploy` (edit with `visudo -f`):

    <user> ALL=(www-data) NOPASSWD: /usr/bin/php /usr/share/nginx/relaric/artisan *

It grants nothing new: the owner of the live directory can already change the code php-fpm runs as `www-data`. With it, `deploy/deploy.sh vX.Y.Z` runs as that user from start to finish without `sudo`.

## The audit signing key

Every audit row is signed (ADR 0004). The key is `storage/keys/audit-signing.sk` in the live directory, created by the first deploy that needs it (`relaric:audit:create-key --if-missing`) and never replaced. Back it up separately from the database dumps, which do not contain it: if it is lost, RelaRiC refuses every change until it is restored. `php artisan relaric:audit:verify` checks the whole chain.

## Files outside the database

Back these up with the database dumps, which do not contain them: the audit signing key (`storage/keys/`), the institution logo (`storage/app/private/branding/`), and the files of digital instantiations (`storage/app/objects/`, or `RELARIC_OBJECT_STORE` where set). A database restored without the files has instantiations whose files fail their fixity check; a restore is complete only when `php artisan relaric:fixity` reports no failure.

## Fixity

Fixity is checked on a schedule (roadmap phase 12a). Under Admin, Operations, Fixity, each institution makes its schedules: every file, a repository's, or a record's and everything inside it, daily, weekly or monthly, within a limit of files and minutes a run, with an account to tell of files changed or missing. The scheduler starts the schedules that are due every fifteen minutes, so the scheduler's cron entry (below) is all it needs. Every check is kept in the fixity ledger; a changed or missing file stays open under Fixity, Failures until it passes again or someone closes it with a reason.

`php artisan relaric:fixity` checks every file at once, through the same ledger, and exits with failure if any file is changed or missing; `--older-than=N` checks only files not checked for N days.

## Operations and metrics

Admin, Operations shows how the installation is doing and what needs attention: the database, the queue, failed background jobs (to try again or forget), the scheduler's heartbeat, the object store's space, fixity, webhooks and the audit signing key. The installation's part is shown to the accounts `RELARIC_OPERATORS` names (comma-separated emails); with none named and one institution, to whoever may manage it.

A monitor reads the same figures as Prometheus text at `/metrics`, sending `Authorization: Bearer <RELARIC_METRICS_TOKEN>`; `RELARIC_METRICS_IPS` (comma-separated addresses or ranges) limits where it may come from. With no token set, `/metrics` is not served. Alert on `relaric_scheduler_heartbeat_age_seconds` over 300, `relaric_fixity_open_failures` above 0 and `relaric_audit_signing_key_present` at 0.

## Preservation events and file formats

Every action on a kept file is a PREMIS event (roadmap phase 15a): its ingestion or creation, its digest, virus check, format identification, metadata extraction, fixity checks and deletion. Formats are identified against PRONOM by Siegfried (`sf`, package `siegfried`; set `RELARIC_SIEGFRIED=` where there is none, and files are left unidentified). A file is identified in the background when it is kept; files kept before are identified with:

    sudo -n -u www-data /usr/bin/php /usr/share/nginx/relaric/artisan relaric:formats:identify

Admin, File formats lists the institution's formats; a unit's preservation metadata downloads as PREMIS 3.0 from its export page.

## Commands run by hand

These are not scheduled. Run them as `www-data`, as above. Each is safe to run again: it passes over what is already done.

| Command | When | What it does |
| --- | --- | --- |
| `relaric:archivematica:ping` | After changing Archivematica's address or key | Asks the Dashboard and the Storage Service whether they answer, one line each. |
| `relaric:normalise` | After adding normalisation rules | Makes the preservation master and access copy that each master's rules call for and that are still missing; `--institution=` with an institution's identifier limits it to that one. |
| `relaric:ocfl:migrate` | Once, upgrading from 0.0.115 or earlier | Moves the kept files into OCFL objects, and removes the old layout only once every object verifies; `--keep-old` leaves it. Back up the object store first. |
| `relaric:read-durations` | Once, if sound or video was uploaded before lengths were read at upload | Reads each file's length, which its IIIF canvas needs. A file that cannot be read stays out of IIIF manifests. |
| `relaric:versions:capture` | Once, if descriptions were made before versions were kept | Captures a first version of every unit of description and authority record that has none. |

## Single sign-on and two-factor sign-in

Under Admin, Sign-in settings, an institution adds its identity providers (roadmap phase 12b): Microsoft Entra ID, Google Workspace, Keycloak or any OpenID Connect provider. Register RelaRiC at the provider as a web application with the redirect address the settings page shows for the provider (`https://<host>/sign-in/provider/<id>/callback`), and give the provider's issuer, client ID and client secret. The sign-in page then shows a "Sign in with" button for it. A sign-in that matches no account becomes a request for one under Users, Requests; approving it links the account to the provider. RelaRiC must reach the provider's discovery, key and token addresses over https.

The same page sets who must sign in with a second factor: off, optional, required for administrators, or required, with days of grace. An account sets up its authenticator app under Your profile, Two-factor sign-in, and keeps ten recovery codes; an administrator can turn it off on the account's page for someone who lost both.

## Runbooks

`deploy/runbooks/updating.md` (taking the live instance to a new release) and `deploy/runbooks/rotating-keys.md` (the application key, the database password, API keys, webhook secrets and the other secrets in `.env`; the audit signing key is never rotated).

## Background jobs

Since v0.0.63 the viewing copies of an uploaded file, and an import's dry run and import, run in the background (roadmap phase 5). Laravel's database queue holds the work; the scheduler starts a worker each minute while there is any. Without the scheduler nothing in the background runs: uploads keep their files but get no viewing copies, and imports wait. Install it once, as root:

    cp deploy/cron/relaric /etc/cron.d/relaric
    chown root:root /etc/cron.d/relaric && chmod 0644 /etc/cron.d/relaric

It runs `artisan schedule:run` as `www-data`, which can read the audit signing key. People see their jobs under Manage, Jobs; an account that may manage the institution sees them all, exports them as CSV and clears finished jobs older than 30 days. Files kept before v0.0.63 without copies are given them with `php artisan relaric:copies` as before.

## Uploads

A file may be as large as `RELARIC_MAX_UPLOAD_MB` (60 MB unless set). nginx's `client_max_body_size` and PHP's `upload_max_filesize` and `post_max_size` must allow at least that. Every upload is scanned with `clamdscan`, which needs the ClamAV daemon running; set `RELARIC_VIRUS_SCANNER=` to keep files as not scanned where there is no scanner. The viewing copies are made by ImageMagick's `convert` command and a PDF's first page by `pdftoppm` (packages `imagemagick` and `poppler-utils`), each in its own process, so a file they cannot read is kept without copies. A PDF's text is read by `pdftotext` (also `poppler-utils`), embedded metadata by `exiftool` (package `libimage-exiftool-perl`), and a watermark's text is drawn in DejaVu Sans (`fonts-dejavu-core`). Files kept before v0.0.64 are read with `sudo -u www-data php artisan relaric:files:read --as=<email address of the account the proposals come from>`.

## API keys

Accounts make their own keys under Your profile, API keys; an administrator makes them for another account on its page (ADR 0007). Only a fingerprint of each key is stored, so a lost key is revoked and replaced, never recovered. A key allows `RELARIC_API_KEY_HOURLY_LIMIT` requests an hour (1,000 unless set) and, if its maker set one, a daily limit; past either the API answers 429 with Retry-After. Reads without a key stay open and are limited per address. `api_key_usage` keeps one row per key and hour; nothing prunes it yet.

Proposals sent with a write key wait in `proposals` (relationships as proposed relation assertions) and change nothing on a record until reviewed. Release v0.0.47 gives the Administrator and Editor roles of every institution the new `review-proposals` permission on descriptions; it gives back nothing an institution took away.

Reviewers find them under Manage, Proposals to review (v0.0.48). Accepting writes the value as a draft, so it reaches the public catalogue only when the record is published again.

## Moving from AtoM

AtoM's CLI exports what the import reads: `csv:repository-export`, `csv:authority-export` and `csv:export --single-slug=<fonds>`. Import them in that order with one source, so descriptions find their holders and creators. For the files, copy AtoM's `uploads` folder (the one holding `r/`) to RelaRiC host, readable by `www-data`, and set `RELARIC_IMPORT_FILES` to it: an import of descriptions takes the file each `digitalObjectURI` names from there and keeps it only when its SHA-256 matches the one AtoM recorded. A file is not fetched over the network; AtoM serves masters only to those who may read them.

## When a deploy fails

The site stays in maintenance mode and the script prints two commands: one to deploy the previous release again, and one to bring the site up as it is. A failed migration inside PostgreSQL rolls back by itself; to undo a migration that completed, restore the backup the script named:

    pg_restore --clean --if-exists --no-owner -h 127.0.0.1 -U relaric -d relaric <backup.dump>

## The live instance's own settings

`.env` (mode 640, readable by `www-data`) sets `APP_ENV=production`, `APP_DEBUG=false` and the database role `relaric`; its password is only in that file. php-fpm may write only `storage/` and `bootstrap/cache/` (the systemd drop-in `relaric-storage.conf`). nginx serves `public/` with HSTS and the usual security headers; the certificate is renewed by certbot.

## Email

RelaRiC sends mail for access requests (v0.0.65) through Laravel's mailer, in the background, so the cron entry for background jobs must be installed. Set `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME` in `.env`; with `MAIL_MAILER=log` messages are written to the log and never sent. Every message, sent or held back, is listed under Admin, Email.

Bounces and complaints come from the mail provider's webhook, `POST /webhooks/email/bounce`, signed with `RELARIC_EMAIL_BOUNCE_SECRET` (the HMAC-SHA256 of the body, hex, in `X-AHG-Signature`, optionally prefixed `sha256=`). With no secret every call is refused. Postmark, SES, SparkPost and Mailgun payloads are recognised; `RELARIC_EMAIL_BOUNCE_PROVIDER` forces one.
