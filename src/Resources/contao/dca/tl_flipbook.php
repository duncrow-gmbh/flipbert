<?php

/**
 * Table tl_flipbook
 */

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Contao\Backend;
use Contao\Input;
use Contao\Message;
use Contao\StringUtil;
use Contao\System;
use Contao\DataContainer;
use Contao\Image;
use DuncrowGmbh\Flipbert\Licence\FlipbertLicenceService;
use DuncrowGmbh\Flipbert\Security\FlipbookSeal;

$GLOBALS['TL_DCA']['tl_flipbook'] = array
(

    // Config
    'config' => array
    (
        'dataContainer' => \Contao\DC_Table::class ,
        'switchToEdit' => true,
        'enableVersioning' => true,
        'onsubmit_callback' => array(
            array('tl_flipbook', 'generateAlias'),
            array('tl_flipbook', 'sealFlipbook'),
        ),
        'ondelete_callback' => array(
            array('tl_flipbook', 'deleteOnServer')
        ),
        'onload_callback' => array(
            array('tl_flipbook', 'lockIfOverQuota'),
            array('tl_flipbook', 'showLicenseHint'),
            array('tl_flipbook', 'disableFieldsIfLicenceInvalid'),
            array('tl_flipbook', 'blockCreateIfQuotaReached'),
        ),
        'sql' => array
        (
            'keys' => array
            (
                'id' => 'primary',
                'published' => 'index',
            )
        )
    ),

    // List
    'list' => array
    (
        'sorting' => array
        (
            'mode' => 0,
            'fields' => array('title'),
            'flag' => 1,
            'panelLayout' => 'filter;search,limit'
        ),
        'label' => array
        (
            'fields' => array('title'),
            'showColumns' => true
        ),
        'global_operations' => array
        (
            'all' => array
            (
                'label' => &$GLOBALS['TL_LANG']['MSC']['all'],
                'href' => 'act=select',
                'class' => 'header_edit_all',
                'attributes' => 'onclick="Backend.getScrollOffset()" accesskey="e"'
            )
        ),
        'operations' => array
        (
            'edit' => array
            (
                'label' => &$GLOBALS['TL_LANG']['tl_flipbook']['edit'],
                'href' => 'act=edit',
                'icon' => 'edit.gif'
            ),
            'delete' => array
            (
                'label' => &$GLOBALS['TL_LANG']['tl_flipbook']['delete'],
                'href' => 'act=delete',
                'icon' => 'delete.gif',
                'attributes' => 'onclick="if(!confirm(\'' . ($GLOBALS['TL_LANG']['MSC']['deleteConfirm'] ?? '') . '\'))return false;Backend.getScrollOffset()"'
            ),
            'toggle' => array
            (
                'label' => &$GLOBALS['TL_LANG']['tl_flipbook']['toggle'],
                'icon' => 'visible.gif',
                'attributes' => 'onclick="Backend.getScrollOffset();return AjaxRequest.toggleVisibility(this,%s)"',
                'button_callback' => array('tl_flipbook', 'btnToggle')
            ),
            'show' => array
            (
                'label' => &$GLOBALS['TL_LANG']['tl_flipbook']['show'],
                'href' => 'act=show',
                'icon' => 'show.gif'
            )
        )
    ),

    // Palettes
    'palettes' => array
    (
        'default' => '
			{general_legend},title,alias,pdf,thumbnail;
			{seo_legend},metaTitle,metaDescription,metaAuthor;
			{published_legend},published,start,stop;
		',
    ),

    // Fields
    'fields' => array
    (
        'id' => array
        (
            'sql' => "int(10) unsigned NOT NULL auto_increment"
        ),
        'pid' => array
        (
            'sql' => "int(10) unsigned NOT NULL default '0'"
        ),
        'sorting' => array
        (
            'sql' => "int(10) unsigned NOT NULL default '0'"
        ),
        'tstamp' => array
        (
            'sql' => "int(10) unsigned NOT NULL default '0'"
        ),
        'title' => array
        (
            'label' => &$GLOBALS['TL_LANG']['tl_flipbook']['title'],
            'search' => true,
            'inputType' => 'text',
            'save_callback' => array(
                array('tl_flipbook', 'createOnServer')
            ),
            'eval' => array('mandatory' => true, 'maxlength' => 255, 'tl_class' => 'w50'),
            'sql' => "varchar(255) NOT NULL default ''"
        ),
        'alias' => array
        (
            'label' => &$GLOBALS['TL_LANG']['tl_flipbook']['alias'],
            'inputType' => 'text',
            'eval' => array('rgxp' => 'alias', 'doNotCopy' => true, 'maxlength' => 128, 'tl_class' => 'w50'),
            'sql' => "varchar(128) BINARY NOT NULL default ''"
        ),
        'flipbook_id' => array(
            'label' => &$GLOBALS['TL_LANG']['tl_flipbook']['flipbook_id'],
            'exclude' => true,
            'inputType' => 'text',
            'eval' => array('maxlength' => 10, 'rgxp' => 'natural', 'doNotCopy' => true),
            'sql' => "int(10) unsigned NOT NULL default '0'"
        ),
        'pdf' => array
        (
            'label' => &$GLOBALS['TL_LANG']['tl_flipbook']['pdf'],
            'exclude' => true,
            'inputType' => 'fileTree',
            'save_callback' => array(
                array('tl_flipbook', 'blockIfLicenceInvalid'),
            ),
            'eval' => array('mandatory' => true, 'fieldType' => 'radio', 'files' => true, 'filesOnly' => true, 'tl_class' => 'clr w50', 'extensions' => 'pdf'),
            'sql' => "blob NULL"
        ),
        // Proof that the PDF was set through a licensed edit - while the
        // licence is invalid, the website only shows flipbooks whose seal
        // still matches. See DuncrowGmbh\Flipbert\Security\FlipbookSeal.
        'licenceSeal' => array
        (
            'eval' => array('doNotShow' => true, 'doNotCopy' => true),
            'sql' => "varchar(64) NOT NULL default ''"
        ),
        'thumbnail' => array
        (
            'label' => &$GLOBALS['TL_LANG']['tl_flipbook']['thumbnail'],
            'exclude' => true,
            'inputType' => 'fileTree',
            'eval' => array('mandatory' => false, 'fieldType' => 'radio', 'files' => true, 'filesOnly' => true, 'tl_class' => 'w50', 'extensions' => \Contao\Config::get('validImageTypes')),
            'sql' => "blob NULL"
        ),
        // SEO / structured data (see duncrow_flipbook.html5's JSON-LD block
        // and its visually-hidden accessible-text block) - all optional,
        // falling back to "title" (metaTitle) or nothing (the others) when
        // left blank, so existing flipbooks created before these fields
        // existed keep working unchanged.
        'metaTitle' => array
        (
            'label' => &$GLOBALS['TL_LANG']['tl_flipbook']['metaTitle'],
            'exclude' => true,
            'inputType' => 'text',
            'eval' => array('maxlength' => 255, 'tl_class' => 'w50'),
            'sql' => "varchar(255) NOT NULL default ''"
        ),
        'metaAuthor' => array
        (
            'label' => &$GLOBALS['TL_LANG']['tl_flipbook']['metaAuthor'],
            'exclude' => true,
            'inputType' => 'text',
            'eval' => array('maxlength' => 255, 'tl_class' => 'w50'),
            'sql' => "varchar(255) NOT NULL default ''"
        ),
        'metaDescription' => array
        (
            'label' => &$GLOBALS['TL_LANG']['tl_flipbook']['metaDescription'],
            'exclude' => true,
            'inputType' => 'textarea',
            'eval' => array('style' => 'height:60px', 'tl_class' => 'clr'),
            'sql' => "text NULL"
        ),
        'published' => array
        (
            'label' => &$GLOBALS['TL_LANG']['tl_flipbook']['published'],
            'filter' => true,
            'inputType' => 'checkbox',
            'save_callback' => array(
                array('tl_flipbook', 'blockIfOverActiveQuota'),
            ),
            'eval' => array('doNotCopy' => true, 'tl_class' => 'clr'),
            'sql' => "char(1) NOT NULL default ''"
        ),
        'start' => array
        (
            'label' => &$GLOBALS['TL_LANG']['tl_flipbook']['start'],
            'inputType' => 'text',
            'eval' => array('rgxp' => 'datim', 'datepicker' => true, 'tl_class' => 'w50 wizard'),
            'sql' => "varchar(11) NOT NULL default ''"
        ),
        'stop' => array
        (
            'label' => &$GLOBALS['TL_LANG']['tl_flipbook']['stop'],
            'inputType' => 'text',
            'eval' => array('rgxp' => 'datim', 'datepicker' => true, 'tl_class' => 'w50 wizard'),
            'sql' => "varchar(11) NOT NULL default ''"
        )
    )
);

