<?php

declare(strict_types=1);

namespace DuncrowGmbh\Flipbert\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;
use Contao\Input;
use Contao\Message;
use Contao\System;
use Doctrine\DBAL\Connection;
use DuncrowGmbh\Flipbert\Licence\FlipbertLicenceService;

/**
 * The flipbook content elements (duncrowFlipbook / duncrowFlipbookRow)
 * can't be saved while the licence and the published books don't match:
 * the licence is invalid, or more flipbooks exist than its
 * "maxItems" allows (e.g. after a downgrade). Already-saved elements keep
 * rendering on the website either way - like tl_flipbook, this only gates
 * backend editing.
 *
 * With an invalid licence, all of the element's flipbook settings are shown
 * read-only (another flipbook can't be picked), with the lock screen's
 * reason and buttons (LicenceLockListener).
 */
class FlipbookContentLicenceListener
{
    private const TYPES = ['duncrowFlipbook', 'duncrowFlipbookRow'];

    /** Everything in the two palettes that belongs to the flipbook itself. */
    private const LOCKED_FIELDS = [
        'type',
        'duncrowFlipbook',
        'duncrowFlipbooks',
        'duncrowFlipbookHeight',
        'duncrowRatio',
        'duncrowRatioCustom',
        'duncrowFlipbookControlbarPosition',
        'duncrowFlipbookBackgroundColor',
        'duncrowFlipbookHiddenControlElements',
    ];

    public function __construct(
        private readonly FlipbertLicenceService $licenceService,
        private readonly Connection $connection,
        private readonly LicenceLockListener $lockListener,
    ) {
    }

    /**
     * The flipbook selector is mandatory in both palettes, so its
     * save_callback runs on every save of these element types.
     */
    #[AsCallback(table: 'tl_content', target: 'fields.duncrowFlipbook.save')]
    #[AsCallback(table: 'tl_content', target: 'fields.duncrowFlipbooks.save')]
    public function blockSave(mixed $value, DataContainer $dc): mixed
    {
        if (null !== ($error = $this->getError())) {
            throw new \RuntimeException($error);
        }

        return $value;
    }

    /**
     * Same reason, shown up front when opening such an element, instead of
     * only after the user has filled in the form.
     */
    #[AsCallback(table: 'tl_content', target: 'config.onload')]
    public function showHint(DataContainer|null $dc = null): void
    {
        if (!$dc?->id || 'edit' !== Input::get('act') || $_POST) {
            return;
        }

        $type = $this->connection->fetchOne('SELECT type FROM tl_content WHERE id = ?', [(int) $dc->id]);

        if (!\in_array($type, self::TYPES, true)) {
            return;
        }

        if ($this->licenceService->isLocked()) {
            $this->lock();

            return;
        }

        if (null !== ($error = $this->getError())) {
            Message::addError($error);
        }
    }

    /**
     * Disabled fields are neither validated nor saved (DataContainer::row()).
     */
    private function lock(): void
    {
        foreach (self::LOCKED_FIELDS as $field) {
            $GLOBALS['TL_DCA']['tl_content']['fields'][$field]['eval']['disabled'] = true;
        }

        System::loadLanguageFile('flipbert_licence');
        $reason = $this->lockListener->getLockReason();
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

        Message::addRaw(
            '<div class="tl_error"><strong>'.$e($reason['title']).'</strong><br>'.$e($reason['text']).' '
            .$e($GLOBALS['TL_LANG']['flipbert_licence']['lockContentElement']).$this->lockListener->renderCheckResult().'</div>'
            .'<div class="tl_info">'.$this->lockListener->renderActions().'</div>',
        );
    }

    private function getError(): string|null
    {
        // The messages live in tl_flipbook's language file, which isn't
        // loaded while editing tl_content.
        System::loadLanguageFile('tl_flipbook');

        if (!$this->licenceService->isEditingAllowed()) {
            return $this->licenceService->getEditingBlockedMessage();
        }

        if ($this->licenceService->isOverQuota()) {
            // Plain text: also thrown from blockSave(), where it ends up
            // escaped as a widget error.
            return $this->licenceService->getOverQuotaMessage(false);
        }

        return null;
    }
}
