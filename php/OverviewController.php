<?php

declare(strict_types=1);

namespace Cs2;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

final class OverviewController extends Controller
{
    use Guards;

    public function here(Request $request, Server $server): JsonResponse
    {
        abort_unless(Allowed::open($server) && $request->user()->can('ext.cs2.view', $server), 403);

        return new JsonResponse(['fits' => Place::fits($server)]);
    }

    /** What is being done, or how the last thing ended. */
    public static function job(Server $server): ?array
    {
        return (Job::running($server) ?? Job::query()->where('server_id', $server->id)->where('updated_at', '>', now()->subHour())->latest('updated_at')->latest('id')->first())?->shown();
    }

    public function now(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');

        return new JsonResponse(['job' => self::job($server)]);
    }

    public function overview(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'view');
        $details = (array) json_decode((string) json_encode(Daemon::server($server)->details()), true);
        $state = (string) ($details['state'] ?? 'offline');
        $console = new Console($server);
        $look = $state === 'running' ? (new Game($place, $console))->look($request->boolean('new') && $request->user()->can('control.console', $server))['status'] : null;
        $keep = Keep::of($server);
        $answer = ['state' => $state, 'reads' => self::reads($request, $server), 'job' => self::job($server), 'most' => is_numeric($most = $place->start->value('maxplayers')) ? (int) $most : null,
            'memory' => ['now' => (int) (($details['utilization']['memory_bytes'] ?? 0) / 1_048_576), 'limit' => $server->memory], 'up' => (int) (($details['utilization']['uptime'] ?? 0) / 1000),
            'look' => $look === null ? null : ['map' => $look['map'], 'name' => $look['name'], 'version' => $look['version'], 'humans' => $look['humans'], 'bots' => $look['bots'], 'most' => $look['most']],
            'mode' => Maps::mode($place->start->value('game_type'), $place->start->value('game_mode')), 'address' => $server->allocation === null ? null : ($server->allocation->ip_alias ?: $server->allocation->ip).':'.$server->allocation->port,
            'keep' => ['repair' => $keep->repair, 'restart' => $keep->restart, 'pending' => $keep->pending, 'note' => $keep->note], 'version' => $look['version'] ?? null, 'problems' => [], 'parts' => null,
            'changes' => Change::query()->where('server_id', $server->id)->where('done', true)->orderByDesc('id')->limit(15)->get()->map(fn (Change $one): array => $one->shown())->all()];
        // Without the right to read files nothing is said about them.
        if ($answer['reads']) {
            $line = GameInfo::state($place->files->text(Place::GAMEINFO));
            [$metamod, $sharp] = [$place->metamod(), $place->sharp()];
            $answer['parts'] = ['metamod' => $metamod, 'sharp' => $sharp, 'line' => $line];
            $answer['version'] = $place->version() ?? $answer['version'];
            $say = function (string $word, string $level, ?string $to = null) use (&$answer): void {
                $answer['problems'][] = ['word' => $word, 'level' => $level, 'to' => $to];
            };
            $line === 'missing' && $say('no_game', 'bad');
            $line === 'unreadable' && $say('gameinfo', 'bad');
            $line === 'off' && $metamod && $say('line', 'bad', 'repair');
            $line === 'on' && ! $metamod && $say('line_alone', 'note', 'plugins');
            $sharp && ! $metamod && $say('sharp_alone', 'bad', 'plugins');
            $metamod && $sharp && ! $place->files->has(Place::METAMOD.'/counterstrikesharp.vdf') && $say('sharp_vdf', 'bad', 'plugins');
            $keep->pending && $say('pending', 'note');
            $place->start->value('sv_setsteamaccount') === '' && $say('no_token', 'note');
        }

        return new JsonResponse($answer);
    }

    /** The line of Metamod in gameinfo.gi: back in, or out for a start without plugins. */
    public function line(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'plugins', ...self::WRITE);
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $this->alone($server, function () use ($request, $server, $place, $on): void {
            $text = $place->files->text(Place::GAMEINFO) ?? throw new Refused('gameinfo');
            throw_if($on && ! $place->metamod(), new Refused('no_metamod'));
            Changes::write($place, $request->user(), $on ? 'repair' : 'line_out', 'plugins', [Place::GAMEINFO => $on ? GameInfo::with($text) : GameInfo::without($text)]);
            // Whoever takes it out on purpose does not want it back five minutes later.
            $keep = Keep::of($server);
            if (! $on && $keep->repair) {
                $keep->fill(['repair' => false, 'restart' => false, 'pending' => false, 'next_at' => null])->save();
            }
        });
        $this->log($server, $on ? 'repair' : 'line_out');

        return new JsonResponse(['state' => rescue(fn (): string => (new Console($server))->state(), 'unknown', false)]);
    }

    public function keep(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'plugins', ...self::WRITE);
        $sent = $request->validate(['repair' => ['required', 'boolean'], 'restart' => ['required', 'boolean']]);
        foreach ($sent['restart'] && $sent['repair'] ? ['control.stop', 'control.start', 'control.console'] : [] as $right) {
            abort_unless($request->user()->can($right, $server), 403);
        }
        Keep::of($server)->fill(['repair' => $sent['repair'], 'restart' => $sent['repair'] && $sent['restart'], 'pending' => false, 'next_at' => $sent['repair'] ? time() : null, 'seen' => null, 'note' => null, 'user_id' => $request->user()->id])->save();
        $this->log($server, $sent['repair'] ? 'keep_on' : 'keep_off');

        return new JsonResponse(['done' => true]);
    }

    public function undo(Request $request, Server $server, int $change): JsonResponse
    {
        $place = $this->may($request, $server, 'view', ...self::WRITE);
        $one = Change::query()->where('server_id', $server->id)->find($change) ?? throw new Refused('gone', 404);
        foreach (["ext.cs2.$one->area", 'file.delete'] as $right) {
            abort_unless($request->user()->can($right, $server), 403);
        }
        $this->alone($server, function () use ($request, $server, $place, $one): void {
            // Programs the game has loaded are only moved while it is off.
            throw_if($one->data['off'] && (new Console($server))->state() !== 'offline', new Refused('stop_first'));
            Changes::undo($place, $request->user(), $one->refresh());
        });
        $this->log($server, 'undo', ['name' => (string) ($one->data['about']['name'] ?? '')]);

        return new JsonResponse(['done' => true]);
    }

    public function restart(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view', ...$rights = ['control.stop', 'control.start', 'control.restart']);
        throw_if((new Console($server))->state() === 'offline', new Refused('offline'));

        return new JsonResponse(['job' => Jobs::begin($server, $request->user(), 'restart', ['steps' => ['warn', 'stop', 'start'], 'rights' => $rights, 'restart' => true])->shown()]);
    }

    public function cancel(Request $request, Server $server, int $job): JsonResponse
    {
        $this->may($request, $server, 'plugins');
        Jobs::cancel($server, Job::query()->where('server_id', $server->id)->find($job) ?? throw new Refused('gone', 404));
        $this->log($server, 'called_off');

        return new JsonResponse(['done' => true]);
    }
}
