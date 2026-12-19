<?php

namespace KareliaLabs\FolderPermissions\Tests;

use KareliaLabs\FolderPermissions\Rules;
use KareliaLabs\FolderPermissions\Settings;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Addon;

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

    private function save(array $rules)
    {
        $this->role('editor', $this->allAssetPermissions());

        return $this->actingAs($this->super())->patchJson(
            cp_route('addons.settings.update', Addon::get(Rules::PACKAGE)->slug()),
            ['rules' => collect($rules)->map(fn ($rule, $i) => $rule + [
                '_id' => "rule-{$i}",
                'roles' => [],
                'groups' => [],
                'container' => ['assets'],
                'folder' => null,
                'access' => 'full',
            ])->all()]
        );
    }

    #[Test]
    public function a_rule_must_be_for_a_role_or_a_user_group()
    {
        $this->save([
            ['roles' => ['editor'], 'folder' => 'north'],
            ['folder' => 'south'],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rules' => 'Rule 2 needs at least one role or user group.']);

        $this->save([['roles' => ['editor'], 'folder' => 'north']])->assertOk();
    }

    #[Test]
    public function a_folder_cannot_be_called_dot_or_dot_dot()
    {
        foreach (['north/../south', '..', './north', 'north\\..'] as $folder) {
            $this->save([['roles' => ['editor'], 'folder' => $folder]])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['rules' => 'Rule 1: a folder cannot be called "." or "..".']);
        }

        foreach (['north', '/north/archive/', 'sites/{site}', 'my.folder', '...'] as $folder) {
            $this->save([['roles' => ['editor'], 'folder' => $folder]])->assertOk();
        }
    }

    #[Test]
    public function a_rule_that_could_not_be_read_afterwards_is_not_saved()
    {
        foreach ([
            [['roles' => ['editor'], 'folder' => ['north']], 'Rule 1 has a folder that is not text.'],
            [['roles' => [['editor']], 'folder' => 'north'], 'Rule 1 lists its roles or user groups in a way that cannot be read.'],
            [['roles' => ['editor'], 'container' => ['assets', 'other']], 'Rule 1 has no asset container.'],
            [['roles' => ['editor'], 'access' => 'everything'], 'Rule 1: choose Full access, View only or Hidden.'],
            [['roles' => ['editor'], 'folder' => 'reports {{ year }}'], 'Rule 1: a folder cannot contain {{ or }}.'],
            [['roles' => ['editor'], 'folder' => '{{ x'], 'Rule 1: a folder cannot contain {{ or }}.'],
        ] as [$rule, $message]) {
            $this->save([$rule])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['rules' => $message]);

            $this->assertNull(Rules::file(), $message);
        }
    }
}
