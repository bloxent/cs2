"""Pretends to be a Counter-Strike 2 server for the tests: a console, a map, bots, and the files the real one has.
Nothing here comes from the game itself. How "status" looks is taken from what people posted in public, see README, "What was tried"."""
import os, re, sys, time

CSGO = 'game/csgo'
INFO = CSGO + '/gameinfo.gi'
FRESH = '''"GameInfo"
{
\tgame \t\t"Counter-Strike 2"
\tFileSystem
\t{
\t\tSearchPaths
\t\t{
\t\t\tGame_LowViolence\tcsgo_lv // Perfect World content override

\t\t\tGame\tcsgo
\t\t\tGame\tcsgo_imported
\t\t\tGame\tcore
\t\t}
\t}
}
'''


def read(path):
    try:
        with open(path, encoding='utf8') as file:
            return file.read()
    except OSError:
        return ''


def write(path, text):
    os.makedirs(os.path.dirname(path) or '.', exist_ok=True)
    with open(path, 'w', encoding='utf8') as file:
        file.write(text)


def note(line):
    with open('told.txt', 'a', encoding='utf8') as file:
        file.write(line + '\n')


def say(line):
    print(line, flush=True)


def value(name, usual):
    at = [i for i, one in enumerate(sys.argv) if one.lstrip('+-') == name]
    return sys.argv[at[0] + 1] if at and at[0] + 1 < len(sys.argv) else usual


if not os.path.exists(INFO):
    write(INFO, FRESH)
write(CSGO + '/steam.inf', 'ClientVersion=2000500\nPatchVersion=1.41.2.5\nProductName=cs2\nappID=730\n')
for name in ['de_dust2', 'de_inferno', 'cs_office', 'ar_shoots', 'awp_own', 'de_dust2_vanity', 'lobby_mapveto']:
    os.path.exists(f'{CSGO}/maps/{name}.vpk') or write(f'{CSGO}/maps/{name}.vpk', 'x')
cvars = {}
people = [[0, 'BOT', 'Albert'], [2, '01:23', 'A "quoted"; name'], [3, '1:02:03', 'لاعب']]
now = {'map': value('map', 'de_dust2')}
metamod = bool(re.search(r'^\s*Game\s+csgo/addons/metamod\s*$', read(INFO), re.M)) and os.path.exists(CSGO + '/addons/metamod/bin/linuxsteamrt64/metamod.2.cs2.so')
sharp = metamod and os.path.exists(CSGO + '/addons/metamod/counterstrikesharp.vdf') and os.path.exists(CSGO + '/addons/counterstrikesharp/bin/linuxsteamrt64/counterstrikesharp.so')
shape = 'new'


def plugins():
    folder = CSGO + '/addons/counterstrikesharp/plugins'
    return [one for one in sorted(os.listdir(folder)) if os.path.exists(f'{folder}/{one}/{one}.dll')] if os.path.isdir(folder) else []


loaded = plugins() if sharp else []


def run(name):
    for line in read(f'{CSGO}/cfg/{name}.cfg').split('\n'):
        part = re.match(r'\s*(\w+)\s+(?:"([^"]*)"|(\S+))', line)
        if part:
            cvars[part[1].lower()] = part[2] if part[2] is not None else part[3]


def status():
    if shape == 'odd':
        say('Something nobody has seen before 10.1.2.3:27005')
        return
    bots = sum(1 for one in people if one[1] == 'BOT')
    head = f'players  : {len(people) - bots} humans, {bots} bots ({value("maxplayers", "10")} max) (not hibernating) (unreserved)'
    if shape == 'old':
        say('hostname: ' + cvars.get('hostname', 'Test'))
        say('version : 1.38.0.1 secure')
        say('udp/ip  : 10.1.2.3:27015')
        say('map     : ' + now['map'])
        say(head)
        say('# userid name uniqueid connected ping loss state rate adr')
        for number, since, name in people:
            say(f'# {number} "{name}" BOT active' if since == 'BOT' else f'# {number} 1 "{name}" STEAM_1:1:22202 {since} 35 0 active 196608 10.1.2.3:27005')
        say('#end')
        return
    say('Server:  Running [0.0.0.0:27015]')
    say('----- Status -----')
    say('hostname : ' + cvars.get('hostname', 'Test'))
    say('version  : 1.41.2.5/14125 10500 secure  public')
    say('udp/ip   : 0.0.0.0:27015 (public 10.1.2.3:27015)')
    say(head)
    say('---------spawngroups----')
    say(f'loaded spawngroup(  1)  : SV:  [1: {now["map"]} | main lump | mapload]')
    say('---------players--------')
    say('  id     time ping loss      state   rate adr name')
    say("65535 [NoChan]    0    0 challenging      0unknown ''")
    for number, since, name in people:
        say(f"{number:5} {since:>8}    0    0     active      0 '{name}'" if since == 'BOT' else f"{number:5} {since:>8}   35    0     active 786432 10.1.2.3:27005 '{name}'")
    say('#end')


run('server')
say(f'metamod {"on" if metamod else "off"}, sharp {"on" if sharp else "off"}, plugins {",".join(loaded)}')
note(f'START {now["map"]} metamod={int(metamod)} sharp={int(sharp)} plugins={",".join(loaded)}')
time.sleep(1)
say('Running the pretended game')
for line in sys.stdin:
    line = line.strip()
    if not line:
        continue
    note(line)
    word, _, rest = line.partition(' ')
    rest = rest.strip()
    if word == 'quit':
        say('Bye')
        break
    elif word == 'status':
        status()
    elif word == 'changelevel':
        now['map'] = rest
    elif word == 'pretend_link':
        write('linked.txt', 'mine 1')
        os.path.lexists(CSGO + '/cfg/gamemode_casual_server.cfg') or os.symlink('../../../linked.txt', CSGO + '/cfg/gamemode_casual_server.cfg')
    elif word == 'host_workshop_map':
        now['map'] = 'ws_' + rest
    elif word == 'kickid':
        people = [one for one in people if str(one[0]) != rest.split(' ')[0]]
    elif word == 'exec':
        run(rest)
        say(f'hostname is {cvars.get("hostname", "")}')
    elif word == 'meta':
        say('Listing 1 plugin: CounterStrikeSharp' if sharp else ('Listing 0 plugins' if metamod else 'Unknown command: meta'))
    elif word == 'css_plugins':
        say(f'List of all plugins: {", ".join(loaded)}' if sharp else 'Unknown command: css_plugins')
    elif word == 'pretend_shape':
        shape = rest
    elif word == 'pretend_empty':
        people = [one for one in people if one[1] == 'BOT']
    elif word == 'pretend_update':
        write(INFO, FRESH.replace('Counter-Strike 2', 'Counter-Strike 2 '))
        say('Updated')
note('STOP')
