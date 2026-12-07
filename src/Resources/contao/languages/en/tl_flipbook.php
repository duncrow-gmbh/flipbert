<?php

/**
 * Fields
 */
$GLOBALS['TL_LANG']['tl_flipbook']['title']                = array('Title', 'Please enter a title.');
$GLOBALS['TL_LANG']['tl_flipbook']['alias']                = array('Flipbook-Alias', 'The flipbook alias is a unique reference that can be called instead of the numeric flipbook ID.');
$GLOBALS['TL_LANG']['tl_flipbook']['pdf']                  = array('PDF file', 'Select the PDF file from which you want to generate the flipbook.');
$GLOBALS['TL_LANG']['tl_flipbook']['thumbnail']            = array('Thumbnail', 'Select a thumbnail if you do not want the thumbnail to be generated automatically.');
$GLOBALS['TL_LANG']['tl_flipbook']['published']            = array('Publish flipbook', 'Display the flipbook on the website.');
$GLOBALS['TL_LANG']['tl_flipbook']['metaTitle']            = array('SEO title', 'Title used for search engines and structured data. Leave blank to use the title above.');
$GLOBALS['TL_LANG']['tl_flipbook']['metaAuthor']           = array('Author/publisher', 'Included in the structured data (schema.org).');
$GLOBALS['TL_LANG']['tl_flipbook']['metaDescription']      = array('SEO description', 'Short description used for search engines, structured data and the accessible text alternative.');
$GLOBALS['TL_LANG']['tl_flipbook']['start']                = array('Display from', 'Display the flipbook only from this day on the website.');
$GLOBALS['TL_LANG']['tl_flipbook']['stop']                 = array('Display until', 'Display the flipbook on the website only until that day.');

/**
 * Buttons
 */
$GLOBALS['TL_LANG']['tl_flipbook']['new']    = array('New flipbook', 'Create a new flipbook.');
$GLOBALS['TL_LANG']['tl_flipbook']['edit']   = array('Edit flipbook', 'Edit flipbook ID %s');
$GLOBALS['TL_LANG']['tl_flipbook']['copy']   = array('Copy flipbook', 'Copy flipbook ID %s');
$GLOBALS['TL_LANG']['tl_flipbook']['delete'] = array('Delete flipbook', 'Delete flipbook ID %s');
$GLOBALS['TL_LANG']['tl_flipbook']['show']   = array('Flipbook-Details', 'Show details of the flipbook ID %s');

/**
 * Legends
 */
$GLOBALS['TL_LANG']['tl_flipbook']['general_legend']     = 'General';
$GLOBALS['TL_LANG']['tl_flipbook']['seo_legend']         = 'SEO & Structured Data';
$GLOBALS['TL_LANG']['tl_flipbook']['published_legend']   = 'Publishing';

/**
 * Infos
 */
$GLOBALS['TL_LANG']['tl_flipbook']['fillLicense'] = 'Please make sure that the license key is filled in the settings.';
$GLOBALS['TL_LANG']['tl_flipbook']['licenceInvalid'] = 'Your duncrow.com licence is not (or no longer) valid. Existing flipbooks stay visible on the website, but none can be added or edited.';

/**
 * Errors
 */
$GLOBALS['TL_LANG']['tl_flipbook']['customerNoLicencesLeft'] = 'You have already used up the maximum number of Flipbook licenses.';
$GLOBALS['TL_LANG']['tl_flipbook']['customerNotFound'] = 'No licenses were found for the stored license key.';
$GLOBALS['TL_LANG']['tl_flipbook']['activeQuotaReachedHint'] = 'You have reached your plan\'s limit of %s published flipbooks. To publish another one, please unpublish one first.';
$GLOBALS['TL_LANG']['tl_flipbook']['activeQuotaReachedBlock'] = 'Your plan allows a maximum of %s published flipbooks. Please unpublish another flipbook first before publishing this one.';
$GLOBALS['TL_LANG']['tl_flipbook']['createQuotaReached'] = 'Your plan allows a maximum of %s flipbooks. Please delete an existing flipbook before creating a new one.';
$GLOBALS['TL_LANG']['tl_flipbook']['overQuota'] = '%2$s flipbooks exist, but your Flipbert licence only allows %1$s. Please delete flipbooks until no more than %1$s are left – then you can edit, publish and unpublish them again. Need more flipbooks? Upgrade your Flipbert licence at %3$s';
$GLOBALS['TL_LANG']['tl_flipbook']['licenceCheckRequired'] = 'Your licence is being confirmed with the licence server for the first time (see the header bar) – afterwards flipbooks can be added and edited. Please reload the page then.';
$GLOBALS['TL_LANG']['tl_flipbook']['licenceOffline'] = 'Flipbert could not reach the licence server (duncrow.com) since %s – editing is locked until a licence check gets through again.';
