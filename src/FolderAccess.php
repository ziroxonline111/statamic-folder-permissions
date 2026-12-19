<?php

namespace KareliaLabs\FolderPermissions;

use Statamic\Contracts\Auth\User as UserContract;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Site;
use Statamic\Facades\User;

/**
 * What one user may do in each asset folder.
 *
 * A user is restricted in a container as soon as one of their roles or user
 * groups has a rule for it. They then see only the folders their rules allow.
 * Super admins and users who may configure asset containers are never restricted.
 *
 * Inside one role or group, the most specific rule wins ("north" full, but
 * "north/archive" view only). When several of the user's roles and groups have
 * rules for a container, the most generous of their results counts. Roles and
 * groups without rules for that container add nothing there.
 *
 * When the rules cannot be read, every user who is not exempt is restricted
 * in every container and may open nothing, until the rules are fixed.
 *
 * Rules only ever take access away. What a user may do in a folder they can
 * reach is still decided by Statamic's own permissions.
 */
class FolderAccess
{
    /**
     * container => role or group => folder key => level
     *
     * @var array<string, array<string, array<string, int>>>
     */
    private array $grants = [];

    /** The rules that apply to this user, for the overview page. */
    private array $matched = [];

    private function __construct(private ?UserContract $user)
    {
        if ($this->exempt()) {
            return;
        }

        foreach (Rules::all() as $rule) {
            $sources = array_merge(
                array_map(fn ($role) => "role:{$role}", array_filter($rule['roles'], fn ($role) => $this->user->hasRole($role))),
                array_map(fn ($group) => "group:{$group}", array_filter($rule['groups'], fn ($group) => $this->user->isInGroup($group))),
            );

            if ($sources) {
                $this->matched[] = $rule + ['through' => $sources];
            }

            foreach ($sources as $source) {
                foreach ($this->expand($rule['folder']) as $folder) {
                    $key = Rules::key($folder);
                    $current = $this->grants[$rule['container']][$source][$key] ?? Rules::HIDDEN;
                    $this->grants[$rule['container']][$source][$key] = max($current, $rule['access']);
                }
            }
        }
    }

    public static function for($user = null): self
    {
        $user = $user ? User::fromUser($user) : User::current();

        return Rules::cache()->once('access.'.($user?->id() ?? 'guest'), fn () => new self($user));
    }

    /**
     * Access for someone other than the signed-in user, for the overview
     * page. Worked out fresh every time.
     */
    public static function preview(UserContract $user): self
    {
        return new self($user);
    }

    public function exempt(): bool
    {
        return ! $this->user
            || $this->user->isSuper()
            || $this->user->hasPermission('configure asset containers');
    }

    /**
     * Whether everything is closed to this user because the rules cannot be read.
     */
    public function locked(): bool
    {
        return ! $this->exempt() && Rules::unreadable();
    }

    public function restricts(?string $container): bool
    {
        return $container !== null && ! $this->exempt()
            && (! empty($this->grants[$container]) || Rules::unreadable());
    }

    public function level(?string $container, $folder): int
    {
        if (! $this->restricts($container)) {
            return Rules::FULL;
        }

        $folder = Rules::key($folder);
        $best = Rules::HIDDEN;

        foreach ($this->grants[$container] ?? [] as $folders) {
            $length = -1;
            $level = null;

            foreach ($folders as $path => $access) {
                $path = (string) $path;

                if (! $this->covers($path, $folder)) {
                    continue;
                }

                if (strlen($path) > $length) {
                    $length = strlen($path);
                    $level = $access;
                } elseif (strlen($path) === $length) {
                    $level = max($level, $access);
                }
            }

            if ($level !== null) {
                $best = max($best, $level);
            }
        }

        return $best;
    }

    public function canSee(?string $container, $folder): bool
    {
        return $this->level($container, $folder) >= Rules::VIEW;
    }

    public function canChange(?string $container, $folder): bool
    {
        return $this->level($container, $folder) === Rules::FULL;
    }

    /**
     * Whether the files in a folder and in every folder inside it may be seen,
     * as downloading a whole folder needs.
     */
    public function canSeeAll(?string $container, $folder): bool
    {
        if (! $this->restricts($container)) {
            return true;
        }

        $folder = Rules::normalize($folder);

        if (! $this->canSee($container, $folder)) {
            return false;
        }

        foreach (AssetContainer::find($container)?->folders($folder === '' ? '/' : $folder, true) ?? [] as $path) {
            if (! $this->canSee($container, $path)) {
                return false;
            }
        }

        return true;
    }

