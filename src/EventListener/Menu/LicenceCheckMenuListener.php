<?php

declare(strict_types=1);

namespace DuncrowGmbh\Flipbert\EventListener\Menu;

use Contao\BackendUser;
use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\CoreBundle\Event\MenuEvent;
use Contao\System;
use DuncrowGmbh\Flipbert\Controller\Backend\LicenceCheckController;
use DuncrowGmbh\Flipbert\Licence\FlipbertLicenceService;
use Knp\Menu\Util\MenuManipulator;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Routing\RouterInterface;

/**
 * The automatic licence check: once it's due (every 30 days, or after a
 * package ended - see LicenceClient::getStatus()), any backend page gets a
 * small "Lizenz wird geprüft …" indicator in the header that runs the check
 * in the background (LicenceCheckController) - the user keeps working
 * undisturbed. Same place Contao shows its own background jobs.
 *
 * The check sends only the domain and the licence key, see the note on the
 * flipbook list (LicenceLockListener::addPrivacyNote()).
 *
 * The result is also dispatched as a "flipbert:licence-checked" event, so
 * the lock screen can reload itself once a renewal arrived.
 *
 * While the server can't be reached (retried every hour, editing locked
 * after FlipbertLicenceService::OFFLINE_GRACE_DAYS), the header shows that
 * between the retries too, with the date of the lock.
 */
#[AsEventListener]
class LicenceCheckMenuListener
{
    public function __construct(
        private readonly Security $security,
        private readonly FlipbertLicenceService $licenceService,
        private readonly RouterInterface $router,
        private readonly ContaoCsrfTokenManager $tokenManager,
    ) {
    }

    public function __invoke(MenuEvent $event): void
    {
        if ('headerMenu' !== $event->getTree()->getName() || !$this->security->getUser() instanceof BackendUser) {
            return;
        }

        if (!$this->licenceService->hasLicenceKey()) {
            return;
        }

        $status = $this->licenceService->getStatus();

        if ($status->isCheckDue) {
            $label = $this->renderIndicator();
        } elseif ($status->unreachableSince > 0) {
            $label = $this->renderOfflineBadge();
        } else {
            return;
        }

        $item = $event->getFactory()
            ->createItem('flipbert-licence-check')
            ->setLabel($label)
            ->setExtra('safe_label', true)
            ->setExtra('translation_domain', false)
        ;

        $event->getTree()->addChild($item);
        (new MenuManipulator())->moveToFirstPosition($item);
    }

