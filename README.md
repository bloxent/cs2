# Counter-Strike 2

Everything a Counter-Strike 2 server needs, on one page: maps and modes, players, settings as a form, Metamod and CounterStrikeSharp with their
plugins, and the admins of the game.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

![The overview of a Counter-Strike 2 server: map, players, memory and what needs attention](art/page.webp)

This is not an official tool. It has nothing to do with Valve, the makers of the game, nor with the makers of Metamod:Source and CounterStrikeSharp.

## What you get

A page "Counter-Strike 2" on every server that runs the game:

- **Overview.** Running or not, map, players, memory and version, and in sentences what deserves a look. The best known trouble of these servers is
  one of them: every update of the game writes `game/csgo/gameinfo.gi` anew and takes out the line that loads Metamod, and with it all plugins. One
  press puts it back. A switch does it by itself after every update, and another one restarts the server as soon as nobody plays.
- **Maps and modes.** The maps on the server with the modes their names speak for, maps and collections of the Workshop by number or address,
  favourites, and an order of maps in `gamemodes_server.txt`.
- **Players.** Who is on, a message to everybody, and a kick with a reason.
- **Settings.** `server.cfg` as a form with a search, and a form of its own for each mode. Remarks and lines this extension does not know stay as
  they are. Passwords are covered: the page only says whether one is set.
- **Plugins.** Metamod and CounterStrikeSharp, new, updated or taken away. Plugins from a release on GitHub or from a zip of your own, on, off or
  deleted.
- **Admins.** Who is an admin in the game, with rights in plain words, groups and immunity.

Every change to a file is kept with a copy, and "Take back" brings the file back as it was, unless somebody changed it since.

In English, Arabic, German, French, Spanish, Russian and Chinese.

## Every feature in pictures

The pictures show the real page with a pretended server and made-up people.

### See how the server is doing

Map, players and memory stand on top. Below is what needs attention, each with a button that helps, and whether the plugins load.

![Overview with a running server, the map, six players and the state of Metamod and CounterStrikeSharp](art/page.webp)

### Change the map and set the order

Maps you like stay as favourites with their mode. The order decides what is played after a match.

![Favourite maps and an order of four maps that can be moved up and down](art/maps.webp)

### Look after the players

Who is on, for how long and with which ping. Send a message to everybody, or kick somebody with a reason.

![List of players with their time and ping and a button to kick](art/players.webp)

### Change the settings

Search by name or by the word in the file, for the whole server or for one mode. A password is never shown, only whether one is set.

![Settings form with the name of the server, covered passwords and a search](art/settings.webp)

### Keep the plugins in order

Metamod and CounterStrikeSharp with their versions, and each plugin with a switch. What is deleted is put aside first and can come back.

![Metamod and CounterStrikeSharp with versions, and five plugins of which one is off](art/plugins.webp)

### Say who may do what in the game

People and groups with their rights in plain words. You see the whole list before it is saved.

![Three admins and two groups with their rights](art/admins.webp)

### Restart with a warning

Everybody in the game reads a message first.

![Dialog to restart that says what the players will read](art/restart.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same overview in Arabic, laid out from right to left"> <img src="art/phone.webp" width="26%" alt="The overview on a phone">

## No ban, and why

The page offers no ban. The game has a command for it, but it is marked as one for development only, so nobody can promise that it holds. Real bans
come with an admin plugin for CounterStrikeSharp and its own commands.

## Rights

A helper needs a right of this extension and the right of the panel for what is done with it. All of them are off for helpers until you give them.

| Right | For |
|---|---|
| View | the page and the overview |
| Maps | maps, modes, favourites and the order of maps |
| Players | the list, messages and kicks |
| Settings | the forms |
| Plugins | the two programs, plugins, and the line in `gameinfo.gi` |
| Admins | the admins of the game |

A plugin can do anything the server can do. Give that right only to people you trust with the whole server.

## Settings

Admin, Extensions, Counter-Strike 2:

| Setting | At the start | |
|---|---|---|
| Eggs of the game | empty | Empty: recognised by themselves |
| Ask GitHub and Steam | on | Off: no programs, plugins or names from outside |
| Largest archive | 200 MB | |
| Changes kept | 20 | The copies of older ones are cleared away. Of whole programs and plugins the last three stay |

## What leaves the panel

Nothing by itself. When somebody asks for a program, a plugin or news of them, the panel asks `api.github.com` and fetches from `github.com`. When
somebody types a profile address with a name in it, it asks `steamcommunity.com`. Only by https, with a limit of time and size, and never into a private
network. Where GitHub names a checksum the file has to match it. An administrator can switch all of this off.

If the machine of a server breaks off in the middle of a change, nothing is lost: what was moved is put back as soon as it answers again.

An archive is looked through before it is unpacked: one with links, with a way out of its folder, with a password or far too large is refused. Then only
the known places of a plugin are taken over.

## What was tried, and what was not

This extension was tried with a **pretended** game (`tests/game.py`), not with the real one. What the game itself does was taken from public pages.
Looked at for real, in December 2026: the newest
releases of Metamod (2.0.0.1494) and CounterStrikeSharp (1.0.381, with and without its runtime) were fetched by the code of this extension, matched their
checksums and were laid out as expected. They were not run.

Not confirmed on a real server:

- How `status` answers. Two known shapes are read, an older one and that of Counter-Strike 2. An answer that is neither is shown as it is.
- That `changelevel`, `host_workshop_map`, `host_workshop_collection`, `mapgroup`, `kickid` and `exec` do here what they are known for, also while the
  server rests because nobody plays.
- That each mode reads its own file `gamemode_<mode>_server.cfg` after `server.cfg`.
- That the game follows the order of maps in `gamemodes_server.txt`. After a restart it needs `+mapgroup mg_panel` in the start command, and the page
  says so when it is missing.
- That CounterStrikeSharp notices a changed plugin while the game runs. The page promises it from the next start.

If something is different on your server, please open an issue with the answer the page shows.

## Install

    blx install https://github.com/bloxent/cs2

You need Pterodactyl v2 and [blx](https://github.com/bloxent/bloxent). Without blx: take the `.blx` file from the newest release, rename it to
`.pteroext` and upload it under Admin, Extensions. The queue worker and the scheduler of the panel have to run, as the panel itself needs them.

Seven languages: English, Arabic, German, French, Spanish, Russian, Chinese. The panel takes the word in its menu from the package, so that one stays
English unless the extension [Languages](https://github.com/bloxent/languages) is installed.

The page appears by itself where the start command, the egg or its app number (730) says Counter-Strike 2. For an egg with another name, write it into the
settings of the extension.

## Remove it

    blx remove cs2

Remove it in the admin area. What was changed in the game stays as it is: settings, plugins, admins and maps. The line of Metamod is no longer put back by
itself. The folder `.cs2` in the files of the server stays too, with the copies of what was changed. Delete it when you no longer need them.

## Build and test

```
npm install
npm run build
bash tests/run.sh <name of a local test panel>
```

The tests make a server and people of their own and take only those away again. Never run them on a panel people use.

## Licence

[PolyForm Perimeter 1.0.0](LICENSE).

The line "Bloxent by Zrzur" has to stay visible. Where it is removed or hidden, the extensions of Bloxent stop until it is back. The panel, its servers and its files are not touched, and nothing is sent to us. Other changes to the code are allowed as the license says.
