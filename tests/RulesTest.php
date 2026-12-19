<?php

namespace KareliaLabs\FolderPermissions\Tests;

use Illuminate\Support\Facades\Storage;
use KareliaLabs\FolderPermissions\FolderAccess;
use KareliaLabs\FolderPermissions\Rules;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Addon;
use Statamic\Facades\Asset;
use Statamic\Facades\Site;
use Statamic\Facades\UserGroup;

class RulesTest extends TestCase
{
    #[Test]
    public function rules_saved_on_the_settings_page_are_read_back()
    {
        $this->role('editor', $this->allAssetPermissions());
        $slug = Addon::get(Rules::PACKAGE)->slug();

        $this->actingAs($this->super())
            ->get(cp_route('addons.settings.edit', $slug))
            ->assertOk();

        $this->actingAs($this->super())
            ->patchJson(cp_route('addons.settings.update', $slug), [
                'rules' => [
                    ['_id' => 'one', 'roles' => ['editor'], 'groups' => [], 'container' => ['assets'], 'folder' => '/north/', 'access' => 'full'],
                ],
            ])
            ->assertOk();

        Rules::flush();

        $this->assertSame([
            ['roles' => ['editor'], 'groups' => [], 'container' => 'assets', 'folder' => 'north', 'access' => Rules::FULL],
        ], Rules::all());
    }

    #[Test]
    public function a_rule_that_names_nobody_is_ignored()
    {
        // The settings page refuses to save one, but a file edited by hand may have it.
        $this->rules([
            ['roles' => ['editor'], 'groups' => [], 'container' => 'assets', 'folder' => 'north', 'access' => 'full'],
            ['roles' => [], 'groups' => [], 'container' => 'assets', 'folder' => 'south', 'access' => 'full'],
        ]);

        $this->assertFalse(Rules::unreadable());
        $this->assertSame([
            ['roles' => ['editor'], 'groups' => [], 'container' => 'assets', 'folder' => 'north', 'access' => Rules::FULL],
        ], Rules::all());
    }

    #[Test]
    public function user_groups_can_be_given_folders()
    {
        $this->role('editor', $this->allAssetPermissions());
        UserGroup::make()->handle('north-team')->title('North team')->save();

        $this->rules([
            ['groups' => ['north-team'], 'container' => 'assets', 'folder' => 'north', 'access' => 'full'],
        ]);

        $member = $this->user('member@example.com', ['editor'], ['north-team']);
        $outsider = $this->user('outsider@example.com', ['editor']);

        $this->actingAs($member)->getJson($this->cp('assets/browse/folders/assets/north'))->assertOk();
        $this->actingAs($member)->getJson($this->cp('assets/browse/folders/assets/south'))->assertForbidden();
        $this->actingAs($outsider)->getJson($this->cp('assets/browse/folders/assets/south'))->assertOk();
    }

    #[Test]
    public function the_most_generous_of_several_roles_wins()
    {
        $this->role('north', $this->allAssetPermissions());
        $this->role('south', $this->allAssetPermissions());
        $this->rules([
            ['roles' => ['north'], 'container' => 'assets', 'folder' => 'north', 'access' => 'full'],
            ['roles' => ['south'], 'container' => 'assets', 'folder' => 'south', 'access' => 'view'],
            ['roles' => ['south'], 'container' => 'assets', 'folder' => 'north', 'access' => 'hidden'],
        ]);

        $both = $this->user('both@example.com', ['north', 'south']);
        $this->actingAs($both);

        $this->assertTrue($both->can('edit', Asset::find('assets::north/a.txt')));
        $this->assertTrue($both->can('view', Asset::find('assets::south/secret.txt')));
        $this->assertFalse($both->can('edit', Asset::find('assets::south/secret.txt')));
        $this->assertFalse($both->can('view', Asset::find('assets::root.txt')));
    }

    #[Test]
    public function one_folder_per_site_with_the_site_placeholder()
    {
        config(['statamic.system.multisite' => true]);
        Site::setSites([
            'en' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
            'sv' => ['name' => 'Svenska', 'url' => '/sv/', 'locale' => 'sv_SE'],
        ]);

        Storage::disk('assets')->put('sites/en/e.txt', 'en');
        Storage::disk('assets')->put('sites/sv/s.txt', 'sv');

        $this->role('editor', array_merge($this->allAssetPermissions(), ['access en site']));
        $this->rules([
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'sites/{site}', 'access' => 'full'],
        ]);

        $editor = $this->user('editor@example.com', ['editor']);
        $this->actingAs($editor);

