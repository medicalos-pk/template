# MedicalOS

MedicalOS is hospital management software: reception, billing, OPD, wards, emergency, lab, radiology, pharmacy,
accounting and compliance. This template deploys it with its own MySQL database and Redis, daily backups and HTTPS.
No GitHub repository is needed.

MedicalOS is source-available under the Business Source License 1.1. A hospital, clinic or lab can run it free
for its own facilities. Offering it to others as a hosted service needs a commercial licence from MedicalOS.

## What runs

| Service           | Image                              | What it does                                                                                       |
| ----------------- | ---------------------------------- | -------------------------------------------------------------------------------------------------- |
| `app`             | `ghcr.io/medicalos-pk/core:0.9.2`  | The web app behind Traefik: nginx and PHP-FPM.                                                     |
| `cron`            | same as `app`                      | Applies migrations when it starts, then runs the scheduler: daily backups and the usage report.     |
| `queue`           | same as `app`                      | Runs queued jobs: PDFs, imports, notifications.                                                    |
| `db`              | `mysql:8.0`                        | MedicalOS's database. Internal only: nothing outside the stack can reach it.                       |
| `redis`           | `redis:7-alpine`                   | Cache, sessions and the job queue, with a password.                                                |
| `medicalos_setup` | same as `app`                      | Runs once per deploy. On the first deploy it creates the administrator, then exits.                |
| `medicalos_init`  | same as `app`                      | Runs once, on the first deploy: prepares the storage directory, then exits.                        |

## Default resources

| Service | Reservation      | Limit          | Replicas |
| ------- | ---------------- | -------------- | -------- |
| `app`   | 0.25 CPU, 512 MB | 1 CPU, 1 GB    | 1 to 5   |
| `cron`  | 0.1 CPU, 256 MB  | 0.5 CPU, 512 MB | exactly 1 |
| `queue` | 0.1 CPU, 256 MB  | 0.5 CPU, 512 MB | 1 to 3   |
| `db`    | 0.25 CPU, 512 MB | 1 CPU, 1 GB    | 1        |
| `redis` | 0.05 CPU, 32 MB  | 0.25 CPU, 256 MB | 1      |

Raise any of these on the swarm's Services page. A hospital with 20 or more people using it at the same time
should give `app` and `db` at least 2 CPU and 2 GB each.

`app` and `queue` can scale out because they keep sessions, cache and jobs in Redis and share the storage directory.
`cron` can't: two schedulers would run every backup and report twice.

## What you are asked before it deploys

- The hospital's name, city and country.
- The administrator's name, mobile number (with the country code, e.g. `+923001234567`), e-mail and password.

They are used once, on the first deploy, while the database has no user yet. Changing them later does nothing.
Change them inside MedicalOS instead: **Hospital Settings** for the hospital, your profile for the administrator.

## First run

There is no installer. The first deploy creates the database, then the administrator. When the deploy finishes,
open the swarm's address and sign in with the e-mail or mobile number and password you chose. You are the
superadmin and the manager of every department.

Then, in **Hospital Settings**, add your address, phone number and logo. They are printed on slips, reports and
certificates.

Because the administrator exists before the app first starts, nobody else can register first and take it over.
Anyone who registers later becomes a patient account, not staff.

## Keep the encryption key

MedicalOS encrypts patient identifiers (CNIC, contact numbers) with `APP_KEY`. The template derives that key from
the swarm, so it stays the same on every deploy. **Don't set `APP_KEY` on the Environment Variables page** unless
you are moving an existing MedicalOS here. In that case set it to that install's key **before** the first deploy.
If the key changes later, encrypted fields can no longer be read.

## Moving an existing MedicalOS here

1. Deploy the template and wait for the first deploy to finish.
2. Set `APP_KEY` on the Environment Variables page to the old install's key.
3. Import the old database dump into `db` with the swarm's database tools.
4. Copy the old `storage/app` folder into the swarm's storage directory.
5. Redeploy. `cron` applies any migrations the dump is missing.
6. Run **Refresh table statistics**. An imported database has none, and until it does some lists take over a minute
   to open.

