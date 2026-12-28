<?php

declare(strict_types=1);

namespace Cs2;

use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Activity;
use Throwable;

/**
 * Puts the line of Metamod back by itself after an update of the game. It looks at the list of one folder every five minutes, and reads the file
 * only when its size or time is another than before.
 */
final class Watch
{
    private const int EVERY = 300;

    /** Asked before anything runs. While the tables are missing the answer is no. */
    public static function waits(): bool
    {
        return (bool) rescue(fn (): bool => Jobs::waits() || Keep::query()->where('next_at', '<=', time())->exists(), false, false);
    }

    public static function tick(): void
    {
        Jobs::tick();
        $until = time() + 45;
        $away = [];
        foreach (Keep::query()->where('next_at', '<=', time())->orderBy('next_at')->limit(200)->get() as $keep) {
            if (time() > $until) {
                break;
            }
            $server = \Pterodactyl\Models\Server::query()->find($keep->server_id);
            if ($server === null) {
                $keep->delete();

                continue;
            }
            $began = $keep->next_at;
            $keep->next_at = time() + self::EVERY;
            // A node that does not answer is asked once and not again for each of its servers.
            if (! isset($away[$server->node_id])) {
                try {
                    self::look($server, $keep);
                } catch (Refused $problem) {
                    $keep->note = $problem->getMessage();
                } catch (DaemonConnectionException $problem) {
                    in_array($problem->getStatusCode(), [502, 503, 504], true) && $away[$server->node_id] = true;
                } catch (Throwable $problem) {
                    report($problem);
                    $keep->note = 'trouble';
                }
            }
            // Whoever switched it on, over or off in the meantime is right, not this look.
            $new = $keep->getDirty();
            Keep::query()->whereKey($keep->server_id)->where(['repair' => true, 'next_at' => $began, 'user_id' => $keep->user_id])->update($new);
        }
    }

    private static function look(\Pterodactyl\Models\Server $server, Keep $keep): void
    {
        $user = $keep->user();
        // It works in the name of whoever switched it on, and only as long as they may.
        $rights = ['ext.cs2.plugins', 'file.read', 'file.read-content', 'file.create', 'file.update', ...($keep->restart ? ['control.stop', 'control.start', 'control.console'] : [])];
        if (! Place::fits($server) || $user === null || ! array_all($rights, fn (string $right): bool => $user->can($right, $server))) {
            [$keep->repair, $keep->restart, $keep->pending, $keep->next_at, $keep->note] = [false, false, false, null, 'rights'];

            return;
        }
        if (! Allowed::open($server) || $server->isSuspended() || $server->status !== null || $server->transfer !== null || Job::running($server) !== null) {
            return;
        }
        $place = Place::of($server);
        $file = $place->files->in(Place::CSGO)['gameinfo.gi'] ?? null;
        $seen = $file === null ? null : mb_substr("$file[size] $file[changed]", 0, 80);
        if ($seen !== $keep->seen && $file !== null && $place->metamod()) {
            Refused::locked('cs2:job:'.$server->id, 60, 2, function () use ($place, $keep, $user, $server): void {
                $text = $place->files->text(Place::GAMEINFO);
                // Taken out on purpose a moment ago, it stays out.
                if (! Keep::query()->whereKey($server->id)->where('repair', true)->exists() || GameInfo::state($text) !== 'off') {
                    return;
                }
                Changes::write($place, $user, 'repair', 'plugins', [Place::GAMEINFO => GameInfo::with((string) $text)], ['self' => true]);
                $keep->pending = (new Console($server))->state() !== 'offline';
                $keep->note = null;
                Activity::event('server:cs2.repair_self')->subject($server)->log();
            });
            $place->files->fresh();
            $file = $place->files->in(Place::CSGO)['gameinfo.gi'] ?? null;
            $seen = $file === null ? null : mb_substr("$file[size] $file[changed]", 0, 80);
        }
        $keep->seen = $seen;
        if (! $keep->pending) {
            return;
        }
        $console = new Console($server);
        if ($console->state() !== 'running') {
            $keep->pending = $console->state() !== 'offline';

            return;
        }
        // It plays without its plugins now. A new start only when that disturbs nobody.
        $status = $keep->restart ? (new Game($place, $console))->look(true)['status'] : null;
        if ($status !== null && $status['humans'] === 0) {
            Jobs::begin($server, $user, 'restart', ['steps' => ['stop', 'start'], 'rights' => ['control.stop', 'control.start'], 'restart' => true]);
            $keep->pending = false;
        }
    }
}
