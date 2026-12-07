<?php

namespace DuncrowGmbh\Flipbert\Controller\ContentElement;

use Contao\Automator;
use Contao\FilesModel;
use Contao\StringUtil;
use Contao\Folder;
use DuncrowGmbh\Flipbert\Licence\FlipbertLicenceService;
use DuncrowGmbh\Flipbert\Model\FlipbookModel;
use DuncrowGmbh\Flipbert\Security\FlipbookSeal;
use Contao\System;
use Symfony\Component\HttpFoundation\Request;
use Contao\CoreBundle\Controller\ContentElement\AbstractContentElementController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use Contao\ContentModel;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Contao\BackendTemplate;
use Symfony\Component\HttpFoundation\Response;


#[AsContentElement('duncrowFlipbookRow', category: 'Flipbert', template:'duncrow_flipbook_row')]
class FlipbookRowController extends AbstractContentElementController
{
    public function __construct(
        private readonly FlipbertLicenceService $licenceService,
        private readonly FlipbookSeal $seal,
    ) {
    }

    protected function getResponse(FragmentTemplate $template, ContentModel  $model, Request $request): Response
    {


        $objFlipbooks = FlipbookModel::findMultipleByIds(StringUtil::deserialize($model->duncrowFlipbooks, true));
        $projectDir = System::getContainer()->getParameter('kernel.project_dir');
        $isBackend = System::getContainer()
            ->get('contao.routing.scope_matcher')
            ->isBackendRequest(System::getContainer()->get('request_stack')->getCurrentRequest() ?? Request::create(''));

        if(isset($objFlipbooks)){
            // Front end: only published flipbooks within their start/stop
            if (!$isBackend) {
                $objFlipbooks = array_values(array_filter($objFlipbooks->getModels(), fn (FlipbookModel $flipbook) => $this->isVisible($flipbook)));
            }

            foreach($objFlipbooks as $flipbook) {
                $pdfModel = FilesModel::findByUuid($flipbook->pdf);

                if (!$pdfModel) {
                    $flipbook->thumb = '';
                    continue;
                }

                $pdf = $pdfModel->path;

                // (was '/files/flipbert' - the file system root, always missing)
                if (!file_exists($projectDir . '/files/flipbert/thumbnails')) {
                    $flipbertFolder = new Folder('files/flipbert');
                    $flipbertFolder->unprotect();
                    $thumbnailsFolder = new Folder('files/flipbert/thumbnails');
                }

                if($flipbook->thumbnail) {
                    $objFile = FilesModel::findByUuid($flipbook->thumbnail);
                    $thumbnail = $objFile ? $objFile->path : '';
                }
                else {
                    if(extension_loaded('imagick')){
                        // Absolute paths: relative ones depended on the working
                        // directory, and $this->import() doesn't exist in a
                        // content element controller (fatal error).
                        if(!file_exists($projectDir.'/files/flipbert/thumbnails/'.$flipbook->alias.'.jpg')) {
                            try {
                                $im = new \Imagick($projectDir.'/'.$pdf.'[0]');
                                $im->setImageFormat('jpg');
                                $im->writeImage($projectDir.'/files/flipbert/thumbnails/'.$flipbook->alias.'.jpg');

                                // recreate symlinks
                                (new Automator())->generateSymlinks();
                            } catch (\Throwable $e) {
                                System::getContainer()->get('monolog.logger.contao.error')->error('Flipbert: thumbnail for flipbook '.$flipbook->id.' failed: '.$e->getMessage());
                            }
                        }
                        $thumbnail = 'files/flipbert/thumbnails/'.$flipbook->alias.'.jpg';
                    }else  if(extension_loaded('gd')){
                        // TODO: Enable GD Extension (untested)
                        // if(!file_exists('files/flipbert/thumbnails/'.$flipbook->alias.'.jpg')) {

                        //     // Convert to PNG files, so GD can be used for the following processing
                        //         //../files/flipbert/thumbnails/
                        //         // JPG
                        //         $cacheDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pdftoimage' . DIRECTORY_SEPARATOR . bin2hex((new Secure())->generate());
                        //         $this->filesystem->mkdir($this->cacheDir);
                        //         (new Process([
                        //             'gs',
                        //             '-dSAFER',
                        //             '-dBATCH',
                        //             '-dNOPAUSE',
                        //             '-sDEVICE=png16m',
                        //             '-dTextAlphaBits=4',
                        //             '-dGraphicsAlphaBits=4',
                        //             '-r' . $resolution,
                        //             '-sOutputFile=' . $cacheDir . DIRECTORY_SEPARATOR . '%03d.png',
                        //             $pdf[0]
                        //             ])
                        //         )->mustRun();


                        //     // recreate symlinks
                        //     list($class, $method) = $GLOBALS['TL_PURGE']['custom']['symlinks']['callback'];
                        //     $this->import($class);
                        //     $this->$class->$method();
                        // }
                        // $thumbnail = 'files/flipbert/thumbnails/'.$flipbook->alias.'.jpg';
                        $thumbnail = '';
                    }else{
                        $thumbnail = '';
                    }
                }

                $flipbook->thumb = $thumbnail;
            }
        }


        if ($isBackend) {
            // $this->strTemplate          = 'be_wildcard';
            //$this->Template             = new \BackendTemplate($this->strTemplate);
            $template           = new BackendTemplate('backend/be_duncrow_flipbook_row');
            // headline is serialized {value, unit} - only the text belongs in the preview
            $template->title      = StringUtil::deserialize($model->headline, true)['value'] ?? '';
            $template->wildcard   = '';
            $template->flipbooks = $objFlipbooks;
        }
        else {
            $template->flipbooks = $objFlipbooks;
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
