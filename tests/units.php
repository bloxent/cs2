<?php

// What needs no server: the game's own notations, answers to "status", archives, addresses, the start command. php units.php inside the panel.
declare(strict_types=1);

use Cs2\Admins;
use Cs2\Cfg;
use Cs2\Cycle;
use Cs2\Game;
use Cs2\GameInfo;
use Cs2\Kv;
use Cs2\Maps;
use Cs2\Pack;
use Cs2\Refused;
use Cs2\Release;
use Cs2\Settings;
use Cs2\Start;
use Cs2\Status;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Cs2\\') && is_file($file = __DIR__.'/../php/'.substr($class, 4).'.php')) {
        require $file;
    }
}, true, true);

$asked = $wrong = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ".var_export($want, true).', got '.var_export($got, true)."\n";
    }
};
$stop = function (Closure $try): string {
    try {
        $try();
    } catch (Refused $problem) {
        return $problem->getMessage();
    }

    return 'nothing';
};

// gameinfo.gi
foreach (["\n", "\r\n"] as $break) {
    $info = strtr("\"GameInfo\"\n{\n\tgame\t\"Counter-Strike 2\"\n\tFileSystem\n\t{\n\t\tSearchPaths\n\t\t{\n\t\t\tGame_LowViolence\tcsgo_lv // a { remark\n\n\t\t\tGame\tcsgo\n\t\t\tGame\tcore\n\t\t}\n\t}\n}\n", ["\n" => $break]);
    $is('line off', 'off', GameInfo::state($info));
    $with = GameInfo::with($info);
    $is('line on', 'on', GameInfo::state($with));
    $is('only one line more, before the first', strtr($info, ["\t\t\tGame\tcsgo$break" => "\t\t\tGame\tcsgo/addons/metamod$break\t\t\tGame\tcsgo$break"]), $with);
    $is('twice is once', $with, GameInfo::with($with));
    $is('out again', $info, GameInfo::without($with));
}
$is('no file', 'missing', GameInfo::state(null));
$is('cut file', 'unreadable', GameInfo::state(substr($info, 0, 120)));
$is('no way into another file', 'gameinfo', $stop(fn () => GameInfo::with("\"Other\"\n{\n}\n")));
$is('a line in a remark is none', 'off', GameInfo::state(str_replace("Game\tcsgo\r\n", "Game\tcsgo\r\n// Game csgo/addons/metamod\r\n", $info)));

// The order of maps
$text = Cycle::write(null, ['de_dust2', 'de_nuke'], 'casual');
$is('new file', ['maps' => ['de_dust2', 'de_nuke'], 'mode' => 'casual'], Cycle::read($text));
$own = "// mine\n\"GameModes_Server.txt\"\n{\n\t\"gameTypes\"\n\t{\n\t\t\"classic\"\n\t\t{\n\t\t\t\"gameModes\"\n\t\t\t{\n\t\t\t\t\"competitive\"\n\t\t\t\t{\n\t\t\t\t\t\"maxplayers\"\t\"12\" // stays\n\t\t\t\t\t\"mapgroupsMP\"\n\t\t\t\t\t{\n\t\t\t\t\t\t\"mg_old\"\t\"0\"\n\t\t\t\t\t}\n\t\t\t\t}\n\t\t\t}\n\t\t}\n\t}\n\t\"mapgroups\"\n\t{\n\t\t\"mg_old\"\n\t\t{\n\t\t\t\"maps\"\n\t\t\t{\n\t\t\t\t\"de_train\"\t\"\"\n\t\t\t}\n\t\t}\n\t}\n}\n";
$new = Cycle::write($own, ['cs_office'], 'competitive');
$is('beside what is there', ['maps' => ['cs_office'], 'mode' => 'competitive'], Cycle::read($new));
$nodes = Kv::read($new);
$is('the old group stays', ['de_train', '0', '12', true], [Kv::find($nodes, ['GameModes_Server.txt', 'mapgroups', 'mg_old', 'maps'])['in'][0]['key'], Kv::find($nodes, ['GameModes_Server.txt', 'gameTypes', 'classic', 'gameModes', 'competitive', 'mapgroupsMP', 'mg_old'])['value'] ?? null, Kv::find($nodes, ['GameModes_Server.txt', 'gameTypes', 'classic', 'gameModes', 'competitive', 'maxplayers'])['value'] ?? null, str_contains($new, '// stays') && str_starts_with($new, '// mine')]);
$is('another mode takes it along', ['maps' => ['de_nuke'], 'mode' => 'deathmatch'], Cycle::read(Cycle::write($new, ['de_nuke'], 'deathmatch')));
$is('empty again', ['maps' => [], 'mode' => null], Cycle::read(Cycle::write($new, [], null)));
$is('a cut file is not touched', 'cycle_unreadable', $stop(fn () => Cycle::write(substr($own, 0, 90), ['de_nuke'], 'casual')));

