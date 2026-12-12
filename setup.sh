#!/bin/sh
# One-time setup: data folders, a .env with random secrets, and the app key.
set -eu
cd "$(dirname "$0")"

command -v docker >/dev/null 2>&1 || { echo "Docker is not installed: https://docs.docker.com/engine/install/" >&2; exit 1; }
docker compose version >/dev/null 2>&1 || { echo "The Docker Compose plugin is missing." >&2; exit 1; }

mkdir -p data/storage data/mysql data/redis data/influxdb/data data/influxdb/config data/docs/data data/docs/logs

if [ -f .env ]; then
    echo ".env already exists; leaving it as it is."
else
    printf "Address staff will open (e.g. https://hospital.example or http://192.168.1.10): "
    read -r app_url
    app_url=${app_url:-http://localhost}

    random() { openssl rand -hex 24 2>/dev/null || LC_ALL=C tr -dc 'a-f0-9' </dev/urandom | head -c 48; }

    umask 077
    while IFS= read -r line; do
        case "$line" in
            APP_URL=*) line="APP_URL=${app_url}" ;;
            *change-me*) line=$(printf '%s' "$line" | sed "s/change-me/$(random)/") ;;
        esac
        printf '%s\n' "$line"
    done < .env.example > .env

    # The setup files from medicalos.pk come with their own APP_KEY; only a
    # copy without one gets a new key here.
    if grep -q '^APP_KEY=$' .env; then
        version=$(grep '^MEDICALOS_VERSION=' .env | cut -d= -f2)
        key=$(docker run --rm "ghcr.io/medicalos-pk/core:${version}" php artisan key:generate --show)
        sed -i.bak "s#^APP_KEY=.*#APP_KEY=${key}#" .env
        rm -f .env.bak
    fi
    chmod 600 .env
    echo "Wrote .env. Keep a copy somewhere safe: without APP_KEY the encrypted patient fields can't be read."
fi

echo "Done. Start MedicalOS with: docker compose up -d"
