<?php

namespace KareliaLabs\FolderPermissions\Tests;

use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Site;
use Statamic\Facades\User;
use Statamic\Facades\UserGroup;

/**
 * Tools > Folder Permissions: the page that shows a role, user group or
 * person every folder they can reach.
 */
class OverviewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->role('editor', $this->allAssetPermissions());
        $this->role('manager', ['configure asset containers']);
        $this->role('people', ['configure asset containers', 'view users']);

        UserGroup::make()->handle('south-team')->title('South team')->save();

        $this->rules([
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'north', 'access' => 'full'],
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'north/archive', 'access' => 'view'],
            ['roles' => ['editor'], 'container' => 'assets', 'folder' => 'shared', 'access' => 'view'],
            ['groups' => ['south-team'], 'container' => 'assets', 'folder' => 'south', 'access' => 'full'],
        ]);
    }

    private function checkUrl(): string
    {
        return $this->cp('folder-permissions/check');
    }

    #[Test]
    public function the_check_takes_the_email_address_in_the_body_so_it_stays_out_of_server_logs()
    {
        $response = $this->actingAs($this->super())
            ->getJson($this->checkUrl().'?'.http_build_query(['email' => 'editor@example.com']));

        $this->assertContains($response->status(), [404, 405]);
    }

    private function levels($response): array
    {
        return collect($response->json('containers.0.folders'))->pluck('access', 'path')->all();
    }

    #[Test]
    public function guests_are_sent_to_the_login()
    {
        $this->get($this->cp('folder-permissions'))->assertRedirect();
    }

    #[Test]
    public function the_page_renders_with_the_roles_and_groups_that_have_rules_first()
    {
        $this->role('author', ['access cp']);

        $this->actingAs($this->super())
            ->get($this->cp('folder-permissions'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('statamic-folder-permissions::Overview')
                ->where('ruleCount', 4)
                ->where('canCheckPeople', true)
                ->where('subjects.0.ruled', true)
                ->where('subjects.1.ruled', true)
                ->where('subjects', fn ($subjects) => collect($subjects)->where('ruled', true)->pluck('value')->sort()->values()->all() === ['group:south-team', 'role:editor'])
            );
    }

    #[Test]
    public function only_people_who_manage_asset_containers_can_open_it()
    {
        $editor = $this->user('editor@example.com', ['editor']);

        $this->actingAs($editor)->postJson($this->checkUrl(), ['subject' => 'role:editor'])->assertForbidden();
        $this->actingAs($editor)->get($this->cp('folder-permissions'))->assertRedirect();

        $manager = $this->user('manager@example.com', ['manager']);

        $this->actingAs($manager)->get($this->cp('folder-permissions'))->assertOk();
        $this->actingAs($manager)->postJson($this->checkUrl(), ['subject' => 'role:editor'])->assertOk();
    }

    #[Test]
    public function the_edit_rules_button_only_shows_for_people_who_may_change_the_rules()
    {
        $this->actingAs($this->user('manager@example.com', ['manager']))
            ->get($this->cp('folder-permissions'))
            ->assertInertia(fn ($page) => $page->where('settingsUrl', null));

        $this->role('rules', ['configure asset containers', 'edit karelialabs/statamic-folder-permissions settings']);

        $this->actingAs($this->user('rules@example.com', ['rules']))
            ->get($this->cp('folder-permissions'))
            ->assertInertia(fn ($page) => $page->where('settingsUrl', fn ($url) => str_ends_with($url, '/addons/statamic-folder-permissions/settings')));
    }

    #[Test]
    public function a_role_shows_every_folder_with_what_it_may_do_there()
    {
        $response = $this->actingAs($this->super())
            ->postJson($this->checkUrl(), ['subject' => 'role:editor'])
            ->assertOk()
            ->assertJsonPath('exempt', false)
            ->assertJsonPath('containers.0.restricted', true);

        $this->assertSame([
            '' => 'path',
            'north' => 'full',
            'north/archive' => 'view',
            'north/sub' => 'full',
            'shared' => 'view',
            'south' => 'hidden',
        ], $this->levels($response));

        $this->assertCount(3, $response->json('rules'));
        $this->assertSame(['Role: Editor'], $response->json('rules.0.through'));
    }

    #[Test]
    public function a_group_shows_its_own_folders()
    {
        $response = $this->actingAs($this->super())
            ->postJson($this->checkUrl(), ['subject' => 'group:south-team'])
            ->assertOk();

        $this->assertSame('full', $this->levels($response)['south']);
        $this->assertSame('hidden', $this->levels($response)['north']);
    }

    #[Test]
    public function a_role_and_a_group_with_the_same_handle_are_both_listed()
    {
        UserGroup::make()->handle('editor')->title('Editor group')->save();

        $this->actingAs($this->super())
            ->get($this->cp('folder-permissions'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('subjects', fn ($subjects) => collect($subjects)->pluck('value')->intersect(['role:editor', 'group:editor'])->count() === 2));
    }

    #[Test]
    public function the_site_placeholder_follows_the_sites_a_role_may_edit()
    {
        config(['statamic.system.multisite' => true]);
        Site::setSites([
            'en' => ['name' => 'English', 'url' => '/', 'locale' => 'en_US'],
            'sv' => ['name' => 'Svenska', 'url' => '/sv/', 'locale' => 'sv_SE'],
        ]);

        Storage::disk('assets')->put('sites/en/e.txt', 'en');
        Storage::disk('assets')->put('sites/sv/s.txt', 'sv');

        $this->role('translator', array_merge($this->allAssetPermissions(), ['access en site']));
        $this->rules([
            ['roles' => ['translator'], 'container' => 'assets', 'folder' => 'sites/{site}', 'access' => 'full'],
        ]);

        $response = $this->actingAs($this->super())
            ->postJson($this->checkUrl(), ['subject' => 'role:translator'])
            ->assertOk();

        $levels = $this->levels($response);

        $this->assertSame('path', $levels['sites']);
        $this->assertSame('full', $levels['sites/en']);
        $this->assertSame('hidden', $levels['sites/sv']);
    }

    #[Test]
    public function a_person_gets_the_most_generous_of_their_roles_and_groups()
    {
        $this->user('both@example.com', ['editor'], ['south-team']);

        $response = $this->actingAs($this->super())
            ->postJson($this->checkUrl(), ['email' => 'both@example.com'])
            ->assertOk();

        $levels = $this->levels($response);

        $this->assertSame('full', $levels['north']);
        $this->assertSame('full', $levels['south']);
        $this->assertSame('view', $levels['shared']);
        $this->assertCount(4, $response->json('rules'));
    }

    #[Test]
    public function super_admins_and_container_managers_are_shown_as_never_restricted()
    {
        $super = $this->super();

        $this->actingAs($super)
            ->postJson($this->checkUrl(), ['email' => 'super@example.com'])
            ->assertOk()
            ->assertJsonPath('exempt', true)
            ->assertJsonPath('super', true);

        $this->actingAs($super)
            ->postJson($this->checkUrl(), ['subject' => 'role:manager'])
            ->assertOk()
            ->assertJsonPath('exempt', true)
            ->assertJsonPath('super', false);
    }

    #[Test]
    public function checking_a_person_needs_permission_to_view_users()
    {
        $this->user('editor@example.com', ['editor']);

        $this->actingAs($this->user('manager@example.com', ['manager']))
            ->postJson($this->checkUrl(), ['email' => 'editor@example.com'])
            ->assertForbidden();

        $this->actingAs($this->user('people@example.com', ['people']))
            ->postJson($this->checkUrl(), ['email' => 'editor@example.com'])
            ->assertOk()
            ->assertJsonPath('containers.0.restricted', true);
    }

    #[Test]
    public function unknown_people_and_roles_get_a_clear_message()
    {
        $super = $this->super();

        $this->actingAs($super)
            ->postJson($this->checkUrl(), ['email' => 'nobody@example.com'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Nobody with that email address was found.');

        $this->actingAs($super)
            ->postJson($this->checkUrl(), ['subject' => 'role:nope'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Choose a role or a user group.');
    }

    #[Test]
    public function checking_a_role_or_group_creates_no_users()
    {
        $super = $this->super();
        $before = User::all()->count();

        $this->actingAs($super)->postJson($this->checkUrl(), ['subject' => 'role:editor'])->assertOk();
        $this->actingAs($super)->postJson($this->checkUrl(), ['subject' => 'group:south-team'])->assertOk();

        $this->assertSame($before, User::all()->count());
    }

    #[Test]
    public function the_overview_matches_what_the_asset_browser_lets_an_editor_open()
    {
        $levels = $this->levels(
            $this->actingAs($this->super())->postJson($this->checkUrl(), ['subject' => 'role:editor'])
        );

        $editor = $this->user('editor@example.com', ['editor']);

        foreach ($levels as $path => $access) {
            $status = $this->actingAs($editor)
                ->getJson($this->cp('assets/browse/folders/assets'.($path === '' ? '' : '/'.$path)))
                ->status();

            $this->assertSame($access === 'hidden' ? 403 : 200, $status, "Folder '{$path}' is {$access} in the overview");
        }
    }
}
