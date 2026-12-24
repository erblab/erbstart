#!/usr/bin/env python3
"""Installs a package on a clean computer, only with the commands of docs/en/installation.md, then updates it.

Usage: tests/packages/probe.py docker|apache|nginx      after bin/build-release

The computer is a throwaway container: a Debian 13 with nothing on it, or one that has Docker and nothing else. The
commands are read out of the guide and run as they stand, so what is missing from the guide fails here. Then come a new
version, a faulty one, one killed in the middle, putting back a backup, and in the end removing it all. The content is invented.
"""
import json, os, pathlib, pty, re, secrets, select, signal, subprocess, sys, tempfile, time, urllib.error, urllib.request

ROOT = pathlib.Path(__file__).resolve().parents[2]
GUIDE = (ROOT / 'docs/en/installation.md').read_text()
VERSION = (ROOT / 'VERSION').read_text().strip()
KIND = sys.argv[1] if len(sys.argv) == 2 else ''
if KIND not in ('docker', 'apache', 'nginx'):
    sys.exit(__doc__)
NAME = f'erbstart-probe-{KIND}-{os.getpid()}'
IMAGE = 'ghcr.io/erblab/erbstart'
TRAEFIK = 'traefik:v3.8'
LOGO = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
START, failed = time.time(), []


def sh(*command, check=True, **more):
    done = subprocess.run(command, text=True, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, **more)
    if check and done.returncode:
        raise SystemExit(f'✗ {" ".join(command)[:300]}\n{done.stdout[-3000:]}')
    return done


def check(what, is_good, more=''):
    print(f'{time.time() - START:4.0f} s {"✓" if is_good else "✗"} {what}{"" if is_good else ": " + str(more)[-1500:]}', flush=True)
    if not is_good:
        failed.append(what)


def commands(heading, after=None):
    """The bash blocks under a heading; of those "With **Apache**" or "With **nginx**" only the right ones.

    A paragraph that starts with bold words is a case of its own: its blocks only count if "after" asks for them."""
    blocks, server, case, lines = [], None, None, GUIDE.split(f'\n### {heading}\n')[1].split('\n')
    while lines:
        line = lines.pop(0)
        if line.startswith('```'):
            block = []
            while (inner := lines.pop(0)) != '```':
                block.append(inner)
            if line == '```bash' and server in (None, KIND) and case == after:
                blocks.append('\n'.join(block))
            server = None
        elif line.startswith('#'):
            break
        elif found := re.search(r'With \*\*(Apache|nginx)\*\*:', line):
            server = found.group(1).lower()
        elif re.match(r'\*\*\d+\.\*\*', line):
            case = None
        elif found := re.match(r'\*\*([A-Z][^*]+)\*\*', line):
            case = found.group(1).rstrip(',:')
    if not blocks:
        raise SystemExit(f'✗ the guide has no command under "{heading}" / {after}')
    return blocks


def on(script, check=True, **more):
    return sh('docker', 'exec', *(['-i'] if 'input' in more or 'stdin' in more else []), NAME, 'sh', '-ec', script, check=check, **more)


def follow(blocks, version=VERSION, check=True):
    """Runs the commands of the guide on the computer, in one terminal, so the folder stays the same between them."""
    # Not in a registry yet, so the image is put on the computer beforehand.
    done = on('\n'.join(blocks).replace('docker compose pull\n', '').replace(VERSION, version), check=check)
    return done.stdout


def talk(block, *answers):
    """Runs a command of the guide that asks questions; each answer is (part of the question, keys)."""
    process, terminal = pty.fork()
    if process == 0:
        os.execvp('docker', ['docker', 'exec', '-it', NAME, 'sh', '-ec', block])
    seen, waiting, end = '', list(answers), time.time() + 60
    while time.time() < end:
        if select.select([terminal], [], [], 0.3)[0]:
            try:
                data = os.read(terminal, 65536)
            except OSError:
                break
            if not data:
                break
            seen += re.sub(r'\x1b\[[0-9;?]*[A-Za-z]', '', data.decode(errors='replace'))
        elif waiting and waiting[0][0] in seen:
            question, keys = waiting.pop(0)
            seen = seen.split(question)[-1]
            for key in keys:
                os.write(terminal, key.encode())
                time.sleep(0.05)
    else:
        os.kill(process, signal.SIGKILL)
    return os.waitstatus_to_exitcode(os.waitpid(process, 0)[1]) == 0 and not waiting, seen


