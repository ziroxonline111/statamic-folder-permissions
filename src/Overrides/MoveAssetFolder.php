<?php

namespace KareliaLabs\FolderPermissions\Overrides;

use Statamic\Actions\MoveAssetFolder as StatamicMoveAssetFolder;

class MoveAssetFolder extends StatamicMoveAssetFolder
{
    use FiltersFolderOptions;

    public static function handle()
    {
        return 'move_asset_folder';
    }
}
