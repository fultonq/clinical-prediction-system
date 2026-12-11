<?php

declare(strict_types=1);

namespace App\Foundation;

use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use ZipArchive;

final readonly class ReleasePackager
{
    /** @var list<string> */
    private const EXCLUDED_DIRS = [
        '.git',
        '.venv',
        'venv',
        'vendor',
        'node_modules',
        'dist',
        '__pycache__',
        '.pytest_cache',
    ];

    public function __construct(
        private string $projectRoot
    ) {}

    /**
     * Packages the clean application source tree into a ZIP archive.
     *
     * @return array{archive_path: string, files_archived: int, bytes: int}
     */
    public function createZipArchive(?string $destinationPath = null): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ext-zip (ZipArchive) is not enabled in this runtime.');
        }

        $root = realpath($this->projectRoot);
        if ($root === false || !is_dir($root)) {
            throw new RuntimeException("Invalid project root directory: {$this->projectRoot}");
        }

        $targetPath = $destinationPath
            ?? sprintf('%s/dist/dhhs-clinical-prediction-system-%s.zip', $root, gmdate('Ymd_His'));

        $targetDir = dirname($targetPath);
        if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            throw new RuntimeException("Unable to create archive output directory: {$targetDir}");
        }

        if (is_file($targetPath)) {
            unlink($targetPath);
        }

        $zip = new ZipArchive();
        if ($zip->open($targetPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Failed to open ZIP archive for writing: {$targetPath}");
        }

        $dirIterator = new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS);
        $filterIterator = new RecursiveCallbackFilterIterator(
            $dirIterator,
            static function (SplFileInfo $current) use ($root): bool {
                $name = $current->getFilename();
                if ($current->isDir() && in_array($name, self::EXCLUDED_DIRS, true)) {
                    return false;
                }
                $relPath = ltrim(substr($current->getPathname(), strlen($root)), '/\\');
                if (str_starts_with($relPath, 'storage/logs/') && str_ends_with($name, '.log')) {
                    return false;
                }
                return true;
            }
        );

        $iterator = new RecursiveIteratorIterator($filterIterator, RecursiveIteratorIterator::LEAVES_ONLY);
        $fileCount = 0;

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $realFile = $file->getRealPath();
            if ($realFile === false) {
                continue;
            }
            $relativePath = 'clinical_prediction_system/' . ltrim(substr($realFile, strlen($root)), '/\\');
            $zip->addFile($realFile, str_replace('\\', '/', $relativePath));
            $fileCount++;
        }

        $zip->close();

        return [
            'archive_path'   => $targetPath,
            'files_archived' => $fileCount,
            'bytes'          => (int) filesize($targetPath),
        ];
    }
}
