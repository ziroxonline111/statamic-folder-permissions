<?php

namespace KareliaLabs\FolderPermissions\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use KareliaLabs\FolderPermissions\FolderAccess;
use Statamic\Facades\User;
use Statamic\Hooks\CP\AssetsIndexQuery;
use Statamic\Http\Controllers\CP\Assets\BrowserController as StatamicBrowserController;
use Statamic\Http\Resources\CP\Assets\Folder;
use Statamic\Http\Resources\CP\Assets\FolderAsset;
use Statamic\Statamic;

/**
 * Statamic's asset browser, with one change for users a folder rule
 * restricts: folders they may not open are left out before the listing is
 * split into pages, so every page is full and nothing hides on a later page.
 *
 * Everyone else gets Statamic's own listing, unchanged.
 */
class BrowserController extends StatamicBrowserController
{
    private const FOLDER_SORTS = ['basename', 'title', 'lastModified', 'size', 'count', 'path'];

    public function folder(Request $request, $container, $path = '/')
    {
        $access = FolderAccess::for(User::current());

        if (! $access->restricts($container->handle())) {
            return parent::folder($request, $container, $path);
        }

        $this->authorize('view', $container);

        $folder = $container->assetFolder($path);
        $perPage = (int) (Statamic::cpPerPage($request->perPage) ?? config('statamic.cp.pagination_size'));
        $perPage = max(1, $perPage);
        $page = max(1, (int) Paginator::resolveCurrentPage());

        [$sort, $order] = $this->sorting($request, $container);

        $folders = $folder->assetFolders()
            ->filter(fn ($child) => $access->canOpen($container->handle(), $child->path()))
            ->{$order === 'desc' ? 'sortByDesc' : 'sortBy'}(
                fn ($child) => in_array($sort, self::FOLDER_SORTS, true) ? $child->$sort() : $child->basename()
            )
            ->values();

        $query = (new AssetsIndexQuery($folder->queryAssets(), $container))->query();
        $this->applyQueryScopes($query, $request->all());

        $totalFolders = $folders->count();
        $total = $totalFolders + $query->count();
        $start = ($page - 1) * $perPage;

        $pageFolders = $folders->slice($start, $perPage)->values();
        $room = $perPage - $pageFolders->count();
        $assets = collect();

        if ($room > 0) {
            $assets = $query
                ->orderBy($sort, $order)
                ->offset(max(0, $start - $totalFolders))
                ->limit($room)
                ->get();
        }

        $this->setColumns($container);
        $columns = $this->visibleColumns();

        return [
            'data' => collect($assets)
                ->map(fn ($asset) => (new FolderAsset($asset))
                    ->blueprint($container->blueprint())
                    ->columns($columns)
                    ->resolve()
                )
                ->values()
                ->all(),
            'links' => [
                'asset_action' => cp_route('assets.actions.run'),
                'folder_action' => cp_route('assets.folders.actions.run', $container->id()),
            ],
            'meta' => [
                'current_page' => $page,
                'from' => $total > 0 ? $start + 1 : null,
                'last_page' => $total > 0 ? max((int) ceil($total / $perPage), 1) : null,
                'path' => Paginator::resolveCurrentPath(),
                'per_page' => $perPage,
                'to' => $total > 0 ? min($start + $perPage, $total) : null,
                'total' => $total,
                'columns' => $columns,
                'folder' => array_merge((new Folder($folder))->resolve(), [
                    'folders' => Folder::collection($pageFolders),
                ]),
            ],
        ];
    }

    /**
     * The same sort as Statamic's listing: the column asked for, or the
     * container's own order.
     *
     * @return array{0: string, 1: string}
     */
    private function sorting(Request $request, $container): array
    {
        $sort = is_string($request->sort) && preg_match('/^[\w]+((\->|[.])[\w]+)*$/', $request->sort)
            ? $request->sort
            : null;

        if ($sort) {
            return [$sort, $request->order === 'desc' ? 'desc' : 'asc'];
        }

        return [$container->sortField(), $container->sortDirection() === 'desc' ? 'desc' : 'asc'];
    }
}
