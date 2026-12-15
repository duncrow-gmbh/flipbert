# FlipBert — architecture

Software design document for `duncrow-gmbh/flipbert`. This covers **two
unrelated systems that happen to live in the same bundle** — keeping them
apart is the single most important thing to understand here.

## 1. Two separate licensing systems — don't confuse them

| | flipbert.at hosting licence | duncrow.com Licence Studio |
|---|---|---|
| **What it gates** | Whether flipbert.at will host/render your flipbook at all | Whether you're allowed to add/edit flipbooks in *this* Contao backend |
| **Fields** | `tl_settings.license` (server address: `FlipbertLicenceService::LEGACY_SERVER_URL`) | `tl_settings.duncrowLicenceKey` |
| **How it's checked** | Live HTTP calls to `$server/create`, `$server/delete`, `$server/checkLicenses` (`tl_flipbook.php`'s `createOnServer()`/`deleteOnServer()`, `tl_settings.php`'s `checkLicenses()`) | `src/Licence/` — see §2 below |
| **Pre-existing?** | Yes - now legacy, only used while `tl_settings.license` is filled | New - the licence for new installations |

A valid licence always gates adding/editing a flipbook: the duncrow.com
one, or - since 2.1.1 - an old flipbert.at key that the old server confirms
(`LegacyLicenceClient`: `$server/checkLicenses`, same 30-day schedule and
grace period, no expiry date, no local flipbook limit). A duncrow.com key
takes precedence if both are entered. An old key is also recognised in the
duncrow.com field (`FlipbertLicenceService::savedKey()`). The
flipbert.at calls only run on installations that still have an old key in
`tl_settings.license`: with that field empty, `createOnServer()` and
`checkLicenses()` skip the server entirely, and `deleteOnServer()` only
calls it for flipbooks that got a `flipbook_id` from it. Flipbooks render
locally from their PDF either way - `flipbook_id` is stored, never read.

## 2. The duncrow.com licence check

This is a copy of the reusable client kit described in
**[src/Licence/README.md](src/Licence/README.md)** — read that first, it
covers the actual design (the key works offline, the server is only asked
with the user's consent, why the file-tamper hash is deliberately
unsigned, how to copy this kit into a different app). This section only
covers how *this* bundle wires it up.

