<?php

namespace KareliaLabs\FolderPermissions\Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Asset;

/**
 * Paths written in unusual ways must be judged by where they really lead.
 */
class HardeningTest extends TestCase
{
    private $editor;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::disk('assets')->put('north/private/p.txt', 'private');

        $this->role('editor', $this->allAssetPermissions());
        $this->rules([
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'north', 'access' => 'full'],
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'north/archive', 'access' => 'view'],
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'north/private', 'access' => 'hidden'],
        ]);

        $this->editor = $this->user('editor@example.com', ['editor']);
    }

    private function upload(string $folder, string $name = 'new.txt', array $extra = [])
    {
        return $this->actingAs($this->editor)->postJson(cp_route('assets.store'), array_merge([
            'container' => 'assets',
            'folder' => $folder,
            'file' => UploadedFile::fake()->createWithContent($name, 'hello'),
        ], $extra));
    }

    #[Test]
    public function double_slashes_cannot_skip_a_more_specific_rule()
    {
        $this->upload('north//archive')->assertForbidden();
        $this->upload('north//archive', 'old.txt', ['option' => 'overwrite'])->assertForbidden();
        $this->upload('north/./archive')->assertForbidden();
        $this->upload('north/archive/')->assertForbidden();

        $this->actingAs($this->editor)
            ->postJson($this->cp('asset-containers/assets/folders'), ['path' => 'north//archive', 'directory' => 'fresh'])
            ->assertForbidden();

        $this->actingAs($this->editor)
            ->postJson(cp_route('assets.actions.run'), [
                'action' => 'move_asset',
                'selections' => ['assets::north/a.txt'],
                'values' => ['folder' => 'north//archive'],
                'context' => ['container' => 'assets', 'folder' => 'north'],
            ])
            ->assertForbidden();

        $this->actingAs($this->editor)
            ->postJson(cp_route('assets.folders.actions.run', 'assets'), [
                'action' => 'move_asset_folder',
                'selections' => ['north/sub'],
                'values' => ['folder' => 'north//archive'],
                'context' => ['container' => 'assets'],
            ])
            ->assertForbidden();

        $this->assertSame(['north/archive/old.txt'], Storage::disk('assets')->allFiles('north/archive'));
        Storage::disk('assets')->assertMissing('north/archive/fresh');
        Storage::disk('assets')->assertExists('north/a.txt');
        Storage::disk('assets')->assertExists('north/sub/x.txt');
    }

    #[Test]
    public function double_slashes_cannot_open_a_hidden_folder()
    {
        $this->actingAs($this->editor)->getJson($this->cp('assets/browse/folders/assets/north//private'))->assertForbidden();

        foreach (['north//private/p.txt', 'north/./private/p.txt', 'NORTH/PRIVATE/p.txt'] as $path) {
            $status = $this->actingAs($this->editor)->getJson(cp_route('assets.show', $this->encoded($path)))->status();
            $this->assertContains($status, [403, 404], "{$path} answered {$status}.");

            $status = $this->actingAs($this->editor)->getJson(cp_route('assets.download', $this->encoded($path)))->status();
            $this->assertContains($status, [403, 404], "{$path} download answered {$status}.");
        }
    }

    #[Test]
    public function letter_case_cannot_skip_a_more_specific_rule()
    {
        $this->upload('north/ARCHIVE')->assertForbidden();
        $this->upload('North/Private')->assertForbidden();

        $this->actingAs($this->editor);
        $this->assertFalse($this->editor->can('view', Asset::find('assets::north/private/p.txt')));
    }

    #[Test]
    public function the_hidden_folder_inside_an_allowed_one_is_left_out_of_listings_and_search()
    {
        $listing = $this->actingAs($this->editor)->getJson($this->cp('assets/browse/folders/assets/north'))->assertOk();
        $this->assertNotContains('north/private', collect($listing->json('meta.folder.folders'))->pluck('path'));

        $found = collect($this->actingAs($this->editor)->getJson($this->cp('assets/browse/search/assets').'?search=p')->assertOk()->json('data'))->pluck('path');
        $this->assertNotContains('north/private/p.txt', $found);
    }

    #[Test]
    public function a_replacement_file_that_would_be_saved_needs_full_access()
    {
        Storage::disk('assets')->put('north/archive/new.txt', 'new');

        $this->actingAs($this->editor)
            ->postJson(cp_route('assets.actions.run'), [
                'action' => 'replace_asset',
                'selections' => ['assets::north/a.txt'],
                'values' => ['new_asset' => ['north/archive/new.txt'], 'copy_data' => true, 'delete_original' => false],
                'context' => ['container' => 'assets', 'folder' => 'north'],
            ])
            ->assertForbidden();
    }

    #[Test]
    public function arrays_where_a_folder_name_belongs_are_refused()
    {
        $this->upload('north')->assertSuccessful();

        $this->actingAs($this->editor)
            ->postJson(cp_route('assets.store'), [
                'container' => 'assets',
                'folder' => ['north'],
                'file' => UploadedFile::fake()->createWithContent('array.txt', 'hello'),
            ])
            ->assertForbidden();
    }
}
