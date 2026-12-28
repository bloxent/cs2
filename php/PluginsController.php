<?php

declare(strict_types=1);

namespace Cs2;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Enum\JwtScope;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettings;
use Pterodactyl\Services\Nodes\NodeJwt;

final class PluginsController extends Controller
{
    use Guards;

    private const array FETCH = [...self::WRITE, 'file.delete', 'file.archive'];

    private const array POWER = ['control.stop', 'control.start'];

    private const string FILE = '/^[^\/\\\\\x00-\x1f]{1,180}\.zip$/iD';

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'plugins', ...self::READ);
        $from = Keep::of($server)->data['from'] ?? [];
        $arrivals = array_values(array_map(fn (array $one): array => ['name' => $one['name'], 'size' => $one['size'], 'changed' => $one['changed']], array_filter($place->files->in(ServerFiles::ARRIVALS), fn (array $one): bool => ! $one['folder'] && preg_match(self::FILE, $one['name']) === 1)));

        return new JsonResponse(['state' => (new Console($server))->state(), 'online' => Release::allowed(), 'line' => GameInfo::state($place->files->text(Place::GAMEINFO)), 'metamod' => ['there' => $place->metamod(), 'from' => $from['metamod'] ?? null],
            'sharp' => ['there' => $place->sharp(), 'from' => $from['sharp'] ?? null], 'plugins' => $place->sharp() ? Plugins::all($place) : [], 'arrivals' => $arrivals]);
    }

    /** The newest release of everything whose origin is known. */
    public function news(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'plugins', ...self::READ);
        $from = Keep::of($server)->data['from'] ?? [];
        $ask = ['metamod' => Release::METAMOD, 'sharp' => Release::SHARP] + array_filter(array_map(fn (array $one): ?string => $one['repo'] ?? null, $from));
        $all = [];
        foreach (array_slice($ask, 0, 22, true) as $name => $repo) {
            try {
                $all[$name] = Release::find($repo)['tag'];
            } catch (Refused $problem) {
                // One that is gone does not hide the others; when GitHub itself refuses, nothing more is asked.
                throw_if($problem->getMessage() !== 'no_release', $problem);
            }
        }

        return new JsonResponse(['newest' => (object) $all]);
    }

    /** What the running game says about its plugins. */
    public function ask(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'plugins', ...self::SPEAK);
        $this->speaking($place);
        $console = new Console($server);

        return new JsonResponse(['said' => Status::plain([...$console->tell('meta list'), ...$console->tell('css_plugins list')])]);
    }

    /** Metamod or CounterStrikeSharp, new or over the old. */
    public function program(Request $request, Server $server): JsonResponse
    {
        $sent = $this->power($request, $server, self::FETCH, ['what' => ['required', 'in:metamod,sharp']]);
        $place = Place::of($server);
        throw_if($sent['what'] === 'sharp' && ! $place->metamod(), new Refused('metamod_first'));
        // With its own runtime the first time; later the small archive is enough while that is there.
        $source = Release::source($sent['what'], ! $place->files->has(Place::SHARP.'/dotnet'));

        return $this->fetch($request, $server, 'install', $sent['what'], $source, $sent['what'] === 'metamod' ? 'Metamod' : 'CounterStrikeSharp', $sent['restart']);
    }

    public function drop(Request $request, Server $server): JsonResponse
    {
        $sent = $this->power($request, $server, [...self::WRITE, 'file.delete'], ['what' => ['required', 'in:metamod,sharp']]);
        $place = Place::of($server);
        throw_unless($place->files->has($sent['what'] === 'metamod' ? Place::METAMOD : Place::SHARP), new Refused('gone', 404));

        return new JsonResponse(['job' => Jobs::begin($server, $request->user(), 'remove', ['what' => $sent['what'], 'steps' => ['warn', 'stop', 'place', 'start'], 'rights' => $this->rights([...self::WRITE, 'file.delete'], $sent['restart']), 'restart' => $sent['restart'],
            'about' => ['name' => $sent['what'] === 'metamod' ? 'Metamod' : 'CounterStrikeSharp']])->shown()]);
    }

    public function find(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'plugins', ...self::FETCH);
        [$repo, $tag] = Release::address((string) $request->validate(['address' => ['required', 'string', 'max:300']])['address']) ?? throw new Refused('address', 422);
        $release = Release::find($repo, $tag);
        $zips = array_values(array_filter($release['assets'], fn (array $one): bool => str_ends_with(strtolower($one['name']), '.zip')));
        throw_if($zips === [], new Refused('no_release', 404));

        return new JsonResponse(['repo' => $release['repo'], 'tag' => $release['tag'], 'assets' => array_map(fn (array $one): array => ['name' => $one['name'], 'size' => $one['size'], 'sum' => $one['sum'] !== null], $zips)]);
    }

    public function install(Request $request, Server $server): JsonResponse
    {
        $sent = $this->power($request, $server, self::FETCH, ['address' => ['required_without:file', 'nullable', 'string', 'max:300'], 'asset' => ['required_without:file', 'nullable', 'string', 'max:160'], 'file' => ['nullable', 'string', 'max:200']]);
        $place = Place::of($server);
        throw_unless($place->sharp(), new Refused('sharp_first'));
        if (($sent['file'] ?? null) !== null) {
            throw_unless(preg_match(self::FILE, $sent['file']) === 1 && $place->files->size(ServerFiles::ARRIVALS.'/'.$sent['file']) !== null, new Refused('arrival_gone', 404));

            return $this->fetch($request, $server, 'plugin', 'plugin', ['arrival' => $sent['file'], 'name' => $sent['file'], 'size' => $place->files->size(ServerFiles::ARRIVALS.'/'.$sent['file'])], $sent['file'], $sent['restart'], true);
        }
        [$repo, $tag] = Release::address((string) $sent['address']) ?? throw new Refused('address', 422);
        $release = Release::find($repo, $tag);
        $asset = array_find($release['assets'], fn (array $one): bool => $one['name'] === $sent['asset'] && str_ends_with(strtolower($one['name']), '.zip')) ?? throw new Refused('no_release', 404);

        return $this->fetch($request, $server, 'plugin', 'plugin', $asset + ['repo' => $release['repo'], 'tag' => $release['tag']], basename($repo), $sent['restart'], true);
    }

    /** On or off: the folder moves, nothing in it changes. */
    public function turn(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'plugins', ...self::WRITE);
        $sent = $request->validate(['name' => ['required', 'string', 'max:64'], 'on' => ['required', 'boolean']]);
        $this->move($request, $place, $sent['name'], $sent['on'] ? 'turn_on' : 'turn_off', function (bool $now, string $folder) use ($sent): ?string {
            return $now === $sent['on'] ? null : Plugins::path($sent['name'], $sent['on']);
        });

        return new JsonResponse(['done' => true]);
    }

    public function delete(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'plugins', 'file.delete', ...self::WRITE);
        $name = $request->validate(['name' => ['required', 'string', 'max:64']])['name'];
        $this->move($request, $place, $name, 'delete', fn (bool $now, string $folder): string => "$folder/old/$name");

        return new JsonResponse(['done' => true]);
    }

    /** @param \Closure(bool, string): ?string $to */
    private function move(Request $request, Place $place, string $name, string $kind, \Closure $to): void
    {
        $this->alone($place->server, function () use ($request, $place, $name, $kind, $to): void {
            $now = Plugins::on($place, $name) ?? throw new Refused('gone', 404);
            $folder = Changes::folder();
            $path = $to($now, $folder);
            throw_if($path !== null && $place->files->has($path), new Refused('both'));
            $path !== null && Changes::apply($place, $request->user(), $kind, 'plugins', [[['from' => Plugins::path($name, $now), 'to' => $path]]], [], ['name' => $name], $folder);
        });
        $this->log($place->server, $kind, ['name' => $name]);
    }

    /** Files go from the browser straight to the node, as in the file manager of the panel: with an address that is good for a quarter of an hour. */
    public function upload(Request $request, Server $server, NodeJwt $jwt): JsonResponse
    {
        $place = $this->may($request, $server, 'plugins', ...self::FETCH);
        $place->files->folder(ServerFiles::ARRIVALS);
        $most = min((int) $server->node->upload_size, max(1, (int) (new ExtensionSettings('cs2')->get('largest') ?? 200)));

        return new JsonResponse(['url' => $server->node->getConnectionAddress().'/upload/file?token='.$this->token($request, $server, $jwt), 'folder' => ServerFiles::ARRIVALS, 'most' => $most]);
    }

    private function token(Request $request, Server $server, NodeJwt $jwt): string
    {
        $user = $request->user();

        return $jwt->issue($server->node, JwtScope::FileUpload, identifiedBy: $user->id.$server->uuid, expiresAt: CarbonImmutable::now()->addMinutes(15), user: $user, claims: ['server_uuid' => $server->uuid])->toString();
    }

    public function forget(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'plugins', 'file.delete', ...self::READ);
        $file = (string) $request->validate(['file' => ['required', 'string', 'max:200']])['file'];
        throw_unless(preg_match(self::FILE, $file) === 1 && $place->files->size(ServerFiles::ARRIVALS."/$file") !== null, new Refused('arrival_gone', 404));
        $this->alone($server, fn () => $place->files->remove(ServerFiles::ARRIVALS."/$file"));

        return new JsonResponse(['done' => true]);
    }

    /** What may be sent, after the rights: with "restart" the game is stopped and started, which needs rights of its own. */
    private function power(Request $request, Server $server, array $files, array $rules): array
    {
        $this->may($request, $server, 'plugins', ...$files);
        $sent = $request->validate($rules + ['restart' => ['nullable', 'boolean']]);
        $sent['restart'] = (bool) ($sent['restart'] ?? false);
        foreach ($sent['restart'] ? self::POWER : [] as $right) {
            abort_unless($request->user()->can($right, $server), 403);
        }

        return $sent;
    }

    /** @return list<string> */
    private function rights(array $files, bool $restart): array
    {
        return ['ext.cs2.plugins', ...$files, ...($restart ? self::POWER : [])];
    }

    /** @param array<string, mixed> $source */
    private function fetch(Request $request, Server $server, string $kind, string $what, array $source, string $name, bool $restart, bool $live = false): JsonResponse
    {
        $steps = ['fetch', 'send', 'unpack', 'warn', 'stop', 'place', 'start'];

        return new JsonResponse(['job' => Jobs::begin($server, $request->user(), $kind, ['what' => $what, 'steps' => $steps, 'rights' => $this->rights(self::FETCH, $restart), 'restart' => $restart, 'live' => $live && ! $restart, 'source' => $source, 'about' => ['name' => $name, 'tag' => $source['tag'] ?? '']])->shown()]);
    }
}
