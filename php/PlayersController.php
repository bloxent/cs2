<?php

declare(strict_types=1);

namespace Cs2;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class PlayersController extends Controller
{
    use Guards;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', ...self::SPEAK);
        $console = new Console($server);
        $state = $console->state();
        $look = $state === 'running' ? (new Game($place, $console))->look($request->boolean('new')) : null;

        return new JsonResponse(['state' => $state, 'status' => $look['status'] ?? null, 'raw' => $look['raw'] ?? null, 'at' => $look['at'] ?? null]);
    }

    public function say(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', ...self::SPEAK);
        $text = Game::clean($request->validate(['text' => ['required', 'string', 'max:200']])['text']);
        throw_if($text === '', new Refused('value', 422));
        $this->speaking($place)->say($text);
        $this->log($server, 'say', ['text' => $text]);

        return new JsonResponse(['done' => true]);
    }

    public function kick(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'players', ...self::SPEAK);
        $sent = $request->validate(['id' => ['required', 'integer', 'between:0,65534'], 'name' => ['present', 'nullable', 'string', 'max:128'], 'reason' => ['nullable', 'string', 'max:120']]);
        $gone = $this->speaking($place)->kick((int) $sent['id'], (string) $sent['name'], (string) ($sent['reason'] ?? ''));
        $this->log($server, 'kick', ['name' => (string) $sent['name']]);

        return new JsonResponse(['gone' => $gone]);
    }
}
