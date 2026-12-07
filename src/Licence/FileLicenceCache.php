<?php

declare(strict_types=1);

namespace DuncrowGmbh\Flipbert\Licence;

/**
 * Default state store: one small JSON file. Zero dependencies, works in any
 * PHP app - use this unless you already have a natural place to store one
 * row of app-wide settings (e.g. a settings table), in which case implement
 * LicenceCacheInterface against that instead.
 *
 * Put the file somewhere that survives deployments and cache clears: it
 * holds the latest token from the server, which may be newer than the key
 * the customer originally entered (e.g. a renewal's later expiry date).
 */
final class FileLicenceCache implements LicenceCacheInterface
{
    public function __construct(private readonly string $filePath)
    {
    }

    public function read(): array
    {
        if (!is_file($this->filePath)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($this->filePath), true);

        if (!\is_array($data)) {
            return [];
        }

        // Files written before the opt-in check stored "cachedAt" for what
        // is now "checkedAt".
        if (!isset($data['checkedAt']) && isset($data['cachedAt'])) {
            $data['checkedAt'] = $data['cachedAt'];
        }

        return array_filter([
            'token' => isset($data['token']) ? (string) $data['token'] : null,
            'checkedAt' => isset($data['checkedAt']) ? (int) $data['checkedAt'] : null,
            'failedAt' => isset($data['failedAt']) ? (int) $data['failedAt'] : null,
            'unreachableSince' => isset($data['unreachableSince']) ? (int) $data['unreachableSince'] : null,
            'rejected' => isset($data['rejected']) ? (string) $data['rejected'] : null,
        ], static fn ($value): bool => null !== $value);
    }

    public function write(array $state): void
    {
        $dir = \dirname($this->filePath);

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        @file_put_contents($this->filePath, json_encode($state));
    }

    public function clear(): void
    {
        if (is_file($this->filePath)) {
            @unlink($this->filePath);
        }
    }
}
