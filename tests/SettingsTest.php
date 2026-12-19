<?php

namespace KareliaLabs\FolderPermissions\Tests;

use KareliaLabs\FolderPermissions\Settings;
use PHPUnit\Framework\Attributes\Test;

class SettingsTest extends TestCase
{
    #[Test]
    public function each_rule_is_a_card_with_two_rows()
    {
        $grid = Settings::blueprint()['tabs']['main']['sections'][0]['fields'][0]['field'];

        // A grid table loads each row twice, and the pickers in saved rules lose their options.
        $this->assertSame('stacked', $grid['mode']);

        // Who on the first row, then where and how. Cards only size fields at widths like these.
        $this->assertSame(['roles', 'groups', 'container', 'folder', 'access'], array_column($grid['fields'], 'handle'));
        $this->assertSame([50, 50, 33, 33, 33], array_map(fn ($field) => $field['field']['width'], $grid['fields']));
    }
}
