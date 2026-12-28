<?php

declare(strict_types=1);

namespace Cs2;

/** The plugins of CounterStrikeSharp: one folder for each, and those that are switched off in the folder "disabled", where it does not look. */
final class Plugins
{
    public const string NAME = '/^[\w][\w .-]{0,63}$/D';

    /** @return list<array{name: string, on: bool, whole: bool, from: ?array<string, string>}> */
    public static function all(Place $place): array
    {
        $from = Keep::of($place->server)->data['from'] ?? [];
        $all = [];
        foreach (['disabled' => false, '' => true] as $folder => $on) {
            foreach ($place->files->in(rtrim(Place::PLUGINS."/$folder", '/')) as $one) {
                if ($one['folder'] && preg_match(self::NAME, $one['name']) === 1 && strtolower($one['name']) !== 'disabled') {
                    // Without a file of the same name it is not loaded.
                    $files = array_map(strtolower(...), array_map(strval(...), array_keys($place->files->in(self::path($one['name'], $on)))));
                    $all[] = ['name' => $one['name'], 'on' => $on, 'whole' => in_array(strtolower($one['name']).'.dll', $files, true), 'from' => $from[$one['name']] ?? null];
                }
            }
        }
        usort($all, fn (array $one, array $two): int => strnatcasecmp($one['name'], $two['name']));

        return $all;
    }

    public static function path(string $name, bool $on): string
    {
        return Place::PLUGINS.($on ? '' : '/disabled')."/$name";
    }

    /** Where it lies now; null: there is none of that name. */
    public static function on(Place $place, string $name): ?bool
    {
        throw_unless(preg_match(self::NAME, $name) === 1 && strtolower($name) !== 'disabled', new Refused('value', 422));

        return $place->files->has(self::path($name, true)) ? true : ($place->files->has(self::path($name, false)) ? false : null);
    }
}
