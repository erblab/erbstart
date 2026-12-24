# Installing erbstart

For the person who looks after the server. Everything here is typed into a terminal on the server, as `root` (or after `sudo -i`).

| | With Docker (recommended) | From the ZIP |
|---|---|---|
| What you need | a computer with [Docker](https://docs.docker.com/engine/install/) | Apache or nginx, PHP 8.4 or newer; tried on Debian 13 |
| Processor | 64-bit Intel or AMD (amd64), or ARM (arm64) | any |

Nothing else is needed: no database server, no scheduled job, no internet access for the visitors.

**The server should run Linux.** With Docker Desktop on Windows or Mac the program cannot see the visitors' addresses, so it cannot tell which unit they belong to. For a trial, or for a single unit, that is good enough.

**Use `https` if others log in over the network too.** The program itself answers over `http`, and there passwords travel unencrypted. For `https` put a [reverse proxy](#behind-a-reverse-proxy) in front of it.

**Where your data is.** Everything of yours is in one folder, `/var/lib/erbstart`: the database with the links, the users and the logo, the settings, the ready-made pages and the backups. A new version never overwrites it.

- [With Docker](#with-docker): [install](#install-with-docker), [update](#update-with-docker), [backup](#backup-with-docker), [restore](#restore-with-docker), [password](#forgotten-password-with-docker), [another language](#another-language-with-docker), [remove](#remove-with-docker)
- [From the ZIP](#from-the-zip): [install](#install-from-the-zip), [update](#update-from-the-zip), [backup](#backup-with-the-zip), [restore](#restore-with-the-zip), [password](#forgotten-password-with-the-zip), [another language](#another-language-with-the-zip), [remove](#remove-with-the-zip)
- [Behind a reverse proxy](#behind-a-reverse-proxy) · [If something is wrong](#if-something-is-wrong)

---

## With Docker

### Install with Docker

**1.** Make a folder for it:

```bash
mkdir -p /srv/erbstart
cd /srv/erbstart
```

The name of the folder matters: Docker names the place of your data after it. If you rename the folder later, the program starts empty; your data is still there, and comes back with the old name. For a second copy on the same computer use a folder with another name.

**2.** In this folder make a file with the name `compose.yml` and with this content. Set the language and the time zone to yours. If another program uses port 80, write another number in place of the first `80`, for example `"8080:80"`. The same file can be downloaded from the [latest release](https://github.com/erblab/erbstart/releases/latest) too.

```yaml
# erbstart with Docker, reached directly. The guide: docs/en/installation.md
services:
  erbstart:
    image: ghcr.io/erblab/erbstart:0.8.0
    restart: unless-stopped
    ports:
      - "80:80"
    environment:
      # Language of the start page and of the login: en or hu.
      APP_LOCALE: en
      # For the days of the messages and the times on the screens.
      APP_DISPLAY_TIMEZONE: Europe/Budapest
    volumes:
      - data:/var/lib/erbstart
    cap_drop: [ALL]
    security_opt: ["no-new-privileges:true"]

volumes:
  data:
```

**3.** Start it. The first time this takes a minute or two.

```bash
docker compose up -d --wait
```

**4.** Make the first admin. It asks for a user name, a name and a password of at least 14 characters. This is the only way to make the first one; the web page never offers it.

```bash
docker compose exec erbstart php artisan erbstart:admin
```

**5.** Open the address of the server in a browser, for example `http://192.0.2.5`. If you have changed the port in step 2, it belongs to the address: `http://192.0.2.5:8080`. The start page is still empty. The small person icon at the bottom right leads to the editor. What to do there: [handbook for admins](admin.md).

### Update with Docker

**1.** In `/srv/erbstart/compose.yml` write the number of the new version at the end of the line `image:`.

**2.** Then:

```bash
cd /srv/erbstart
docker compose pull
docker compose up -d --wait
docker compose logs
```

The last command shows what has happened. It is good if you see `erbstart … is ready.` The program has made a backup before the update, by itself.

**If the update did not succeed,** the log tells the reason, your data is the same as before, and the start page goes on working; only the editor is closed. Write the previous number back into `compose.yml` and run `docker compose up -d --wait` again.

**Back to the previous version later:** write the previous number into `compose.yml`, run `docker compose up -d --wait`, then [restore](#restore-with-docker) the backup made before the update. What was changed since is lost.

### Backup with Docker

```bash
cd /srv/erbstart
docker compose exec erbstart php artisan erbstart:backup
```

A backup is a single file with everything in it: links, look, users, log. It can be made while the program is running. Copy the backups to another computer too:

```bash
docker compose cp erbstart:/var/lib/erbstart/backups .
```

They have the password hashes in them, so keep them where only you can read them. The program does not delete old backups.

### Restore with Docker

```bash
cd /srv/erbstart
docker compose exec erbstart php artisan erbstart:restore
```

It lists the backups there are, and asks before changing anything. The present state is saved first. Afterwards everybody has to log in again.

**A backup from another computer** has to be put among the others first. Write its name in place of `NAME`, twice:

```bash
docker compose exec -T erbstart sh -c 'cat > /var/lib/erbstart/backups/NAME.sqlite' < NAME.sqlite
```

### Forgotten password with Docker

Another admin can give a new one in the editor (Users). If there is no other admin, use the same user name here:

```bash
cd /srv/erbstart
docker compose exec erbstart php artisan erbstart:admin
```

### Another language with Docker

A language is a single file. Get the English one, for example for German:

```bash
cd /srv/erbstart
docker compose exec -T erbstart cat lang/en.json > de.json
```

Translate the right side of each line in `de.json`, and leave the words that start with a colon (`:name`) as they are. Then put it in its place; from then on it can be chosen in the editor, under Look and Language. What is not translated yet appears in English.

```bash
docker compose exec -T erbstart sh -c 'mkdir -p /var/lib/erbstart/lang && cat > /var/lib/erbstart/lang/de.json' < de.json
```

### Remove with Docker

This deletes everything for good: the links, the users and the backups, also those that you have copied into this folder. If you want to keep a backup, copy it to another computer first.

```bash
cd /srv/erbstart
docker compose down -v --rmi all
cd ..
rm -r /srv/erbstart
```

Without `-v` the data stays, and is there again if you install it in a folder with the same name.

---

## From the ZIP

### Install from the ZIP

**1.** The web server and PHP. With **Apache**:

```bash
apt update
apt install -y unzip apache2 libapache2-mod-php php-cli php-sqlite3 php-intl php-mbstring php-xml
```

With **nginx**:

```bash
apt update
apt install -y unzip nginx php-fpm php-cli php-sqlite3 php-intl php-mbstring php-xml
```

**2.** Download `erbstart-0.8.0.zip` and `SHA256SUMS` from the [releases](https://github.com/erblab/erbstart/releases) into the folder `/root`. Then check it, unpack it, and make the folder of the data:

```bash
cd /root
sha256sum -c SHA256SUMS
unzip -q erbstart-0.8.0.zip -d /var/www
chown -R www-data:www-data /var/www/erbstart/storage
install -d -o www-data -g www-data -m 750 /var/lib/erbstart
```

**3.** Set it up:

```bash
cd /var/www/erbstart
runuser -u www-data -- php artisan erbstart:update
```

**4.** Put it on the web. Only the folder `public` may be there, and these ready-made files take care of it. They replace the sample page of the web server; if other sites run on it too, leave out the line with `default`, and write your own address into the new file (`ServerName` or `server_name`).

With **Apache**:

```bash
cp install/apache.conf /etc/apache2/sites-available/erbstart.conf
a2enmod rewrite
a2dissite 000-default
a2ensite erbstart
systemctl restart apache2
```

With **nginx**:

```bash
cp install/nginx.conf /etc/nginx/sites-available/erbstart
ln -s ../sites-available/erbstart /etc/nginx/sites-enabled/erbstart
rm /etc/nginx/sites-enabled/default
systemctl restart nginx
```

**5.** Language and time zone: in the file `/var/lib/erbstart/settings.env` take away the `#` before `APP_LOCALE` and `APP_DISPLAY_TIMEZONE`, and set them. It counts from the next visit on.

**6.** Make the first admin. It asks for a user name, a name and a password of at least 14 characters. This is the only way to make the first one; the web page never offers it.

```bash
cd /var/www/erbstart
runuser -u www-data -- php artisan erbstart:admin
```

**7.** Open the address of the server in a browser, for example `http://192.0.2.5`. The start page is still empty. The small person icon at the bottom right leads to the editor. What to do there: [handbook for admins](admin.md).

### Update from the ZIP

**1.** Download the new ZIP and the new `SHA256SUMS` into `/root`, in place of the old ones.

**2.** Put the new version into the place of the old one. The old one stays next to it as `erbstart-old`. Write the number of the new version into the third line.

```bash
cd /root
sha256sum -c SHA256SUMS
unzip -q erbstart-0.8.0.zip -d /var/www/erbstart-new
chown -R www-data:www-data /var/www/erbstart-new/erbstart/storage
rm -rf /var/www/erbstart-old
mv /var/www/erbstart /var/www/erbstart-old
mv /var/www/erbstart-new/erbstart /var/www/erbstart
rmdir /var/www/erbstart-new
```

**3.** Let the web server notice it. With **Apache**:

```bash
systemctl reload apache2
```

With **nginx**:

```bash
systemctl reload 'php*-fpm.service'
```

**4.** Update the database. The program makes a backup before it, by itself.

```bash
cd /var/www/erbstart
runuser -u www-data -- php artisan erbstart:update
```

It is good if you see `erbstart … is ready.` Until then the editor is closed, but the start page works all the time.

**If the update did not succeed,** the command tells the reason, and your data is the same as before. Put the previous version back:

```bash
mv /var/www/erbstart /var/www/erbstart-failed
mv /var/www/erbstart-old /var/www/erbstart
```

Then repeat step 3.

**Back to the previous version later:** the same two lines and step 3, then [restore](#restore-with-the-zip) the backup made before the update. What was changed since is lost.

### Backup with the ZIP

```bash
cd /var/www/erbstart
runuser -u www-data -- php artisan erbstart:backup
```

A backup is a single file with everything in it: links, look, users, log. It can be made while the program is running. The files are in `/var/lib/erbstart/backups`; copy them to another computer too. They have the password hashes in them, so keep them where only you can read them. The program does not delete old backups.

### Restore with the ZIP

```bash
cd /var/www/erbstart
runuser -u www-data -- php artisan erbstart:restore
```

It lists the backups there are, and asks before changing anything. The present state is saved first. Afterwards everybody has to log in again.

**A backup from another computer** has to be put among the others first. Write its name in place of `NAME`:

```bash
install -o www-data -g www-data -m 600 NAME.sqlite /var/lib/erbstart/backups/
```

### Forgotten password with the ZIP

Another admin can give a new one in the editor (Users). If there is no other admin, use the same user name here:

```bash
cd /var/www/erbstart
runuser -u www-data -- php artisan erbstart:admin
```

### Another language with the ZIP

A language is a single file. Make a copy of the English one, for example for German:

```bash
install -d -o www-data -g www-data /var/lib/erbstart/lang
cp /var/www/erbstart/lang/en.json /var/lib/erbstart/lang/de.json
```

Translate the right side of each line in it, and leave the words that start with a colon (`:name`) as they are. It can be chosen in the editor at once, under Look and Language. What is not translated yet appears in English.

### Remove with the ZIP

This deletes everything for good: the links, the users and the backups. If you want to keep a backup, copy it to another computer first.

With **Apache**:

```bash
a2dissite erbstart
rm /etc/apache2/sites-available/erbstart.conf
systemctl restart apache2
```

With **nginx**:

```bash
rm /etc/nginx/sites-enabled/erbstart /etc/nginx/sites-available/erbstart
systemctl restart nginx
```

Then the program and its data:

```bash
rm -rf /var/www/erbstart /var/www/erbstart-old /var/www/erbstart-failed /var/lib/erbstart
```

---

## Behind a reverse proxy

A reverse proxy (Traefik, Caddy, nginx) stands between the visitors and the program, usually because of `https`. The program then sees the address of the proxy in place of the visitor's, so it has to be told whom to believe.

**1. The proxy has to pass on the visitor's address.** Traefik and Caddy do it by themselves. In nginx these lines are needed next to `proxy_pass`:

```nginx
proxy_set_header Host $http_host;
proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
proxy_set_header X-Forwarded-Proto $scheme;
```

**2. The address of the proxy goes into `TRUSTED_PROXIES`.** You find it out like this: log in to the editor through the proxy and open Network check. It tells that there is a proxy that is not listed, and writes out what to set.

- With Docker, write it into `compose.yml` under `environment:`, then run `docker compose up -d --wait`.
- With the ZIP, write it into `/var/lib/erbstart/settings.env`.

Several addresses are separated by commas, and a network can be written too (`192.0.2.0/24`). Never write the visitors' own network here, because then anyone there could claim to be somewhere else.

**3. Look at Network check again.** Now it has to show the address of your own computer.

**With Traefik in Docker** use this `compose.yml` in place of the one above. Write in your own address, the name of the network of your Traefik (here `proxy`), and its range, which this command tells: `docker network inspect proxy --format '{{range .IPAM.Config}}{{.Subnet}} {{end}}'`

```yaml
# erbstart with Docker, behind a Traefik that is running already. The guide: docs/en/installation.md
services:
  erbstart:
    image: ghcr.io/erblab/erbstart:0.8.0
    restart: unless-stopped
    environment:
      # Language of the start page and of the login: en or hu.
      APP_LOCALE: en
      # For the days of the messages and the times on the screens.
      APP_DISPLAY_TIMEZONE: Europe/Budapest
      # The network of the proxy. Only what comes from there is believed about the visitor's address.
      TRUSTED_PROXIES: 192.0.2.0/24
    volumes:
      - data:/var/lib/erbstart
    networks: [proxy]
    labels:
      traefik.enable: "true"
      traefik.http.routers.erbstart.rule: Host(`start.example.com`)
      traefik.http.routers.erbstart.entrypoints: websecure
      traefik.http.routers.erbstart.tls: "true"
      traefik.http.services.erbstart.loadbalancer.server.port: "80"
    cap_drop: [ALL]
    security_opt: ["no-new-privileges:true"]

networks:
  proxy:
    external: true

volumes:
  data:
```

## If something is wrong

| What you see | What to do |
|---|---|
| "The editor is closed for now" | The database does not belong to this version yet. Docker: `docker compose logs` tells why. ZIP: run `erbstart:update` as above. |
| `The folder /var/lib/erbstart is missing, or the program cannot write it` | The folder has to belong to the user named there. If you use a folder of your own in `compose.yml` in place of the volume `data`: `chown 33:33 <folder>`. |
| Everybody gets the page for choosing or the message that there is no start page, or everybody the same unit | Open Network check in the editor. If it shows the proxy's address: [Behind a reverse proxy](#behind-a-reverse-proxy). If it shows an inner address of Docker: with Docker Desktop on Windows or Mac the program cannot see the visitors' addresses; use Linux. |
| Locked out after many wrong passwords | Wait 15 minutes, or run `php artisan cache:clear` the same way as the other commands. |
| Something else | Docker: `docker compose logs`. ZIP: the files in `/var/www/erbstart/storage/logs`, and the log of the web server. |
