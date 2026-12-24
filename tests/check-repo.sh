#!/usr/bin/env bash
# Puts things into a throwaway repository that must never reach the real one, and looks whether bin/check-repo stops
# them. Everything is invented. Usage: tests/check-repo.sh
set -uo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
failed=0
# In pieces, so that this file itself is not found.
address="someone@""company.invalid"
internal="10.""20.30.40"

# try <caught|passes> <what> <commands in a fresh repository>
try() {
    local expected=$1 what=$2 output code
    rm -rf "$tmp/repo" && mkdir -p "$tmp/repo/bin" && cp "$root/bin/check-repo" "$tmp/repo/bin/"
    (
        cd "$tmp/repo" && git init -q . && git config user.name erblab && git config user.email erblab@users.noreply.github.com
        printf 'Zöldalma\nPiros Körte\n' >.git/private-words
        git add . && git commit -qm "first" && eval "$3"
    ) >/dev/null 2>&1
    output=$(cd "$tmp/repo" && eval "${4:-} bin/check-repo" 2>&1); code=$?
    if { [ "$expected" = caught ] && [ "$code" = 1 ]; } || { [ "$expected" = passes ] && [ "$code" = 0 ]; }; then
        echo "✓ $what"
    else
        echo "✗ $what: exit $code"; sed 's/^/    /' <<<"$output"; failed=1
    fi
}
commit='git add -A -f && git commit -qm "more"'

try passes "nothing wrong" "echo 'Write to it@example.com' >a.txt && $commit"
for file in data.csv temp/x.txt links.sqlite .env.production linktár.csv mentés.zip 'két szó.xlsx'; do
    try caught "file $file" "mkdir -p temp && echo x >'$file' && $commit"
done
try caught "file with accents that a later commit has deleted" "echo x >mentés.zip && $commit && rm mentés.zip && $commit"
try caught "address in a file" "echo '$address' >a.txt && $commit"
try caught "address that a later commit has deleted" "echo '$address' >a.txt && $commit && echo x >a.txt && $commit"
try caught "address in the message of a commit" "echo x >a.txt && git add . && git commit -qm 'thanks to $address'"
try caught "address on another branch" "git switch -qc other && echo '$address' >a.txt && $commit && git switch -q -"
try caught "somebody else as the author" "echo x >a.txt && git add . && git -c user.name=Someone commit -qm more"
for language in "" "env -u LANG -u LC_ALL -u LC_CTYPE" "env LC_ALL=C"; do
    try caught "private word ($language)" "echo 'the Zöldalma house' >a.txt && $commit" "$language"
    try caught "private word in other letters ($language)" "echo 'a ZÖLDALMA' >a.txt && $commit" "$language"
    try caught "private words in other letters, deleted since ($language)" "echo 'a piros KÖRTE' >a.txt && $commit && echo x >a.txt && $commit" "$language"
done
try caught "private word in the name of a file" "echo x >zöldalma.txt && $commit"
for network in "$internal" "10.""20.30.0/24" "10.""20.30" "172.""20.1.5" "192.""168.7.0/24" "::ffff:$internal" "fd12:""3456:789a::1"; do
    try caught "internal network $network" "echo 'the server is at $network.' >a.txt && $commit"
done
try caught "internal network that a later commit has deleted" "echo '$internal' >a.txt && $commit && echo x >a.txt && $commit"
try caught "internal network in the message of a commit" "echo x >a.txt && git add . && git commit -qm 'the server is $internal'"
try passes "networks of the documentation and for testing, whole private ranges, versions" "echo '192.0.2.7 198.51.100.0/24 203.0.113.9 198.18.2.0/24 2001:db8::1 10.0.0.0/8 172.16.0.0/12 192.168.0.0/16 v10.""20.30 1.10.""20.30' >a.txt && $commit"
try passes "an address in the list of packages" "echo '$address' >composer.lock && $commit"

[ "$failed" = 0 ] && echo "✓ bin/check-repo stops everything it should."
exit "$failed"
