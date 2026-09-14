#!/bin/sh
set -eu

cd "$(dirname "$0")/.."

if ! command -v docker >/dev/null 2>&1; then
    echo "Docker is not installed. Install Docker Desktop or Docker Engine first."
    exit 1
fi

if [ ! -f .env.docker ]; then
    cp .env.docker.example .env.docker
    app_key="base64:$(openssl rand -base64 32)"
    db_password="$(openssl rand -hex 24)"
    root_password="$(openssl rand -hex 24)"
    sed -i.bak "s|APP_KEY=GENERATE_BEFORE_STARTING|APP_KEY=$app_key|" .env.docker
    sed -i.bak "s|DB_PASSWORD=CHANGE_TO_A_LONG_RANDOM_PASSWORD|DB_PASSWORD=$db_password|" .env.docker
    sed -i.bak "s|DB_ROOT_PASSWORD=CHANGE_TO_A_DIFFERENT_LONG_RANDOM_PASSWORD|DB_ROOT_PASSWORD=$root_password|" .env.docker
    rm -f .env.docker.bak
    echo "Created .env.docker with random local secrets."
    echo "Edit EVENT_HOST in .env.docker to this computer's reserved LAN IP, then run this command again."
    exit 0
fi

if grep -q 'EVENT_HOST=CHANGE_TO_RESERVED_LAN_IP' .env.docker; then
    echo "Set EVENT_HOST in .env.docker to this computer's reserved LAN IP."
    exit 1
fi

docker compose --env-file .env.docker up -d --build
docker compose --env-file .env.docker ps

event_host="$(sed -n 's/^EVENT_HOST=//p' .env.docker)"
event_port="$(sed -n 's/^EVENT_PORT=//p' .env.docker)"
event_https_port="$(sed -n 's/^EVENT_HTTPS_PORT=//p' .env.docker)"
echo "Certificate setup: http://${event_host}:${event_port}/offline-setup.html"
echo "Secure event site: https://${event_host}:${event_https_port}"
