<?php

declare(strict_types=1);

namespace Cs2;

/** The one line of game/csgo/gameinfo.gi that lets Metamod load. Every update of the game writes the file anew, without it. */
final class GameInfo
{
    public const string VALUE = 'csgo/addons/metamod';

    private const array PATH = ['GameInfo', 'FileSystem', 'SearchPaths'];

    /** @return 'on'|'off'|'missing'|'unreadable' */
    public static function state(?string $text): string
    {
        if ($text === null) {
            return 'missing';
        }
        $paths = self::paths($text);

        return $paths === null ? 'unreadable' : (self::line($paths) === null ? 'off' : 'on');
    }

    /** @return array<string, mixed>|null */
    private static function paths(string $text): ?array
    {
        $nodes = Kv::read($text);
        $paths = $nodes === null ? null : Kv::find($nodes, self::PATH);

        return $paths === null || $paths['value'] !== null ? null : $paths;
    }

    /** @param array<string, mixed> $paths @return array<string, mixed>|null */
    private static function line(array $paths): ?array
    {
        return array_find($paths['in'], fn (array $one): bool => strcasecmp($one['key'], 'Game') === 0 && strcasecmp(rtrim((string) $one['value'], '/'), self::VALUE) === 0);
    }

    /** In front of the first "Game", so that Metamod is found before the game itself. */
    public static function with(string $text): string
    {
        $paths = self::paths($text) ?? throw new Refused('gameinfo');
        if (self::line($paths) !== null) {
            return $text;
        }
        $break = str_contains($text, "\r\n") ? "\r\n" : "\n";
        $first = array_find($paths['in'], fn (array $one): bool => strcasecmp($one['key'], 'Game') === 0) ?? throw new Refused('gameinfo');
        $start = (int) strrpos(substr($text, 0, $first['start']), "\n") + 1;
        $tab = substr($text, $start, $first['start'] - $start);

        return trim($tab) === '' ? substr($text, 0, $start).$tab."Game\t".self::VALUE.$break.substr($text, $start)
            : substr($text, 0, $first['start'])."Game\t".self::VALUE."$break\t\t\t".substr($text, $first['start']);
    }

    public static function without(string $text): string
    {
        while (($paths = self::paths($text)) !== null && ($line = self::line($paths)) !== null) {
            $start = (int) strrpos(substr($text, 0, $line['start']), "\n") + 1;
            $start = trim(substr($text, $start, $line['start'] - $start)) === '' ? $start : $line['start'];
            preg_match('~\G[ \t]*(?://[^\n]*)?\r?\n?~', $text, $rest, 0, $line['end']);
            $text = substr($text, 0, $start).substr($text, $line['end'] + strlen($rest[0] ?? ''));
        }

        return $text;
    }
}
