<?php

declare(strict_types=1);

namespace Cs2;

/** The order of maps: a group of our own in gamemodes_server.txt, and the mode that uses it. Other groups stay as they are. */
final class Cycle
{
    public const string GROUP = 'mg_panel';

    /** @return array{maps: list<string>, mode: ?string}|null null: the file cannot be read */
    public static function read(?string $text): ?array
    {
        $nodes = Kv::read($text ?? '');
        if ($nodes === null) {
            return null;
        }
        $root = $nodes[0]['key'] ?? 'GameModes_Server.txt';
        $maps = Kv::find($nodes, [$root, 'mapgroups', self::GROUP, 'maps']);

        return ['maps' => array_column($maps['in'] ?? [], 'key'), 'mode' => array_find_key(Maps::MODES, fn (array $one): bool => Kv::find($nodes, self::at($root, $one)) !== null)];
    }

    /** @param array<int, mixed> $mode @return list<string> */
    private static function at(string $root, array $mode): array
    {
        return [$root, 'gameTypes', $mode[2], 'gameModes', $mode[3], 'mapgroupsMP', self::GROUP];
    }

    /** @param list<string> $maps none: our group goes */
    public static function write(?string $text, array $maps, ?string $mode): string
    {
        $text ??= '';
        $root = (Kv::read($text) ?? throw new Refused('cycle_unreadable'))[0]['key'] ?? 'GameModes_Server.txt';
        foreach (Maps::MODES as $one) {
            $text = Kv::drop($text, self::at($root, $one));
        }
        $text = Kv::drop($text, [$root, 'mapgroups', self::GROUP]);
        if ($maps === []) {
            return $text;
        }
        $group = self::GROUP;
        $text = Kv::put($text, [$root, 'mapgroups', $group], ["\"name\"\t\"$group\"", '"maps"', '{', ...array_map(fn (string $map): string => "\t\"$map\"\t\"\"", $maps), '}']);
        $path = array_slice(self::at($root, Maps::MODES[$mode]), 0, -1);
        $here = Kv::find(Kv::read($text) ?? [], $path);
        // What stands there already keeps its lines.
        $kept = $here === null ? [] : array_values(array_filter(array_map(trim(...), explode("\n", substr($text, $here['open'], $here['close'] - $here['open'])))));

        return Kv::put($text, $path, [...$kept, "\"$group\"\t\"\""]);
    }
}