**Automatic check:** every 30 days (`FlipbertLicenceService::CHECK_INTERVAL_DAYS`),
or as soon as a package ended (it may have been renewed meanwhile), any
backend page gets a "Lizenz wird geprüft …" indicator in the header
(`LicenceCheckMenuListener`). It runs the one API call in the background
(`LicenceCheckController`, sending domain + licence key) without
interrupting the user. A note at the top of the flipbook list and the
licence key field say what is sent. If the server is unreachable, it is
retried every hour and editing keeps working for 3 days from the first
failed attempt (`OFFLINE_GRACE_DAYS`; the list and the header show until
when). After that the licence counts as invalid ("Keine Verbindung zum
Lizenzserver" lock screen, "Erneut prüfen") until a check gets through -
otherwise blocking duncrow.com would keep a deactivated key working forever.
The stored state (latest token, last check, outage start) lives in
`system/config/dc_licence/`, which deployments keep.

**Invalid licence = locked module** (`LicenceLockListener`): no key,
expired, deactivated (e.g. an unpaid renewal), rejected. The flipbook list
stays visible behind a lock screen with the reason, "Lizenzstatus prüfen"
(one check now), "Lizenz verlängern" (`upgradeUrl`) and office@duncrow.com.
Nothing can be edited, created, copied, deleted or published. Flipbook
content elements become read-only (`FlipbookContentLicenceListener`).

**Seals** (`Security/FlipbookSeal`, `tl_flipbook.licenceSeal`): an HMAC
(keyed with `kernel.secret`) over the flipbook's PDF reference, path and
contents, set on every licensed save and after every valid check. While the
licence is invalid, the website only shows flipbooks whose seal matches. A
PDF swapped in the database or on disk disappears until the licence is
valid again. Existing flipbooks were sealed once by `FlipbookSealMigration`.

```
tl_settings.duncrowLicenceKey  (paste the key you got at duncrow.com registration)
            │
            ▼
FlipbertLicenceService  (src/Licence/FlipbertLicenceService.php)
            │  wraps LicenceClient with this app's public key,
            │  API URL, and a cache file under var/cache/
            ▼
tl_flipbook.php's DCA callbacks:
  - onload_callback  "disableFieldsIfLicenceInvalid"
        → disables title/pdf/thumbnail + shows an error banner
  - save_callback on "pdf"  "blockIfLicenceInvalid"
        → hard stop even on a direct POST; also (re)stores pdfHash
  - save_callback on "title"  "createOnServer" now also checks the licence
        first (the flipbert.at hosting call shouldn't run for a
        not-currently-licensed edit either)
```

**The flipbook quota** (`FlipbertLicenceService::getMaxItems()`): the
licence allows as many flipbooks as its packages add up to (e.g. Flipbert
1 + Flipbert 5 = 6), counting only packages that are still running at this
moment - see `LicenceStatus::getMaxItems()`. 0 = unlimited. Every
flipbook counts, published or not (each one also exists on flipbert.at):

| Situation | Effect |
|---|---|
| fewer flipbooks than allowed | everything works |
| exactly at the limit | no new/copied flipbooks (`blockCreateIfQuotaReached`); editing, publishing, unpublishing still work |
| **more** flipbooks than allowed (downgrade, cancelled/expired package) | the whole module is locked (`lockIfOverQuota`): no editing, "edit all", publishing, unpublishing, creating or copying - **only deleting**, until at most the allowed number is left. The error says how many to delete and links to `upgradeUrl` (the customer portal) to buy more. Flipbook content elements can't be saved either (`FlipbookContentLicenceListener`), and the backend login shows the same message (`LicenceLoginCheckListener`). |

Counting only *published* books would let a site with 10 books on a
1-book licence keep swapping the PDFs of its existing entries forever -
that's why the lock counts all of them. `notEditable` makes DC_Table
refuse edit/editAll/overrideAll/toggle/create/copy by itself; the custom
quick-toggle (`toggleVisibility()`) bypasses DC_Table and is guarded
separately.

A newly bought package reaches this site with the next licence check
("Lizenz jetzt prüfen"); a package that ends - or an order that isn't paid
by its due date - drops out on time even offline, and the check prompt
appears right away (the package may have been paid or renewed meanwhile).

**Viewing existing flipbooks on the front end is never gated by any of
this** — only the backend add/edit path. A licence problem on this side
should never be able to take down a client's public website.

**The local file-tamper check** (`tl_flipbook.pdfHash`): a plain
`sha256(file contents)`, recorded whenever a valid-licence save happens,
compared before allowing the next edit. See the Licence kit's README for
why this is intentionally unsigned rather than tied to the licence key —
short version: any check that must work with zero API calls runs entirely
inside an environment the customer fully controls, so there's no secret
that could make it airtight without reintroducing the API call the whole
design is meant to avoid.

## 3. What you have to configure

| Where | What |
|---|---|
| **Required** — `tl_settings` → Flipbook settings → "Duncrow licence key" | Paste the token you received when registering on duncrow.com. Alternatively an old flipbert.at key in "Licence key (old, flipbert.at)". Both empty = no editing allowed anywhere (existing flipbooks still display fine). |
| Nothing else | The upgrade link comes from the licence token (`upgradeUrl`, set in the licence studio), falling back to `https://duncrow.com`. The public key is already embedded in `FlipbertLicenceService`; the check interval (30 days, `FlipbertLicenceService::CHECK_INTERVAL_DAYS`) is a fixed default. |

## 4. Testing the licence lifecycle

All testing tools (the `flipbert:licence` command, the alternative licence
server / skip-SSL settings, the "Lizenz-Test" backend page) are in
**duncrow-gmbh/licence-test** - see its README.md for the walkthrough. This
bundle only defines `Licence/LicenceEndpointOverrideInterface`, which that
bundle implements; without it, every check goes to duncrow.com with full
TLS verification.
