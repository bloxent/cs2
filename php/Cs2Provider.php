<?php

declare(strict_types=1);

namespace Cs2;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Events\Extensions\ExtensionRemoved;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

final class Cs2Provider extends ExtensionProvider
{
    public function boot(): void
    {
        Named::orStop($this->id(), $this->extensionPath());
        $this->loadExtensionTranslations();
        // The sentences for the activity log of the panel, which only reads its own files.
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        $say = fn (string $key): string => (string) trans("ext-cs2::settings.$key");
        $this->registerPermissions($say('rights'), array_combine(
            $all = ['view', 'maps', 'players', 'settings', 'plugins', 'admins'],
            array_map(fn (string $right): string => $say("right_$right"), $all),
        ));
        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            Setting::make('eggs', 'eggs', [])->list(['max:191'], 100)->label($say('eggs'))->help($say('eggs_help')),
            Setting::make('online', 'online', true, ['boolean'])->field('toggle')->label($say('online'))->help($say('online_help')),
            Setting::make('largest', 'largest', 200, ['integer', 'between:1,1000'])->field('number')->label($say('largest'))->help($say('largest_help')),
            Setting::make('copies', 'copies', 20, ['integer', 'between:3,100'])->field('number')->label($say('copies'))->help($say('copies_help')),
        ]));
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        // The menu of every server asks this: it goes along with the panel's own answer.
        Along::with($this->id(), fn (User $user, Server $server): array => ['fits' => $user->can('ext.cs2.view', $server) && Place::fits($server)]);
        $this->registerSchedule(function (Schedule $schedule): void {
            // Only when there is something: a panel that does not use it runs nothing.
            $schedule->call(Watch::tick(...))->everyMinute()->name('cs2:watch')->withoutOverlapping(5)->when(Watch::waits(...));
        });
        // A server that goes takes what we know about it along.
        Server::deleted(static function (Server $server): void {
            rescue(function () use ($server): void {
                foreach (['jobs', 'changes', 'servers'] as $table) {
                    DB::table("cs2_$table")->where('server_id', $server->id)->delete();
                }
            });
        });
        // The panel deletes our files before it says "removed": what clears up must need none of our classes.
        Event::listen(static function (ExtensionRemoved $event): void {
            if ($event->identifier !== 'cs2') {
                return;
            }
            foreach (['jobs', 'changes', 'servers'] as $table) {
                Schema::dropIfExists("cs2_$table");
            }
            DB::table('migrations')->where('migration', '2026_12_28_100000_create_cs2_tables')->delete();
            File::deleteDirectory(storage_path('app/cs2'));
        });
    }
}
