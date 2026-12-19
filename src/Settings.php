<?php

namespace KareliaLabs\FolderPermissions;

use Statamic\Statamic;

/**
 * The settings page under Tools > Addons > Folder Permissions.
 */
class Settings
{
    /**
     * The rules show as a table from Statamic 6.39. Before that, the role, group
     * and container pickers throw errors in a grid table that already has rows
     * (fixed in statamic/cms#15485), so older versions get one card per rule.
     */
    public static function gridMode(?string $version = null): string
    {
        if ($version === null) {
            try {
                $version = (string) Statamic::version();
            } catch (\Throwable) {
                $version = '';
            }
        }

        return version_compare(ltrim($version, 'v'), '6.39.0', '>=') ? 'table' : 'stacked';
    }

    public static function blueprint(): array
    {
        return [
            'tabs' => [
                'main' => [
                    'sections' => [
                        [
                            'display' => __('Folder rules'),
                            'instructions' => __('A role or user group with a rule for a container only sees the folders its rules allow there. The most specific rule wins, and with several roles the most generous one. Write folders like `regions/north`, leave Folder empty for the whole container, and use `{site}` for each site the person has access to, as in `sites/{site}`. Super admins and people who may configure asset containers always see everything. Check the result under Tools → Folder Permissions.'),
                            'fields' => [
                                [
                                    'handle' => 'rules',
                                    'field' => [
                                        'type' => 'grid',
                                        'display' => __('Rules'),
                                        'hide_display' => true,
                                        'full_width_setting' => true,
                                        'mode' => self::gridMode(),
                                        'add_row' => __('Add rule'),
                                        'reorderable' => true,
                                        'fullscreen' => false,
                                        'fields' => [
                                            [
                                                'handle' => 'roles',
                                                'field' => [
                                                    'type' => 'user_roles',
                                                    'display' => __('Roles'),
                                                    'mode' => 'select',
                                                    'width' => 25,
                                                ],
                                            ],
                                            [
                                                'handle' => 'groups',
                                                'field' => [
                                                    'type' => 'user_groups',
                                                    'display' => __('User groups'),
                                                    'mode' => 'select',
                                                    'width' => 20,
                                                ],
                                            ],
                                            [
                                                'handle' => 'container',
                                                'field' => [
                                                    'type' => 'asset_container',
                                                    'display' => __('Asset container'),
                                                    'mode' => 'select',
                                                    'max_items' => 1,
                                                    'validate' => 'required',
                                                    'width' => 15,
                                                ],
                                            ],
                                            [
                                                'handle' => 'folder',
                                                'field' => [
                                                    'type' => 'text',
                                                    'display' => __('Folder'),
                                                    'placeholder' => __('Whole container'),
                                                    'width' => 25,
                                                ],
                                            ],
                                            [
                                                'handle' => 'access',
                                                'field' => [
                                                    'type' => 'select',
                                                    'display' => __('Access'),
                                                    'options' => [
                                                        'full' => __('Full access'),
                                                        'view' => __('View only'),
                                                        'hidden' => __('Hidden'),
                                                    ],
                                                    'default' => 'full',
                                                    'width' => 15,
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
