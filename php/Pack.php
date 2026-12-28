<?php

declare(strict_types=1);

namespace Cs2;

use ZipArchive;

/**
 * What is in an archive and what goes where. It is looked through before the node unpacks it into an empty folder of ours; from there only what
 * has a known place is moved. Everything else in it is left out and counted.
 */
final class Pack
{
    private const int FILES = 8000;

    private const int LARGEST = 1_073_741_824;

    /** What belongs to each of the two programs, seen from game/csgo. */
    public const array OWN = [
        'metamod' => ['addons/metamod', 'addons/metamod.vdf', 'addons/metamod_x64.vdf'],
        'sharp' => ['addons/counterstrikesharp', 'addons/metamod/counterstrikesharp.vdf'],
    ];

    /** @return array<string, int> file => size */
    public static function entries(string $path, bool $zip): array
    {
        $all = $zip ? self::zip($path) : self::tar($path);
        throw_if($all === [], new Refused('archive'));
        throw_if(array_sum($all) > self::LARGEST || array_sum($all) > 300 * max(1_000_000, (int) filesize($path)), new Refused('bomb'));

        return $all;
    }

    /** @return array<string, int> */
    private static function zip(string $path): array
    {
        $zip = new ZipArchive;
        throw_unless($zip->open($path, ZipArchive::RDONLY) === true, new Refused('archive'));
        $all = [];
        try {
            throw_if($zip->numFiles > self::FILES, new Refused('too_many'));
            for ($i = 0; $i < $zip->numFiles; $i++) {
                // The name as it stands there: that is what the node sees too.
                $entry = $zip->statIndex($i, ZipArchive::FL_ENC_RAW);
                throw_if($entry === false || $entry['encryption_method'] !== ZipArchive::EM_NONE, new Refused('archive'));
                $zip->getExternalAttributesIndex($i, $system, $attributes);
                // The node also reads the mode of a file in an archive that says it was made on a Mac.
                throw_if(in_array($system, [ZipArchive::OPSYS_UNIX, ZipArchive::OPSYS_OS_X], true) && in_array(($attributes >> 16) & 0170000, [0120000, 0060000, 0020000, 0010000], true), new Refused('unsafe'));
                self::add($all, (string) $entry['name'], (int) $entry['size']);
            }
        } finally {
            $zip->close();
        }

        return $all;
    }

    /** @return array<string, int> */
    private static function tar(string $path): array
    {
        $file = @gzopen($path, 'rb');
        throw_if($file === false, new Refused('archive'));
        $all = [];
        $long = null;
        $read = 0;
        try {
            while (strlen($head = (string) gzread($file, 512)) === 512 && trim($head, "\0") !== '') {
                $sum = array_sum(array_map(ord(...), str_split(substr_replace($head, '        ', 148, 8))));
                throw_unless(octdec(trim(substr($head, 148, 8), "\0 ")) === $sum, new Refused('archive'));
                $size = (int) octdec(trim(substr($head, 124, 12), "\0 "));
                $read += $size + 512;
                throw_if($read > self::LARGEST || count($all) > self::FILES, new Refused('too_many'));
                $kind = $head[156];
                $padded = intdiv($size + 511, 512) * 512;
                // A long name comes as an entry of its own before the file it belongs to.
                if ($kind === 'L' && $size < 4096) {
                    $long = rtrim((string) gzread($file, $padded), "\0");

                    continue;
                }
                // Links and devices are none of what these archives hold.
                throw_unless(in_array($kind, ['0', "\0", '5'], true), new Refused('unsafe'));
                $prefix = str_starts_with(substr($head, 257, 6), 'ustar') && substr($head, 257, 8) !== "ustar  \0" ? rtrim(substr($head, 345, 155), "\0") : '';
                $name = $long ?? ($prefix === '' ? '' : "$prefix/").rtrim(substr($head, 0, 100), "\0");
                $long = null;
                self::add($all, $kind === '5' ? rtrim($name, '/').'/' : $name, $size);
                for ($left = $padded; $left > 0; $left -= $got) {
                    $got = strlen((string) gzread($file, min($left, 262_144)));
                    throw_if($got === 0, new Refused('archive'));
                }
            }
        } finally {
            gzclose($file);
        }

        return $all;
    }

