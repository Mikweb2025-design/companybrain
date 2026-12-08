#!/usr/bin/env bash
# Packs and installs the app into a Nextcloud AIO container over ssh. Usage: bin/deploy.sh user@host [container]
set -euo pipefail
cd "$(dirname "$0")/.."
HOST="${1:?ssh target}"; C="${2:-nextcloud-aio-nextcloud}"
TGZ="$(bin/pack.sh | tail -n1)"
scp -q "$TGZ" "$HOST:/root/cb-app.tgz"
ssh "$HOST" "set -e; docker cp /root/cb-app.tgz $C:/tmp/cb-app.tgz; rm -f /root/cb-app.tgz
docker exec $C sh -c 'cd /var/www/html/custom_apps && rm -rf companybrain && tar xzf /tmp/cb-app.tgz && chown -R www-data:www-data companybrain && rm /tmp/cb-app.tgz'
if docker exec -u www-data $C php occ status --output=json | grep -q '\"needsDbUpgrade\":true'; then docker exec -u www-data $C php occ upgrade >/dev/null 2>&1 || true; fi
docker exec -u www-data $C php occ app:enable companybrain 2>&1 | tail -2; docker exec -u www-data $C php occ app:list | grep -E '^  - companybrain'"
