<?php

declare(strict_types=1);

namespace Tools\Doctor\Project\BoardPrep\Checks;

use ReflectionClass;
use Throwable;
use Tools\Doctor\Scanners\Support\StaticContractScanner;

/**
 * Resolves only classes supplied by the project's lock-matched Composer
 * runtime dependencies. Namespaces alone are never treated as proof.
 */
final class ComposerDependencyMetadata
{
    private bool $valid = false;
    private array $errors = [];
    private array $runtimePackageRoots = [];
    private array $developmentPackageRoots = [];
    private array $psr4 = [];
    private array $classMap = [];

    private function __construct(
        private readonly string $root,
        private readonly string $vendor
    ) {
    }

    public static function load(string $root): self
    {
        $root = realpath($root) ?: $root;
        $vendor = realpath(rtrim($root, DIRECTORY_SEPARATOR) . '/vendor')
            ?: rtrim($root, DIRECTORY_SEPARATOR) . '/vendor';
        $metadata = new self($root, $vendor);
        $metadata->initialize();
        return $metadata;
    }

    public function isValid(): bool
    {
        return $this->valid;
    }

    /** @return list<string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function runtimePackageCount(): int
    {
        return count($this->runtimePackageRoots);
    }

    /**
     * @return array{resolved_types:list<string>,diagnostics:list<string>}
     */
    public function resolveReferencedTypes(array $files): array
    {
        $resolved = [];
        $diagnostics = [];
        if (!$this->valid) {
            return ['resolved_types' => [], 'diagnostics' => $this->errors];
        }

        foreach ($files as $file) {
            $path = is_array($file) ? (string) ($file['path'] ?? '') : (string) $file;
            if ($path === '' || !is_file($path)) continue;
            $source = file_get_contents($path);
            if (!is_string($source)) continue;

            $candidates = array_values(StaticContractScanner::imports($source));
            foreach (token_get_all($source) as $token) {
                if (is_array($token) && defined('T_NAME_FULLY_QUALIFIED')
                    && $token[0] === T_NAME_FULLY_QUALIFIED) {
                    $candidates[] = $token[1];
                }
            }

            foreach (array_unique($candidates) as $candidate) {
                $candidate = ltrim((string) $candidate, '\\');
                if ($candidate === '' || !$this->hasComposerMapping($candidate)) continue;
                $status = $this->resolution($candidate);
                if ($status === 'RESOLVED') {
                    $resolved[$candidate] = true;
                } elseif ($status !== 'UNMAPPED') {
                    $diagnostics[$candidate] = $status;
                }
            }
        }

        $types = array_keys($resolved);
        sort($types, SORT_STRING);
        $messages = [];
        foreach ($diagnostics as $class => $status) {
            $messages[] = $class . '=' . $status;
        }
        sort($messages, SORT_STRING);
        return ['resolved_types' => $types, 'diagnostics' => $messages];
    }

    /**
     * Statuses are intentionally explicit so callers can distinguish a
     * legitimate package class from a missing target, bad mapping, ambiguity,
     * or a name outside Composer's declared runtime.
     */
    public function resolution(string $class): string
    {
        if (!$this->valid) return 'INVALID_COMPOSER_METADATA';
        $class = ltrim(trim($class), '\\');
        if ($class === '') return 'UNMAPPED';

        $candidateFiles = [];
        $hasMapping = false;
        if (array_key_exists($class, $this->classMap)) {
            $hasMapping = true;
            $path = realpath((string) $this->classMap[$class]);
            if ($path === false || !$this->isRuntimePackagePath($path)) {
                return 'INVALID_AUTOLOAD_MAPPING';
            }
            $candidateFiles[$path] = true;
        }

        foreach ($this->psr4 as $prefix => $directories) {
            if (!str_starts_with($class, $prefix)) continue;
            $hasMapping = true;
            $suffix = substr($class, strlen($prefix));
            if ($suffix === '') continue;
            $relative = str_replace('\\', DIRECTORY_SEPARATOR, $suffix) . '.php';
            foreach ($directories as $directory) {
                $candidate = realpath($directory . DIRECTORY_SEPARATOR . $relative);
                if ($candidate === false) continue;
                if (!$this->isRuntimePackagePath($candidate)) return 'INVALID_AUTOLOAD_MAPPING';
                $candidateFiles[$candidate] = true;
            }
        }

        if (!$hasMapping) return 'UNMAPPED';
        if ($candidateFiles === []) return 'MISSING_AUTOLOAD_TARGET';
        if (count($candidateFiles) > 1) return 'AMBIGUOUS';

        $expectedFile = (string) array_key_first($candidateFiles);
        $exists = class_exists($class) || interface_exists($class) || trait_exists($class)
            || (function_exists('enum_exists') && enum_exists($class));
        if (!$exists) return 'CLASS_NOT_DECLARED';

        try {
            $reflection = new ReflectionClass($class);
            $loadedFile = $reflection->getFileName();
        } catch (Throwable) {
            return 'CLASS_NOT_DECLARED';
        }
        $loadedPath = is_string($loadedFile) ? realpath($loadedFile) : false;
        return $loadedPath !== false && $loadedPath === $expectedFile
            ? 'RESOLVED'
            : 'AUTOLOAD_MISMATCH';
    }

