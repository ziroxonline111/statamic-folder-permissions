<?php

namespace KareliaLabs\FolderPermissions\Tests;

/**
 * A folder policy like one a site might add: anyone may view any folder.
 * Statamic 6 lets nobody download a whole folder with its own policy.
 */
class OpenFolderPolicy
{
    public function view($user, $folder): bool
    {
        return true;
    }

    public function move($user, $folder): bool
    {
        return true;
    }

    public function rename($user, $folder): bool
    {
        return true;
    }

    public function delete($user, $folder): bool
    {
        return true;
    }
}