    /** @param array<string, int> $all */
    private static function add(array &$all, string $name, int $size): void
    {
        $name = str_starts_with($name, './') ? substr($name, 2) : $name;
        if ($name === '') {
            return;
        }
        $bare = rtrim($name, '/');
        throw_if($bare === '' || strlen($name) > 400 || preg_match('//u', $name) !== 1 || preg_match('/[\x00-\x1f\x7f\\\\:]/', $name) === 1 || array_intersect(explode('/', $bare), ['', '.', '..']) !== [], new Refused('unsafe'));
        if (! str_ends_with($name, '/')) {
            // The same name twice is how one file hides behind another.
            throw_if(isset($all[$name]), new Refused('unsafe'));
            $all[$name] = $size;
        }
    }

    /** @param array<string, int> $entries @param array<string, string> $put from the archive => to, seen from game/csgo */
    private static function plan(array $entries, array $put, array $missing = [], array $names = []): array
    {
        $used = array_filter(array_keys($entries), fn (string $file): bool => array_any(array_keys($put + $missing), fn (string|int $one): bool => $one === '' || str_starts_with("$file/", "$one/")));

        // "missing" is only put where nothing is yet: settings a person may have changed.
        return ['put' => $put, 'missing' => $missing, 'names' => $names, 'count' => count($entries), 'size' => array_sum($entries), 'left' => count($entries) - count($used)];
    }

    /** @param array<string, int> $entries */
    private static function folder(array $entries, string $folder): bool
    {
        return array_any(array_keys($entries), fn (string|int $file): bool => str_starts_with((string) $file, "$folder/"));
    }

    /** @param array<string, int> $entries @return array<string, mixed> */
    public static function metamod(array $entries): array
    {
        throw_unless(self::folder($entries, 'addons/metamod/bin/linuxsteamrt64') && isset($entries['addons/metamod.vdf']), new Refused('layout'));
        $put = array_filter(['addons/metamod/bin', 'addons/metamod.vdf', 'addons/metamod_x64.vdf'], fn (string $one): bool => isset($entries[$one]) || self::folder($entries, $one));
        $missing = array_filter(['addons/metamod/metaplugins.ini'], fn (string $one): bool => isset($entries[$one]));

        return self::plan($entries, array_combine($put, $put), array_combine($missing, $missing));
    }

    /** Plugins, their settings and the list of admins are never touched. @param array<string, int> $entries @return array<string, mixed> */
    public static function sharp(array $entries): array
    {
        $at = 'addons/counterstrikesharp';
        throw_unless(self::folder($entries, "$at/api") && self::folder($entries, "$at/bin"), new Refused('layout'));
        $put = array_filter(["$at/api", "$at/bin", "$at/dotnet", "$at/lang", "$at/gamedata/gamedata.json", 'addons/metamod/counterstrikesharp.vdf'], fn (string $one): bool => isset($entries[$one]) || self::folder($entries, $one));
        foreach (array_keys($entries) as $file) {
            preg_match("~^$at/configs/\w+\.example\.json$~D", (string) $file) === 1 && $put[] = $file;
        }
        $missing = array_filter(["$at/plugins/README.txt", "$at/configs/plugins/README.txt"], fn (string $one): bool => isset($entries[$one]));

        return self::plan($entries, array_combine($put, $put), array_combine($missing, $missing));
    }