        $this->assertTrue($editor->can('edit', Asset::find('assets::sites/en/e.txt')));
        $this->assertFalse($editor->can('view', Asset::find('assets::sites/sv/s.txt')));

        $folders = collect($this->getJson($this->cp('assets/browse/folders/assets/sites'))->assertOk()->json('meta.folder.folders'))->pluck('path')->all();
        $this->assertSame(['sites/en'], $folders);
    }

    #[Test]
    public function the_site_placeholder_on_a_single_site()
    {
        Storage::disk('assets')->put('sites/default/d.txt', 'default');

        $this->role('editor', $this->allAssetPermissions());
        $this->rules([
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'sites/{site}', 'access' => 'full'],
        ]);

        $editor = $this->user('editor@example.com', ['editor']);
        $this->actingAs($editor);

        $this->assertTrue($editor->can('edit', Asset::find('assets::sites/default/d.txt')));
        $this->assertFalse($editor->can('view', Asset::find('assets::north/a.txt')));
    }

    #[Test]
    public function paths_are_written_the_way_the_disk_resolves_them()
    {
        $this->assertSame('north/archive', Rules::normalize('/north//./archive/'));
        $this->assertSame('', Rules::normalize('/'));
        $this->assertSame('', Rules::normalize(null));
        $this->assertSame('north/archive', Rules::key('North\\Archive'));
    }

    #[Test]
    public function rules_for_another_container_leave_this_one_alone()
    {
        $this->role('editor', $this->allAssetPermissions());
        $this->rules([
            ['roles' => ['editor'], 'container' => 'videos', 'folder' => 'north', 'access' => 'full'],
        ]);

        $editor = $this->user('editor@example.com', ['editor']);
        $this->actingAs($editor);

        $this->assertTrue($editor->can('view', Asset::find('assets::south/secret.txt')));
    }

    #[Test]
    public function an_access_value_it_does_not_know_counts_as_hidden()
    {
        $this->role('editor', $this->allAssetPermissions());
        $this->rules([
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => '', 'access' => 'full'],
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'south', 'access' => 'hiden'],
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'north/archive', 'access' => 7],
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'shared', 'access' => ' View '],
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'north/sub', 'access' => null],
        ]);

        $editor = $this->user('editor@example.com', ['editor']);
        $access = FolderAccess::for($editor);

        $this->assertFalse(Rules::unreadable());
        $this->assertSame(Rules::HIDDEN, $access->level('assets', 'south'));
        $this->assertSame(Rules::HIDDEN, $access->level('assets', 'north/archive'));
        $this->assertSame(Rules::VIEW, $access->level('assets', 'shared'));
        $this->assertSame(Rules::FULL, $access->level('assets', 'north/sub'), 'No access value is the settings page\'s default, Full access.');
        $this->assertSame(Rules::FULL, $access->level('assets', 'north'));

        $this->actingAs($editor)->getJson($this->cp('assets/browse/folders/assets/south'))->assertForbidden();
    }

    #[Test]
    public function a_role_without_rules_for_a_container_adds_nothing_there()
    {
        $this->role('editor', $this->allAssetPermissions());
        $this->role('plain', $this->allAssetPermissions());
        $this->rules([
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'north', 'access' => 'full'],
        ]);

        $both = $this->user('both@example.com', ['editor', 'plain']);

        $this->actingAs($both)->getJson($this->cp('assets/browse/folders/assets/north'))->assertOk();
        $this->actingAs($both)->getJson($this->cp('assets/browse/folders/assets/south'))->assertForbidden();
    }

    #[Test]
    public function to_hide_one_folder_open_the_container_and_hide_that_folder()
    {
        $this->role('editor', $this->allAssetPermissions());
        $editor = $this->user('editor@example.com', ['editor']);

        // A Hidden rule on its own leaves nothing open in the container.
        $this->rules([
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'south', 'access' => 'hidden'],
        ]);

        $this->actingAs($editor)->getJson($this->cp('assets/browse/folders/assets/north'))->assertForbidden();

        // The way to hide just one folder, as the settings page explains it.
        $this->rules([
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => '', 'access' => 'full'],
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'south', 'access' => 'hidden'],
        ]);

        $this->actingAs($editor)->getJson($this->cp('assets/browse/folders/assets'))->assertOk();
        $this->actingAs($editor)->getJson($this->cp('assets/browse/folders/assets/north'))->assertOk();
        $this->actingAs($editor)->getJson($this->cp('assets/browse/folders/assets/south'))->assertForbidden();
    }
}