/**
 * Provide miscellaneous methods that are used by the data configuration array.
 */
class tl_flipbook extends Backend
{

    /**
     * onload_callback - more flipbooks exist than the licence allows (see
     * FlipbertLicenceService::isOverQuota()): lock the whole module, only
     * deleting stays possible. Without this, a site with 10 books on a
     * 1-book licence could keep re-using them by swapping their PDFs.
     *
     * notEditable makes DC_Table refuse edit/editAll/overrideAll/toggle/
     * create/copy on its own; the custom quick-toggle (toggleVisibility())
     * bypasses DC_Table and is guarded separately. A blocked act= is turned
     * into the lock message on the list instead of a bare "access denied".
     */
    public function lockIfOverQuota(DataContainer $dc): void
    {
        $licenceService = $this->getLicenceService();

        // Invalid licence: locked completely (LicenceLockListener).
        if ($licenceService->isLocked() || !$licenceService->isOverQuota()) {
            return;
        }

        $GLOBALS['TL_DCA']['tl_flipbook']['config']['notEditable'] = true;
        $GLOBALS['TL_DCA']['tl_flipbook']['config']['notCreatable'] = true;
        $GLOBALS['TL_DCA']['tl_flipbook']['config']['notCopyable'] = true;

        // Hide the buttons that would only lead to an error now.
        unset(
            $GLOBALS['TL_DCA']['tl_flipbook']['list']['operations']['edit'],
            $GLOBALS['TL_DCA']['tl_flipbook']['list']['operations']['toggle'],
        );

        if ($_POST) {
            return;
        }

        Message::addError($licenceService->getOverQuotaMessage());

        if (\in_array(Input::get('act'), array('edit', 'editAll', 'overrideAll', 'toggle', 'create', 'copy', 'copyAll'), true) || Input::get('tid')) {
            $this->redirect(System::getContainer()->get('router')->generate('contao_backend', array('do' => Input::get('do'))));
        }
    }

