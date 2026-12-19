<?php

namespace KareliaLabs\FolderPermissions\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use KareliaLabs\FolderPermissions\FolderAccess;
use KareliaLabs\FolderPermissions\Rules;
use Statamic\Auth\File\User as StandIn;
use Statamic\Contracts\Auth\User as UserContract;
use Statamic\Facades\Addon;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Statamic\Facades\UserGroup;
use Statamic\Http\Controllers\CP\CpController;

/**
 * Tools > Folder Permissions: pick a role, a user group or a person and see
 * every folder they can reach. Only for people who manage asset containers.
 */
class OverviewController extends CpController
{
    /** At most this many folders per container are listed. */
    public const FOLDER_LIMIT = 1000;

    public function index()
    {
        $this->authorizeManager();

        $rules = Rules::all();
        $addon = Addon::get(Rules::PACKAGE);

        return Inertia::render('statamic-folder-permissions::Overview', [
            'subjects' => $this->subjects($rules),
            'checkUrl' => cp_route('karelia-folder-permissions.check'),
            'settingsUrl' => $addon && User::current()->can('editSettings', $addon) ? $addon->settingsUrl() : null,
            'ruleCount' => count($rules),
            'problem' => Rules::problem(),
            'rulesFile' => Rules::file(),
            'canCheckPeople' => $this->canViewUsers(),
            'pro' => (bool) config('statamic.editions.pro'),
        ]);
    }

    public function check(Request $request)
    {
        $this->authorizeManager();

        $email = trim((string) $request->input('email'));

        if ($email !== '') {
            if (! $this->canViewUsers()) {
                throw new AuthorizationException(__('Checking a person needs permission to view users.'));
            }

            $subject = User::findByEmail($email);
            $missing = __('Nobody with that email address was found.');
        } else {
            $subject = $this->standIn((string) $request->input('subject'));
            $missing = __('Choose a role or a user group.');
        }

        if (! $subject) {
            return response()->json(['message' => $missing], 422);
        }

        $access = FolderAccess::preview($subject);

        return [
            'exempt' => $access->exempt(),
            'super' => $subject->isSuper(),
            'rules' => collect($access->matchedRules())->map(fn ($rule) => [
                'container' => AssetContainer::find($rule['container'])?->title() ?? $rule['container'],
                'folder' => $rule['folder'],
                'access' => array_search($rule['access'], Rules::LEVELS, true),
                'through' => collect($rule['through'])->map(fn ($source) => $this->label($source))->all(),
            ])->all(),
            'containers' => AssetContainer::all()
                ->sortBy(fn ($container) => $container->title())
                ->map(function ($container) use ($access) {
                    $restricted = $access->restricts($container->handle());
                    $folders = $restricted ? $access->overview($container->handle(), self::FOLDER_LIMIT + 1) : [];

                    return [
                        'handle' => $container->handle(),
                        'title' => $container->title(),
                        'restricted' => $restricted,
                        'browseUrl' => cp_route('assets.browse.show', $container->handle()),
                        'folders' => array_slice($folders, 0, self::FOLDER_LIMIT),
                        'truncated' => count($folders) > self::FOLDER_LIMIT,
                    ];
                })
                ->values()
                ->all(),
        ];
    }

    private function subjects(array $rules): array
    {
        $used = collect($rules)->flatMap(fn ($rule) => array_merge(
            array_map(fn ($role) => "role:{$role}", $rule['roles']),
            array_map(fn ($group) => "group:{$group}", $rule['groups']),
        ))->unique()->all();

        $roles = Role::all()->sortBy(fn ($role) => $role->title())->map(fn ($role) => [
            'value' => "role:{$role->handle()}",
            'label' => __('Role').': '.$role->title(),
            'ruled' => in_array("role:{$role->handle()}", $used, true),
        ]);

        $groups = UserGroup::all()->sortBy(fn ($group) => $group->title())->map(fn ($group) => [
            'value' => "group:{$group->handle()}",
            'label' => __('User group').': '.$group->title(),
            'ruled' => in_array("group:{$group->handle()}", $used, true),
        ]);

        // Roles and groups with rules first: those are the ones worth checking.
        // A role and a group may share a handle, so both lists lose their keys.
        return $roles->values()->concat($groups->values())
            ->sortBy(fn ($subject) => $subject['ruled'] ? 0 : 1)
            ->values()
            ->all();
    }

    /**
     * A stand-in who has exactly one role or user group. It only lives in
     * memory, whatever the site stores its users in, so nothing is looked
     * up in or written to a users table.
     */
    private function standIn(string $subject): ?UserContract
    {
        [$type, $handle] = array_pad(explode(':', $subject, 2), 2, '');

        if ($type === 'role' && Role::find($handle)) {
            return (new StandIn)->id('karelia-folder-permissions-role-'.$handle)->assignRole($handle);
        }

        if ($type === 'group' && UserGroup::find($handle)) {
            return (new StandIn)->id('karelia-folder-permissions-group-'.$handle)->addToGroup($handle);
        }

        return null;
    }

    private function label(string $source): string
    {
        [$type, $handle] = explode(':', $source, 2);

        return $type === 'role'
            ? __('Role').': '.(Role::find($handle)?->title() ?? $handle)
            : __('User group').': '.(UserGroup::find($handle)?->title() ?? $handle);
    }

    private function canViewUsers(): bool
    {
        $user = User::current();

        return $user && ($user->isSuper() || $user->hasPermission('view users'));
    }

    private function authorizeManager(): void
    {
        $user = User::current();

        if (! $user || (! $user->isSuper() && ! $user->hasPermission('configure asset containers'))) {
            throw new AuthorizationException(__('Only people who manage asset containers can see folder permissions.'));
        }
    }
}