// server.cfg
$cfg = "// Mine\r\nhostname \"Old\" // the name\r\nmp_autokick 0\r\nsm_other  \"x y\"\r\nmp_autokick 1\r\n";
$is('read', ['hostname' => 'Old', 'mp_autokick' => '1', 'sm_other' => 'x y'], Cfg::read($cfg));
$is('one value, the rest stays', "// Mine\r\nhostname \"New one\" // the name\r\nmp_autokick 0\r\nsm_other  \"x y\"\r\nmp_autokick 1\r\n", Cfg::set($cfg, 'hostname', 'New one'));
$is('two of one become one', "// Mine\r\nhostname \"Old\" // the name\r\nsm_other  \"x y\"\r\nmp_autokick 0\r\n", Cfg::set($cfg, 'mp_autokick', '0'));
$is('a new one at the end', $cfg."sv_cheats 1\r\n", Cfg::set($cfg, 'sv_cheats', '1'));
$is('out', "mp_a 1\n", Cfg::set("mp_a 1\nsv_cheats 1\n", 'sv_cheats', null));
$is('no quotes in a value', 'value', $stop(fn () => Settings::value('hostname', 'a"; quit')));
$is('no second line', 'value', $stop(fn () => Settings::value('hostname', "a\nquit")));
$is('too much', 'value', $stop(fn () => Settings::value('mp_maxrounds', '999999')));
$is('nobody knows it', 'unknown', $stop(fn () => Settings::value('sv_whatever', '1')));
$is('taking out empties a password', ['', null], [Settings::value('rcon_password', null), Settings::value('hostname', null)]);
$rows = array_column(Settings::rows("rcon_password \"geheim\"\nhostname \"A\"\n"), null, 'id');
$is('a password is covered', [null, true, 'A'], [$rows['rcon_password']['value'], $rows['rcon_password']['set'], $rows['hostname']['value']]);

// status
$new = ['Server:  Running [0.0.0.0:27015]', 'hostname : My : server', 'version  : 1.41.2.5/14125 10500 secure  public', 'udp/ip   : 0.0.0.0:27015 (public 1.2.3.4:27015)', 'players  : 1 humans, 1 bots (10 max) (not hibernating)', 'loaded spawngroup(  1)  : SV:  [1: de_dust2 | main lump | mapload]', 'loaded spawngroup(  2)  : SV:  [2: prefabs/x | main]', '  id     time ping loss      state   rate adr name', "65535 [NoChan]    0    0 challenging      0unknown ''", "    0      BOT    0    0     active      0 'Bot Al'", "    2    01:23   35    1     active 786432 1.2.3.4:27005 'It's \"me\"'", '#end'];
$read = Status::read($new);
$is('new shape', ['de_dust2', 'My : server', '1.41.2.5', 1, 1, 10, true], [$read['map'], $read['name'], $read['version'], $read['humans'], $read['bots'], $read['most'], $read['ended']]);
$is('its people', [[0, 'Bot Al', true, null], [2, "It's \"me\"", false, '01:23']], array_map(fn ($one) => [$one['id'], $one['name'], $one['bot'], $one['time']], $read['players']));
$old = ['hostname: Old', 'version : 1.38.0.1', 'map     : de_nuke', 'players : 2 humans, 0 bots (16/0 max) (not hibernating)', '# userid name uniqueid connected ping loss state rate adr', '# 2 1 "One" STEAM_1:1:22202 01:23 35 0 active 196608 1.2.3.4:27005', '# 3 2 "Two \"x\"" [U:1:44405] 1:01:23 40 2 active', '#end'];
$read = Status::read($old);
$is('old shape', ['de_nuke', 2, 16], [$read['map'], $read['humans'], $read['most']]);
$is('with accounts', ['76561197960310133', '76561197960310133'], array_column($read['players'], 'steam'));
$is('the last of two answers', 'de_dust2', Status::read([...$old, ...$new])['map']);
$is('no answer', null, Status::read(['Unknown command: status', 'players are here']));
$is('no addresses of people', false, str_contains(Status::plain($new), '1.2.3.4'));