def get(path, address=None, headers={}):
    try:
        with urllib.request.urlopen(urllib.request.Request((address or ADDRESS) + path, headers=headers), timeout=20) as answer:
            return answer.status, answer.read().decode()
    except urllib.error.HTTPError as error:
        return error.code, error.read().decode()
    except OSError as error:
        return 0, str(error)


def wait_for(what, seconds=60):
    end = time.time() + seconds
    while time.time() < end:
        if what():
            return True
        time.sleep(0.3)
    return False


APP = 'cd /srv/erbstart; docker compose exec -T erbstart ' if KIND == 'docker' else 'cd /var/www/erbstart; runuser -u www-data -- '
TINKER = APP + 'env HOME=/tmp php artisan tinker --execute "$(cat)"'


def tinker(code):
    return on(TINKER, input=code).stdout.strip()


def state():
    """Every row that somebody has put in, and the settings file."""
    return json.loads(tinker('''
        foreach (["units", "unit_networks", "categories", "links", "link_unit", "badges", "quick_links", "footer_links", "messages", "settings", "users", "audit_logs"] as $table) {
            $rows[$table] = DB::table($table)->orderBy("id")->get()->map(fn ($row) => array_diff_key((array) $row, ["probe" => 0]))->all();
        }
        $rows["key"] = config("app.key"); $rows["file"] = file_get_contents("/var/lib/erbstart/settings.env");
        echo json_encode($rows);'''))


def backups():
    return on(APP + 'ls /var/lib/erbstart/backups', check=False).stdout.split()


STEP = '<?php use Illuminate\\Database\\Migrations\\Migration; use Illuminate\\Support\\Facades\\DB; use Illuminate\\Support\\Facades\\Schema; return new class extends Migration { public function up(): void { %s } };'
ADD = "Schema::table('links', fn ($table) => $table->string('probe')->default('new'));"


def new_version(version, steps):
    """A package that differs from the built one in its number and in steps for the database."""
    folder = pathlib.Path(TEMP) / version
    (folder / 'erbstart/database/migrations').mkdir(parents=True)
    (folder / 'erbstart/VERSION').write_text(version)
    for name, code in steps.items():
        (folder / f'erbstart/database/migrations/{name}.php').write_text(STEP % code)
    if KIND == 'docker':
        (folder / 'Dockerfile').write_text(f'FROM erbstart:{VERSION}\nCOPY erbstart /var/www/html\n')
        sh('docker', 'build', '-q', '-t', f'{IMAGE}:{version}', str(folder))
        put_image(version)
        sh('docker', 'rmi', f'{IMAGE}:{version}')
    else:
        sh('cp', str(ROOT / f'dist/erbstart-{VERSION}.zip'), str(folder / f'erbstart-{version}.zip'))
        sh('zip', '-qr', f'erbstart-{version}.zip', 'erbstart', cwd=folder)
        (folder / 'SHA256SUMS').write_text(sh('shasum', '-a', '256', f'erbstart-{version}.zip', cwd=folder).stdout)
        put_zip(folder, version)


def put_image(version):
    save = subprocess.Popen(['docker', 'save', f'{IMAGE}:{version}'], stdout=subprocess.PIPE)
    on('docker load -q', stdin=save.stdout)


def put_zip(folder, version):
    for file in (f'erbstart-{version}.zip', 'SHA256SUMS'):
        sh('docker', 'cp', str(folder / file), f'{NAME}:/root/{file}')


def update(version, check=True):
    if KIND == 'docker':
        # "Write the number of the new version at the end of the line image:"
        on(f"sed -i 's|^    image: .*|    image: {IMAGE}:{version}|' /srv/erbstart/compose.yml")
    return follow(commands('Update with Docker' if KIND == 'docker' else 'Update from the ZIP'), version, check)


def go_back(version):
    if KIND == 'docker':
        on(f"sed -i 's|^    image: .*|    image: {IMAGE}:{version}|' /srv/erbstart/compose.yml; cd /srv/erbstart; docker compose up -d --wait")
    else:
        follow(commands('Update from the ZIP', 'If the update did not succeed'))
        follow([commands('Update from the ZIP')[1]])