    private function renderIndicator(): string
    {
        System::loadLanguageFile('flipbert_licence');
        $lang = $GLOBALS['TL_LANG']['flipbert_licence'];
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

        $url = $e($this->router->generate(LicenceCheckController::class));
        $token = $e($this->tokenManager->getDefaultTokenValue());
        $title = $e(\sprintf($lang['badgeTitle'], FlipbertLicenceService::CHECK_INTERVAL_DAYS));
        $labels = $e(json_encode([
            'ok' => $lang['badgeOk'],
            'unreachable' => $lang['badgeUnreachable'],
            'offline' => $lang['badgeOffline'],
            'invalid' => $lang['badgeInvalid'],
            'reload' => $lang['badgeReload'],
        ], JSON_THROW_ON_ERROR));

        return <<<HTML
            <span class="flb-lc-badge" id="flb-lc-badge" data-url="{$url}" data-token="{$token}" data-labels="{$labels}" title="{$title}">
                <span class="flb-lc-spinner" aria-hidden="true"></span>
                <span class="flb-lc-text" role="status">{$e($lang['badgeChecking'])}</span>
            </span>
            {$this->styles()}
            <script>
                (function () {
                    var badge = document.getElementById('flb-lc-badge');

                    if (!badge || badge.dataset.started) {
                        return;
                    }

                    badge.dataset.started = '1';
                    badge.classList.add('is-checking');

                    var labels = JSON.parse(badge.dataset.labels);
                    var text = badge.querySelector('.flb-lc-text');

                    function done(state, label, message, reload, fade) {
                        badge.classList.remove('is-checking');
                        badge.classList.add(state);
                        text.textContent = label;
                        badge.title = message || label;

                        if (reload) {
                            var link = document.createElement('a');
                            link.href = '#';
                            link.textContent = labels.reload;
                            link.addEventListener('click', function (event) { event.preventDefault(); window.location.reload(); });
                            text.append(' · ', link);
                        } else if (fade) {
                            setTimeout(function () { badge.classList.add('is-hidden'); }, 6000);
                        }
                    }

                    fetch(badge.dataset.url, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: new URLSearchParams({ REQUEST_TOKEN: badge.dataset.token })
                    })
                        .then(function (response) { return response.json(); })
                        .then(function (data) {
                            if ('unreachable' === data.result && data.valid && data.offlineLockAt) {
                                var lockAt = new Date(data.offlineLockAt * 1000);
                                done('is-error', labels.offline.replace('%s', lockAt.toLocaleString([], { dateStyle: 'short', timeStyle: 'short' })), data.message, false, false);
                            } else if ('unreachable' === data.result && !data.valid) {
                                done('is-error', labels.invalid, data.message, data.changed, false);
                            } else if ('unreachable' === data.result || data.error) {
                                done('is-unreachable', labels.unreachable, data.message, false, true);
                            } else if (data.valid) {
                                done('is-ok', '✓ ' + labels.ok, data.message, data.changed, true);
                            } else {
                                done('is-error', labels.invalid, data.message, data.changed, false);
                            }

                            document.dispatchEvent(new CustomEvent('flipbert:licence-checked', { detail: data }));
                        })
                        .catch(function () {
                            done('is-unreachable', labels.unreachable, '', false, true);
                        });
                })();
            </script>
            HTML;
    }

    /**
     * Between the hourly retries: the server couldn't be reached, editing
     * gets locked at ... (or already is).
     */
    private function renderOfflineBadge(): string
    {
        System::loadLanguageFile('flipbert_licence');
        $lang = $GLOBALS['TL_LANG']['flipbert_licence'];
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $status = $this->licenceService->getStatus();

        $text = $status->isOfflineTooLong()
            ? $lang['badgeInvalid']
            : \sprintf($lang['badgeOffline'], date('d.m.Y H:i', $status->getOfflineLockAt()));
        $title = \sprintf($lang['offlineWarning'], date('d.m.Y H:i', $status->unreachableSince), date('d.m.Y H:i', $status->getOfflineLockAt()));
        $href = $e($this->router->generate('contao_backend', ['do' => 'duncrowFlipbook']));

        return '<a class="flb-lc-badge is-error" href="'.$href.'" title="'.$e($title).'"><span class="flb-lc-text">'.$e($text).'</span></a>'.$this->styles();
    }

    private function styles(): string
    {
        return <<<'HTML'
            <style>
                .flb-lc-badge { display: inline-flex; align-items: center; gap: 6px; padding: 3px 9px; border-radius: 12px; background: rgba(255, 255, 255, .12); color: inherit; font-size: .75rem; line-height: 1.4; white-space: nowrap; text-decoration: none; transition: opacity .4s; }
                .flb-lc-badge.is-ok { background: rgba(92, 184, 92, .25); }
                .flb-lc-badge.is-error { background: rgba(217, 83, 79, .35); }
                .flb-lc-badge.is-hidden { opacity: 0; }
                .flb-lc-badge a { color: inherit; text-decoration: underline; }
                .flb-lc-spinner { width: 10px; height: 10px; border: 2px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: flb-lc-spin .8s linear infinite; }
                .flb-lc-badge:not(.is-checking) .flb-lc-spinner { display: none; }
                @keyframes flb-lc-spin { to { transform: rotate(360deg); } }
            </style>
            HTML;
    }
}
