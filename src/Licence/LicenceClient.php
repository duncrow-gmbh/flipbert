<?php

declare(strict_types=1);

namespace DuncrowGmbh\Flipbert\Licence;

/**
 * Verifies a duncrow.com licence token locally, and refreshes it from the
 * server every $checkIntervalDays. See README.md in this folder for how this
 * fits together and how to copy it into a different app.
 *
 * Design in short:
 * - getStatus() never touches the network. The signed token itself carries
 *   everything (valid, expiry date, domain, maxItems ...), so the app works
 *   fully without the licence server.
 * - Once the check is due (isCheckDue), the app calls check(): exactly one
 *   call that stores the fresh token. An unreachable server changes nothing
 *   at first - the check is retried every hour - but if no attempt gets
 *   through for $offlineGraceDays, the licence counts as invalid until one
 *   does (LicenceStatus::isOfflineTooLong()). Otherwise blocking the
 *   licence server would keep a deactivated key working forever.
 *
 * No JWT library, no HTTP client library - Ed25519 verification uses PHP's
 * built-in sodium_* functions, and the one network call uses cURL directly,
 * so this file (plus its siblings in this folder) has zero Composer
 * dependencies and drops into any PHP project.
 */
final class LicenceClient
{
    public const CHECK_OK = 'ok';
    public const CHECK_REJECTED = 'rejected';
    public const CHECK_UNREACHABLE = 'unreachable';

    /** After a failed attempt, the check is due again this much later. */
    public const RETRY_AFTER_SECONDS = 3600;

    /**
     * $insecureSsl: skips TLS certificate verification on the one HTTP
     * call - ONLY ever set this to true when testing against a local dev
     * instance with a self-signed certificate (see duncrow-gmbh/licence-test,
     * the only thing that can switch it on). Leave it false for anything
     * real: it would let a network attacker intercept and forge the
     * server's response.
     */
    public function __construct(
        private readonly string $publicKeyBase64,
        private readonly string $apiUrl,
        private readonly LicenceCacheInterface $cache,
        private readonly int $checkIntervalDays = 30,
        private readonly bool $insecureSsl = false,
        // The product this app is (e.g. "flipbert"): tokens issued for
        // another product of the same licence studio are refused. '' = any.
        private readonly string $product = '',
        // How long the licence keeps working while the server can't be
        // reached, counted from the first failed attempt.
        private readonly int $offlineGraceDays = 3,
    ) {
    }

    /**
     * Purely local - never calls the server.
     *
     * @param string $domain         this installation's own domain, exactly as registered
     *                               ('' skips the domain comparison, e.g. on the console)
     * @param string $bootstrapToken the key the customer entered - used until the server
     *                               has handed out a newer one
     */
    public function getStatus(string $domain, string $bootstrapToken): LicenceStatus
    {
        $state = $this->cache->read();
        $status = $this->buildStatus($state, $domain, $bootstrapToken);

        $lastCheckedAt = $state['checkedAt'] ?? 0;
        // Attempts that didn't reach the server since the last real check - see check().
        $lastFailedAt = $state['failedAt'] ?? 0;
        $unreachableSince = $state['unreachableSince'] ?? 0;

        if ($lastFailedAt > $lastCheckedAt) {
            $nextCheckDueAt = $lastFailedAt + self::RETRY_AFTER_SECONDS;
        } else {
            $nextCheckDueAt = $lastCheckedAt > 0 ? $lastCheckedAt + $this->checkIntervalDays * 86400 : 0;
        }

        // A package ran out since the last check (unpaid by its due date,
        // or its term ended): ask now rather than at the regular interval -
        // it may well have been paid or renewed on the server meanwhile.
        $isCheckDue = time() >= $nextCheckDueAt || $status->hasItemEndedSince(max($lastCheckedAt, $lastFailedAt));

        return $status->withCheckState($lastCheckedAt, $lastFailedAt, $isCheckDue, $nextCheckDueAt, $unreachableSince, $this->offlineGraceDays);
    }

