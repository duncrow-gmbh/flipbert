<?php

declare(strict_types=1);

namespace DuncrowGmbh\Flipbert\Licence;

use Contao\System;
use Doctrine\DBAL\Connection;

/**
 * Wires the framework-agnostic LicenceClient (see README.md in this
 * folder) up for this specific app: duncrow.com's public key, its
 * /dc-ls-request endpoint, and its state files under system/config/
 * (which deployments keep - see getCachePath()).
 *
 * The licence check is local and offline-capable: the signed key decides
 * everything. Only checkNow() talks to the server - every 30 days, run in
 * the background of a backend page (LicenceCheckMenuListener), or when a
 * backend user asks for it.
 * Registered public in services.yml so tl_flipbook.php's legacy
 * (non-service) DCA callbacks can fetch it via System::getContainer().
 */
final class FlipbertLicenceService
{
    /**
     * Not a secret - see duncrow-gmbh-licence-studio-bundle's
     * config/services.yaml "dc_ls_public_key_base64" for the source of truth.
     */
    private const PUBLIC_KEY_BASE64 = 'jhBeCN3vnr0xdJuigAmv2bIGRJorl6WItP9tZeqrTb4=';
    private const API_URL = 'https://duncrow.com/dc-ls-request';

    /**
     * The old flipbert.at server, for installations with an old key. A
     * constant, not a setting: its answers are unsigned, so a configurable
     * address would let any server approve any key.
     */
    public const LEGACY_SERVER_URL = 'https://flipbert.duncrow.com';

    // tl_dc_ls_package.product in the licence studio
    public const PRODUCT = 'flipbert';

    /**
     * How often the backend checks the licence with the server on its own
     * (LicenceCheckMenuListener) - sooner when a package ended since the
     * last check (it may have been renewed meanwhile).
     */
    public const CHECK_INTERVAL_DAYS = 30;

    /**
     * Shown on the lock screen of a deactivated licence.
     */
    public const CONTACT_EMAIL = 'office@duncrow.com';

    /**
     * How long Flipbert keeps working while the licence server can't be
     * reached (retried every hour meanwhile) - after that the licence counts
     * as invalid until a check gets through (LicenceStatus::isOfflineTooLong()).
     */
    public const OFFLINE_GRACE_DAYS = 3;

    /**
     * Fallback for getUpgradeUrl() when the token carries no "upgradeUrl".
     */
    private const UPGRADE_URL = 'https://duncrow.com';

    private readonly string $stateDir;

    /** Pre-opt-in versions kept their cache here - see clearAllCaches(). */
    private readonly string $legacyCacheDir;

    /**
     * getStatus() is called many times per request (every gate asks) -
     * cached per token/domain until checkNow() changes the state.
     *
     * @var array<string, LicenceStatus>
     */
    private array $statusMemo = [];

    /**
     * $endpointOverride: only ever set when duncrow-gmbh/licence-test is
     * installed (see LicenceEndpointOverrideInterface) - otherwise null, and
     * every check goes to self::API_URL with full TLS verification.
     *
     * The LicenceClient itself is built lazily in client(), not here - the
     * override reads Contao settings, which aren't reliably loaded yet this
     * early when a DI service gets constructed.
     */
    public function __construct(
        string $projectDir,
        private readonly Connection $connection,
        private readonly LicenceEndpointOverrideInterface|null $endpointOverride = null,
    ) {
        $this->stateDir = $projectDir.'/system/config/dc_licence';
        $this->legacyCacheDir = $projectDir.'/var/cache';
    }

    private function apiUrl(): string
    {
        return $this->endpointOverride?->getApiUrl() ?: self::API_URL;
    }

