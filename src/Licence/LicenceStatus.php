<?php

declare(strict_types=1);

namespace DuncrowGmbh\Flipbert\Licence;

/**
 * Result of a licence check - always worked out locally from the signed
 * token (see LicenceClient), never from a live server answer.
 *
 * `isValid` already includes the expiry date: a token that said "valid"
 * when it was issued stops being valid once its own expireDate has passed,
 * with or without the server. Anything else a package's tokens carry (e.g.
 * "maxItems", "packageTitle", "purchaseDate") is available via get().
 */
final class LicenceStatus
{
    /**
     * @param array<string, mixed> $raw the full verified payload
     */
    private function __construct(
        public readonly bool $isValid,
        public readonly int $expireDate,
        private readonly array $raw,
        public readonly string|null $serverError = null,
        public readonly string|null $localError = null,
        public readonly int $lastCheckedAt = 0,
        public readonly int $lastFailedAt = 0,
        public readonly bool $isCheckDue = false,
        public readonly int $nextCheckDueAt = 0,
        public readonly int $unreachableSince = 0,
        private readonly int $offlineGraceDays = 0,
    ) {
    }

    /**
     * @param array<string, mixed> $payload a verified token payload
     */
    public static function fromPayload(array $payload): self
    {
        $expireDate = (int) ($payload['expireDate'] ?? 0);
        $isExpired = $expireDate > 0 && $expireDate < time();

        return new self(
            (bool) ($payload['isValid'] ?? false) && !$isExpired,
            $expireDate,
            $payload,
        );
    }

    /**
     * No usable token: none entered, a broken signature, or a token for a
     * different domain ($localError says which).
     */
    public static function invalid(string|null $localError = null): self
    {
        return new self(false, 0, [], null, $localError);
    }

    /**
     * The server was asked and explicitly refused the token (unknown
     * licence, wrong domain, ...) - stays like this until a later check
     * succeeds or a different key is entered.
     */
    public static function rejected(string $serverError): self
    {
        return new self(false, 0, [], $serverError);
    }

    /**
     * Same status, plus when the server was last asked / last couldn't be
     * reached, and whether the next check is due. No longer valid once the
     * server couldn't be reached for $offlineGraceDays.
     */
    public function withCheckState(int $lastCheckedAt, int $lastFailedAt, bool $isCheckDue, int $nextCheckDueAt, int $unreachableSince = 0, int $offlineGraceDays = 0): self
    {
        $status = new self($this->isValid, $this->expireDate, $this->raw, $this->serverError, $this->localError, $lastCheckedAt, $lastFailedAt, $isCheckDue, $nextCheckDueAt, $unreachableSince, $offlineGraceDays);

        if (!$status->isOfflineTooLong()) {
            return $status;
        }

        return new self(false, $this->expireDate, $this->raw, $this->serverError, $this->localError, $lastCheckedAt, $lastFailedAt, $isCheckDue, $nextCheckDueAt, $unreachableSince, $offlineGraceDays);
    }

    /**
     * When the licence stops working if the server still can't be reached
     * (0 = the last attempt got through).
     */
    public function getOfflineLockAt(): int
    {
        return $this->unreachableSince > 0 && $this->offlineGraceDays > 0 ? $this->unreachableSince + $this->offlineGraceDays * 86400 : 0;
    }

    /**
     * The licence server couldn't be reached for the whole grace period -
     * the licence is invalid until a check gets through.
     */
    public function isOfflineTooLong(): bool
    {
        $lockAt = $this->getOfflineLockAt();

        return $lockAt > 0 && $lockAt <= time();
    }

    /**
     * Any extra field the payload carries beyond isValid/expireDate.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->raw[$key] ?? $default;
    }

    /**
     * The licence's packages (e.g. "Flipbert 1" + "Flipbert 5"), each with
     * its own end ("validUntil", 0 = none). Empty for tokens issued before
     * licences had packages - those only carry the plain "maxItems".
     *
     * @return list<array{amount: int, validUntil: int, package: string, paid: bool}>
     */
    public function getItems(): array
    {
        $items = [];

        foreach ((array) $this->get('items', []) as $item) {
            if (\is_array($item)) {
                $items[] = [
                    'amount' => (int) ($item['amount'] ?? 0),
                    'validUntil' => (int) ($item['validUntil'] ?? 0),
                    'package' => (string) ($item['package'] ?? ''),
                    'paid' => (bool) ($item['paid'] ?? false),
                ];
            }
        }

        return $items;
    }

    /**
     * How many items (flipbooks) the licence allows right now, 0 = no
     * limit. Worked out from the packages that are still running at this
     * moment - so a package that ends (or an order that wasn't paid by its
     * due date) stops counting even while the app works offline between
     * two licence checks. Older tokens without packages: plain "maxItems".
     */
    public function getMaxItems(int|null $now = null): int
    {
        $items = $this->getItems();

        if ([] === $items) {
            return max(0, (int) $this->get('maxItems', 0));
        }

        $now ??= time();
        $sum = 0;

        foreach ($items as $item) {
            if (0 !== $item['validUntil'] && $item['validUntil'] <= $now) {
                continue;
            }

            // A package without a limit makes the whole licence unlimited.
            if ($item['amount'] <= 0) {
                return 0;
            }

            $sum += $item['amount'];
        }

        // Every package has run out - the licence itself is expired then
        // (isValid), this just must not turn into "0 = unlimited".
        return max(1, $sum);
    }

    /**
     * Whether a package ran out after $since (e.g. the last server check) -
     * worth asking the server again: it may have been paid or renewed in
     * the meantime.
     */
    public function hasItemEndedSince(int $since, int|null $now = null): bool
    {
        $now ??= time();

        foreach ($this->getItems() as $item) {
            if ($item['validUntil'] > $since && $item['validUntil'] <= $now) {
                return true;
            }
        }

        return false;
    }

    public function isExpired(): bool
    {
        return $this->expireDate > 0 && $this->expireDate < time();
    }

    /**
     * 0 if not expired (or never expires).
     */
    public function daysSinceExpiry(): int
    {
        if (!$this->isExpired()) {
            return 0;
        }

        return (int) floor((time() - $this->expireDate) / 86400);
    }

    /**
     * A due check for a licence that was never confirmed online (new
     * installation, or the state file was deleted): editing waits for it.
     * The backend runs it automatically on the next page view. If that
     * attempt can't reach the server, the grace period applies instead.
     */
    public function isCheckRequired(): bool
    {
        return $this->isCheckDue && 0 === $this->lastCheckedAt && 0 === $this->unreachableSince;
    }
}
