<?php

namespace KareliaLabs\FolderPermissions\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use KareliaLabs\FolderPermissions\FolderAccess;
use Statamic\Assets\AssetUploader;
use Statamic\Contracts\Assets\AssetFolder;
use Statamic\Facades\Asset;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\User;
use Statamic\Http\Controllers\CP\Assets\ActionController;
use Statamic\Http\Controllers\CP\Assets\AssetsController;
use Statamic\Http\Controllers\CP\Assets\BrowserController;
use Statamic\Http\Controllers\CP\Assets\FolderActionController;
use Statamic\Http\Controllers\CP\Assets\FoldersController;

/**
 * The parts of the asset screens that permission checks cannot see on their
 * own: which folder an upload, a new folder or a move goes to, and the folder
 * lists in the asset browser and in asset fields.
 *
 * Only users who are restricted by a folder rule are affected. Everyone else
 * passes straight through.
 */
class EnforceFolderAccess
{
    private ?FolderAccess $access = null;

    public function handle(Request $request, Closure $next)
    {
        $route = $request->route();

        if (! $route || ! is_object($route) || ! User::current()) {
            return $next($request);
        }

        $access = $this->access = FolderAccess::for(User::current());

        if ($access->exempt()) {
            return $next($request);
        }

        $action = ltrim((string) $route->getControllerClass(), '\\').'@'.$route->getActionMethod();

        return match ($action) {
            BrowserController::class.'@folder' => $this->folder($request, $next, $access),
            BrowserController::class.'@search' => $this->search($request, $next, $access),
            BrowserController::class.'@show' => $this->showFolder($request, $next, $access),
            BrowserController::class.'@edit' => $this->showAsset($request, $next, $access),
            AssetsController::class.'@store' => $this->upload($request, $next, $access),
            AssetsController::class.'@crop' => $this->crop($request, $next, $access),
            FoldersController::class.'@store' => $this->createFolder($request, $next, $access),
            ActionController::class.'@run' => $this->assetAction($request, $next, $access),
            FolderActionController::class.'@run' => $this->folderAction($request, $next, $access),
            default => $next($request),
        };
    }

    /**
     * The asset browser: one folder's files and subfolders.
     */
    private function folder(Request $request, Closure $next, FolderAccess $access)
    {
        $container = $this->container($request->route('asset_container'));
        $path = $request->route('path');

        if (! $container || ! $access->restricts($container)) {
            return $next($request);
        }

        $this->denyUnsafe($path);
        $this->deny(! $access->canOpen($container, $path), __('You do not have access to this folder.'));

        $response = $next($request);

        if (! $response instanceof JsonResponse || ! $response->isSuccessful()) {
            return $response;
        }

        $data = $response->getData(true);

        $this->deny(
            ! is_array($data['data'] ?? null) || ! is_array($data['meta']['folder']['folders'] ?? null),
            __('Folder Permissions could not check this folder. Update Karelia Folder Permissions to the latest version.')
        );

        $folders = $data['meta']['folder']['folders'];
        $data['meta']['folder']['folders'] = array_values(array_filter(
            $folders,
            fn ($folder) => is_array($folder) && $access->canOpen($container, $folder['path'] ?? null)
        ));

        $assets = $data['data'];
        $data['data'] = array_values(array_filter(
            $assets,
            fn ($asset) => is_array($asset) && $access->canSee($container, $this->folderOf($asset['path'] ?? null))
        ));

        // The listing itself is built by Http\Controllers\BrowserController,
        // which leaves hidden folders out before it splits the pages. This is
        // a second check on what it sends.
        return $response->setData($data);
    }

