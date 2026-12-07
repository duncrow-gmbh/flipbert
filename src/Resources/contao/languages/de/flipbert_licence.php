<?php

/**
 * Automatic licence check (LicenceCheckMenuListener / LicenceCheckController)
 */
$GLOBALS['TL_LANG']['flipbert_licence']['privacyNote'] = 'Lizenzprüfung: Flipbert gleicht Ihren Lizenzschlüssel automatisch alle %s Tage mit dem Lizenzserver von duncrow.com ab – im Hintergrund, ohne Ihre Arbeit zu unterbrechen. Übertragen werden ausschließlich Ihre Domain und Ihr Lizenzschlüssel (technisch bedingt sieht der Server dabei auch die IP-Adresse Ihres Webservers), keine Inhalte und keine personenbezogenen Daten. Letzte Prüfung: %s.';
$GLOBALS['TL_LANG']['flipbert_licence']['never'] = 'noch nie';

$GLOBALS['TL_LANG']['flipbert_licence']['badgeChecking'] = 'Lizenz wird geprüft …';
$GLOBALS['TL_LANG']['flipbert_licence']['badgeTitle'] = 'Flipbert prüft Ihre Lizenz bei duncrow.com (alle %s Tage, übertragen werden nur Domain und Lizenzschlüssel). Sie können normal weiterarbeiten.';
$GLOBALS['TL_LANG']['flipbert_licence']['badgeOk'] = 'Lizenz geprüft';
$GLOBALS['TL_LANG']['flipbert_licence']['badgeUnreachable'] = 'Lizenzserver nicht erreichbar';
$GLOBALS['TL_LANG']['flipbert_licence']['badgeInvalid'] = 'Lizenz ungültig';
$GLOBALS['TL_LANG']['flipbert_licence']['badgeReload'] = 'Neu laden';

$GLOBALS['TL_LANG']['flipbert_licence']['checkValid'] = 'Lizenz geprüft: gültig.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkValidUntil'] = 'Lizenz geprüft: gültig bis %s.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkExpired'] = 'Lizenz geprüft: abgelaufen am %s.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkInactive'] = 'Lizenz geprüft: Die Lizenz ist nicht (mehr) aktiv.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkRejected'] = 'Der Lizenzserver hat Ihren Lizenzschlüssel abgelehnt: %s';
$GLOBALS['TL_LANG']['flipbert_licence']['checkUnreachable'] = 'Der Lizenzserver ist gerade nicht erreichbar. Sie können bis %s normal weiterarbeiten – Flipbert versucht es stündlich erneut. Kommt bis dahin keine Verbindung zustande, wird die Bearbeitung gesperrt.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkUnreachableLocked'] = 'Der Lizenzserver ist weiterhin nicht erreichbar – die Bearbeitung bleibt gesperrt, bis eine Verbindung möglich ist.';
$GLOBALS['TL_LANG']['flipbert_licence']['badgeOffline'] = 'Lizenzserver nicht erreichbar – Sperre am %s';
$GLOBALS['TL_LANG']['flipbert_licence']['offlineWarning'] = 'Flipbert kann den Lizenzserver (duncrow.com) seit %s nicht erreichen und versucht es stündlich erneut. Sie können normal weiterarbeiten – kommt bis %s keine Verbindung zustande, wird die Bearbeitung gesperrt. Bitte prüfen Sie, ob Ihr Webserver HTTPS-Verbindungen zu duncrow.com zulässt (Firewall, Proxy).';

/**
 * Lock screen of an invalid licence (LicenceLockListener)
 */
