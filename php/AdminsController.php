<?php

declare(strict_types=1);

namespace Cs2;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Pterodactyl\Models\Server;

final class AdminsController extends Controller
{
    use Guards;

    public function index(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'admins', ...self::READ);
        [$people, $groups] = [$place->files->text(Place::ADMINS), $place->files->text(Place::GROUPS)];
        [$list, $all] = [Admins::read($people), Admins::read($groups)];

        return new JsonResponse(['state' => (new Console($server))->state(), 'sharp' => $place->sharp(), 'people' => $list === null ? null : Admins::people($list), 'groups' => $all === null ? null : Admins::people($all),
            'remarks' => Admins::remarks($people) || Admins::remarks($groups), 'sum' => self::sum($people, $groups)]);
    }

    private static function sum(?string $people, ?string $groups): string
    {
        return hash('sha256', hash('sha256', (string) $people).hash('sha256', (string) $groups));
    }

    /** An address with a name in it becomes the account behind it. */
    public function account(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'admins');

        return new JsonResponse(['steam' => Admins::account((string) $request->validate(['typed' => ['required', 'string', 'max:200']])['typed'])]);
    }

    public function save(Request $request, Server $server): JsonResponse
    {
        $place = $this->may($request, $server, 'admins', ...self::WRITE);
        $rules = ['sum' => ['required', 'string']];
        foreach (['people', 'groups'] as $list) {
            $rules += [$list => ['present', 'array', 'list', 'max:500'], "$list.*" => ['array'], "$list.*.was" => ['nullable', 'string', 'max:200'], "$list.*.name" => ['required', 'string', 'max:200'], "$list.*.flags" => ['present', 'array', 'list', 'max:100'], "$list.*.immunity" => ['nullable', 'integer', 'between:0,1000000']];
        }
        $sent = $request->validate($rules + ['people.*.identity' => ['required', 'string', 'max:60'], 'people.*.groups' => ['present', 'array', 'list', 'max:50']]);
        $this->alone($server, function () use ($request, $place, $sent): void {
            throw_unless($place->sharp(), new Refused('sharp_first'));
            [$people, $groups] = [$place->files->text(Place::ADMINS), $place->files->text(Place::GROUPS)];
            throw_unless(hash_equals(self::sum($people, $groups), $sent['sum']), new Refused('changed'));
            $texts = [];
            foreach ([[Place::ADMINS, $people, $sent['people'], true], [Place::GROUPS, $groups, $sent['groups'], false]] as [$path, $text, $list, $is]) {
                $before = Admins::read($text) ?? throw new Refused('admins_unreadable');
                $now = Admins::write($before, $list, $is);
                // A file nobody changed keeps its remarks, and one that is not there is not made for nothing.
                if (json_encode($before) !== json_encode($now)) {
                    $texts[$path] = Admins::text($now);
                }
            }
            $texts === [] || Changes::write($place, $request->user(), 'admins', 'admins', $texts, ['count' => count($sent['people'])]);
        });
        $this->log($server, 'admins', ['count' => count($sent['people'])]);
        // The file is written: a node that breaks off now does not undo that.
        $told = $request->user()->can('control.console', $server) && rescue(function () use ($server): bool {
            $console = new Console($server);
            if ($console->state() !== 'running') {
                return false;
            }
            $console->say('css_admins_reload');
            $console->say('css_groups_reload');

            return true;
        }, false, false);

        return new JsonResponse(['told' => $told]);
    }
}
