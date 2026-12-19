<?php

namespace KareliaLabs\FolderPermissions;

use Statamic\Facades\Addon;
use Statamic\Facades\Blink;

/**
 * The folder rules saved in the Control Panel (Tools > Addons > Folder Permissions).
 *
 * Each rule says: these roles and/or user groups get this access to this folder
 * (and everything inside it) in this asset container.
 */
class Rules
{
    public const PACKAGE = 'karelialabs/statamic-folder-permissions';

    public const HIDDEN = 0;

    public const VIEW = 1;

    public const FULL = 2;

    public const LEVELS = [
        'hidden' => self::HIDDEN,
        'view' => self::VIEW,
        'full' => self::FULL,
    ];

    /**
     * @return array<int, array{roles: string[], groups: string[], container: string, folder: string, access: int}>
     */
    public static function all(): array
    {
        return static::cache()->once('rules', function () {
            return collect(static::raw())
                ->map(fn ($rule) => static::clean($rule))
                ->filter()
                ->values()
                ->all();
        });
    }

    /**
     * Rules and each user's resolved access are worked out once per request.
     */
    public static function cache()
    {
        return Blink::store('karelia-folder-permissions');
    }

    public static function flush(): void
    {
        static::cache()->flush();
    }

    /**
     * A folder path the way the disk resolves it: no leading, trailing or
     * repeated slashes and no "." segments. The container's top level is an
     * empty string. ".." is left in place for the middleware to refuse.
     */
    public static function normalize($folder): string
    {
        $parts = [];

        foreach (explode('/', str_replace('\\', '/', trim((string) $folder))) as $part) {
            if ($part !== '' && $part !== '.') {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    /**
     * The form rules and paths are compared in. Case is ignored, so a rule for
     * "north/archive" also covers "North/Archive" on disks that do not tell
     * them apart.
     */
    public static function key($folder): string
    {
        return mb_strtolower(static::normalize($folder));
    }

    protected static function raw(): array
    {
        try {
            $rules = Addon::get(static::PACKAGE)?->settings()?->get('rules');
        } catch (\Throwable) {
            $rules = null;
        }

        return is_array($rules) ? $rules : [];
    }

    protected static function clean($rule): ?array
    {
        if (! is_array($rule) || ($rule['enabled'] ?? true) === false) {
            return null;
        }

        $container = $rule['container'] ?? null;
        $container = is_array($container) ? ($container[0] ?? null) : $container;

        $roles = array_values(array_filter((array) ($rule['roles'] ?? []), 'is_string'));
        $groups = array_values(array_filter((array) ($rule['groups'] ?? []), 'is_string'));

        if (! is_string($container) || $container === '' || (! $roles && ! $groups)) {
            return null;
        }

        $access = static::LEVELS[$rule['access'] ?? 'full'] ?? null;

        if ($access === null) {
            return null;
        }

        return [
            'roles' => $roles,
            'groups' => $groups,
            'container' => $container,
            'folder' => static::normalize($rule['folder'] ?? ''),
            'access' => $access,
        ];
    }
}