def install():
    if KIND == 'docker':
        sh('docker', 'run', '-d', '--privileged', '--name', NAME, '-p', '127.0.0.1::80', 'docker:29-dind')
        wait_for(lambda: on('docker info', check=False).returncode == 0) or sys.exit('✗ Docker does not start')
        sh('docker', 'pull', '-q', TRAEFIK)
        sh('docker', 'tag', f'erbstart:{VERSION}', f'{IMAGE}:{VERSION}')
        put_image(VERSION)
        blocks = commands('Install with Docker')
        follow(blocks[:1])
        # "In this folder make a file with the name compose.yml and with this content"
        on('cat > /srv/erbstart/compose.yml', input=re.search(r'### Install with Docker.*?```yaml\n(.*?)```', GUIDE, re.S).group(1))
        follow(['cd /srv/erbstart\n' + blocks[1]])
        return 'cd /srv/erbstart\n' + blocks[2]
    sh('docker', 'build', '-q', '-t', 'erbstart-probe-debian', '-f', str(ROOT / 'tests/packages/debian.Dockerfile'), str(ROOT / 'tests/packages'))
    sh('docker', 'run', '-d', '--privileged', '--tmpfs', '/run', '--tmpfs', '/run/lock', '--name', NAME, '-p', '127.0.0.1::80', '-p', '127.0.0.1::8088', 'erbstart-probe-debian')
    wait_for(lambda: on('systemctl is-system-running', check=False).stdout.strip() in ('running', 'degraded')) or sys.exit('✗ Debian does not start')
    put_zip(ROOT / 'dist', VERSION)
    blocks = commands('Install from the ZIP')
    follow(blocks[:4])
    return blocks[4]


