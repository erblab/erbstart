# Changes

The newest version is at the top. The numbers mean: first a change that needs your attention, then new features, then corrections.

## 0.9.0 — 2026-12-24

- Under the login a link leads back to the start page.
- One of the packages inside is newer, because a security flaw was found in the earlier one. The program did not use the part that was affected.
- The installation guide tells at its start that the server should run Linux and when `https` is needed, and further on why the name of the folder matters, what the address is with another port, and how to remove the program.
- The handbooks tell about the short name of a unit, about what is not on the form with a single unit, and how to see the names in the menu.

## 0.8.0 — 2026-12-24

The first public version. The earlier ones below were only used by ourselves and cannot be downloaded.

- The name of the program at the bottom of every page leads to its own page, start.erb.hu, instead of the repository.
- How to report a bug or a security issue, and what is developed and what is not, is in the README and in SECURITY.md.

## 0.7.0 — 2026-12-24

- The handbooks are in the editor too, at the end of the menu: in the language of the user, and for editors only the one meant for them.
- "Start page" at the top of the editor opens the page that this computer gets with one click. The arrow next to it lists the pages of the units and the page for choosing, as far as they open from there.
- The editor and the login have the word mark of erbstart, whatever logo the start page has. The version is at the bottom of the menu.

## 0.6.0 — 2026-12-24

- Choosing a unit can be switched off at the look. An unknown network then gets a message, and nothing chosen earlier counts. The form warns about units without a network. After the update everything works as before until you change it.
- The words of the page for choosing and of the message can be given.
- A unit can have an icon and a short description; they appear where a unit is chosen, and the form of the unit shows them there. Without them the page is as it was.
- On the page for choosing many units are in two or three columns; on a phone always in one.
- With choosing switched off, each page can be limited to its own network, its download too.
- The preview of the look can show what an unknown network gets, and the network check tells it too.
- In Hungarian the start page and the error pages speak formally to the visitor.
- At the bottom of every page the logo of erb is in colour and a little bigger, the text a little smaller.

## 0.5.0 — 2026-12-24

The first version with packages: a Docker image for amd64 and arm64, and a ZIP for an own web server.

- The start page: the links of the visitor's unit by network, search, messages, light and dark, download as a file.
- The editor: every menu item with a live preview, rights by unit, log, trash, saving and loading.
- The look: logo, four colours, ten ready-made sets, eight typefaces.
- At the bottom of every page: "erbstart © 2026–2027 er[b]", leading to the program and to its maker, with a logo for light and one for dark.
- English and Hungarian; a new language is a single file.
- `erbstart:update` installs and updates: backup first, then all the steps or none of them. While the database and the program do not belong together, the editor is closed and the start page goes on working.
- A form with something unsaved in it does not close without a question.
- `erbstart:backup` and `erbstart:restore` for a full backup and for putting it back.
