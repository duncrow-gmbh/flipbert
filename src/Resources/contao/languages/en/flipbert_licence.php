<?php

/**
 * Automatic licence check (LicenceCheckMenuListener / LicenceCheckController)
 */
$GLOBALS['TL_LANG']['flipbert_licence']['privacyNote'] = 'Licence check: Flipbert automatically compares your licence key with the duncrow.com licence server every %s days – in the background, without interrupting your work. Only your domain and your licence key are sent (the server necessarily also sees your web server\'s IP address), no content and no personal data. Last check: %s.';
$GLOBALS['TL_LANG']['flipbert_licence']['never'] = 'never';

$GLOBALS['TL_LANG']['flipbert_licence']['badgeChecking'] = 'Checking licence …';
$GLOBALS['TL_LANG']['flipbert_licence']['badgeTitle'] = 'Flipbert is checking your licence with duncrow.com (every %s days, only your domain and licence key are sent). You can keep working as usual.';
$GLOBALS['TL_LANG']['flipbert_licence']['badgeOk'] = 'Licence checked';
$GLOBALS['TL_LANG']['flipbert_licence']['badgeUnreachable'] = 'Licence server unreachable';
$GLOBALS['TL_LANG']['flipbert_licence']['badgeInvalid'] = 'Licence invalid';
$GLOBALS['TL_LANG']['flipbert_licence']['badgeReload'] = 'Reload';

$GLOBALS['TL_LANG']['flipbert_licence']['checkValid'] = 'Licence checked: valid.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkValidUntil'] = 'Licence checked: valid until %s.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkExpired'] = 'Licence checked: expired on %s.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkInactive'] = 'Licence checked: the licence is not (or no longer) active.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkRejected'] = 'The licence server rejected your licence key: %s';
$GLOBALS['TL_LANG']['flipbert_licence']['checkUnreachable'] = 'The licence server cannot be reached right now. You can keep working as usual until %s – Flipbert retries every hour. If no connection can be made by then, editing is locked.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkUnreachableLocked'] = 'The licence server still cannot be reached – editing stays locked until a connection can be made.';
$GLOBALS['TL_LANG']['flipbert_licence']['badgeOffline'] = 'Licence server unreachable – lock on %s';
$GLOBALS['TL_LANG']['flipbert_licence']['offlineWarning'] = 'Flipbert cannot reach the licence server (duncrow.com) since %s and retries every hour. You can keep working as usual – if no connection can be made by %s, editing is locked. Please check that your web server allows HTTPS connections to duncrow.com (firewall, proxy).';

/**
 * Lock screen of an invalid licence (LicenceLockListener)
 */
$GLOBALS['TL_LANG']['flipbert_licence']['lockTitleExpired'] = 'Your Flipbert licence has expired';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTextExpired'] = 'Your licence key expired on %s. Your existing flipbooks stay visible on the website, but can only be edited again once the licence is renewed.';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTitleInactive'] = 'Your Flipbert licence is deactivated';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTextInactive'] = 'Your licence key was deactivated, for example because an invoice is still open. Your existing flipbooks stay visible on the website, but can only be edited again once the licence is reactivated.';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTitleRejected'] = 'Your licence key was rejected';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTextRejected'] = 'The licence server rejected your licence key (%s). Your existing flipbooks stay visible on the website, but cannot be edited.';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTitleKeyInvalid'] = 'Your licence key is invalid';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTextDomain'] = 'This licence key belongs to another domain.';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTextProduct'] = 'This licence key belongs to another product.';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTextSignature'] = 'The licence key is incomplete or damaged – please paste it completely under System › Settings › Flipbook.';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTitleOffline'] = 'No connection to the licence server';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTextOffline'] = 'Flipbert could not reach the licence server (duncrow.com) since %s, so editing is locked. Please check that your web server allows HTTPS connections to duncrow.com (firewall, proxy), then check again. Your existing flipbooks stay visible on the website.';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTitleNoKey'] = 'No licence key entered';
$GLOBALS['TL_LANG']['flipbert_licence']['lockTextNoKey'] = 'Enter your Flipbert licence key under System › Settings › Flipbook – then you can add and edit flipbooks.';
$GLOBALS['TL_LANG']['flipbert_licence']['lockCheckButton'] = 'Check licence status';
$GLOBALS['TL_LANG']['flipbert_licence']['lockRetryButton'] = 'Check again';
$GLOBALS['TL_LANG']['flipbert_licence']['lockRenewButton'] = 'Renew licence';
$GLOBALS['TL_LANG']['flipbert_licence']['lockSettingsButton'] = 'Go to settings';
$GLOBALS['TL_LANG']['flipbert_licence']['lockContact'] = 'Already paid or questions about your licence? Write to us: %s';
$GLOBALS['TL_LANG']['flipbert_licence']['lockMailSubject'] = 'Flipbert licence for %s';
$GLOBALS['TL_LANG']['flipbert_licence']['lockContentElement'] = 'Flipbook elements can only be edited again once the licence is valid.';

/**
 * Result of "Check licence status" while the licence stays invalid (LicenceLockListener::renderCheckResult())
 */
$GLOBALS['TL_LANG']['flipbert_licence']['checkJustDone'] = 'Just checked (%s):';
$GLOBALS['TL_LANG']['flipbert_licence']['checkStillExpired'] = 'According to the licence server, your licence is still expired (since %s). Please renew it with "Renew licence" – or write to us if you have already paid.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkStillInactive'] = 'According to the licence server, your licence key is still deactivated. Please renew the licence – or write to us if you have already paid, and we will reactivate it.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkStillRejected'] = 'The licence server still rejects your licence key (%s). Please write to us.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkStillOffline'] = 'The licence server could not be reached again. Please check that your web server allows HTTPS connections to duncrow.com, or write to us.';
$GLOBALS['TL_LANG']['flipbert_licence']['checkUnreachableKeepState'] = 'The licence server could not be reached just now – the state stored in your licence key (see above) still applies. Please try again later or write to us.';
