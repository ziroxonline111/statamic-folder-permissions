<?php

namespace KareliaLabs\FolderPermissions\Overrides;

use KareliaLabs\FolderPermissions\FolderAccess;
use Statamic\Facades\User;

/**
 * Statamic's Move dialog lists every folder in the container. A restricted
 * user only gets the folders they may put files in, so hidden folders are
 * not even named.
 */
trait FiltersFolderOptions
{
    protected function fieldItems()
    {
        $items = parent::fieldItems();
        $container = $this->context['container'] ?? null;
        $access = FolderAccess::for(User::current());

        if (! $container || ! $access->restricts($container) || ! isset($items['folder']['options'])) {
            return $items;
        }

        $items['folder']['options'] = collect($items['folder']['options'])
            ->filter(fn ($label, $path) => $access->canChange($container, (string) $path))
            ->all();

        return $items;
    }
}
