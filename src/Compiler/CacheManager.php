<?php

namespace Livewire\Compiler;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class CacheManager
{
    protected static array $classNames = [];

    public function __construct(
        public string $cacheDirectory,
    ) {}

    public function hasBeenCompiled(string $sourcePath): bool
    {
        $classPath = $this->getClassPath($sourcePath);
        $viewPath = $this->getViewPath($sourcePath);

        return file_exists($classPath) && file_exists($viewPath);
    }

    public function isExpired(string $sourcePath): bool
    {
        $sourceModificationTime = $this->getLatestFileModificationTimeOfSource($sourcePath);

        $compiledModificationTime = $this->getLatestFileModificationTimeOfCompiledFiles($sourcePath);

        return $sourceModificationTime > $compiledModificationTime;
    }

    public function getLatestFileModificationTimeOfSource(string $sourcePath): int
    {
        if (is_dir($sourcePath)) {
            return max(array_map('filemtime', glob($sourcePath . '/*')));
        }

        return filemtime($sourcePath);
    }

    public function getLatestFileModificationTimeOfCompiledFiles(string $sourcePath): int
    {
        $classPath = $this->getClassPath($sourcePath);
        $viewPath = $this->getViewPath($sourcePath);
        $scriptPath = $this->getScriptPath($sourcePath);
        $stylePath = $this->getStylePath($sourcePath);
        $globalStylePath = $this->getGlobalStylePath($sourcePath);

        $times = [];
        foreach ([$classPath, $viewPath, $scriptPath, $stylePath, $globalStylePath] as $path) {
            if (file_exists($path)) {
                $times[] = filemtime($path);
            }
        }

        return empty($times) ? 0 : min($times);
    }

    public function getClassName(string $sourcePath): string
    {
        $classPath = $this->getClassPath($sourcePath);
        $cacheKey = $this->normalizeCachePath($classPath);

        $hash = @hash_file('xxh128', $classPath);

        if ($hash === false) {
            unset(static::$classNames[$cacheKey]);

            $instance = require $classPath;

            return $instance::class;
        }

        if (
            isset(static::$classNames[$cacheKey])
            && static::$classNames[$cacheKey]['hash'] === $hash
        ) {
            return static::$classNames[$cacheKey]['class'];
        }

        if (isset(static::$classNames[$cacheKey])) {
            unset(static::$classNames[$cacheKey]);

            $this->invalidateOpCache($classPath);
        }

        $instance = require $classPath;

        static::$classNames[$cacheKey] = [
            'hash' => $hash,
            'class' => $instance::class,
        ];

        return $instance::class;
    }

    public function getHash(string $sourcePath): string
    {
        return substr(md5(Str::after($sourcePath, base_path())), 0, 8);
    }

    public function getClassPath(string $sourcePath): string
    {
        $hash = $this->getHash($sourcePath);

        return $this->cacheDirectory . '/classes/' . $hash . '.php';
    }

    public function getViewPath(string $sourcePath): string
    {
        $hash = $this->getHash($sourcePath);

        return $this->cacheDirectory . '/views/' . $hash . '.blade.php';
    }

    public function getScriptPath(string $sourcePath): string
    {
        $hash = $this->getHash($sourcePath);

        return $this->cacheDirectory . '/scripts/' . $hash . '.js';
    }

    public function getStylePath(string $sourcePath): string
    {
        $hash = $this->getHash($sourcePath);

        return $this->cacheDirectory . '/styles/' . $hash . '.css';
    }

    public function getGlobalStylePath(string $sourcePath): string
    {
        $hash = $this->getHash($sourcePath);

        return $this->cacheDirectory . '/styles/' . $hash . '.global.css';
    }

    public function getPlaceholderPath(string $sourcePath): string
    {
        $hash = $this->getHash($sourcePath);

        return $this->cacheDirectory . '/placeholders/' . $hash . '.blade.php';
    }

    public function writeClassFile(string $sourcePath, string $contents): void
    {
        $classPath = $this->getClassPath($sourcePath);

        $this->ensureCacheDirectoryExists();
        File::makeDirectory($this->cacheDirectory . '/classes', 0777, true, true);

        // Use atomic write to prevent race conditions when multiple
        // concurrent requests try to compile the same component.
        File::replace($classPath, $contents);

        $this->invalidateOpCache($classPath);

        unset(static::$classNames[$this->normalizeCachePath($classPath)]);
    }