    public function showLicenseHint($dc)
    {
        if ($_POST || Input::get('act') != 'edit') {
            return;
        }

        Message::addInfo($GLOBALS['TL_LANG']['tl_flipbook']['fillLicense']);
    }

    /**
     * Disables the "pdf"/"title" fields (add/edit) while editing isn't
     * allowed although the licence is valid - i.e. its first check is still
     * running. An invalid licence locks the whole module instead
     * (LicenceLockListener).
     */
    public function disableFieldsIfLicenceInvalid(DataContainer $dc): void
    {
        if ($this->getLicenceService()->isLocked() || $this->getLicenceService()->isEditingAllowed()) {
            return;
        }

        Message::addError($this->getLicenceService()->getEditingBlockedMessage());

        foreach (array('title', 'pdf', 'thumbnail') as $fieldName) {
            $GLOBALS['TL_DCA']['tl_flipbook']['fields'][$fieldName]['eval']['disabled'] = true;
        }
    }

    /**
     * save_callback on "pdf" - hard stop even if the form was somehow
     * submitted anyway (e.g. a direct POST bypassing the disabled fields
     * above).
     */
    public function blockIfLicenceInvalid($varValue, DataContainer $dc)
    {
        if (!$this->getLicenceService()->isEditingAllowed()) {
            throw new \Exception($this->getLicenceService()->getEditingBlockedMessage());
        }

        return $varValue;
    }

    /**
     * onsubmit_callback - a save that got this far was a licensed edit (the
     * save_callbacks above refuse anything else): (re)seal the flipbook's
     * PDF, see FlipbookSeal.
     */
    public function sealFlipbook(DataContainer $dc): void
    {
        if ($this->getLicenceService()->isEditingAllowed()) {
            System::getContainer()->get(FlipbookSeal::class)->seal((int) $dc->id);
        }
    }

