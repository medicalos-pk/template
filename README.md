# MedicalOS deployment template

Everything a hospital needs to run [MedicalOS](https://medicalos.pk), free, on its own server or online with
Host Swarm. No sign-up and no licence key.

## On your own server

You need a Linux server or VPS with Docker and the Compose plugin. For a hospital we suggest 4 CPU cores, 8 GB RAM
and 100 GB of SSD storage.

Get the setup files from [medicalos.pk/get-started](https://medicalos.pk/get-started). They arrive by e-mail as a
zip with this template and an `.env.example` that already holds your install's `APP_KEY`.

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

## Host Swarm template

[`host-swarm/`](host-swarm/) is the MedicalOS template for the Host Swarm catalogue: `info.json`, `build.blade.php`,
`update.blade.php` and `prompt.toml`. It runs the published image, so it needs no repository or code. See its
[README](host-swarm/README.md).

## Online with Host Swarm, from your own repository

1. Create a repository from this template (**Use this template** on GitHub).
2. In Host Swarm, create an app for your hospital and connect that repository. Host Swarm reads `swarm.toml`.
3. On the app's **Environment Variables** page, set:

   | Variable | Value |
   |---|---|
   | `APP_URL` | The address staff will open |
   | `APP_KEY` | `docker run --rm ghcr.io/medicalos-pk/core:0.9.2 php artisan key:generate --show` |
   | `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Database name, user and a strong password |
   | `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD`, `MYSQL_ROOT_PASSWORD` | The same database, user and passwords for the `mysql` container |
   | `INFLUXDB_TOKEN`, `INFLUXDB_ORG`, `INFLUXDB_BUCKET` | Metrics store; repeat as `DOCKER_INFLUXDB_INIT_*` for `influxdb` |
   | `PUSHER_APP_ID`, `PUSHER_APP_KEY`, `PUSHER_APP_SECRET` | Live updates; repeat as `SOKETI_DEFAULT_APP_*` for `soketi` |
   | `ONLYOFFICE_JWT_SECRET` | Document editing; the same value as `JWT_SECRET` for `docs` |
   | `BACKUP_ARCHIVE_PASSWORD` | Encrypts the daily backups |

4. Deploy.

Never commit passwords to the repository.

## Usage report

Each install tells medicalos.pk once a day which hospital runs it, where it is and what it runs on: the hospital
name, address, city, country, phone, email, address of the app, number of user accounts, version, server environment
(PHP, operating system, database), the setup download it came from and a SHA-256 fingerprint of `APP_KEY`. It never
sends the key itself or any patient or clinical data. The report is a condition of free use under the
[MedicalOS licence](https://github.com/medicalos-pk/core/blob/main/LICENSE).

## Licence

The files in this template may be copied and changed freely. MedicalOS itself is source-available under the
Business Source License 1.1: hospitals, clinics and labs may run it for their own facilities at no cost. Offering it to
others as a hosted service needs a commercial licence.
