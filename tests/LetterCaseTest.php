<?php

namespace KareliaLabs\FolderPermissions\Tests;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use KareliaLabs\FolderPermissions\Tests\Support\CaseSensitiveDisk;
use League\Flysystem\Filesystem;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Assets\AssetFolder;
use Statamic\Facades\AssetContainer;

/**
 * Statamic finds the files of a folder while ignoring letter case. Deleting,
 * moving, renaming or downloading a folder must not reach files in another
 * folder whose name only looks alike, on a disk that tells them apart.
 *
 * The person here may do everything except open two "private" folders, as in
 * the README's recipe for hiding one folder.
 */
class LetterCaseTest extends TestCase
{
    /** "ſ", the long s, which matches "s" when letter case is ignored. */
    private const LONG_S = "\u{017F}";

    private $editor;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::extend('case-sensitive', function ($app, $config) {
            $adapter = new CaseSensitiveDisk;

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });

        config(['filesystems.disks.linux' => ['driver' => 'case-sensitive']]);

        foreach ([
            'north/a.txt',
            'North/private/p.txt',
            'south/private/s.txt',
            self::LONG_S.'outh/x.txt',
            'west/w.txt',
        ] as $path) {
            Storage::disk('linux')->put($path, 'Karelia '.$path);
        }

        AssetContainer::make('linux')->disk('linux')->title('Linux')->save();

        $this->role('editor', $this->allAssetPermissions('linux'));
        $this->rules([
            ['roles' => ['editor'], 'container' => 'linux', 'folder' => '', 'access' => 'full'],
            ['roles' => ['editor'], 'container' => 'linux', 'folder' => 'north/private', 'access' => 'hidden'],
            ['roles' => ['editor'], 'container' => 'linux', 'folder' => 'south/private', 'access' => 'hidden'],
        ]);

        $this->editor = $this->user('editor@example.com', ['editor']);
    }

    private function folderAction(string $action, string $folder, array $values = [])
    {
        return $this->actingAs($this->editor)->postJson(cp_route('assets.folders.actions.run', 'linux'), [
            'action' => $action,
            'selections' => [$folder],
            'values' => $values,
            'context' => ['container' => 'linux'],
        ]);
    }

    private function assertNothingHiddenWasTouched(): void
    {
        Storage::disk('linux')->assertExists('North/private/p.txt');
        Storage::disk('linux')->assertExists('south/private/s.txt');
        Storage::disk('linux')->assertExists('north/a.txt');
    }

    #[Test]
    public function a_folder_next_to_a_hidden_one_with_the_same_name_in_other_letters_keeps_it_safe()
    {
        // Statamic deletes, moves and renames every file whose path starts with
        // "north/" in any letter case, so this would reach North/private.
        foreach ([
            ['delete', []],
            ['rename_asset_folder', ['name' => 'renamed']],
            ['move_asset_folder', ['folder' => 'west']],
        ] as [$action, $values]) {
            $this->folderAction($action, 'north', $values)->assertForbidden();
        }

        $this->assertNothingHiddenWasTouched();
    }

    #[Test]
    public function a_folder_written_in_other_letters_than_it_has_is_refused()
    {
        foreach (['NORTH', 'north/', 'WEST'] as $folder) {
            $this->folderAction('delete', $folder)->assertForbidden();
        }

        $this->assertNothingHiddenWasTouched();
        Storage::disk('linux')->assertExists('west/w.txt');
    }

    #[Test]
    public function a_letter_that_matches_another_one_cannot_reach_a_hidden_folder()
    {
        $this->folderAction('delete', self::LONG_S.'outh')->assertForbidden();
        $this->folderAction('rename_asset_folder', self::LONG_S.'outh', ['name' => 'renamed'])->assertForbidden();

        $this->assertNothingHiddenWasTouched();
        Storage::disk('linux')->assertExists(self::LONG_S.'outh/x.txt');
    }

    #[Test]
    public function none_of_these_folders_can_be_downloaded()
    {
        Gate::policy(AssetFolder::class, OpenFolderPolicy::class);

        foreach (['north', 'NORTH', self::LONG_S.'outh', '/'] as $folder) {
            $this->folderAction('download_asset_folder', $folder)->assertForbidden();
        }

        $this->folderAction('download_asset_folder', 'west')->assertOk();
    }

    #[Test]
    public function a_folder_whose_name_is_the_same_number_cannot_take_a_hidden_folder_along()
    {
        // Statamic lists the folders below "02024" by comparing names as
        // numbers, so moving or renaming it would also move "2024/contracts".
        Storage::disk('linux')->put('2024/contracts/salary.txt', 'Karelia');
        Storage::disk('linux')->put('02024/x.txt', 'Karelia');
        $this->rules([
            ['roles' => ['editor'], 'container' => 'linux', 'folder' => '', 'access' => 'full'],
            ['roles' => ['editor'], 'container' => 'linux', 'folder' => '2024/contracts', 'access' => 'hidden'],
        ]);

        $this->folderAction('rename_asset_folder', '02024', ['name' => 'loot'])->assertForbidden();
        $this->folderAction('move_asset_folder', '02024', ['folder' => 'west'])->assertForbidden();

        Storage::disk('linux')->assertExists('2024/contracts/salary.txt');
        Storage::disk('linux')->assertMissing('loot/contracts/salary.txt');
        Storage::disk('linux')->assertMissing('west/02024/contracts/salary.txt');
    }

    #[Test]
    public function a_year_folder_keeps_its_actions_and_can_be_downloaded()
    {
        // Statamic hands a top-level folder named "2024" over as a number.
        Storage::disk('linux')->put('2024/a.txt', 'Karelia');
        Gate::policy(AssetFolder::class, OpenFolderPolicy::class);

        $folders = $this->actingAs($this->editor)
            ->getJson($this->cp('assets/browse/folders/linux'))
            ->assertOk()
            ->json('meta.folder.folders');
        $year = collect($folders)->first(fn ($folder) => (string) $folder['path'] === '2024');

        $this->assertNotNull($year);
        $this->assertContains('delete', collect($year['actions'])->pluck('handle')->all());
        $this->assertContains('rename_asset_folder', collect($year['actions'])->pluck('handle')->all());

        $this->actingAs($this->editor)->postJson(cp_route('assets.folders.actions.run', 'linux'), [
            'action' => 'download_asset_folder',
            'selections' => [2024],
            'values' => [],
            'context' => ['container' => 'linux'],
        ])->assertOk();
    }

    #[Test]
    public function a_folder_that_reaches_nothing_hidden_can_still_be_changed()
    {
        $this->folderAction('rename_asset_folder', 'west', ['name' => 'east'])->assertSuccessful();

        Storage::disk('linux')->assertExists('east/w.txt');
        Storage::disk('linux')->assertMissing('west/w.txt');
        $this->assertNothingHiddenWasTouched();
    }
}
