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
            ['roles' => ['archivist'], 'container' => 'assets', 'folder' => 'north/archive', 'access' => 'view'],
        ]);

        $this->editor = $this->user('editor@example.com', ['editor']);
    }

    private function download($user, string $folder)
    {
        return $this->actingAs($user)->postJson($this->cp('assets/browse/folders/assets/actions'), [
            'action' => 'download_asset_folder',
            'selections' => [$folder],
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

    #[Test]
    public function folder_paths_that_point_elsewhere_are_refused()
    {
        $this->download($this->editor, 'north/sub/../private')->assertForbidden();
        $this->download($this->editor, 'north//private')->assertForbidden();
    }
}

/**
 * A folder policy like one a site might add: anyone may view any folder.
 */
class OpenFolderPolicy
{
    public function view($user, $folder): bool
    {
        return true;
    }

    public function move($user, $folder): bool
    {
        return true;
    }

    public function rename($user, $folder): bool
    {
        return true;
    }

    public function delete($user, $folder): bool
    {
        return true;
    }
}