    /**
     * onload_callback - no new flipbooks once the licence's book quota
     * (licence-studio's tl_dc_ls_license.maxItems) is used up, counting ALL
     * entries (see FlipbertLicenceService::canCreateFlipbook()), or while
     * the licence isn't valid at all. Hides the "new" button via
     * notCreatable/notCopyable, and turns a direct act=create/copy URL into
     * an error message instead of DC_Table's bare "access denied".
     */
    public function blockCreateIfQuotaReached(DataContainer $dc): void
    {
        $licenceService = $this->getLicenceService();

        // Already locked with its own message (see lockIfOverQuota() and
        // LicenceLockListener).
        if ($licenceService->canCreateFlipbook() || $licenceService->isOverQuota() || $licenceService->isLocked()) {
            return;
        }

        $GLOBALS['TL_DCA']['tl_flipbook']['config']['notCreatable'] = true;
        $GLOBALS['TL_DCA']['tl_flipbook']['config']['notCopyable'] = true;

        $message = $licenceService->isEditingAllowed()
            ? sprintf($GLOBALS['TL_LANG']['tl_flipbook']['createQuotaReached'], $licenceService->getMaxItems())
            : $licenceService->getEditingBlockedMessage();

        if (\in_array(Input::get('act'), array('create', 'copy'), true)) {
            Message::addError($message);
            $this->redirect($this->getReferer());
        }

        if (!$_POST && !Input::get('act')) {
            Message::addInfo($message);
        }
    }

    /**
     * save_callback on "published" - the actual enforcement of the
     * active-book quota. Entries can be created without limit; only
     * setting "published" to true while already at/over the quota is
     * blocked. A licence with no quota configured (maxItems 0, see
     * FlipbertLicenceService::getMaxItems()) never blocks anything here -
     * that's the same "not configured = unlimited" default every existing
     * licence has until a product with an item quota is actually involved.
     */
    public function blockIfOverActiveQuota($varValue, DataContainer $dc)
    {
        if ('1' !== (string) $varValue) {
            return $varValue;
        }

        $licenceService = $this->getLicenceService();
        $maxItems = $licenceService->getMaxItems();

        if ($maxItems > 0 && $licenceService->getActiveFlipbookCount((int) $dc->id) >= $maxItems) {
            throw new \Exception(sprintf($GLOBALS['TL_LANG']['tl_flipbook']['activeQuotaReachedBlock'], $maxItems));
        }

        return $varValue;
    }


    private function getLicenceService(): FlipbertLicenceService
    {
        return System::getContainer()->get(FlipbertLicenceService::class);
    }

    /**
     * Return the "toggle visibility" button
     *
     * @param array $row
     * @param string $href
     * @param string $label
     * @param string $title
     * @param string $icon
     * @param string $attributes
     *
     * @return string
     */
    public function btnToggle($row, $href, $label, $title, $icon, $attributes): string
    {
        if (strlen(Input::get('tid'))) {
            $this->toggleVisibility(Input::get('tid'), (Input::get('state') == 1), (@func_get_arg(12) ?: null));
            $this->redirect($this->getReferer());
        }

        $href .= '&amp;tid=' . $row['id'] . '&amp;state=' . ($row['published'] ? '' : 1);

        if (!$row['published']) {
            $icon = 'invisible.gif';
        }

        return '<a href="' . $this->addToUrl($href) . '" title="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '"' . $attributes . '>' . Image::getHtml($icon, $label, 'data-state="' . ($row['published'] ? 1 : 0) . '"') . '</a> ';
    }

    /**
     * Disable/enable an event
     *
     * @param integer $intId
     * @param boolean $blnVisible
     * @param DataContainer|null $dc
     */
    public function toggleVisibility(int $intId, bool $blnVisible, ?DataContainer $dc = null)
    {
        // Set the ID and action
        Input::setGet('id', $intId);
        Input::setGet('act', 'toggle');

        if ($dc) {
            $dc->id = $intId; // see #8043
        }

        // This "quick toggle" link updates the database directly, bypassing
        // the "published" field's own save_callback (blockIfOverActiveQuota)
        // entirely - the same active-book quota needs enforcing here too.
        $licenceService = $this->getLicenceService();

        // Locked module (see lockIfOverQuota()) - neither publishing nor
        // unpublishing until enough flipbooks are deleted.
        if ($licenceService->isOverQuota()) {
            Message::addError($licenceService->getOverQuotaMessage());
            $this->redirect($this->getReferer());
        }

        if ($blnVisible) {
            $maxItems = $licenceService->getMaxItems();

            if ($maxItems > 0 && $licenceService->getActiveFlipbookCount($intId) >= $maxItems) {
                Message::addError(sprintf($GLOBALS['TL_LANG']['tl_flipbook']['activeQuotaReachedBlock'], $maxItems));
                $this->redirect($this->getReferer());
            }
        }

        // Update the database
        $this->Database->prepare("UPDATE tl_flipbook SET tstamp=" . time() . ", published='" . ($blnVisible ? '1' : '') . "' WHERE id=?")
            ->execute($intId);
    }