    private function initialize(): void
    {
        $composerPath = $this->root . '/composer.json';
        $lockPath = $this->root . '/composer.lock';
        $installedPath = $this->vendor . '/composer/installed.json';
        $autoloadPath = $this->vendor . '/autoload.php';
        $psr4Path = $this->vendor . '/composer/autoload_psr4.php';
        $classMapPath = $this->vendor . '/composer/autoload_classmap.php';
        foreach ([$composerPath, $lockPath, $installedPath, $autoloadPath, $psr4Path, $classMapPath] as $path) {
            if (!is_file($path)) $this->errors[] = 'required Composer metadata missing: ' . basename($path);
        }
        if ($this->errors !== []) return;

        try {
            $composer = json_decode((string) file_get_contents($composerPath), true, 512, JSON_THROW_ON_ERROR);
            $lock = json_decode((string) file_get_contents($lockPath), true, 512, JSON_THROW_ON_ERROR);
            $installed = json_decode((string) file_get_contents($installedPath), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            $this->errors[] = 'invalid Composer JSON metadata: ' . $exception->getMessage();
            return;
        }
        if (!is_array($composer) || !is_array($lock) || !is_array($installed)
            || !is_array($lock['packages'] ?? null) || !is_array($installed['packages'] ?? null)) {
            $this->errors[] = 'Composer metadata does not include a lock and installed package list';
            return;
        }

        $locked = $this->packageMap((array) ($lock['packages'] ?? []), 'lock');
        $lockedDevelopment = $this->packageMap((array) ($lock['packages-dev'] ?? []), 'development lock');
        $installedPackages = $this->packageMap((array) ($installed['packages'] ?? []), 'installed');
        if ($locked === []) $this->errors[] = 'composer.lock has no production packages';

        $vendorReal = realpath($this->vendor);
        if ($vendorReal === false) {
            $this->errors[] = 'Composer vendor root cannot be resolved';
            return;
        }

        foreach ($locked as $name => $package) {
            $installedPackage = $installedPackages[$name] ?? null;
            if (!is_array($installedPackage)
                || ($installedPackage['version'] ?? null) !== ($package['version'] ?? null)) {
                $this->errors[] = 'locked production package missing or version mismatch: ' . $name;
                continue;
            }
            $lockedReference = (string) ($package['dist']['reference'] ?? $package['source']['reference'] ?? '');
            $installedReference = (string) ($installedPackage['dist']['reference'] ?? $installedPackage['source']['reference'] ?? '');
            if ($lockedReference !== '' && $installedReference !== $lockedReference) {
                $this->errors[] = 'locked production package reference mismatch: ' . $name;
                continue;
            }
            $packageRoot = $this->installedPackageRoot($installedPackage, $vendorReal);
            if ($packageRoot === null) {
                $this->errors[] = 'locked production package path is invalid: ' . $name;
                continue;
            }
            $this->runtimePackageRoots[$name] = $packageRoot;
        }

        foreach ($installedPackages as $name => $package) {
            if (isset($locked[$name])) continue;
            if (!isset($lockedDevelopment[$name])) {
                $this->errors[] = 'installed package is absent from composer.lock: ' . $name;
                continue;
            }
            $packageRoot = $this->installedPackageRoot($package, $vendorReal);
            if ($packageRoot !== null) $this->developmentPackageRoots[$name] = $packageRoot;
        }

        $rootRequirements = (array) ($composer['require'] ?? []);
        foreach (array_keys($rootRequirements) as $requirement) {
            $requirement = strtolower((string) $requirement);
            if (in_array($requirement, ['php', 'hhvm', 'composer-plugin-api', 'composer-runtime-api'], true)
                || str_starts_with($requirement, 'ext-') || str_starts_with($requirement, 'lib-')) continue;
            if (!isset($locked[$requirement])) {
                $this->errors[] = 'direct Composer requirement is absent from production lock packages: ' . $requirement;
            }
        }

        require_once $autoloadPath;
        $psr4 = require $psr4Path;
        $classMap = require $classMapPath;
        if (!is_array($psr4) || !is_array($classMap)) {
            $this->errors[] = 'generated Composer autoload maps are malformed';
            return;
        }

        foreach ($psr4 as $prefix => $directories) {
            if (!is_string($prefix) || $prefix === '' || !is_array($directories)) {
                $this->errors[] = 'generated Composer PSR-4 mapping is malformed';
                continue;
            }
            $acceptedDirectories = [];
            foreach ($directories as $directory) {
                $resolvedDirectory = is_string($directory) ? realpath($directory) : false;
                if ($resolvedDirectory === false || !is_dir($resolvedDirectory)
                    || !$this->isWithin($resolvedDirectory, $vendorReal)) {
                    $this->errors[] = 'generated Composer PSR-4 path is missing or outside vendor: ' . $prefix;
                    continue;
                }
                if ($this->belongsToRoots($resolvedDirectory, $this->runtimePackageRoots)) {
                    $acceptedDirectories[] = $resolvedDirectory;
                } elseif (!$this->belongsToRoots($resolvedDirectory, $this->developmentPackageRoots)) {
                    $this->errors[] = 'generated Composer PSR-4 path is not owned by a locked package: ' . $prefix;
                }
            }
            if ($acceptedDirectories !== []) $this->psr4[$prefix] = array_values(array_unique($acceptedDirectories));
        }
        uksort($this->psr4, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($classMap as $class => $path) {
            if (!is_string($class) || !is_string($path)) {
                $this->errors[] = 'generated Composer classmap entry is malformed';
                continue;
            }
            $resolvedPath = realpath($path);
            if ($resolvedPath === false || !is_file($resolvedPath) || !$this->isWithin($resolvedPath, $vendorReal)) {
                $this->errors[] = 'generated Composer classmap path is missing or outside vendor: ' . $class;
                continue;
            }
            if ($this->belongsToRoots($resolvedPath, $this->runtimePackageRoots)
                || $this->isWithin($resolvedPath, $vendorReal . '/composer')) {
                $this->classMap[$class] = $resolvedPath;
            } elseif (!$this->belongsToRoots($resolvedPath, $this->developmentPackageRoots)) {
                $this->errors[] = 'generated Composer classmap path is not owned by a locked package: ' . $class;
            }
        }

        $this->valid = $this->errors === [];
    }

    private function packageMap(array $packages, string $label): array
    {
        $map = [];
        foreach ($packages as $package) {
            if (!is_array($package) || !is_string($package['name'] ?? null)
                || !is_string($package['version'] ?? null)) {
                $this->errors[] = 'invalid ' . $label . ' package record';
                continue;
            }
            $name = strtolower($package['name']);
            if (isset($map[$name])) {
                $this->errors[] = 'duplicate ' . $label . ' package record: ' . $name;
                continue;
            }
            $map[$name] = $package;
        }
        return $map;
    }

    private function installedPackageRoot(array $package, string $vendorReal): ?string
    {
        $installPath = $package['install-path'] ?? null;
        if (!is_string($installPath) || $installPath === '') return null;
        $resolved = realpath($this->vendor . '/composer/' . $installPath);
        if ($resolved === false || !is_dir($resolved) || !$this->isWithin($resolved, $vendorReal)) return null;
        return $resolved;
    }

    private function hasComposerMapping(string $class): bool
    {
        if (array_key_exists($class, $this->classMap)) return true;
        foreach ($this->psr4 as $prefix => $_) {
            if (str_starts_with($class, $prefix)) return true;
        }
        return false;
    }

    private function isRuntimePackagePath(string $path): bool
    {
        return $this->belongsToRoots($path, $this->runtimePackageRoots)
            || $this->isWithin($path, $this->vendor . '/composer');
    }

    private function belongsToRoots(string $path, array $roots): bool
    {
        foreach ($roots as $root) {
            if ($this->isWithin($path, (string) $root)) return true;
        }
        return false;
    }

    private function isWithin(string $path, string $root): bool
    {
        $path = rtrim(str_replace('\\', '/', $path), '/');
        $root = rtrim(str_replace('\\', '/', $root), '/');
        return $path === $root || str_starts_with($path, $root . '/');
    }
}