    /**
     * Searching a container, or listing it without folders.
     */
    private function search(Request $request, Closure $next, FolderAccess $access)
    {
        $container = $this->container($request->route('asset_container'));
        $path = $request->route('path');

        if (! $container || ! $access->restricts($container)) {
            return $next($request);
        }

        $this->denyUnsafe($path);
        $this->deny($path !== null && ! $access->canOpen($container, $path), __('You do not have access to this folder.'));

        $response = $next($request);

        if (! $response instanceof JsonResponse || ! $response->isSuccessful()) {
            return $response;
        }

        $data = $response->getData(true);

        $this->deny(
            ! is_array($data['data'] ?? null),
            __('Folder Permissions could not check this folder. Update Karelia Folder Permissions to the latest version.')
        );

        $data['data'] = array_values(array_filter(
            $data['data'],
            fn ($asset) => is_array($asset) && $access->canSee($container, $this->folderOf($asset['path'] ?? null))
        ));

        return $response->setData($data);
    }

    private function showFolder(Request $request, Closure $next, FolderAccess $access)
    {
        $container = $this->container($request->route('asset_container'));
        $path = $request->route('path');

        if ($container && $access->restricts($container)) {
            $this->denyUnsafe($path);
            $this->deny(! $access->canOpen($container, $path), __('You do not have access to this folder.'));
        }

        return $next($request);
    }

    private function showAsset(Request $request, Closure $next, FolderAccess $access)
    {
        $container = $this->container($request->route('asset_container'));
        $path = $request->route('path');

        if ($container && $access->restricts($container)) {
            $this->denyUnsafe($path);
            $this->deny(! $access->canSee($container, $this->folderOf($path)), __('You do not have access to this folder.'));
        }

        return $next($request);
    }

    /**
     * Uploads go to the folder that is open, or to a subfolder of it when a
     * whole folder is dropped.
     */
    private function upload(Request $request, Closure $next, FolderAccess $access)
    {
        $container = $this->container($request->input('container'));

        if (! $container || ! $access->restricts($container)) {
            return $next($request);
        }

        $folder = $request->input('folder');
        $relative = $request->input('relativePath');

        $this->denyUnsafe($folder);
        $this->denyUnsafe($relative);

        $target = $folder;
        $containerObject = AssetContainer::find($container);

        if ($containerObject
            && User::current()->can('create', [AssetFolder::class, $containerObject])
            && ($relative = AssetUploader::getSafePath((string) $relative))) {
            $this->denyUnsafe($relative);
            $target = rtrim((string) $folder, '/').'/'.$relative;
        }

        $this->deny(
            ! $access->canChange($container, $folder) || ! $access->canChange($container, $target),
            __('You can only look at the files in this folder.')
        );

        return $next($request);
    }

    /**
     * Cropping either replaces the image (checked as an edit) or saves a copy
     * next to it, which takes full access to that folder.
     */
    private function crop(Request $request, Closure $next, FolderAccess $access)
    {
        $asset = Asset::find(base64_decode((string) $request->route('encoded_asset')));

        if ($asset && $access->restricts($asset->containerHandle())) {
            $this->deny(! $access->canChange($asset->containerHandle(), $asset->folder()), __('You can only look at the files in this folder.'));
        }

        return $next($request);
    }

    private function createFolder(Request $request, Closure $next, FolderAccess $access)
    {
        $container = $this->container($request->route('asset_container'));

        if (! $container || ! $access->restricts($container)) {
            return $next($request);
        }

        $parent = $request->input('path');
        $this->denyUnsafe($parent);

        $target = rtrim((string) $parent, '/').'/'.AssetUploader::getSafeFilename((string) $request->input('directory'));

        if (config('statamic.assets.lowercase')) {
            $target = strtolower($target);
        }

        $this->denyUnsafe($target);
        $this->deny(
            ! $access->canChange($container, $parent) || ! $access->canChange($container, $target),
            __('You can only look at the files in this folder.')
        );

        return $next($request);
    }

