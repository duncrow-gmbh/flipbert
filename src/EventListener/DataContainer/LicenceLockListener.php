<?php

declare(strict_types=1);

namespace DuncrowGmbh\Flipbert\EventListener\DataContainer;

use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\CoreBundle\Exception\RedirectResponseException;
use Contao\DataContainer;
use Contao\Input;
use Contao\Message;
use Contao\System;
use DuncrowGmbh\Flipbert\Controller\Backend\LicenceCheckController;
use DuncrowGmbh\Flipbert\Licence\FlipbertLicenceService;
use DuncrowGmbh\Flipbert\Licence\LicenceClient;
use DuncrowGmbh\Flipbert\Licence\LicenceStatus;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RouterInterface;

/**
 * The flipbook module (tl_flipbook) while the licence isn't valid - no key,
 * expired, deactivated (e.g. an unpaid renewal), rejected by the server:
 *
 * - nothing can be changed: no editing, creating, copying, deleting,
 *   publishing (DC_Table refuses it via the not* flags, and an act= URL is
 *   turned back into the list)
 * - the list stays visible, covered by a lock screen that says why, with
 *   "Lizenzstatus prüfen" (one check right now), "Lizenz verlängern" (the
 *   customer portal) and the duncrow contact address
 *
 * The flipbook content elements are locked by FlipbookContentLicenceListener,
 * the website keeps showing existing flipbooks (see FlipbookSeal).
 *
 * Also adds the note about the automatic licence check to the list.
 */
class LicenceLockListener
{
    /** Set by LicenceCheckController after "Lizenzstatus prüfen" while still locked. */
    public const SESSION_CHECK_RESULT = 'flipbert_licence_check_result';

    private const BLOCKED_ACTIONS =['edit', 'editAll', 'overrideAll', 'toggle', 'create', 'copy', 'copyAll', 'cut', 'cutAll', 'delete', 'deleteAll', 'select'];

    public function __construct(
        private readonly FlipbertLicenceService $licenceService,
        private readonly RequestStack $requestStack,
        private readonly RouterInterface $router,
        private readonly ContaoCsrfTokenManager $tokenManager,
    ) {
    }

    /**
     * Before tl_flipbook's own onload callbacks, which skip their quota
     * messages while the module is locked.
     */
    #[AsCallback(table: 'tl_flipbook', target: 'config.onload', priority: 10)]
    public function onFlipbookLoad(DataContainer|null $dc = null): void
    {
        if ($this->licenceService->isLocked()) {
            $this->lock();
        }

        if ($this->isPageView() && !Input::get('act')) {
            $this->addPrivacyNote();
            $this->addOfflineWarning();

            if ($this->licenceService->isLocked()) {
                $GLOBALS['TL_MOOTOOLS'][] = $this->renderLockScreen();
            }
        }
    }

    private function lock(): void
    {
        $dca = &$GLOBALS['TL_DCA']['tl_flipbook'];

        $dca['config']['notEditable'] = true;
        $dca['config']['notCreatable'] = true;
        $dca['config']['notCopyable'] = true;
        $dca['config']['notDeletable'] = true;

        unset($dca['list']['global_operations']['all']);

        foreach (array_keys($dca['list']['operations'] ?? []) as $operation) {
            if ('show' !== $operation) {
                unset($dca['list']['operations'][$operation]);
            }
        }

        if (\in_array(Input::get('act'), self::BLOCKED_ACTIONS, true) || Input::get('tid')) {
            throw new RedirectResponseException($this->router->generate('contao_backend', ['do' => Input::get('do')]));
        }
    }

    /**
     * Only on a normal page view - not on a form submit or an Ajax request.
     */
    private function isPageView(): bool
    {
        $request = $this->requestStack->getCurrentRequest();

        return null !== $request && $request->isMethod('GET') && !$request->isXmlHttpRequest();
    }

    private function addPrivacyNote(): void
    {
        $lang = $this->lang();
        $status = $this->licenceService->getStatus();

        $lastCheck = $status->lastCheckedAt > 0 ? date('d.m.Y', $status->lastCheckedAt) : $lang['never'];

        Message::addInfo(\sprintf($lang['privacyNote'], FlipbertLicenceService::CHECK_INTERVAL_DAYS, $lastCheck));
    }

