<?php

declare(strict_types=1);

namespace Cs2;

use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/** Whether a server runs Counter-Strike 2, and where on it things lie. Paths are seen from the root of the server, without a slash in front. */
final readonly class Place
{
    public const string CSGO = 'game/csgo';

    public const string GAMEINFO = self::CSGO.'/gameinfo.gi';

    public const string CYCLE = self::CSGO.'/gamemodes_server.txt';

    public const string METAMOD = self::CSGO.'/addons/metamod';

    public const string SHARP = self::CSGO.'/addons/counterstrikesharp';

    public const string PLUGINS = self::SHARP.'/plugins';

    public const string ADMINS = self::SHARP.'/configs/admins.json';

    public const string GROUPS = self::SHARP.'/configs/admin_groups.json';

    private function __construct(public Server $server, public ServerFiles $files, public Start $start) {}

    /** The menu of every server asks this, so nothing here asks the node. */
    public static function fits(Server $server): bool
    {
        $chosen = array_filter(array_map(fn (mixed $name): string => mb_strtolower(trim((string) $name)), (array) (new ExtensionSettings('cs2')->get('eggs') ?? [])));
        if ($chosen !== []) {
            return in_array(mb_strtolower($server->egg->name), $chosen, true);
        }

        return preg_match('~\bcs2\.sh\b|linuxsteamrt64/cs2\b|game/csgo\b~i', (string) $server->startup) === 1
            || preg_match('/\bcounter[- ]?strike[ :-]*2\b|\bcs ?2\b/i', $server->egg->name) === 1
            || Start::of($server)->said('SRCDS_APPID') === '730';
    }

    public static function of(Server $server): self
    {
        throw_unless(self::fits($server), new Refused('game', 404));

        return new self($server, new ServerFiles($server), Start::of($server));
    }

    /** "1.41.2.5" as the game itself writes it. */
    public function version(): ?string
    {
        return preg_match('/^\s*PatchVersion\s*=\s*([\d.]{3,20})/mi', $this->files->text(self::CSGO.'/steam.inf', 10_000) ?? '', $part) === 1 ? $part[1] : null;
    }

    public function metamod(): bool
    {
        return $this->files->has(self::METAMOD.'/bin');
    }

    public function sharp(): bool
    {
        return $this->files->has(self::SHARP.'/api') || $this->files->has(self::SHARP.'/bin');
    }
}