    private function assetAction(Request $request, Closure $next, FolderAccess $access)
    {
        $action = $request->input('action');
        $context = $this->container($request->input('context.container'));
        $selections = collect((array) $request->input('selections', []))
            ->map(fn ($id) => is_string($id) ? Asset::find($id) : null)
            ->filter();

        if ($action === 'move_asset') {
            $to = $request->input('values.folder');
            $this->denyUnsafe($to);

            foreach ($selections->map->containerHandle()->push($context)->filter()->unique() as $container) {
                $this->deny(! $access->canChange($container, $to), __('You cannot move files to that folder.'));
            }
        }

        if ($action === 'duplicate_asset') {
            foreach ($selections as $asset) {
                $this->deny(! $access->canChange($asset->containerHandle(), $asset->folder()), __('You can only look at the files in this folder.'));
            }
        }

        if ($action === 'replace_asset') {
            // Copying the data saves the new file too, so that takes full access.
            $copies = ! in_array($request->input('values.copy_data', true), [false, 0, '0', 'false', null], true);

            foreach ((array) $request->input('values.new_asset', []) as $new) {
                if (! is_string($new) || $new === '') {
                    continue;
                }

                $this->denyUnsafe(str_contains($new, '::') ? substr($new, strpos($new, '::') + 2) : $new);

                $replacement = Asset::find(str_contains($new, '::') ? $new : "{$context}::{$new}");

                if (! $replacement) {
                    continue;
                }

                $this->deny(! $access->canSee($replacement->containerHandle(), $replacement->folder()), __('You do not have access to this folder.'));
                $this->deny($copies && ! $access->canChange($replacement->containerHandle(), $replacement->folder()), __('You can only look at the files in this folder.'));
            }
        }

        return $next($request);
    }

    private function folderAction(Request $request, Closure $next, FolderAccess $access)
    {
        $action = $request->input('action');

        if (! in_array($action, ['move_asset_folder', 'download_asset_folder'], true)) {
            return $next($request);
        }

        // The folders are looked up in the container named in the request's
        // context, so they are checked there and in the route's.
        $context = $request->input('context.container');
        $this->deny($context !== null && (! is_string($context) || ! AssetContainer::find($context)), __('You do not have access to this folder.'));

        $containers = collect([
            $this->container($request->route('asset_container')),
            $this->container($context),
        ])->filter()->unique();

        if ($action === 'download_asset_folder') {
            // A folder is zipped with everything inside it, so every folder
            // inside must be one whose files the person may see.
            foreach ((array) $request->input('selections', []) as $path) {
                // A folder named like "2024" is sent as a number.
                $path = is_int($path) ? (string) $path : $path;
                $this->deny(! is_string($path), __('This folder name is not allowed.'));
                $this->denyUnsafe($path);

                foreach ($containers as $container) {
                    $this->deny(! $access->canSeeAll($container, $path), __('You do not have access to this folder.'));
                }
            }

            return $next($request);
        }

        $to = $request->input('values.folder');
        $this->denyUnsafe($to);

        foreach ($containers as $container) {
            $this->deny(! $access->canChange($container, $to), __('You cannot move folders to that folder.'));
        }

        return $next($request);
    }

    private function container($container): ?string
    {
        if (is_object($container) && method_exists($container, 'handle')) {
            return $container->handle();
        }

        return is_string($container) && $container !== '' ? $container : null;
    }

    private function folderOf($path): string
    {
        $folder = dirname(str_replace('\\', '/', (string) $path));

        return $folder === '.' ? '' : $folder;
    }

    /**
     * ".", ".." and empty segments ("north//archive") would let a path point
     * somewhere other than it says.
     */
    private function denyUnsafe($path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        $path = is_int($path) ? (string) $path : $path;
        $this->deny(! is_string($path), __('This folder name is not allowed.'));

        $path = trim(str_replace('\\', '/', urldecode($path)), '/');

        if ($path === '') {
            return;
        }

        $segments = explode('/', $path);

        $this->deny(
            in_array('..', $segments, true) || in_array('.', $segments, true) || in_array('', $segments, true),
            __('This folder name is not allowed.')
        );
    }

    /**
     * Refused the way Statamic refuses: a 403 with the message for requests
     * from the Control Panel's scripts, and a redirect with the message as an
     * error for page loads. While the rules cannot be read, the message says
     * so instead.
     */
    private function deny(bool $condition, string $message): void
    {
        if (! $condition) {
            return;
        }

        if ($this->access?->locked()) {
            $message = __('Folder Permissions cannot read its rules, so asset folders are closed for now. Please tell your site administrator.');
        }

        throw new AuthorizationException($message);
    }
}
