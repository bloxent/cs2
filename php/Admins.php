<?php

declare(strict_types=1);

namespace Cs2;

use stdClass;

/** admins.json and admin_groups.json of CounterStrikeSharp. What stands there and has no field on the page is kept. */
final class Admins
{
    public const string FLAG = '/^@[\w.-]{1,60}\/[\w.*-]{1,60}$/D';

    public const string GROUP = '/^#[\w.-]{1,60}\/[\w.-]{1,60}$/D';

    /** Null: this is no list. Remarks are read over, as CounterStrikeSharp itself does. */
    public static function read(?string $text): ?stdClass
    {
        if ($text === null || trim($text) === '') {
            return new stdClass;
        }
        $found = json_decode($text, false, 32) ?? json_decode(self::bare($text), false, 32);

        return $found instanceof stdClass && array_all((array) $found, fn (mixed $one): bool => $one instanceof stdClass) ? $found : null;
    }

    /** Without remarks and commas too many. */
    private static function bare(string $text): string
    {
        $text = (string) preg_replace_callback('~"(?:[^"\\\\]|\\\\.)*"|//[^\n]*|/\*.*?\*/~s', fn (array $part): string => $part[0][0] === '"' ? $part[0] : ' ', preg_replace('/^\x{FEFF}/u', '', $text) ?? $text);

        return (string) preg_replace_callback('~"(?:[^"\\\\]|\\\\.)*"|,(?=\s*[}\]])~s', fn (array $part): string => $part[0][0] === '"' ? $part[0] : '', $text);
    }

    public static function remarks(?string $text): bool
    {
        return $text !== null && trim($text) !== '' && json_decode($text) === null && self::read($text) !== null;
    }

    /** @return list<array<string, mixed>> */
    public static function people(stdClass $all): array
    {
        $words = fn (mixed $list): array => array_values(array_filter(is_array($list) ? $list : [], is_string(...)));

        return array_map(fn (string|int $name, stdClass $one): array => ['was' => (string) $name, 'name' => (string) $name, 'identity' => is_string($one->identity ?? null) ? $one->identity : '', 'steam' => Status::steam(is_string($one->identity ?? null) ? $one->identity : null),
            'flags' => $words($one->flags ?? []), 'groups' => $words($one->groups ?? []), 'immunity' => is_int($one->immunity ?? null) ? $one->immunity : null, 'more' => isset($one->command_overrides)], array_keys((array) $all), array_values((array) $all));
    }

    /**
     * @param  list<array<string, mixed>>  $sent
     * @param  bool  $people  false: groups, which have neither an account nor groups of their own
     */
    public static function write(stdClass $before, array $sent, bool $people): stdClass
    {
        $all = new stdClass;
        foreach ($sent as $one) {
            $name = trim((string) $one['name']);
            throw_if($name === '' || mb_strlen($name) > 64 || preg_match('/[\x00-\x1f\x7f]/', $name) === 1 || (! $people && preg_match(self::GROUP, $name) !== 1), new Refused('admin_name', 422, ['name' => $name]));
            throw_if(isset($all->{$name}), new Refused('admin_twice', 422, ['name' => $name]));
            $was = (string) ($one['was'] ?? '');
            $entry = $was !== '' && isset($before->{$was}) ? clone $before->{$was} : new stdClass;
            if ($people) {
                $identity = trim((string) $one['identity']);
                // What somebody wrote there in another way stays as long as nobody changes it.
                $known = $identity !== '' && $identity === ($entry->identity ?? null);
                $entry->identity = $known ? $identity : Status::steam($identity) ?? throw new Refused('steam', 422, ['name' => $name]);
                $entry->groups = self::words($one['groups'] ?? [], self::GROUP, $entry->groups ?? []);
            }
            $entry->flags = self::words($one['flags'] ?? [], self::FLAG, $entry->flags ?? []);
            if (($one['immunity'] ?? null) !== null) {
                $entry->immunity = (int) $one['immunity'];
            } else {
                unset($entry->immunity);
            }
            // An empty list that stood there stays, so that saving without a change changes nothing.
            foreach (['groups', 'flags'] as $empty) {
                if (($entry->{$empty} ?? null) === [] && ! ($was !== '' && isset($before->{$was}->{$empty}))) {
                    unset($entry->{$empty});
                }
            }
            $all->{$name} = $entry;
        }

        return $all;
    }

    /** @param mixed $before what already stood there is not judged @return list<string> */
    private static function words(array $sent, string $shape, mixed $before): array
    {
        foreach ($sent as $one) {
            throw_unless(is_string($one) && (preg_match($shape, $one) === 1 || in_array($one, (array) $before, true)), new Refused('flag', 422, ['name' => is_string($one) ? mb_substr($one, 0, 80) : '']));
        }

        return array_values(array_unique($sent));
    }

    public static function text(stdClass $all): string
    {
        return json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }

    /** From seventeen figures or the address of a profile. An address with a name in it is asked of Steam. */
    public static function account(string $typed): string
    {
        $typed = trim($typed);
        if (preg_match('~^https://steamcommunity\.com/profiles/(\d{17})/?$~iD', $typed, $part) === 1) {
            $typed = $part[1];
        }
        if (preg_match('~^https://steamcommunity\.com/id/([\w-]{2,64})/?$~iD', $typed, $part) !== 1) {
            return Status::steam($typed) ?? throw new Refused('steam', 422, ['name' => mb_substr($typed, 0, 80)]);
        }
        throw_unless(Release::allowed(), new Refused('online_off', 403));
        $url = "https://steamcommunity.com/id/$part[1]/?xml=1";
        try {
            $answer = Outside::to($url, 10)->get($url)->throw()->body();
        } catch (\Throwable) {
            throw new Refused('steam_away', 502);
        }

        return preg_match('~<steamID64>(7656119\d{10})</steamID64>~', substr($answer, 0, 20_000), $found) === 1 ? $found[1] : throw new Refused('steam', 422, ['name' => $part[1]]);
    }
}
