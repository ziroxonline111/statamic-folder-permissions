<?php

namespace KareliaLabs\FolderPermissions\Tests\Support;

use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\UnableToReadFile;

/**
 * A disk in memory that tells "north" and "North" apart, as disks on Linux
 * do. The disks of Windows and macOS do not, so folders whose names only
 * differ in letter case can only exist side by side here.
 */
class CaseSensitiveDisk implements FilesystemAdapter
{
    private const TIME = 1700000000;

    /** @var array<string, string> path => contents */
    private array $files = [];

    /** @var array<string, true> folders made without files in them */
    private array $folders = [];

    public function fileExists(string $path): bool
    {
        return isset($this->files[$path]);
    }

    public function directoryExists(string $path): bool
    {
        return in_array(trim($path, '/'), $this->allFolders(), true);
    }

    public function write(string $path, string $contents, Config $config): void
    {
        $this->files[$path] = $contents;
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        $this->files[$path] = (string) stream_get_contents($contents);
    }

    public function read(string $path): string
    {
        if (! isset($this->files[$path])) {
            throw UnableToReadFile::fromLocation($path, 'There is no such file.');
        }

        return $this->files[$path];
    }

    public function readStream(string $path)
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $this->read($path));
        rewind($stream);

        return $stream;
    }

    public function delete(string $path): void
    {
        unset($this->files[$path]);
    }

    public function deleteDirectory(string $path): void
    {
        $path = trim($path, '/');

        foreach (array_keys($this->files) as $file) {
            if (str_starts_with($file, $path.'/')) {
                unset($this->files[$file]);
            }
        }

        foreach (array_keys($this->folders) as $folder) {
            if ($folder === $path || str_starts_with($folder, $path.'/')) {
                unset($this->folders[$folder]);
            }
        }
    }

    public function createDirectory(string $path, Config $config): void
    {
        $this->folders[trim($path, '/')] = true;
    }

    public function setVisibility(string $path, string $visibility): void
    {
        //
    }

    public function visibility(string $path): FileAttributes
    {
        return new FileAttributes($path, null, 'public');
    }

    public function mimeType(string $path): FileAttributes
    {
        return new FileAttributes($path, null, null, null, 'text/plain');
    }

    public function lastModified(string $path): FileAttributes
    {
        return new FileAttributes($path, null, null, self::TIME);
    }

    public function fileSize(string $path): FileAttributes
    {
        return new FileAttributes($path, strlen($this->read($path)));
    }

    public function listContents(string $path, bool $deep): iterable
    {
        $path = trim($path, '/');
        $prefix = $path === '' ? '' : $path.'/';

        foreach ($this->allFolders() as $folder) {
            if ($this->inside($folder, $prefix, $deep)) {
                yield new DirectoryAttributes($folder, null, self::TIME);
            }
        }

        foreach ($this->files as $file => $contents) {
            if ($this->inside($file, $prefix, $deep)) {
                yield new FileAttributes($file, strlen($contents), null, self::TIME);
            }
        }
    }

    public function move(string $source, string $destination, Config $config): void
    {
        $this->copy($source, $destination, $config);
        $this->delete($source);
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        $this->files[$destination] = $this->read($source);
    }

    private function inside(string $path, string $prefix, bool $deep): bool
    {
        if ($prefix !== '' && ! str_starts_with($path, $prefix)) {
            return false;
        }

        $rest = substr($path, strlen($prefix));

        return $rest !== '' && ($deep || ! str_contains($rest, '/'));
    }

    /**
     * Every folder, also the ones that only exist because files are in them.
     *
     * @return string[]
     */
    private function allFolders(): array
    {
        $folders = array_keys($this->folders);

        foreach (array_keys($this->files) as $file) {
            $parts = explode('/', $file);
            array_pop($parts);

            while ($parts) {
                $folders[] = implode('/', $parts);
                array_pop($parts);
            }
        }

        $folders = array_values(array_unique($folders));
        sort($folders);

        return $folders;
    }
}
