<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/clock.php';

/*
 * Branded, bilingual email templates (Phase 5C). Each template exists in
 * English and Somali; a message is rendered in the recipient's language
 * (users.preferred_language, or the language chosen on the recovery form).
 *
 * The HTML uses tables and inline styles because mail programs ignore style
 * sheets, and it loads nothing from the internet (no images, fonts or
 * tracking). Every value is escaped. Links are built only from APP_PUBLIC_URL,
 * never from the request's Host header.
 *
 * Somali wording is listed for review by a native speaker in web/README.md.
 */

const EMAIL_TEMPLATES = [
    'password_recovery', 'password_changed', 'warranty_registered', 'warranty_expiry_reminder',
    'claim_status_update', 'repair_completed', 'replacement_decision', 'replacement_completed',
    // Phase 6D-6G: store accounts and orders.
    'account_verification', 'account_exists', 'order_confirmation', 'order_status_update',
    'order_ready_for_pickup', 'order_out_for_delivery', 'order_receipt',
];

/** Order status in the reader's language (Phase 6F). */
function orderStatusLabel(string $status, string $lang): string
{
    $labels = [
        'en' => ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'preparing' => 'Preparing', 'ready_for_pickup' => 'Ready for pickup',
            'out_for_delivery' => 'Out for delivery', 'delivered' => 'Delivered', 'completed' => 'Completed', 'cancelled' => 'Cancelled',
            'returned' => 'Returned', 'refunded' => 'Refunded'],
        'so' => ['pending' => 'Sugaya', 'confirmed' => 'La xaqiijiyey', 'preparing' => 'Diyaarin ku jira', 'ready_for_pickup' => 'Diyaar u ah in la qaado',
            'out_for_delivery' => 'Gaarsiin ku jira', 'delivered' => 'La gaarsiiyey', 'completed' => 'La dhammeeyey', 'cancelled' => 'La joojiyey',
            'returned' => 'La soo celiyey', 'refunded' => 'Lacagta waa la celiyey'],
    ];
    return $labels[$lang][$status] ?? $status;
}

/** Absolute link into the web app (trusted base URL only). */
function appLink(string $query = ''): string
{
    return APP_PUBLIC_URL . '/web/' . ($query === '' ? '' : '?' . ltrim($query, '?'));
}

function emailReference(string $prefix, int $id): string
{
    return sprintf('%s-%06d', $prefix, $id);
}

/** Plain date (YYYY-MM-DD) as "9 Mar 2025" / "9 Mar 2025" (Somali short months). */
function emailDate(?string $date, string $lang): string
{
    if ($date === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $m) !== 1) {
        return '';
    }
    $months = $lang === 'so'
        ? ['Jan', 'Feb', 'Mar', 'Abr', 'Maj', 'Jun', 'Luu', 'Ogs', 'Seb', 'Okt', 'Nof', 'Dis']
        : ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    return (int) $m[3] . ' ' . $months[(int) $m[2] - 1] . ' ' . $m[1];
}

