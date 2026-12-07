# Licence client kit

This folder is a self-contained "licence checking" kit for any app that
sells licences through **duncrow-gmbh/licence-studio-bundle**. It has zero
Composer dependencies (Ed25519 verification uses PHP's built-in `sodium_*`
functions, the network call uses `curl` directly) and no Contao-specific
code, so it drops into any PHP project - Contao bundle or not.

## How it works

When an order is confirmed, duncrow.com issues a small signed token
(`isValid`, `expireDate`, `domain`, `purchaseDate`, plus the licence's
packages in `items` and their sum in `maxItems`, an `upgradeUrl` for the
customer portal, ...). Your app verifies that signature locally with a
public key (not a secret - safe to hardcode).

**A licence = one domain + any number of packages**, each with its own
end (`items[].validUntil`: the package's expiry, or its payment due date
while the invoice is open; 0 = none). `LicenceStatus::getMaxItems()` adds
up only the packages still running *right now*, so a package that ends
stops counting even while the app is offline. Buying more never changes
the key the customer entered - the next check simply returns a token with
the extra package.

**The token is the licence - the app works fully offline.** `getStatus()`
never touches the network: valid = signature correct, domain matches the
site, the token said "valid" when issued, and its own `expireDate` hasn't
passed. A site that never reaches the server simply runs on its key until
that key expires.

**The server is asked every 30 days.** `getStatus()` reports `isCheckDue`
once 30 days have passed since the last check, or as soon as one of the
token's packages has ended since then (it may have been paid or renewed on
the server meanwhile). The app should then call:

- `check()` - exactly one call to `duncrow-gmbh-licence-studio-bundle`'s
  `/dc-ls-request`. A fresh token (renewal, upgrade, deactivation ...) is
  stored and used from then on. An explicit refusal (`{"error": "..."}` -
  unknown licence, wrong domain) is stored too and makes the licence
  invalid until a later check succeeds. An unreachable server changes
  nothing at first - the key keeps applying and the check is due again an
  hour later - but after `offlineGraceDays` (constructor, default 3) from
  the first failed attempt, the licence counts as invalid
  (`LicenceStatus::isOfflineTooLong()`) until a check gets through.

Flipbert runs it in the background of a backend page (see its
ARCHITECTURE.md). Tell the user what is sent: only the domain and the
licence key.

This is deliberately **not** JWT and does **not** need a shared secret on
the client - only duncrow.com holds the private key, so nothing on the
licensed app's own server can forge a "yes, I'm licensed" answer no matter
what gets edited in its local database.

## Files

| File | Purpose |
|---|---|
| `LicenceClient.php` | The whole client: cache-or-refresh logic + Ed25519 verification + the one HTTP call. |
| `LicenceStatus.php` | What `getStatus()` returns - `isValid`, `expireDate`, `isExpired()`, `daysSinceExpiry()`, `getMaxItems()` (sum of the packages running now, 0 = unlimited; plain `maxItems` for older tokens), `getItems()`, `hasItemEndedSince()`, plus `get('...')` for anything extra. |
| `LicenceCacheInterface.php` | Where the last verified token is stored (`read()`/`write()`/`clear()`). Implement this yourself if a plain file doesn't fit (e.g. store it in a settings table instead). |
| `FileLicenceCache.php` | Default implementation: one small JSON file. Good enough unless you have a reason not to. |

## Copying this into a different bundle/app

1. Copy this whole `Licence/` folder into the new bundle's `src/`.
2. Find-and-replace the namespace `DuncrowGmbh\Flipbert\Licence` with
   whatever fits the new bundle (e.g. `Acme\Foo\Licence`).
3. Get the current Ed25519 **public** key from
   `duncrow-gmbh-licence-studio-bundle/config/services.yaml`
   (`dc_ls_public_key_base64` parameter) - it's not a secret, copy the
   exact value.
4. Wire up a `LicenceClient` somewhere central in the new app (see
   examples below) with that public key, the API URL
   (`https://duncrow.com/dc-ls-request`), and a cache location.

That's it - nothing else in this folder needs to change. If the new
product doesn't need anything beyond a plain yes/no licence, skip straight
to "Minimal integration" below and never look at `get()` at all.

## Minimal integration - just "is this licensed at all?"

```php
$client = new LicenceClient(
    publicKeyBase64: 'jhBeCN3vnr0xdJuigAmv2bIGRJorl6WItP9tZeqrTb4=', // from step 3 above
    apiUrl: 'https://duncrow.com/dc-ls-request',
    cache: new FileLicenceCache('/path/to/var/dc_licence.json'),
);

$status = $client->getStatus('example.com', $storedBootstrapToken);

if (!$status->isValid) {
    // block the "edit"/"add" action - but never block viewing existing content
}
```

That's the entire integration for an app that only ever needs a yes/no
answer - no `expireDate` handling, no extra fields, nothing else to build.

## Fuller integration - item quota + local file-tamper check

```php
$status = $client->getStatus($domain, $bootstrapToken);
$maxItems = $status->getMaxItems(); // 0 = unlimited

if (!$status->isValid) {
    throw new \RuntimeException('Licence is not valid.');
}

// Count ALL of your records, not only published ones - otherwise existing
// entries can be reused forever. Over the quota: allow deleting only, and
// link to $status->get('upgradeUrl') (see flipbert's tl_flipbook::lockIfOverQuota()).
if ($maxItems > 0 && $myRecordCount > $maxItems) {
    throw new \RuntimeException('Too many items for this licence - delete some or upgrade.');
}

// Local file-tamper check - purely local, no API call, no real crypto:
// store sha256(file contents) whenever a valid-licence save happens, and
// compare it before allowing the next edit.
$currentHash = hash_file('sha256', $pdfPath);
if ($currentHash !== $storedHash && !$status->isValid) {
    throw new \RuntimeException('File changed outside of a licensed edit.');
}
```

**Why the file hash is unsigned and purely local, on purpose:** any check
that must work with zero API calls runs entirely inside an environment the
end customer fully controls. A secret used to sign/HMAC the hash either
ships with the app (in which case it isn't a secret, and a determined user
can compute the same signature themselves) or stays server-side (in which
case checking it needs the API call this is specifically avoiding). There
is no third option - this is a structural limit, not a missing feature.
A plain hash comparison stops casual/accidental file swaps; it will never
stop someone who deliberately edits both the file and its stored hash
together, and that's an accepted trade-off, not a bug.

## Showing "licence expired" without ever hiding content

```php
if ($status->isExpired() && $status->daysSinceExpiry() >= 60) {
    // show a small, non-blocking "licence expired" notice
}
// The content itself (e.g. a PDF viewer) should render unconditionally,
// regardless of licence state - a client's public website breaking
// because of an internal licence problem is worse than a missed payment.
```

## Tuning the schedule

`checkIntervalDays` (default 30) is a constructor argument - how often the
check is due. Store the state (`LicenceCacheInterface`) somewhere that survives
deployments: it can hold a newer token than the key the customer entered.
