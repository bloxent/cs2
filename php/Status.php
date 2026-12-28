<?php

declare(strict_types=1);

namespace Cs2;

/**
 * What the game answers to "status". Its shape changed with every generation of the engine and is written down nowhere, so both known ones are read:
 * the older with a # before every person and their SteamID, and that of Counter-Strike 2, which ends with #end and names no SteamID.
 */
final class Status
{
    /** 2  01:23  35  0  active  786432  1.2.3.4:27005  'Name' */
    private const string NEW = '/^\s*(\d{1,5})\s+(BOT|\[NoChan\]|\d+:\d{2}(?::\d{2})?)\s+(\d+)\s+(\d+)\s+([a-z]+)\s+\d+\s*(?:\S+\s+)?\'(.*)\'\s*$/iu';

    /** # 2 1 "Name" STEAM_1:0:1 01:23 35 0 active 196608 1.2.3.4:27005 */
    private const string OLD = '/^\s*#\s*(\d{1,5})\s+(?:\d+\s+)?"(.*)"\s+(BOT|STEAM_\d:\d:\d+|\[U:\d:\d+\]|\S+)(?:\s+(\d+:\d{2}(?::\d{2})?)\s+(\d+)\s+(\d+))?(?:\s+([a-z]+))?.*$/iu';

    /**
     * @param  list<string>  $lines
     * @return array{map: ?string, name: ?string, version: ?string, humans: ?int, bots: ?int, most: ?int, players: list<array<string, mixed>>, ended: bool}|null null: this is no answer to "status"
     */
    public static function read(array $lines): ?array
    {
        // Two people may have asked at once: the last answer counts.
        $from = array_find_key(array_reverse($lines, true), fn (string $line): bool => preg_match('/^\s*(?:hostname\s*:|Server:\s+Running)/i', $line) === 1);
        $lines = array_slice($lines, $from ?? 0);
        $said = [];
        $players = [];
        $ended = false;
        foreach ($lines as $line) {
            if (preg_match('/^\s*(hostname|version|map|players)\s*:\s*(.*?)\s*$/i', $line, $part) === 1) {
                $said[strtolower($part[1])] ??= $part[2];
            } elseif (preg_match('/^\s*loaded spawngroup\(\s*1\)\s*:\s*SV:\s*\[1:\s*([\w\/.-]+)/i', $line, $part) === 1) {
                $said['map'] = $part[1];
            } elseif (preg_match('/^\s*#\s*end\b/i', $line) === 1) {
                $ended = true;
            } elseif (preg_match(self::NEW, $line, $part) === 1) {
                // Somebody who only knocks has the number 65535 and no name.
                if ($part[2] !== '[NoChan]' && $part[1] !== '65535') {
                    $players[] = self::one((int) $part[1], $part[6], null, strtoupper($part[2]) === 'BOT', $part[2], (int) $part[3], (int) $part[4]);
                }
            } elseif (preg_match(self::OLD, $line, $part) === 1) {
                $players[] = self::one((int) $part[1], $part[2], $part[3], strtoupper($part[3]) === 'BOT', $part[4] ?? '', isset($part[5]) ? (int) $part[5] : null, isset($part[6]) ? (int) $part[6] : null);
            }
        }
        if (! isset($said['players']) && ! (isset($said['hostname']) && $ended)) {
            return null;
        }
        $counts = $said['players'] ?? '';
        $number = fn (string $pattern): ?int => preg_match($pattern, $counts, $part) === 1 ? (int) $part[1] : null;
        $most = $number('/\((\d+)(?:\/\d+)?\s+max/i');

        return ['map' => preg_match('/^([\w\/.-]+)/', $said['map'] ?? '', $part) === 1 ? basename($part[1]) : null, 'name' => isset($said['hostname']) ? mb_substr($said['hostname'], 0, 200) : null,
            'version' => preg_match('/^([\d.]{3,20})/', $said['version'] ?? '', $part) === 1 ? $part[1] : null, 'humans' => $number('/(\d+)\s+humans?/i'), 'bots' => $number('/(\d+)\s+bots?/i'),
            'most' => $most === 0 ? null : $most, 'players' => $players, 'ended' => $ended];
    }

    /** @return array<string, mixed> */
    private static function one(int $id, string $name, ?string $steam, bool $bot, string $time, ?int $ping, ?int $loss): array
    {
        $name = mb_substr((string) preg_replace('/[\p{Cc}\x{202a}-\x{202e}\x{2066}-\x{2069}]/u', '', $name), 0, 128);

        return ['id' => $id, 'name' => $name, 'steam' => $bot ? null : self::steam($steam), 'bot' => $bot, 'time' => str_contains($time, ':') ? $time : null, 'ping' => $bot ? null : $ping, 'loss' => $bot ? null : $loss];
    }

    /** Every way to write an account as the seventeen figures of the profile address. */
    public static function steam(?string $id): ?string
    {
        $account = match (true) {
            preg_match('/^STEAM_\d:([01]):(\d{1,10})$/D', (string) $id, $part) === 1 => (int) $part[2] * 2 + (int) $part[1],
            preg_match('/^\[U:1:(\d{1,10})\]$/D', (string) $id, $part) === 1 => (int) $part[1],
            default => 0,
        };

        return preg_match('/^7656119\d{10}$/D', (string) $id) === 1 ? $id : ($account > 0 ? (string) (76_561_197_960_265_728 + $account) : null);
    }

    /** The answer for somebody to read. Addresses of people are not shown. @param list<string> $lines */
    public static function plain(array $lines): string
    {
        $lines = array_filter($lines, fn (string $line): bool => preg_match('/^\s*udp\/ip/i', $line) !== 1);

        return mb_substr((string) preg_replace('/\b\d{1,3}(?:\.\d{1,3}){3}:\d+\b|\[[0-9a-f:]{4,}\]:\d+/i', '***', implode("\n", $lines)), 0, 6000);
    }
}
