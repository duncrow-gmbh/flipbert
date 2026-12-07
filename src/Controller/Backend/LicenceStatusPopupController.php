<?php

declare(strict_types=1);

namespace DuncrowGmbh\Flipbert\Controller\Backend;

use DuncrowGmbh\Flipbert\Licence\FlipbertLicenceService;
use DuncrowGmbh\Flipbert\Licence\LicenceClient;
use DuncrowGmbh\Flipbert\Licence\LicenceStatus;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Backend-only popup (opened via Backend.openModalIframe() from
 * tl_settings.php's "duncrowLicenceKey" wizard button) showing what a
 * licence key actually resolves to: package, expiry, and the website/
 * active-flipbook quotas - so an admin can check a key (including one
 * they just typed but haven't saved yet) without leaving the settings
 * screen.
 *
 * "_scope: backend" means Contao's security firewall already requires an
 * authenticated backend user for this route - no separate auth check
 * needed here.
 */
#[Route(
    '/contao/flipbert/licence-status',
    name: self::class,
    defaults: ['_scope' => 'backend'],
)]
class LicenceStatusPopupController
{
    public function __construct(
        private readonly FlipbertLicenceService $licenceService,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $token = trim((string) $request->query->get('token', ''));
        $domain = (string) ($_SERVER['SERVER_NAME'] ?? $request->getHost());

        if ('' === $token) {
            return new Response($this->renderPage('<p class="empty">Bitte zuerst einen Lizenzschlüssel eingeben.</p>'), Response::HTTP_OK);
        }

        // "Jetzt beim Server prüfen" link below - the user explicitly asks
        // for it, so this is one of the few places allowed to call the
        // licence server (everything else only reads the key locally).
        $checkResult = $request->query->getBoolean('refresh') ? $this->licenceService->checkNow($token, $domain) : null;
        $status = $this->licenceService->getStatus($token, $domain);
        $refreshLink = $this->refreshLink($request, $checkResult);

        if (null !== $status->serverError) {
            return new Response($this->renderPage('<p class="empty error">Der Lizenzserver hat diesen Lizenzschlüssel abgelehnt: '.htmlspecialchars($status->serverError, ENT_QUOTES, 'UTF-8').'</p>'.$refreshLink), Response::HTTP_OK);
        }

        if (!$status->isValid && 0 === $status->expireDate && null === $status->get('packageTitle')) {
            // Nothing usable in the key at all (bad signature, wrong domain)
            // - isValid alone can also mean "correctly verified but
            // deactivated/expired", which still has real data worth showing
            // below, so this only catches the "no data whatsoever" case.
            $reason = 'Domain does not match this licence.' === $status->localError
                ? 'Dieser Lizenzschlüssel gehört zu einer anderen Domain.'
                : 'Dieser Lizenzschlüssel ist ungültig (Signatur nicht korrekt - bitte den Schlüssel vollständig einfügen).';

            return new Response($this->renderPage('<p class="empty error">'.$reason.'</p>'.$refreshLink), Response::HTTP_OK);
        }

        $maxItems = $status->getMaxItems();
        $activeItems = $this->licenceService->getActiveFlipbookCount();
        $leftAmount = $status->get('leftAmount');
        $packageTitle = (string) $status->get('packageTitle', '');

        $rows = [
            ['Paket', $packageTitle !== '' ? $packageTitle : '(unbenannt)'],
            ['Status', $this->statusLabel($status)],
            ['Läuft ab', $status->expireDate > 0 ? date('d.m.Y', $status->expireDate) : 'läuft nie ab'],
            ['Max. Webseiten (dieser Lizenzschlüssel)', null !== $leftAmount ? $leftAmount.' verbleibend' : 'n/a'],
            ['Max. Flipbooks', $maxItems > 0 ? $maxItems.' (angelegt: '.$this->licenceService->getFlipbookCount().', aktiv: '.$activeItems.')' : 'unbegrenzt (aktuell aktiv: '.$activeItems.')'],
        ];

        // One row per package - each has its own term (and, while unpaid,
        // its payment due date as end).
        foreach ($status->getItems() as $item) {
            $ended = 0 !== $item['validUntil'] && $item['validUntil'] <= time();
            $rows[] = [
                'Paket: '.($item['package'] ?: '?'),
                ($item['amount'] > 0 ? $item['amount'].' Flipbook(s)' : 'unbegrenzt')
                .(0 === $item['validUntil'] ? ', unbefristet' : ($ended ? ', abgelaufen am ' : ', bis ').date('d.m.Y', $item['validUntil']))
                .($item['paid'] ? '' : ' (Rechnung offen)'),
            ];
        }

        $rows[] = ['Letzte Prüfung beim Server', $status->lastCheckedAt > 0 ? date('d.m.Y H:i', $status->lastCheckedAt) : 'noch nie (Daten aus dem Lizenzschlüssel)'];
        if ($status->unreachableSince > 0) {
            $rows[] = ['Lizenzserver nicht erreichbar seit', date('d.m.Y H:i', $status->unreachableSince).($status->isOfflineTooLong() ? ' - Bearbeitung gesperrt' : ' - gesperrt ab '.date('d.m.Y H:i', $status->getOfflineLockAt()).', falls keine Verbindung zustande kommt')];
        }

        $rows[] = ['Nächste automatische Prüfung', $status->isCheckDue ? 'jetzt fällig (läuft beim nächsten Seitenaufruf im Backend)' : 'ab '.date('d.m.Y', $status->nextCheckDueAt)];

        $html = '<table>';

        foreach ($rows as [$label, $value]) {
            $html .= '<tr><th>'.htmlspecialchars($label, ENT_QUOTES, 'UTF-8').'</th><td>'.htmlspecialchars($value, ENT_QUOTES, 'UTF-8').'</td></tr>';
        }

        $html .= '</table>'.$refreshLink;

        return new Response($this->renderPage($html), Response::HTTP_OK);
    }