    /**
     * The one network call. Sends the domain and the current token; the
     * server answers with a freshly signed token reflecting the licence's
     * current state.
     *
     * @return self::CHECK_* constant
     */
    public function check(string $domain, string $bootstrapToken): string
    {
        $state = $this->cache->read();
        $now = time();

        $fresh = $this->fetchFreshToken($domain, $state['token'] ?? $bootstrapToken);

        if (\is_string($fresh) && null !== $this->verify($fresh)) {
            $this->cache->write(['token' => $fresh, 'checkedAt' => $now]);

            return self::CHECK_OK;
        }

        // The server answered and refused the token (deleted licence, wrong
        // domain ...) - a definitive answer, kept until a later check
        // succeeds or a different key is entered.
        if (\is_array($fresh)) {
            $this->cache->write(['rejected' => $fresh['error'], 'checkedAt' => $now]);

            return self::CHECK_REJECTED;
        }

        // Unreachable (or an unusable answer): keep working with the key we
        // have, retry in an hour - and remember since when, for the grace
        // period (see getStatus()). A successful or refused check above
        // writes a fresh state without it.
        $state['failedAt'] = $now;
        $state['unreachableSince'] ??= $now;
        unset($state['skippedAt']);
        $this->cache->write($state);

        return self::CHECK_UNREACHABLE;
    }

    /**
     * @param array{token?: string, checkedAt?: int, failedAt?: int, unreachableSince?: int, rejected?: string} $state
     */
    private function buildStatus(array $state, string $domain, string $bootstrapToken): LicenceStatus
    {
        if (isset($state['rejected'])) {
            return LicenceStatus::rejected($state['rejected']);
        }

        $payload = isset($state['token']) ? $this->verify($state['token']) : null;
        $payload ??= '' !== $bootstrapToken ? $this->verify($bootstrapToken) : null;

        if (null === $payload) {
            return LicenceStatus::invalid('' === $bootstrapToken ? 'No licence key entered.' : 'Licence key signature is invalid.');
        }

        // The same domain comparison the server does - a key copied to
        // another site doesn't work there, with or without the server.
        $licensedDomain = strtolower(trim((string) ($payload['domain'] ?? '')));

        if ('' !== $domain && '' !== $licensedDomain && strtolower(trim($domain)) !== $licensedDomain) {
            return LicenceStatus::invalid('Domain does not match this licence.');
        }

        // A licence for another product (same signing key) must not unlock
        // this one. Tokens without a product (issued before the field
        // existed) are accepted.
        $licensedProduct = strtolower(trim((string) ($payload['product'] ?? '')));

        if ('' !== $this->product && '' !== $licensedProduct && strtolower($this->product) !== $licensedProduct) {
            return LicenceStatus::invalid('This licence is for another product.');
        }

        return LicenceStatus::fromPayload($payload);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function verify(string $token): array|null
    {
        $parts = explode('.', $token, 2);

        if (2 !== \count($parts)) {
            return null;
        }

        [$encodedJson, $encodedSignature] = $parts;
        $json = base64_decode($encodedJson, true);
        $signature = base64_decode($encodedSignature, true);

        if (false === $json || false === $signature || \SODIUM_CRYPTO_SIGN_BYTES !== \strlen($signature)) {
            return null;
        }

        $publicKey = base64_decode($this->publicKeyBase64, true);

        if (false === $publicKey || !sodium_crypto_sign_verify_detached($signature, $json, $publicKey)) {
            return null;
        }

        try {
            $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return \is_array($payload) ? $payload : null;
    }

    /**
     * @return string|array{error: string}|null the fresh token; ['error' => ...] if the
     *                                          server answered but refused it; null if
     *                                          there was no usable answer at all
     */
    private function fetchFreshToken(string $domain, string $currentToken): string|array|null
    {
        if (!\function_exists('curl_init')) {
            return null;
        }

        $ch = curl_init($this->apiUrl);

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['domain' => $domain, 'licenceKey' => $currentToken]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_SSL_VERIFYPEER => !$this->insecureSsl,
            CURLOPT_SSL_VERIFYHOST => $this->insecureSsl ? 0 : 2,
        ]);

        $body = curl_exec($ch);
        $failed = 0 !== curl_errno($ch) || 200 !== curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($failed || !\is_string($body)) {
            return null;
        }

        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        if (!\is_array($data)) {
            return null;
        }

        if (\is_string($data['token'] ?? null)) {
            return $data['token'];
        }

        if (\is_string($data['error'] ?? null)) {
            return ['error' => $data['error']];
        }

        return null;
    }
}
