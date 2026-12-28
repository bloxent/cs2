<?php

declare(strict_types=1);

namespace Cs2;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Services\Extensions\ExtensionSettings;
use Throwable;

/** Releases on GitHub. Asked by the panel, never by the browser, and only after somebody pressed something. */
final class Release
{
    public const string METAMOD = 'alliedmodders/metamod-source';

    public const string SHARP = 'roflmuffin/CounterStrikeSharp';

    public static function allowed(): bool
    {
        return (bool) (new ExtensionSettings('cs2')->get('online') ?? true);
    }

    /** "https://github.com/owner/repo", also with /releases/tag/... behind it. @return array{string, ?string}|null */
    public static function address(string $typed): ?array
    {
        return preg_match('~^https://github\.com/([\w-]{1,60}/[\w.-]{1,100}?)(?:\.git)?(?:/releases(?:/latest|/tag/([\w.+-]{1,100}))?)?/?$~D', trim($typed), $part) === 1 && ! str_contains($part[1], '..') ? [$part[1], $part[2] ?? null] : null;
    }

    /**
     * Its newest release, or the one with this tag. Metamod only has releases marked as early, so the list is read and not "latest".
     *
     * @return array{repo: string, tag: string, assets: list<array{name: string, size: int, sum: ?string, url: string}>}
     */
    public static function find(string $repo, ?string $tag = null): array
    {
        throw_unless(self::allowed(), new Refused('online_off', 403));
        $key = 'cs2:release:'.hash('sha256', "$repo $tag");
        $known = Cache::get($key);
        if (is_array($known)) {
            return $known;
        }
        $url = "https://api.github.com/repos/$repo/releases".($tag === null ? '?per_page=10' : '/tags/'.rawurlencode($tag));
        try {
            $answer = Outside::to($url, 15)->acceptJson()->get($url);
        } catch (Throwable) {
            throw new Refused('unreachable', 502);
        }
        throw_if(in_array($answer->status(), [403, 429], true), new Refused('github_busy', 503));
        throw_if($answer->status() === 404, new Refused('no_release', 404));
        throw_unless($answer->successful(), new Refused('unreachable', 502));
        foreach ($tag === null ? (array) $answer->json() : [$answer->json()] as $one) {
            $found = is_array($one) && ! ($one['draft'] ?? false) ? self::assets($repo, $one) : null;
            if ($found !== null) {
                Cache::put($key, $found, 900);

                return $found;
            }
        }
        throw new Refused('no_release', 404);
    }

    /** @param array<string, mixed> $one @return array<string, mixed>|null */
    private static function assets(string $repo, array $one): ?array
    {
        $tag = $one['tag_name'] ?? null;
        $assets = [];
        foreach (is_array($one['assets'] ?? null) ? $one['assets'] : [] as $asset) {
            [$name, $url, $size] = [$asset['name'] ?? null, $asset['browser_download_url'] ?? null, $asset['size'] ?? null];
            if (is_string($name) && is_string($url) && is_int($size) && preg_match('/^[\w.+() -]{1,150}\.(?:zip|tar\.gz)$/iD', $name) === 1 && preg_match('/windows|[-_.]win(?:64)?[-_.]/i', $name) !== 1 && str_starts_with(strtolower($url), strtolower("https://github.com/$repo/releases/download/"))) {
                $assets[] = ['name' => $name, 'size' => $size, 'sum' => preg_match('/^sha256:([0-9a-f]{64})$/D', (string) ($asset['digest'] ?? ''), $part) === 1 ? $part[1] : null, 'url' => $url];
            }
        }

        return is_string($tag) && preg_match('/^[\w.+-]{1,100}$/D', $tag) === 1 && $assets !== [] ? ['repo' => $repo, 'tag' => $tag, 'assets' => $assets] : null;
    }

    /** The file of a release that belongs on a server under Linux. @return array<string, mixed> what a job fetches */
    public static function source(string $what, bool $runtime): array
    {
        $release = self::find($what === 'metamod' ? self::METAMOD : self::SHARP);
        $want = $what === 'metamod' ? '/^mmsource-2\..*-linux\.tar\.gz$/D' : ($runtime ? '/^counterstrikesharp-with-runtime-linux-.*\.zip$/D' : '/^counterstrikesharp-linux-.*\.zip$/D');
        $asset = array_find($release['assets'], fn (array $one): bool => preg_match($want, $one['name']) === 1) ?? throw new Refused('no_release', 404);

        return $asset + ['repo' => $release['repo'], 'tag' => $release['tag']];
    }
}
