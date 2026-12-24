# Developer guide

How the program is built, which test guards which rule, and how a release is made. What has changed from one version to the next is in [CHANGELOG.md](../CHANGELOG.md); what is developed and what is not is in the [README](../README.md#use-and-support).

## Running it from its source

You need [Docker](https://www.docker.com/) or [OrbStack](https://orbstack.dev/), and nothing else.

```bash
git clone https://github.com/erblab/erbstart.git
cd erbstart
docker compose up -d --build
docker compose exec app composer setup
docker compose exec app php artisan erbstart:admin
```

Then open <http://localhost:8090>, or with OrbStack <https://erbstart.orb.local>. After pulling changes run `composer setup` again: it makes a backup and updates the database.

An invented collection to look around in, only while nothing has been added yet:

```bash
docker compose exec app php artisan erbstart:sample-legacy /tmp/sample.json
docker compose exec app php artisan erbstart:import-legacy /tmp/sample.json --save
```

- **On Linux** the container writes the folder as user 33: `sudo chown -R 33:33 .`
- **Settings** are in `.env` here, not in the folder of the data. `compose.yml` in the root is for your own computer only: it trusts every proxy.
- **A second copy next to the first:** `ERBSTART_NAME=erbstart-test ERBSTART_PORT=8091 docker compose up -d` from another folder.
- **If the OrbStack address disappears** after stopping another container: `docker compose restart app`.

The checks:

```bash
docker compose exec app composer test
docker compose exec app composer lint
docker compose exec app composer analyse
tests/web-root.sh http://localhost:8090
tests/start-page.sh
bin/check-repo
tests/check-repo.sh
```

`tests/start-page.sh` tries the start page in throwaway containers: behind Traefik and directly, with a full disk, with killed writes and without its database.

## Structure

- **One container, one SQLite file.** Laravel, Filament, no queue, no scheduler, no outside service. Sessions, cache and the login limits are in the same database.
- **The rules live in the models,** so they hold for the screens, the command line and forged requests alike. Whoever writes past the models (`query()->update()`, `insert()`, `saveQuietly()`) bypasses rights, validation and the log, so do not.
- `app/Models/Concerns/Tracked.php`: on every write it checks the right, then the values, then writes the log, all in one transaction. It also refuses deleting what others refer to.
- `app/Models/UnitContent.php`: base of links, badges, quick links, footer links and messages, which are shared or belong to units.
- `app/Policies`: who may do what. A model without a policy is refused.
- `app/Filament/Support/EditLock.php`: two people editing at once. Every `EditAction` gets it by itself.
- `app/Filament/Support/EditorResource.php`, `ContentResource.php`, `ManageContent.php`: the common part of the menu items; see "The editor".
- `app/Transfer`, `app/Support/Backup.php`: saving, loading and the full backup; see "Saving and loading".
- `app/Exceptions/RuleViolation.php`: a broken rule; on the screens it becomes a message.

## The start page

```
saving a model ──> Tracked ──> Publisher ──> PageStore ──> ready-made files
                                                                  │
visitor ──> public/index.php ──> Front ───────────────────────────┘
```

- **`app/StartPage/Publisher.php`** makes the HTML of every unit from the database (`resources/views/start`), once after each committed transaction, whoever saved: a screen or a command. A failure does not undo the saving; whoever saved gets a warning, on the screen or on the standard error output.
- **`app/StartPage/PageStore.php`** writes them into a new folder, reads them back, and puts them into use by renaming one small file. Replaced releases go after a minute.
- **`app/StartPage/Front.php`** answers the visitor. It and the four other files that `public/index.php` lists **may not use the framework, the packages or the database**: the page has to appear without them.
- **`public/css/start.css`, `public/js/start.js`:** no build step. There is no colour in the style sheet: all of them, and the number of columns, are written into the page. The script is not deferred, because light or dark has to be known before the page appears.

The folder of the pages is `pages` in the folder of the data, or `ERBSTART_PAGES` as a real environment variable:

| File | What it is |
|---|---|
| `current` | the name of the release in use |
| `releases/<name>/<address part>.html` | the page of a unit, for its own network |
| `…/<address part>_choice.html` | the same for unknown networks: the name of the unit leads to the choice; only if there are several units |
| `…/<address part>_download.html` | the page as a single file; only if downloading is switched on |
| `…/_choose.html` | the page for choosing |
| `…/_no-unit.html` | the message in its place, if choosing is switched off; then there is no `_choose` and no `_choice` |
| `releases/<name>/map.json` | units; networks, the narrower first; whether an unknown network can choose (`chooser`; missing: yes); whether a page is limited to its own network (`own_network_only`; missing: no); `refresh_at`; hash of the settings file; proxies; hash of the inline style for the security header |
| `pending` | there from the start of a publishing until it succeeds; its time is the last attempt |
| `lock` | only one publishing at a time |

**When a visitor's request makes the pages again:** `refresh_at` (the next local midnight when a message starts or ends) has passed, the settings file has changed, there are no pages yet, or `pending` was left behind by a failure. Only one visitor does it, at most once a minute; all the others, and this one too if it fails, get the previous page. There is no background process.

**Which unit:** `VisitorAddress` takes the address of the direct caller, and reads `X-Forwarded-For` from its end only as far as listed proxies vouch for it, exactly like the framework (a test compares the two). On a known network nothing can be chosen or remembered; elsewhere the choice is in the cookie `erbstart-unit`, set only by `/<address part>?remember`. If choosing is switched off, the cookie is neither set nor read, but it is not deleted either, so switched on again it still counts. `Setting::isChoosingOff()` is the one place that knows that a single unit makes all of this pointless; `Front` only does what the map says.

**Each page only from its own network:** `Front` compares the unit in the address with the unit of the network before anything else, so downloading and remembering are covered too. The computer of another unit is led to `/`, an unknown one gets the message with the status 403. It is as strong as `VisitorAddress`: with `TRUSTED_PROXIES=*` whoever reaches the program without the proxy can claim any address. `Front` knows nothing of logging in, so an admin is no exception.

**Colours:** `app/StartPage/Theme.php` reckons every colour, in light and in dark, from the four that can be set. `app/Support/Colour.php` has the arithmetic: contrast as in WCAG 2, and "the same colour, only as much lighter or darker as it takes". The colour of a text is never a setting. In dark the links are `#4db8d4` if the main colour is the petrol of the program, otherwise a lighter shade of the main colour. A new colour in the style sheet needs a value in both `light()` and `dark()`; a test looks for it.

**Ready-made colours:** `app/Enums/Preset.php`. A choice only fills in the form; which one it was is not stored but recognised from the colours.

**Typefaces:** a case in `app/Enums/Font.php` and a folder in `public/fonts` with the licence, six files (400, 500 and 600, with the letters of Western and of Central Europe) and `faces.css`, which also sets `--text` and `--title`. The page loads only the style sheet of the chosen one. `size-adjust` in it makes typefaces of different build look equally big, so `start.css` has nothing to say about any of them, apart from Barlow being narrower than the rest.

**Light or dark:** the style of the page has the dark set twice, for the computer that asks for it and for `data-mode="dark"`. The visitor's choice is in the browser (`localStorage`, `erbstart-mode`), and only while it differs from the computer. If the admin has fixed one of them, only that one is in the page. On paper it is always light.

**Logo:** it is in the database as a data address, and in every page the same way. So the database is the only file to back up, publishing stays a single step, and the preview and the downloaded file need nothing else. `app/Rules/Picture.php` decides by the content of the file what a picture is.

**The line at the bottom:** `start/credit.blade.php`; the two addresses and the years are in `config/erbstart.php` (`credit`), nowhere else. The logos `public/img/erb-on-light.svg` and `erb-on-dark.svg` are the finished coloured files of erb, not to be drawn again, made fainter or shown lower than 24 pixels; another pair only has to take their place, with its marks in the test. Both are in the page, and `--on-light` and `--on-dark` of `Theme` show the right one, so it follows whatever decides the colours.

**Downloading:** `app/StartPage/Standalone.php` puts the styles, the chosen typeface, the icons and the script into the page. The file has a security policy of its own in which only the script of the program may run. A message carries its last day there, because nobody refreshes the file.

**After a change of the environment** other than `TRUSTED_PROXIES` or the settings file (for example `APP_LOCALE` in `compose.yml`) run `erbstart:publish`. `erbstart:update` does it too, so a restart of the released container and an update of the program reach the pages.

### Which page a visitor gets

| Address | Page |
|---|---|
| `/` | the unit whose network the computer is on; if several match, the narrowest one. From an unknown network the unit chosen earlier in this browser, or the page for choosing. If choosing is switched off, the message |
| `/<address part>` | the page of that unit, from anywhere; if limited to the own network, only from there |
| `/<address part>?download` | the same page as a file, unless it is switched off |
| `/?choose` | from an unknown network the page for choosing; the name of the unit in the header leads here. If choosing is switched off, the same as `/`, and the name leads nowhere |

On a known network the unit is given: nothing can be chosen or remembered there, so nobody ends up on the page of another unit by accident.

With a single unit everybody gets the same page, and no network has to be set.
This is a convenience, not a protection: usually anyone can open the page of any unit, and limiting it to its network does not call back a file already downloaded. Nothing confidential belongs there. Whoever has to close a page does it on the server, for example with a list of addresses in Traefik.

### Taking over the links of the predecessor program

```bash
docker compose exec app php artisan erbstart:sample-legacy /tmp/sample.json
docker compose exec app php artisan erbstart:import-legacy /tmp/sample.json
docker compose exec app php artisan erbstart:import-legacy /tmp/sample.json --save
```

The first line writes an invented file. The second is a trial run: it changes nothing and reports counts and error codes, without any content from the file. The third does it for real, but only into an empty collection. If some rows would be left out, nothing is saved unless you add `--skip-faulty`.

## The editor

Every menu item is a list with a panel at the side. A menu item is a small class in `app/Filament/Resources`; what is common is in `app/Filament/Support`:

| Class | What it does |
|---|---|
| `EditorResource` | list, search, panel, order; the base of every menu item |
| `ContentResource` | the same for content that is shared or belongs to units: who sees it, what an editor's list has |
| `ManageContent` | the page: dragging through `Model::reorder()`, refused if the order has changed since the browser got it |
| `Preview` | the start page next to the form |
| `EditLock` | two people editing the same item |
| `TellsWhenItemIsGone` | a word when the item of an open panel has disappeared |
| `ModelField` | form fields with the label and the rules of the model |
| `IconSelect` | choosing a Bootstrap icon; the names come from its style sheet |

- **`state()` and `save()`** of a resource are each other's opposites: what the form shows of a record, and how it is saved. The form, the preview and `EditLock` all use these two, so a new field has to be in both.
- **The preview has no template of its own.** The form is saved in a transaction, `Publisher::preview()` makes the real page, and the transaction is rolled back. What the preview shows is therefore exactly what saving will publish, rules and rights included. `public/js/preview.js` puts it into a frame where no script can run.
- **`saveUnits()`** touches only the units offered on the form. An assignment to a unit in the trash, or to one the editor has nothing to do with, stays.
- **On a shared link** a `link_unit` row exists only while there is something in it; the form makes and removes it.
- **Badges** are saved with their link. `known_badges` are the ones that were there when the panel was opened: only these can be removed by the form, so a badge that someone else has added in the meantime stays.
- **Order:** the listed records share out the places they had among themselves (`Sortable::reorder()`), so a filtered list and an editor's own items can be ordered too without writing the others. Links are ordered within a category, categories within a column (`orderGroup()`).
- **Search** compares without accents and capitals (`PlainText`), the same way as the start page. It reads every record, which is fine for some hundreds of links: with 200 links and 10 units a list takes 0.1 s, a keystroke 0.05 s, a save 0.5 s.
- **Groups while ordering:** Filament drops the headings then; `ManageContent::getTableGrouping()` keeps them, because records can only move within their group.
- **`StartButton`** leads to the start page: one click to what this computer gets, and a list of the pages of the units and the page for choosing. It leaves out what would not open from here, by the rules of `Front`. `who.blade.php` puts the name and the role of the user into the user's menu. After saving, the message has a "View" link to the first unit where the item is (`EditorResource::withView()`).
- **What an unknown network gets** is in the preview of `LookResource` next to the units (`Preview::UNKNOWN`), and the preview turns to it by itself when something is changed under "Choosing a unit". The form of a unit does the same for its icon and description, if a unit can be chosen at all (`previewsUnknownNetwork()`). The usual words (`Setting::usualWords()`) are the placeholders of the empty fields.
- **`LookResource`** is the one menu item without a list, because there is only one record. Its page (`EditLook`) calls `EditLock` itself, and only a description of the logo goes to the browser.
- **Uploading** is only for admins (`config/livewire.php`); the files wait in `storage/app/private/uploads`.
- **The language** of the user is set by `UseOwnLanguage`, only on the screens.
- **`NetworkCheck`** uses the code of the start page (`VisitorAddress`), so both see the same address.
- **`public/js/unsaved.js`** asks before a panel with something unsaved closes by Esc, a click beside it or its X, and before leaving the page. It compares what the form holds with what it held when it was opened, so a change taken back is not a change. "Cancel" does not ask.
- **The word mark** (`start/word-mark.blade.php`) is always that of the program, whatever logo the start page has. The line under the menu and under the login is `start/credit.blade.php` again; only the menu gives it the version, because a stranger does not have to know that.
- **`Help`** shows `docs/<language>/editor.md`, and for admins `admin.md` and `installation.md` too, so there is a single text to keep. `app/Support/Handbook.php` makes HTML of them: references between the three stay inside, those to other files of the repository become plain words, and the pictures come from an address that needs a login. A language without handbooks gets the English ones.
- The screens load `css/editor.css`, `js/preview.js`, `js/unsaved.js` and the Bootstrap icons besides the files of Filament (`AdminPanelProvider`).

## Saving and loading

- **`SavedFile`** writes the content and the look as JSON: `program`, `format`, `saved_at`, `look`, `content`. References are the address parts of the units, and the order is that of the lists, so there are no ids in it. What is in the trash is left out.
- **`Loader`** believes nothing in the file. It checks the kind of each value, and the models check the rest, exactly as on the screens. Every row has its own savepoint, so all the faults are listed at once. At the end it makes every page without publishing. If there is any fault, or it is a trial run, all of it is rolled back.
- **What is replaced:** all content, deleted for good through the models, so the log has the old values. Units are matched by their address part and stay the same record, so their editors stay too.
- **`SaveAndLoad`** only offers loading after a faultless trial run of the same file and choice, and makes a full backup first. No backup, no loading.
- **`Backup`** uses `VACUUM INTO` of SQLite, which gives a consistent copy while others write, then reads the copy back.
- **A change of the format** that makes older files unreadable needs a higher `SavedFile::FORMAT`. A new field of a model that has `rules()` is in the file by itself, but `Loader` has to be told about it; `SaveAndLoadTest::test_loaded_into…` fails until then.

## Installing and updating

Everything that belongs to an installation is in one folder, `/var/lib/erbstart` (`ERBSTART_DATA`), outside the program; `app/Support/Places.php` knows where:

| | |
|---|---|
| `erbstart.sqlite` | the database, with the logo |
| `settings.env` | the settings with the key, made at the first `erbstart:update` from `settings.example.env`. Run from its source, the program uses `.env` instead |
| `pages` | the ready-made pages |
| `backups` | full backups; there from the first `erbstart:update`, so that one from another computer can be put into it |
| `lang` | languages of the installation; a file here goes on top of one of the program with the same name |
| `version` | which version was here last |

**`erbstart:update`** installs and updates, and can be run at any time; the released container runs it at every start.

1. It refuses if the folder cannot be written, or if a newer version has made the database.
2. If there is anything to change, or the version is another one than last time, it makes a backup. No backup, no update.
3. `Updater` runs every migration in a single transaction, checks the database, and only then keeps it. So an error, a full disk or a killed process leaves the previous state. The references are not watched meanwhile, because making a table again would delete the rows of others; they are checked at the end.
4. It makes the start pages again.

**While the database and the program do not belong together** (`DatabaseState`), `CloseWhileUpdating` answers every request of the editor with 503, and `Publisher` makes no pages. There is no switch to forget: it ends when `erbstart:update` succeeds, or when the previous version is put back. The start page goes on from its ready-made files.

**`erbstart:restore`** (`Restorer`) checks the file, saves the present state, copies the backup into the database, updates it if it is older, and logs everybody out. A damaged database is put aside, not deleted. If anything fails, the present state comes back.

**A migration** therefore must not switch `foreign_keys`, open files or call outside services; and once released, it is never changed.

**`ProgramCommand`** is the base of every `erbstart:` command. It refuses to run as root, because the web server could not use the files made that way.

## Packages and release

| File | What it is |
|---|---|
| `VERSION` | the number of the version; `0.0.0`: no release yet. The menu of the editor and the menu of the user show it, with `-dev` when run from the repository |
| `docker/release.Dockerfile` | the image and the ZIP, from the same folder. It lists what may get into them |
| `docker/start.sh` | the start of the container. If there are pages already, they are served at once and the update runs next to them |
| `install/` | samples for the user: two `compose.yml`, Apache, nginx |
| `bin/build-release` | builds both from what is committed; the ZIP and its checksum go into `dist/` |
| `tests/packages/probe.py` | installs a package on a clean computer with nothing but the commands of `docs/en/installation.md`, then updates it, tries a faulty and a killed update, restores, and removes it |
| `tests/pictures/make.sh` | takes the pictures of the handbooks again, from the built image; it also looks after half-written forms, and fails if something is loaded from outside, a script has an error, or a word is cut in the menu |
| `.github/workflows/release.yml` | the release |

After changing what a user has to type, change `docs/en/installation.md` and run the probe; it has no commands of its own. The Hungarian guide has to have the same commands, and the handbooks may only have words in bold that are on the screen (`HandbookTest`).

**Making a release**

1. Look for newer versions of the two images in `docker/release.Dockerfile`, and `composer audit`.
2. Write what has changed under `## Unreleased` in `CHANGELOG.md`.
3. `bin/set-version 1.2.3`, look at the difference, commit, push, and wait for the checks.
4. A trial, if anything about the packages has changed: `gh workflow run release.yml`. It does everything except releasing.
5. `git tag v1.2.3 && git push origin v1.2.3`. This is the release.

GitHub then checks the number, runs every check again, builds the image on both kinds of processor and the ZIP, and runs the probe with all of them. Only if all of this succeeds does it put out the image with its number and the release with the ZIP and `SHA256SUMS`. If anything fails, nothing is released; an image called `candidate-…` may stay in the registry.

The image goes to `ghcr.io/<owner>/<repository>`. While the repository is private, `bin/check-registry` first uploads an empty image and makes sure that a stranger cannot get it.

## Data

| Table | Fields |
|---|---|
| `units` | name, short name, address part (`slug`, unique, also against the trash), download on/off, order |
| `unit_networks` | unit, network in CIDR form (IPv4, IPv6; unique, always spelled the same way) |
| `categories` | title, icon, column (1–5), order |
| `links` | category, name, label, address, help link, help text, note, highlighted, shared, order |
| `link_unit` | link, unit, the unit's own address and note |
| `badges` | link, label, address, tooltip, shared, order; `badge_unit` |
| `quick_links`, `footer_links` | label, address, icon, shared, order; `quick_link_unit`, `footer_link_unit` |
| `messages` | title, text, severity, first and last day, active, shared; `message_unit` |
| `settings` | one row: title, logo (data address), two lines of text next to it, main, header, highlight and page colour (empty: see `Theme`), transition in the header, typeface, columns, language, light or dark; choosing a unit on or off, the words of the page for choosing and of the message in its place (empty: those of the program), pages only from the own network |
| `users`, `user_unit` | name, user name, password hash, role, active, language of the screens; the units an editor may edit |
| `audit_logs` | who, when, what, before and after; can only grow |

- **Shared:** visible in every unit, also in ones added later. On a shared link a `link_unit` row only holds the unit's own address and note. On any other content the row means "visible in this unit". Without either, nobody sees it.
- **Notes** of links are stored as they are typed; `FormattedText` makes bold, italic and links of `**bold**`, `*italic*` and `[text](address)`, and escapes everything else. The addresses inside follow the same rule as any other (`SafeLinks`).
- **Trash:** units, categories, links, badges, quick links, footer links, messages and users. Networks and assignments are parts of these: they stay in place while their owner is in the trash.
- **A unit in the trash** keeps its address part and networks, and its contents come back with it. It can only be deleted for good once nothing is assigned to it.
- **Time** is stored in UTC and shown in `APP_DISPLAY_TIMEZONE`. The days of a message are plain dates.

## Reference

What cannot be guessed from the rest. `ReferenceTest` compares the tables with the program.

### Limits of the fields

| Field | At most | Else |
|---|---|---|
| name, title, label of anything; tooltip of a badge; label of a link | 255 characters | |
| address, help link | 2048 characters | starts with `https:`, `http:`, `mailto:`, `tel:`, `sip:`, `ftp:` or `ftps:` |
| note, help text | 2000 characters | |
| text of a message | 5000 characters | |
| address part of a unit | 32 characters | `a-z`, `0-9`, single hyphens inside; not one of the reserved ones |
| short name of a unit | 32 characters | |
| short description of a unit | 120 characters | |
| text next to the logo, each line | 60 characters | |
| sentence for choosing a unit, text of the message without a unit | 500 characters | |
| icon | 64 characters | the name of a Bootstrap icon without `bi-` |
| user name | 64 characters | `a-z`, `0-9`, `.`, `_`, `-` |
| logo | 256 KB, 4000 pixels | whole PNG, JPG or WebP |
| column of a category, columns of the page | 5 | from 1 |
| saved file | 5 MB, 5000 items | |

**Reserved address parts:** `admin`, `up`, `livewire`, `css`, `js`, `fonts`, `img`, `storage`, `index`. A new folder in `public` has to be added to them.

### Passwords

At least 14 characters, at most 72 bytes (bcrypt ignores the rest). A common one is refused without any list from outside (`app/Rules/StrongPassword.php`):

1. Small letters, no accents, no spaces. Fewer than 5 different characters, or a piece of 1 to 10 characters repeated all along: refused.
2. Taken out: well-known words (`password`, `admin`, `jelszo`, … the list is in the class), 3 or more neighbouring keys of the keyboard or the alphabet in either direction, years from 1900 to 2099, digits at the end, signs.
3. Fewer than 5 letters or digits remain: refused. The same again with `@ 4 3 1 ! 0 $ 5` read as `a a e i i o s s`.

### Colours

Contrast is that of WCAG 2. `ink` of a colour is white if its contrast is at least 4.5, otherwise `#111111`, or `#000000` if not even that is enough. "Visible on" makes a colour lighter (on dark) or darker (on light) in steps of 1% of lightness until the contrast is there; on dark with a saturation of at most 75%.

| | Light | Dark |
|---|---|---|
| page | page colour | `#2b2d31`; own page colour: the same hue, lightness 18%, saturation at most 25% |
| card | `#ffffff` | `#34373c`; own page colour: lightness 22.5%, saturation at most 25% |
| headings of the cards | main colour | main colour, visible on the card at 1.3 |
| links | main colour, visible on card and tints at 4.5 | `#4db8d4` for the petrol, otherwise the main colour, visible at 4.5 |
| highlight | highlight colour | highlight colour, visible on the card at 3 |
| tint under the mouse | card with 8% of the highlight | card with 10% |
| background of an information | card with 8% of the main colour | card with 16% |
| faint text | `#5b626b`, visible at 4.5 | `#b3b9c0`, visible at 4.5 |
| header | header colour | `#1f2124` for the dark grey; another dark one: with 30% black; a light one: lightness 14%, saturation at most 35% |
| search field in the header | header with 14% of its ink | the same |
| transition of the header, if switched on | towards 25% black, or white if the letters are black | the same |

The editor warns if the main colour has a contrast below 4.5 on white (the links get a darker shade), or the highlight one below 1.5.

| Ready-made colours | Main | Header | Highlight | Page | Transition |
|---|---|---|---|---|---|
| petrol | | | | | no |
| light | | `#ffffff` | | `#eef1f3` | no |
| sky | `#1b6ca8` | `#1b6ca8` | `#e08a1e` | `#f1f6fa` | yes |
| night | `#2f4a7d` | `#17233f` | `#d09a2c` | `#f2f4f8` | yes |
| forest | `#2f6b45` | `#1d4a30` | `#c98a1b` | `#f2f6f2` | yes |
| olive | `#646b1e` | `#3f4417` | `#b5651d` | `#f6f6ee` | no |
| terracotta | `#a8452a` | `#3b2a26` | `#2f7f79` | `#f8f4f1` | no |
| wine | `#8c2342` | `#5d1730` | `#b98a2f` | `#f8f4f5` | yes |
| plum | `#6b3f8c` | `#43265c` | `#c2792b` | `#f6f4f9` | yes |
| slate | `#475569` | `#1f2937` | `#0e7490` | `#f3f4f6` | no |

Empty: main `#0e7490`, header `#2b2d31`, highlight as the main one, page `#f4f5f6`.

### Sizes of the start page

| | |
|---|---|
| Width | at most 1280 px, with 20 px on both sides; up to 760 px wide 12 px |
| Header | at least 60 px high, stays at the top; up to 760 px it scrolls away, and the search field gets a line of its own |
| Text next to the logo | not up to 440 px |
| Columns | as many as set, each at least 210 px wide, otherwise fewer; 14 px between cards |
| Letters | text 15 px, name of a link 16 px (weight 500), note, badges and description of a unit 14 px, heading of a card 16 px in capitals (weight 600), bottom 14 px. With another typeface than Barlow: 14, 14.5, 12.5, 12 and 12.5 px |
| Page for choosing | up to 5 units one column, 430 px wide; from 6 two, 680 px; from 9 three, 960 px. Up to 760 px always one |
| Corners | 5 px |

### The saved file

JSON, made by `SavedFile`, read by `Loader`. Either of `look` and `content` can be missing.

| Part | What is in it |
|---|---|
| `program`, `format`, `saved_at` | `erbstart`, `1`, time in UTC |
| `look` | `title`, `logo` (data address), `logo_text`, `logo_subtext`, `primary_color`, `header_color`, `accent_color`, `page_color`, `header_gradient`, `font`, `columns`, `locale`, `color_scheme` (`system`, `light`, `dark`), `chooser_enabled`, `chooser_title`, `chooser_text`, `no_unit_title`, `no_unit_text`, `own_network_only`. What is missing stays as it is |
| `content` | the five lists below, all of them needed, each in its order |
| `units[]` | `name`, `short_name`, `slug`, `download_enabled`, `icon`, `description`, `networks[]` |
| `messages[]` | `title`, `body`, `severity` (`info`, `warning`, `critical`), `starts_on`, `ends_on` (`YYYY-MM-DD`), `is_active`, `is_shared`, `units[]` |
| `quick_links[]`, `footer_links[]` | `label`, `url`, `icon`, `is_shared`, `units[]` |
| `categories[]` | `title`, `icon`, `column`, `links[]` |
| `links[]` | `name`, `label`, `url`, `help_url`, `help_text`, `note`, `is_highlighted`, `is_shared`, `units[]`, `badges[]` |
| `badges[]` | `label`, `url`, `hint`, `is_shared`, `units[]` |

`units[]` of an item lists address parts; of a link it lists `{unit, url, note}`, where `url` and `note` are the unit's own, or `null`.

### The file of the predecessor program

JSON, read by `LegacyImport`; `database/samples/LegacySample.php` makes an invented one, a faulty one too.

| Part | What is taken over |
|---|---|
| `settings` | `branding.title`, `theme.primaryColor`, `layout.columns`, `default_lang`; `features.disable_export` switches downloading off in every unit |
| `units` | an object by key: `name`, `shortName`, `urlCode` (address part; without it the key), `ipPrefixes[]`: `192.0.2` means `192.0.2.0/24` |
| `messages[]` | `title`, `content`, `severity` (`danger` becomes critical, `warning` stays, anything else is information), `valid_from`, `valid_to`, `is_active`, `units[]` |
| `pinned[]` | the quick links: `label`, `url`, `icon`, `units[]` |
| `categories[]` | `title`, `icon`, `column`, `links[]` |
| `links[]` | `title`, `url` (text, or an object by unit), `urlLabel`, `helpUrl`, `notes`, `notesPerUnit` (object by unit), `important`, `units[]`, `relatedLinks[]` (in older files `extraLinks[]`) |
| `relatedLinks[]` | the badges: `label`, `url`, `hint`, `units[]` |
| `footer.links[]` | `label`, `url`, `icon`, `units[]` |

`units[]` lists the keys of the units; missing, or with `all` in it, it means everyone. Of an `url` given by unit the first one is the common address. An icon can have `bi-` or `bi bi-` before its name.

## Rights

| | Admin | Editor |
|---|---|---|
| Content only the own units see | writes | writes |
| Content another unit sees too (shared, or assigned to both) | writes | reads; may give the own unit's note on a link, but not its address |
| Badges | writes | writes those of a link that only the own units see |
| Order | everything | the own content among itself |
| Categories, units | writes | reads; has no menu item for them |
| Networks, look, users, log, saving and loading | yes | nothing |
| Trash | everything | restores what they could edit |
| Deleting for good | yes | no |
| Own password, language of the own screens | yes | yes |

An editor never gets another user's name or user name, not even in the "someone else has changed it" warning. An editor's lists have what the visitors of the own units see.

## Rules and the tests that guard them

| Rule | Test |
|---|---|
| Common content only by the admin; own note for editors, the address stays with the admin | `EditorRightsTest`, `EditorRoleScreensTest::test_address_given…` |
| The list tells where a link is different, an editor sees only the own units there | `EditorScreensTest::test_list_tells…`, `EditorRoleScreensTest::test_list_marks…` |
| Categories, units, look, users only by the admin | `EditorRightsTest::test_only_the_admin_manages…` |
| Editor puts a link into any category | `EditorRightsTest::test_editor_may_put_a_link…` |
| Last admin stays | `UserTest::test_last_active_admin…` |
| Switched-off user is out at once | `UserTest::test_switching_off_deleting…`, `…shut_out_even_if…`, `EditorRightsTest::test_switched_off_user…` |
| Checks are on the server | all of the above write past the screens; `TrashTest::test_editor_sees_and_restores…` |
| Login lock per account and computer, higher common limit, no way around with a new session | `LoginTest` |
| No password hash in any answer, no data of other users for editors | `WebSecurityTest::test_editor_gets…`, `…not_even_the_admin…`, `ConcurrentEditTest::test_two_editors…` |
| Days of a message | `ContentRulesTest::test_message_is_visible…` |
| Allowed addresses | `ContentRulesTest::test_only_safe_addresses…` |
| Narrower network wins; same network only once | `ContentRulesTest::test_narrower…`, `…similar_networks…`, `…same_network…` |
| Address parts differ | `ContentRulesTest::test_two_units…` |
| Links in a note only with allowed addresses; bold, italic and links are the only format | `ContentRulesTest::test_links_in_a_note…`, `StartPageTest::test_note_can…`, `…bad_address…` |
| The help text opens at the question mark, the help link is inside | `StartPageTest::test_help_text…` |
| Link without an address | `ContentRulesTest::test_link_can_do…` |
| Category with links cannot be deleted | `ContentRulesTest::test_category_with_links…` |
| Trash and restoring | `ContentRulesTest::test_deleting_goes…`, `TrashTest` |
| Two editors at once, on every menu item and while ordering; badges, networks and own values of both stay | `ConcurrentEditTest` |
| Every field of every menu item comes back after saving and changing | `EditorScreensTest::test_every_field…`, `…short_name_and_networks…` |
| Saving a form without a change writes nothing, not even a log entry | `EditorScreensTest::test_saving_without…`, `EditorRoleScreensTest::test_editor_gives…` |
| Order through the models: logged, on the page at once, nothing else moves | `EditorScreensTest::test_reordering…`, `…links_can_only…`, `ContentRulesTest::test_reordering…` |
| The groups keep their headings while ordering | `EditorScreensTest::test_categories_stay…` |
| Word mark and version in the editor; the login does not tell the version | `EditorFrameTest::test_word_mark…`, `…login_has…` |
| Handbooks by role and language; their references and pictures work, pictures only after login | `HelpTest` |
| From the editor and from the login a click leads to the start page | `EditorFrameTest::test_start_page_opens…`, `…arrow_lists…`, `…from_the_login…`, `EditorScreensTest::test_word_about_saving…` |
| After ordering, editing and deleting hit the right item | `EditorScreensTest::test_editing_and_deleting…` |
| Search without accents | `EditorScreensTest::test_search…` |
| The preview is the page that saving publishes, and changes nothing | `PreviewTest` |
| An editor sees only possible actions; requests around the screens change nothing | `EditorRoleScreensTest` |
| The network check says the same as the start page | `NetworkCheckTest` |
| Nobody else can read the database or write the program's files | `FileRightsTest` |
| UTC | `ContentRulesTest::test_times_are…` |
| New categories survive reordering | `ContentRulesTest::test_new_categories…`, `EditorScreensTest::test_new_categories…` |
| Password of 14 characters everywhere, no common ones | `UserTest::test_weak_password…`, `…common_passwords…`, `CreateAdminTest` |
| Admin only from the command line | `CreateAdminTest::test_admin_cannot_be_made_on_the_web…` |
| Bad requests reveal nothing | `WebSecurityTest::test_bad_requests…`, `…forged_background…`, `…json_error…` |
| Cookie flags, headers, no outside address | `WebSecurityTest`, `StartPageTest::test_page_loads_only…`, `FrontTest::test_answer_may_not…`, `…cookie_is_secure…`, `tests/web-root.sh` |
| Only `public/` is on the web | `tests/web-root.sh`, `WebSecurityTest::test_only_the_public_folder…` |
| Every unit gets its own content, order and columns | `StartPageTest` |
| Script and odd characters stay text in every field | `StartPageTest::test_script_and…`, `…bad_data…`, `EditorScreensTest::test_script_and…`, `PreviewTest::test_script_stays…` |
| Saving publishes, once for a transaction, after the commit | `PublishingTest::test_every_kind…`, `…many_changes…`, `…users_and_unchanged…` |
| Full disk, cut-off file, faulty data, killed writing: the previous page stays, a warning is given | `PublishingTest::test_full_disk…`, `…folder_that_cannot…`, `…faulty_data…`, `…user_sees_the_warning…`, `tests/start-page.sh` |
| The page appears without the framework, the packages and the database, even after a fatal error | `EntryFileTest::test_page_appears…`, `…previous_page_stays…`, `tests/start-page.sh` |
| The right unit by network, IPv4 and IPv6, narrower wins, unknown gets the choice | `FrontTest::test_unit_follows…`, `VisitorAddressTest`, `PublishingTest::test_map_lists…`, `tests/start-page.sh` |
| Forwarded address only from a listed proxy | `VisitorAddressTest`, `FrontTest::test_forwarded…`, `tests/start-page.sh` |
| The choice is remembered on an unknown network, impossible on a known one; a single unit has none | `FrontTest::test_choice_is…`, `…on_a_known_network…`, `…single_unit…`, `StartPageTest::test_choosing_page…` |
| Choosing switched off: an unknown network gets the message, no old link or cookie brings the choice back; no effect with a single unit | `FrontTest::test_with_choosing_switched_off…`, `StartPageTest::test_with_choosing_switched_off…`, `…single_unit_or_none…`, `tests/start-page.sh` |
| A page limited to its own network: neither it nor its file opens from elsewhere, forged addresses do not help, no effect with choosing switched on or a single unit | `FrontTest::test_page_can_be_limited…`, `…limit_that_came…`, `StartPageTest::test_limit_to…`, `LookTest::test_limit_to…`, `tests/start-page.sh` |
| A unit can have an icon and a description where it is chosen; without them the buttons are as before; the form shows them on the page for choosing | `StartPageTest::test_unit_can_have…`, `PreviewTest::test_icon_and…`, `…where_no_unit_can…`, `RestoreTest::test_backup_of_an_earlier…`, `SaveAndLoadTest::test_file_of_an_earlier…` |
| Many units are in more columns on the page for choosing | `StartPageTest::test_choosing_page_has…` |
| The words for an unknown network can be given; empty: those of the program, in the language of the page | `StartPageTest::test_words_for…`, `LookTest::test_empty_words…` |
| Units without a network are named where choosing is switched off; the preview and the network check show the message too | `LookTest::test_units_without…`, `…what_an_unknown_network…`, `NetworkCheckTest::test_with_choosing…` |
| Messages change at local midnight, at clock changes too, by a visitor's request | `PublishingTest::test_message_appears…`, `…next_change…`, `EntryFileTest::test_first_visitor…`, `FrontTest::test_pages_are_made_again…` |
| No common cache keeps the page | `FrontTest::test_answer_may_not…`, `tests/web-root.sh` |
| Odd parameters, paths and cookies reveal nothing | `FrontTest::test_odd_parameters…`, `EntryFileTest::test_odd_requests…`, `…without_any_page…` |
| Every change is in the log, a password never | `AuditLogTest` |
| Every text from the language files; missing and unneeded ones are listed for each language | `LanguageTest` |
| A new language is a single file; what is missing is in English; a spoiled file stops nothing | `OwnLanguageTest::test_new_language…`, `…spoiled…`, `LanguageTest::test_half_finished…` |
| Each user has an own language, the start page that of the installation | `OwnLanguageTest` |
| Every text can be read whatever the colours are, in light and in dark; empty colours give the look of the program | `ThemeTest` |
| The page follows every setting of the look; no colour is left in the style sheet | `StartPageTest::test_look_follows…`, `…every_colour…` |
| The ready-made colours differ, need no correction, and only fill in the form | `ThemeTest::test_ready_made…`, `LookTest::test_ready_made…` |
| Only the chosen typeface is loaded; each has its licence and the Hungarian letters | `StartPageTest::test_only_the_chosen_typeface…` |
| The line at the bottom: the same on every page and in the file, the logo goes with light or dark | `StartPageTest::test_line_at_the_bottom…`, `ThemeTest::test_each_mode…`, `tests/pictures/make.sh` |
| The text next to the logo | `StartPageTest::test_text_next_to_the_logo…` |
| Dark from the computer, the visitor or the admin; light on paper | `ThemeTest::test_dark_comes…`, `StartPageTest::test_visitor_can_switch…` |
| A logo is a whole PNG, JPG or WebP by its content, within the limits; the log has no picture | `LogoTest`, `LookTest::test_only_a_real_picture…` |
| Look: every field comes back, the preview is what saving publishes, two admins at once | `LookTest` |
| Only the admin can change the look, send a file, save or load | `LookTest::test_only_the_admin…`, `SaveAndLoadTest::test_only_the_admin…` |
| The downloaded file calls nothing, only the program's script can run in it | `DownloadTest` |
| Downloading switched off: no file, no button, 404 | `DownloadTest::test_where_it_is_switched_off…`, `FrontTest::test_page_can_be_downloaded…`, `EntryFileTest::test_page_can_be…`, `tests/start-page.sh` |
| A saved file gives the same pages in an empty installation; no users in it | `SaveAndLoadTest::test_loaded_into…`, `…has_no_users…` |
| A faulty or malicious file changes nothing, and every fault is told | `SaveAndLoadTest::test_faulty_file…`, `…every_fault…`, `…no_page_can_be_made…` |
| Loading replaces all but the users, needs a trial run and a backup | `SaveAndLoadTest::test_it_takes…`, `…on_the_screen…`, `…without_a_backup…` |
| The full backup is whole, private, overwrites nothing, and can be put back | `BackupTest` |
| Putting back a backup: only a sound one of this program, the present state is saved, nobody stays logged in, a failure changes nothing | `RestoreTest` |
| Updating: backup first, all the steps or none, nothing is lost, a newer database is not touched | `UpdateTest`, `tests/packages/probe.py` |
| Until the update succeeds the editor is closed and the start page works | `UpdateTest`, `tests/packages/probe.py` |
| Every installation has a key of its own, no package has one | `UpdateTest::test_every_installation…` |
| Installing from the guide alone, on a clean computer | `tests/packages/probe.py` |
| The same number of version everywhere, nothing is released without a number and a list of changes | `ReleaseTest`, `bin/check-release` |
| The handbooks name what is on the screen, in both languages | `HandbookTest` |
| The tables of "Reference" are those of the program | `ReferenceTest` |
| What is half written in a panel, or at Look, is not closed without a question; an unchanged one is | `tests/pictures/panels.cjs` |
| Every button in the lists has a name | `EditorScreensTest::test_every_button…` |
| Where the links of the editor lead does not depend on what a visitor sends, and has the port | `VisitorAddressTest::test_only_the_address…`, `tests/packages/probe.py` |
| Data files, addresses, internal networks and private words are stopped before uploading, from the history too | `tests/check-repo.sh` |
| Trial run writes nothing, counts match | `ImportLegacyTest` |

## Languages

One file per language: `lang/en.json` is the pattern, a new language is a translated copy of it, here or in the folder `lang` of the installation. The key is the English text itself, so a missing one appears in English. Error messages of fields start with `validation.`. `LanguageTest` lists missing and unneeded texts, and any text left in the code. The name of a language comes from PHP itself (`Languages::names()`).

## Login limits

- Ten wrong passwords for the same account from the same computer: 15 minutes of lock for that pair.
- A hundred attempts for one account from anywhere: 15 minutes for the account. A locked computer does not count towards it, so one computer cannot lock an account.
- Filament's own limit: five attempts a minute per address.
- An IPv6 computer counts by its /64 network.
- To lift every lock: `php artisan cache:clear`.

## Pitfalls

- **Debian's `fastcgi_params` gives `HTTP_HOST` without the port.** `install/nginx.conf` sets it again after it, otherwise the screens refer to port 80.
- **An empty cell of a list is still a button** if a click on the row opens it. Its state has to be `null`, then the usual placeholder names it for screen readers.
- **Laravel Prompts brings its own English words:** give `yes`, `no` and a text in `required`. `LanguageTest` looks for them.
- **A question of Laravel Prompts is cut to the width of the window.** Whatever has to be read goes on a line of its own before it.
- **Debian's own Docker image forbids services to start** (`policy-rc.d`); `tests/packages/debian.Dockerfile` takes that away, otherwise PHP-FPM would seem to be missing from the guide.
- **`docker cp` into a container** makes a file of root that the program cannot read, so the guide sends a backup in through `cat`.
- **`app()->setLocale()` also overwrites `config('app.locale')`.** The language of the installation is `Languages::ofInstallation()`; with the other one the start page would turn into the language of whoever saves.
- **`VACUUM INTO` cannot run in a transaction,** and the panel wraps every action in one: `->databaseTransaction(false)`. Tests with `RefreshDatabase` run in one too, so `BackupTest` has a database of its own.
- **A schema cannot refer to another one as `$this->form`** while it is being made; use `EmbeddedSchema::make('form')`.
- **The upload field goes on showing a file** after the state is emptied; a new `key()` makes the browser start it again.
- **The calendar of Filament** (`DatePicker::native(false)`) gives a time along with the day, which the rules of `Message` refuse. The one of the browser is in use.
- **`openspout/openspout` is left out** with `replace` in `composer.json`: only the Excel import and export of Filament need it, the program has none, and on 2026-12-23 it had an open vulnerability. Using `ImportAction` or `ExportAction` would fail until it is put back.
- **Container variables win in the tests:** Laravel looks at `$_SERVER` first, so a variable set in `compose.yml` can only be overridden in `phpunit.xml` with `<server … force="true">`.
- **`reorderable()` of Filament bypasses the models.** `ManageContent::reorderTable()` replaces its saving; a list on any other page needs the same.
- **Livewire puts marks of its own** (`<!--[if BLOCK]>`) into every view made while it renders, even into a `<title>`. `Preview::outsideLivewire()` switches that off for the start page.
- **A native list shows its first option as chosen** even if the value is empty. Give it a default.
- **Filament closes a panel without a word** if its item cannot be found any more; `TellsWhenItemIsGone` tells it.
- **`map(intval(...))` on a collection** passes the key as the number base. Write a closure.
- **Some containers give every new file to everyone** (umask 0). `bootstrap/app.php` sets a stricter one, and every `migrate` makes the database private.
- **`$this->changes` in a model** is Eloquent's own variable, not a column: `getAttributeValue('changes')`.
- **SQLite and triggers:** rebuilding `audit_logs` drops the triggers that protect it; create them again.
- **After a fatal error** PHP has a `500` status line of its own that `http_response_code()` does not replace; `Front::send()` sets the whole line.
- **No absolute address in the views of the start page:** the first visitor's request may publish, and its `Host` header must not get into the page of the others.
- **Tests never touch the real pages:** `tests/TestCase.php` gives each one a folder of its own. `app(Publisher::class)` is one for the whole request, `PageStore` can be swapped (`tests/Support/FaultyStore.php`).
- **Content Security Policy of the screens** (the start page has a strict one of its own) allows inline scripts and `eval`, because Filament needs them. It does stop everything from outside.