$GLOBALS['TL_LANG']['flipbert_licence']['lockTitleExpired'] = 'Ihre Flipbert-Lizenz ist abgelaufen';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTextExpired'] = 'Ihr Lizenzschlüssel ist am %s abgelaufen. Ihre bestehenden Flipbooks bleiben auf der Website sichtbar, können aber erst nach der Verlängerung wieder bearbeitet werden.';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTitleInactive'] = 'Ihre Flipbert-Lizenz ist deaktiviert';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTextInactive'] = 'Ihr Lizenzschlüssel wurde deaktiviert, zum Beispiel weil eine Rechnung noch offen ist. Ihre bestehenden Flipbooks bleiben auf der Website sichtbar, können aber erst nach der Reaktivierung wieder bearbeitet werden.';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTitleRejected'] = 'Ihr Lizenzschlüssel wurde abgelehnt';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTextRejected'] = 'Der Lizenzserver hat Ihren Lizenzschlüssel abgelehnt (%s). Ihre bestehenden Flipbooks bleiben auf der Website sichtbar, können aber nicht bearbeitet werden.';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTitleKeyInvalid'] = 'Ihr Lizenzschlüssel ist ungültig';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTextDomain'] = 'Dieser Lizenzschlüssel gehört zu einer anderen Domain.';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTextProduct'] = 'Dieser Lizenzschlüssel gehört zu einem anderen Produkt.';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTextSignature'] = 'Der Lizenzschlüssel ist unvollständig oder beschädigt – bitte fügen Sie ihn unter System › Einstellungen › Flipbook vollständig ein.';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTitleOffline'] = 'Keine Verbindung zum Lizenzserver';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTextOffline'] = 'Flipbert konnte den Lizenzserver (duncrow.com) seit %s nicht erreichen, deshalb ist die Bearbeitung gesperrt. Bitte prüfen Sie, ob Ihr Webserver HTTPS-Verbindungen zu duncrow.com zulässt (Firewall, Proxy), und prüfen Sie dann erneut. Ihre bestehenden Flipbooks bleiben auf der Website sichtbar.';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTitleNoKey'] = 'Kein Lizenzschlüssel eingetragen';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTextNoKey'] = 'Tragen Sie Ihren Flipbert-Lizenzschlüssel unter System › Einstellungen › Flipbook ein – danach können Sie Flipbooks anlegen und bearbeiten.';
$GLOBALS['TL_LANG']['flipbert_licence']['lockCheckButton'] = 'Lizenzstatus prüfen';
$GLOBALS['TL_LANG']['flipbert_licence']['lockRetryButton'] = 'Erneut prüfen';
$GLOBALS['TL_LANG']['flipbert_licence']['lockRenewButton'] = 'Lizenz verlängern';
$GLOBALS['TL_LANG']['flipbert_licence']['lockSettingsButton'] = 'Zu den Einstellungen';
$GLOBALS['TL_LANG']['flipbert_licence']['lockContact'] = 'Schon bezahlt oder Fragen zur Lizenz? Schreiben Sie uns: %s';
$GLOBALS['TL_LANG']['flipbert_licence']['lockMailSubject'] = 'Flipbert-Lizenz für %s';
$GLOBALS['TL_LANG']['flipbert_licence']['lockContentElement'] = 'Flipbook-Elemente können erst wieder bearbeitet werden, wenn die Lizenz gültig ist.';

/**
 * Result of "Lizenzstatus prüfen" while the licence stays invalid (LicenceLockListener::renderCheckResult())
 */
$GLOBALS['TL_LANG']['flipbert_licence']['checkJustDone'] = 'Gerade geprüft (%s Uhr):';
$GLOBALS['TL_LANG']['flipbert_licence']['checkStillExpired'] = 'Laut Lizenzserver ist Ihre Lizenz weiterhin abgelaufen (seit %s). Bitte verlängern Sie sie über „Lizenz verlängern“ – oder schreiben Sie uns, falls Sie bereits bezahlt haben.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkStillInactive'] = 'Laut Lizenzserver ist Ihr Lizenzschlüssel weiterhin deaktiviert. Bitte verlängern Sie die Lizenz – oder schreiben Sie uns, falls Sie bereits bezahlt haben, dann aktivieren wir ihn wieder.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkStillRejected'] = 'Der Lizenzserver lehnt Ihren Lizenzschlüssel weiterhin ab (%s). Bitte schreiben Sie uns.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkStillOffline'] = 'Der Lizenzserver war wieder nicht erreichbar. Bitte prüfen Sie, ob Ihr Webserver HTTPS-Verbindungen zu duncrow.com zulässt, oder schreiben Sie uns.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkUnreachableKeepState'] = 'Der Lizenzserver war gerade nicht erreichbar – es gilt weiter der Stand aus Ihrem Lizenzschlüssel (siehe oben). Bitte versuchen Sie es später erneut oder schreiben Sie uns.';
