# erbstart

*Your links, right from the start.*

A start page built from one shared collection of links: for a home, a team or a whole company.
Visitors do not log in. The program recognises the network their computer is on and shows the links of their own unit.

What it is for, with pictures: **[start.erb.hu](https://start.erb.hu/en/)**

![The start page](docs/en/pictures/start-page.png)

- **The right links by themselves:** each unit has its own page, chosen by network. With a single unit everybody gets the same one, and there is nothing to set.
- **Easy to look after:** an editor with a live preview, rights by unit, a log of every change, and a trash.
- **Your own look:** logo, colours, eight typefaces, light and dark.
- **Hard to break:** the pages are ready-made files, so they appear even if the database is damaged or an update goes wrong.
- **Small:** one container or one ZIP, an SQLite file, no background process. Nothing is loaded from outside.
- **English and Hungarian;** another language is a single translated file.

The page of a unit is a convenience, not a protection: anyone can open it, so nothing confidential belongs there.

## Installing

With [Docker](https://docs.docker.com/engine/install/) (amd64 and arm64), or from a ZIP on Apache or nginx with PHP 8.4 or newer: **[installation guide](docs/en/installation.md)**. It also has updating, backups, restoring, the reverse proxy and the forgotten password.

## Handbooks

| | English | Magyar |
|---|---|---|
| Installation | [installation.md](docs/en/installation.md) | [installation.md](docs/hu/installation.md) |
| For editors | [editor.md](docs/en/editor.md) | [editor.md](docs/hu/editor.md) |
| For admins | [admin.md](docs/en/admin.md) | [admin.md](docs/hu/admin.md) |

What has changed: [CHANGELOG.md](CHANGELOG.md)

## Use and support

erbstart is free, open-source software. We publish it as we use it ourselves, without warranty or liability. Development is limited to fixing bugs and security issues and to updating Laravel and the other components. We do not plan to add features on request, because we want to keep the program simple and easy to grasp. If another project suits you better, do use that.

- **Bugs:** please [report them here on GitHub](https://github.com/erblab/erbstart/issues). Everybody can read a report, so leave out real names, internal addresses and networks, and pictures that show any of these.
- **Security issues:** please do not open a public report; [SECURITY.md](SECURITY.md) tells how to send one privately.

## For developers

Running it from its source, the rules and the test of each rule, making a release: [docs/developer-guide.md](docs/developer-guide.md). Working rules: [CLAUDE.md](CLAUDE.md).

Licence: [MIT](LICENSE), © erb. Developed with AI assistance (Claude).
In the repository there are also the typefaces [Barlow](public/fonts/barlow/OFL.txt), [Inter](public/fonts/inter/OFL.txt), [Open Sans](public/fonts/open-sans/OFL.txt), [Source Sans 3](public/fonts/source-sans-3/OFL.txt), [IBM Plex Sans](public/fonts/ibm-plex-sans/OFL.txt), [Nunito](public/fonts/nunito/OFL.txt), [Atkinson Hyperlegible Next](public/fonts/atkinson-hyperlegible-next/OFL.txt) and [Source Serif 4](public/fonts/source-serif-4/OFL.txt) (SIL OFL 1.1) and [Bootstrap Icons](public/fonts/bootstrap-icons/LICENSE.txt) (MIT).

## Magyarul

*Minden link, már a kezdőlapon.*

Kezdőlap egy közös linktárból: otthonra, csapatnak vagy egy egész cégnek. A látogató belépés nélkül, a gépe hálózata alapján a saját részlege linkjeit látja. A linkeket szerkesztők kezelik, élő előnézettel; minden módosítás naplóba kerül, a törölt tétel visszaállítható. Állítható a logó, a szín, a betű és a sötét mód. Egyetlen konténer vagy egyetlen ZIP, külső szolgáltatás és háttérfolyamat nélkül.

Bemutató képekkel: **[start.erb.hu](https://start.erb.hu)**

- [Telepítés, frissítés, mentés, visszaállítás](docs/hu/installation.md): Dockerrel (ajánlott) vagy ZIP-ből, Apache vagy nginx mellé
- [Szerkesztői kézikönyv](docs/hu/editor.md)
- [Admin-kézikönyv](docs/hu/admin.md)

### Használat és támogatás

Az erbstart ingyenes, nyílt forráskódú program. Abban a formában adjuk közre, ahogyan mi is használjuk, garancia és felelősségvállalás nélkül. A fejlesztés a hibák és biztonsági rések javítására, valamint a Laravel és a többi összetevő frissítésére korlátozódik. Új funkciók bevezetését közösségi igények alapján nem tervezzük, mert szeretnénk megőrizni a program egyszerűségét és áttekinthetőségét. Akinek más megoldás felel meg jobban, válassza bátran azt.

- **Hibák:** [itt, a GitHubon](https://github.com/erblab/erbstart/issues) lehet bejelenteni őket, magyarul is. A bejelentést bárki elolvashatja, ezért valódi név, belső cím, hálózat vagy ilyet mutató képernyőkép ne kerüljön bele.
- **Biztonsági rések:** ezeket ne nyilvánosan, hanem a [SECURITY.md](SECURITY.md) szerint, privát bejelentésben kérjük elküldeni.