// Words for the console
$is('nothing gets out of the quotes', "a' , quit /", Game::clean("a\" ; quit \\"));
$is('no second line', 'a quit', Game::clean("a\nquit"));

// Maps
$is('workshop', ['3070284539', '3070284539', null, null], [Maps::workshop('3070284539'), Maps::workshop('https://steamcommunity.com/sharedfiles/filedetails/?id=3070284539&searchtext=x'), Maps::workshop('https://evil.example/?id=3070284539'), Maps::workshop('3070284539; quit')]);

// The start command
$is('options', ['{{MAP}}', 'a b', null], [Start::option('./cs2 -dedicated +map {{MAP}} +x "a b"', 'map'), Start::option('./cs2 +map {{MAP}} +x "a b"', 'x'), Start::option('./cs2 +mapgroup y', 'map')]);

// Addresses of releases
$is('github', [['a/b', null], ['a/b', 'v1.0'], ['a/b.c', null], null, null, null, null], array_map(Release::address(...), ['https://github.com/a/b', 'https://github.com/a/b/releases/tag/v1.0', 'https://github.com/a/b.c/', 'http://github.com/a/b', 'https://github.com.evil.example/a/b', 'https://github.com/a/../b', 'https://user@github.com/a/b']));

// Admins
$text = "{\n  // the boss\n  \"Boss\": { \"identity\": \"STEAM_0:1:22202\", \"flags\": [\"@css/root\"], \"immunity\": 100, \"command_overrides\": {\"css\": true}, },\n}\n";
$list = Admins::read($text);
$is('remarks are read over', [true, 1], [Admins::remarks($text), count((array) $list)]);
$one = Admins::people($list)[0];
$is('a person', ['Boss', '76561197960310133', ['@css/root'], 100, true], [$one['name'], $one['steam'], $one['flags'], $one['immunity'], $one['more']]);
$is('back as it was', json_encode($list), json_encode(Admins::write($list, [$one], true)));
$is('what is unknown stays', true, isset(Admins::write($list, [['name' => 'New'] + $one], true)->New->command_overrides));
$is('not twice', 'admin_twice', $stop(fn () => Admins::write($list, [$one, $one], true)));
$is('no account', 'steam', $stop(fn () => Admins::write($list, [['identity' => '123'] + $one], true)));
$is('no right', 'flag', $stop(fn () => Admins::write($list, [['flags' => ['css/root']] + $one], true)));
$is('a list that is none', [null, null], [Admins::read('{"a": 1}'), Admins::read('{"a": {')]);
$is('empty', '{}'."\n", Admins::text(Admins::read('')));
$is('profile by number', '76561197960310133', Admins::account('https://steamcommunity.com/profiles/76561197960310133/'));