    private function client(string $bootstrapToken): LicenceClient
    {
        // Port 9 ("discard") on localhost - refuses the connection at once.
        $fetchUrl = $this->endpointOverride?->isServerUnreachable() ? 'https://127.0.0.1:9/dc-ls-request' : $this->apiUrl();

        return new LicenceClient(
            self::PUBLIC_KEY_BASE64,
            $fetchUrl,
            new FileLicenceCache($this->getCachePath($bootstrapToken)),
            self::CHECK_INTERVAL_DAYS,
            insecureSsl: $this->endpointOverride?->isInsecureSsl() ?? false,
            product: self::PRODUCT,
            offlineGraceDays: self::OFFLINE_GRACE_DAYS,
        );
    }

    /**
     * One state file per API URL + bootstrap token, so switching either
     * (e.g. licence-test pointing the check at a staging server, or
     * entering a different key) never reuses an answer that came from
     * somewhere else - it starts again from the entered key.
     *
     * Under system/config/, not var/cache/: the file can hold a NEWER token
     * than the entered key (e.g. a renewal's later expiry date), so it must
     * survive deployments (Deployer shares system/config between releases)
     * and cache clears.
     *
     * Public for duncrow-gmbh/licence-test - not used by normal application
     * code. Defaults to the key saved in tl_settings.
     */
    public function getCachePath(string|null $bootstrapToken = null): string
    {
        $bootstrapToken ??= $this->savedKey();
        $url = $this->isLegacyKey($bootstrapToken) ? $this->legacyCheckUrl() : $this->apiUrl();

        return $this->stateDir.'/flipbert_'.substr(hash('sha256', $url."\n".$bootstrapToken), 0, 16).'.json';
    }

    /**
     * Deletes every stored licence state (for all URLs/tokens, plus the
     * var/cache files older versions used) - like a fresh install. Returns
     * false if a file couldn't be deleted.
     */
    public function clearAllCaches(): bool
    {
        $ok = true;
        $files = [
            ...(glob($this->stateDir.'/flipbert_*.json') ?: []),
            ...(glob($this->legacyCacheDir.'/dc_licence_flipbert*.json') ?: []),
        ];

        foreach ($files as $file) {
            $ok = @unlink($file) && $ok;
        }

        $this->statusMemo = [];

        return $ok;
    }

    /**
     * Local only - never calls the server.
     *
     * $tokenOverride/$domainOverride: test against an explicit token/domain
     * without a value saved in tl_settings yet (the licence status popup,
     * and duncrow-gmbh/licence-test's console command/backend page).
     */
    public function getStatus(string|null $tokenOverride = null, string|null $domainOverride = null): LicenceStatus
    {
        $bootstrapToken = $tokenOverride ?? $this->savedKey();
        $domain = $domainOverride ?? (string) ($_SERVER['SERVER_NAME'] ?? '');

        return $this->statusMemo[$bootstrapToken."\n".$domain] ??= match (true) {
            '' === $bootstrapToken => LicenceStatus::invalid('No licence key entered.'),
            $this->isLegacyKey($bootstrapToken) => $this->legacyClient($bootstrapToken)->getStatus(),
            default => $this->client($bootstrapToken)->getStatus($domain, $bootstrapToken),
        };
    }

    /**
     * The one API call: the automatic check (LicenceCheckController), the
     * lock screen's "Lizenzstatus prüfen", the status popup's "Jetzt beim
     * Server prüfen", or licence-test.
     *
     * @return LicenceClient::CHECK_* constant
     */
    public function checkNow(string|null $tokenOverride = null, string|null $domainOverride = null): string
    {
        $bootstrapToken = $tokenOverride ?? $this->savedKey();

        if ('' === $bootstrapToken) {
            return LicenceClient::CHECK_REJECTED;
        }

        $this->statusMemo = [];

        if ($this->isLegacyKey($bootstrapToken)) {
            return $this->legacyClient($bootstrapToken)->check($bootstrapToken);
        }

        return $this->client($bootstrapToken)->check($domainOverride ?? (string) ($_SERVER['SERVER_NAME'] ?? ''), $bootstrapToken);
    }

