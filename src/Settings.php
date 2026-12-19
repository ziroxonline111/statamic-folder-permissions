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
                            'instructions' => __('A role or user group with a rule for a container only sees the folders its rules allow there, and the most specific rule wins. When several of a person\'s roles or groups have rules for a container, the most generous result counts; a role or group without rules there adds nothing. To hide just one folder, add a Full access rule with Folder left empty, then a Hidden rule for that folder. Write folders like `regions/north`, and use `{site}` for each site the person has access to, as in `sites/{site}`. Super admins and people who may configure asset containers always see everything. Check the result under Tools → Folder Permissions.'),
                            'fields' => [
                                [
                                    'handle' => 'rules',
                                    'field' => [
                                        'type' => 'grid',
                                        'display' => __('Rules'),
                                        'hide_display' => true,
                                        'full_width_setting' => true,
                                        'validate' => ['new '.Validation\CompleteRules::class],
                                        // One card per rule, not a table: in a grid table, Statamic loads each
                                        // row twice, and the pickers in saved rules lose their options.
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
                                                    'placeholder' => __('Whole container'),
                                                    'width' => 33,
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
