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
    public function the_same_error_is_logged_once_and_not_on_every_request()
    {
        Exceptions::fake();

        $this->leaveAMergeConflict();

        // Every request reads the rules again: each one starts with an empty request cache.
        foreach (range(1, 5) as $request) {
            Rules::flush();
            $this->assertTrue(Rules::unreadable());
        }

        Exceptions::assertReportedCount(1);

        // A different problem is logged too.
        $this->writeSettings("rules: oops\n");
        $this->assertTrue(Rules::unreadable());
        Exceptions::assertReportedCount(2);
    }

    #[Test]
    public function the_error_shown_to_managers_says_where_not_how_the_server_is_laid_out()
    {
        $this->leaveAMergeConflict();
        $this->assertMatchesRegularExpression('/^Line \d+ of the rules file is not valid YAML\.$/', Rules::problem());

        $this->writeSettings("just some text\n");
        $this->assertSame('Line 1 of the rules file is not valid YAML.', Rules::problem());

        // Statamic fails on a file with only a comment in it, with an error that
        // names the server's folders. Managers get a plain sentence; the log has the rest.
        $this->writeSettings("# No rules yet\n");
        $this->assertSame('The rules file could not be read.', Rules::problem());
        $this->assertStringNotContainsString(base_path(), Rules::problem());
    }

    #[Test]
    public function an_empty_or_cut_off_file_closes_every_folder()
    {
        // Saving the settings is not one step: a request that reads the file in
        // between finds it empty. That must not open every folder.
        foreach (['', "\n", "  \n\n"] as $yaml) {
            $this->writeSettings($yaml);

            $this->assertSame('The rules file is empty.', Rules::problem(), json_encode($yaml));
            $this->browse($this->author, 'south')->assertForbidden();
        }

        foreach (["rules:\n", "rules: ~\n", "rules: ''\n"] as $yaml) {
            $this->writeSettings($yaml);

            $this->assertSame('The rules are not a list. To have no rules, delete the file or write rules: []', Rules::problem(), $yaml);
            $this->browse($this->author, 'south')->assertForbidden();
        }

        $this->writeSettings("rules:\n  - roles: [editor]\n    container: assets\n    folder: north\n    access: full\n  -\n");
        $this->assertSame('Rule 2 could not be read.', Rules::problem());
    }

    #[Test]
    public function a_file_without_its_rules_line_closes_every_folder()
    {
        // The rules without the "rules:" line above them.
        $this->writeSettings("- roles: [editor]\n  container: assets\n  folder: north\n  access: full\n");
        $this->assertSame('The rules file is a list. The line rules: may be missing at the top.', Rules::problem());
        $this->browse($this->author, 'south')->assertForbidden();

        // A typing mistake in "rules".
        $this->writeSettings("rule:\n  - roles: [editor]\n    container: assets\n    folder: north\n    access: full\n");
        $this->assertSame('The rules file has "rule", which is not a setting of Folder Permissions.', Rules::problem());
        $this->browse($this->author, 'south')->assertForbidden();
    }

    #[Test]
    public function a_misspelled_setting_in_a_rule_closes_every_folder()
    {
        foreach ([
            'fodler: north' => 'Rule 1 has "fodler", which is not a setting of a rule.',
            'acces: hidden' => 'Rule 1 has "acces", which is not a setting of a rule.',
            'role: [author]' => 'Rule 1 has "role", which is not a setting of a rule.',
            'access: false' => 'Rule 1: choose Full access, View only or Hidden.',
            'access: 1' => 'Rule 1: choose Full access, View only or Hidden.',
        ] as $line => $message) {
            $this->writeSettings("rules:\n  -\n    roles: [editor]\n    container: assets\n    {$line}\n");
            $this->assertSame($message, Rules::problem(), $line);
            $this->browse($this->author, 'south')->assertForbidden();
        }

        // A rule for nobody would leave its role unrestricted.
        $this->writeSettings("rules:\n  -\n    container: assets\n    folder: north\n    access: hidden\n");
        $this->assertSame('Rule 1 needs at least one role or user group.', Rules::problem());
    }

    #[Test]
    public function rules_are_read_as_written_before_statamic_turns_them_into_text()
    {
        // A folder such as 2024 without quotes, and braces that Statamic would
        // otherwise read as a template and replace.
        $this->writeSettings("rules:\n  -\n    id: a\n    roles: [editor]\n    container: assets\n    folder: 2024\n    access: hidden\n  -\n    roles: [editor]\n    container: assets\n    folder: '{{ x }}'\n");

        $this->assertNull(Rules::problem());
        $this->assertSame(['2024', '{{ x }}'], array_column(Rules::all(), 'folder'));
        $this->assertSame([Rules::HIDDEN, Rules::FULL], array_column(Rules::all(), 'access'));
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

        $this->assertSame('The rules are not a list. To have no rules, delete the file or write rules: []', Rules::problem());
        $this->browse($this->editor, 'north')->assertForbidden();
        $this->browse($this->author, 'south')->assertForbidden();
    }

    #[Test]
    public function a_rule_that_cannot_be_read_closes_every_folder()
    {
        foreach ([
            '  - just some text' => 'Rule 2 could not be read.',
            "  - roles: [editor]\n    folder: south\n    access: hidden" => 'Rule 2 has no asset container.',
            "  - roles: [editor]\n    container: [assets, other]\n    folder: south\n    access: hidden" => 'Rule 2 has no asset container.',
            "  - roles: [editor]\n    container: assets\n    folder: [south]\n    access: hidden" => 'Rule 2 has a folder that is not text.',
            "  - roles: [[editor]]\n    container: assets\n    folder: south\n    access: hidden" => 'Rule 2 lists its roles or user groups in a way that cannot be read.',
        ] as $second => $problem) {
            $this->writeSettings("rules:\n  - roles: [editor]\n    container: assets\n    folder: north\n    access: full\n{$second}\n");

            $this->assertSame($problem, Rules::problem(), $second);
            $this->browse($this->editor, 'north')->assertForbidden();
        }
    }

    #[Test]
    public function an_empty_rules_list_and_a_missing_file_mean_no_rules()
    {
        $this->writeSettings("rules: []\n");
        $this->assertFalse(Rules::unreadable());
        $this->browse($this->editor, 'south')->assertOk();

        // What the settings page saves once every rule is removed.
        $this->writeSettings("{  }\n");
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
        File::put($this->settingsFile(), "rules:\n  - roles: [editor]\n    container: assets\n    folder: north\n    access: full\n");

        // The next request reads the file again. Nothing outside the request remembers the problem.
        Rules::flush();

        $this->browse($this->editor, 'north')->assertOk();
        $this->browse($this->editor, 'south')->assertForbidden();
        $this->browse($this->author, 'south')->assertOk();
    }
}
