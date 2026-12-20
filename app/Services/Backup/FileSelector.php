<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) Vincenzo Vecchio — KondoManager, https://github.com/vince844/kondomanager-free
// Additional terms under AGPL-3.0 section 7(b) and 7(c) apply: see the NOTICE file.

namespace App\Services\Backup;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Enumera i file da includere nel backup secondo config('backup.include') /
 * config('backup.exclude'), con percorsi relativi a base_path().
 *
 * I symlink non vengono seguiti (public/storage punta dentro storage/app:
 * seguirlo duplicherebbe i file). I dotfile (.env) sono inclusi.
 */
class FileSelector
{
    /**
     * @return array{files: array<int, array{0: string, 1: int}>, total_bytes: int}
     *                                                                              files: coppie [percorso relativo, dimensione in byte], ordinate.
     */
    public function collect(): array
    {
        $basePath = rtrim(base_path(), DIRECTORY_SEPARATOR);
        $excludedPrefixes = self::prefissiEsclusi($basePath, config('backup.exclude', []));

        $excludedFilenames = config('backup.exclude_filenames', []);

        $files = [];
        $totalBytes = 0;

        foreach (config('backup.include', []) as $relative) {
            $absolute = $basePath.DIRECTORY_SEPARATOR.trim($relative, '/');

            if (is_file($absolute)) {
                $size = (int) filesize($absolute);
                $files[] = [trim($relative, '/'), $size];
                $totalBytes += $size;

                continue;
            }

            if (! is_dir($absolute)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveCallbackFilterIterator(
                    new RecursiveDirectoryIterator($absolute, FilesystemIterator::SKIP_DOTS),
                    function (SplFileInfo $file) use ($excludedPrefixes): bool {
                        if ($file->isLink()) {
                            return false;
                        }

                        return ! self::inUnaCartellaEsclusa($file->getPathname(), $excludedPrefixes);
                    }
                )
            );

            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                if (! $file->isFile()) {
                    continue;
                }

                if (in_array($file->getFilename(), $excludedFilenames, true)) {
                    continue;
                }

                $size = (int) $file->getSize();
                $files[] = [self::percorsoNellArchivio(substr($file->getPathname(), strlen($basePath) + 1)), $size];
                $totalBytes += $size;
            }
        }

        usort($files, fn (array $a, array $b) => strcmp($a[0], $b[0]));

        return ['files' => $files, 'total_bytes' => $totalBytes];
    }

    /**
     * Il percorso relativo come si scrive nell'archivio: con `/`, su ogni sistema (Coda 1130).
     *
     * Su Windows `getPathname()` unisce le cartelle con `\`, e il percorso diventava `storage/app\documenti\verbale.pdf`; l'archivio lo
     * scriveva così e il ripristino lo rifiuta (`ArchiveReader::assertSafeEntryName()`, una guardia che resta com'è). Su Windows un nome
     * di file non può contenere `\`, quindi voltarli tutti non cambia il file a cui si arriva.
     */
    public static function percorsoNellArchivio(string $relativo): string
    {
        return str_replace('\\', '/', $relativo);
    }

    /**
     * Le cartelle escluse (`config('backup.exclude')`) come prefissi assoluti, scritti con `/` e chiusi da `/`.
     *
     * Su Windows `base_path()` usa `\`, la cartella esclusa è scritta con `/` e `getPathname()` aggiunge le cartelle con `\`: senza
     * scriverli nello stesso modo il prefisso (`C:\…\storage/app/backups\`) non coincideva mai con il percorso letto
     * (`C:\…\storage/app\backups\…`), e la cartella dei backup finiva dentro ogni backup.
     *
     * @param  array<int, string>  $esclusi
     * @return array<int, string>
     */
    public static function prefissiEsclusi(string $basePath, array $esclusi): array
    {
        $base = self::percorsoNellArchivio(rtrim($basePath, '/\\'));

        return array_map(fn (string $path) => $base.'/'.trim(self::percorsoNellArchivio($path), '/').'/', $esclusi);
    }

    /**
     * Se il percorso letto dal disco cade in una delle cartelle escluse (o è una di loro), confrontato con `/` come i prefissi.
     *
     * @param  array<int, string>  $prefissi  da `prefissiEsclusi()`
     */
    public static function inUnaCartellaEsclusa(string $percorso, array $prefissi): bool
    {
        $percorso = self::percorsoNellArchivio($percorso).'/';

        foreach ($prefissi as $prefisso) {
            if (str_starts_with($percorso, $prefisso)) {
                return true;
            }
        }

        return false;
    }
}
