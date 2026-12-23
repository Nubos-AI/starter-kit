<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Modules\ModuleCatalog;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Finder\SplFileInfo;

class PublishModuleFrontendCommand extends Command
{
    protected $signature = 'modules:publish-frontend
        {module : The installed module whose frontend files are copied, e.g. nubos/charge}
        {paths?* : Files or folders below the resources/js folder of the module, every file is listed when omitted}
        {--force : Overwrite files the application already overrides}';

    protected $description = 'Copy frontend files of a module to resources/js/vendor so the application can override them';

    private string $modulePattern = '/^[a-z0-9-]+\/[a-z0-9-]+$/';

    private string $pathPattern = '/^[A-Za-z0-9_-][A-Za-z0-9_.-]*(\/[A-Za-z0-9_-][A-Za-z0-9_.-]*)*$/';

    public function handle(ModuleCatalog $catalog, Filesystem $files): int
    {
        $module = (string) $this->argument('module');

        if (preg_match($this->modulePattern, $module) !== 1 || !$catalog->has($module)) {
            $this->error("The package {$module} is not an installed module.");

            return self::FAILURE;
        }

        $source = base_path("vendor/{$module}/resources/js");

        if (!$files->isDirectory($source)) {
            $this->error("The module {$module} ships no frontend files.");

            return self::FAILURE;
        }

        $paths = array_values(array_map(strval(...), (array) $this->argument('paths')));

        if ($paths === []) {
            foreach ($this->filesBelow($files, $source) as $file) {
                $this->line($file);
            }

            return self::SUCCESS;
        }

        $invalid = array_filter($paths, fn (string $path): bool => preg_match($this->pathPattern, $path) !== 1);

        if ($invalid !== []) {
            foreach ($invalid as $path) {
                $this->error("The path {$path} is not a valid path below the resources/js folder of a module.");
            }

            return self::FAILURE;
        }

        return $this->publishPaths($files, $module, $source, $paths);
    }

    /**
     * @param  list<string>  $paths
     */
    private function publishPaths(Filesystem $files, string $module, string $source, array $paths): int
    {
        $target = base_path("resources/js/vendor/{$module}");
        $result = self::SUCCESS;

        foreach ($paths as $path) {
            $origin = "{$source}/{$path}";

            $relativeFiles = match (true) {
                $files->isDirectory($origin) => array_map(fn (string $file): string => "{$path}/{$file}", $this->filesBelow($files, $origin)),
                $files->isFile($origin) => [$path],
                default => null,
            };

            if ($relativeFiles === null) {
                $this->error("The path {$path} does not exist in the module {$module}.");
                $result = self::FAILURE;

                continue;
            }

            foreach ($relativeFiles as $file) {
                $this->publishFile($files, "{$source}/{$file}", "{$target}/{$file}", $file);
            }
        }

        return $result;
    }

    private function publishFile(Filesystem $files, string $origin, string $destination, string $file): void
    {
        if ($files->exists($destination) && !$this->option('force')) {
            $this->warn("Skipped {$file}: the application already overrides it, use --force to overwrite it.");

            return;
        }

        $files->ensureDirectoryExists(dirname($destination));
        $files->copy($origin, $destination);
        $this->info("Published {$file}");
    }

    /**
     * @return list<string>
     */
    private function filesBelow(Filesystem $files, string $directory): array
    {
        $relativePaths = array_map(
            fn (SplFileInfo $file): string => str_replace('\\', '/', $file->getRelativePathname()),
            $files->allFiles($directory),
        );

        sort($relativePaths);

        return $relativePaths;
    }
}
