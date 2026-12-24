# Az erbstart telepítése

Annak szól, aki a szervert kezeli. Itt minden parancsot a szerver termináljába kell beírni, `root` felhasználóként (vagy `sudo -i` után).

| | Dockerrel (ajánlott) | ZIP-ből |
|---|---|---|
| Mi kell hozzá | egy gép [Dockerrel](https://docs.docker.com/engine/install/) | Apache vagy nginx, PHP 8.4 vagy újabb; Debian 13-on kipróbálva |
| Processzor | 64 bites Intel vagy AMD (amd64), illetve ARM (arm64) | bármelyik |

Más nem kell: sem adatbázis-szerver, sem ütemezett feladat, sem internet a látogatóknak.

**A szerveren Linux fusson.** A Docker Desktop alatt, Windowson és Macen a program nem látja a látogatók címét, így azt sem tudja, melyik részleghez tartoznak. Kipróbálni vagy egyetlen részleghez használni így is lehet.

**Ha mások is belépnek a hálózaton át, használj `https`-t.** A program maga `http`-n válaszol, ott pedig a jelszó titkosítatlanul utazik. A `https`-hez tegyél elé egy [fordított proxyt](#fordított-proxy-mögött).

**Hol vannak az adataid.** Minden, ami a tiéd, egyetlen mappában van, `/var/lib/erbstart`: az adatbázis a linkekkel, a felhasználókkal és a logóval, a beállítások, a kész oldalak és a mentések. Új verzió ezt soha nem írja felül.

- [Dockerrel](#dockerrel): [telepítés](#telepítés-dockerrel), [frissítés](#frissítés-dockerrel), [mentés](#mentés-dockerrel), [visszaállítás](#visszaállítás-dockerrel), [jelszó](#elfelejtett-jelszó-dockerrel), [új nyelv](#új-nyelv-dockerrel), [eltávolítás](#eltávolítás-dockerrel)
- [ZIP-ből](#zip-ből): [telepítés](#telepítés-zip-ből), [frissítés](#frissítés-zip-ből), [mentés](#mentés-zip-esetén), [visszaállítás](#visszaállítás-zip-esetén), [jelszó](#elfelejtett-jelszó-zip-esetén), [új nyelv](#új-nyelv-zip-esetén), [eltávolítás](#eltávolítás-zip-esetén)
- [Fordított proxy mögött](#fordított-proxy-mögött) · [Ha valami nem jó](#ha-valami-nem-jó)

---

## Dockerrel

### Telepítés Dockerrel

**1.** Készíts neki egy mappát:

```bash
mkdir -p /srv/erbstart
cd /srv/erbstart
```

A mappa neve számít: a Docker erről nevezi el az adataid helyét. Ha később átnevezed a mappát, a program üresen indul; az adataid ilyenkor is megvannak, és a régi névvel újra előkerülnek. Ha ugyanazon a gépen második példányt is telepítesz, annak más nevű mappát adj.

**2.** Ebben a mappában hozz létre egy `compose.yml` nevű fájlt ezzel a tartalommal. Magyar kezdőlaphoz az `APP_LOCALE` értéke legyen `hu`, és állítsd be az időzónádat. Ha a 80-as portot más program használja, az első `80` helyére írj másik számot, például `"8080:80"`. Ugyanezt a fájlt a [legújabb kiadásnál](https://github.com/erblab/erbstart/releases/latest) is letöltheted.

```yaml
# erbstart with Docker, reached directly. The guide: docs/en/installation.md
services:
  erbstart:
    image: ghcr.io/erblab/erbstart:0.9.0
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

**3.** Indítsd el. Első alkalommal ez egy-két perc.

```bash
docker compose up -d --wait
```

**4.** Vedd fel az első admint. A parancs felhasználónevet, nevet és legalább 14 karakteres jelszót kér. Az elsőt csak így lehet felvenni, a weboldal soha nem kínálja fel.

```bash
docker compose exec erbstart php artisan erbstart:admin
```

**5.** Nyisd meg böngészőben a szerver címét, például `http://192.0.2.5`. Ha a 2. pontban másik portot adtál meg, az is kell a címbe: `http://192.0.2.5:8080`. A kezdőlap még üres. A jobb alsó sarokban lévő kis ember ikon vezet a szerkesztőbe. Hogy ott mi a teendő: [admin-kézikönyv](admin.md).

### Frissítés Dockerrel

**1.** A `/srv/erbstart/compose.yml` fájlban az `image:` sor végére írd be az új verzió számát.

**2.** Utána:

```bash
cd /srv/erbstart
docker compose pull
docker compose up -d --wait
docker compose logs
```

Az utolsó parancs megmutatja, mi történt. Akkor jó, ha ezt látod: `erbstart … is ready.`, magyar beállításnál `Az erbstart … használatra kész.` A frissítés előtt a program magától mentést készített.

**Ha a frissítés nem sikerült,** a naplóban ott az ok, az adataid ugyanolyanok, mint előtte, és a kezdőlap tovább működik; csak a szerkesztő van zárva. Írd vissza az előző számot a `compose.yml` fájlba, és futtasd újra: `docker compose up -d --wait`.

**Vissza az előző verzióra később:** írd be az előző számot a `compose.yml` fájlba, futtasd a `docker compose up -d --wait` parancsot, majd [állítsd vissza](#visszaállítás-dockerrel) a frissítés előtt készült mentést. Ami azóta változott, elvész.

### Mentés Dockerrel

```bash
cd /srv/erbstart
docker compose exec erbstart php artisan erbstart:backup
```

A mentés egyetlen fájl, minden benne van: linkek, arculat, felhasználók, napló. Futás közben is készíthető. A mentéseket másold át egy másik gépre is:

```bash
docker compose cp erbstart:/var/lib/erbstart/backups .
```

A jelszavak kivonata is benne van, ezért olyan helyen tartsd, ahol csak te olvashatod. A régi mentéseket a program nem törli.

### Visszaállítás Dockerrel

```bash
cd /srv/erbstart
docker compose exec erbstart php artisan erbstart:restore
```

Felsorolja a meglévő mentéseket, és módosítás előtt rákérdez. A mostani állapotot előbb elmenti. Utána mindenkinek újra be kell lépnie.

**Másik gépről hozott mentést** előbb a többi közé kell tenni. A `NAME` helyére mindkétszer a nevét írd:

```bash
docker compose exec -T erbstart sh -c 'cat > /var/lib/erbstart/backups/NAME.sqlite' < NAME.sqlite
```

### Elfelejtett jelszó Dockerrel

Egy másik admin a szerkesztőben új jelszót adhat (Felhasználók). Ha nincs másik admin, itt add meg ugyanazt a felhasználónevet:

```bash
cd /srv/erbstart
docker compose exec erbstart php artisan erbstart:admin
```

### Új nyelv Dockerrel

Egy nyelv egyetlen fájl. Vedd ki az angolt, például némethez:

```bash
cd /srv/erbstart
docker compose exec -T erbstart cat lang/en.json > de.json
```

A `de.json` minden sorában a jobb oldalt fordítsd le; a kettősponttal kezdődő szavak (`:name`) maradjanak változatlanok. Utána tedd a helyére; onnantól a szerkesztőben választható, az Arculat és a Nyelv menüpontban. Ami még nincs lefordítva, angolul jelenik meg.

```bash
docker compose exec -T erbstart sh -c 'mkdir -p /var/lib/erbstart/lang && cat > /var/lib/erbstart/lang/de.json' < de.json
```

### Eltávolítás Dockerrel

Ez mindent végleg töröl: a linkeket, a felhasználókat és a mentéseket, azokat is, amelyeket ebbe a mappába másoltál. Ha egy mentést meg akarsz tartani, előbb másold át egy másik gépre.

```bash
cd /srv/erbstart
docker compose down -v --rmi all
cd ..
rm -r /srv/erbstart
```

A `-v` nélkül az adatok megmaradnak, és ha ugyanilyen nevű mappába újra telepíted, megint ott lesznek.

---

## ZIP-ből

### Telepítés ZIP-ből

**1.** A webszerver és a PHP. **Apache** esetén:

```bash
apt update
apt install -y unzip apache2 libapache2-mod-php php-cli php-sqlite3 php-intl php-mbstring php-xml
```

**nginx** esetén:

```bash
apt update
apt install -y unzip nginx php-fpm php-cli php-sqlite3 php-intl php-mbstring php-xml
```

**2.** Töltsd le az `erbstart-0.9.0.zip` és a `SHA256SUMS` fájlt a [kiadások](https://github.com/erblab/erbstart/releases) közül a `/root` mappába. Utána ellenőrizd, csomagold ki, és készítsd el az adatok mappáját:

```bash
cd /root
sha256sum -c SHA256SUMS
unzip -q erbstart-0.9.0.zip -d /var/www
chown -R www-data:www-data /var/www/erbstart/storage
install -d -o www-data -g www-data -m 750 /var/lib/erbstart
```

**3.** Állítsd be:

```bash
cd /var/www/erbstart
runuser -u www-data -- php artisan erbstart:update
```

**4.** Tedd ki a webre. Csak a `public` mappa lehet kint, erről ezek a kész fájlok gondoskodnak. A webszerver mintaoldalát váltják le; ha más oldal is fut a szerveren, hagyd ki a `default` szót tartalmazó sort, és írd be a saját címedet az új fájlba (`ServerName` vagy `server_name`).

**Apache** esetén:

```bash
cp install/apache.conf /etc/apache2/sites-available/erbstart.conf
a2enmod rewrite
a2dissite 000-default
a2ensite erbstart
systemctl restart apache2
```

**nginx** esetén:

```bash
cp install/nginx.conf /etc/nginx/sites-available/erbstart
ln -s ../sites-available/erbstart /etc/nginx/sites-enabled/erbstart
rm /etc/nginx/sites-enabled/default
systemctl restart nginx
```

**5.** Nyelv és időzóna: a `/var/lib/erbstart/settings.env` fájlban vedd ki a `#` jelet az `APP_LOCALE` és az `APP_DISPLAY_TIMEZONE` elől, és állítsd be őket (magyarul: `APP_LOCALE=hu`). A következő megnyitástól érvényes.

**6.** Vedd fel az első admint. A parancs felhasználónevet, nevet és legalább 14 karakteres jelszót kér. Az elsőt csak így lehet felvenni, a weboldal soha nem kínálja fel.

```bash
cd /var/www/erbstart
runuser -u www-data -- php artisan erbstart:admin
```

**7.** Nyisd meg böngészőben a szerver címét, például `http://192.0.2.5`. A kezdőlap még üres. A jobb alsó sarokban lévő kis ember ikon vezet a szerkesztőbe. Hogy ott mi a teendő: [admin-kézikönyv](admin.md).

### Frissítés ZIP-ből

**1.** Töltsd le az új ZIP-et és az új `SHA256SUMS` fájlt a `/root` mappába, a régiek helyére.

**2.** Tedd az új verziót a régi helyére. A régi `erbstart-old` néven mellette marad. A harmadik sorba az új verzió számát írd.

```bash
cd /root
sha256sum -c SHA256SUMS
unzip -q erbstart-0.9.0.zip -d /var/www/erbstart-new
chown -R www-data:www-data /var/www/erbstart-new/erbstart/storage
rm -rf /var/www/erbstart-old
mv /var/www/erbstart /var/www/erbstart-old
mv /var/www/erbstart-new/erbstart /var/www/erbstart
rmdir /var/www/erbstart-new
```

**3.** Szólj róla a webszervernek. **Apache** esetén:

```bash
systemctl reload apache2
```

**nginx** esetén:

```bash
systemctl reload 'php*-fpm.service'
```

**4.** Frissítsd az adatbázist. A program előtte magától mentést készít.

```bash
cd /var/www/erbstart
runuser -u www-data -- php artisan erbstart:update
```

Akkor jó, ha ezt látod: `erbstart … is ready.`, magyar beállításnál `Az erbstart … használatra kész.` Addig a szerkesztő zárva van, de a kezdőlap végig működik.

**Ha a frissítés nem sikerült,** a parancs kiírja az okot, az adataid pedig ugyanolyanok, mint előtte. Tedd vissza az előző verziót:

```bash
mv /var/www/erbstart /var/www/erbstart-failed
mv /var/www/erbstart-old /var/www/erbstart
```

Utána ismételd meg a 3. lépést.

**Vissza az előző verzióra később:** ugyanez a két sor és a 3. lépés, majd [állítsd vissza](#visszaállítás-zip-esetén) a frissítés előtt készült mentést. Ami azóta változott, elvész.

### Mentés ZIP esetén

```bash
cd /var/www/erbstart
runuser -u www-data -- php artisan erbstart:backup
```

A mentés egyetlen fájl, minden benne van: linkek, arculat, felhasználók, napló. Futás közben is készíthető. A fájlok a `/var/lib/erbstart/backups` mappában vannak; másold át őket egy másik gépre is. A jelszavak kivonata is bennük van, ezért olyan helyen tartsd őket, ahol csak te olvashatod. A régi mentéseket a program nem törli.

### Visszaállítás ZIP esetén

```bash
cd /var/www/erbstart
runuser -u www-data -- php artisan erbstart:restore
```

Felsorolja a meglévő mentéseket, és módosítás előtt rákérdez. A mostani állapotot előbb elmenti. Utána mindenkinek újra be kell lépnie.

**Másik gépről hozott mentést** előbb a többi közé kell tenni. A `NAME` helyére a nevét írd:

```bash
install -o www-data -g www-data -m 600 NAME.sqlite /var/lib/erbstart/backups/
```

### Elfelejtett jelszó ZIP esetén

Egy másik admin a szerkesztőben új jelszót adhat (Felhasználók). Ha nincs másik admin, itt add meg ugyanazt a felhasználónevet:

```bash
cd /var/www/erbstart
runuser -u www-data -- php artisan erbstart:admin
```

### Új nyelv ZIP esetén

Egy nyelv egyetlen fájl. Készíts másolatot az angolról, például némethez:

```bash
install -d -o www-data -g www-data /var/lib/erbstart/lang
cp /var/www/erbstart/lang/en.json /var/lib/erbstart/lang/de.json
```

Minden sorban a jobb oldalt fordítsd le; a kettősponttal kezdődő szavak (`:name`) maradjanak változatlanok. A szerkesztőben azonnal választható, az Arculat és a Nyelv menüpontban. Ami még nincs lefordítva, angolul jelenik meg.

### Eltávolítás ZIP esetén

Ez mindent végleg töröl: a linkeket, a felhasználókat és a mentéseket. Ha egy mentést meg akarsz tartani, előbb másold át egy másik gépre.

**Apache** esetén:

```bash
a2dissite erbstart
rm /etc/apache2/sites-available/erbstart.conf
systemctl restart apache2
```

**nginx** esetén:

```bash
rm /etc/nginx/sites-enabled/erbstart /etc/nginx/sites-available/erbstart
systemctl restart nginx
```

Utána a program és az adatai:

```bash
rm -rf /var/www/erbstart /var/www/erbstart-old /var/www/erbstart-failed /var/lib/erbstart
```

---

## Fordított proxy mögött

A fordított proxy (Traefik, Caddy, nginx) a látogatók és a program között áll, többnyire a `https` miatt. A program ilyenkor a látogató címe helyett a proxyét látja, ezért meg kell neki mondani, kinek higgyen.

**1. A proxynak tovább kell adnia a látogató címét.** A Traefik és a Caddy ezt magától megteszi. Az nginxben ezek a sorok kellenek a `proxy_pass` mellé:

```nginx
proxy_set_header Host $http_host;
proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
proxy_set_header X-Forwarded-Proto $scheme;
```

**2. A proxy címe a `TRUSTED_PROXIES` beállításba kerül.** Így derül ki: lépj be a szerkesztőbe a proxyn át, és nyisd meg a Hálózati segítőt. Jelzi, hogy van egy proxy, amely nincs beállítva, és kiírja, mit kell megadni.

- Dockernél a `compose.yml` fájlba írd, az `environment:` alá, majd `docker compose up -d --wait`.
- ZIP-nél a `/var/lib/erbstart/settings.env` fájlba írd.

Több címet vessző válasszon el; hálózat is megadható (`192.0.2.0/24`). A látogatók saját hálózatát soha ne írd ide, mert akkor onnan bárki más helyről érkezőnek mondhatná magát.

**3. Nézd meg újra a Hálózati segítőt.** Most már a saját géped címét kell mutatnia.

**Dockerben futó Traefikkel** a fenti helyett ezt a `compose.yml` fájlt használd. Írd bele a saját címedet, a Traefik hálózatának nevét (itt `proxy`) és a tartományát, ezt a következő parancs írja ki: `docker network inspect proxy --format '{{range .IPAM.Config}}{{.Subnet}} {{end}}'`

```yaml
# erbstart with Docker, behind a Traefik that is running already. The guide: docs/en/installation.md
services:
  erbstart:
    image: ghcr.io/erblab/erbstart:0.9.0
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

## Ha valami nem jó

| Mit látsz | Mi a teendő |
|---|---|
| „A szerkesztő most zárva van” | Az adatbázis még nem ehhez a verzióhoz való. Dockernél a `docker compose logs` megmondja az okot. ZIP-nél futtasd az `erbstart:update` parancsot a fentiek szerint. |
| `A(z) /var/lib/erbstart mappa hiányzik, vagy a program nem tud bele írni` | A mappa tulajdonosa az ott megnevezett felhasználó legyen. Ha a `compose.yml` fájlban a `data` kötet helyett saját mappát adtál meg: `chown 33:33 <mappa>`. |
| Mindenki a választó oldalt vagy az üzenetoldalt kapja, vagy mindenki ugyanazt a részleget | Nyisd meg a szerkesztőben a Hálózati segítőt. Ha a proxy címét mutatja: [Fordított proxy mögött](#fordított-proxy-mögött). Ha a Docker egy belső címét: a Docker Desktop alatt, Windowson és Macen a program nem látja a látogatók címét; használj Linuxot. |
| Sok hibás jelszó után nem enged be | Várj 15 percet, vagy futtasd a `php artisan cache:clear` parancsot úgy, mint a többit. |
| Valami más | Docker: `docker compose logs`. ZIP: a `/var/www/erbstart/storage/logs` mappa fájljai és a webszerver naplója. |
