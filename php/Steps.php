<?php

declare(strict_types=1);

namespace Cs2;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettings;
use Throwable;

/** The steps of a job. Every one can run again without harm. */
final class Steps
{
    private const int STOP = 180;

    private const int AWAY = 900;

    private Server $server;

    private Place $place;

    private Console $console;

    public function __construct(private readonly SendsServerPower $power) {}

    /** @return int seconds to wait before the next step */
    public function run(Job $job): int
    {
        if (! $this->prepare($job)) {
            return 0;
        }
        // In the worker nobody is signed in: the log names who asked. In a request the person who is there stays.
        $user = $job->user();
        $borrowed = ! Auth::check() && $user !== null;
        $borrowed && Auth::setUser($user);
        try {
            throw_if($this->server->isSuspended() || $this->server->transfer !== null || $this->server->status !== null, new Refused('busy'));
            if ($job->step !== 'start') {
                throw_unless(Allowed::open($this->server), new Refused('closed'));
                throw_unless(array_all($job->data['rights'] ?? [], fn (string $right): bool => $user !== null && $user->can($right, $this->server)), new Refused('rights'));
            }
            $wait = $this->{$job->step}($job);
            $this->remember($job, ['away' => null]);

            return $wait;
        } catch (Refused $problem) {
            // Broken off in the middle, and the node takes nothing back yet: tried again like a node that is away.
            if ($problem->getMessage() === 'half') {
                $since = $job->data['away'] ?? time();
                $this->remember($job, ['away' => $since]);
                if (time() - $since < self::AWAY) {
                    return 20;
                }
            }
            $this->fail($job, $problem->getMessage());
        } catch (DaemonConnectionException $problem) {
            if (ServerFiles::full($problem)) {
                $this->fail($job, 'full');

                return 0;
            }
            $since = $job->data['away'] ?? time();
            $this->remember($job, ['away' => $since]);
            if (time() - $since < self::AWAY) {
                return 20;
            }
            $this->fail($job, 'node');
        } catch (Throwable $problem) {
            report($problem);
            $this->fail($job, 'trouble');
        } finally {
            $borrowed && Auth::forgetGuards();
        }

        return 0;
    }

    private function prepare(Job $job): bool
    {
        $server = $job->server();
        // Gone, or another game by now: there is nothing left to do here.
        if ($server === null || ! Place::fits($server)) {
            $job->status = 'failed';
            $job->note = 'gone';
            $job->save();
            File::delete($job->box());

            return false;
        }
        $this->server = $server;
        $this->place = Place::of($server);
        $this->console = new Console($server);

        return true;
    }

    /** The work on it died three times: it is not given out again. */
    public function abandon(Job $job): void
    {
        if ($this->prepare($job)) {
            $job->data = array_diff_key($job->data, ['tried' => 0]);
            $this->fail($job, 'trouble');
        }
    }

    private static function most(): int
    {
        return max(1, (int) (new ExtensionSettings('cs2')->get('largest') ?? 200)) * 1_048_576;
    }

    /** The archive comes into the panel: from GitHub, or from the server where a person put it. */
    private function fetch(Job $job): int
    {
        $source = $job->data['source'];
        File::ensureDirectoryExists(dirname($job->box()));
        if (isset($source['arrival'])) {
            $path = ServerFiles::ARRIVALS.'/'.$source['arrival'];
            $size = $this->place->files->size($path) ?? throw new Refused('arrival_gone');
            throw_if($size > self::most(), new Refused('too_big'));
            $to = fopen($job->box(), 'wb');
            try {
                $this->place->files->pour($path, fn (string $piece) => fwrite($to, $piece), 45);
            } finally {
                fclose($to);
            }
            throw_unless(filesize($job->box()) === $size, new Refused('archive'));
        } elseif (! Download::more($source, $job->box(), self::most())) {
            $tries = 1 + (int) ($job->data['tries'] ?? 0);
            $have = is_file($job->box()) ? (int) filesize($job->box()) : 0;
            // While something comes it goes on at once. If not, it asks less and less often, for about ten minutes.
            $still = $have > ($job->data['have'] ?? 0) ? 0 : 1 + (int) ($job->data['still'] ?? 0);
            if ($tries > 60 || $still > 25) {
                Log::warning('[cs2] The download did not come: '.(Download::$last ?? 'no reason named'));
                throw new Refused('unreachable');
            }
            $this->remember($job, ['tries' => $tries, 'still' => $still, 'have' => $have]);

            return 1 + 2 * $still;
        }
        $entries = Pack::entries($job->box(), str_ends_with(strtolower($source['name']), '.zip'));
        $this->remember($job, ['plan' => match ($job->data['what']) {
            'metamod' => Pack::metamod($entries),
            'sharp' => Pack::sharp($entries),
            default => Pack::plugins($entries),
        }, 'folder' => Changes::folder()]);

        return $this->next($job);
    }

