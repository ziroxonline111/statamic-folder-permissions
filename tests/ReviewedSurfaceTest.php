<?php

namespace KareliaLabs\FolderPermissions\Tests;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Action;
use Statamic\Facades\Asset;
use Statamic\Assets\AssetFolder;

/**
 * Folder Permissions has been checked against every Control Panel route for
 * assets and every action Statamic offers on files and folders. When a
 * Statamic release adds one, these tests fail until it has been reviewed and
 * added here with how the rules cover it.
 *
 *   gate       Statamic asks permission for the file or folder, and AccessGate answers
 *   middleware EnforceFolderAccess checks the folder in the request
 *   managers   Only for people who may configure asset containers, who are never restricted
 */
class ReviewedSurfaceTest extends TestCase
{
    private const ROUTES = [
        'AssetContainersController@create' => 'managers',
        'AssetContainersController@destroy' => 'managers',
        'AssetContainersController@edit' => 'managers',
        'AssetContainersController@show' => 'redirects to BrowserController@show',
        'AssetContainersController@store' => 'managers',
        'AssetContainersController@update' => 'managers',
        'AssetContainerBlueprintController@edit' => 'managers',
        'AssetContainerBlueprintController@update' => 'managers',
        'AssetsController@index' => 'redirects to the first container',
        'AssetsController@create' => 'no such method in AssetsController',
        'AssetsController@edit' => 'no such method in AssetsController',
        'AssetsController@show' => 'gate',
        'AssetsController@update' => 'gate',
        'AssetsController@download' => 'gate',
        'AssetsController@store' => 'middleware: upload',
        'AssetsController@crop' => 'middleware: crop, and gate',
        'BrowserController@index' => 'lists containers, no folders',
        'BrowserController@show' => 'middleware: showFolder',
        'BrowserController@edit' => 'middleware: showAsset',
        'BrowserController@folder' => 'middleware: folder, and Http\Controllers\BrowserController',
        'BrowserController@search' => 'middleware: search, and Http\Controllers\BrowserController',
        'ContainerActionController@run' => 'actions on whole containers',
        'ContainerActionController@bulkActions' => 'actions on whole containers',
        'FieldtypeController@index' => 'gate: a chosen file they may not see shows only its path',
        'FoldersController@store' => 'middleware: createFolder',
        'ActionController@run' => 'middleware: assetAction, and gate',
        'ActionController@bulkActions' => 'gate',
        'FolderActionController@run' => 'middleware: folderAction, and gate',
        'PdfController@show' => 'gate',
        'SvgController@show' => 'gate',
        'ThumbnailController@show' => 'gate',
    ];

    private const ASSET_ACTIONS = [
        'copy_asset_url' => 'gate: view',
        'delete' => 'gate: delete',
        'download_asset' => 'gate: view',
        'duplicate_asset' => 'middleware, and gate',
        'move_asset' => 'middleware (where to), and gate (what)',
        'rename_asset' => 'gate: rename',
        'replace_asset' => 'middleware, and gate',
        'reupload_asset' => 'gate',
    ];

    private const FOLDER_ACTIONS = [
        'delete' => 'gate: delete',
        'download_asset_folder' => 'middleware, and gate: view of the folder and every folder inside',
        'move_asset_folder' => 'middleware (where to), and gate (what)',
        'rename_asset_folder' => 'gate: rename',
    ];

    #[Test]
    public function every_asset_route_has_been_reviewed()
    {
        $prefix = 'Statamic\\Http\\Controllers\\CP\\Assets\\';

        $routes = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route) => ltrim($route->getActionName(), '\\'))
            ->filter(fn ($action) => str_starts_with($action, $prefix))
            ->map(fn ($action) => substr($action, strlen($prefix)))
            ->unique()
            ->values();

        $this->assertNotEmpty($routes);
        $this->assertSame([], $routes->diff(array_keys(self::ROUTES))->values()->all(), 'Statamic has asset routes that Folder Permissions has not been reviewed against.');
    }

    #[Test]
    public function every_action_on_files_and_folders_has_been_reviewed()
    {
        $asset = Asset::find('assets::north/a.txt');
        $folder = AssetFolder::find('assets::north');

        $forAssets = $this->actionsFor($asset);
        $forFolders = $this->actionsFor($folder);

        $this->assertContains('move_asset', $forAssets);
        $this->assertContains('move_asset_folder', $forFolders);

        $this->assertSame([], $forAssets->diff(array_keys(self::ASSET_ACTIONS))->values()->all(), 'Statamic has file actions that Folder Permissions has not been reviewed against.');
        $this->assertSame([], $forFolders->diff(array_keys(self::FOLDER_ACTIONS))->values()->all(), 'Statamic has folder actions that Folder Permissions has not been reviewed against.');
    }

    private function actionsFor($item)
    {
        return Action::all()
            ->each->items([$item])
            ->filter(function ($action) use ($item) {
                // Some actions for other kinds of items stumble over a file or folder.
                try {
                    return $action->visibleTo($item);
                } catch (\Throwable) {
                    return false;
                }
            })
            ->map->handle()
            ->values();
    }
}
