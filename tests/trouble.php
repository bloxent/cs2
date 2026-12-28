<?php

// A node that breaks off in the middle, two people at once, links, and somebody who may only look. php trouble.php inside the panel.
declare(strict_types=1);

namespace {
    require __DIR__.'/setup.php';

    use Cs2\Change;
    use Cs2\GameInfo;
    use Cs2\Job;
    use Cs2\Jobs;
    use Cs2\Keep;
    use Cs2\ServerFiles;
    use Cs2\Watch;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\Http;
    use Pterodactyl\Facades\Daemon;

    const INFO = '/game/csgo/gameinfo.gi';
    const CFG = '/game/csgo/cfg/server.cfg';
    const PLUGINS = 'game/csgo/addons/counterstrikesharp/plugins';
    $text = fn (string $path): ?string => rescue(fn () => $files->getContent('/'.ltrim($path, '/')), null, false);
    $has = fn (string $path): bool => (new ServerFiles($server))->has($path);
    $node = $server->node->getConnectionAddress();
    /** @var ?Closure(string, string): mixed $meddle true: the node answers 500 */
    $meddle = null;
    $body = '';
    Http::fake(function ($request) use (&$meddle, &$body, $node) {
        $url = $request->url();
        if (str_starts_with($url, $node)) {
            return $meddle !== null && $meddle($request->method(), (string) parse_url($url, PHP_URL_PATH)) === true ? Http::response(['error' => 'pretended trouble'], 500) : null;
        }
        if (str_starts_with($url, 'https://api.github.com/repos/someone/Half/releases')) {
            return Http::response([['tag_name' => 'v2', 'draft' => false, 'assets' => [['name' => 'Half.zip', 'size' => strlen($body), 'digest' => null, 'browser_download_url' => 'https://github.com/someone/Half/releases/download/v2/Half.zip']]]]);
        }

        return str_starts_with($url, 'https://github.com/someone/Half/') ? Http::response($body) : Http::response('', 404);
    });
    $quiet = function (Closure $do) use (&$meddle): mixed {
        try {
            return $do();
        } finally {
            $meddle = null;
        }
    };
    $power('start');
    $is('running', 'running', $state());

    // Who may only look does not fill the console of others with questions
    $ask($viewer, 'GET', '/overview');
    $before = count(array_keys($told(), 'status', true));
    foreach ([1, 2, 3] as $n) {
        $is("looks $n", 200, $ask($viewer, 'GET', '/overview', ['new' => 1]));
    }
    $is('and asks the game nothing', $before, count(array_keys($told(), 'status', true)));

    // An empty server says the same every time, until the whole console is full of it
    $answers = [];
    for ($n = 0; $n < 12; $n++) {
        $answers[] = [$ask($full, 'GET', '/players', ['new' => 1]), count($json('status.players') ?? [])];
    }
    $is('the same answer is heard every time', array_fill(0, 12, [200, 3]), $answers);

    // The console is taken for longer than anybody waits
    $lock = Cache::lock("cs2:console:$server->id", 60);
    $lock->get();
    $is('a busy console', [409, 'working'], [$ask($full, 'GET', '/players', ['new' => 1]), $json('stop')]);
    $lock->release();

    // Two people keep favourites, both with the page from before
    $one = ['kind' => 'map', 'value' => 'de_dust2', 'mode' => 'casual', 'name' => 'Evening'];
    $two = ['kind' => 'map', 'value' => 'de_inferno', 'mode' => null, 'name' => ''];
    $is('two favourites', [200, 200], [$ask($full, 'PUT', '/maps/favourites', ['do' => 'add'] + $one), $ask($some, 'PUT', '/maps/favourites', ['do' => 'add'] + $two)]);
    $ask($full, 'GET', '/maps');
    $is('both are there', ['de_dust2', 'de_inferno'], array_column($json('favourites') ?? [], 'value'));
    $is('the same twice is one', [200, 2], [$ask($full, 'PUT', '/maps/favourites', ['do' => 'add'] + $one), count($json('favourites') ?? [])]);
    $is('one goes', [200, ['de_inferno']], [$ask($full, 'PUT', '/maps/favourites', ['do' => 'remove'] + $one), array_column($json('favourites') ?? [], 'value')]);

    // The file is written, then the node breaks off: that is no failure of the change
    $ask($full, 'GET', '/settings');
    $meddle = fn (string $method, string $path): bool => str_ends_with($path, $server->uuid) || str_ends_with($path, '/commands');
    $is('settings are saved', [200, false], $quiet(fn () => [$ask($full, 'PUT', '/settings', ['file' => 'server', 'sum' => $json('sum'), 'values' => ['hostname' => 'Kept'], 'now' => true]), $json('told')]));
    $is('and there', true, str_contains((string) $text(CFG), 'hostname "Kept"'));
    $ask($full, 'GET', '/maps');
    $meddle = fn (string $method, string $path): bool => str_ends_with($path, $server->uuid) || str_ends_with($path, '/commands');
    $is('the order is saved', [200, false], $quiet(fn () => [$ask($full, 'PUT', '/maps/cycle', ['maps' => ['de_dust2'], 'mode' => 'casual', 'sum' => $json('sum'), 'now' => true]), $json('told')]));

