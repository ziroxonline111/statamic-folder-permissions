<?php

namespace KareliaLabs\FolderPermissions;

use Illuminate\Support\Facades\File;
use Statamic\Facades\Addon;
use Statamic\Facades\Blink;

/**
 * The folder rules saved in the Control Panel (Tools > Addons > Folder Permissions).
 *
 * Each rule says: these roles and/or user groups get this access to this folder
 * (and everything inside it) in this asset container.
 *
 * The rules are read strictly. When they cannot be read (a settings file that
 * does not parse, or a rule that is not in the form the settings page saves),
 * nothing is guessed: problem() says why, and FolderAccess closes every asset
 * container to everyone who is not exempt until the rules are fixed.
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
        return static::load()['rules'];
    }

    /**
     * Why the rules cannot be read, or null when they can.
     */
    public static function problem(): ?string
    {
        return static::load()['problem'];
    }

    public static function unreadable(): bool
    {
        return static::problem() !== null;
    }

    /**
     * Where the rules are saved, relative to the site, when they are in a file.
     */
    public static function file(): ?string
    {
        $addon = Addon::get(static::PACKAGE);

        if (! $addon || ! File::exists(resource_path("addons/{$addon->slug()}.yaml"))) {
            return null;
        }

        return "resources/addons/{$addon->slug()}.yaml";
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

    /**
     * @return array{rules: array, problem: ?string}
     */
    protected static function load(): array
    {
        return static::cache()->once('rules', function () {
            try {
                $rules = Addon::get(static::PACKAGE)?->settings()?->get('rules');
            } catch (\Throwable $e) {
                report($e);

                return ['rules' => [], 'problem' => $e->getMessage() ?: get_class($e)];
            }

            if ($rules === null) {
                return ['rules' => [], 'problem' => null];
            }

            if (! is_array($rules) || ! array_is_list($rules)) {
                return static::unreadableBecause(__('The rules are not a list.'));
            }

            $clean = [];

            foreach ($rules as $i => $rule) {
                if ($rule === null) {
                    continue;
                }

                $rule = static::clean($rule);

                if ($rule === false) {
                    return static::unreadableBecause(__('Rule :number could not be read.', ['number' => $i + 1]));
                }

                if ($rule !== null) {
                    $clean[] = $rule;
                }
            }

            return ['rules' => $clean, 'problem' => null];
        });
    }

    private static function unreadableBecause(string $problem): array
    {
        report(new \UnexpectedValueException('Karelia Folder Permissions: '.$problem));

        return ['rules' => [], 'problem' => $problem];
    }

    /**
     * A rule the way FolderAccess uses it, null for a rule that applies to
     * nobody, and false for a rule that cannot be read.
     */
    protected static function clean($rule): array|null|false
    {
        if (! is_array($rule)) {
            return false;
        }

        if (($rule['enabled'] ?? true) === false) {
            return null;
        }

        $container = $rule['container'] ?? null;
        $container = is_array($container) && count($container) === 1 ? reset($container) : $container;

        $folder = $rule['folder'] ?? '';
        $roles = $rule['roles'] ?? [];
        $groups = $rule['groups'] ?? [];

        if (! is_string($container) || trim($container) === ''
            || ! is_string($folder)
            || ! static::isListOfHandles($roles)
            || ! static::isListOfHandles($groups)) {
            return false;
        }

        $roles = array_values((array) $roles);
        $groups = array_values((array) $groups);

        if (! $roles && ! $groups) {
            return null;
        }

        return [
            'roles' => $roles,
            'groups' => $groups,
            'container' => trim($container),
            'folder' => static::normalize($folder),
            'access' => static::level($rule['access'] ?? null),
        ];
    }

    /**
     * No access value means Full access, the settings page's default. A value
     * it does not know counts as Hidden, so a typo never opens a folder.
     */
    private static function level($access): int
    {
        if ($access === null || (is_string($access) && trim($access) === '')) {
            return self::FULL;
        }

        return is_string($access)
            ? (static::LEVELS[strtolower(trim($access))] ?? self::HIDDEN)
            : self::HIDDEN;
    }

    private static function isListOfHandles($value): bool
    {
        if (is_string($value)) {
            return true;
        }

        if (! is_array($value)) {
            return false;
        }

        foreach ($value as $handle) {
            if (! is_string($handle)) {
                return false;
            }
        }

        return true;
    }
}
