<?php

namespace KareliaLabs\FolderPermissions\Tests;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Assets\AssetFolder;

/**
 * Downloading a folder zips it with everything inside it. Statamic 6 refuses
 * that for everyone today, but a site or another addon may allow it with its
 * own folder policy, so the rules must hold here too.
 */
class FolderDownloadTest extends TestCase
{
    private $editor;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::disk('assets')->put('north/private/p.txt', 'private');
        Storage::disk('assets')->put('north/sub-old/hidden/h.txt', 'hidden');

        // Laravel finds Statamic's own folder policy by name before it looks at
        // the contract, so a site's policy is registered for the class itself.
        Gate::policy(AssetFolder::class, OpenFolderPolicy::class);

        $this->role('editor', $this->allAssetPermissions());
        $this->role('archivist', $this->allAssetPermissions());
        $this->role('plain', $this->allAssetPermissions());

        $this->rules([
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'north', 'access' => 'full'],
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'north/private', 'access' => 'hidden'],
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'shared', 'access' => 'view'],
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'north/sub-old/hidden', 'access' => 'hidden'],
            ['roles' => ['archivist'], 'container' => 'assets', 'folder' => 'north/archive', 'access' => 'view'],
        ]);

        $this->editor = $this->user('editor@example.com', ['editor']);
    }

    private function download($user, string|array $folders)
    {
        return $this->actingAs($user)->postJson($this->cp('assets/browse/folders/assets/actions'), [
            'action' => 'download_asset_folder',
            'selections' => (array) $folders,
            'context' => ['container' => 'assets'],
            'values' => [],
        ]);
    }

    private function canView($user, string $folder): bool
    {
        return $user->can('view', AssetFolder::find("assets::{$folder}"));
    }

    #[Test]
    public function a_folder_with_a_hidden_folder_inside_cannot_be_downloaded()
    {
        $this->assertFalse($this->canView($this->editor, 'north'));
        $this->download($this->editor, 'north')->assertForbidden();
    }

    #[Test]
    public function hidden_folders_cannot_be_downloaded()
    {
        $this->assertFalse($this->canView($this->editor, 'south'));
        $this->assertFalse($this->canView($this->editor, 'north/private'));

        $this->download($this->editor, 'south')->assertForbidden();
        $this->download($this->editor, 'north/private')->assertForbidden();
    }

    #[Test]
    public function a_folder_on_the_way_to_another_cannot_be_downloaded()
    {
        $archivist = $this->user('archivist@example.com', ['archivist']);

        // "north" is only listed as the way to north/archive: its own files stay hidden.
        $this->assertFalse($this->canView($archivist, 'north'));
        $this->download($archivist, 'north')->assertForbidden();

        $this->assertTrue($this->canView($archivist, 'north/archive'));
        $this->download($archivist, 'north/archive')->assertOk();
    }

    #[Test]
    public function folders_whose_files_may_all_be_seen_can_be_downloaded()
    {
        $this->assertTrue($this->canView($this->editor, 'north/sub'));
        $this->assertTrue($this->canView($this->editor, 'shared'));

        $this->download($this->editor, 'north/sub')->assertOk();
        $this->download($this->editor, 'shared')->assertOk();
    }

    #[Test]
    public function people_without_rules_and_super_admins_are_left_to_the_policy()
    {
        $plain = $this->user('plain@example.com', ['plain']);

        $this->assertTrue($this->canView($plain, 'north'));
        $this->assertTrue($this->canView($this->super(), 'north'));
        $this->download($plain, 'north')->assertOk();
    }

    /**
     * @return string[] the names of the files in a downloaded zip
     */
    private function filesInZip($response): array
    {
        // The zip sends its own HTTP headers, which PHP refuses with a warning
        // once anything has been printed, as old packages' notices are.
        set_error_handler(fn ($level, $message) => str_contains($message, 'Cannot modify header information'), E_WARNING);

        try {
            $content = $response->streamedContent();
        } finally {
            restore_error_handler();
        }

        $file = tempnam(sys_get_temp_dir(), 'karelia-fp-');
        file_put_contents($file, $content);

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($file) === true, 'The download is not a zip.');

        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }

        $zip->close();
        unlink($file);
        sort($names);

        return $names;
    }

    #[Test]
    public function the_zip_holds_the_folder_and_nothing_else()
    {
        // north/sub-old starts like north/sub, but is not inside it.
        $this->assertSame(['x.txt'], $this->filesInZip($this->download($this->editor, 'north/sub')->assertOk()));
    }

    #[Test]
    public function a_folder_written_in_other_letters_cannot_be_downloaded()
    {
        // Statamic would zip north/private too: it finds a folder's files ignoring letter case.
        foreach (['NORTH', 'North', 'north/SUB', 'north/sub/'] as $folder) {
            $this->assertFalse($this->canView($this->editor, $folder), $folder);
            $this->download($this->editor, $folder)->assertForbidden();
        }
    }

    #[Test]
    public function the_top_level_and_several_folders_at_once_are_checked_too()
    {
        $this->assertFalse($this->canView($this->editor, '/'));
        $this->download($this->editor, '/')->assertForbidden();
        $this->download($this->editor, ['north/sub', 'north/private'])->assertForbidden();
        $this->download($this->editor, ['north/sub', 'shared'])->assertOk();
    }

    #[Test]
    public function folder_paths_that_point_elsewhere_are_refused()
    {
        $this->download($this->editor, 'north/sub/../private')->assertForbidden();
        $this->download($this->editor, 'north//private')->assertForbidden();
    }
}
