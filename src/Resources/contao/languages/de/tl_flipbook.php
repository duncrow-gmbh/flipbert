<?php

/**
 * Fields
 */
$GLOBALS['TL_LANG']['tl_flipbook']['title']                = array('Titel', 'Bitte geben Sie einen Titel ein.');
$GLOBALS['TL_LANG']['tl_flipbook']['alias']                = array('Flipbook-Alias', 'Der Flipbook-Alias ist eine eindeutige Referenz, die anstelle der numerischen Flipbook-ID aufgerufen werden kann.');
$GLOBALS['TL_LANG']['tl_flipbook']['pdf']                  = array('PDF-Datei', 'Wählen Sie die PDF-Datei, aus welcher das Flipbook generiert werden soll.');
$GLOBALS['TL_LANG']['tl_flipbook']['thumbnail']            = array('Thumbnail', 'Wählen Sie ein Thumbnail aus, wenn Sie nicht wünschen, dass das Thumbnail automatisch generiert wird.');
$GLOBALS['TL_LANG']['tl_flipbook']['published']            = array('Flipbook veröffentlichen', 'Das Flipbook auf der Webseite anzeigen.');
$GLOBALS['TL_LANG']['tl_flipbook']['metaTitle']            = array('SEO-Titel', 'Titel für Suchmaschinen und strukturierte Daten. Leer lassen, um den Titel oben zu verwenden.');
$GLOBALS['TL_LANG']['tl_flipbook']['metaAuthor']           = array('Autor/Herausgeber', 'Wird in den strukturierten Daten (schema.org) angegeben.');
$GLOBALS['TL_LANG']['tl_flipbook']['metaDescription']      = array('SEO-Beschreibung', 'Kurzbeschreibung für Suchmaschinen, strukturierte Daten und die barrierefreie Textalternative.');
$GLOBALS['TL_LANG']['tl_flipbook']['start']                = array('Anzeigen ab', 'Das Flipbook erst ab diesem Tag auf der Webseite anzeigen.');
$GLOBALS['TL_LANG']['tl_flipbook']['stop']                 = array('Anzeigen bis', 'Das Flipbook nur bis zu diesem Tag auf der Webseite anzeigen.');

/**
 * Buttons
 */
$GLOBALS['TL_LANG']['tl_flipbook']['new']    = array('Neues Flipbook', 'Erstellen Sie ein neues Flipbook.');
$GLOBALS['TL_LANG']['tl_flipbook']['edit']   = array('Flipbook bearbeiten', 'Flipbook ID %s bearbeiten');
$GLOBALS['TL_LANG']['tl_flipbook']['copy']   = array('Flipbook kopieren', 'Flipbook ID %s kopieren');
$GLOBALS['TL_LANG']['tl_flipbook']['delete'] = array('Flipbook löschen', 'Flipbook ID %s löschen');
$GLOBALS['TL_LANG']['tl_flipbook']['show']   = array('Flipbook-Details', 'Details zum Flipbook ID %s anzeigen.');

/**
 * Legends
 */
$GLOBALS['TL_LANG']['tl_flipbook']['general_legend']     = 'Allgemein';
$GLOBALS['TL_LANG']['tl_flipbook']['seo_legend']         = 'SEO & Strukturierte Daten';
$GLOBALS['TL_LANG']['tl_flipbook']['published_legend']   = 'Veröffentlichung';

/**
 * Infos
 */
$GLOBALS['TL_LANG']['tl_flipbook']['fillLicense'] = 'Bitte stellen Sie sicher, dass der Lizenzschlüssel in den Einstellungen ausgefüllt ist.';
$GLOBALS['TL_LANG']['tl_flipbook']['licenceInvalid'] = 'Ihre duncrow.com-Lizenz ist nicht (mehr) gültig. Bestehende Flipbooks bleiben auf der Website sichtbar, es können jedoch keine neuen hinzugefügt oder bearbeitet werden.';

/**
 * Errors
 */
$GLOBALS['TL_LANG']['tl_flipbook']['customerNoLicencesLeft'] = 'Sie haben bereits die maximale Anzahl an Flipbook-Lizenzen verbraucht.';
$GLOBALS['TL_LANG']['tl_flipbook']['customerNotFound'] = 'Es wurden keine Lizenzen für den hinterlegten Lizenzschlüssel gefunden.';
$GLOBALS['TL_LANG']['tl_flipbook']['activeQuotaReachedHint'] = 'Sie haben die maximale Anzahl von %s veröffentlichten Flipbooks Ihres Pakets erreicht. Um ein weiteres zu veröffentlichen, deaktivieren Sie bitte zuerst ein anderes.';
$GLOBALS['TL_LANG']['tl_flipbook']['activeQuotaReachedBlock'] = 'Ihr Paket erlaubt maximal %s veröffentlichte Flipbooks. Bitte deaktivieren Sie zuerst ein anderes Flipbook, bevor Sie dieses veröffentlichen.';
$GLOBALS['TL_LANG']['tl_flipbook']['createQuotaReached'] = 'Ihr Paket erlaubt maximal %s Flipbooks. Bitte löschen Sie zuerst ein bestehendes Flipbook, bevor Sie ein neues anlegen.';
$GLOBALS['TL_LANG']['tl_flipbook']['overQuota'] = 'Es sind %2$s Flipbooks angelegt, Ihre Flipbert-Lizenz erlaubt jedoch nur %1$s. Bitte löschen Sie Flipbooks, bis höchstens %1$s übrig sind – danach können Sie Flipbooks wieder bearbeiten, veröffentlichen und deaktivieren. Sie benötigen mehr Flipbooks? Erweitern Sie Ihre Flipbert-Lizenz unter %3$s';
$GLOBALS['TL_LANG']['tl_flipbook']['licenceCheckRequired'] = 'Ihre Lizenz wird gerade zum ersten Mal beim Lizenzserver bestätigt (siehe oben in der Kopfzeile) – danach können Flipbooks hinzugefügt und bearbeitet werden. Bitte laden Sie die Seite anschließend neu.';
$GLOBALS['TL_LANG']['tl_flipbook']['licenceOffline'] = 'Flipbert konnte den Lizenzserver (duncrow.com) seit %s nicht erreichen – die Bearbeitung ist gesperrt, bis eine Lizenzprüfung wieder durchkommt.';
