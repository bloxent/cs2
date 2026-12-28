<?php

declare(strict_types=1);

namespace Cs2;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class MapsController extends Controller
{
    use Guards;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'maps');
        $reads = self::reads($request, $server);
        $state = (new Console($server))->state();
        $text = $reads ? $place->files->text(Place::CYCLE) : null;
        $start = $place->start;

        return new JsonResponse(['state' => $state, 'reads' => $reads, 'maps' => Maps::all($reads ? $place->files : null), 'modes' => array_keys(Maps::MODES),
            'now' => $state === 'running' && $request->user()->can('control.console', $server) ? (new Game($place, new Console($server)))->look()['status']['map'] ?? null : null, 'favourites' => Keep::of($server)->data['favourites'] ?? [],
            'cycle' => $reads ? Cycle::read($text) : null, 'sum' => hash('sha256', (string) $text), 'group' => Cycle::GROUP,
            'start' => ['map' => $start->value('map'), 'mode' => Maps::mode($start->value('game_type'), $start->value('game_mode')), 'open' => $start->open('map', $request->user()), 'group' => $start->value('mapgroup')]]);
    }

    /** @return array{kind: string, value: string, mode: ?string} */
    private static function to(Request $request): array
    {
        $sent = $request->validate(['kind' => ['required', 'in:map,workshop,collection'], 'value' => ['required', 'string', 'max:300'], 'mode' => ['nullable', 'string', 'in:'.implode(',', array_keys(Maps::MODES))]]);
        $value = $sent['kind'] === 'map' ? (preg_match(Maps::NAME, $sent['value']) === 1 ? $sent['value'] : throw new Refused('map', 422)) : Maps::workshop($sent['value']) ?? throw new Refused('workshop', 422);

        return ['kind' => $sent['kind'], 'value' => $value, 'mode' => $sent['mode'] ?? null];
    }

    public function change(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'maps', ...self::SPEAK);
        $to = self::to($request);
        $starts = $request->boolean('start') && $to['kind'] === 'map';
        $starts && abort_unless($request->user()->can('startup.update', $server), 403);
        $now = $this->speaking($place)->change($to);
        // The next start begins with it too, as far as the egg has variables for that.
        $kept = null;
        if ($starts) {
            $kept = $place->start->put('map', $to['value'], $request->user());
            if ($to['mode'] !== null) {
                $place->start->put('game_type', (string) Maps::MODES[$to['mode']][0], $request->user());
                $place->start->put('game_mode', (string) Maps::MODES[$to['mode']][1], $request->user());
            }
        }
        $this->log($server, 'map', ['name' => $to['value']]);

        return new JsonResponse(['now' => $now, 'kept' => $kept]);
    }

    public function favourites(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'maps');
        // One is added or taken away, never the whole list sent: two people may have it open.
        $sent = $request->validate(['do' => ['required', 'in:add,remove'], 'name' => ['nullable', 'string', 'max:60']]);
        $one = self::to($request) + ['name' => trim((string) ($sent['name'] ?? ''))];
        $keep = Keep::change($server, function (array $data) use ($sent, $one): array {
            $all = $data['favourites'] ?? [];
            $same = array_find_key($all, fn (array $other): bool => $other == $one);
            if ($sent['do'] === 'remove') {
                unset($all[$same ?? -1]);
            } elseif ($same === null) {
                throw_if(count($all) >= 50, new Refused('favourites', 422));
                $all[] = $one;
            }

            return ['favourites' => array_values($all)] + $data;
        });

        return new JsonResponse(['favourites' => $keep->data['favourites']]);
    }

    public function cycle(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'maps', ...self::WRITE);
        $sent = $request->validate(['maps' => ['present', 'array', 'list', 'max:100'], 'maps.*' => ['string', 'distinct', 'regex:'.Maps::NAME], 'mode' => ['required', 'string', 'in:'.implode(',', array_keys(Maps::MODES))], 'sum' => ['required', 'string'], 'now' => ['nullable', 'boolean']]);
        $now = ($sent['now'] ?? false) && $sent['maps'] !== [];
        $now && abort_unless($request->user()->can('control.console', $server), 403);
        $this->alone($server, function () use ($request, $place, $sent): void {
            $text = $place->files->text(Place::CYCLE);
            throw_unless(hash_equals(hash('sha256', (string) $text), $sent['sum']), new Refused('changed'));
            Changes::write($place, $request->user(), 'cycle', 'maps', [Place::CYCLE => Cycle::write($text, $sent['maps'], $sent['mode'])], ['count' => count($sent['maps'])]);
        });
        $this->log($server, 'cycle', ['count' => count($sent['maps'])]);
        // The file is written: when the server cannot be told, that is said and the change stays.
        $told = $now && rescue(function () use ($server, $place, $sent): bool {
            $game = $this->speaking($place);
            (new Console($server))->say('mapgroup '.Cycle::GROUP);
            $game->change(['kind' => 'map', 'value' => $sent['maps'][0], 'mode' => $sent['mode']]);

            return true;
        }, false, false);

        return new JsonResponse(['told' => $told]);
    }
}
