<?php

namespace DuncrowGmbh\Flipbert\Controller\ContentElement;

use DuncrowGmbh\Flipbert\Licence\FlipbertLicenceService;
use DuncrowGmbh\Flipbert\Model\FlipbookModel;
use DuncrowGmbh\Flipbert\Security\FlipbookSeal;
use Contao\Folder;
use Contao\StringUtil;
use Contao\System;
use Contao\ContentModel;
use Symfony\Component\HttpFoundation\Request; 
use Contao\CoreBundle\Controller\ContentElement\AbstractContentElementController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Symfony\Component\HttpFoundation\Response;
use Contao\BackendTemplate; 
    
#[AsContentElement('duncrowFlipbook', category: 'Flipbert', template:'duncrow_flipbook')]
class FlipbookController extends AbstractContentElementController
{
    public function __construct(
        private readonly FlipbertLicenceService $licenceService,
        private readonly FlipbookSeal $seal,
    ) {
    }

    protected function getResponse(FragmentTemplate $template, ContentModel $model, Request $request): Response
    {
        // dd($model); 
        $objFlipbook = FlipbookModel::findOneBy('id', $model->duncrowFlipbook);

        if (System::getContainer()
            ->get('contao.routing.scope_matcher')
            ->isBackendRequest(System::getContainer()
            ->get('request_stack')->getCurrentRequest() ?? Request::create('')))
        {
            
            $template        = new BackendTemplate('be_wildcard');
            // headline is serialized {value, unit} - only the text belongs in the preview
            $template->title      = StringUtil::deserialize($model->headline, true)['value'] ?? '';
            $template->wildcard   = $objFlipbook?->title ?? '';
        }
        else {
            if (!$objFlipbook || !$this->isVisible($objFlipbook)) {
                return new Response('');
            }

            $template->flipbook = $objFlipbook;
        }
        
        $GLOBALS['TL_JAVASCRIPT'][] = '/bundles/flipbert/assets/dflip/js/dflip.js';
        $GLOBALS['TL_JAVASCRIPT'][] = '/bundles/flipbert/dist/flipbert.js';
        $GLOBALS['TL_CSS'][] = '/bundles/flipbert/assets/dflip/css/dflip.min.css';
        $GLOBALS['TL_CSS'][] = '/bundles/flipbert/dist/flipbert.css';

        return $template->getResponse();
    }

    /**
     * published and inside its start/stop window - unpublished or expired
     * flipbooks were shown on the website anyway (incl. their PDF path).
     *
     * While the licence is invalid, only flipbooks whose PDF was set by a
     * licensed edit (see FlipbookSeal) - not one changed in the database
     * since.
     */
    private function isVisible(FlipbookModel $flipbook): bool
    {
        $now = time();

        return $flipbook->published
            && (!$flipbook->start || $flipbook->start <= $now)
            && (!$flipbook->stop || $flipbook->stop > $now)
            && (!$this->licenceService->isLocked() || $this->seal->isIntact($flipbook->row()));
    }
}
