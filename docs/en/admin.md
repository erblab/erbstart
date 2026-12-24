# Handbook for admins

An admin can do everything: besides the content also the units, the look, the users. The content itself (links, messages, order) is in the [handbook for editors](editor.md); installing, updating and backups are in the [installation guide](installation.md). All three are under **Handbooks** in the menu too. Bold words are on the screen exactly like this.

## The first steps

1. Menu: **Units**, then **New unit**. For a home or a small team a single one is enough, and everybody gets its page.
2. Menu: **Categories**, then **New category**. These are the cards of the page, for example "Daily" or "Tools".
3. Menu: **Links**, then **New link**.
4. Menu: **Look**: title, logo, colours.
5. Menu: **Users**: whoever helps you with the links.

## Units and networks

A unit is a part of the company with a page of its own. Visitors do not log in: the program recognises the network their computer is on.

![A unit with its networks](pictures/unit.png)

- **Name**: it is at the top of the page.
- **Short name**: it is in the title of the browser tab and on the lists of the editor. It can be left empty.
- **Address part**: the page of the unit is at this address, from other networks too, for example `/office`.
- **Networks**: one on each line, for example `192.0.2.0/24`. The person who looks after the network can tell them. If several units match, the narrowest network wins.
- **Download enabled**: whether visitors can save the page as a file that opens without the internet.
- **Where a unit is chosen**: an **Icon** and a **Short description** can stand next to the name of the unit there, for example "Papers, letters". Both can be left empty.

From an unknown network, for example from home, the visitor chooses a unit, and the browser remembers it. This can be changed: [Choosing a unit](#choosing-a-unit).

This is a convenience, not a protection: anyone can open the page of any unit. Nothing confidential belongs there.

### Is the network right?

Open **Network check** on a computer of the unit. It tells the address of that computer and the unit it gets.

![Network check](pictures/network-check.png)

If it shows the same address on every computer, there is a proxy in between: [what to do](installation.md#behind-a-reverse-proxy).

## Who sees a link

Under **Who sees it** in the form of a link:

- **Every unit**: also in units added later. Only an admin can change such a link.
- **Only these units:** the editors of these units can change it, if it belongs to nobody else.

Under **Different in a unit** a common link can have another address or note in one of the units.

With a single unit neither of them is on the form: everybody sees every link.

## Categories

**Title**, **Icon** and **Column** (counted from the left). An empty category is not on the page. Only an empty one can be deleted, so move its links first.

## Look

![The look with its preview](pictures/look.png)

- **Logo**: PNG, JPG or WebP. Next to it there is room for two lines of text.
- **Ready-made colours**: ten sets. Choosing one fills in the four colours below, and each can be changed.
- The colour of the letters and the dark colours are reckoned by the program, so everything stays readable.
- **Typeface**, **Columns** and **Language**: of the start page.
- **Light or dark**: with **Follow the computer** visitors can switch it at the bottom of the page.

Nothing is on the page until you save it.

### Choosing a unit

The part **Choosing a unit** of the look decides what a computer on an unknown network gets. With a single unit it has no effect. The preview shows it if you choose **From an unknown network** above it.

- **Automatic**: the visitor chooses a unit, and the browser remembers it. This is how it is unless you change it.
- **Switched off**: a message appears, and nobody can choose. What was chosen earlier does not count. The page of a unit still opens at its own address.
- The program arranges the units by itself: up to five are below each other, more are in two or three columns. On a phone there is always one column.
- The title and the text of both can be given. An empty field means the usual words.
- **Each page only from its own network**: it is there while choosing is switched off. The page of a unit and its download then open only on its own computers. The computers of another unit are led to their own page, unknown ones get the message.

Before switching it off, give every unit its networks; the form names those that have none. Then look at **Network check** on some computers. The list next to **Start page** has only what opens from your computer.

If you limit the pages to their networks, that holds for you too: from elsewhere the **View** link does not open them, only the preview shows them. A file that has already been downloaded stays with whoever has it.

This too is a convenience, not a protection. If a page really has to be closed, do it on the server, for example with a list of addresses in Traefik.

## Users

1. Menu: **Users**, then **New user**.
2. **User name**: used for logging in, without accents.
3. **Role**: an **Editor** writes the content of the units chosen under **Units**, an **Admin** can do everything.
4. **Password**: at least 14 characters; several unrelated words make a good one. The user can change it later.

- If somebody has forgotten the password, click the user and give a **New password**.
- If somebody leaves, switch off **Active**. The user is logged out at once. The log keeps what they have done.
- The last admin cannot be deleted or switched off. It is good to have two admins.

## Log and trash

- **Log**: who changed what and when, with the old and the new value. It cannot be changed or deleted.
- **Trash**: everything deleted can be restored from here. Only an admin can use **Delete for good**.

## Save and load

![Save and load](pictures/save-and-load.png)

**Save to a file** makes a single file of the units, the links, the messages and the look. It is good for keeping a state or for carrying it into another installation. There are no users and no passwords in it.

Loading it:

1. Choose the file, then **Check the file**. The program tells what would change. A faulty file changes nothing.
2. **Load it**. What is in the file takes the place of everything there is, and the trash is emptied. The users stay. A full backup is made before.

This is not a full backup: for that see the [installation guide](installation.md).

## Now and then

- Make a full backup regularly, and copy it to another computer.
- Try once whether you can put it back.
- Update when there is a new version; [what has changed](../../CHANGELOG.md).
- Your version is at the bottom of the menu, and in the menu of your initials.