    private function send(Job $job): int
    {
        // Under one name that stays, so that a step that runs again finds what the first one sent.
        $this->place->files->send($job->box(), $job->data['folder'].'/'.$this->archive($job), 45);
        $size = $this->place->files->size($job->data['folder'].'/'.$this->archive($job));
        throw_unless($size === filesize($job->box()), new Refused('archive'));

        return $this->next($job);
    }

    private function archive(Job $job): string
    {
        return str_ends_with(strtolower($job->data['source']['name']), '.zip') ? 'new.zip' : 'new.tar.gz';
    }

    private function unpack(Job $job): int
    {
        $files = $this->place->files;
        $stage = $job->data['folder'].'/new';
        if (! isset($job->data['unpacking'])) {
            $files->folder($stage);
            $this->remember($job, ['unpacking' => time()]);
            if (! $files->unpack($job->data['folder'].'/'.$this->archive($job), $stage)) {
                return 5;
            }
        }
        // The node goes on by itself after we stopped waiting. All is there once every file has its size.
        $files->fresh();
        $there = $files->tree($stage, [], 12);
        if (count($there) < $job->data['plan']['count'] || array_sum($there) < $job->data['plan']['size']) {
            throw_if(time() - $job->data['unpacking'] > 600, new Refused('archive'));

            return 5;
        }
        $files->remove($job->data['folder'].'/'.$this->archive($job));
        File::delete($job->box());
        isset($job->data['source']['arrival']) && $files->remove(ServerFiles::ARRIVALS.'/'.$job->data['source']['arrival']);

        return $this->next($job);
    }

    /** Whoever plays hears of it a moment before. */
    private function warn(Job $job): int
    {
        if (($job->data['live'] ?? false) || $this->console->state() !== 'running') {
            return $this->next($job);
        }
        if (! isset($job->data['warned'])) {
            $this->remember($job, ['warned' => time()]);
            $words = (string) trans('ext-cs2::game.restart', [], $job->user()?->language ?? 'en');
            rescue(fn () => (new Game($this->place, $this->console))->say($words), report: false);

            return 10;
        }

        return $this->next($job);
    }

    private function stop(Job $job): int
    {
        if (($job->data['live'] ?? false) || $this->console->state() === 'offline') {
            return $this->next($job);
        }
        if (! isset($job->data['stopping'])) {
            $this->power->send($this->server, 'stop');
            $this->remember($job, ['stopping' => time()]);
        }
        throw_if(time() - $job->data['stopping'] > self::STOP, new Refused('stubborn'));

        return 3;
    }

