<?php

namespace KareliaLabs\FolderPermissions\Overrides;

use Statamic\Actions\MoveAsset as StatamicMoveAsset;

class MoveAsset extends StatamicMoveAsset
{
    use FiltersFolderOptions;

    public static function handle()
    {
        return 'move_asset';
    }
}
