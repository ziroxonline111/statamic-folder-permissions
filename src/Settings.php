<?php

namespace KareliaLabs\FolderPermissions;

use Statamic\Statamic;

/**
 * The settings page under Tools > Addons > Folder Permissions.
 */
class Settings
{
    /**
     * The rules show as a table from Statamic 6.45 and as one card per rule before that.
     * Before 6.39 the role, group and container pickers throw errors in a grid table that
     * already has rows (statamic/cms#15485), and 6.45 is the first version the table has
     * been tested on.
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

        return version_compare(ltrim($version, 'v'), '6.45.0', '>=') ? 'table' : 'stacked';
    }

    public static function blueprint(?string $mode = null): array
    {
        $mode ??= self::gridMode();

        // Cards only size fields at 25, 33, 50, 66, 75 or 100: there the fields sit in two
        // rows, who and then where and how. Table columns add up to 100 and avoid those
        // widths, so when a narrow screen turns the table into cards, each field is full width.
        $width = fn (int $column, int $card) => $mode === 'table' ? $column : $card;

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
                                        'mode' => $mode,
                                        // Narrower than this, five columns get cramped: show cards instead.
                                        'stack_at' => 640,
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
                                                    'width' => $width(22, 50),
                                                ],
                                            ],
                                            [
                                                'handle' => 'groups',
                                                'field' => [
                                                    'type' => 'user_groups',
                                                    'display' => __('User groups'),
                                                    'mode' => 'select',
                                                    'width' => $width(18, 50),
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
                                                    'width' => $width(20, 33),
                                                ],
                                            ],
                                            [
                                                'handle' => 'folder',
                                                'field' => [
                                                    'type' => 'text',
                                                    'display' => __('Folder'),
                                                    'placeholder' => __('Whole container'),
                                                    'width' => $width(24, 33),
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
                                                    'width' => $width(16, 33),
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
