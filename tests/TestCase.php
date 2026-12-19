<?php

namespace KareliaLabs\FolderPermissions\Tests;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use KareliaLabs\FolderPermissions\Rules;
use KareliaLabs\FolderPermissions\ServiceProvider;
use Statamic\Facades\Addon;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Role;
use Statamic\Facades\User;
use Statamic\Testing\AddonTestCase;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

abstract class TestCase extends AddonTestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected string $addonServiceProvider = ServiceProvider::class;

    /** A 1x1 PNG, for the image-only routes. */
    protected const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('assets');

        foreach ([
            'root.txt',
            'north/a.txt',
            'north/archive/old.txt',
            'north/sub/x.txt',
            'south/secret.txt',
            'shared/logo.txt',
        ] as $path) {
            Storage::disk('assets')->put($path, 'Karelia '.$path);
        }

        Storage::disk('assets')->put('shared/logo.png', base64_decode(self::PNG));
        Storage::disk('assets')->put('north/photo.png', base64_decode(self::PNG));

        AssetContainer::make('assets')->disk('assets')->title('Assets')->save();

        $this->deleteSettingsFile();
        Rules::flush();
    }

    protected function tearDown(): void
    {
        $this->deleteSettingsFile();

        parent::tearDown();
    }

    protected function resolveApplicationConfiguration($app)
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('statamic.editions.pro', true);
        $app['config']->set('filesystems.disks.assets', ['driver' => 'local', 'root' => storage_path('framework/testing/disks/assets')]);
    }

    /**
     * Saves rules the way the Control Panel settings page does.
     */
    protected function rules(array $rules): void
    {
        Addon::get(Rules::PACKAGE)->settings()->set('rules', $rules)->save();
        Rules::flush();
    }

    protected function role(string $handle, array $permissions): void
    {
        Role::make($handle)->title(ucfirst($handle))->permissions(array_merge(['access cp'], $permissions))->save();
    }

    protected function user(string $email, array $roles = [], array $groups = [])
    {
        $user = User::make()->email($email);

        foreach ($roles as $role) {
            $user->assignRole($role);
        }

        foreach ($groups as $group) {
            $user->addToGroup($group);
        }

        $user->save();

        return $user;
    }

    protected function super()
    {
        $user = User::make()->email('super@example.com')->makeSuper();
        $user->save();

        return $user;
    }

    protected function allAssetPermissions(string $container = 'assets'): array
    {
        return [
            "view {$container} assets",
            "upload {$container} assets",
            "edit {$container} assets",
            "move {$container} assets",
            "rename {$container} assets",
            "delete {$container} assets",
            "edit {$container} folders",
        ];
    }

    protected function cp(string $path): string
    {
        return '/'.trim(config('statamic.cp.route', 'cp'), '/').'/'.ltrim($path, '/');
    }

    protected function encoded(string $path, string $container = 'assets'): string
    {
        return base64_encode("{$container}::{$path}");
    }

    private function deleteSettingsFile(): void
    {
        $addon = Addon::get(Rules::PACKAGE);

        if ($addon && File::exists($path = resource_path("addons/{$addon->slug()}.yaml"))) {
            File::delete($path);
        }
    }
}
