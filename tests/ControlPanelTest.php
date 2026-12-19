<?php

namespace KareliaLabs\FolderPermissions\Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Asset;

/**
 * Every Control Panel route that touches assets, tried by an editor who may
 * work in "north", only look in "north/archive" and "shared", and must not
 * see "south" or the files at the top of the container.
 */
class ControlPanelTest extends TestCase
{
    private $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->role('editor', $this->allAssetPermissions());

        $this->rules([
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'north', 'access' => 'full'],
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'north/archive', 'access' => 'view'],
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'shared', 'access' => 'view'],
        ]);

        $this->editor = $this->user('editor@example.com', ['editor']);
    }

    // Browsing

    #[Test]
    public function the_top_level_only_lists_the_folders_on_the_way_to_allowed_ones()
    {
        $response = $this->actingAs($this->editor)
            ->getJson($this->cp('assets/browse/folders/assets'))
            ->assertOk();

        $folders = collect($response->json('meta.folder.folders'))->pluck('path')->sort()->values()->all();

        $this->assertSame(['north', 'shared'], $folders);
        $this->assertSame([], $response->json('data'), 'Files at the top level must stay hidden.');
        $this->assertSame(2, $response->json('meta.total'));
    }

    #[Test]
    public function an_allowed_folder_lists_its_files_and_subfolders()
    {
        $response = $this->actingAs($this->editor)
            ->getJson($this->cp('assets/browse/folders/assets/north'))
            ->assertOk();

        $this->assertEqualsCanonicalizing(['north/a.txt', 'north/photo.png'], collect($response->json('data'))->pluck('path')->all());
        $this->assertEqualsCanonicalizing(['north/archive', 'north/sub'], collect($response->json('meta.folder.folders'))->pluck('path')->all());
    }

    #[Test]
    public function a_hidden_folder_cannot_be_opened()
    {
        $this->actingAs($this->editor)->getJson($this->cp('assets/browse/folders/assets/south'))->assertForbidden();
        $this->actingAs($this->editor)->getJson($this->cp('assets/browse/assets/south'))->assertForbidden();
    }

    #[Test]
    public function dot_segments_cannot_reach_a_hidden_folder()
    {
        $this->actingAs($this->editor)->getJson($this->cp('assets/browse/folders/assets/north/../south'))->assertForbidden();
        $this->actingAs($this->editor)->getJson($this->cp('assets/browse/folders/assets/north/%2E%2E/south'))->assertForbidden();
    }

    #[Test]
    public function search_only_finds_files_in_allowed_folders()
    {
        $paths = collect(
            $this->actingAs($this->editor)
                ->getJson($this->cp('assets/browse/search/assets').'?search=t')
                ->assertOk()
                ->json('data')
        )->pluck('path');

        $this->assertContains('north/a.txt', $paths);
        $this->assertContains('shared/logo.txt', $paths);
        $this->assertNotContains('south/secret.txt', $paths);
        $this->assertNotContains('root.txt', $paths);
    }

    #[Test]
    public function listing_a_whole_container_without_a_search_hides_files_too()
    {
        $paths = collect(
            $this->actingAs($this->editor)->getJson($this->cp('assets/browse/search/assets'))->assertOk()->json('data')
        )->pluck('path');

        $this->assertNotContains('south/secret.txt', $paths);
        $this->assertNotContains('root.txt', $paths);
        $this->assertContains('north/archive/old.txt', $paths);
    }

    #[Test]
    public function search_inside_a_hidden_folder_is_refused()
    {
        $this->actingAs($this->editor)->getJson($this->cp('assets/browse/search/assets/south').'?search=s')->assertForbidden();
    }

    // Single files

    #[Test]
    public function hidden_files_cannot_be_opened_downloaded_or_previewed()
    {
        $secret = $this->encoded('south/secret.txt');

        $this->actingAs($this->editor)->getJson(cp_route('assets.show', $secret))->assertForbidden();
        $this->actingAs($this->editor)->getJson(cp_route('assets.download', $secret))->assertForbidden();
        $this->actingAs($this->editor)->getJson($this->cp('assets/browse/assets/south/secret.txt/edit'))->assertForbidden();
        $this->actingAs($this->editor)->getJson(cp_route('assets.thumbnails.show', $secret))->assertForbidden();

        // Page loads are refused the way Statamic refuses them: back, with an error.
        $this->actingAs($this->editor)->get(cp_route('assets.download', $secret))->assertRedirect()->assertSessionHas('error');
        $this->actingAs($this->editor)->get($this->cp('assets/browse/assets/south/secret.txt/edit'))->assertRedirect()->assertSessionHas('error');
        $this->actingAs($this->editor)->get($this->cp('assets/browse/assets/south'))->assertRedirect()->assertSessionHas('error');
    }

    #[Test]
    public function allowed_files_can_be_opened()
    {
        $this->actingAs($this->editor)->getJson(cp_route('assets.show', $this->encoded('north/a.txt')))->assertOk();
        $this->actingAs($this->editor)->getJson(cp_route('assets.show', $this->encoded('shared/logo.txt')))->assertOk();
    }

    #[Test]
    public function view_only_files_cannot_be_saved()
    {
        $this->actingAs($this->editor)
            ->patchJson(cp_route('assets.update', $this->encoded('shared/logo.txt')), ['alt' => 'Changed'])
            ->assertForbidden();

        $this->actingAs($this->editor)
            ->patchJson(cp_route('assets.update', $this->encoded('north/archive/old.txt')), ['alt' => 'Changed'])
            ->assertForbidden();
    }

    #[Test]
    public function the_gate_follows_the_rules()
    {
        $this->actingAs($this->editor);
        $editor = $this->editor;

        $this->assertTrue($editor->can('view', Asset::find('assets::north/a.txt')));
        $this->assertTrue($editor->can('edit', Asset::find('assets::north/a.txt')));
        $this->assertTrue($editor->can('delete', Asset::find('assets::north/sub/x.txt')));

        $this->assertTrue($editor->can('view', Asset::find('assets::north/archive/old.txt')));
        $this->assertFalse($editor->can('edit', Asset::find('assets::north/archive/old.txt')));
        $this->assertFalse($editor->can('delete', Asset::find('assets::shared/logo.txt')));
        $this->assertFalse($editor->can('replace', Asset::find('assets::shared/logo.txt')));
        $this->assertFalse($editor->can('reupload', Asset::find('assets::shared/logo.txt')));

        $this->assertFalse($editor->can('view', Asset::find('assets::south/secret.txt')));
        $this->assertFalse($editor->can('view', Asset::find('assets::root.txt')));
    }

    // Uploads

    #[Test]
    public function uploads_are_allowed_in_full_access_folders()
    {
        $this->actingAs($this->editor)
            ->post(cp_route('assets.store'), [
                'container' => 'assets',
                'folder' => 'north',
                'file' => UploadedFile::fake()->createWithContent('new.txt', 'hello'),
            ])
            ->assertSuccessful();

        Storage::disk('assets')->assertExists('north/new.txt');
    }

    #[Test]
    public function uploads_are_refused_in_view_only_and_hidden_folders()
    {
        foreach (['north/archive', 'shared', 'south', '/'] as $folder) {
            $this->actingAs($this->editor)
                ->postJson(cp_route('assets.store'), [
                    'container' => 'assets',
                    'folder' => $folder,
                    'file' => UploadedFile::fake()->createWithContent('new.txt', 'hello'),
                ])
                ->assertForbidden();
        }

        Storage::disk('assets')->assertMissing('south/new.txt');
        Storage::disk('assets')->assertMissing('new.txt');
    }

    #[Test]
    public function a_dropped_folder_cannot_land_in_a_view_only_subfolder()
    {
        $this->actingAs($this->editor)
            ->postJson(cp_route('assets.store'), [
                'container' => 'assets',
                'folder' => 'north',
                'relativePath' => 'archive',
                'file' => UploadedFile::fake()->createWithContent('new.txt', 'hello'),
            ])
            ->assertForbidden();

        Storage::disk('assets')->assertMissing('north/archive/new.txt');
    }

    #[Test]
    public function uploads_cannot_climb_out_of_an_allowed_folder()
    {
        foreach ([['north/../south', null], ['north', '../south'], ['north', '..\\south']] as [$folder, $relative]) {
            $this->actingAs($this->editor)
                ->postJson(cp_route('assets.store'), array_filter([
                    'container' => 'assets',
                    'folder' => $folder,
                    'relativePath' => $relative,
                    'file' => UploadedFile::fake()->createWithContent('new.txt', 'hello'),
                ]))
                ->assertForbidden();
        }

        Storage::disk('assets')->assertMissing('south/new.txt');
    }

    // Folders

    #[Test]
    public function folders_can_be_created_only_where_files_can_be_changed()
    {
        $this->actingAs($this->editor)
            ->postJson($this->cp('asset-containers/assets/folders'), ['path' => 'north', 'directory' => 'fresh'])
            ->assertSuccessful();

        foreach (['north/archive', 'shared', 'south', '/'] as $parent) {
            $this->actingAs($this->editor)
                ->postJson($this->cp('asset-containers/assets/folders'), ['path' => $parent, 'directory' => 'fresh'])
                ->assertForbidden();
        }

        $this->actingAs($this->editor)
            ->postJson($this->cp('asset-containers/assets/folders'), ['path' => 'north/..', 'directory' => 'fresh'])
            ->assertForbidden();
    }

    #[Test]
    public function an_editor_cannot_rename_move_or_delete_the_folder_their_rule_is_about()
    {
        foreach (['rename_asset_folder' => ['name' => 'renamed'], 'delete' => [], 'move_asset_folder' => ['folder' => 'north/sub']] as $action => $values) {
            $this->actingAs($this->editor)
                ->postJson(cp_route('assets.folders.actions.run', 'assets'), [
                    'action' => $action,
                    'selections' => ['north'],
                    'values' => $values,
                    'context' => ['container' => 'assets'],
                ])
                ->assertForbidden();
        }

        Storage::disk('assets')->assertExists('north/a.txt');
    }

    #[Test]
    public function a_folder_with_a_view_only_folder_inside_cannot_be_deleted()
    {
        $this->role('north-admin', $this->allAssetPermissions());
        $this->rules([
            ['roles' => ['north-admin'], 'container' => 'assets', 'folder' => '', 'access' => 'full'],
            ['roles' => ['north-admin'], 'container' => 'assets', 'folder' => 'north/archive', 'access' => 'view'],
        ]);
        $admin = $this->user('north-admin@example.com', ['north-admin']);

        $this->actingAs($admin)
            ->postJson(cp_route('assets.folders.actions.run', 'assets'), [
                'action' => 'delete',
                'selections' => ['north'],
                'values' => [],
                'context' => ['container' => 'assets'],
            ])
            ->assertForbidden();

        Storage::disk('assets')->assertExists('north/archive/old.txt');
    }

    #[Test]
    public function a_folder_written_in_other_letters_cannot_be_deleted_renamed_or_moved()
    {
        // The README's recipe for hiding one folder: everything, except north/archive.
        $this->role('almost-all', $this->allAssetPermissions());
        $this->rules([
            ['roles' => ['almost-all'], 'container' => 'assets', 'folder' => '', 'access' => 'full'],
            ['roles' => ['almost-all'], 'container' => 'assets', 'folder' => 'north/archive', 'access' => 'hidden'],
        ]);
        $user = $this->user('almost-all@example.com', ['almost-all']);

        // Statamic finds a folder's files ignoring letter case, so "North" would reach north/archive.
        foreach (['North', 'NORTH', 'north/'] as $folder) {
            foreach (['delete' => [], 'rename_asset_folder' => ['name' => 'renamed'], 'move_asset_folder' => ['folder' => 'shared']] as $action => $values) {
                $this->actingAs($user)
                    ->postJson(cp_route('assets.folders.actions.run', 'assets'), [
                        'action' => $action,
                        'selections' => [$folder],
                        'values' => $values,
                        'context' => ['container' => 'assets'],
                    ])
                    ->assertForbidden();
            }
        }

        Storage::disk('assets')->assertExists('north/archive/old.txt');
        Storage::disk('assets')->assertExists('north/a.txt');

        // The folder written as it is still cannot be deleted, since north/archive is inside.
        $this->actingAs($user)
            ->postJson(cp_route('assets.folders.actions.run', 'assets'), [
                'action' => 'delete',
                'selections' => ['north'],
                'values' => [],
                'context' => ['container' => 'assets'],
            ])
            ->assertForbidden();

        // A folder with nothing hidden inside can.
        $this->actingAs($user)
            ->postJson(cp_route('assets.folders.actions.run', 'assets'), [
                'action' => 'delete',
                'selections' => ['south'],
                'values' => [],
                'context' => ['container' => 'assets'],
            ])
            ->assertSuccessful();

        Storage::disk('assets')->assertMissing('south/secret.txt');
    }

    #[Test]
    public function a_folder_in_a_container_that_does_not_exist_is_refused()
    {
        $this->actingAs($this->editor)
            ->postJson(cp_route('assets.folders.actions.run', 'assets'), [
                'action' => 'delete',
                'selections' => ['north/sub'],
                'values' => [],
                'context' => ['container' => 'nowhere'],
            ])
            ->assertForbidden();

        $this->actingAs($this->editor)
            ->postJson(cp_route('assets.folders.actions.run', 'assets'), [
                'action' => 'move_asset_folder',
                'selections' => ['north/sub'],
                'values' => ['folder' => 'north'],
                'context' => ['container' => 'nowhere'],
            ])
            ->assertForbidden();

        Storage::disk('assets')->assertExists('north/sub/x.txt');
    }

    #[Test]
    public function subfolders_of_an_allowed_folder_can_be_renamed()
    {
        $this->actingAs($this->editor)
            ->postJson(cp_route('assets.folders.actions.run', 'assets'), [
                'action' => 'rename_asset_folder',
                'selections' => ['north/sub'],
                'values' => ['name' => 'renamed'],
                'context' => ['container' => 'assets'],
            ])
            ->assertSuccessful();

        Storage::disk('assets')->assertExists('north/renamed/x.txt');
    }

    #[Test]
    public function folders_cannot_be_moved_into_folders_the_editor_may_not_change()
    {
        foreach (['south', 'shared', '/'] as $destination) {
            $this->actingAs($this->editor)
                ->postJson(cp_route('assets.folders.actions.run', 'assets'), [
                    'action' => 'move_asset_folder',
                    'selections' => ['north/sub'],
                    'values' => ['folder' => $destination],
                    'context' => ['container' => 'assets'],
                ])
                ->assertForbidden();
        }

        Storage::disk('assets')->assertExists('north/sub/x.txt');
    }

    // Actions on files

    #[Test]
    public function files_cannot_be_moved_to_folders_the_editor_may_not_change()
    {
        foreach (['south', 'shared', 'north/archive', '/'] as $destination) {
            $this->actingAs($this->editor)
                ->postJson(cp_route('assets.actions.run'), [
                    'action' => 'move_asset',
                    'selections' => ['assets::north/a.txt'],
                    'values' => ['folder' => $destination],
                    'context' => ['container' => 'assets', 'folder' => 'north'],
                ])
                ->assertForbidden();
        }

        Storage::disk('assets')->assertExists('north/a.txt');
    }

    #[Test]
    public function files_can_be_moved_between_full_access_folders()
    {
        $this->actingAs($this->editor)
            ->postJson(cp_route('assets.actions.run'), [
                'action' => 'move_asset',
                'selections' => ['assets::north/a.txt'],
                'values' => ['folder' => 'north/sub'],
                'context' => ['container' => 'assets', 'folder' => 'north'],
            ])
            ->assertSuccessful();

        Storage::disk('assets')->assertExists('north/sub/a.txt');
    }

    #[Test]
    public function the_move_dialog_only_names_folders_the_editor_may_change()
    {
        $actions = collect(
            $this->actingAs($this->editor)
                ->postJson(cp_route('assets.actions.bulk'), [
                    'selections' => ['assets::north/a.txt'],
                    'context' => ['container' => 'assets', 'folder' => 'north'],
                ])
                ->assertOk()
                ->json()
        );

        $move = $actions->firstWhere('handle', 'move_asset');
        $this->assertNotNull($move, 'The move action should be offered.');

        $options = collect($move['fields'] ?? [])->firstWhere('handle', 'folder')['options']
            ?? $move['fields']['folder']['options']
            ?? null;

        $this->assertNotNull($options, 'Could not find the folder options: '.json_encode($move));

        $values = collect($options)->map(fn ($option, $key) => is_array($option) ? ($option['value'] ?? $key) : $key)->values()->all();

        $this->assertEqualsCanonicalizing(['north', 'north/sub'], $values);
    }

    #[Test]
    public function view_only_files_cannot_be_deleted_renamed_or_duplicated()
    {
        foreach ([
            ['delete', []],
            ['rename_asset', ['filename' => 'other']],
            ['duplicate_asset', []],
        ] as [$action, $values]) {
            $this->actingAs($this->editor)
                ->postJson(cp_route('assets.actions.run'), [
                    'action' => $action,
                    'selections' => ['assets::shared/logo.txt'],
                    'values' => $values,
                    'context' => ['container' => 'assets', 'folder' => 'shared'],
                ])
                ->assertForbidden();
        }

        Storage::disk('assets')->assertExists('shared/logo.txt');
        Storage::disk('assets')->assertMissing('shared/other.txt');
    }

    #[Test]
    public function a_file_cannot_be_replaced_with_a_hidden_one()
    {
        $this->actingAs($this->editor)
            ->postJson(cp_route('assets.actions.run'), [
                'action' => 'replace_asset',
                'selections' => ['assets::north/a.txt'],
                'values' => ['new_asset' => ['south/secret.txt'], 'copy_data' => false, 'delete_original' => false],
                'context' => ['container' => 'assets', 'folder' => 'north'],
            ])
            ->assertForbidden();
    }

    #[Test]
    public function view_only_images_cannot_be_cropped_into_a_copy()
    {
        $this->actingAs($this->editor)
            ->postJson(cp_route('assets.crop', $this->encoded('shared/logo.png')), ['x' => 0, 'y' => 0, 'width' => 1, 'height' => 1])
            ->assertForbidden();
    }

    // Who is restricted

    #[Test]
    public function super_admins_see_everything()
    {
        $folders = collect(
            $this->actingAs($this->super())->getJson($this->cp('assets/browse/folders/assets'))->assertOk()->json('meta.folder.folders')
        )->pluck('path');

        $this->assertContains('south', $folders);
    }

    #[Test]
    public function people_who_configure_asset_containers_see_everything()
    {
        $this->role('manager', array_merge($this->allAssetPermissions(), ['configure asset containers']));
        $this->rules([
            ['roles' => ['manager'], 'container' => 'assets', 'folder' => 'north', 'access' => 'full'],
        ]);

        $manager = $this->user('manager@example.com', ['manager']);

        $this->actingAs($manager)->getJson($this->cp('assets/browse/folders/assets/south'))->assertOk();
    }

    #[Test]
    public function roles_without_rules_keep_statamics_own_permissions()
    {
        $this->role('photographer', $this->allAssetPermissions());
        $photographer = $this->user('photographer@example.com', ['photographer']);

        $this->actingAs($photographer)->getJson($this->cp('assets/browse/folders/assets/south'))->assertOk();
    }

    #[Test]
    public function rules_never_give_more_than_statamics_own_permissions()
    {
        $this->role('reader', ['view assets assets']);
        $this->rules([
            ['roles' => ['reader'], 'container' => 'assets', 'folder' => 'north', 'access' => 'full'],
        ]);
        $reader = $this->user('reader@example.com', ['reader']);

        $this->assertFalse($reader->can('delete', Asset::find('assets::north/a.txt')));
        $this->actingAs($reader)
            ->postJson(cp_route('assets.store'), [
                'container' => 'assets',
                'folder' => 'north',
                'file' => UploadedFile::fake()->createWithContent('new.txt', 'hello'),
            ])
            ->assertForbidden();
    }
}
