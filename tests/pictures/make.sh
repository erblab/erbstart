#!/usr/bin/env bash
# Takes the pictures of docs/en and docs/hu again, from the built image (bin/build-release image), with invented content.
# It also shows that login and every pictured screen work in a real browser, without anything from outside, and that a
# half-written form is not lost by accident.
set -euo pipefail
cd "$(dirname "$0")/../.."
name="erbstart-pictures-$$"
image="erbstart:$(cat VERSION)"
browser=mcr.microsoft.com/playwright:v1.66.1-noble@sha256:6e51ecafc37cbc4a35e851b5610767561f89e7f0de7d2e91032b74a24f854199
export PASSWORD="$(openssl rand -hex 16)"

cleanup() { docker rm -fv "$name-en" "$name-hu" >/dev/null 2>&1 || true; wait; docker network rm "$name" >/dev/null 2>&1 || true; docker volume rm "$name" >/dev/null 2>&1 || true; }
trap cleanup EXIT

# The driver of the browser is fetched once; the browser itself then runs on a network that leads nowhere.
docker run --rm -v "$name:/tools" -w /tools "$browser" npm install --silent --no-audit --no-fund playwright@1.66.1
docker network create --internal --subnet 192.0.2.0/24 "$name" >/dev/null

for language in en hu; do
    (
        mkdir -p "docs/$language/pictures"
        docker run -d --name "$name-$language" --network "$name" --network-alias "start-$language" -e APP_LOCALE=$language -e LANGUAGE=$language -e PASSWORD "$image" >/dev/null
        until docker exec "$name-$language" curl -fso /dev/null http://localhost/; do sleep 0.5; done
        docker exec -i -e HOME=/tmp "$name-$language" sh -c 'cat >/tmp/content.php; php artisan tinker --execute "require \"/tmp/content.php\";"' <tests/pictures/content.php
        docker run --rm --network "$name" -e LANGUAGE=$language -e PASSWORD -e ADDRESS="http://start-$language" -v "$name:/tools:ro" -v "$PWD/tests/pictures:/work:ro" -v "$PWD/docs/$language/pictures:/pictures" "$browser" sh -c 'node /work/take.cjs && node /work/panels.cjs'
    ) &
    jobs+=($!)
done
for job in "${jobs[@]}"; do wait "$job"; done