    /**
     * Auto-generate the product alias if it has not been set yet
     *
     * @param DataContainer $dc
     *
     * @return string
     *
     */
    public function generateAlias(DataContainer $dc): string
    {
        $autoAlias = false;
        $varValue = $dc->activeRecord->alias;

        // Generate alias if there is none
        if ($varValue == '') {
            $autoAlias = true;
            $varValue = StringUtil::generateAlias($dc->activeRecord->title);
        }

        $objAlias = $this->Database->prepare("SELECT id FROM tl_flipbook WHERE alias=?")
            ->execute($varValue);

        // Check whether the news alias exists
        if ($objAlias->numRows > 1 && !$autoAlias) {
            #throw new Exception(sprintf($GLOBALS['TL_LANG']['ERR']['aliasExists'], $varValue));
            $varValue .= '-' . $dc->id;
        }

        // Add ID to alias
        if ($objAlias->numRows && $autoAlias) {
            $varValue .= '-' . $dc->id;
        }

        $this->Database->prepare("UPDATE tl_flipbook set alias=? WHERE id = ?")
            ->execute($varValue, $dc->id);

        return $varValue;
    }

    /**
     * @param mixed         $varValue
	 * @param DataContainer $dc
     * @throws GuzzleException
     * @throws Exception
     */

    public function createOnServer($varValue, DataContainer $dc)
    {
        if (!$this->getLicenceService()->isEditingAllowed()) {
            throw new \Exception($this->getLicenceService()->getEditingBlockedMessage());
        }


        // getLegacyKey() also finds an old key entered in the duncrow.com field
        $license = (string) ($GLOBALS['TL_CONFIG']['license'] ?? '') ?: $this->getLicenceService()->getLegacyKey();

        // The old flipbert.at registration only runs for installations that
        // still have its key - otherwise the duncrow.com licence above is the
        // only check (the flipbook renders locally either way)
        if ('' === $license) {
            return $varValue;
        }

        $params = [
            'title' => $varValue,
            'domain' => $_SERVER['SERVER_NAME'],
            'license' => $license
        ];

        if ($flipbookId = $dc->activeRecord->flipbook_id)
            $params['flipbookId'] = $flipbookId;

        $server = FlipbertLicenceService::LEGACY_SERVER_URL . '/create';

        $client = new Client(['timeout' => 10, 'connect_timeout' => 5]);

        try {
            $response = $client->request('GET', $server, [
                'query' => $params
            ]);
        } catch (GuzzleException $exception) {
            // Without the full response body - a server error page would be dumped into the form
            throw new \Exception(sprintf('Der Flipbook-Server (%s) ist gerade nicht erreichbar oder meldet einen Fehler - bitte später erneut versuchen.', FlipbertLicenceService::LEGACY_SERVER_URL), 0, $exception);
        }

        $response = json_decode($response->getBody()->getContents());

        if (isset($response->error) && $response->error) {
            throw new \Exception($GLOBALS['TL_LANG']['tl_flipbook'][$response->error]);
        }

        $this->Database
            ->prepare("UPDATE tl_flipbook set flipbook_id=? WHERE id = ?")
            ->execute($response->flipbookId, $dc->id);

        return $varValue;
    }

    /**
     * @throws GuzzleException
     */
    public function deleteOnServer(DataContainer $dc)
    {
        // Never registered on the old flipbert.at server
        if (!$dc->activeRecord?->flipbook_id) {
            return;
        }

        $server = FlipbertLicenceService::LEGACY_SERVER_URL . '/delete';

        $client = new Client(['timeout' => 10, 'connect_timeout' => 5]);

        try {
            $response = $client->request('GET', $server, [
                'query' => ['flipbookId' => $dc->activeRecord->flipbook_id]
            ]);
        } catch (Exception $exception) {
        }
    }
}