// Archives
$box = sys_get_temp_dir().'/cstwo-units';
Illuminate\Support\Facades\File::deleteDirectory($box);
mkdir($box);
$zip = function (array $files, ?Closure $more = null) use ($box): string {
    static $n = 0;
    $zip = new ZipArchive;
    $zip->open($path = "$box/".++$n.'.zip', ZipArchive::CREATE);
    foreach ($files as $name => $text) {
        $zip->addFromString((string) $name, $text);
    }
    $more && $more($zip);
    $zip->close();

    return $path;
};
$plan = fn (array $files): array => Pack::plugins(Pack::entries($zip($files), true));
$at = 'addons/counterstrikesharp/';
$is('the whole way', [["{$at}plugins/A" => "{$at}plugins/A", "{$at}shared/AApi" => "{$at}shared/AApi"], ["{$at}configs/plugins/A/A.json" => "{$at}configs/plugins/A/A.json"], ['A'], 1], array_values(array_intersect_key($plan(["{$at}plugins/A/A.dll" => 'x', "{$at}shared/AApi/AApi.dll" => 'x', "{$at}configs/plugins/A/A.json" => '{}', 'README.md' => 'x']), array_flip(['put', 'missing', 'names', 'left']))));
$is('only the folder', ['B' => "{$at}plugins/B"], $plan(['B/B.dll' => 'x', 'B/lang/en.json' => '{}'])['put']);
$is('only the files', ['' => "{$at}plugins/C"], $plan(['C.dll' => 'x', 'C.deps.json' => '{}', 'Other.dll' => 'x'])['put']);
$is('no plugin', 'layout', $stop(fn () => $plan(['readme.txt' => 'x'])));
$is('not over the program itself', [], array_filter($plan(["{$at}plugins/A/A.dll" => 'x', "{$at}api/CounterStrikeSharp.API.dll" => 'x', "{$at}gamedata/gamedata.json" => '{}', 'addons/metamod/x.so' => 'x'])['put'], fn (string $to): bool => ! str_contains($to, '/plugins/A')));
foreach (['../../etc/passwd', '/etc/passwd', 'A/../../x', 'A\\..\\x', "A/\x01x", 'C:/x'] as $bad) {
    $is("no way out: $bad", 'unsafe', $stop(fn () => $plan(['A/A.dll' => 'x', $bad => 'x'])));
}
$is('no links', 'unsafe', $stop(fn () => Pack::entries($zip(['A/A.dll' => 'x', 'A/l' => '/etc/passwd'], fn (ZipArchive $zip) => $zip->setExternalAttributesName('A/l', ZipArchive::OPSYS_UNIX, 0120777 << 16)), true)));
ftruncate($hole = fopen("$box/hole", 'wb'), 400_000_000);
fclose($hole);
$same = array_merge(...array_fill(0, 25, ['a', 'b', 'c', 'd']));
$is('a console full of one answer', [['a', 'b', 'c', 'd'], [], []], [Cs2\Console::repeated($same), Cs2\Console::repeated(['x', ...array_slice($same, 1)]), Cs2\Console::repeated(array_slice($same, 0, 40))]);
$is('no links from a Mac', 'unsafe', $stop(fn () => Pack::entries($zip(['A/A.dll' => 'x', 'A/l' => '/etc/passwd'], fn (ZipArchive $zip) => $zip->setExternalAttributesName('A/l', ZipArchive::OPSYS_OS_X, 0120777 << 16)), true)));
$is('no bomb', 'bomb', $stop(fn () => Pack::entries($zip([], fn (ZipArchive $zip) => $zip->addFile("$box/hole", 'A/A.dll')), true)));
$is('locked archives', 'archive', $stop(fn () => Pack::entries($zip(['A/A.dll' => 'x'], fn (ZipArchive $zip) => $zip->setPassword('a') && $zip->setEncryptionName('A/A.dll', ZipArchive::EM_AES_256)), true)));
file_put_contents("$box/cut.zip", substr((string) file_get_contents($zip(['A/A.dll' => str_repeat('abc', 900)])), 0, 60));
$is('cut archive', 'archive', $stop(fn () => Pack::entries("$box/cut.zip", true)));
mkdir("$box/t/addons/metamod/bin", 0777, true);
file_put_contents("$box/t/addons/metamod/bin/m.so", 'x');
file_put_contents("$box/t/addons/metamod.vdf", 'x');
exec('tar -czf '.escapeshellarg("$box/t.tar.gz").' -C '.escapeshellarg("$box/t").' addons');
$is('tar', ['addons/metamod.vdf', 'addons/metamod/bin/m.so'], (function (array $names): array {
    sort($names);

    return $names;
})(array_keys(Pack::entries("$box/t.tar.gz", false))));
symlink('/etc/passwd', "$box/t/addons/metamod/link");
exec('tar -czf '.escapeshellarg("$box/l.tar.gz").' -C '.escapeshellarg("$box/t").' addons');
$is('no links in a tar', 'unsafe', $stop(fn () => Pack::entries("$box/l.tar.gz", false)));
Illuminate\Support\Facades\File::deleteDirectory($box);

echo "$asked asked, $wrong wrong\n";
exit($wrong === 0 ? 0 : 1);
