<?php

namespace KareliaLabs\FolderPermissions;

/**
 * The settings page under Tools > Addons > Folder Permissions.
 */
class Settings
{
    public static function blueprint(): array
    {
        return [
            'tabs' => [
                'main' => [
                    'sections' => [
                        [
                            'display' => __('Folder rules'),
                            'instructions' => __('A role or user group with a rule for a container only sees the folders its rules allow there. Super admins and users who may configure asset containers always see everything.'),
                            'fields' => [
                                [
                                    'handle' => 'rules',
                                    'field' => [
                                        'type' => 'grid',
                                        'display' => __('Rules'),
                                        'mode' => 'stacked',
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
                                                    'width' => 50,
                                                ],
                                            ],
                                            [
                                                'handle' => 'groups',
                                                'field' => [
                                                    'type' => 'user_groups',
                                                    'display' => __('User groups'),
                                                    'mode' => 'select',
                                                    'width' => 50,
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
                                                    'width' => 33,
                                                ],
                                            ],
                                            [
                                                'handle' => 'folder',
                                                'field' => [
                                                    'type' => 'text',
                                                    'display' => __('Folder'),
                                                    'instructions' => __('For example `regions/north`. Leave empty for the whole container. Use `{site}` for one folder per site, such as `sites/{site}`.'),
                                                    'width' => 33,
                                                ],
                                            ],
                                            [
                                                'handle' => 'access',
                                                'field' => [
                                                    'type' => 'button_group',
                                                    'display' => __('Access'),
                                                    'options' => [
                                                        'full' => __('Full'),
                                                        'view' => __('View only'),
                                                        'hidden' => __('Hidden'),
                                                    ],
                                                    'default' => 'full',
                                                    'width' => 33,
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
