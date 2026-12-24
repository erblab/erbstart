#!/usr/bin/env bash
# Asks a running copy whether anything outside the public folder can be reached. Usage: tests/web-root.sh http://localhost:8090
set -uo pipefail
base="${1:?address of a running copy, e.g. http://localhost:8090}"
failed=0

for path in README.md LICENSE CLAUDE.md Dockerfile compose.yml composer.json composer.lock artisan phpunit.xml .env .env.example .git/config .git/HEAD .gitignore \
    app/Models/User.php config/app.php database/migrations bootstrap/app.php vendor/autoload.php vendor/composer/installed.json storage/logs lang/en.json \
    data erbstart.sqlite database/database.sqlite .htaccess setup.php ../README.md %2e%2e/README.md ..%2fREADME.md public/index.php css/ js/ fonts/; do
    code=$(curl -s -k --path-as-is -o /dev/null -w '%{http_code}' "$base/$path")
    # Apache itself refuses .htaccess (403), encoded slashes (404), stepping outside (400) and listing a folder (403).
    case "$code" in 400|403|404) ;; *) echo "✗ $code /$path"; failed=1 ;; esac
done

# These could tell something only by existing, so they have to be simply "not found".
for path in README.md CHANGELOG.md VERSION Dockerfile docker/release.Dockerfile install/apache.conf docs/en/installation.md settings.example.env settings.env app/Models/User.php composer.json .env .git/config vendor/autoload.php \
    erbstart.sqlite data/erbstart.sqlite var/lib/erbstart/erbstart.sqlite var/lib/erbstart/settings.env backups storage/logs/erbstart.log storage/app/pages/current pages/current releases/map.json map.json _choose.html; do
    code=$(curl -s -k -o /dev/null -w '%{http_code}' "$base/$path")
    [ "$code" = 404 ] || { echo "✗ $code instead of 404: /$path"; failed=1; }
done

headers=$(curl -s -k -D - -o /dev/null "$base/admin/login" | tr -d '\r')
grep -qi '^x-powered-by' <<<"$headers" && { echo "✗ X-Powered-By header"; failed=1; }
grep -qiE '^server: .*[0-9]' <<<"$headers" && { echo "✗ version in the Server header"; failed=1; }
grep -qiE '^set-cookie: erbstart-session=.*httponly.*samesite=lax' <<<"$headers" || { echo "✗ session cookie flags"; failed=1; }
if [[ "$base" == https://* ]]; then
    grep -qiE '^set-cookie: erbstart-session=.*secure' <<<"$headers" || { echo "✗ session cookie is not Secure"; failed=1; }
fi

headers=$(curl -s -k -D - -o /dev/null "$base/" | tr -d '\r')
grep -qE '^HTTP/[0-9.]+ 200' <<<"$headers" || { echo "✗ the start page does not appear"; failed=1; }
grep -qi '^cache-control: private, no-cache$' <<<"$headers" || { echo "✗ a common cache could keep the start page"; failed=1; }
grep -qi "^content-security-policy: default-src 'none'" <<<"$headers" || { echo "✗ security headers of the start page"; failed=1; }
grep -qiE '^(set-cookie|x-powered-by):' <<<"$headers" && { echo "✗ needless header on the start page"; failed=1; }

[ "$failed" = 0 ] && echo "✓ Only the public folder can be reached."
exit "$failed"
