#!/usr/bin/env bash
# The start page on a real web server: behind a proxy (Traefik) and directly, with a full disk, with interrupted writing
# and without its database. Everything runs in throwaway containers with invented data. Usage: tests/start-page.sh
# It needs the packages (composer install) and an .env file with a key: "composer setup" makes both.
set -uo pipefail
cd "$(dirname "$0")/.."
name="erbstart-probe-$$"
failed=0
tmp=$(mktemp -d)

cleanup() {
    docker ps -aq --filter "name=^$name" | xargs -r docker rm -fv >/dev/null 2>&1
    docker volume rm "$name" >/dev/null 2>&1
    docker rmi "$name" >/dev/null 2>&1
    for network in backend red blue unknown; do docker network rm "$name-$network" >/dev/null 2>&1; done
    if [ -n "${namespace:-}" ]; then sudo ip netns del "$namespace"; fi
    rm -rf "$tmp"
}
trap cleanup EXIT

ok() { echo "✓ $1"; }
wrong() { echo "✗ $1"; failed=1; }
# check <what> <expected text> <received text>
check() { if grep -qF -- "$2" <<<"$3"; then ok "$1"; else wrong "$1: \"$2\" is missing from: $(tr -d '\n' <<<"$3" | head -c 300)"; fi; }
# The unit on the page: "Red", "Blue", "choice" for the page for choosing, or "message" for the one in its place.
unit() { if grep -q 'class="chooser"' <<<"$1"; then echo choice; elif grep -q 'class="no-unit"' <<<"$1"; then echo message; else sed -n 's/.*class="unit"[^>]*>\([^<]*\)<.*/\1/p' <<<"$1"; fi; }
# visit <network> <curl arguments>: from a computer on that network
visit() { local network=$1; shift; docker run --rm --network "$name-$network" --entrypoint curl "$name" -s -m 20 "$@"; }
app() { docker exec "$name-app" "$@"; }
tinker() { app php artisan tinker --execute "$1" 2>&1; }

docker build -q -t "$name" . >/dev/null || exit 1

# No way out of these networks, so whatever appears did not need the internet.
docker network create --internal --subnet 192.0.2.0/25 "$name-backend" >/dev/null || exit 1
docker network create --internal --subnet 198.51.100.0/24 "$name-red" >/dev/null || exit 1
docker network create --internal --subnet 203.0.113.0/24 --ipv6 --subnet 2001:db8:2::/64 "$name-blue" >/dev/null || exit 1
docker network create --internal --subnet 192.0.2.128/25 "$name-unknown" >/dev/null || exit 1

docker create --name "$name-app" -e TRUSTED_PROXIES=192.0.2.2 -e DB_DATABASE=/var/lib/erbstart/test.sqlite -e ERBSTART_PAGES=/pages/ready \
    --tmpfs /pages:size=24m,uid=33 -v "$PWD:/var/www/html" -v "$name:/var/lib/erbstart" "$name" >/dev/null
docker network disconnect bridge "$name-app"
docker network connect --ip 192.0.2.10 "$name-backend" "$name-app"
docker network connect --ip 198.51.100.10 "$name-red" "$name-app"
docker network connect --ip 203.0.113.10 --ip6 2001:db8:2::10 "$name-blue" "$name-app"
docker network connect --ip 192.0.2.140 "$name-unknown" "$name-app"
docker start "$name-app" >/dev/null

cat >"$tmp/routes.yml" <<'YAML'
http:
  routers: {start: {rule: "PathPrefix(`/`)", service: start}}
  services: {start: {loadBalancer: {servers: [{url: "http://192.0.2.10"}]}}}
YAML
chmod 755 "$tmp" && chmod 644 "$tmp/routes.yml"
docker create --name "$name-proxy" -v "$tmp:/routes:ro" traefik:v3.8 --entrypoints.web.address=:80 --providers.file.directory=/routes >/dev/null
docker network disconnect bridge "$name-proxy"
docker network connect --ip 192.0.2.2 "$name-backend" "$name-proxy"
docker network connect --ip 198.51.100.2 "$name-red" "$name-proxy"
docker network connect --ip 203.0.113.2 "$name-blue" "$name-proxy"
docker network connect --ip 192.0.2.130 "$name-unknown" "$name-proxy"
docker start "$name-proxy" >/dev/null

app sh -c 'touch /var/lib/erbstart/test.sqlite && php artisan migrate --force' >/dev/null || wrong "the database could not be made"
tinker '
$red = App\Models\Unit::create(["name" => "Red", "slug" => "red"]);
$blue = App\Models\Unit::create(["name" => "Blue", "slug" => "blue"]);
$red->networks()->create(["cidr" => "198.51.100.0/24"]);
foreach (["203.0.113.0/24", "2001:db8:2::/64", "198.18.20.0/24"] as $cidr) { $blue->networks()->create(["cidr" => $cidr]); }
$category = App\Models\Category::create(["title" => "Tools"]);
App\Models\Link::create(["category_id" => $category->id, "name" => "First link", "url" => "https://example.com", "is_shared" => true]);' >/dev/null