    /**
     * The server couldn't be reached, but the grace period still runs: say
     * until when, and what to check.
     */
    private function addOfflineWarning(): void
    {
        $status = $this->licenceService->getStatus();

        if ($status->unreachableSince > 0 && !$status->isOfflineTooLong()) {
            Message::addError(\sprintf($this->lang()['offlineWarning'], date('d.m.Y H:i', $status->unreachableSince), date('d.m.Y H:i', $status->getOfflineLockAt())));
        }
    }

    /**
     * Also used for the flipbook content elements (FlipbookContentLicenceListener).
     *
     * @return array{title: string, text: string}
     */
    public function getLockReason(): array
    {
        $lang = $this->lang();
        $status = $this->licenceService->getStatus();

        if (!$this->licenceService->hasLicenceKey()) {
            return ['title' => $lang['lockTitleNoKey'], 'text' => $lang['lockTextNoKey']];
        }

        if (null !== $status->serverError) {
            return ['title' => $lang['lockTitleRejected'], 'text' => \sprintf($lang['lockTextRejected'], $status->serverError)];
        }

        if ($status->isOfflineTooLong()) {
            return ['title' => $lang['lockTitleOffline'], 'text' => \sprintf($lang['lockTextOffline'], date('d.m.Y H:i', $status->unreachableSince))];
        }

        if ($status->isExpired()) {
            return ['title' => $lang['lockTitleExpired'], 'text' => \sprintf($lang['lockTextExpired'], date('d.m.Y', $status->expireDate))];
        }

        if (null !== $status->localError) {
            return ['title' => $lang['lockTitleKeyInvalid'], 'text' => $this->localErrorText($status)];
        }

        // Correctly signed, not expired, but no longer valid: deactivated
        // on the licence server.
        return ['title' => $lang['lockTitleInactive'], 'text' => $lang['lockTextInactive']];
    }

    /**
     * The buttons of the lock screen, also used for the content elements.
     */
    public function renderActions(): string
    {
        $lang = $this->lang();
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

        if (!$this->licenceService->hasLicenceKey()) {
            $settings = $e($this->router->generate('contao_backend', ['do' => 'settings']));

            return '<div class="flb-lock-buttons"><a class="tl_submit" href="'.$settings.'">'.$e($lang['lockSettingsButton']).'</a></div>'.$this->actionStyles();
        }

        $request = $this->requestStack->getCurrentRequest();
        $action = $e($this->router->generate(LicenceCheckController::class));
        $token = $e($this->tokenManager->getDefaultTokenValue());
        $return = $e((string) $request?->getRequestUri());
        $offline = $this->licenceService->getStatus()->isOfflineTooLong();
        $checkLabel = $e($lang[$offline ? 'lockRetryButton' : 'lockCheckButton']);
        // Nothing to renew when only the connection is missing.
        $renew = $offline ? '' : '<a class="tl_submit" href="'.$e($this->licenceService->getUpgradeUrl()).'" target="_blank" rel="noopener">'.$e($lang['lockRenewButton']).'</a>';

        $email = FlipbertLicenceService::CONTACT_EMAIL;
        $mailto = $e('mailto:'.$email.'?subject='.rawurlencode(\sprintf($lang['lockMailSubject'], (string) ($_SERVER['SERVER_NAME'] ?? ''))));
        $contact = \sprintf($e($lang['lockContact']), '<a href="'.$mailto.'">'.$e($email).'</a>');

        return <<<HTML
            <form class="flb-lock-buttons" method="post" action="{$action}" data-turbo="false">
                <input type="hidden" name="REQUEST_TOKEN" value="{$token}">
                <input type="hidden" name="return" value="{$return}">
                <button type="submit" class="tl_submit">{$checkLabel}</button>
                {$renew}
            </form>
            <p class="flb-lock-contact">{$contact}</p>
            {$this->actionStyles()}
            HTML;
    }

