<?php

declare(strict_types=1);

namespace DuncrowGmbh\Flipbert\Licence;

/**
 * Where LicenceClient keeps its small amount of state: the latest signed
 * token from the server, when the server was last asked, when the user last
 * chose to skip that, and a server rejection if there was one. Swap
 * FileLicenceCache for your own implementation (e.g. a database row) if a
 * plain file doesn't fit your app - see the README in this folder.
 */
interface LicenceCacheInterface
{
    /**
     * @return array{token?: string, checkedAt?: int, failedAt?: int, unreachableSince?: int, rejected?: string} empty if nothing stored yet
     */
    public function read(): array;

    /**
     * @param array{token?: string, checkedAt?: int, failedAt?: int, unreachableSince?: int, rejected?: string} $state
     */
    public function write(array $state): void;

    /**
     * Forget everything - the next check starts from the bootstrap token.
     */
    public function clear(): void;
}