    private function place(Job $job): int
    {
        throw_if(! ($job->data['live'] ?? false) && $this->console->state() !== 'offline', new Refused('running'));
        $what = $job->data['what'];
        $removes = $job->kind === 'remove';
        $folder = $job->data['folder'] ?? Changes::folder();
        $this->remember($job, ['folder' => $folder]);
        $files = $this->place->files;
        $texts = [];
        $info = $what === 'metamod' ? $files->text(Place::GAMEINFO) : null;
        if ($info !== null && GameInfo::state($info) !== 'unreadable') {
            $texts[Place::GAMEINFO] = $removes ? GameInfo::without($info) : GameInfo::with($info);
        }
        $before = Keep::of($this->server)->data['from'][$what] ?? null;
        $now = $removes ? null : array_filter(['repo' => $job->data['source']['repo'] ?? null, 'tag' => $job->data['source']['tag'] ?? null]) + ['at' => (string) time()];
        $name = $job->data['plan']['names'][0] ?? null;
        $what = $what === 'plugin' ? (string) $name : $what;
        if ($what !== $job->data['what']) {
            $before = Keep::of($this->server)->data['from'][$what] ?? null;
        }
        $about = ['name' => $job->data['about']['name'] ?? $name ?? '', 'tag' => $now['tag'] ?? '', 'from' => ['what' => $what, 'before' => $before, 'now' => $now]];
        $moves = $removes ? [Pack::aside($files, Pack::OWN[$job->data['what']], $folder)] : Pack::moves($files, $job->data['plan'], $folder);
        // A step that was cut off right after the change does not change anything twice.
        Change::query()->where(['server_id' => $this->server->id, 'folder' => $folder, 'kind' => $job->kind, 'done' => true])->exists()
            || Changes::apply($this->place, $job->user(), $job->kind, 'plugins', $moves, $texts, $about, $folder, ! ($job->data['live'] ?? false), true);
        // What was not needed from the archive.
        $files->fresh();
        $files->has("$folder/new") && rescue(fn () => $files->remove("$folder/new"), report: false);
        Keep::from($this->server, $what, $now);
        $this->remember($job, ['about' => ['name' => $about['name'], 'tag' => $about['tag'], 'left' => $job->data['plan']['left'] ?? 0]]);

        return $this->next($job);
    }

    private function start(Job $job): int
    {
        if (! ($job->data['start'] ?? false) || ($job->data['live'] ?? false)) {
            return $this->next($job);
        }
        if (! isset($job->data['starting'])) {
            $this->power->send($this->server, 'start');
            $this->remember($job, ['starting' => time()]);

            return 3;
        }
        // A busy node says "offline" for a while after it was told to start.
        if (time() - $job->data['starting'] < 60 && rescue(fn (): string => $this->console->state(), 'offline', false) === 'offline') {
            return 3;
        }

        return $this->next($job);
    }

    private function next(Job $job): int
    {
        $steps = $job->data['steps'];
        $next = $steps[array_search($job->step, $steps, true) + 1] ?? null;
        if ($next === null) {
            $job->status = 'done';
            Activity::event("server:cs2.$job->kind")->subject($this->server)->property(['name' => (string) ($job->data['about']['name'] ?? ''), 'tag' => (string) ($job->data['about']['tag'] ?? '')])->log();
        } else {
            $job->step = $next;
        }
        $job->save();

        return 0;
    }

    /** What was stopped for this is started again. */
    private function fail(Job $job, string $why): void
    {
        // While the game is still off. If the node does not let it happen, the planner goes on trying.
        rescue(fn () => Changes::mend($this->server), report: false);
        if (isset($job->data['stopping']) && ($job->data['start'] ?? false) && $job->step !== 'start') {
            rescue(function (): void {
                $this->console->state() === 'offline' && $this->power->send($this->server, 'start');
            });
        }
        $job->status = 'failed';
        $job->note = $why;
        $job->save();
        Activity::event("server:cs2.failed_$job->kind")->subject($this->server)->property(['name' => (string) ($job->data['about']['name'] ?? '')])->log();
        $this->tidy($job);
    }

    /** What a job that ended early leaves behind: the archive here, and the folder there unless a change needs it. */
    public function tidy(Job $job): void
    {
        File::delete($job->box());
        $folder = $job->data['folder'] ?? null;
        $server = $job->server();
        if ($folder !== null && $server !== null && ! Change::query()->where(['server_id' => $server->id, 'folder' => $folder])->exists()) {
            rescue(function () use ($server, $folder): void {
                $files = new ServerFiles($server);
                $files->has($folder) && $files->remove($folder);
            }, report: false);
        }
    }

    private function remember(Job $job, array $more): void
    {
        $data = array_filter($more + $job->data, fn (mixed $value): bool => $value !== null);
        if ($data !== $job->data) {
            $job->data = $data;
            $job->save();
        }
    }
}
