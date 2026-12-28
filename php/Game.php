<?php

declare(strict_types=1);

namespace Cs2;

use Illuminate\Support\Facades\Cache;

/** What the running game says and what it can be told, through its console. */
final readonly class Game
{
    /** Every question is a line in the console people read, so an answer is good for a while. */
    private const int KEPT = 45;

    private string $key;

    public function __construct(private Place $place, private Console $console)
    {
        $this->key = 'cs2:look:'.$place->server->id;
    }

    /** @return array{status: ?array<string, mixed>, raw: ?string, at: int} status null: no answer, or one that was not understood; then it is in raw */
    public function look(bool $new = false): array
    {
        $known = $new ? null : Cache::get($this->key);
        if (is_array($known)) {
            return $known;
        }
        $heard = [];
        $read = function (array $lines) use (&$heard): ?array {
            $heard = $lines;
            $status = Status::read($lines);

            return $status !== null && $status['ended'] ? $status : null;
        };
        // An answer without an end is taken as it is once nothing more comes.
        $status = $this->console->ask('status', $read, 4) ?? Status::read($heard);
        $found = ['status' => $status, 'raw' => $status === null && $heard !== [] ? Status::plain($heard) : null, 'at' => time()];
        Cache::put($this->key, $found, self::KEPT);

        return $found;
    }

    public function forget(): void
    {
        Cache::forget($this->key);
    }

    /** Words for the console: nothing in them can end the quotes, the line or the command. */
    public static function clean(string $text, int $most = 200): string
    {
        $text = (string) preg_replace('/[\x00-\x1f\x7f\x{2028}\x{2029}]+/u', ' ', $text);

        return mb_substr(trim(strtr($text, ['"' => "'", ';' => ',', '\\' => '/'])), 0, $most);
    }

    public function say(string $text): void
    {
        $this->console->say('say "'.self::clean($text).'"');
    }

    /** The number of a person is given anew when they leave, so it is asked whether it still is the same one. Null: nobody can say whether they are gone. */
    public function kick(int $id, string $name, string $reason): ?bool
    {
        $here = fn (?array $status): bool => $status !== null && array_any($status['players'], fn (array $one): bool => $one['id'] === $id && $one['name'] === $name);
        throw_unless($here($this->look(true)['status']), new Refused('left'));
        $reason = self::clean($reason);
        $this->console->say("kickid $id".($reason === '' ? '' : " \"$reason\""));
        usleep(1_500_000);
        $after = $this->look(true)['status'];

        return $after === null ? null : ! $here($after);
    }

    /** @param array{kind: string, value: string, mode: ?string} $to @return ?string the map the game says it plays a little later */
    public function change(array $to): ?string
    {
        if ($to['mode'] !== null) {
            [$type, $mode] = Maps::MODES[$to['mode']];
            $this->console->say("game_type $type");
            $this->console->say("game_mode $mode");
        }
        $this->console->say(match ($to['kind']) {
            'map' => "changelevel $to[value]",
            'workshop' => "host_workshop_map $to[value]",
            'collection' => "host_workshop_collection $to[value]",
        });
        $this->forget();
        sleep(3);

        return $this->look(true)['status']['map'] ?? null;
    }
}
