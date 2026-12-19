<?php

namespace KareliaLabs\FolderPermissions\Tests;

use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use KareliaLabs\FolderPermissions\Rules;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Addon;
use Statamic\Facades\Asset;

/**
 * When the rules cannot be read, nothing is guessed: every asset folder is
 * closed to everyone who is not exempt, until the rules are fixed. A merge
 * conflict left in the settings file must never open every folder.
 */
class UnreadableRulesTest extends TestCase
{
    private const LOCKED = 'Folder Permissions cannot read its rules, so asset folders are closed for now. Please tell your site administrator.';

    private $editor;

    /** Someone whose roles have no rules at all. */
    private $author;

    protected function setUp(): void
    {
        parent::setUp();

        $this->role('editor', $this->allAssetPermissions());
        $this->role('author', $this->allAssetPermissions());
        $this->role('manager', ['configure asset containers']);

        $this->rules([
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'north', 'access' => 'full'],
        ]);

        $this->editor = $this->user('editor@example.com', ['editor']);
        $this->author = $this->user('author@example.com', ['author']);
    }

    private function settingsFile(): string
    {
        return resource_path('addons/'.Addon::get(Rules::PACKAGE)->slug().'.yaml');
    }

    private function leaveAMergeConflict(): void
    {
        File::put($this->settingsFile(), File::get($this->settingsFile())."<<<<<<< HEAD\nrules: [\n=======\n>>>>>>> branch\n");
        Rules::flush();
    }

    private function writeSettings(string $yaml): void
    {
        File::put($this->settingsFile(), $yaml);
        Rules::flush();
    }

    private function browse($user, string $folder = '')
    {
        return $this->actingAs($user)->getJson($this->cp(rtrim('assets/browse/folders/assets/'.$folder, '/')));
    }

    #[Test]
    public function a_settings_file_that_does_not_parse_closes_every_folder()
    {
        $this->browse($this->editor, 'north')->assertOk();
        $this->browse($this->editor, 'south')->assertForbidden();
        $this->browse($this->author, 'south')->assertOk();

        $this->leaveAMergeConflict();

        $this->assertTrue(Rules::unreadable());
        $this->assertSame([], Rules::all());

        $this->browse($this->editor, 'north')->assertForbidden()->assertJsonPath('message', self::LOCKED);
        $this->browse($this->editor, 'south')->assertForbidden();
        $this->browse($this->editor)->assertForbidden();
        $this->actingAs($this->editor)->getJson(cp_route('assets.show', $this->encoded('south/secret.txt')))->assertForbidden();
        $this->actingAs($this->editor)->getJson(cp_route('assets.show', $this->encoded('north/a.txt')))->assertForbidden();

        // Which containers had rules cannot be known, so everyone who is not
        // exempt is closed out, also people whose roles had no rules.
        $this->browse($this->author, 'south')->assertForbidden();
        $this->assertFalse($this->author->can('view', Asset::find('assets::root.txt')));
    }

    #[Test]
    public function super_admins_and_container_managers_keep_working_and_can_fix_it()
    {
        $this->leaveAMergeConflict();

        $this->browse($this->super(), 'south')->assertOk();
        $this->browse($this->user('manager@example.com', ['manager']), 'south')->assertOk();
    }

    #[Test]
    public function the_error_goes_to_the_site_log()
    {
        Exceptions::fake();

        $this->leaveAMergeConflict();
        $this->assertTrue(Rules::unreadable());
        Exceptions::assertReported(\Statamic\Yaml\ParseException::class);

        $this->writeSettings("rules: oops\n");
        $this->assertTrue(Rules::unreadable());
        Exceptions::assertReported(fn (\UnexpectedValueException $e) => str_contains($e->getMessage(), 'The rules are not a list.'));
    }

    #[Test]
    public function the_overview_says_the_rules_cannot_be_read_and_where_they_are()
    {
        $this->leaveAMergeConflict();

        $this->actingAs($this->super())
            ->get($this->cp('folder-permissions'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('problem', fn ($problem) => is_string($problem) && $problem !== '')
                ->where('rulesFile', 'resources/addons/statamic-folder-permissions.yaml')
                ->where('ruleCount', 0)
            );

        // Checking a role shows what it gets right now: nothing.
        $response = $this->actingAs($this->super())
            ->postJson($this->cp('folder-permissions/check'), ['subject' => 'role:author'])
            ->assertOk();

        $this->assertTrue($response->json('containers.0.restricted'));
        $this->assertSame(['hidden'], collect($response->json('containers.0.folders'))->pluck('access')->unique()->values()->all());
    }

    #[Test]
    public function rules_that_are_not_a_list_close_every_folder()
    {
        $this->writeSettings("rules: oops\n");

        $this->assertSame('The rules are not a list.', Rules::problem());
        $this->browse($this->editor, 'north')->assertForbidden();
        $this->browse($this->author, 'south')->assertForbidden();
    }

    #[Test]
    public function a_rule_that_cannot_be_read_closes_every_folder()
    {
        foreach ([
            '  - just some text',
            "  - roles: [editor]\n    folder: south\n    access: hidden",
            "  - roles: [editor]\n    container: assets\n    folder: [south]\n    access: hidden",
            "  - roles: [[editor]]\n    container: assets\n    folder: south\n    access: hidden",
        ] as $second) {
            $this->writeSettings("rules:\n  - roles: [editor]\n    container: assets\n    folder: north\n    access: full\n{$second}\n");

            $this->assertSame('Rule 2 could not be read.', Rules::problem(), $second);
            $this->browse($this->editor, 'north')->assertForbidden();
        }
    }

    #[Test]
    public function an_empty_rules_list_and_a_missing_file_mean_no_rules()
    {
        $this->writeSettings("rules: []\n");
        $this->assertFalse(Rules::unreadable());
        $this->browse($this->editor, 'south')->assertOk();

        File::delete($this->settingsFile());
        Rules::flush();

        $this->assertFalse(Rules::unreadable());
        $this->assertNull(Rules::file());
        $this->browse($this->editor, 'south')->assertOk();
    }

    #[Test]
    public function everything_opens_again_once_the_file_is_fixed()
    {
        $this->leaveAMergeConflict();
        $this->browse($this->editor, 'north')->assertForbidden();

        // Fixed by hand: Statamic's settings page cannot open a file that does not parse.
        File::delete($this->settingsFile());

        $this->rules([
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'north', 'access' => 'full'],
        ]);

        $this->browse($this->editor, 'north')->assertOk();
        $this->browse($this->editor, 'south')->assertForbidden();
        $this->browse($this->author, 'south')->assertOk();
    }
}
