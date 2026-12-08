<?php

declare(strict_types=1);

/**
 * Write the release ZIP with serialization inputs that are independent of the
 * caller's timezone, staging directory, and source-file mtimes.
 *
 * @param list<string> $includedFiles
 */
function releaseWriteDeterministicPackageZip(
    string $output,
    string $prefix,
    string $sourceDirectory,
    array $includedFiles,
    string $manifestJson,
    int $timestamp
): void {
    if (!putenv('TZ=UTC') || !date_default_timezone_set('UTC')) {
        throw new RuntimeException('Unable to set the release ZIP process timezone to UTC.');
    }

    $zip = new ZipArchive();
    if ($zip->open($output, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
        throw new RuntimeException("Unable to create package: {$output}");
    }

    $includedFiles = array_values(array_unique($includedFiles));
    sort($includedFiles, SORT_STRING);
    $addEntry = static function (string $name, string $contents) use ($zip, $timestamp): void {
        if (!$zip->addFromString($name, $contents)
            || !$zip->setMtimeName($name, $timestamp)
            || !$zip->setCompressionName($name, ZipArchive::CM_DEFLATE, 9)
            || !$zip->setExternalAttributesName(
                $name,
                ZipArchive::OPSYS_UNIX,
                0100666 << 16
            )) {
            throw new RuntimeException('Unable to serialize release ZIP member: ' . $name);
        }
    };

    try {
        foreach ($includedFiles as $path) {
            $contents = file_get_contents(rtrim($sourceDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $path);
            if ($contents === false) {
                throw new RuntimeException('Unable to read release ZIP source member: ' . $path);
            }
            $addEntry($prefix . $path, $contents);
        }
        $addEntry($prefix . 'RELEASE_MANIFEST.json', $manifestJson);
    } catch (Throwable $exception) {
        $zip->close();
        throw $exception;
    }

    if (!$zip->close()) {
        throw new RuntimeException('Unable to finalize package archive.');
    }
}
