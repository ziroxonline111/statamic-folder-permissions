<?php

namespace KareliaLabs\FolderPermissions\Tests;

use KareliaLabs\FolderPermissions\Settings;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Statamic;

class SettingsTest extends TestCase
{
    #[Test]
    public function the_rules_show_as_a_table_from_statamic_6_45()
    {
        $this->assertSame('table', Settings::gridMode('6.45.0'));
        $this->assertSame('table', Settings::gridMode('v6.45.0'));
        $this->assertSame('table', Settings::gridMode('7.0.0'));
    }

    #[Test]
    public function older_versions_get_one_card_per_rule()
    {
        $this->assertSame('stacked', Settings::gridMode('6.30.0'));
        $this->assertSame('stacked', Settings::gridMode('6.38.2'));
        $this->assertSame('stacked', Settings::gridMode('6.44.3'));
        $this->assertSame('stacked', Settings::gridMode(''));
    }

    #[Test]
    public function the_table_columns_add_up_to_100()
    {
        $this->assertSame([22, 18, 20, 24, 16], $this->widths('table'));
        $this->assertSame(100, array_sum($this->widths('table')));

        // On a narrow screen the table turns into cards, where these widths mean full width.
        $this->assertEmpty(array_intersect($this->widths('table'), [25, 33, 50, 66, 75, 100]));
    }

    #[Test]
    public function each_card_puts_the_fields_in_two_rows()
    {
        // Cards only take these widths; anything else would stretch a field across the card.
        $this->assertSame([50, 50, 33, 33, 33], $this->widths('stacked'));
    }

    private function widths(string $mode): array
    {
        $grid = Settings::blueprint($mode)['tabs']['main']['sections'][0]['fields'][0]['field'];
        $this->assertSame($mode, $grid['mode']);

        return array_map(fn ($field) => $field['field']['width'], $grid['fields']);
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