/** UTC moment shown in the business time zone, e.g. "24 Dec 2026, 14:05 (Africa/Mogadishu)". */
function emailMoment(?string $utc, string $lang): string
{
    if ($utc === null || $utc === '') {
        return '';
    }
    $local = (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(businessTimezone());
    return emailDate($local->format('Y-m-d'), $lang) . ', ' . $local->format('H:i') . ' (' . businessTimezone()->getName() . ')';
}

function claimStatusLabel(string $status, string $lang): string
{
    $labels = [
        'en' => ['submitted' => 'Submitted', 'approved' => 'Approved', 'rejected' => 'Rejected', 'in_repair' => 'In repair', 'resolved' => 'Resolved', 'closed' => 'Closed'],
        'so' => ['submitted' => 'La gudbiyey', 'approved' => 'La oggolaaday', 'rejected' => 'La diiday', 'in_repair' => 'Dayactir ku jira', 'resolved' => 'La xalliyey', 'closed' => 'La xiray'],
    ];
    return $labels[$lang][$status] ?? $status;
}

function emailEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Builds the message. $params holds plain values (names, references, dates,
 * links); everything is escaped here. Returns subject, html and text.
 */
function renderEmail(string $template, string $lang, array $params): array
{
    if (!in_array($template, EMAIL_TEMPLATES, true)) {
        throw new InvalidArgumentException('Unknown email template.');
    }
    $lang = $lang === 'so' ? 'so' : 'en';
    $so = $lang === 'so';
    $name = trim((string) ($params['name'] ?? ''));
    $greeting = $so ? ($name !== '' ? 'Salaan ' . $name . ',' : 'Salaan,') : ($name !== '' ? 'Hello ' . $name . ',' : 'Hello,');
    $facts = [];
    $notice = null;
    $button = null;

    switch ($template) {
        case 'password_recovery':
            $minutes = (int) ($params['minutes'] ?? PASSWORD_RESET_TTL_MINUTES);
            $subject = $so ? 'Dib u deji furaha sirta Dammaanad' : 'Reset your Dammaanad password';
            $heading = $so ? 'Dib u deji furaha sirta' : 'Reset your password';
            $lines = $so
                ? ['Waxaan helnay codsi ah in dib loo dejiyo furaha sirta ah ee akoonkaaga Dammaanad.', 'Riix badhanka hoose si aad u doorato fure cusub. Xiriirku hal mar oo keliya ayuu shaqeeyaa wuxuuna dhacayaa ' . $minutes . ' daqiiqo kadib.']
                : ['We received a request to reset the password for your Dammaanad account.', 'Use the button below to choose a new password. The link works once and expires in ' . $minutes . ' minutes.'];
            $button = [$so ? 'Dooro fure cusub' : 'Choose a new password', (string) $params['link']];
            $notice = $so
                ? 'Haddii aadan adigu codsan, iska indho tir iimaylkan. Furahaaga sirta isma beddelayo. Dammaanad weligeed kuma weydiin doonto furahaaga sirta.'
                : 'If you did not ask for this, ignore this email. Your password will not change. Dammaanad will never ask you for your password.';
            break;
        case 'password_changed':
            $method = (string) ($params['method'] ?? 'profile');
            $how = [
                'en' => ['recovery' => 'with a password reset link', 'profile' => 'from your profile', 'admin_reset' => 'by an administrator, who gave you a temporary password'],
                'so' => ['recovery' => 'iyadoo la isticmaalay xiriir dib-u-dejin', 'profile' => 'bogga xogtaada', 'admin_reset' => 'maamule, oo ku siiyey fure ku meel gaar ah'],
            ][$lang][$method] ?? '';
            $subject = $so ? 'Furaha sirta Dammaanad waa la beddelay' : 'Your Dammaanad password was changed';
            $heading = $so ? 'Furaha sirta waa la beddelay' : 'Your password was changed';
            $lines = $so
                ? ['Furaha sirta ah ee akoonkaaga waa la beddelay ' . $how . '.', 'Ammaankaaga awgeed, qalab kasta oo akoonkaaga ku jiray waa laga saaray. Mar kale gal adigoo isticmaalaya furaha cusub.']
                : ['The password for your account was changed ' . $how . '.', 'For your security, every device that was signed in to your account has been signed out. Sign in again with the new password.'];
            $facts[] = [$so ? 'Goorta' : 'When', emailMoment($params['changedAt'] ?? null, $lang)];
            $button = [$so ? 'Gal' : 'Sign in', appLink('page=login')];
            $notice = $so
                ? 'Haddii aanad adigu beddelin, isla markiiba la xiriir maamulaha nidaamka.'
                : 'If you did not make this change, contact your system administrator immediately.';
            break;
        case 'warranty_registered':
            $reference = emailReference('W', (int) $params['warrantyId']);
            $subject = $so ? 'Dammaanaddaada ' . $reference . ' waa la diiwaangeliyey' : 'Your warranty ' . $reference . ' is registered';
            $heading = $so ? 'Dammaanad cusub' : 'Your new warranty';
            $lines = $so
                ? ['Dammaanad ayaa laguu diiwaangeliyey alaabtan ' . $params['product'] . '. Waxaad ka arki kartaa Dammaanadahayga.']
                : ['A warranty has been registered for your ' . $params['product'] . '. You can see it under My warranties.'];
            $facts = [
                [$so ? 'Tixraac' : 'Reference', $reference],
                [$so ? 'Alaab' : 'Product', (string) $params['product']],
                [$so ? 'Dammaanaddu waxay bilaabataa' : 'Coverage starts', emailDate($params['coverageStart'] ?? null, $lang)],
                [$so ? 'Dammaanaddu waxay dhammaanaysaa' : 'Coverage ends', emailDate($params['expiresOn'] ?? null, $lang)],
            ];
            $button = [$so ? 'Fur dammaanadda' : 'Open the warranty', appLink('page=module&module=my-warranties&id=' . (int) $params['warrantyId'])];
            break;
        case 'warranty_expiry_reminder':
            $reference = emailReference('W', (int) $params['warrantyId']);
            $days = (int) $params['daysLeft'];
            $subject = $so
                ? ($days === 0 ? 'Dammaanaddaada ' . $reference . ' waxay dhammaanaysaa maanta' : 'Dammaanaddaada ' . $reference . ' waxay dhammaanaysaa ' . $days . ' ' . ($days === 1 ? 'maalin' : 'maalmood') . ' kadib')
                : ($days === 0 ? 'Your warranty ' . $reference . ' ends today' : 'Your warranty ' . $reference . ' ends in ' . $days . ' ' . ($days === 1 ? 'day' : 'days'));
            $heading = $so ? 'Xusuusin: dammaanaddu waxay dhowdahay inay dhammaato' : 'Reminder: your warranty is ending';
            $lines = $so
                ? ['Dammaanadda ' . $params['product'] . ' waxay dhammaanaysaa ' . emailDate($params['expiresOn'] ?? null, $lang) . '.', 'Haddii alaabtu cillad leedahay, gudbi codsi ka hor inta dammaanaddu aysan dhammaan.']
                : ['The warranty for your ' . $params['product'] . ' ends on ' . emailDate($params['expiresOn'] ?? null, $lang) . '.', 'If the product has a fault, submit a claim before the warranty ends.'];
            $facts = [
                [$so ? 'Tixraac' : 'Reference', $reference],
                [$so ? 'Dhammaadka' : 'Ends', emailDate($params['expiresOn'] ?? null, $lang)],
            ];
            $button = [$so ? 'Gudbi codsi' : 'Submit a claim', appLink('page=module&module=submit-claim')];
            break;
        case 'claim_status_update':
            $reference = emailReference('CLM', (int) $params['claimId']);
            $status = claimStatusLabel((string) $params['status'], $lang);
            $subject = $so ? 'Codsigaaga ' . $reference . ': ' . $status : 'Your claim ' . $reference . ': ' . $status;
            $heading = $so ? 'Codsigaaga waa la cusboonaysiiyey' : 'Your claim was updated';
            $lines = $so
                ? ['Xaaladda codsigaaga ' . $reference . ' ee ' . $params['product'] . ' hadda waa: ' . $status . '.']
                : ['Your claim ' . $reference . ' for the ' . $params['product'] . ' is now: ' . $status . '.'];
            if (!empty($params['reason'])) {
                $facts[] = [$so ? 'Sababta' : 'Reason', (string) $params['reason']];
            }
            $button = [$so ? 'La soco codsiga' : 'Track the claim', appLink('page=module&module=claim-tracking&id=' . (int) $params['claimId'])];
            break;
        case 'repair_completed':
            $reference = emailReference('RPR', (int) $params['repairId']);
            $subject = $so ? 'Dayactirka ' . $reference . ' waa la dhammeeyey' : 'Repair ' . $reference . ' is complete';
            $heading = $so ? 'Dayactirku waa dhammaaday' : 'Your repair is complete';
            $lines = $so
                ? ['Dayactirka ' . $params['product'] . ' (codsiga ' . emailReference('CLM', (int) $params['claimId']) . ') waa la dhammeeyey. Dukaanka ayaa kula soo xiriiri doona si aad u qaadato.']
                : ['The repair of your ' . $params['product'] . ' (claim ' . emailReference('CLM', (int) $params['claimId']) . ') is complete. The store will contact you about collection.'];
            $button = [$so ? 'Eeg dayactirka' : 'View the repair', appLink('page=module&module=repairs&id=' . (int) $params['repairId'])];
            break;
        case 'replacement_decision':
            $reference = emailReference('RPL', (int) $params['replacementId']);
            $approved = ($params['decision'] ?? '') === 'approved';
            $subject = $so
                ? ($approved ? 'Beddelka ' . $reference . ' waa la oggolaaday' : 'Beddelka ' . $reference . ' lama oggolaan')
                : ($approved ? 'Replacement ' . $reference . ' approved' : 'Replacement ' . $reference . ' not approved');
            $heading = $so ? ($approved ? 'Beddelkaaga waa la oggolaaday' : 'Go\'aanka beddelka') : ($approved ? 'Your replacement was approved' : 'Replacement decision');
            $lines = $so
                ? [$approved ? 'Beddelka ' . $params['product'] . ' waa la oggolaaday. Dukaanku wuu kula soo xiriiri doonaa marka alaabta cusub diyaar noqoto.' : 'Codsiga beddelka ' . $params['product'] . ' lama oggolaan. Codsigaaga weli waa furan yahay si xal kale loo helo.']
                : [$approved ? 'The replacement for your ' . $params['product'] . ' was approved. The store will contact you when the new unit is ready.' : 'The replacement request for your ' . $params['product'] . ' was not approved. Your claim stays open so another solution can be arranged.'];
            if (!empty($params['reason'])) {
                $facts[] = [$so ? 'Sababta' : 'Reason', (string) $params['reason']];
            }
            $button = [$so ? 'Eeg beddelka' : 'View the replacement', appLink('page=module&module=replacements&id=' . (int) $params['replacementId'])];
            break;
        case 'replacement_completed':
            $reference = emailReference('RPL', (int) $params['replacementId']);
            $warranty = emailReference('W', (int) $params['warrantyId']);
            $subject = $so ? 'Beddelka ' . $reference . ' waa la dhammaystiray' : 'Replacement ' . $reference . ' is complete';
            $heading = $so ? 'Alaabtaada cusub' : 'Your new unit';
            $lines = $so
                ? ['Waxaa lagu siiyey alaab cusub oo ' . $params['product'] . ' ah. Dammaanaddaada waxay u gudubtay dammaanadda cusub ' . $warranty . '.']
                : ['You have been given a new ' . $params['product'] . '. Your coverage has moved to the new warranty ' . $warranty . '.'];
            $facts = [
                [$so ? 'Dammaanadda cusub' : 'New warranty', $warranty],
                [$so ? 'Dammaanaddu waxay dhammaanaysaa' : 'Coverage ends', emailDate($params['expiresOn'] ?? null, $lang)],
            ];
            $button = [$so ? 'Fur dammaanadda' : 'Open the warranty', appLink('page=module&module=my-warranties&id=' . (int) $params['warrantyId'])];
            break;
        case 'account_verification':
            $hours = (int) ($params['hours'] ?? 24);
            $subject = $so ? 'Xaqiiji iimaylkaaga Dammaanad Electronics' : 'Confirm your Dammaanad Electronics email';
            $heading = $so ? 'Xaqiiji iimaylkaaga' : 'Confirm your email address';
            $lines = $so
                ? ['Waad ku mahadsan tahay is-diiwaangelinta dukaanka Dammaanad Electronics.', 'Riix badhanka hoose si aad u xaqiijiso iimaylkaaga. Xiriirku hal mar ayuu shaqeeyaa wuxuuna dhacayaa ' . $hours . ' saacadood kadib.']
                : ['Thank you for registering with the Dammaanad Electronics store.', 'Use the button below to confirm your email address. The link works once and expires in ' . $hours . ' hours.'];
            $button = [$so ? 'Xaqiiji iimaylka' : 'Confirm email', (string) $params['link']];
            $notice = $so
                ? 'Haddii aadan adigu is-diiwaangelin, iska indho tir iimaylkan. Akoonku ma shaqayn doono ilaa la xaqiijiyo.'
                : 'If you did not register, ignore this email. The account cannot place orders until it is confirmed.';
            break;
        case 'account_exists':
            $subject = $so ? 'Akoon Dammaanad Electronics ah ayaad horey u lahayd' : 'You already have a Dammaanad Electronics account';
            $heading = $so ? 'Akoonkaagu wuu jiraa' : 'Your account already exists';
            $lines = $so
                ? ['Waxaa la isku dayay in akoon cusub lagu sameeyo iimaylkan, laakiin akoon horey ayuu ugu jiray.', 'Haddii aad ilowday furaha sirta, riix badhanka hoose si aad dib ugu dejiso.']
                : ['Someone tried to create a new account with this email address, but an account already uses it.', 'If you forgot your password, use the button below to reset it.'];
            $button = [$so ? 'Dib u deji furaha sirta' : 'Reset password', (string) $params['link']];
            $notice = $so ? 'Haddii aadan adigu isku dayin, iska indho tir iimaylkan. Waxba isma beddelin.' : 'If this was not you, ignore this email. Nothing was changed.';
            break;
        case 'order_confirmation':
        case 'order_status_update':
        case 'order_ready_for_pickup':
        case 'order_out_for_delivery':
        case 'order_receipt':
            $number = (string) ($params['orderNumber'] ?? '');
            $status = orderStatusLabel((string) ($params['status'] ?? ''), $lang);
            $pickup = ($params['fulfilment'] ?? 'pickup') === 'pickup';
            [$subject, $heading, $lines] = match ($template) {
                'order_confirmation' => $so
                    ? ['Dalabkaaga ' . $number . ' waa la helay', 'Waad ku mahadsan tahay dalabkaaga', ['Dalabkaaga ' . $number . ' waa la helay. Alaabta waa laguu hayaa ' . ORDER_RESERVATION_HOURS . ' saacadood inta lacagta la sugayo.', 'Lacag-bixintu waa TIJAABO: lacag dhab ah lagama jarayo.']]
                    : ['Order ' . $number . ' received', 'Thank you for your order', ['We have received your order ' . $number . '. The items are held for you for ' . ORDER_RESERVATION_HOURS . ' hours while payment is pending.', 'Payments on this site are a DEMONSTRATION: no real money is taken.']],
                'order_ready_for_pickup' => $so
                    ? ['Dalabkaaga ' . $number . ' diyaar ayuu u yahay in la qaado', 'Kaalay qaado dalabkaaga', ['Dalabkaaga ' . $number . ' waa diyaar. Dukaanka Boosaaso kasoo qaado. Keen rasiidka ama lambarka dalabka.']]
                    : ['Order ' . $number . ' is ready for pickup', 'Your order is ready', ['Your order ' . $number . ' is ready. Collect it from the store in Boosaaso and bring the order number.']],
                'order_out_for_delivery' => $so
                    ? ['Dalabkaaga ' . $number . ' waa la soo dirayaa', 'Dalabkaagu waa jidka', ['Dalabkaaga ' . $number . ' waxaa la raray si laguu gaarsiiyo. Fadlan taleefankaagu ha furnaado.']]
                    : ['Order ' . $number . ' is out for delivery', 'Your order is on its way', ['Your order ' . $number . ' is on its way to you. Please keep your phone switched on.']],
                'order_receipt' => $so
                    ? ['Rasiidka dalabka ' . $number, 'Waad ku mahadsan tahay iibkaaga', ['Alaabta dalabka ' . $number . ' waa lagu wareejiyey. Dammaanaddu waxay bilaabatay maanta; waxaad ka arki kartaa Dammaanadahayga.']]
                    : ['Receipt for order ' . $number, 'Thank you for your purchase', ['The items of order ' . $number . ' were handed over to you. Their warranties start today; see them under My warranties.']],
                default => $so
                    ? ['Dalabka ' . $number . ': ' . $status, 'Xaaladda dalabka waa la cusboonaysiiyey', ['Xaaladda dalabkaaga ' . $number . ' hadda waa: ' . $status . '.']]
                    : ['Order ' . $number . ': ' . $status, 'Your order status changed', ['The status of your order ' . $number . ' is now: ' . $status . '.']],
            };
            $facts = [
                [$so ? 'Lambarka dalabka' : 'Order number', $number],
                [$so ? 'Xaaladda' : 'Status', $status],
                [$so ? 'Wadarta' : 'Total', isset($params['total']) ? (string) $params['total'] . ' USD' : ''],
                [$so ? 'Qaabka helitaanka' : 'Fulfilment', $so ? ($pickup ? 'Dukaanka kasoo qaado — Free' : 'Gaarsiin') : ($pickup ? 'Store pickup — Free' : 'Delivery')],
            ];
            if (isset($params['amount'])) {
                $facts[] = [$so ? 'Lacagta la celiyey (tijaabo)' : 'Refunded (simulated)', (string) $params['amount'] . ' USD'];
            }
            $button = [$so ? 'Eeg dalabka' : 'View the order', appLink('page=order&id=' . (int) ($params['orderId'] ?? 0))];
            break;
        default:
            throw new InvalidArgumentException('Unknown email template.');
    }

    $footer = $so
        ? 'Iimaylkan waxaa diray Dammaanad, nidaamka maaraynta dammaanadda alaabta. Ha ka jawaabin iimaylkan.'
        : 'This email was sent by Dammaanad, the product warranty management system. Please do not reply to this email.';
    $preferences = $template === 'password_recovery' || $template === 'password_changed'
        ? ($so ? 'Ogeysiisyada ammaanka had iyo jeer waa la diraa.' : 'Security notices are always sent.')
        : ($so ? 'Ka beddel ogeysiisyada iimaylka Dejinta.' : 'Change email notifications in Settings.');

    // Phase 5D: where to get help, in every email.
    $support = $so
        ? 'Caawimaad ma u baahan tahay? La xiriir dukaanka aad ka diiwaangelisay alaabta ama maamulaha Dammaanad.'
        : 'Need help? Contact the store where your product was registered, or your Dammaanad administrator.';
    return [
        'subject' => $subject,
        'html' => emailHtml($lang, $subject, $heading, $greeting, $lines, $facts, $button, $notice, $footer, $preferences, $support),
        'text' => emailText($greeting, $heading, $lines, $facts, $button, $notice, $footer, $preferences, $support),
    ];
}

function emailHtml(string $lang, string $subject, string $heading, string $greeting, array $lines, array $facts, ?array $button, ?string $notice, string $footer, string $preferences, string $support = ''): string
{
    // Phase 5D layout: table-based (Outlook), inline styles (Gmail), a fixed
    // 600 px column for Outlook desktop, narrower padding on phones, a hidden
    // preview line for inbox lists, and a button whose whole area is clickable
    // in Outlook (border-based). Text colours meet WCAG AA on their backgrounds.
    $font = "font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;";
    $preview = (string) ($lines[0] ?? $heading);
    $paragraphs = '';
    foreach ($lines as $line) {
        $paragraphs .= '<p style="margin:0 0 14px;' . $font . 'font-size:15px;line-height:1.6;color:#0f172a;">' . emailEscape((string) $line) . '</p>';
    }
    $factRows = '';
    foreach ($facts as [$label, $value]) {
        if ($value === '') {
            continue;
        }
        $factRows .= '<tr><td class="dm-fact-label" style="padding:10px 14px;border-bottom:1px solid #e2e8f0;' . $font . 'font-size:13px;color:#586779;width:42%;vertical-align:top;">' . emailEscape((string) $label) . '</td>'
            . '<td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;' . $font . 'font-size:14px;color:#0f172a;font-weight:600;vertical-align:top;word-break:break-word;">' . emailEscape((string) $value) . '</td></tr>';
    }
    $factTable = $factRows === '' ? '' : '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e2e8f0;border-radius:10px;border-collapse:separate;margin:6px 0 20px;">' . $factRows . '</table>';
    $buttonHtml = '';
    if ($button !== null) {
        [$label, $href] = $button;
        $buttonHtml = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 22px;"><tr><td bgcolor="#047857" style="border-radius:10px;background:#047857;">'
            . '<a href="' . emailEscape($href) . '" target="_blank" rel="noopener" style="display:inline-block;border:13px solid #047857;border-left-width:26px;border-right-width:26px;border-radius:10px;background:#047857;' . $font . 'font-size:15px;line-height:1.2;font-weight:600;color:#ffffff;text-decoration:none;">' . emailEscape($label) . '</a></td></tr></table>'
            . '<p style="margin:0 0 18px;' . $font . 'font-size:12px;line-height:1.5;color:#586779;">' . ($lang === 'so' ? 'Haddii badhanku shaqayn waayo, nuqul ka samee xiriirkan oo ku dheji browser-kaaga:' : 'If the button does not work, copy this link into your browser:')
            . '<br><span style="word-break:break-all;color:#0b1f3a;">' . emailEscape($href) . '</span></p>';
    }
    $noticeHtml = $notice === null ? '' : '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px;"><tr><td style="padding:12px 14px;background:#fff7ed;border:1px solid #fed7aa;border-radius:10px;' . $font . 'font-size:13px;line-height:1.5;color:#7c2d12;">' . emailEscape($notice) . '</td></tr></table>';

    return '<!DOCTYPE html><html lang="' . $lang . '" dir="ltr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="x-apple-disable-message-reformatting"><meta name="format-detection" content="telephone=no,date=no,address=no,email=no">'
        . '<meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><title>' . emailEscape($subject) . '</title>'
        . '<style>@media only screen and (max-width:620px){.dm-pad{padding-left:18px!important;padding-right:18px!important}.dm-outer{padding:12px 6px!important}.dm-h1{font-size:20px!important}.dm-fact-label{width:38%!important}}</style></head>'
        . '<body style="margin:0;padding:0;background:#f1f5f9;-webkit-text-size-adjust:100%;">'
        . '<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:#f1f5f9;">' . emailEscape($preview) . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;"><tr><td class="dm-outer" align="center" style="padding:24px 12px;">'
        . '<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0"><tr><td><![endif]-->'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;">'
        // RC3 brand header: navy band with a mint top line, a mint "D" in a shield-shaped cell
        // (square in Outlook, which ignores border-radius) and the letter-spaced ELECTRONICS
        // subtitle. Text only, no image or SVG, so it shows even when images are blocked.
        . '<tr><td class="dm-pad" bgcolor="#02182d" style="background:#02182d;border-top:4px solid #2ff3c6;padding:20px 28px;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0"><tr>'
        . '<td width="40" height="44" align="center" valign="middle" style="width:40px;height:44px;border:2px solid #2ff3c6;border-radius:10px 10px 20px 20px;text-align:center;vertical-align:middle;' . $font . 'font-size:21px;line-height:1;font-weight:800;color:#2ff3c6;">D</td>'
        . '<td style="padding-left:14px;vertical-align:middle;">'
        . '<div style="' . $font . 'font-size:21px;line-height:1.15;font-weight:800;color:#ffffff;">Dammaanad</div>'
        . '<div style="' . $font . 'font-size:11px;line-height:1.5;font-weight:700;letter-spacing:3.5px;color:#2ff3c6;text-transform:uppercase;">Electronics</div>'
        . '</td></tr></table>'
        . '</td></tr>'
        . '<tr><td class="dm-pad" style="padding:28px 28px 8px;">'
        . '<h1 class="dm-h1" style="margin:0 0 16px;' . $font . 'font-size:22px;line-height:1.3;font-weight:700;color:#0b1f3a;">' . emailEscape($heading) . '</h1>'
        . '<p style="margin:0 0 14px;' . $font . 'font-size:15px;line-height:1.6;color:#0f172a;">' . emailEscape($greeting) . '</p>'
        . $paragraphs . $factTable . $buttonHtml . $noticeHtml
        . '</td></tr>'
        . '<tr><td class="dm-pad" style="padding:18px 28px;background:#f8fafc;border-top:1px solid #e2e8f0;' . $font . 'font-size:12px;line-height:1.6;color:#586779;">'
        . ($support !== '' ? emailEscape($support) . '<br>' : '') . emailEscape($footer) . '<br>' . emailEscape($preferences) . '</td></tr>'
        . '</table>'
        . '<!--[if mso]></td></tr></table><![endif]-->'
        . '</td></tr></table></body></html>';
}

function emailText(string $greeting, string $heading, array $lines, array $facts, ?array $button, ?string $notice, string $footer, string $preferences, string $support = ''): string
{
    $out = ['DAMMAANAD ELECTRONICS', str_repeat('=', 21), '', $heading, '', $greeting, ''];
    foreach ($lines as $line) {
        $out[] = (string) $line;
        $out[] = '';
    }
    foreach ($facts as [$label, $value]) {
        if ($value !== '') {
            $out[] = $label . ': ' . $value;
        }
    }
    if ($facts !== []) {
        $out[] = '';
    }
    if ($button !== null) {
        $out[] = $button[0] . ':';
        $out[] = $button[1];
        $out[] = '';
    }
    if ($notice !== null) {
        $out[] = $notice;
        $out[] = '';
    }
    $out[] = '--';
    if ($support !== '') {
        $out[] = $support;
    }
    $out[] = $footer;
    $out[] = $preferences;
    return implode("\n", $out) . "\n";
}
