<?php

declare(strict_types=1);

namespace Cs2;

use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * What is remembered about a server: whether the line of Metamod is put back by itself, favourites, and where plugins came from.
 *
 * @property int $server_id
 * @property int|null $user_id
 * @property bool $repair
 * @property bool $restart
 * @property bool $pending repaired while it ran: the plugins come with the next start
 * @property int|null $next_at
 * @property string|null $seen size and time of gameinfo.gi when it was looked at last
 * @property string|null $note
 * @property array{favourites?: list<array<string, mixed>>, from?: array<string, array<string, string>>}|null $data
 */
final class Keep extends Model
{
    protected $table = 'cs2_servers';

    protected $primaryKey = 'server_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['repair' => 'boolean', 'restart' => 'boolean', 'pending' => 'boolean', 'next_at' => 'integer', 'data' => 'array'];

    public static function of(Server $server): self
    {
        return self::query()->find($server->id) ?? new self(['server_id' => $server->id, 'repair' => false, 'restart' => false, 'pending' => false]);
    }

    public function user(): ?User
    {
        return $this->user_id === null ? null : User::query()->find($this->user_id);
    }

    /** Where a part came from: "metamod", "sharp", or the folder of a plugin. @param array<string, string>|null $from */
    public static function from(Server $server, string $what, ?array $from): void
    {
        self::change($server, function (array $data) use ($what, $from): array {
            unset($data['from'][$what]);

            return $from === null ? $data : array_replace_recursive($data, ['from' => [$what => $from]]);
        });
    }

    /** One after the other: a favourite and the origin of a plugin may come in the same moment. @param \Closure(array<string, mixed>): array<string, mixed> $do */
    public static function change(Server $server, \Closure $do): self
    {
        return Refused::locked('cs2:keep:'.$server->id, 10, 5, function () use ($server, $do): self {
            $keep = self::of($server);
            $keep->data = $do($keep->data ?? []);
            $keep->save();

            return $keep;
        });
    }
}
