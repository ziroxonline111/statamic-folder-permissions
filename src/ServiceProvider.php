<?php

namespace KareliaLabs\FolderPermissions;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use KareliaLabs\FolderPermissions\Http\Controllers\BrowserController;
use KareliaLabs\FolderPermissions\Http\Middleware\EnforceFolderAccess;
use KareliaLabs\FolderPermissions\Overrides\MoveAsset;
use KareliaLabs\FolderPermissions\Overrides\MoveAssetFolder;
use Statamic\Facades\CP\Nav;
use Statamic\Facades\User;
use Statamic\Hooks\CP\AssetsIndexQuery;
use Statamic\Providers\AddonServiceProvider;

class ServiceProvider extends AddonServiceProvider
{
    protected $vite = [
        'input' => [
            'resources/js/addon.js',
            'resources/css/addon.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    protected $routes = [
        'cp' => __DIR__.'/../routes/cp.php',
    ];

    protected $middlewareGroups = [
        'statamic.cp.authenticated' => [
            EnforceFolderAccess::class,
        ],
    ];

    public function bootAddon()
    {
        $this->registerSettingsBlueprint(fn () => Settings::blueprint());

        Gate::before(fn ($user, $ability, $arguments = []) => AccessGate::before($user, $ability, (array) $arguments));

        // Restricted users get an asset browser that leaves hidden folders
        // out before it splits pages. Everyone else gets Statamic's own.
        $this->app->bind(\Statamic\Http\Controllers\CP\Assets\BrowserController::class, BrowserController::class);

        MoveAsset::register();
        MoveAssetFolder::register();
        $this->app->bind(\Statamic\Actions\MoveAsset::class, MoveAsset::class);
        $this->app->bind(\Statamic\Actions\MoveAssetFolder::class, MoveAssetFolder::class);

        AssetsIndexQuery::hook('query', function ($payload, $next) {
            $folders = FolderAccess::for(User::current())->visibleFolders($payload->container->handle());

            if ($folders !== null) {
                $payload->query->whereIn('folder', $folders);
            }

            return $next($payload);
        });

        Nav::extend(function ($nav) {
            $nav->tools(__('Folder Permissions'))
                ->route('karelia-folder-permissions.index')
                ->icon('folder-lock')
                ->can('configure asset containers');
        });

        Event::listen([
            \Statamic\Events\AddonSettingsSaved::class,
            \Statamic\Events\RoleSaved::class,
            \Statamic\Events\RoleDeleted::class,
            \Statamic\Events\UserGroupSaved::class,
            \Statamic\Events\UserGroupDeleted::class,
            \Statamic\Events\UserSaved::class,
            \Statamic\Events\AssetFolderSaved::class,
            \Statamic\Events\AssetFolderDeleted::class,
        ], fn () => Rules::flush());

        // A queue worker runs many jobs in one process, and Statamic's request
        // cache is not emptied between them. Each job reads the rules afresh.
        Event::listen(\Illuminate\Queue\Events\JobProcessing::class, fn () => Rules::flush());
    }
}
