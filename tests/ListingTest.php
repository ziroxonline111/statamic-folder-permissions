<?php

namespace KareliaLabs\FolderPermissions\Tests;

use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Search;

/**
 * Pages in the asset browser are counted after hidden folders are left out,
 * so a restricted user never meets an empty page before their own folder.
 */
class ListingTest extends TestCase
{
    private $editor;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['a1', 'a2', 'a3', 'a4'] as $folder) {
            Storage::disk('assets')->put("{$folder}/f.txt", 'hidden');
        }

        $this->role('editor', $this->allAssetPermissions());
        $this->rules([
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'north', 'access' => 'full'],
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'shared', 'access' => 'view'],
        ]);

        $this->editor = $this->user('editor@example.com', ['editor']);
    }

    private function page(string $path, int $page, int $perPage)
    {
        return $this->actingAs($this->editor)
            ->getJson($this->cp("assets/browse/folders/assets/{$path}")."?page={$page}&perPage={$perPage}&sort=basename&order=asc")
            ->assertOk();
    }

    #[Test]
    public function hidden_folders_that_sort_first_do_not_push_allowed_ones_to_a_later_page()
    {
        $first = $this->page('', 1, 2);

        $this->assertSame(['north', 'shared'], collect($first->json('meta.folder.folders'))->pluck('path')->all());
        $this->assertSame(2, $first->json('meta.total'));
        $this->assertSame(1, $first->json('meta.last_page'));
    }

    #[Test]
    public function folders_and_files_are_split_into_full_pages_without_gaps_or_repeats()
    {
        // north holds archive, sub, a.txt and photo.png: four items.
        $seen = [];

        foreach ([1, 2] as $number) {
            $page = $this->page('north', $number, 3);
            $this->assertSame(4, $page->json('meta.total'));
            $this->assertSame(2, $page->json('meta.last_page'));

            $seen = array_merge(
                $seen,
                collect($page->json('meta.folder.folders'))->pluck('path')->all(),
                collect($page->json('data'))->pluck('path')->all(),
            );

            $this->assertCount($number === 1 ? 3 : 1, array_merge($page->json('meta.folder.folders'), $page->json('data')));
        }

        $this->assertEqualsCanonicalizing(['north/archive', 'north/sub', 'north/a.txt', 'north/photo.png'], $seen);
    }

    #[Test]
    public function people_without_rules_get_statamics_own_listing()
    {
        $this->role('photographer', $this->allAssetPermissions());
        $photographer = $this->user('photographer@example.com', ['photographer']);

        $folders = collect(
            $this->actingAs($photographer)->getJson($this->cp('assets/browse/folders/assets'))->assertOk()->json('meta.folder.folders')
        )->pluck('path');

        $this->assertContains('a1', $folders);
        $this->assertContains('south', $folders);
    }

    #[Test]
    public function search_through_a_search_index_only_finds_allowed_files()
    {
        config([
            'statamic.search.indexes.assets' => [
                'driver' => 'local',
                'searchables' => ['assets:assets'],
                'fields' => ['basename', 'path'],
            ],
            'statamic.search.drivers.local.path' => storage_path('framework/testing/search'),
        ]);

        AssetContainer::find('assets')->searchIndex('assets')->save();
        Search::index('assets')->update();

        $found = collect(
            $this->actingAs($this->editor)->getJson($this->cp('assets/browse/search/assets').'?search=txt')->assertOk()->json('data')
        )->pluck('path');

        $this->assertContains('north/a.txt', $found);
        $this->assertContains('shared/logo.txt', $found);
        $this->assertNotContains('south/secret.txt', $found);
        $this->assertNotContains('a1/f.txt', $found);
        $this->assertNotContains('root.txt', $found);
    }
}