    public function writeViewFile(string $sourcePath, string $contents): void
    {
        $viewPath = $this->getViewPath($sourcePath);

        $this->ensureCacheDirectoryExists();
        File::makeDirectory($this->cacheDirectory . '/views', 0777, true, true);

        File::replace($viewPath, $contents);

        $this->prepareGeneratedFileForCompilation($viewPath);
    }

    public function writeScriptFile(string $sourcePath, string $contents): void
    {
        $scriptPath = $this->getScriptPath($sourcePath);

        $this->ensureCacheDirectoryExists();
        File::makeDirectory($this->cacheDirectory . '/scripts', 0777, true, true);

        File::replace($scriptPath, $contents);
    }

    public function writeStyleFile(string $sourcePath, string $contents): void
    {
        $stylePath = $this->getStylePath($sourcePath);

        $this->ensureCacheDirectoryExists();
        File::makeDirectory($this->cacheDirectory . '/styles', 0777, true, true);

        File::replace($stylePath, $contents);
    }

    public function writeGlobalStyleFile(string $sourcePath, string $contents): void
    {
        $stylePath = $this->getGlobalStylePath($sourcePath);

        $this->ensureCacheDirectoryExists();
        File::makeDirectory($this->cacheDirectory . '/styles', 0777, true, true);

        File::replace($stylePath, $contents);
    }

    public function writePlaceholderFile(string $sourcePath, string $contents): void
    {
        $placeholderPath = $this->getPlaceholderPath($sourcePath);

        $this->ensureCacheDirectoryExists();
        File::makeDirectory($this->cacheDirectory . '/placeholders', 0777, true, true);

        File::replace($placeholderPath, $contents);

        $this->prepareGeneratedFileForCompilation($placeholderPath);
    }

    public function writeIslandFile(string $sourcePath, string $contents): void
    {
        $viewPath = $this->getViewPath($sourcePath);

        $this->ensureCacheDirectoryExists();
        File::makeDirectory($this->cacheDirectory . '/views', 0777, true, true);

        File::replace($viewPath, $contents);

        $this->prepareGeneratedFileForCompilation($viewPath);
    }

    public function invalidateOpCache(string $sourcePath): void
    {
        // Prevent error in case if `opcache.restrict_api` directive is set
        if (function_exists('opcache_invalidate') && strlen(ini_get('opcache.restrict_api')) < 1) {
            opcache_invalidate($sourcePath, true);
        }
    }

    protected function ensureCacheDirectoryExists(): void
    {
        File::makeDirectory($this->cacheDirectory, 0777, true, true);

        $gitignorePath = $this->cacheDirectory . '/.gitignore';

        if (! file_exists($gitignorePath)) {
            try {
                File::put($gitignorePath, "*\n!.gitignore");
            } catch (\Throwable) {
                // Non-critical, ignore if another process created it
            }
        }
    }

    public function prepareGeneratedFileForCompilation(string $path): void
    {
        // This is a fix for a gnarly issue: blade's compiler uses filemtimes to determine if a compiled view has become expired.
        // AND it's comparison includes equals like this: $path >= $cachedPath
        // AND file_put_contents won't update the filemtime if the contents are the same
        // THEREFORE because we are creating a blade file at the same "second" that it is compiled
        // both the source file and the cached file's filemtime's match, therefore it become's in a perpetual state
        // of always being expired. So we mutate the source file to be one second behind so that the cached
        // view file is one second ahead. Phew. this one took a minute to find lol.
        $original = filemtime($path);
        touch($path, $original - 1);

        // But because of this, if a file is compiled and then saved again within the same second,
        // it will not get recompiled because it will look like the source was created 1 second
        // before the compiled file, not passing the $path >= $cachedPath check and skipping
        // compilation. To force recompilation we need to delete the compiled file first.
        File::delete(app('blade.compiler')->getCompiledPath($path));
    }

    public function clearCompiledFiles($output = null): void
    {
        $prefix = $this->normalizeCachePath($this->cacheDirectory) . '/classes/';

        foreach (array_keys(static::$classNames) as $path) {
            if (str_starts_with($path, $prefix)) {
                unset(static::$classNames[$path]);
            }
        }

        try {
            if (is_dir($this->cacheDirectory)) {
                File::deleteDirectory($this->cacheDirectory);
            }
        } catch (\Exception $e) {
            // Silently fail to avoid breaking view:clear if there's an issue
            // But we can log it if output is available
            if ($output && method_exists($output, 'writeln')) {
                $output->writeln("<comment>Note: Could not clear Livewire compiled files.</comment>");
            }
        }
    }

    protected function normalizeCachePath(string $path): string
    {
        return rtrim(preg_replace('#/+#', '/', str_replace('\\', '/', $path)), '/');
    }
}
