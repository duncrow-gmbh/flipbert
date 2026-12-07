<?php
use Contao\Backend;
use Contao\DataContainer;
use Contao\Image;
use Contao\Message;
use Contao\System;
use DuncrowGmbh\Flipbert\Controller\Backend\LicenceStatusPopupController;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * System configuration
 */
$GLOBALS['TL_DCA']['tl_settings']['fields']['license'] = array
(
    'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['flipbook']['license'],
    'inputType'               => 'text',
    'save_callback' => array(
        array( 'duncrowFlipbook_tl_settings', 'checkLicenses' )
    ),
    'eval'                    => array( 'maxlength' => 255, 'tl_class' => 'w50' )
);

$GLOBALS['TL_DCA']['tl_settings']['fields']['server'] = array
(
    'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['flipbook']['server'],
    'inputType'               => 'text',
    'eval'                    => array( 'maxlength' => 255, 'tl_class' => 'w50', 'disabled' => true )
);

// Separate from "license"/"server" above (flipbert.at's own hosting
// licence) - this is the duncrow.com licence-studio token, checked by
// DuncrowGmbh\Flipbert\Licence\FlipbertLicenceService.
$GLOBALS['TL_DCA']['tl_settings']['fields']['duncrowLicenceKey'] = array
(
    'label'                   => &$GLOBALS['TL_LANG']['tl_settings']['flipbook']['duncrowLicenceKey'],
    'inputType'               => 'text',
    'wizard' => array(
        array('duncrowFlipbook_tl_settings', 'licenceStatusWizard'),
    ),
    'eval'                    => array( 'maxlength' => 1024, 'tl_class' => 'clr long wizard' )
);

// The alternative licence server / "skip SSL verification" testing options
// that used to live here are now in duncrow-gmbh/licence-test (its own
// backend page) - a customer site without that bundle has no such switch.

$GLOBALS['TL_DCA']['tl_settings']['palettes']['default'] .= ';{flipbook_legend:hide},license,server,duncrowLicenceKey;';


class duncrowFlipbook_tl_settings extends Backend {

    public function checkLicenses($varValue, DataContainer $dc) {

        // Empty = no old flipbert.at licence, the duncrow.com one is used
        if ('' === trim((string) $varValue)) {
            return $varValue;
        }

        $params = [
            'license' => $varValue
        ];

        $server = $GLOBALS['TL_CONFIG']['server'].'/checkLicenses';

        $client = new GuzzleHttp\Client(['timeout' => 10, 'connect_timeout' => 5]);

        // Only an explicit "no" from the server refuses the key - if the
        // server is down or broken, save it anyway and say so
        try {
            $response = $client->request('GET', $server, [
                'query' => $params
            ]);
        } catch (GuzzleException $exception) {
            Message::addInfo(sprintf('Der Lizenzschlüssel wurde gespeichert, konnte aber nicht geprüft werden - der Flipbook-Server (%s) ist gerade nicht erreichbar oder meldet einen Fehler.', $GLOBALS['TL_CONFIG']['server']));

            return $varValue;
        }

        $response = json_decode($response->getBody()->getContents());

        if(isset($response->error ) && $response->error) {

            throw new \Exception($GLOBALS['TL_LANG']['tl_settings'][$response->error]);
        }

        return $varValue;
    }

    /**
     * Wizard button next to "duncrowLicenceKey" - opens a small modal
     * iframe popup (LicenceStatusPopupController) showing the package,
     * expiry and website/flipbook quotas that key resolves to. Reads the
     * field's LIVE (possibly not-yet-saved) input value via JS rather than
     * $dc->value, so a key can be checked before hitting "Save".
     */
    public function licenceStatusWizard(DataContainer $dc): string
    {
        $url = System::getContainer()->get('router')->generate(LicenceStatusPopupController::class);

        return ' <a href="#" onclick="var v=document.getElementById(\'ctrl_'.$dc->field.'\').value;'
            .'Backend.openModalIframe({\'title\':\'Lizenzstatus\',\'url\':\''.$url.'?token=\'+encodeURIComponent(v)});return false">'
            .Image::getHtml('show.svg', 'Lizenzstatus prüfen')
            .'</a>';
    }
}