    /**
     * A folder may be opened if its files may be seen, or if it is on the way
     * to a folder whose files may be seen (it then only shows that way down).
     */
    public function canOpen(?string $container, $folder): bool
    {
        if ($this->canSee($container, $folder)) {
            return true;
        }

        $folder = Rules::key($folder);

        foreach ($this->grants[$container] ?? [] as $folders) {
            foreach ($folders as $path => $access) {
                $path = (string) $path;

                if ($path !== $folder && $this->covers($folder, $path) && $this->canSee($container, $path)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Whether a folder itself may be renamed, moved or deleted: it takes full
     * access to the folder and to the folder it is in, so nobody can rename or
     * delete the folder their own rule is about.
     */
    public function canChangeFolder(?string $container, $folder): bool
    {
        $folder = Rules::normalize($folder);

        if ($folder === '') {
            return ! $this->restricts($container);
        }

        $parent = str_contains($folder, '/') ? substr($folder, 0, strrpos($folder, '/')) : '';

        return $this->canChange($container, $folder) && $this->canChange($container, $parent);
    }

    /**
     * Every folder in the container whose files may be seen, written the way
     * Statamic stores an asset's folder ("/" for the top level). Null when the
     * user is not restricted in the container.
     */
    public function visibleFolders(string $container): ?array
    {
        if (! $this->restricts($container)) {
            return null;
        }

        return Rules::cache()->once("visible.{$this->user->id()}.{$container}", function () use ($container) {
            return collect(AssetContainer::find($container)?->folders() ?? [])
                ->map(fn ($folder) => Rules::normalize($folder))
                ->prepend('')
                ->unique()
                ->filter(fn ($folder) => $this->canSee($container, $folder))
                ->map(fn ($folder) => $folder === '' ? '/' : $folder)
                ->values()
                ->all();
        });
    }

    /**
     * @return array<int, array{roles: string[], groups: string[], container: string, folder: string, access: int, through: string[]}>
     */
    public function matchedRules(): array
    {
        return $this->matched;
    }

    /**
     * Every folder in a container with what this user may do there: "full",
     * "view", "path" (listed only as the way to a folder they may see) or
     * "hidden". Parents come before their children.
     *
     * @return array<int, array{path: string, name: string, depth: int, access: string}>
     */
    public function overview(string $container, int $limit = 1000): array
    {
        $folders = collect(AssetContainer::find($container)?->folders() ?? [])
            ->map(fn ($folder) => Rules::normalize($folder))
            ->filter()
            ->unique()
            ->sort(function ($a, $b) {
                $a = explode('/', $a);
                $b = explode('/', $b);

                foreach ($a as $i => $part) {
                    if (! isset($b[$i])) {
                        return 1;
                    }

                    if ($order = strnatcasecmp($part, $b[$i])) {
                        return $order;
                    }
                }

                return count($a) <=> count($b);
            })
            ->prepend('')
            ->take($limit);

        return $folders->map(function ($folder) use ($container) {
            $level = $this->level($container, $folder);

            return [
                'path' => $folder,
                'name' => $folder === '' ? '' : basename($folder),
                'depth' => $folder === '' ? 0 : substr_count($folder, '/') + 1,
                'access' => match (true) {
                    $level === Rules::FULL => 'full',
                    $level === Rules::VIEW => 'view',
                    $this->canOpen($container, $folder) => 'path',
                    default => 'hidden',
                },
            ];
        })->values()->all();
    }

    private function covers(string $path, string $folder): bool
    {
        return $path === '' || $folder === $path || str_starts_with($folder, $path.'/');
    }

    /**
     * "{site}" in a rule's folder stands for each site the user may work in,
     * by Statamic's own rule for sites.
     *
     * @return string[]
     */
    private function expand(string $folder): array
    {
        if (! str_contains($folder, '{site}')) {
            return [$folder];
        }

        return Site::all()
            ->filter(fn ($site) => $this->user->can('view', $site))
            ->map(fn ($site) => str_replace('{site}', $site->handle(), $folder))
            ->values()
            ->all();
    }
}
