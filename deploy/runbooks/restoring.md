# Backing up and restoring RelaRiC

A backup is tested only when it has been restored. This runbook is the routine for both, and the drill that proves a backup good (roadmap phase 3). `bin/backup` and `bin/restore` do the work; `INSTALL.md` (Backups) and `docker/README.md` say where they fit.

## What a backup holds

`bin/backup` writes one folder, readable by its owner only, holding:

| File | What it is |
|---|---|
| `database.dump` | The database, `pg_dump --format=custom` |
| `objects.tar` | The OCFL object store: every kept file, in objects any OCFL tool reads |
| `keys.tar` | `storage/keys`: the audit signing key. Without it nothing can be changed, and federation peers no longer recognise the server |
| `branding.tar` | The institution's logo and banner, when there are any |
| `env` | `.env`, with the application key that encrypts the passwords and secrets stored in the database |
| `manifest.json` | The release, the database's migrations, the audit chain's last hash, and the counts of records, files and audit rows, taken in the same database snapshot as `database.dump`, so a backup made while the site is in use still matches its manifest |
| `SHA256SUMS` | The digest of each file |

The database is dumped first and the object store archived after it. OCFL only ever adds, so every file the dump refers to is in the archive.

## Back up

On a server, as the clone's owner or `www-data` (who can read `.env` and the signing key):

    sudo -u www-data bin/backup --to=/mnt/backups --keep=14

In Docker:

    dc exec relaric bin/backup --to=/backups --keep=14

Schedule it each night, and copy each backup off the machine. It holds the signing key and `.env`: keep it where those may be kept.

## Restore

Onto a RelaRiC installation installed by `bin/install` or Docker, of the backup's release or newer:

    sudo bin/restore --from=/mnt/backups/relaric-<time>
    dc exec relaric bin/restore --from=/backups/relaric-<time>

It refuses a RelaRiC installation that already holds records unless given `--replace`, which keeps the old database as `<name>_before_restore_<time>` and the old files and keys beside them. In order it:

1. checks every file of the backup against `SHA256SUMS`, before it touches anything;
2. takes the site down and makes the database afresh as PostgreSQL's superuser, with pgvector, pg_trgm and unaccent, then restores the dump owned by RelaRiC's own role;
3. puts back the object store, the signing key and the branding, and takes the backup's application key into `.env` (the whole of the backup's `.env` is left beside it as `.env.from-backup`, to compare);
4. migrates a backup of an older release up to this one, and caches;
5. verifies, and fails unless all pass: the audit chain (`relaric:audit:verify`), the object store (`relaric:ocfl:verify`), every file's digest (`relaric:fixity`), and the counts of records, files and audit rows against the manifest. Only then is the site brought back; a restore that fails stays in maintenance mode.

On a server the superuser is reached by `sudo -u postgres`. In Docker by `PG_SUPERUSER` and `PG_SUPERPASSWORD`, which the compose file gives only the one-off `operations` container (`docker/README.md`, Back up and restore), never the running application.

Afterwards, sign in, and check Admin, Operations. The settings in `.env` that are the server's own (its address, mail, paths) stay as they were; compare them with `.env.from-backup` when moving to a new server.

## The drill

At least each quarter, and after any change to these scripts: restore the newest backup onto a fresh install that is not the live one, and keep the record of it here.

1. Install a fresh RelaRiC: in Docker, with its own project name and port (`docker compose -p restore-drill ... up -d`), or with `bin/install` on a spare server.
2. Copy the newest backup to it, and run `bin/restore --from=...`.
3. It passes when `bin/restore` ends with "Restored and verified", the catalogue answers, and an administrator signs in.
4. Remove the drill's install (`docker compose -p restore-drill down -v`).

| Date | Backup of | Onto | Result |
|---|---|---|---|
| 9 Nov 2026 | A Docker install with the demonstration dataset (v0.0.146: 39 records, 8 files, 387 audit rows) | A fresh Docker install with other passwords and another institution | Passed: digests, database, files, keys and application key restored; the audit chain intact (387 rows), 3 OCFL objects without problems, 8 files' digests good, counts as in the manifest |
| 9 Nov 2026 | The same, as the demonstration's baseline, after a visitor's change | The same install (`bin/demo-reset`) | Passed: the change undone, everything verified as above, the public account put back, in about 30 seconds |
| 15 Dec 2026 | The demonstration's baseline of 14 Dec 2026 (v0.0.187: 1,038 records, 267 files, 128,973 audit rows) | A fresh Docker install of v0.0.194 with other passwords and another institution | Passed in 95 seconds: digests, database, files, keys and application key restored; migrated from v0.0.187 to v0.0.194; the audit chain intact (128,968 chained rows), 121 OCFL objects without problems, 266 files' digests good, counts as in the manifest; the catalogue answers and the administrator signs in |

## The demonstration's reset

A public demonstration (`RELARIC_DEMO_EMAIL` and `RELARIC_DEMO_PASSWORD` set, shown on the sign-in page with full administrator rights) is put back every second Sunday to a baseline:

- `bin/demo-snapshot` takes the baseline (a `bin/backup` into `storage/app/demo-baseline/`), by hand only, whenever the demonstration data is deliberately changed (a recording session, new showcase content, a release); the baseline is otherwise fixed, so every visitor's change is undone at the next reset.
- `php artisan relaric:demo:collections` adds five synthetic accessions with their donors and agreements, and four vendors with work sent to three of them, and four workflow tasks (three for the public account), to a demonstration that has none; it runs once and refuses elsewhere. Take a new baseline after it.
- `php artisan relaric:demo:research` adds two reading rooms with their seats, equipment and retrieval runs, three kinds of researcher, the public account as an approved researcher with a visit over, one confirmed and one asked for, walk-ins, and one research project from its question to its report. It runs once, sends no mail and refuses elsewhere. Take a new baseline after it.
- `php artisan relaric:demo:modules` adds synthetic examples to every optional module, so none of their pages opens empty: two repatriation claims with their dialogue, three items at risk, discoveries and research leads, two orders, a second federation member with a peer and two loans, Archivematica transfers, two DOIs, intake history, two articles, a webhook, a curated IIIF collection, 3D settings and hotspots, an offline catalogue and a personal dashboard. Nothing reaches outside: the webhook and the peer are switched off, the DOIs are drafts under DataCite's test prefix 10.5072, the orders and transfers are history only, and no mail leaves. It runs once and refuses elsewhere. Take a new baseline after it.
- `php artisan relaric:demo:pages` adds the static pages (about, contact, the team, privacy, data protection laws, terms, cookies, copyright, data governance) and the footer's notice, leaving any that are there. Take a new baseline after it.
- `bin/demo-reset`, from `deploy/cron/relaric-demo-reset` at 06:00 on alternate Sundays, restores it with `bin/restore --discard` and puts the public account back (`relaric:demo:account`). It refuses on an installation that is not a demonstration, without a baseline, or with a baseline from a newer release than the code.
- The public account cannot be changed, disabled or deleted, nor set up for two-factor sign-in, by anyone, so no visitor can take it from the next.
