<?php

namespace KareliaLabs\FolderPermissions;

use Statamic\Contracts\Assets\Asset;
use Statamic\Contracts\Assets\AssetFolder;
use Statamic\Facades\AssetContainer;

/**
 * Runs before every permission check in Laravel and Statamic. It only ever
 * says no: when a restricted user asks for a file or folder their rules do not
 * allow. In every other case Statamic's own permissions decide.
 *
 * This works for every asset class and every asset policy, including ones
 * that other addons or the Eloquent driver put in place.
 */
class AccessGate
{
    public static function before($user, $ability, array $arguments): ?bool
    {
        $item = $arguments[0] ?? null;

        if (! is_object($item) || ! ($item instanceof Asset || $item instanceof AssetFolder)) {
            return null;
        }

        $access = FolderAccess::for($user);

        if ($access->exempt()) {
            return null;
        }

        if ($item instanceof Asset) {
            $allowed = $ability === 'view'
                ? $access->canSee($item->containerHandle(), $item->folder())
                : $access->canChange($item->containerHandle(), $item->folder());

            return $allowed ? null : false;
        }

        if (in_array($ability, ['move', 'rename', 'delete'], true)) {
            return static::folderIsChangeable($access, $item) ? null : false;
        }

        return null;
    }

    /**
     * A folder can only be moved, renamed or deleted when the user may change
     * the folder, the folder it is in, and every folder inside it.
     */
    private static function folderIsChangeable(FolderAccess $access, AssetFolder $folder): bool
    {
        $container = $folder->container()->handle();

        if (! $access->canChangeFolder($container, $folder->path())) {
            return false;
        }

        if (! $access->restricts($container)) {
            return true;
        }

        $inside = AssetContainer::find($container)?->folders($folder->path(), true) ?? [];

        foreach ($inside as $path) {
            if (! $access->canChange($container, $path)) {
                return false;
            }
        }

        return true;
    }
}