    /**
     * The answer to "Lizenzstatus prüfen" when the licence is still not
     * valid afterwards - what the server said and what to do now. Shown once
     * (taken from the session), inside the lock screen, because the lock
     * screen covers Contao's own messages.
     */
    public function renderCheckResult(): string
    {
        $check = $this->requestStack->getCurrentRequest()?->getSession()->remove(self::SESSION_CHECK_RESULT);

        if (!\is_array($check)) {
            return '';
        }

        $lang = $this->lang();
        $status = $this->licenceService->getStatus();

        if (LicenceClient::CHECK_UNREACHABLE === ($check['result'] ?? null)) {
            $text = $status->isOfflineTooLong() ? $lang['checkStillOffline'] : $lang['checkUnreachableKeepState'];
        } elseif (null !== $status->serverError) {
            $text = \sprintf($lang['checkStillRejected'], $status->serverError);
        } elseif ($status->isExpired()) {
            $text = \sprintf($lang['checkStillExpired'], date('d.m.Y', $status->expireDate));
        } elseif (null !== $status->localError) {
            $text = $this->localErrorText($status);
        } else {
            $text = $lang['checkStillInactive'];
        }

        $prefix = \sprintf($lang['checkJustDone'], date('H:i', (int) ($check['at'] ?? time())));

        return '<p class="flb-lock-result" role="status"><strong>'.htmlspecialchars($prefix, ENT_QUOTES, 'UTF-8').'</strong> '.htmlspecialchars($text, ENT_QUOTES, 'UTF-8').'</p>';
    }

    /**
     * The check button is a <button>, renew/settings are links - both with
     * Contao's tl_submit look, but browsers size them differently (a button
     * doesn't inherit line-height), so both get the same box explicitly.
     */
    private function actionStyles(): string
    {
        return <<<'HTML'
            <style>
                .flb-lock-buttons { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin: 16px 0 12px; }
                .flb-lock-buttons .tl_submit { display: inline-flex; align-items: center; box-sizing: border-box; height: 32px; margin: 0; padding: 0 14px; font: inherit; font-size: .875rem; line-height: 1; text-decoration: none; vertical-align: middle; }
            </style>
            HTML;
    }

    /**
     * Covers only the main area, so the menu stays usable. While a check is
     * running in the header (e.g. a package ended and may have been renewed
     * meanwhile), a valid result reloads the page.
     */
    private function renderLockScreen(): string
    {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $reason = $this->getLockReason();

        return <<<HTML
            <template id="flb-lock-template">
                <div class="flb-lock" role="alertdialog" aria-labelledby="flb-lock-title" aria-describedby="flb-lock-text">
                    <div class="flb-lock-box">
                        <h2 id="flb-lock-title">{$e($reason['title'])}</h2>
                        <p id="flb-lock-text">{$e($reason['text'])}</p>
                        {$this->renderCheckResult()}
                        {$this->renderActions()}
                    </div>
                </div>
            </template>
            <style>
                #main.flb-locked { position: relative; min-height: 460px; }
                .flb-lock { position: absolute; inset: 0; z-index: 50; display: flex; align-items: flex-start; justify-content: center; padding: 90px 16px 16px; background: rgba(128, 128, 128, .35); backdrop-filter: blur(2px); }
                .flb-lock-box { max-width: 540px; width: 100%; padding: 24px; border-radius: 8px; background: var(--content-bg, #fff); color: var(--text, #222); box-shadow: 0 10px 40px rgba(0, 0, 0, .3); line-height: 1.5; }
                .flb-lock-box h2 { margin: 0 0 12px; font-size: 1.15rem; }
                .flb-lock-box p { margin: 0 0 10px; }
                .flb-lock-contact { font-size: .85rem; color: var(--info, #777); }
                .flb-lock-result { margin: 12px 0 0; padding: 10px 12px; border-left: 3px solid #d9534f; border-radius: 4px; background: rgba(217, 83, 79, .12); font-size: .9rem; }
            </style>
            <script>
                (function () {
                    var template = document.getElementById('flb-lock-template');
                    var main = document.getElementById('main');

                    if (!template || !main || main.querySelector('.flb-lock')) {
                        return;
                    }

                    main.classList.add('flb-locked');
                    main.append(template.content.cloneNode(true));

                    document.addEventListener('flipbert:licence-checked', function (event) {
                        if (event.detail && event.detail.valid) {
                            window.location.reload();
                        }
                    });
                })();
            </script>
            HTML;
    }

    private function localErrorText(LicenceStatus $status): string
    {
        $lang = $this->lang();

        return match ($status->localError) {
            'Domain does not match this licence.' => $lang['lockTextDomain'],
            'This licence is for another product.' => $lang['lockTextProduct'],
            default => $lang['lockTextSignature'],
        };
    }

    /**
     * @return array<string, string>
     */
    private function lang(): array
    {
        System::loadLanguageFile('flipbert_licence');

        return $GLOBALS['TL_LANG']['flipbert_licence'];
    }
}
