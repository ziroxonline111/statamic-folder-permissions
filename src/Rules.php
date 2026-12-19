<?php

namespace KareliaLabs\FolderPermissions;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Statamic\Addons\FileSettingsRepository;
use Statamic\Contracts\Addons\SettingsRepository;
use Statamic\Facades\Addon;
use Statamic\Facades\Blink;
use Statamic\Facades\YAML;
use Statamic\Yaml\ParseException;

/**
 * The folder rules saved in the Control Panel (Tools > Addons > Folder Permissions).
 *
 * Each rule says: these roles and/or user groups get this access to this folder
 * (and everything inside it) in this asset container.
 *
 * The rules are read strictly, as saved and before Statamic turns any value
 * into text. When they cannot be read (a settings file that does not parse,
 * is empty or has no list of rules, or a rule that is not in the form the
 * settings page saves, such as a misspelled setting), nothing is guessed: problem() says why,
 * and FolderAccess closes every asset container to everyone who is not exempt
 * until the rules are fixed. No file, or an empty list, means no rules.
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

    /** The settings of one rule, as the settings page saves them. */
    public const RULE_KEYS = ['id', 'roles', 'groups', 'container', 'folder', 'access'];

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
                $saved = static::saved();
            } catch (\Throwable $e) {
                $problem = static::describe($e);
                static::report($e, $problem);

                return ['rules' => [], 'problem' => $problem];
            }

            // Saving the settings first empties the file, then writes it. A
            // request that reads it in between must not find "no rules".
            if ($saved === false) {
                return static::unreadableBecause(__('The rules file is empty.'));
            }

            // No file, or what the settings page saves once every rule is removed.
            if ($saved === []) {
                return ['rules' => [], 'problem' => null];
            }

            // A file with nothing but comments in it.
            if (! is_array($saved)) {
                return static::unreadableBecause(__('The rules file could not be read.'));
            }

            if (array_is_list($saved)) {
                return static::unreadableBecause(__('The rules file is a list. The line rules: may be missing at the top.'));
            }

            foreach (array_keys($saved) as $key) {
                if ($key !== 'rules') {
                    return static::unreadableBecause(__('The rules file has ":key", which is not a setting of Folder Permissions.', ['key' => $key]));
                }
            }

            $rules = $saved['rules'];

            if (! is_array($rules) || ! array_is_list($rules)) {
                return static::unreadableBecause(__('The rules are not a list. To have no rules, delete the file or write rules: []'));
            }

            $clean = [];

            foreach ($rules as $i => $rule) {
                if ($fault = static::fault($rule, $i + 1) ?? static::unknownSetting($rule, $i + 1)) {
                    return static::unreadableBecause($fault);
                }

                if ($rule = static::clean($rule)) {
                    $clean[] = $rule;
                }
            }

            return ['rules' => $clean, 'problem' => null];
        });
    }

    /**
     * Why a rule cannot be used, or null when it can. The settings page
     * refuses to save such a rule, and loading one closes every folder.
     */
    public static function fault($rule, int $number): ?string
    {
        if (! is_array($rule) || array_is_list($rule) && $rule !== []) {
            return __('Rule :number could not be read.', ['number' => $number]);
        }

        if (static::container($rule) === null) {
            return __('Rule :number has no asset container.', ['number' => $number]);
        }

        // A folder such as 2024 written without quotes is read as a number.
        if (! is_string($rule['folder'] ?? '') && ! is_int($rule['folder'])) {
            return __('Rule :number has a folder that is not text.', ['number' => $number]);
        }

        if (! static::isListOfHandles($rule['roles'] ?? []) || ! static::isListOfHandles($rule['groups'] ?? [])) {
            return __('Rule :number lists its roles or user groups in a way that cannot be read.', ['number' => $number]);
        }

        if (! static::handles($rule['roles'] ?? []) && ! static::handles($rule['groups'] ?? [])) {
            return __('Rule :number needs at least one role or user group.', ['number' => $number]);
        }

        $access = $rule['access'] ?? null;

        if ($access !== null && ! is_string($access)) {
            return __('Rule :number: choose Full access, View only or Hidden.', ['number' => $number]);
        }

        return null;
    }

    /**
     * A setting in a rule that the settings page never saves, such as a
     * misspelled "folder", which would otherwise make the rule apply to the
     * whole container. Only checked in the saved rules: the settings page
     * sends its own.
     */
    private static function unknownSetting(array $rule, int $number): ?string
    {
        foreach (array_keys($rule) as $key) {
            if (! in_array($key, static::RULE_KEYS, true)) {
                return __('Rule :number has ":key", which is not a setting of a rule.', ['number' => $number, 'key' => $key]);
            }
        }

        return null;
    }

    /**
     * The saved settings as parsed, before Statamic resolves Antlers in them
     * and turns every value into text. A file is read once and parsed from
     * what was read, so a save at the same moment cannot make it look empty.
     *
     * @return array|false|null false for an empty file, null for one that holds no settings
     */
    private static function saved()
    {
        $file = static::settingsFile();

        if ($file === null) {
            return Addon::get(static::PACKAGE)?->settings()?->raw() ?? [];
        }

        if (! File::exists($file)) {
            return [];
        }

        $content = (string) File::get($file);

        return trim($content) === '' ? false : YAML::parse($content);
    }

    /**
     * The container a rule is for: the settings page saves it as text, or as
     * a list with one container in it.
     */
    public static function container(array $rule): ?string
    {
        $container = $rule['container'] ?? null;
        $container = is_array($container) && count($container) === 1 ? reset($container) : $container;

        return is_string($container) && trim($container) !== '' ? trim($container) : null;
    }

    /**
     * The settings file, when Statamic keeps addon settings in files.
     */
    private static function settingsFile(): ?string
    {
        $addon = Addon::get(static::PACKAGE);

        if (! $addon || ! app(SettingsRepository::class) instanceof FileSettingsRepository) {
            return null;
        }

        return resource_path("addons/{$addon->slug()}.yaml");
    }

    /**
     * What managers see on the overview page. A YAML mistake names its line;
     * anything else gets a plain sentence, because such errors can name the
     * server's folders. The site's log has the whole error.
     */
    private static function describe(\Throwable $e): string
    {
        if ($e instanceof ParseException && $e->getLine() > 0) {
            return __('Line :line of the rules file is not valid YAML.', ['line' => $e->getLine()]);
        }

        return __('The rules file could not be read.');
    }

    private static function unreadableBecause(string $problem): array
    {
        static::report(new \UnexpectedValueException('Karelia Folder Permissions: '.$problem), $problem);

        return ['rules' => [], 'problem' => $problem];
    }

    /**
     * Every request reads the rules again, so the same problem is logged at
     * most once every ten minutes.
     */
    private static function report(\Throwable $e, string $problem): void
    {
        try {
            $first = Cache::add('karelia-folder-permissions.reported.'.sha1($problem), true, now()->addMinutes(10));
        } catch (\Throwable) {
            $first = true;
        }

        if ($first) {
            report($e);
        }
    }

    /**
     * A rule the way FolderAccess uses it, or null for a rule that applies to
     * nobody. The rule has passed fault() first.
     */
    protected static function clean(array $rule): ?array
    {
        $roles = static::handles($rule['roles'] ?? []);
        $groups = static::handles($rule['groups'] ?? []);

        if (! $roles && ! $groups) {
            return null;
        }

        return [
            'roles' => $roles,
            'groups' => $groups,
            'container' => static::container($rule),
            'folder' => static::normalize($rule['folder'] ?? ''),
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

    /**
     * @return string[]
     */
    private static function handles($value): array
    {
        return array_values(array_filter((array) $value, fn ($handle) => is_string($handle) && trim($handle) !== ''));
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