    private function refreshLink(Request $request, string|null $checkResult): string
    {
        $url = $request->getPathInfo().'?'.http_build_query(['token' => $request->query->get('token', ''), 'refresh' => 1]);
        $note = match ($checkResult) {
            LicenceClient::CHECK_OK => '<span class="note">Gerade eben beim Server geprüft ('.date('H:i:s').').</span> ',
            LicenceClient::CHECK_UNREACHABLE => '<span class="note error">Server nicht erreichbar - neuer Versuch in einer Stunde, nach '.FlipbertLicenceService::OFFLINE_GRACE_DAYS.' Tagen ohne Verbindung wird die Bearbeitung gesperrt.</span> ',
            default => '',
        };
        $title = 'Macht EINE Anfrage an den Lizenzserver (Domain + Lizenzschlüssel) und holt den aktuellen Stand Ihrer Lizenz.';

        return '<p class="actions">'.$note.'<a href="'.htmlspecialchars($request->getBaseUrl().$url, ENT_QUOTES, 'UTF-8').'" title="'.$title.'">Jetzt beim Server prüfen</a></p>';
    }

    private function statusLabel(LicenceStatus $status): string
    {
        if ($status->isValid) {
            return 'gültig';
        }

        if ($status->isExpired()) {
            return 'abgelaufen (seit '.$status->daysSinceExpiry().' Tag(en))';
        }

        return 'ungültig / deaktiviert';
    }

    private function renderPage(string $bodyHtml): string
    {
        return <<<HTML
            <!DOCTYPE html>
            <html lang="de">
            <head>
                <meta charset="utf-8">
                <title>Lizenzstatus</title>
                <style>
                    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #fff; color: #23262b; margin: 0; padding: 1.5rem; font-size: .9rem; }
                    table { width: 100%; border-collapse: collapse; }
                    th, td { text-align: left; padding: .5rem .25rem; border-bottom: 1px solid #eee; vertical-align: top; }
                    th { color: #666; font-weight: 600; width: 45%; }
                    .empty { color: #666; }
                    .error { color: #b3261e; }
                    .actions { margin-top: 1rem; }
                    .note { color: #666; }
                </style>
            </head>
            <body>
                {$bodyHtml}
            </body>
            </html>
            HTML;
    }
}
