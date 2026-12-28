<?php

declare(strict_types=1);

namespace Cs2;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class SettingsController extends Controller
{
    use Guards;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::READ);
        $files = Settings::files();
        $file = $request->validate(['file' => ['nullable', 'string', 'in:'.implode(',', array_keys($files))]])['file'] ?? 'server';
        $text = $place->files->text($files[$file]);

        return new JsonResponse(['state' => (new Console($server))->state(), 'file' => $file, 'files' => array_keys($files), 'there' => $text !== null, 'rows' => Settings::rows((string) $text), 'sum' => hash('sha256', (string) $text), 'path' => basename($files[$file]),
            'egg' => $file === 'server' && str_contains((string) json_encode($server->egg->config_files ?? '', JSON_UNESCAPED_SLASHES), 'server.cfg')]);
    }

    public function save(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'settings', ...self::WRITE);
        $files = Settings::files();
        $sent = $request->validate(['file' => ['required', 'string', 'in:'.implode(',', array_keys($files))], 'sum' => ['required', 'string'], 'values' => ['required', 'array', 'max:100'], 'now' => ['nullable', 'boolean']]);
        $now = $sent['now'] ?? false;
        $now && abort_unless($request->user()->can('control.console', $server), 403);
        $values = [];
        foreach ($sent['values'] as $key => $value) {
            $values[(string) $key] = Settings::value((string) $key, $value);
        }
        $this->alone($server, function () use ($request, $place, $files, $sent, $values): void {
            $old = $place->files->text($files[$sent['file']]);
            throw_unless(hash_equals(hash('sha256', (string) $old), $sent['sum']), new Refused('changed'));
            $text = (string) $old;
            foreach ($values as $key => $value) {
                $text = Cfg::set($text, $key, $value);
            }
            Changes::write($place, $request->user(), 'settings', 'settings', [$files[$sent['file']] => $text], ['name' => basename($files[$sent['file']]), 'count' => count($values)]);
        });
        $this->log($server, 'settings', ['name' => implode(', ', array_keys($values))]);
        // The file is written: a node that breaks off now does not undo that.
        $told = $now && rescue(function () use ($server, $files, $sent): bool {
            $console = new Console($server);
            if ($console->state() !== 'running') {
                return false;
            }
            // The whole file and not each value: a password would stand in the console for everybody to read.
            $console->say('exec '.basename($files[$sent['file']], '.cfg'));

            return true;
        }, false, false);

        return new JsonResponse(['told' => $told]);
    }
}