    /**
     * The key that counts: the duncrow.com one, otherwise an old flipbert.at
     * key - normally from its own field, but customers also paste it into the
     * duncrow.com field.
     */
    private function savedKey(): string
    {
        $key = $this->savedSetting('duncrowLicenceKey');

        if ('' !== $key && !$this->isLegacyKey($key)) {
            return $key;
        }

        return $this->savedSetting('license') ?: $key;
    }

    /**
     * The saved key if it is an old flipbert.at one, otherwise ''.
     */
    public function getLegacyKey(): string
    {
        $key = $this->savedKey();

        return $this->isLegacyKey($key) ? $key : '';
    }

    /**
     * Every duncrow.com key starts with "eyJ" (a base64-encoded JSON object,
     * see LicenceClient::verify()) - an incomplete one still counts as such
     * and is reported as invalid. Old flipbert.at keys are short plain codes.
     */
    private function isLegacyKey(string $key): bool
    {
        return '' !== $key && !str_starts_with($key, 'eyJ');
    }

    private function legacyClient(string $key): LegacyLicenceClient
    {
        return new LegacyLicenceClient(
            $this->endpointOverride?->isServerUnreachable() ? 'https://127.0.0.1:9/checkLicenses' : $this->legacyCheckUrl(),
            new FileLicenceCache($this->getCachePath($key)),
            self::CHECK_INTERVAL_DAYS,
            self::OFFLINE_GRACE_DAYS,
        );
    }

    private function legacyCheckUrl(): string
    {
        return self::LEGACY_SERVER_URL.'/checkLicenses';
    }

    /**
     * Contao's own input layer HTML-entity-encodes a plain text field's
     * value when it's submitted through the real backend form (e.g. "="
     * becomes "&#61;") - $GLOBALS['TL_CONFIG'] returns that raw,
     * still-encoded string as-is, which base64_decode() then silently
     * fails on. Decoding here (rather than at save time) also covers any
     * value that ends up in tl_settings some other way.
     */
    private function savedSetting(string $name): string
    {
        return trim(html_entity_decode((string) ($GLOBALS['TL_CONFIG'][$name] ?? ''), ENT_QUOTES));
    }

    public function hasLicenceKey(): bool
    {
        return '' !== $this->savedKey();
    }

    /**
     * The licence itself isn't valid (no key, expired, deactivated, another
     * domain ...): the flipbook module and the flipbook content elements are
     * locked completely - see LicenceLockListener. Narrower than
     * !isEditingAllowed(), which also covers a first check still pending.
     */
    public function isLocked(): bool
    {
        return !$this->getStatus()->isValid;
    }

    /**
     * Whether adding/editing a flipbook is currently allowed. Never gates
     * viewing existing flipbooks - only this.
     */
    public function isEditingAllowed(): bool
    {
        $status = $this->getStatus();

        return $status->isValid && !$status->isCheckRequired();
    }

    /**
     * Why isEditingAllowed() is false: a required licence check, or an
     * invalid licence.
     */
    public function getEditingBlockedMessage(): string
    {
        System::loadLanguageFile('tl_flipbook');
        $lang = $GLOBALS['TL_LANG']['tl_flipbook'] ?? [];
        $status = $this->getStatus();

        if ($status->isOfflineTooLong()) {
            return \sprintf($lang['licenceOffline'] ?? 'The licence server could not be reached since %s - editing is locked until a licence check gets through.', date('d.m.Y H:i', $status->unreachableSince));
        }

        if ($status->isValid && $status->isCheckRequired()) {
            return $lang['licenceCheckRequired'] ?? 'Please run the licence check first - flipbooks can only be added or edited again afterwards.';
        }

        return $lang['licenceInvalid'] ?? 'Your duncrow.com licence is not (or no longer) valid.';
    }

