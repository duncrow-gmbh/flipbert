<?php

declare(strict_types=1);

namespace DuncrowGmbh\Flipbert\Controller\Backend;

use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\Message;
use Contao\System;
use DuncrowGmbh\Flipbert\EventListener\DataContainer\LicenceLockListener;
use DuncrowGmbh\Flipbert\Licence\FlipbertLicenceService;
use DuncrowGmbh\Flipbert\Licence\LicenceClient;
use DuncrowGmbh\Flipbert\Security\FlipbookSeal;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;

/**
 * Runs the licence check (the one API call, see FlipbertLicenceService::checkNow()):
 *
 * - in the background, from the header indicator (LicenceCheckMenuListener)
 *   when the 30-day check is due - an Ajax request, answered with JSON
 * - from the lock screen's "Lizenzstatus prüfen" button (LicenceLockListener)
 *   - a form post, redirected back to the page it came from
 *
 * "_scope: backend" = only for logged-in backend users. Contao checks the
 * request token of the form post itself, but skips Ajax requests - checked
 * here instead.
 *
 * A check that finds the licence valid also re-seals the flipbooks (any
 * change up to now was a licensed one, see FlipbookSeal).
 */
#[Route(
    '%contao.backend.route_prefix%/flipbert/licence-check',
    name: self::class,
    defaults: ['_scope' => 'backend'],
    methods: ['POST'],
)]
class LicenceCheckController
{
    public function __construct(
        private readonly FlipbertLicenceService $licenceService,
        private readonly ContaoCsrfTokenManager $tokenManager,
        private readonly FlipbookSeal $seal,
        #[Autowire('%contao.csrf_token_name%')]
        private readonly string $csrfTokenName,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        System::loadLanguageFile('flipbert_licence');
        $lang = $GLOBALS['TL_LANG']['flipbert_licence'];

        if ($request->isXmlHttpRequest()) {
            return $this->checkInBackground($request, $lang);
        }

        $result = $this->check();

        // Still locked: the lock screen covers Contao's messages, so it shows
        // the result itself (LicenceLockListener::renderCheckResult()).
        if ($this->licenceService->isLocked()) {
            $request->getSession()->set(LicenceLockListener::SESSION_CHECK_RESULT, ['result' => $result, 'at' => time()]);
        } else {
            match ($result) {
                LicenceClient::CHECK_OK => Message::addConfirmation($this->checkedMessage()),
                default => Message::addError($this->unreachableMessage()),
            };
        }

        return new RedirectResponse($this->returnUrl($request), Response::HTTP_SEE_OTHER);
    }

    /**
     * @param array<string, string> $lang
     */
    private function checkInBackground(Request $request, array $lang): JsonResponse
    {
        if (!$this->tokenManager->isTokenValid(new CsrfToken($this->csrfTokenName, (string) $request->request->get('REQUEST_TOKEN')))) {
            return new JsonResponse(['error' => 'Invalid request token.'], Response::HTTP_FORBIDDEN);
        }

        // Another tab may have run it a moment ago.
        if (!$this->licenceService->getStatus()->isCheckDue) {
            return new JsonResponse(['result' => LicenceClient::CHECK_OK, 'valid' => true, 'changed' => false, 'message' => $this->checkedMessage()]);
        }

        $wasAllowed = $this->licenceService->isEditingAllowed();
        $result = $this->check();
        $status = $this->licenceService->getStatus();

        return new JsonResponse([
            'result' => $result,
            'valid' => $status->isValid,
            'offlineLockAt' => $status->getOfflineLockAt(),
            // The page shows the state from before the check - worth a reload.
            'changed' => $wasAllowed !== $this->licenceService->isEditingAllowed(),
            'message' => match ($result) {
                LicenceClient::CHECK_OK => $this->checkedMessage(),
                LicenceClient::CHECK_REJECTED => \sprintf($lang['checkRejected'], (string) $status->serverError),
                default => $this->unreachableMessage(),
            },
        ]);
    }

    private function check(): string
    {
        $result = $this->licenceService->checkNow();

        if (LicenceClient::CHECK_OK === $result && $this->licenceService->getStatus()->isValid) {
            $this->seal->sealAll();
        }

        return $result;
    }

    private function unreachableMessage(): string
    {
        $lang = $GLOBALS['TL_LANG']['flipbert_licence'];
        $status = $this->licenceService->getStatus();

        return $status->isOfflineTooLong()
            ? $lang['checkUnreachableLocked']
            : \sprintf($lang['checkUnreachable'], date('d.m.Y H:i', $status->getOfflineLockAt()));
    }

    private function checkedMessage(): string
    {
        $lang = $GLOBALS['TL_LANG']['flipbert_licence'];
        $status = $this->licenceService->getStatus();

        if (!$status->isValid) {
            return $status->isExpired() ? \sprintf($lang['checkExpired'], date('d.m.Y', $status->expireDate)) : $lang['checkInactive'];
        }

        return $status->expireDate > 0
            ? \sprintf($lang['checkValidUntil'], date('d.m.Y', $status->expireDate))
            : $lang['checkValid'];
    }

    /**
     * Only a path on this same site - never an absolute URL from the form.
     */
    private function returnUrl(Request $request): string
    {
        $return = (string) $request->request->get('return', '');

        if (!str_starts_with($return, '/') || str_starts_with($return, '//')) {
            return $request->getBasePath().'/contao';
        }

        return $return;
    }
}
