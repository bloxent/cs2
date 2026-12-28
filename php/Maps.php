<?php

declare(strict_types=1);

namespace Cs2;

/** Maps, modes, and what fits together. */
final class Maps
{
    /** mode => game_type, game_mode, the names in gamemodes_server.txt, and the settings file of the mode */
    public const array MODES = [
        'casual' => [0, 0, 'classic', 'casual', 'casual'],
        'competitive' => [0, 1, 'classic', 'competitive', 'competitive'],
        'wingman' => [0, 2, 'classic', 'scrimcomp2v2', 'competitive2v2'],
        'armsrace' => [1, 0, 'gungame', 'gungameprogressive', 'armsrace'],
        'deathmatch' => [1, 2, 'gungame', 'deathmatch', 'deathmatch'],
        'custom' => [3, 0, 'custom', 'custom', 'custom'],
    ];

    /** Shown when the files of the server cannot be read or the game is not installed yet. */
    public const array OFFICIAL = ['de_ancient', 'de_anubis', 'de_dust2', 'de_inferno', 'de_mirage', 'de_nuke', 'de_overpass', 'de_train', 'de_vertigo', 'cs_italy', 'cs_office', 'ar_baggage', 'ar_pool_day', 'ar_shoots'];

    public const string NAME = '/^[a-z0-9_]{1,64}$/iD';

    /** @return list<array{name: string, kind: string, modes: list<string>}> */
    public static function all(?ServerFiles $files): array
    {
        $found = [];
        foreach ($files?->in(Place::CSGO.'/maps') ?? [] as $file) {
            // The folder also holds parts of the menu, "de_dust2_vanity" for one, which nobody can play.
            if (! $file['folder'] && preg_match('/^((?:de|cs|ar|dm|aim|awp|fy|surf|kz|bhop|hns|mg|ze|zm|jb|am|he|35hp|gg|as)_\w{1,60})\.vpk$/iD', $file['name'], $part) === 1 && preg_match('/_(?:vanity|preview|lobby|skybox)$|_\d{3}$/i', $part[1]) !== 1) {
                $found[] = $part[1];
            }
        }
        $names = $found === [] ? self::OFFICIAL : $found;
        natcasesort($names);

        return array_map(fn (string $name): array => ['name' => $name, 'kind' => in_array($name, self::OFFICIAL, true) ? 'official' : 'own', 'modes' => self::fits($name)], array_values($names));
    }

    /** What the name says the map was made for. Only a proposal: every mode can be chosen. @return list<string> */
    public static function fits(string $map): array
    {
        return match (true) {
            preg_match('/^(?:de|cs)_/i', $map) === 1 => in_array($map, ['de_inferno', 'de_nuke', 'de_overpass', 'de_vertigo'], true) ? ['casual', 'competitive', 'wingman', 'deathmatch'] : ['casual', 'competitive', 'deathmatch'],
            preg_match('/^ar_/i', $map) === 1 => ['armsrace', 'deathmatch'],
            default => ['custom', 'casual'],
        };
    }

    /** The number of a Workshop entry, from itself or from its address. */
    public static function workshop(string $typed): ?string
    {
        $typed = trim($typed);

        return preg_match('/^\d{6,20}$/D', $typed) === 1 ? $typed
            : (preg_match('~^https://steamcommunity\.com/(?:sharedfiles|workshop)/filedetails/?\?(?:[^#]*&)?id=(\d{6,20})(?:[&#].*)?$~iD', $typed, $part) === 1 ? $part[1] : null);
    }

    public static function mode(?string $type, ?string $mode): ?string
    {
        return $type === null || $mode === null ? null : array_find_key(self::MODES, fn (array $one): bool => (string) $one[0] === $type && (string) $one[1] === $mode);
    }
}
