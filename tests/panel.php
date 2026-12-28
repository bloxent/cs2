<?php

// Every route, with and without its right, on a real server that only pretends to be the game. GitHub is pretended here too. php panel.php inside the panel.
declare(strict_types=1);

namespace {
    require __DIR__.'/setup.php';

    use Cs2\Change;
    use Cs2\Changes;
    use Cs2\GameInfo;
    use Cs2\Keep;
    use Cs2\Place;
    use Cs2\Watch;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\File;
    use Illuminate\Support\Facades\Http;
    use Pterodactyl\Facades\Daemon;
    use Pterodactyl\Models\Subuser;

    const INFO = '/game/csgo/gameinfo.gi';
    const CFG = '/game/csgo/cfg/server.cfg';
    const SHARP = 'game/csgo/addons/counterstrikesharp';
    $text = fn (string $path): ?string => rescue(fn () => $files->getContent('/'.ltrim($path, '/')), null, false);
    $has = fn (string $path): bool => (new Cs2\ServerFiles($server))->has($path);
    $line = fn (): string => GameInfo::state($text(INFO));
    $problems = fn (): array => array_column($json('problems') ?? [], 'word');

    // The pretended GitHub: three releases, the second Metamod is newer
    $box = sys_get_temp_dir().'/cstwo-panel';
    File::deleteDirectory($box);
    mkdir($box);
    $zip = function (string $name, array $in, ?Closure $more = null) use ($box): string {
        $zip = new ZipArchive;
        $zip->open("$box/$name", ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($in as $path => $body) {
            $zip->addFromString($path, $body);
        }
        $more && $more($zip);
        $zip->close();

        return (string) file_get_contents("$box/$name");
    };
    $tar = function (string $mark) use ($box): string {
        File::deleteDirectory("$box/mm");
        mkdir("$box/mm/addons/metamod/bin/linuxsteamrt64", 0777, true);
        foreach (['metamod.vdf', 'metamod_x64.vdf', 'metamod/README.txt', 'metamod/metaplugins.ini', 'metamod/bin/linuxsteamrt64/metamod.2.cs2.so'] as $one) {
            file_put_contents("$box/mm/addons/$one", $mark);
        }
        exec('tar -czf '.escapeshellarg("$box/mm.tar.gz").' -C '.escapeshellarg("$box/mm").' addons');

        return (string) file_get_contents("$box/mm.tar.gz");
    };
    $sharp = fn (string $mark, bool $runtime): array => ['addons/metamod/counterstrikesharp.vdf' => $mark, 'addons/counterstrikesharp/bin/linuxsteamrt64/counterstrikesharp.so' => $mark, 'addons/counterstrikesharp/api/CounterStrikeSharp.API.dll' => $mark,
        'addons/counterstrikesharp/configs/admins.example.json' => '{}', 'addons/counterstrikesharp/gamedata/gamedata.json' => '{}', 'addons/counterstrikesharp/plugins/.keep' => ''] + ($runtime ? ['addons/counterstrikesharp/dotnet/dotnet' => $mark] : []);
    $hub = [];
    $release = function (string $repo, string $tag, array $assets, bool $digest = true) use (&$hub): void {
        $hub[$repo] = ['tag' => $tag, 'assets' => $assets, 'digest' => $digest];
    };
    $release('alliedmodders/metamod-source', '2.0.0.1494', ['mmsource-2.0.0-git1494-linux.tar.gz' => $tar('one'), 'mmsource-2.0.0-git1494-windows.zip' => 'x']);
    $release('roflmuffin/CounterStrikeSharp', 'v1.0.381', ['counterstrikesharp-linux-1.0.381.zip' => $zip('s.zip', $sharp('one', false)), 'counterstrikesharp-with-runtime-linux-1.0.381.zip' => $zip('r.zip', $sharp('one', true))]);
    $release('someone/Rounds', 'v1', ['Rounds.zip' => $zip('p.zip', ['addons/counterstrikesharp/plugins/Rounds/Rounds.dll' => 'one', 'addons/counterstrikesharp/configs/plugins/Rounds/Rounds.json' => '{"a":1}', 'README.md' => 'x'])], false);
    // What a run before was told is no longer true. Only our own keys: the cache belongs to the whole panel.
    $forget = fn (): array => array_map(fn (string $repo): bool => Cache::forget('cs2:release:'.hash('sha256', "$repo ")), array_keys($hub));
    $forget();
    $asked_out = [];
    $spoil = false;
    $node = $server->node->getConnectionAddress();
    Http::fake(function ($request) use (&$hub, &$asked_out, &$spoil, $node) {
        $url = $request->url();
        // The node is the real one.
        if (str_starts_with($url, $node)) {
            return null;
        }
        $asked_out[] = $url;
        if (preg_match('~^https://api\.github\.com/repos/([^/]+/[^/?]+)/releases~', $url, $part) === 1 && isset($hub[$part[1]])) {
            $one = $hub[$part[1]];
            $shown = ['tag_name' => $one['tag'], 'draft' => false, 'prerelease' => true, 'assets' => array_map(fn (string $name, string $body): array => ['name' => $name, 'size' => strlen($body), 'digest' => $one['digest'] ? 'sha256:'.hash('sha256', $body) : null,
                'browser_download_url' => "https://github.com/$part[1]/releases/download/$one[tag]/$name"], array_keys($one['assets']), $one['assets'])];

            return Http::response(str_contains($url, '/tags/') ? $shown : [$shown]);
        }
        if (preg_match('~^https://github\.com/([^/]+/[^/]+)/releases/download/[^/]+/(.+)$~', $url, $part) === 1 && isset($hub[$part[1]]['assets'][$part[2]])) {
            $body = $hub[$part[1]]['assets'][$part[2]];
            $spoil && $body = strrev($body);
            $from = preg_match('/bytes=(\d+)-/', $request->header('Range')[0] ?? '', $at) === 1 ? (int) $at[1] : 0;

            return Http::response(substr($body, $from), $from > 0 ? 206 : 200, ['Content-Length' => strlen($body) - $from]);
        }

        return Http::response('', 404);
    });

    // Who may what: each route needs its right, and nobody else gets in
    $routes = [
        ['view', [], 'GET', '/now', []], ['view', [], 'GET', '/overview', []],
        ['view', ['control.stop', 'control.start', 'control.restart'], 'POST', '/restart', []],
        ['maps', [], 'GET', '/maps', []], ['maps', ['control.console'], 'POST', '/maps', ['kind' => 'map', 'value' => 'de_dust2']],
        ['maps', [], 'PUT', '/maps/favourites', ['do' => 'add', 'kind' => 'map', 'value' => 'de_dust2']], ['maps', ['file.update'], 'PUT', '/maps/cycle', []],
        ['players', ['control.console'], 'GET', '/players', []], ['players', ['control.console'], 'POST', '/players/say', ['text' => 'x']], ['players', ['control.console'], 'POST', '/players/kick', ['id' => 1, 'name' => 'x']],
        ['settings', ['file.read-content'], 'GET', '/settings', []], ['settings', ['file.update'], 'PUT', '/settings', []],
        ['plugins', ['file.read-content'], 'GET', '/plugins', []], ['plugins', ['file.read-content'], 'GET', '/plugins/news', []], ['plugins', ['control.console'], 'POST', '/plugins/ask', []],
        ['plugins', ['file.archive'], 'POST', '/plugins/program', ['what' => 'metamod']], ['plugins', ['file.delete'], 'POST', '/plugins/program/remove', ['what' => 'metamod']], ['plugins', [], 'POST', '/plugins/find', ['address' => 'x']],
        ['plugins', ['file.archive'], 'POST', '/plugins/install', []], ['plugins', ['file.update'], 'PUT', '/plugins/turn', []], ['plugins', ['file.delete'], 'POST', '/plugins/delete', []], ['plugins', ['file.create'], 'POST', '/plugins/upload', []],
        ['plugins', ['file.delete'], 'POST', '/plugins/forget', []], ['plugins', ['file.update'], 'PUT', '/line', ['on' => true]], ['plugins', ['file.update'], 'PUT', '/keep', []],
        ['admins', ['file.read-content'], 'GET', '/admins', []], ['admins', [], 'POST', '/admins/account', ['typed' => 'x']], ['admins', ['file.update'], 'PUT', '/admins', []],
    ];
    $helper = Subuser::query()->where('user_id', $some->id)->where('server_id', $server->id)->firstOrFail();
    foreach ($routes as [$ours, $panel, $method, $path, $body]) {
        $is("nobody: $method $path", 401, $ask(null, $method, $path, $body));
        $is("a stranger: $method $path", true, in_array($ask($stranger, $method, $path, $body), [403, 404], true));
        foreach (["ext.cs2.$ours", ...$panel] as $right) {
            $helper->update(['permissions' => ['websocket.connect', ...array_values(array_diff($all, [$right]))]]);
            $is("without $right: $method $path", 403, $ask($some, $method, $path, $body));
        }
    }
    $helper->update(['permissions' => ['websocket.connect', ...array_values(array_diff($all, ['startup.update']))]]);
    $is('here', [200, true], [$ask($viewer, 'GET', '/here'), $json('fits')]);
    // The panel has to count Plans among its extensions, or nobody asks it.
    $mark = function (Pterodactyl\Services\Extensions\ExtensionRepository $all): void {
        $enabled = $all->enabled();
        (new ReflectionProperty($all, 'enabled'))->setValue($all, $enabled->put('plans', $enabled->get('cs2')));
    };
    $mark($app->make(Pterodactyl\Services\Extensions\ExtensionRepository::class));
    Plans\Plans::$open = false;
    $is('closed by the seller', 403, $ask($full, 'GET', '/overview'));
    Plans\Plans::$open = true;

    // Before the first start there is no game
    $is('overview', 200, $ask($full, 'GET', '/overview'));
    $is('no game yet', ['offline', ['no_game', 'no_token'], 'competitive', 16], [$json('state'), $problems(), $json('mode'), $json('most')]);
    $is('without the right to read nothing is said', [200, null], [$ask($viewer, 'GET', '/overview'), $json('parts')]);
    $is('official maps', [200, 'ar_baggage'], [$ask($full, 'GET', '/maps'), $json('maps.0.name')]);
    $is('nothing to speak with', [409, 'offline'], [$ask($full, 'POST', '/players/say', ['text' => 'x']), $json('stop')]);

    $power('start');
    $is('running', 'running', $state());
    $is('overview', 200, $ask($full, 'GET', '/overview', ['new' => 1]));
    $is('what it says', ['de_dust2', 2, 1, 16, '1.41.2.5', 'off'], [$json('look.map'), $json('look.humans'), $json('look.bots'), $json('look.most'), $json('version'), $json('parts.line')]);

    // Players
    $is('players', 200, $ask($full, 'GET', '/players', ['new' => 1]));
    $is('names', ['Albert', 'A "quoted"; name', 'لاعب'], array_column($json('status.players') ?? [], 'name'));
    $is('say', 200, $ask($full, 'POST', '/players/say', ['text' => 'Hi "all"; quit']));
    $is('kick', [200, true], [$ask($full, 'POST', '/players/kick', ['id' => 2, 'name' => 'A "quoted"; name', 'reason' => 'x"; quit']), $json('gone')]);
    $is('another person has the number by now', [409, 'left'], [$ask($full, 'POST', '/players/kick', ['id' => 3, 'name' => 'Somebody']), $json('stop')]);
    $is('what the console got', [true, true, 'running'], [in_array("say \"Hi 'all', quit\"", $told(), true), in_array("kickid 2 \"x', quit\"", $told(), true), $state()]);
    $is('bad input', [422, 422], [$ask($full, 'POST', '/players/say', ['text' => '']), $ask($full, 'POST', '/players/kick', ['id' => -1, 'name' => 'x'])]);
    Daemon::server($server)->commands('pretend_shape old');
    $is('the older answer', [200, '76561197960310133'], [$ask($full, 'GET', '/players', ['new' => 1]), array_column($json('status.players') ?? [], 'steam', 'id')[3] ?? null]);
    Daemon::server($server)->commands('pretend_shape odd');
    $is('an answer nobody knows is shown', [200, null, true, false], [$ask($full, 'GET', '/players', ['new' => 1]), $json('status'), str_contains((string) $json('raw'), 'nobody has seen'), str_contains((string) $json('raw'), '10.1.2.3')]);
    Daemon::server($server)->commands('pretend_shape new');

    // Maps
    $is('maps', 200, $ask($full, 'GET', '/maps'));
    $is('the maps of the server', [['ar_shoots', 'awp_own', 'cs_office', 'de_dust2', 'de_inferno'], true], [array_column($json('maps'), 'name'), $json('start.open')]);
    $is('change', [200, 'cs_office', true], [$ask($full, 'POST', '/maps', ['kind' => 'map', 'value' => 'cs_office', 'mode' => 'casual', 'start' => true]), $json('now'), $json('kept')]);
    $is('mode first', true, array_slice(array_values(array_filter($told(), fn (string $one): bool => $one !== 'status')), -3) === ['game_type 0', 'game_mode 0', 'changelevel cs_office']);
    $is('at the start too', 'cs_office', Cs2\Start::of($server->fresh())->value('map'));
    $is('without the right for the start', [403, 200], [$ask($some, 'POST', '/maps', ['kind' => 'map', 'value' => 'de_dust2', 'start' => true]), $ask($some, 'POST', '/maps', ['kind' => 'map', 'value' => 'de_dust2'])]);
    $is('workshop', [200, 'ws_3070284539'], [$ask($full, 'POST', '/maps', ['kind' => 'workshop', 'value' => 'https://steamcommunity.com/sharedfiles/filedetails/?id=3070284539']), $json('now')]);
    $is('collection', 200, $ask($full, 'POST', '/maps', ['kind' => 'collection', 'value' => '3070284540']));
    $is('its command', true, in_array('host_workshop_collection 3070284540', $told(), true));
    foreach ([['map', 'x; quit', 'map'], ['map', '../x', 'map'], ['workshop', 'https://evil.example/?id=3070284539', 'workshop']] as [$kind, $value, $stop]) {
        $is("bad: $value", [422, $stop], [$ask($full, 'POST', '/maps', ['kind' => $kind, 'value' => $value]), $json('stop')]);
    }
    $is('favourites', [200, 200], [$ask($full, 'PUT', '/maps/favourites', ['do' => 'add', 'kind' => 'map', 'value' => 'de_dust2', 'mode' => 'casual', 'name' => 'Evening']), $ask($full, 'PUT', '/maps/favourites', ['do' => 'add', 'kind' => 'workshop', 'value' => '3070284539', 'mode' => null, 'name' => ''])]);
    $is('kept', [200, ['Evening', '']], [$ask($full, 'GET', '/maps'), array_column($json('favourites'), 'name')]);
    $is('no bad favourite', true, $ask($full, 'PUT', '/maps/favourites', ['do' => 'add', 'kind' => 'map', 'value' => 'a b', 'mode' => null, 'name' => '']) >= 400);
    $sum = $json('sum') ?? null;
    $ask($full, 'GET', '/maps');
    $sum = $json('sum');
    $is('cycle', 200, $ask($full, 'PUT', '/maps/cycle', ['maps' => ['de_dust2', 'de_inferno'], 'mode' => 'casual', 'sum' => $sum, 'now' => true]));
    $is('somebody else was faster', [409, 'changed'], [$ask($full, 'PUT', '/maps/cycle', ['maps' => ['de_dust2'], 'mode' => 'casual', 'sum' => $sum]), $json('stop')]);
    $is('it is there', [200, ['de_dust2', 'de_inferno'], 'casual'], [$ask($full, 'GET', '/maps'), $json('cycle.maps'), $json('cycle.mode')]);
    $is('and loaded', true, in_array('mapgroup mg_panel', $told(), true));

    // The way back
    $changes = function () use ($ask, $full, $json): array {
        $ask($full, 'GET', '/overview');

        return $json('changes') ?? [];
    };
    $first = $changes()[0];
    $is('a change is named', ['cycle', 'maps', false], [$first['kind'], $first['area'], $first['undone']]);
    $is('back needs the right of its kind', 403, $ask($viewer, 'POST', "/undo/$first[id]"));
    $is('back', 200, $ask($full, 'POST', "/undo/$first[id]"));
    $is('the file is gone again', null, $text('/game/csgo/gamemodes_server.txt'));
    $is('only once', 404, $ask($full, 'POST', "/undo/$first[id]"));
    $is('back from the way back', [200, true], [$ask($full, 'POST', '/undo/'.$changes()[0]['id']), $text('/game/csgo/gamemodes_server.txt') !== null]);
    $is('not of another server', 404, $ask($full, 'POST', '/undo/999999'));

    // Settings
    $mine = "// Mine\r\nhostname \"Old\" // name\r\nrcon_password \"hidden-1\"\r\nsm_own \"x\"\r\n";
    $files->createDirectory('cfg', '/game/csgo');
    $files->putContent(CFG, $mine);
    $is('settings', 200, $ask($full, 'GET', '/settings'));
    $rows = array_column($json('rows'), null, 'id');
    $is('rows', ['Old', null, true, false], [$rows['hostname']['value'], $rows['rcon_password']['value'], $rows['rcon_password']['set'], str_contains((string) $last->getContent(), 'hidden-1')]);
    $sum = $json('sum');
    $is('save', [200, true], [$ask($full, 'PUT', '/settings', ['file' => 'server', 'sum' => $sum, 'values' => ['hostname' => 'Our server', 'mp_friendlyfire' => '1', 'mp_roundtime' => 1.92], 'now' => true]), $json('told')]);
    $is('the file', strtr($mine, ['"Old"' => '"Our server"'])."mp_friendlyfire 1\r\nmp_roundtime 1.92\r\n", $text(CFG));
    $is('read by the game, no value in the console', [true, false], [in_array('exec server', $told(), true), str_contains(implode("\n", $told()), 'Our server')]);
    $is('changed by somebody else', [409, 'changed'], [$ask($full, 'PUT', '/settings', ['file' => 'server', 'sum' => $sum, 'values' => ['hostname' => 'x']]), $json('stop')]);
    $ask($full, 'GET', '/settings');
    $sum = $json('sum');
    foreach ([['hostname', 'a"b'], ['hostname', "a\nquit"], ['mp_maxrounds', -1], ['mp_friendlyfire', 'yes'], ['quit', '1'], ['hostname', ['x']]] as [$key, $value]) {
        $is("bad $key", 422, $ask($full, 'PUT', '/settings', ['file' => 'server', 'sum' => $sum, 'values' => [$key => $value]]));
    }
    $is('no other file', 422, $ask($full, 'GET', '/settings', ['file' => '../../../etc/passwd']));
    $is('of a mode', [200, false], [$ask($full, 'GET', '/settings', ['file' => 'competitive']), $json('there')]);
    $is('its file is made', 200, $ask($full, 'PUT', '/settings', ['file' => 'competitive', 'sum' => $json('sum'), 'values' => ['mp_maxrounds' => '13']]));
    $is('newer first does not matter for another file', 200, $ask($full, 'POST', '/undo/'.$changes()[1]['id']));
    $is('as before', $mine, $text(CFG));
    $files->putContent(CFG, $mine."sv_cheats 0\r\n");
    $back = $changes()[0];
    $is('not over what somebody wrote since', [409, 'changed'], [$ask($full, 'POST', "/undo/$back[id]"), $json('stop')]);

    // Programs
    $is('plugins', [200, false, true], [$ask($full, 'GET', '/plugins'), $json('metamod.there'), $json('online')]);
    $is('Metamod comes first', [409, 'metamod_first'], [$ask($full, 'POST', '/plugins/program', ['what' => 'sharp', 'restart' => true]), $json('stop')]);
    $is('the line needs Metamod', [409, 'no_metamod'], [$ask($full, 'PUT', '/line', ['on' => true]), $json('stop')]);
    $is('not while it runs', [409, 'restart_needed'], [$ask($full, 'POST', '/plugins/program', ['what' => 'metamod']), $json('stop')]);
    $spoil = true;
    $is('begun', 200, $ask($full, 'POST', '/plugins/program', ['what' => 'metamod', 'restart' => true]));
    $is('one at a time', [409, 'working'], [$ask($full, 'POST', '/plugins/program', ['what' => 'metamod', 'restart' => true]), $json('stop')]);
    $done = $work();
    $is('a file that is not what GitHub says', ['failed', 'sum', false, 'running'], [$done->status, $done->note, $has('game/csgo/addons/metamod'), $state()]);
    $spoil = false;
    $is('called off', [200, 200], [$ask($full, 'POST', '/plugins/program', ['what' => 'metamod', 'restart' => true]), $ask($full, 'DELETE', '/jobs/'.$json('job.id'))]);
    $is('and nothing left of it', [false, []], [Cs2\Job::running($server) !== null, File::glob(storage_path('app/cs2/*.bin'))]);
    $is('again', 200, $ask($full, 'POST', '/plugins/program', ['what' => 'metamod', 'restart' => true]));
    $done = $work();
    $is('Metamod is there', ['done', 'on', true], [$done->status.$done->note, $line(), $has('game/csgo/addons/metamod_x64.vdf')]);
    $until(fn (): bool => $state() === 'running', 60);
    $is('and loaded', true, $until(fn (): bool => str_contains((string) array_find(array_reverse($told()), fn (string $one): bool => str_starts_with($one, 'START')), 'metamod=1'), 30));
    $power('stop');
    $is('CounterStrikeSharp', 200, $ask($full, 'POST', '/plugins/program', ['what' => 'sharp']));
    $done = $work();
    $is('with its runtime, and the server stays off', ['done', true, 'offline'], [$done->status.$done->note, $has(SHARP.'/dotnet/dotnet'), $state()]);
    $is('nothing is wrong', [200, ['no_token'], 'v1.0.381'], [$ask($full, 'GET', '/overview'), $problems(), Keep::of($server)->data['from']['sharp']['tag'] ?? null]);

    // Plugins from GitHub
    $is('no address', [422, 'address'], [$ask($full, 'POST', '/plugins/find', ['address' => 'https://evil.example/a/b']), $json('stop')]);
    $is('nothing there', [404, 'no_release'], [$ask($full, 'POST', '/plugins/find', ['address' => 'https://github.com/no/body']), $json('stop')]);
    $is('found', [200, 'Rounds.zip', false], [$ask($full, 'POST', '/plugins/find', ['address' => 'https://github.com/someone/Rounds']), $json('assets.0.name'), $json('assets.0.sum')]);
    $is('no other asset', 404, $ask($full, 'POST', '/plugins/install', ['address' => 'https://github.com/someone/Rounds', 'asset' => '../x.zip']));
    $is('install', 200, $ask($full, 'POST', '/plugins/install', ['address' => 'https://github.com/someone/Rounds', 'asset' => 'Rounds.zip']));
    $done = $work();
    $is('there', ['done', true, 1], [$done->status.$done->note, $has(SHARP.'/plugins/Rounds/Rounds.dll'), $done->data['about']['left'] ?? null]);
    $files->putContent('/'.SHARP.'/configs/plugins/Rounds/Rounds.json', '{"mine":1}');
    $release('someone/Rounds', 'v2', ['Rounds.zip' => $zip('p2.zip', ['Rounds/Rounds.dll' => 'two'])], false);
    $release('roflmuffin/CounterStrikeSharp', 'v1.0.382', ['counterstrikesharp-linux-1.0.382.zip' => $zip('s2.zip', $sharp('two', false)), 'counterstrikesharp-with-runtime-linux-1.0.382.zip' => $zip('r2.zip', $sharp('two', true))]);
    $forget();
    $is('news', [200, 'v2', 'v1.0.382', '2.0.0.1494'], [$ask($full, 'GET', '/plugins/news'), $json('newest.Rounds'), $json('newest.sharp'), $json('newest.metamod')]);
    $power('start');
    $is('update while it plays', 200, $ask($full, 'POST', '/plugins/install', ['address' => 'https://github.com/someone/Rounds', 'asset' => 'Rounds.zip']));
    $done = $work();
    $is('the new one, settings kept', ['done', 'two', '{"mine":1}', 'running'], [$done->status.$done->note, $text(SHARP.'/plugins/Rounds/Rounds.dll'), $text(SHARP.'/configs/plugins/Rounds/Rounds.json'), $state()]);
    $is('back to the old one', [200, 'one'], [$ask($full, 'POST', '/undo/'.$changes()[0]['id']), $text(SHARP.'/plugins/Rounds/Rounds.dll')]);
    $is('asked', [200, true], [$ask($full, 'POST', '/plugins/ask'), str_contains((string) $json('said'), 'Rounds')]);
    $is('off', [200, true, false], [$ask($full, 'PUT', '/plugins/turn', ['name' => 'Rounds', 'on' => false]), $has(SHARP.'/plugins/disabled/Rounds/Rounds.dll'), $has(SHARP.'/plugins/Rounds')]);
    $is('listed as off', [200, [['Rounds', false]]], [$ask($full, 'GET', '/plugins'), array_map(fn (array $one): array => [$one['name'], $one['on']], $json('plugins'))]);
    $is('on', [200, true], [$ask($full, 'PUT', '/plugins/turn', ['name' => 'Rounds', 'on' => true]), $has(SHARP.'/plugins/Rounds/Rounds.dll')]);
    foreach (['../configs', '..', 'disabled', 'a/b'] as $bad) {
        $is("no way out: $bad", true, in_array($ask($full, 'POST', '/plugins/delete', ['name' => $bad]), [404, 422], true));
    }
    $is('delete', [200, false], [$ask($full, 'POST', '/plugins/delete', ['name' => 'Rounds']), $has(SHARP.'/plugins/Rounds')]);
    $is('and back', [200, true], [$ask($full, 'POST', '/undo/'.$changes()[0]['id']), $has(SHARP.'/plugins/Rounds/Rounds.dll')]);

    // Uploaded archives
    $is('upload', [200, true], [$ask($full, 'POST', '/plugins/upload'), str_contains((string) $json('url'), '/upload/file?token=')]);
    $folder = $json('folder');
    $curl = curl_init($json('url').'&directory='.rawurlencode($folder));
    $zip('Up.zip', ['Up/Up.dll' => 'x']);
    curl_setopt_array($curl, [CURLOPT_POSTFIELDS => ['files' => new CURLFile("$box/Up.zip", 'application/zip', 'Up.zip')], CURLOPT_RETURNTRANSFER => true]);
    curl_exec($curl);
    $is('taken by the node', 200, curl_getinfo($curl, CURLINFO_RESPONSE_CODE));
    $files->putContent("/$folder/bad.zip", $zip('bad.zip', ['A/A.dll' => 'x', '../../../../../game.py' => 'gone']));
    $files->putContent("/$folder/link.zip", $zip('link.zip', ['A/A.dll' => 'x', 'A/l' => '/etc/passwd'], fn (ZipArchive $zip) => $zip->setExternalAttributesName('A/l', ZipArchive::OPSYS_UNIX, 0120777 << 16)));
    $files->putContent("/$folder/none.zip", 'no archive');
    $is('they wait', [200, ['Up.zip', 'bad.zip', 'link.zip', 'none.zip']], [$ask($full, 'GET', '/plugins'), (function (array $all): array {
        sort($all);

        return $all;
    })(array_column($json('arrivals'), 'name'))]);
    foreach (['bad.zip' => 'unsafe', 'link.zip' => 'unsafe', 'none.zip' => 'archive'] as $name => $why) {
        $is("taken: $name", 200, $ask($full, 'POST', '/plugins/install', ['file' => $name]));
        $is("refused: $name", ['failed', $why], [($done = $work())->status, $done->note]);
    }
    $is('no way to other files', [404, 'arrival_gone'], [$ask($full, 'POST', '/plugins/install', ['file' => '../../game.py']), $json('stop')]);
    $is('a good one', 200, $ask($full, 'POST', '/plugins/install', ['file' => 'Up.zip']));
    $is('is there', ['done', true], [($done = $work())->status.$done->note, $has(SHARP.'/plugins/Up/Up.dll')]);
    $is('forget', [200, 404], [$ask($full, 'POST', '/plugins/forget', ['file' => 'bad.zip']), $ask($full, 'POST', '/plugins/forget', ['file' => 'bad.zip'])]);

    // Admins
    $is('admins', [200, true, []], [$ask($full, 'GET', '/admins'), $json('sharp'), $json('people')]);
    $sum = $json('sum');
    $boss = ['was' => '', 'name' => 'Boss', 'identity' => '76561197960310133', 'flags' => ['@css/root'], 'groups' => ['#css/helper'], 'immunity' => 50];
    $is('save', [200, true], [$ask($full, 'PUT', '/admins', ['sum' => $sum, 'people' => [$boss], 'groups' => [['was' => '', 'name' => '#css/helper', 'flags' => ['@css/kick'], 'immunity' => null]]]), $json('told')]);
    $is('the file', ['Boss' => ['identity' => '76561197960310133', 'groups' => ['#css/helper'], 'flags' => ['@css/root'], 'immunity' => 50]], json_decode((string) $text(SHARP.'/configs/admins.json'), true));
    $is('the game reads it', true, $until(fn (): bool => in_array('css_admins_reload', $told(), true) && in_array('css_groups_reload', $told(), true), 10));
    $is('changed since', [409, 'changed'], [$ask($full, 'PUT', '/admins', ['sum' => $sum, 'people' => [], 'groups' => []]), $json('stop')]);
    $ask($full, 'GET', '/admins');
    $sum = $json('sum');
    foreach (['steam' => ['identity' => 'x'], 'flag' => ['flags' => ['root']], 'admin_name' => ['name' => ' ']] as $why => $bad) {
        $is("bad: $why", 422, $ask($full, 'PUT', '/admins', ['sum' => $sum, 'people' => [$bad + $boss], 'groups' => []]));
    }
    $files->putContent('/'.SHARP.'/configs/admins.json', '{"Boss": {');
    $is('a broken list is not touched', [200, null], [$ask($full, 'GET', '/admins'), $json('people')]);
    $is('nor written', [409, 'admins_unreadable'], [$ask($full, 'PUT', '/admins', ['sum' => $json('sum'), 'people' => [$boss], 'groups' => []]), $json('stop')]);
    $files->putContent('/'.SHARP.'/configs/admins.json', '{}');

    // An update of the game takes the line out
    Daemon::server($server)->commands('pretend_update');
    $is('the line is gone', true, $until(fn (): bool => $line() === 'off', 15));
    $is('and said', [200, true], [$ask($full, 'GET', '/overview'), in_array('line', $problems(), true)]);
    $is('repair', [200, 'on'], [$ask($full, 'PUT', '/line', ['on' => true]), $line()]);
    $is('without plugins', [200, 'off'], [$ask($full, 'PUT', '/line', ['on' => false]), $line()]);
    $is('by itself', 200, $ask($full, 'PUT', '/keep', ['repair' => true, 'restart' => true]));
    $now = fn () => Keep::query()->where('server_id', $server->id)->update(['next_at' => 1]);
    $now();
    $is('it waits', true, Watch::waits());
    Watch::tick();
    $is('put back', ['on', true], [$line(), Keep::of($server)->fresh()->pending]);
    $is('nobody is thrown out', null, Cs2\Job::running($server));
    Daemon::server($server)->commands('pretend_empty');
    $now();
    Watch::tick();
    $is('a new start when nobody plays', ['done', 'restart'], [($done = $work())->status.$done->note, $done->kind]);
    $until(fn (): bool => $state() === 'running', 60);
    $is('with its plugins', true, $until(fn (): bool => str_contains((string) array_find(array_reverse($told()), fn (string $one): bool => str_starts_with($one, 'START')), 'sharp=1 plugins=Rounds,Up'), 30));
    Subuser::query()->where('user_id', $full->id)->update(['permissions' => json_encode(['websocket.connect'])]);
    $now();
    Watch::tick();
    $is('it ends with the rights of who switched it on', [false, 'rights'], [Keep::of($server)->fresh()->repair, Keep::of($server)->fresh()->note]);
    Subuser::query()->where('user_id', $full->id)->update(['permissions' => json_encode(['websocket.connect', ...$all])]);

    // Restart, updates of the programs and taking them away
    $is('restart', 200, $ask($full, 'POST', '/restart'));
    $is('restarted', ['done', true], [($done = $work())->status.$done->note, $until(fn (): bool => $state() === 'running', 60)]);
    $is('it was said', true, in_array('say "The server restarts in 10 seconds."', $told(), true));
    $forget();
    $is('update', 200, $ask($full, 'POST', '/plugins/program', ['what' => 'sharp', 'restart' => true]));
    $done = $work();
    $is('new program, everything else stays', ['done', 'two', true, true, true], [$done->status.$done->note, $text(SHARP.'/api/CounterStrikeSharp.API.dll'), $has(SHARP.'/dotnet/dotnet'), $has(SHARP.'/plugins/Up/Up.dll'), $has(SHARP.'/configs/admins.json')]);
    $is('the small archive was enough', true, str_ends_with((string) end($asked_out), '/counterstrikesharp-linux-1.0.382.zip'));
    $until(fn (): bool => $state() === 'running', 60);
    $newest = $changes()[0];
    $is('not under a running game', [409, 'stop_first'], [$ask($full, 'POST', "/undo/$newest[id]"), $json('stop')]);
    $power('stop');
    $is('back to the program before', [200, 'one'], [$ask($full, 'POST', "/undo/$newest[id]"), $text(SHARP.'/api/CounterStrikeSharp.API.dll')]);
    $is('take away', 200, $ask($full, 'POST', '/plugins/program/remove', ['what' => 'metamod']));
    $is('gone, and its line', ['done', false, 'off'], [($done = $work())->status.$done->note, $has('game/csgo/addons/metamod'), $line()]);
    $is('and back', [200, true, 'on'], [$ask($full, 'POST', '/undo/'.$changes()[0]['id']), $has('game/csgo/addons/metamod/counterstrikesharp.vdf'), $line()]);
    $is('few copies of programs', true, count(array_filter(Change::query()->where('server_id', $server->id)->get()->all(), fn (Change $one): bool => (bool) $one->data['big'])) <= 3);
    $is('no way to other hosts', [], array_values(array_filter($asked_out, fn (string $url): bool => preg_match('~^https://(?:api\.)?github\.com/~', $url) !== 1)));

    // A server of another game
    $server->forceFill(['startup' => 'python game.py other'])->save();
    $egg->forceFill(['name' => 'Something else'])->save();
    $is('not here', [200, false, 404], [$ask($full, 'GET', '/here'), $json('fits'), $ask($full, 'GET', '/overview')]);
    $egg->forceFill(['name' => 'Counter-Strike test egg'])->save();

    // Nothing stays when the server goes
    $id = $server->id;
    $clean();
    $is('nothing left', [0, 0, 0], [Change::query()->where('server_id', $id)->count(), Cs2\Job::query()->where('server_id', $id)->count(), Keep::query()->where('server_id', $id)->count()]);
    $forget();
    File::deleteDirectory($box);
    echo "$asked asked, $wrong wrong\n";
    exit($wrong === 0 ? 0 : 1);
}
