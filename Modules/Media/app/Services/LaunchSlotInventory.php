<?php

namespace Modules\Media\Services;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/** Read-only inventory of the exact files proposed for each public media slot. */
final class LaunchSlotInventory
{
    public const ROOT = 'Modules/Media/database/seeders/assets/';

    /** @return list<array{slot: string, required: bool, kind: string, path: string, sha256: string, bytes: int}> */
    public function build(string $root): array
    {
        $catalogue = new SlotCatalogue;
        $storage = new MediaStorage;
        $files = [];
        foreach (['brand', 'website'] as $group) {
            $directory = $root.'/'.self::ROOT.$group;
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                if (! $file->isFile() || $file->isLink()) {
                    continue;
                }
                $filename = $storage->sanitizeFilename($file->getFilename());
                $files[$group][$filename][] = substr($file->getPathname(), strlen($root) + 1);
            }
        }

        $rows = [];
        foreach ($catalogue->definitions() as $key => $definition) {
            $group = $definition['group'] === 'Brand' ? 'brand' : 'website';
            $name = $definition['default'];
            $candidates = $name === null ? [] : ($files[$group][$storage->sanitizeFilename($name)] ?? []);
            if (count($candidates) !== 1) {
                throw new RuntimeException('Expected exactly one candidate for '.$key.'.');
            }
            $path = $candidates[0];
            $hash = hash_file('sha256', $root.'/'.$path);
            $bytes = filesize($root.'/'.$path);
            if ($hash === false || $bytes === false || $bytes === 0) {
                throw new RuntimeException('Cannot read reviewed candidate for '.$key.'.');
            }
            $rows[] = [
                'slot' => $key, 'required' => $definition['required'], 'kind' => $definition['kind'],
                'path' => $path, 'sha256' => $hash, 'bytes' => $bytes,
            ];
        }

        return $rows;
    }
}
