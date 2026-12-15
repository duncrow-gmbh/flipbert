<?php

declare(strict_types=1);

namespace DuncrowGmbh\Flipbert\Licence;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * The same job as LicenceClient, for the old flipbert.at licence keys
 * (tl_settings.license): short plain keys that carry no data of their own,
 * so only the old flipbook server can say whether one exists.
 *
 * Works on the same schedule and with the same state file format: getStatus()
 * never touches the network, check() makes the one call, the first check has
 * to get through (or fail to connect) before editing is possible, and an
 * unreachable server is tolerated for $offlineGraceDays.
 *
 * An accepted key has no expiry date and no flipbook limit here - the old
 * server enforces its own limit whenever a flipbook is saved
 * (tl_flipbook::createOnServer()).
 */
final class LegacyLicenceClient
{
    public function __construct(
        private readonly string $checkUrl,
        private readonly LicenceCacheInterface $cache,
        private readonly int $checkIntervalDays,
        private readonly int $offlineGraceDays,
    ) {
    }

    public function getStatus(): LicenceStatus
    {
        $state = $this->cache->read();
        $checkedAt = $state['checkedAt'] ?? 0;
        $failedAt = $state['failedAt'] ?? 0;

        if ($failedAt > $checkedAt) {
            $nextCheckDueAt = $failedAt + LicenceClient::RETRY_AFTER_SECONDS;
        } else {
            $nextCheckDueAt = $checkedAt > 0 ? $checkedAt + $this->checkIntervalDays * 86400 : 0;
        }

        $status = isset($state['rejected'])
            ? LicenceStatus::rejected($state['rejected'])
            : LicenceStatus::fromPayload(['isValid' => true, 'packageTitle' => 'flipbert.at']);

        return $status->withCheckState($checkedAt, $failedAt, time() >= $nextCheckDueAt, $nextCheckDueAt, $state['unreachableSince'] ?? 0, $this->offlineGraceDays);
    }

    /**
     * @return string a LicenceClient::CHECK_* constant
     */
    public function check(string $key): string
    {
        $now = time();
        $answer = $this->ask($key);

        if (isset($answer['customerId'])) {
            $this->cache->write(['checkedAt' => $now]);

            return LicenceClient::CHECK_OK;
        }

        // Only this explicit "no" refuses the key - any other answer is a
        // server problem, not a statement about the licence.
        if ('customerNotFound' === ($answer['error'] ?? null)) {
            $this->cache->write(['rejected' => 'Unknown flipbert.at licence key', 'checkedAt' => $now]);

            return LicenceClient::CHECK_REJECTED;
        }

        $state = $this->cache->read();
        $state['failedAt'] = $now;
        $state['unreachableSince'] ??= $now;
        $this->cache->write($state);

        return LicenceClient::CHECK_UNREACHABLE;
    }

    /**
     * @return array<string, mixed> empty if there was no usable answer
     */
    private function ask(string $key): array
    {
        try {
            $response = (new Client(['timeout' => 5, 'connect_timeout' => 3]))->request('GET', $this->checkUrl, ['query' => ['license' => $key]]);
        } catch (GuzzleException) {
            return [];
        }

        $data = json_decode((string) $response->getBody(), true);

        return \is_array($data) ? $data : [];
    }
}
