<?php

namespace KareliaLabs\FolderPermissions\Tests;

use KareliaLabs\FolderPermissions\Settings;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Statamic;

class SettingsTest extends TestCase
{
    #[Test]
    public function the_rules_show_as_a_table_from_statamic_6_39()
    {
        $this->assertSame('table', Settings::gridMode('6.39.0'));
        $this->assertSame('table', Settings::gridMode('v6.45.0'));
        $this->assertSame('table', Settings::gridMode('7.0.0'));
    }

    #[Test]
    public function older_versions_get_one_card_per_rule()
    {
        $this->assertSame('stacked', Settings::gridMode('6.30.0'));
        $this->assertSame('stacked', Settings::gridMode('6.38.2'));
        $this->assertSame('stacked', Settings::gridMode(''));
    }

    #[Test]
    public function the_settings_page_follows_the_installed_version()
    {
        $grid = Settings::blueprint()['tabs']['main']['sections'][0]['fields'][0]['field'];

        $this->assertSame('grid', $grid['type']);
        $this->assertSame(Settings::gridMode(), $grid['mode']);
        $this->assertSame(Settings::gridMode(Statamic::version()), $grid['mode']);
    }
}