# The proxy needs a moment to start.
for _ in $(seq 20); do [ "$(app curl -s -o /dev/null -w '%{http_code}' http://192.0.2.2/)" = 200 ] && break; sleep 0.5; done

echo "— Behind the proxy"
check "red network" Red "$(unit "$(visit red http://198.51.100.2/)")"
check "blue network" Blue "$(unit "$(visit blue http://203.0.113.2/)")"
check "unknown network" choice "$(unit "$(visit unknown http://192.0.2.130/)")"
check "unknown network with a forged address" choice "$(unit "$(visit unknown -H 'X-Forwarded-For: 198.51.100.7' http://192.0.2.130/)")"

echo "— Directly"
check "red network" Red "$(unit "$(visit red http://198.51.100.10/)")"
check "blue network" Blue "$(unit "$(visit blue http://203.0.113.10/)")"
check "blue network over IPv6" Blue "$(unit "$(visit blue 'http://[2001:db8:2::10]/')")"
check "unknown network" choice "$(unit "$(visit unknown http://192.0.2.140/)")"
check "blue network with a forged address" Blue "$(unit "$(visit blue -H 'X-Forwarded-For: 198.51.100.7' http://203.0.113.10/)")"

echo "— Downloading"
check "the page as a file" "attachment; filename=\"start-red-" "$(visit red -i 'http://198.51.100.2/red?download' | grep -a -i '^content-disposition')"
tinker 'App\Models\Unit::where("slug", "blue")->first()->update(["download_enabled" => false]);' >/dev/null
check "switched off it is not there" 404 "$(visit red -o /dev/null -w '%{http_code}' 'http://198.51.100.2/blue?download')"
check "the page itself still is" 200 "$(visit red -o /dev/null -w '%{http_code}' 'http://198.51.100.2/blue')"

echo "— Choosing switched off"
tinker 'App\Models\Setting::current()->update(["chooser_enabled" => false]);' >/dev/null
check "unknown network" message "$(unit "$(visit unknown http://192.0.2.130/)")"
check "unknown network asking for the choice" message "$(unit "$(visit unknown 'http://192.0.2.130/?choose')")"
check "unknown network with an earlier choice" message "$(unit "$(visit unknown -b 'erbstart-unit=blue' http://192.0.2.130/)")"
check "unknown network with a forged address" message "$(unit "$(visit unknown -H 'X-Forwarded-For: 198.51.100.7' http://192.0.2.130/)")"
check "red network" Red "$(unit "$(visit red http://198.51.100.2/)")"
check "a unit by its address" Blue "$(unit "$(visit unknown http://192.0.2.130/blue)")"
if grep -qi '^set-cookie' <<<"$(visit unknown -i 'http://192.0.2.130/blue?remember')"; then wrong "a choice is remembered"; else ok "no choice is remembered"; fi

echo "— Each page only from its own network"
tinker 'App\Models\Setting::current()->update(["own_network_only" => true]);' >/dev/null
check "own page behind the proxy" Red "$(unit "$(visit red http://198.51.100.2/red)")"
check "own page directly" Red "$(unit "$(visit red http://198.51.100.10/red)")"
check "own page as a file" "attachment; filename=\"start-red-" "$(visit red -i 'http://198.51.100.2/red?download' | grep -a -i '^content-disposition')"
for address in blue 'blue?download' 'blue?remember'; do
    check "/$address leads the red network to its own page" "303 /" "$(visit red -o /dev/null -w '%{http_code} %header{location}' "http://198.51.100.2/$address")"
done
for address in red 'red?download' 'red?remember'; do
    for forged in 'X-Forwarded-For: 198.51.100.7' 'X-Real-IP: 198.51.100.7' 'Forwarded: for=198.51.100.7'; do
        for host in 192.0.2.130 192.0.2.140; do
            if [ "$(unit "$(visit unknown -H "$forged" "http://$host/$address")")" != message ]; then wrong "/$address opens at $host with \"$forged\""; bypass=1; fi
        done
    done
done
[ -z "${bypass:-}" ] && ok "from an unknown network only the message, whatever is forged"
check "the refusal is told in the status too" 403 "$(visit unknown -o /dev/null -w '%{http_code}' http://192.0.2.130/red)"
check "the start address itself is no refusal" 200 "$(visit unknown -o /dev/null -w '%{http_code}' http://192.0.2.130/)"
tinker 'App\Models\Setting::current()->update(["chooser_enabled" => true]);' >/dev/null
check "no effect with choosing switched on" Red "$(unit "$(visit unknown http://192.0.2.130/red)")"
check "switched on again" choice "$(unit "$(visit unknown http://192.0.2.130/)")"

echo "— Interrupted writing"
# Killed at 20 different moments between 40 and 100 percent of the time that a whole run takes.
app sh -c 'start=$(date +%s%N); php artisan erbstart:publish >/dev/null; whole=$(( ($(date +%s%N) - start) / 1000000 ))
    : >/tmp/seen; (while [ ! -e /tmp/stop ]; do curl -s http://localhost/red | tail -n 1 >>/tmp/seen; done) &
    for step in $(seq 40 3 97); do timeout -s KILL "$(awk "BEGIN { print $whole * $step / 100000 }")" php artisan erbstart:publish >/dev/null 2>&1; [ $? = 137 ] && echo killed; done; touch /tmp/stop' >"$tmp/killed" 2>/dev/null
seen=$(app sort /tmp/seen | uniq -c)
if [ "$(grep -c killed "$tmp/killed")" -ge 5 ] && [ "$(wc -l <<<"$seen")" -eq 1 ] && grep -q '</html>' <<<"$seen"; then
    ok "killed $(grep -c killed "$tmp/killed") times while visitors got whole pages only ($(awk '{print $1}' <<<"$seen"))"
else
    wrong "killed $(grep -c killed "$tmp/killed") times, last lines of the pages: $seen"
fi

echo "— Full disk"
app sh -c 'php artisan erbstart:publish >/dev/null; dd if=/dev/zero of=/pages/filler bs=1k count=40000 2>/dev/null'
warning=$(tinker 'App\Models\Link::first()->update(["name" => "Second link"]);')
check "who saved gets a warning" "Saved, but the start page could not be updated" "$warning"
if grep -q "/pages" <<<"$warning"; then wrong "the warning tells an inner path"; else ok "the warning tells no inner path"; fi
check "visitors keep the previous page" "First link" "$(visit red http://198.51.100.2/)"
app sh -c 'rm /pages/filler; touch -d "2 minutes ago" /pages/ready/pending'
check "with room again, the next visitor gets the new one" "Second link" "$(visit red http://198.51.100.2/)"

echo "— Without the database"
app mv /var/lib/erbstart/test.sqlite /var/lib/erbstart/moved.sqlite
check "the page appears" "Second link" "$(visit red http://198.51.100.2/)"
app touch -d "2 minutes ago" /pages/ready/pending
check "also when it should be refreshed" "Second link" "$(visit red http://198.51.100.2/)"

echo "— With a fatal error in the framework"
app sh -c 'mkdir -p /tmp/broken/vendor && cp -r public app /tmp/broken/ && echo "<?php str_repeat(\"x\", PHP_INT_MAX - 100);" >/tmp/broken/vendor/autoload.php; echo broken >/tmp/broken/public/which.txt'
app touch -d "2 minutes ago" /pages/ready/pending
docker exec -u root "$name-app" sh -c 'sed -i "s#/var/www/html/public#/tmp/broken/public#" /etc/apache2/sites-available/000-default.conf && apachectl -k graceful' 2>/dev/null
sleep 1
check "the broken copy is the one that answers" broken "$(visit red http://198.51.100.10/which.txt)"
answer=$(visit red -i http://198.51.100.10/)
check "the page appears" "Second link" "$answer"
check "and it is not an error" "200 OK" "$answer"
if app test -e /pages/ready/pending; then ok "the refresh was really tried"; else wrong "the refresh was not tried"; fi

app sh -c 'rm -f /var/lib/erbstart/test.sqlite*; mv /var/lib/erbstart/moved.sqlite /var/lib/erbstart/test.sqlite'

# On Linux a published port shows the visitor's real address. A network of its own plays the other computer.
if [ "$(uname)" = Linux ] && sudo -n true 2>/dev/null; then
    echo "— Published port, from another computer"
    namespace="probe$$"
    docker run -d --name "$name-port" -p 18090:80 -e DB_DATABASE=/var/lib/erbstart/test.sqlite -e ERBSTART_PAGES=/pages/ready --tmpfs /pages:size=24m,uid=33 \
        -v "$PWD:/var/www/html" -v "$name:/var/lib/erbstart" "$name" >/dev/null
    sudo ip netns add "$namespace"
    sudo ip link add probe-host type veth peer name probe-far netns "$namespace"
    sudo ip addr add 198.18.20.1/24 dev probe-host && sudo ip link set probe-host up
    sudo ip -n "$namespace" addr add 198.18.20.5/24 dev probe-far && sudo ip -n "$namespace" link set probe-far up
    sleep 2
    check "the visitor's own address decides" Blue "$(unit "$(sudo ip netns exec "$namespace" curl -s -m 20 http://198.18.20.1:18090/)")"
fi

[ "$failed" = 0 ] && echo "✓ The start page holds."
exit "$failed"