    /**
     * Makers pack their plugins in different ways: with the whole way from "addons" on, from "plugins" on, as a folder, or only the files.
     *
     * @param  array<string, int>  $entries
     * @return array<string, mixed>
     */
    public static function plugins(array $entries): array
    {
        $to = 'addons/counterstrikesharp';
        $files = array_map(strval(...), array_keys($entries));
        $put = $missing = $names = [];
        $good = function (string $name): string {
            throw_unless(preg_match('/^[\w][\w .-]{0,63}$/D', $name) === 1 && ! in_array(strtolower($name), ['disabled', 'plugins'], true), new Refused('layout'));

            return $name;
        };
        // Where the known folders begin.
        $base = null;
        foreach ($files as $file) {
            if (preg_match('~^((?:.*/)?)plugins/([^/]+)/\2\.dll$~iD', $file, $part) === 1 && ($base === null || strlen($part[1]) < strlen($base))) {
                $base = $part[1];
            }
        }
        if ($base !== null) {
            foreach ($files as $file) {
                if (! str_starts_with($file, $base)) {
                    continue;
                }
                $rest = substr($file, strlen($base));
                if (preg_match('~^plugins/([^/]+)/\1\.dll$~iD', $rest, $part) === 1) {
                    $names[] = $good($part[1]);
                    $put["{$base}plugins/$part[1]"] = "$to/plugins/$part[1]";
                } elseif (preg_match('~^shared/([^/]+)/.~', $rest, $part) === 1) {
                    $put["{$base}shared/$part[1]"] = "$to/shared/".$good($part[1]);
                } elseif (preg_match('~^configs/plugins/([^/]+)/.~', $rest) === 1) {
                    $missing[$file] = "$to/$rest";
                } elseif (preg_match('~^gamedata/[\w.-]+\.json$~D', $rest) === 1 && strtolower($rest) !== 'gamedata/gamedata.json') {
                    $put[$file] = "$to/$rest";
                }
            }

            return self::plan($entries, $put, $missing, array_values(array_unique($names)));
        }
        $deep = null;
        foreach ($files as $file) {
            if (preg_match('~^((?:.*/)?)([^/]+)/\2\.dll$~iD', $file, $part) === 1) {
                $level = substr_count($part[1], '/');
                if ($deep === null || $level < $deep) {
                    [$deep, $put, $names] = [$level, [], []];
                }
                if ($level === $deep) {
                    $names[] = $good($part[2]);
                    $put["$part[1]$part[2]"] = "$to/plugins/$part[2]";
                }
            }
        }
        if ($put !== []) {
            return self::plan($entries, $put, [], $names);
        }
        $dlls = array_values(array_filter($files, fn (string $file): bool => preg_match('~^[^/]+\.dll$~iD', $file) === 1));
        $own = array_values(array_filter($dlls, fn (string $file): bool => isset($entries[substr($file, 0, -4).'.deps.json'])));
        $one = count($own) === 1 ? $own[0] : (count($dlls) === 1 ? $dlls[0] : throw new Refused('layout'));
        $name = $good(substr($one, 0, -4));

        return self::plan($entries, ['' => "$to/plugins/$name"], [], [$name]);
    }

    /**
     * First what is there goes aside, then the new takes its place.
     *
     * @param  array<string, mixed>  $plan
     * @return list<list<array{from: string, to: string}>>
     */
    public static function moves(ServerFiles $files, array $plan, string $folder): array
    {
        $at = Place::CSGO.'/';
        $put = $plan['put'];
        // A plugin that is switched off stays so: the new one goes to the same place.
        foreach ($plan['names'] as $name) {
            $put = $files->has(Place::PLUGINS."/disabled/$name") && ! $files->has(Place::PLUGINS."/$name")
                ? array_map(fn (string $to): string => $to === "addons/counterstrikesharp/plugins/$name" ? "addons/counterstrikesharp/plugins/disabled/$name" : $to, $put) : $put;
        }
        $put += array_filter($plan['missing'], fn (string $to): bool => ! $files->has($at.$to));

        return [self::aside($files, array_values($put), $folder), array_map(fn (string|int $from, string $to): array => ['from' => rtrim("$folder/new/$from", '/'), 'to' => $at.$to], array_keys($put), array_values($put))];
    }

    /** @param list<string> $paths seen from game/csgo @return list<array{from: string, to: string}> */
    public static function aside(ServerFiles $files, array $paths, string $folder): array
    {
        $at = Place::CSGO.'/';
        // Of two that lie in each other only the outer one moves.
        $outer = array_filter($paths, fn (string $path): bool => ! array_any($paths, fn (string $other): bool => $other !== $path && str_starts_with($path, "$other/")));

        return array_values(array_map(fn (string $path): array => ['from' => $at.$path, 'to' => "$folder/old/$path"], array_filter($outer, fn (string $path): bool => $files->has($at.$path))));
    }
}