    // A link is not written through
    Daemon::server($server)->commands('pretend_link');
    $until(fn (): bool => $text('/linked.txt') !== null, 15);
    $ask($full, 'GET', '/settings', ['file' => 'casual']);
    $is('a link is left alone', [409, 'link'], [$ask($full, 'PUT', '/settings', ['file' => 'casual', 'sum' => $json('sum'), 'values' => ['mp_maxrounds' => '5']]), $json('stop')]);
    $is('and what it leads to', 'mine 1', $text('/linked.txt'));

    // A plugin is updated, and the node breaks off between the old one and the new one
    $power('stop');
    foreach (['metamod/bin/x', 'counterstrikesharp/api/x', 'counterstrikesharp/bin/x', 'counterstrikesharp/plugins/Half/Half.dll'] as $path) {
        (new ServerFiles($server))->folder('game/csgo/addons/'.dirname($path));
        $files->putContent("/game/csgo/addons/$path", 'old');
    }
    $zip = new ZipArchive;
    $zip->open($box = (string) tempnam(sys_get_temp_dir(), 'cstwo'), ZipArchive::OVERWRITE);
    $zip->addFromString('Half/Half.dll', 'new');
    $zip->close();
    $body = (string) file_get_contents($box);
    unlink($box);
    $install = fn (): int => $ask($full, 'POST', '/plugins/install', ['address' => 'https://github.com/someone/Half', 'asset' => 'Half.zip']);
    $moves = 0;
    $break = function (string $method, string $path) use (&$moves): bool {
        return str_ends_with($path, '/files/rename') && ++$moves > 1;
    };
    $step = function () use (&$server): void {
        $job = Job::running($server);
        $job && (new Cs2\Work($job->id, $job->tick))->handle(app(Cs2\Steps::class));
    };
    $is('update', 200, $install());
    $meddle = $break;
    for ($n = 0; $n < 40 && $moves < 2; $n++) {
        $step();
    }
    $meddle = null;
    $is('it waits for the node', 'running', Job::query()->where('server_id', $server->id)->latest('id')->value('status'));
    $done = $work();
    $is('and goes on', ['done', 'new'], [$done->status.$done->note, $text(PLUGINS.'/Half/Half.dll')]);
    $newest = fn (): int => (int) Change::query()->where('server_id', $server->id)->where('done', true)->max('id');
    $is('with the way back', [200, 'old'], [$ask($full, 'POST', '/undo/'.$newest()), $text(PLUGINS.'/Half/Half.dll')]);

    $moves = 0;
    $is('update once more', 200, $install());
    $meddle = $break;
    for ($n = 0; $n < 40 && $moves < 2; $n++) {
        $step();
    }
    // The quarter of an hour is over
    $job = Job::running($server);
    $job->data = ['away' => time() - 1000] + $job->data;
    $job->save();
    $step();
    $is('it gives up', 'failed', $job->fresh()->status);
    $meddle = null;
    $is('the old plugin is not lost', true, $has(PLUGINS.'/Half') || Change::query()->where(['server_id' => $server->id, 'done' => false])->exists());
    Change::query()->where(['server_id' => $server->id, 'done' => false])->toBase()->update(['updated_at' => now()->subMinutes(5)]);
    $is('the planner looks after it', true, Jobs::waits());
    Jobs::tick();
    $is('and puts it back', ['old', 0], [$text(PLUGINS.'/Half/Half.dll'), Change::query()->where(['server_id' => $server->id, 'done' => false])->count()]);

    // The same for a file: the node writes nothing any more, not even the way back
    $old = (string) $text(CFG);
    $ask($full, 'GET', '/settings');
    $writes = 0;
    $lets = false;
    $meddle = function (string $method, string $path) use (&$writes, &$lets, $files): bool {
        if ($lets || ! str_ends_with($path, '/files/write') || ++$writes < 2) {
            return false;
        }
        // The disk took the name and not the content
        $lets = true;
        $files->putContent(CFG, '');
        $lets = false;

        return true;
    };
    $is('nothing is said to be saved', true, $quiet(fn () => $ask($full, 'PUT', '/settings', ['file' => 'server', 'sum' => $json('sum'), 'values' => ['hostname' => 'Broken']])) >= 500);
    $is('the file is empty now', '', $text(CFG));
    $ask($full, 'GET', '/settings', ['file' => 'competitive']);
    $is('an empty file is mended before the next change', [200, $old], [$ask($full, 'PUT', '/settings', ['file' => 'competitive', 'sum' => $json('sum'), 'values' => ['mp_maxrounds' => '9']]), $text(CFG)]);

    // Switched off while the planner is looking
    $is('switch on', 200, $ask($full, 'PUT', '/keep', ['repair' => true, 'restart' => false]));
    $meddle = function (string $method, string $path) use ($server): bool {
        str_ends_with($path, '/files/contents') && Keep::query()->whereKey($server->id)->update(['repair' => false, 'next_at' => null]);

        return false;
    };
    $quiet(fn () => Watch::tick());
    $is('off stays off', [false, null, 'off'], [Keep::of($server)->repair, Keep::of($server)->next_at, GameInfo::state($text(INFO))]);
    $is('and on works', [200, null, 'on', true], [$ask($full, 'PUT', '/keep', ['repair' => true, 'restart' => false]), Watch::tick(), GameInfo::state($text(INFO)), Keep::of($server)->next_at > time() + 200]);

    $clean();
    echo "$asked asked, $wrong wrong\n";
    exit($wrong === 0 ? 0 : 1);
}