def probe():
    global ADDRESS
    admin = install()
    ADDRESS = 'http://' + sh('docker', 'port', NAME, '80').stdout.split()[0]
    check('installed by the guide, the empty start page is there', get('/')[0] == 200, get('/'))

    password = secrets.token_urlsafe(18)
    done, seen = talk(admin, ('User name', ['keeper', '\r']), ('Name', ['Sample Keeper', '\r']), ('Password (at least', [password, '\r']), ('Password again', [password, '\r']))
    check('the first admin is made by the guide', done and tinker('echo App\\Models\\User::where("role", "admin")->count();') == '1', seen)
    on(APP + 'php artisan erbstart:sample-legacy /tmp/sample.json; ' + APP + 'php artisan erbstart:import-legacy /tmp/sample.json --save')
    tinker(f'App\\Models\\Setting::current()->update(["logo" => "{LOGO}", "title" => "Probe"]);')
    check('content appears at once', 'Red workshop' in get('/rw')[1] and LOGO in get('/rw')[1])
    check('login page', get('/admin/login')[0] == 200)
    # Not port 80, so whatever forgets the port shows here: such a page has no style and nobody can log in on it.
    check('the login page leads back to the same address and port', leads_back(ADDRESS), re.findall(r'data-update-uri="[^"]*"', get('/admin/login')[1]))
    from_another_computer('before there has been any backup here')
    done = sh(str(ROOT / 'tests/web-root.sh'), ADDRESS, check=False)
    check('nothing but the public folder is on the web', done.returncode == 0, done.stdout)
    rights = on(APP + "stat -c '%a %U' /var/lib/erbstart/erbstart.sqlite /var/lib/erbstart/settings.env").stdout.split('\n')[:2]
    check('nobody else can read the database and the settings', rights == ['600 www-data'] * 2, rights)
    inside = on(APP + "sh -c 'touch /var/www/html/public/x /var/www/erbstart/public/x app/x 2>&1; id -u'", check=False).stdout
    check('the web server cannot change the program and is not root', '33' in inside.split() and inside.count('Permission denied') >= 1 and get('/x')[0] == 404, inside)
    if KIND != 'docker':
        done = on('cd /var/www/erbstart; php artisan erbstart:update', check=False)
        check('root is told how to run a command', done.returncode == 1 and 'runuser -u www-data -- php artisan erbstart:update' in re.sub(r'\s+', ' ', done.stdout), done.stdout)

    follow(commands('Another language with Docker' if KIND == 'docker' else 'Another language with the ZIP'))
    # Between two steps of the guide "translate it": with Docker the file is on the computer already, so it goes in once more.
    language = '/var/lib/erbstart/lang/de.json'
    tinker(f'file_put_contents("{language}", str_replace(\'"Search": "Search"\', \'"Search": "Suchen"\', file_get_contents("{language}")));') if KIND == 'docker' else on(f"sed -i 's/\"Search\": \"Search\"/\"Search\": \"Suchen\"/' {language}")
    check('a language of the installation', tinker('echo implode(",", App\\Support\\Languages::available()), __("Search", locale: "de");') == 'de,en,huSuchen')

    before = state()
    new_version('99.0.1', {'2099_01_01_000001_a': ADD})
    output = update('99.0.1')
    check('new version by the guide', wait_for(lambda: tinker('echo App\\Support\\Version::current(), Schema::hasColumn("links", "probe") ? "+" : "-";') == '99.0.1+', 15), output)
    check('links, users, logo, settings and log are the same', state() == before)
    check('a backup was made before it', len(backups()) == 1, backups())
    check('the own language is still there', tinker('echo __("Search", locale: "de");') == 'Suchen')
    check('the page and the editor are there', 'Red workshop' in get('/rw')[1] and get('/admin/login')[0] == 200)

    new_version('99.0.2', {'2099_01_01_000001_a': ADD, '2099_01_01_000002_b': "DB::table('links')->update(['name' => 'spoiled']);", '2099_01_01_000003_c': "throw new RuntimeException('faulty step');"})
    output = update('99.0.2', check=False)
    if KIND == 'docker':
        # The update runs next to the start page, so on a slow computer its last word can come a moment later.
        # All of the log, which began with this version: what the program says and the details of the fault come on two
        # channels, and Docker may put either of them first.
        wait_for(lambda: 'It is the same as before.' in re.sub(r'\s+', ' ', on('cd /srv/erbstart; docker compose logs').stdout), 20)
        output = on('cd /srv/erbstart; docker compose logs').stdout
    check('faulty version: the reason is told', 'It is the same as before.' in re.sub(r'\s+', ' ', output) and 'faulty step' in output, output)
    check('the data is the same', state() == before)
    check('the start page is there, the editor is closed', 'Red workshop' in get('/rw')[1] and get('/admin/login')[0] == 503, get('/admin/login')[0])
    go_back('99.0.1')
    check('back to the previous version by the guide', state() == before and get('/admin/login')[0] == 200, get('/admin/login')[0])

    new_version('99.0.3', {'2099_01_01_000001_a': ADD, '2099_01_01_000002_b': "DB::table('links')->update(['name' => 'spoiled']); sleep(120);"})
    if KIND == 'docker':
        on(f"sed -i 's|^    image: .*|    image: {IMAGE}:99.0.3|' /srv/erbstart/compose.yml; cd /srv/erbstart; docker compose up -d")
    else:
        follow(commands('Update from the ZIP')[:2], '99.0.3')
        subprocess.Popen(['docker', 'exec', NAME, 'sh', '-c', commands('Update from the ZIP')[2]], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    time.sleep(6)
    check('during an update the start page is there, the editor is closed', 'Red workshop' in get('/rw')[1] and get('/admin/login')[0] == 503, get('/admin/login')[0])
    running = on('ps ax' if KIND != 'docker' else 'ps -o args', check=False).stdout.count('erbstart:update')
    on('cd /srv/erbstart; docker compose kill' if KIND == 'docker' else "pkill -9 -f 'artisan erbstart:update'", check=False)
    go_back('99.0.1')
    check('killed in the middle of an update: the data is the same', running > 0 and state() == before, running)
    check('and the previous version goes on', get('/admin/login')[0] == 200 and 'Red workshop' in get('/rw')[1])

    tinker('App\\Models\\Link::first()->delete(); App\\Models\\Unit::where("slug", "rw")->first()->update(["name" => "Lost"]);')
    check('something is spoiled', 'Red workshop' not in get('/rw')[1])
    oldest = len(backups()) - 1
    done, seen = talk(commands('Restore with Docker' if KIND == 'docker' else 'Restore with the ZIP')[0], ('Which one?', ['\x1b[B'] * oldest + ['\r']), ('Do you want to go on?', ['y', '\r']))
    after = state()
    check('a backup is put back by the guide', done and {k: v for k, v in after.items() if k != 'audit_logs'} == {k: v for k, v in before.items() if k != 'audit_logs'} and 'Red workshop' in get('/rw')[1], seen)
    follow(commands('Backup with Docker' if KIND == 'docker' else 'Backup with the ZIP'))

    from_another_computer('later too')
    if KIND == 'nginx':
        behind_nginx()

    if KIND == 'docker':
        behind_traefik()

    removed()


def leads_back(address, headers={}):
    """Whether the styles, the scripts and the requests of the login page go to the address that the visitor has opened."""
    page = get('/admin/login', address, headers)[1]
    # The two links of the line at the bottom are only there to be clicked.
    page = re.sub(r'<a href="https://(?:start\.)?erb\.hu" target="_blank"', '<a', page)
    own = re.findall(r'(?:href|src|data-update-uri)="(https?://[^/"]+)', page)
    return len(own) > 3 and set(own) == {address}


def from_another_computer(when):
    """A backup brought from elsewhere is put among the others by the guide, and put back. Afterwards all is as before."""
    before, folder = state(), '/var/lib/erbstart'
    there = backups()
    on(APP + 'php artisan erbstart:backup /tmp/moved.sqlite')
    source = 'cd /srv/erbstart; docker compose exec -T erbstart cat /tmp/moved.sqlite' if KIND == 'docker' else 'cd /root; cat /tmp/moved.sqlite'
    put = commands('Restore with Docker' if KIND == 'docker' else 'Restore with the ZIP', 'A backup from another computer')[0].replace('NAME', 'moved')
    done = on(f'{source} > moved.sqlite; {put}', check=False)
    if done.returncode == 0:
        done = on(APP + 'php artisan erbstart:restore moved.sqlite --force', check=False)
    after = state()
    check(f'a backup from another computer can be put back, {when}', done.returncode == 0 and all(after[part] == before[part] for part in after if part != 'audit_logs'), done.stdout)
    # What this has made would be in the way of the counting later.
    for file in ['/tmp/moved.sqlite'] + [f'{folder}/backups/{name}' for name in backups() if name not in there]:
        on(f'{APP}rm -f {file}')


def behind_nginx():
    """An nginx proxy on another port with the lines of the guide, in front of the installation."""
    lines = re.search(r'```nginx\n(.*?)```', GUIDE, re.S).group(1)
    on('cat > /etc/nginx/conf.d/proxy.conf; nginx -s reload', input=f'server {{ listen 8088; location / {{ proxy_pass http://127.0.0.1:80; {lines} }} }}')
    on('echo TRUSTED_PROXIES=127.0.0.1 >> /var/lib/erbstart/settings.env')
    address = 'http://' + sh('docker', 'port', NAME, '8088').stdout.split()[0]
    wait_for(lambda: get('/', address)[0] == 200, 10)
    check('behind an nginx proxy on another port the login page works by the lines of the guide', leads_back(address), re.findall(r'data-update-uri="[^"]*"', get('/admin/login', address)[1]))
    check('and a visitor cannot send another address along', leads_back(address, {'X-Forwarded-Host': 'evil.example.org', 'X-Forwarded-Port': '99'}))


def behind_traefik():
    """The sample for Traefik as it stands in the guide, with a visitor on a network of a unit."""
    save = subprocess.Popen(['docker', 'save', TRAEFIK], stdout=subprocess.PIPE)
    on('docker load -q', stdin=save.stdout)
    on('cd /srv/erbstart; docker compose down; docker network create --subnet 192.0.2.0/24 proxy; docker network create --subnet 203.0.113.0/24 visitors')
    on(f'docker create --name traefik --network proxy -v /var/run/docker.sock:/var/run/docker.sock {TRAEFIK} --providers.docker=true --providers.docker.exposedbydefault=false --entrypoints.websecure.address=:443; '
       'docker network connect --ip 203.0.113.2 visitors traefik; docker start traefik')
    on('cat > /srv/erbstart/compose.yml', input=re.search(r'\*\*With Traefik in Docker\*\*.*?```yaml\n(.*?)```', GUIDE, re.S).group(1).replace(VERSION, '99.0.1'))
    on('cd /srv/erbstart; docker compose up -d --wait')
    visit = lambda path: on(f'docker run --rm --network visitors --entrypoint curl {IMAGE}:{VERSION} -sik --resolve start.example.com:443:203.0.113.2 https://start.example.com{path}', check=False).stdout
    check('behind Traefik by the sample of the guide the visitor gets the own unit', wait_for(lambda: 'Blue warehouse' in visit('/'), 20), visit('/'))
    check('and over https the cookie is only for https', re.search(r'(?i)set-cookie: erbstart-session=.*secure', visit('/admin/login')) is not None, visit('/admin/login')[:1500])


def removed():
    """Nothing is left of it, and what else runs there goes on."""
    follow(commands('Remove with Docker' if KIND == 'docker' else 'Remove with the ZIP'))
    if KIND == 'docker':
        left = on('docker ps -aq --filter name=erbstart; docker volume ls -q --filter name=erbstart; docker network ls -q --filter name=erbstart; ls -d /srv/erbstart', check=False).stdout
    else:
        left = on(f'ls -d /var/www/erbstart* /var/lib/erbstart /etc/{KIND}*/sites-*/erbstart* 2>/dev/null; systemctl is-active {KIND}{"2" if KIND == "apache" else ""} | grep -vx active', check=False).stdout
    check('it is removed by the guide', left.replace('ls: /srv/erbstart: No such file or directory', '').strip() == '' and 'erbstart' not in get('/')[1], left)


with tempfile.TemporaryDirectory() as TEMP:
    try:
        probe()
    finally:
        if not os.environ.get('KEEP'):
            sh('docker', 'rm', '-fv', NAME, check=False)
sys.exit(1 if failed else print(f'✓ The package holds ({KIND}).'))