    /**
     * How many flipbooks the licence allows: the sum of its packages that
     * are still running (e.g. Flipbert 1 + Flipbert 5 = 6, see
     * LicenceStatus::getMaxItems()) - a generic per-site content quota, not
     * the same as the licence's "leftAmount"/website count. 0 means "no
     * limit" - either genuinely
     * unlimited, or nothing configured yet on an older token that predates
     * this field, which must stay backwards compatible rather than
     * suddenly blocking every existing customer.
     *
     * Deliberately doesn't look at isEditingAllowed() itself - that's a
     * separate, already-enforced gate (see disableFieldsIfLicenceInvalid()/
     * blockIfLicenceInvalid() in tl_flipbook.php); this only answers "how
     * many", not "is editing allowed at all".
     */
    public function getMaxItems(): int
    {
        return $this->getStatus()->getMaxItems();
    }

    /**
     * Number of currently published flipbooks, optionally excluding one
     * record (the one being saved/toggled itself, so re-saving an
     * already-published entry unchanged doesn't count against its own
     * slot). Shared by tl_flipbook.php's save_callback/toggle handling and
     * LicenceLoginCheckListener so both count the exact same way.
     */
    public function getActiveFlipbookCount(int|null $excludeId = null): int
    {
        if (null !== $excludeId) {
            return (int) $this->connection->fetchOne(
                "SELECT COUNT(*) FROM tl_flipbook WHERE published='1' AND id != ?",
                [$excludeId],
            );
        }

        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM tl_flipbook WHERE published='1'");
    }

    /**
     * All flipbooks, published or not - every entry is also created on the
     * flipbert server (tl_flipbook::createOnServer()), so creating counts
     * against the quota too, not only publishing.
     */
    public function getFlipbookCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM tl_flipbook');
    }

    /**
     * Whether a NEW flipbook may be added: licence valid, and fewer
     * flipbooks than "maxItems" exist (0 = unlimited).
     */
    public function canCreateFlipbook(): bool
    {
        if (!$this->isEditingAllowed()) {
            return false;
        }

        $maxItems = $this->getMaxItems();

        return $maxItems <= 0 || $this->getFlipbookCount() < $maxItems;
    }

    /**
     * More flipbooks EXIST than the licence allows - e.g. the licence was
     * downgraded, or a paid-for extension was cancelled. Counts every
     * entry, published or not: counting only published ones would let a
     * site with 10 books on a 1-book licence keep swapping the PDF of an
     * existing entry forever. While this is true the whole flipbook module
     * is locked (see tl_flipbook::lockIfOverQuota()) - only deleting is
     * allowed, until at most "maxItems" entries are left. Exactly AT the
     * quota is fine; only strictly over is a mismatch.
     */
    public function isOverQuota(): bool
    {
        $maxItems = $this->getMaxItems();

        return $maxItems > 0 && $this->getFlipbookCount() > $maxItems;
    }

    /**
     * Where a customer can see their licence and buy more flipbooks. The
     * licence server may send its own "upgradeUrl" in the token, so the
     * portal can move without a new release of this bundle.
     */
    public function getUpgradeUrl(): string
    {
        return (string) ($this->getStatus()->get('upgradeUrl') ?: self::UPGRADE_URL);
    }

    /**
     * The "delete flipbooks or upgrade" message shared by tl_flipbook, the
     * flipbook content elements and the login check. $html = false for
     * places that escape their output (e.g. a save_callback exception shown
     * as a widget error).
     */
    public function getOverQuotaMessage(bool $html = true): string
    {
        System::loadLanguageFile('tl_flipbook');

        $url = $this->getUpgradeUrl();
        $link = $html
            ? '<a href="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'" target="_blank" rel="noopener">'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'</a>'
            : $url;

        return \sprintf(
            $GLOBALS['TL_LANG']['tl_flipbook']['overQuota'] ?? '%2$s flipbooks exist, but your licence only allows %1$s. Please delete flipbooks until no more than %1$s are left - then you can edit, publish and unpublish them again. Need more? Upgrade your Flipbert licence: %3$s',
            $this->getMaxItems(),
            $this->getFlipbookCount(),
            $link,
        );
    }
}
