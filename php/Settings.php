<?php

declare(strict_types=1);

namespace Cs2;

/**
 * The settings with words of their own. None has a "usual value" here: each mode of the game brings its own, and what is not in the file is said to
 * be decided by the game. Everything else in the file is left alone.
 */
final class Settings
{
    /** group => [name => [kind, least, most] or [kind, choices]] */
    public const array ALL = [
        'server' => [
            'hostname' => ['text', 0, 100], 'sv_password' => ['secret', 0, 64], 'rcon_password' => ['secret', 0, 64], 'sv_tags' => ['text', 0, 128], 'sv_lan' => ['switch'], 'sv_hibernate_when_empty' => ['switch'], 'sv_cheats' => ['switch'],
        ],
        'match' => [
            'mp_maxrounds' => ['number', 0, 200], 'mp_roundtime' => ['decimal', 0, 60], 'mp_roundtime_defuse' => ['decimal', 0, 60], 'mp_roundtime_hostage' => ['decimal', 0, 60], 'mp_freezetime' => ['number', 0, 600], 'mp_buytime' => ['number', 0, 3600],
            'mp_c4timer' => ['number', 5, 600], 'mp_warmuptime' => ['number', 0, 86400], 'mp_halftime' => ['switch'], 'mp_overtime_enable' => ['switch'], 'mp_match_can_clinch' => ['switch'], 'mp_timelimit' => ['number', 0, 100000], 'mp_match_end_changelevel' => ['switch'],
        ],
        'money' => [
            'mp_startmoney' => ['number', 0, 65535], 'mp_maxmoney' => ['number', 0, 65535], 'mp_afterroundmoney' => ['number', 0, 65535], 'mp_playercashawards' => ['switch'], 'mp_teamcashawards' => ['switch'], 'mp_free_armor' => ['choice', ['0', '1', '2']], 'mp_buy_anywhere' => ['switch'],
        ],
        'teams' => [
            'mp_friendlyfire' => ['switch'], 'mp_autoteambalance' => ['switch'], 'mp_limitteams' => ['number', 0, 64], 'mp_autokick' => ['switch'], 'mp_respawn_on_death_ct' => ['switch'], 'mp_respawn_on_death_t' => ['switch'], 'sv_infinite_ammo' => ['choice', ['0', '1', '2']],
            'sv_gravity' => ['number', 0, 10000],
        ],
        'bots' => ['bot_quota' => ['number', 0, 64], 'bot_quota_mode' => ['choice', ['normal', 'fill', 'match']], 'bot_difficulty' => ['choice', ['0', '1', '2', '3']]],
        'voice' => ['sv_voiceenable' => ['switch'], 'sv_alltalk' => ['switch'], 'sv_full_alltalk' => ['switch'], 'sv_deadtalk' => ['switch']],
        'tv' => ['tv_enable' => ['switch'], 'tv_name' => ['text', 0, 100], 'tv_delay' => ['number', 0, 600], 'tv_password' => ['secret', 0, 64]],
    ];

    /** @return array<string, string> name of the choice => path */
    public static function files(): array
    {
        return ['server' => Place::CSGO.'/cfg/server.cfg'] + array_map(fn (array $mode): string => Place::CSGO."/cfg/gamemode_$mode[4]_server.cfg", Maps::MODES);
    }

    public static function rule(string $key): ?array
    {
        return array_merge(...array_values(self::ALL))[$key] ?? null;
    }

    public static function secret(string $key): bool
    {
        return preg_match('/password|token|secret/i', $key) === 1;
    }

    /** @return list<array<string, mixed>> a password never leaves the server, only whether there is one */
    public static function rows(string $text): array
    {
        $said = Cfg::read($text);
        $rows = [];
        foreach (self::ALL as $group => $settings) {
            foreach ($settings as $key => $rule) {
                $value = isset($said[$key]) ? mb_scrub($said[$key]) : null;
                $hidden = $rule[0] === 'secret';
                $rows[] = ['id' => $key, 'group' => $group, 'kind' => $rule[0], 'value' => $hidden ? null : self::shown($rule[0], $value), 'set' => $hidden ? ($value ?? '') !== '' : $value !== null,
                    'min' => $rule[0] === 'choice' ? null : $rule[1] ?? null, 'max' => $rule[0] === 'choice' ? null : $rule[2] ?? null, 'choices' => $rule[0] === 'choice' ? $rule[1] : []];
            }
        }

        return $rows;
    }

    private static function shown(string $kind, ?string $value): ?string
    {
        return $value !== null && $kind === 'switch' ? (in_array(strtolower($value), ['0', 'false', ''], true) ? '0' : '1') : $value;
    }

    /** The value as it goes into the file; null takes it out. */
    public static function value(string $key, mixed $sent): ?string
    {
        $rule = self::rule($key) ?? throw new Refused('unknown', 422, ['name' => $key]);
        if ($sent === null) {
            // Without its line a password would hold until the next start: it is emptied instead.
            return $rule[0] === 'secret' ? '' : null;
        }
        $value = is_int($sent) || is_float($sent) ? (string) $sent : $sent;
        $good = is_string($value) && match ($rule[0]) {
            // A quote would end the value, and there is no way to write one inside.
            'text', 'secret' => mb_strlen($value) <= $rule[2] && preg_match('/["\\\\\x00-\x1f\x7f\x{2028}\x{2029}]/u', $value) === 0,
            'switch' => in_array($value, ['0', '1'], true),
            'choice' => in_array($value, $rule[1], true),
            'number' => preg_match('/^\d{1,9}$/D', $value) === 1 && $value >= $rule[1] && $value <= $rule[2],
            'decimal' => preg_match('/^\d{1,9}(\.\d{1,4})?$/D', $value) === 1 && $value >= $rule[1] && $value <= $rule[2],
        };
        throw_unless($good, new Refused('value', 422, ['name' => $key]));

        return $value;
    }
}