## Configuration

Every container reads its settings from environment variables. There is no `.env` file. A variable set for `app`
on the Environment Variables page also applies to `cron`, `queue` and `medicalos_setup`. Common additions:

| Variable                                                   | Why                                               |
| ---------------------------------------------------------- | ------------------------------------------------- |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | Send e-mail. Without them, mail is only logged. |
| `BACKUP_ARCHIVE_PASSWORD`                                  | Encrypt the daily backup archives.                |
| `SENTRY_LARAVEL_DSN`                                       | Report errors to Sentry. See below.               |

With `SENTRY_LARAVEL_DSN` set, errors from the server and the browser go to Sentry, with the hospital's name (from
Hospital Settings) as the Sentry environment, so each hospital's errors are kept apart. Reports never hold up a page:
they wait in the storage directory and `cron` sends them every minute, so errors that happen while the internet is
down arrive once it is back. Patient data is removed from them before they are stored.

Not included: ONLYOFFICE Docs, for editing Word and Excel files in the browser. It needs about 2 CPU and 4 GB on
its own, so `ONLYOFFICE_ENABLED` is `false`.

## Commands

| Command           | Runs in | What it does                                                    |
| ----------------- | ------- | --------------------------------------------------------------- |
| Run migrations    | `cron`  | `php artisan migrate --force`. Redeploying does the same.      |
| Clear caches      | `app`   | Clears and rebuilds the config, route and view caches.          |
| Send usage report | `cron`  | Sends the usage report now instead of at 03:00.                 |
| Refresh table statistics | `cron` | Runs `db:analyze-tables`. Do it after importing a database or upgrading. |
| Send error reports now | `cron` | Sends the waiting error reports now instead of within the minute. |
| Back up now       | `cron`  | Takes a backup of the database and files now.                   |

## Data and backups

- The database is in `./database/mysql`.
- Uploads, the document store, generated PDFs and MedicalOS's own backups are in `./storage/app`.

Host Swarm backs up both every day. MedicalOS also takes its own backup every night into its storage directory,
so a copy survives even if the database volume is lost.

## Usage report

Once a day, each MedicalOS install sends medicalos.pk its hospital name, city, country, contact details, address,
version and number of users. It never sends patient data. The report is a condition of the free licence, so leave
it on.

## Upgrading

Change the image version of `app`, `cron` and `queue` on the Services page, to the same version on all three, and
redeploy. `cron` applies the new migrations when it starts. Then run **Refresh table statistics** once. Release notes are on
[GitHub](https://github.com/medicalos-pk/core/releases).

## Requirements

The `ghcr.io/medicalos-pk/core` image must be public on GitHub Container Registry, or the swarm must have
credentials for it.

## Without Host Swarm: Docker Compose

You need a Linux server or VPS with Docker and the Compose plugin. For a hospital we suggest 4 CPU cores, 8 GB RAM
and 100 GB of SSD storage.

Get the setup files from [medicalos.pk/get-started](https://medicalos.pk/get-started). They arrive by e-mail as a
zip with `docker-compose.yml`, `setup.sh` and an `.env.example` that already holds your install's `APP_KEY`.

```bash
unzip medicalos-setup.zip
cd medicalos
./setup.sh            # data folders, .env with random passwords
docker compose up -d
```

Open the address you gave `setup.sh` and register. The first account becomes the administrator. Then open
**Hospital Settings** and enter the hospital's name, address, city, country and logo.

Keep a copy of `.env` somewhere safe. Without its `APP_KEY` the encrypted patient fields can't be read.

**Update:** set `MEDICALOS_VERSION` in `.env` to the new version, then run `docker compose pull && docker compose up -d`.

**Back up** the `data/` folder. MedicalOS also takes its own daily database backup into `data/storage`.
