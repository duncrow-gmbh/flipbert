<?php

declare(strict_types=1);

namespace DuncrowGmbh\Flipbert\Security;

use Contao\BackendUser;
use Contao\Message;
use DuncrowGmbh\Flipbert\Licence\FlipbertLicenceService;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\InteractiveLoginEvent;

/**
 * "Beim Login werden Anzahl Books und auf aktive Lizenz geprüft" - Contao
 * 5 has no more "postLogin" hook (that was removed along with the old
 * auth system); Symfony's own InteractiveLoginEvent is the modern
 * equivalent (see ServiceDeskBundle's InteractiveLoginSubscriber for the
 * same pattern already used elsewhere in this project).
 *
 * Only checks backend users - this is an editorial heads-up for whoever
 * manages flipbooks, not something a front-end site visitor should ever
 * see. Uses Contao's session-based flash messages (Message::add*()), the
 * same mechanism tl_flipbook.php's own onload_callback hints already use,
 * so it surfaces on the very next backend page the user lands on after
 * logging in - it doesn't block login itself.
 */
#[AsEventListener(event: InteractiveLoginEvent::class, method: 'onSecurityInteractiveLogin')]
class LicenceLoginCheckListener
{
    public function __construct(
        private readonly FlipbertLicenceService $licenceService,
    ) {
    }

    public function onSecurityInteractiveLogin(InteractiveLoginEvent $event): void
    {
        if (!$event->getAuthenticationToken()->getUser() instanceof BackendUser) {
            return;
        }

        if (!$this->licenceService->isEditingAllowed()) {
            Message::addError($this->licenceService->getEditingBlockedMessage());

            return;
        }

        $maxItems = $this->licenceService->getMaxItems();

        if ($maxItems <= 0) {
            return;
        }

        // More flipbooks than allowed (e.g. after a downgrade or a cancelled
        // extension) - the whole flipbook module is locked until enough are
        // deleted (see tl_flipbook::lockIfOverQuota()), so say so right at
        // login.
        if ($this->licenceService->isOverQuota()) {
            Message::addError($this->licenceService->getOverQuotaMessage());

            return;
        }

        $activeCount = $this->licenceService->getActiveFlipbookCount();

        if ($activeCount >= $maxItems) {
            Message::addInfo(sprintf(
                $GLOBALS['TL_LANG']['tl_flipbook']['activeQuotaReachedHint'] ?? 'You have reached your plan\'s limit of %s published flipbooks.',
                $maxItems,
            ));
        }
    }
}
