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
 * "north/archive" view only). Across roles and groups, the most generous wins.
 */
class FolderAccess
{
    /**
     * container => grant ("role:editor", "group:north") => folder => level
     *
     * @var array<string, array<string, array<string, int>>>
     */
    private array $grants = [];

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

            foreach ($sources as $source) {
                foreach ($this->expand($rule['folder']) as $folder) {
                    $current = $this->grants[$rule['container']][$source][$folder] ?? null;
                    $this->grants[$rule['container']][$source][$folder] = max($current ?? Rules::HIDDEN, $rule['access']);
                }
            }
        }
    }

    public static function for($user = null): self
    {
        $user = $user ? User::fromUser($user) : User::current();

        return Rules::cache()->once('access.'.($user?->id() ?? 'guest'), fn () => new self($user));
    }

    public function exempt(): bool
    {
        return ! $this->user
            || $this->user->isSuper()
            || $this->user->hasPermission('configure asset containers');
    }

    public function restricts(string $container): bool
    {
        return ! $this->exempt() && ! empty($this->grants[$container]);
    }

    public function level(string $container, ?string $folder): int
    {
        if (! $this->restricts($container)) {
            return Rules::FULL;
        }

        $folder = Rules::normalize($folder);
        $best = Rules::HIDDEN;

        foreach ($this->grants[$container] as $folders) {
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

    public function canSee(string $container, ?string $folder): bool
    {
        return $this->level($container, $folder) >= Rules::VIEW;
    }

    public function canChange(string $container, ?string $folder): bool
    {
        return $this->level($container, $folder) === Rules::FULL;
    }

    /**
     * A folder may be opened if its files may be seen, or if it is on the way
     * to a folder whose files may be seen (it then only shows that way down).
     */
    public function canOpen(string $container, ?string $folder): bool
    {
        if ($this->canSee($container, $folder)) {
            return true;
        }

        $folder = Rules::normalize($folder);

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
    public function canChangeFolder(string $container, ?string $folder): bool
    {
        $folder = Rules::normalize($folder);

        if ($folder === '') {
            return ! $this->restricts($container);
        }

        $parent = Rules::normalize(dirname($folder));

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
            $folders = collect(AssetContainer::find($container)?->folders() ?? [])
                ->map(fn ($folder) => Rules::normalize($folder))
                ->prepend('')
                ->unique();

            return $folders
                ->filter(fn ($folder) => $this->canSee($container, $folder))
                ->map(fn ($folder) => $folder === '' ? '/' : $folder)
                ->values()
                ->all();
        });
    }

    /**
     * Folders the user may put files into, for the Move dialog.
     */
    public function changeableFolders(string $container): array
    {
        $folders = collect(AssetContainer::find($container)?->folders() ?? [])
            ->map(fn ($folder) => Rules::normalize($folder))
            ->prepend('')
            ->unique();

        return $folders
            ->filter(fn ($folder) => $this->canChange($container, $folder))
            ->values()
            ->all();
    }

    private function covers(string $path, string $folder): bool
    {
        return $path === '' || $folder === $path || str_starts_with($folder, $path.'/');
    }

    /**
     * "{site}" in a rule's folder stands for each site the user may work in.
     *
     * @return string[]
     */
    private function expand(string $folder): array
    {
        if (! str_contains($folder, '{site}')) {
            return [$folder];
        }

        return Site::all()
            ->filter(fn ($site) => ! Site::multiEnabled() || $this->user->hasPermission("access {$site->handle()} site"))
            ->map(fn ($site) => Rules::normalize(str_replace('{site}', $site->handle(), $folder)))
            ->values()
            ->all();
    }
}
