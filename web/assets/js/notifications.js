import { ApiError, apiRequest, errorMessage } from "./api.js";
import { countText, formatDate, formatDateTime, referenceNumber } from "./format.js";
import { hasTranslation, t } from "./i18n.js";
import { appendError, button, createCard, createPage, loadingState, localText, node, pagination, route, setBusy } from "./module-ui.js";
import { buildIcon, createEmptyState, showToast } from "./ui.js";

/*
 * In-app notifications (Phase 5C): header bell, notification centre and
 * notification preferences.
 *
 * The API returns each notice as a type with plain parameters; the text is
 * written here in English and Somali, so a notice reads correctly in the
 * language chosen today, not the one used when it was created. Every list
 * comes from the signed-in account only (GET /notifications); opening a
 * linked record still goes through the normal permission checks.
 */

// Unread-count refresh interval (web/index.php, NOTIFICATION_POLL_SECONDS; 0 = no timer).
const configuredPoll = Number(window.DAMMAANAD_CONFIG?.notificationPollSeconds ?? 60);
const POLL_MILLISECONDS = Number.isFinite(configuredPoll) && configuredPoll > 0 ? Math.max(15, configuredPoll) * 1000 : 0;
const DROPDOWN_LIMIT = 6;
const PAGE_LIMIT = 20;

const categoryIcons = {
    security: "lock",
    account: "user",
    system: "alert",
    warranty: "shield",
    reminder: "clock",
    claim: "clipboard",
    repair: "wrench",
    replacement: "arrows"
};

function text(value) {
    return typeof value === "string" ? value : "";
}

function product(params) {
    return text(params.product) || localText("your product", "alaabtaada");
}

function roleName(role) {
    return role && hasTranslation(`role.${role}`) ? t(`role.${role}`) : localText("no role", "door la'aan");
}

function statusName(status) {
    return status && hasTranslation(`status.${status}`) ? t(`status.${status}`) : text(status);
}

function days(value) {
    const number = Number(value);
    return localText(countText(number, "day", "days"), countText(number, "maalin", "maalmood"));
}

/** Title and body of one notice, in the current language. Unknown types get a neutral text. */
export function describeNotification(notification, role = "") {
    const p = notification.params && typeof notification.params === "object" ? notification.params : {};
    const ref = (kind, id) => referenceNumber(kind, id);
    const reason = text(p.reason) ? localText(` Reason: ${p.reason}`, ` Sababta: ${p.reason}`) : "";
    switch (notification.type) {
        case "warranty.registered":
            return {
                title: localText("Warranty registered", "Dammaanad la diiwaangeliyey"),
                body: localText(`${product(p)} is covered until ${formatDate(p.expiresOn)} (${ref("warranty", p.warrantyId)}).`, `${product(p)} waa daboolan yahay ilaa ${formatDate(p.expiresOn)} (${ref("warranty", p.warrantyId)}).`)
            };
        case "warranty.revoked":
            return {
                title: localText("Warranty revoked", "Dammaanadda waa la buriyey"),
                body: localText(`Warranty ${ref("warranty", p.warrantyId)} for ${product(p)} was revoked. Contact the shop if you have questions.`, `Dammaanadda ${ref("warranty", p.warrantyId)} ee ${product(p)} waa la buriyey. La xiriir dukaanka haddii aad su'aal qabto.`)
            };
        case "warranty.expiry_reminder": {
            const left = Number(p.daysLeft);
            return {
                title: left === 0
                    ? localText("Warranty ends today", "Dammaanaddu maanta ayay dhammaanaysaa")
                    : localText(`Warranty ends in ${days(left)}`, `Dammaanaddu waxay dhammaanaysaa ${days(left)} kadib`),
                body: localText(`${product(p)} (${ref("warranty", p.warrantyId)}) is covered until ${formatDate(p.expiresOn)}. If it has a fault, submit a claim before then.`, `${product(p)} (${ref("warranty", p.warrantyId)}) waa daboolan yahay ilaa ${formatDate(p.expiresOn)}. Haddii ay cillad leedahay, gudbi codsi ka hor.`)
            };
        }
        case "claim.submitted":
            return {
                title: localText("New claim submitted", "Codsi cusub ayaa la gudbiyey"),
                body: localText(`Claim ${ref("claim", p.claimId)} for ${product(p)} is waiting for a decision.`, `Codsiga ${ref("claim", p.claimId)} ee ${product(p)} wuxuu sugayaa go'aan.`)
            };
        case "claim.status_changed": {
            const bodies = {
                submitted: [`Your claim for ${product(p)} has been recorded.`, `Codsigaaga ${product(p)} waa la diiwaangeliyey.`],
                approved: [`Your claim for ${product(p)} was approved. We will arrange a repair or a replacement.`, `Codsigaaga ${product(p)} waa la oggolaaday. Waxaan diyaarin doonnaa dayactir ama beddel.`],
                rejected: [`Your claim for ${product(p)} was not approved.${reason}`, `Codsigaaga ${product(p)} lama oggolaan.${reason}`],
                in_repair: [`Your ${product(p)} is being repaired.`, `${product(p)} waa la dayactirayaa.`],
                resolved: [`Your claim for ${product(p)} is resolved.`, `Codsigaaga ${product(p)} waa la xalliyey.`],
                closed: [`Your claim for ${product(p)} is closed.`, `Codsigaaga ${product(p)} waa la xiray.`]
            };
            const [english, somali] = bodies[p.status] ?? [`Your claim for ${product(p)} was updated.`, `Codsigaaga ${product(p)} waa la cusboonaysiiyey.`];
            return { title: localText(`Claim ${ref("claim", p.claimId)}: ${statusName(p.status)}`, `Codsi ${ref("claim", p.claimId)}: ${statusName(p.status)}`), body: localText(english, somali) };
        }
        case "claim.approved":
            return {
                title: localText("Claim approved: next step needed", "Codsi la oggolaaday: tallaabada xigta"),
                body: localText(`Claim ${ref("claim", p.claimId)} for ${product(p)} was approved. Open a repair or request a replacement.`, `Codsiga ${ref("claim", p.claimId)} ee ${product(p)} waa la oggolaaday. Fur dayactir ama codso beddel.`)
            };
        case "repair.completed":
            return {
                title: localText("Repair completed", "Dayactirka waa la dhammeeyey"),
                body: localText(`The repair of your ${product(p)} (${ref("repair", p.repairId)}) is complete.`, `Dayactirka ${product(p)} (${ref("repair", p.repairId)}) waa la dhammeeyey.`)
            };
        case "repair.cancelled":
            return {
                title: localText("Repair cancelled", "Dayactirka waa la joojiyey"),
                body: localText(`Repair ${ref("repair", p.repairId)} for ${product(p)} was cancelled. Your claim stays open.`, `Dayactirka ${ref("repair", p.repairId)} ee ${product(p)} waa la joojiyey. Codsigaagu wuu furan yahay.`)
            };
        case "replacement.requested":
            return {
                title: localText("Replacement waiting for your decision", "Beddel sugaya go'aankaaga"),
                body: localText(`Replacement ${ref("replacement", p.replacementId)} for ${product(p)} (claim ${ref("claim", p.claimId)}) needs approval.`, `Beddelka ${ref("replacement", p.replacementId)} ee ${product(p)} (codsi ${ref("claim", p.claimId)}) wuxuu u baahan yahay oggolaansho.`)
            };
        case "replacement.decided": {
            const approved = p.decision === "approved";
            const title = approved ? localText("Replacement approved", "Beddelka waa la oggolaaday") : localText("Replacement not approved", "Beddelka lama oggolaan");
            if (approved && p.coverageReview === true) {
                return { title, body: localText(`Replacement ${ref("replacement", p.replacementId)} was approved when the original warranty had no coverage left. A manager must review it before a unit is issued.`, `Beddelka ${ref("replacement", p.replacementId)} waxaa la oggolaaday markii dammaanaddii hore daboolis uga harin. Maareeye ayaa dib u eegaya ka hor inta aan qalab la bixin.`) };
            }
            if (role === "customer") {
                return {
                    title,
                    body: approved
                        ? localText(`Your replacement for ${product(p)} was approved. We will tell you when the new unit has been issued.`, `Beddelkaaga ${product(p)} waa la oggolaaday. Waxaan kuu sheegi doonnaa marka alaabta cusub la bixiyo.`)
                        : localText(`Your replacement request for ${product(p)} was not approved.${reason}`, `Codsigaaga beddelka ${product(p)} lama oggolaan.${reason}`)
                };
            }
            return {
                title,
                body: approved
                    ? localText(`Replacement ${ref("replacement", p.replacementId)} for ${product(p)} was approved. Issue the replacement unit.`, `Beddelka ${ref("replacement", p.replacementId)} ee ${product(p)} waa la oggolaaday. Bixi qalabka beddelka.`)
                    : localText(`Replacement ${ref("replacement", p.replacementId)} for ${product(p)} was not approved.${reason}`, `Beddelka ${ref("replacement", p.replacementId)} ee ${product(p)} lama oggolaan.${reason}`)
            };
        }
        case "replacement.completed":
            return {
                title: localText("Replacement completed", "Beddelka waa la dhammaystiray"),
                body: localText(`Your new ${product(p)} is covered until ${formatDate(p.expiresOn)} (warranty ${ref("warranty", p.warrantyId)}).`, `${product(p)} cusub waa daboolan yahay ilaa ${formatDate(p.expiresOn)} (dammaanad ${ref("warranty", p.warrantyId)}).`)
            };
        case "security.password_changed": {
            const bodies = {
                recovery: ["It was changed with a reset link sent to your email. If this was not you, contact your administrator now.", "Waxaa lagu beddelay xiriiriye loo diray iimaylkaaga. Haddii aanad adigu ahayn, hadda la xiriir maamulahaaga."],
                admin_reset: ["An administrator reset it. You choose a new password when you next sign in.", "Maamule ayaa dib u dejiyey. Waxaad dooran doontaa fure cusub marka xigta ee aad gasho."],
                profile: ["It was changed from your profile. Your other devices were signed out.", "Waxaa laga beddelay bogga xogtaada. Qalabkaaga kale waa laga saaray."]
            };
            const [english, somali] = bodies[p.method] ?? bodies.profile;
            return { title: localText("Your password was changed", "Furahaaga sirta waa la beddelay"), body: localText(english, somali) };
        }
        case "security.role_changed":
            return { title: localText("Your role was changed", "Doorkaaga waa la beddelay"), body: localText(`Your role is now ${roleName(p.role)}. Your menu shows what this role can do.`, `Doorkaagu hadda waa ${roleName(p.role)}. Liiskaagu wuxuu muujinayaa waxa doorkani samayn karo.`) };
        case "security.sign_in_email_changed":
            return { title: localText("Your sign-in email was changed", "Iimaylka gelitaankaaga waa la beddelay"), body: localText("If you did not expect this, contact your administrator now.", "Haddii aanad filayn, hadda la xiriir maamulahaaga.") };
        case "account.user_created":
            return { title: localText("Account created", "Akoon la abuuray"), body: localText(`${text(p.name)} was given an account (${roleName(p.role)}).`, `${text(p.name)} waxaa loo sameeyey akoon (${roleName(p.role)}).`) };
        case "account.role_changed":
            return { title: localText("Role changed", "Door la beddelay"), body: localText(`${text(p.name)} is now ${roleName(p.role)}.`, `${text(p.name)} hadda waa ${roleName(p.role)}.`) };
        case "account.role_revoked":
            return { title: localText("Role removed", "Door la qaaday"), body: localText(`${text(p.name)} no longer has a role and cannot use the system.`, `${text(p.name)} door ma laha mana isticmaali karo nidaamka.`) };
        case "account.deactivated":
            return { title: localText("Account deactivated", "Akoon la joojiyey"), body: localText(`${text(p.name)} can no longer sign in.`, `${text(p.name)} ma geli karo mar dambe.`) };
        case "account.reactivated":
            return { title: localText("Account reactivated", "Akoon dib loo furay"), body: localText(`${text(p.name)} can sign in again.`, `${text(p.name)} mar kale wuu geli karaa.`) };
        case "account.sign_in_email_changed":
            return { title: localText("Sign-in email changed", "Iimaylka gelitaanka waa la beddelay"), body: localText(`The sign-in email of ${text(p.name)} was changed.`, `Iimaylka gelitaanka ${text(p.name)} waa la beddelay.`) };
        case "account.password_recovered":
            return { title: localText("Password reset by email link", "Fure lagu beddelay xiriiriye iimayl"), body: localText(`${text(p.name)} (${roleName(p.role)}) chose a new password with a reset link.`, `${text(p.name)} (${roleName(p.role)}) wuxuu fure cusub ku doortay xiriiriye dib-u-dejin.`) };
        case "account.password_reset":
            return { title: localText("Password reset by an administrator", "Fure uu dib u dejiyey maamule"), body: localText(`The password of ${text(p.name)} was reset.`, `Furaha sirta ${text(p.name)} waa la dib u dejiyey.`) };
        case "system.email_failed":
            return { title: localText("Email not delivered", "Iimayl lama gaarsiin"), body: localText(`An email (${text(p.template)}) could not be delivered after ${countText(p.attempts, "attempt", "attempts")}. Check the mail settings.`, `Iimayl (${text(p.template)}) lama gaarsiin karin ${countText(p.attempts, "isku day", "isku day")} kadib. Hubi dejinta iimaylka.`) };
        case "order.placed":
        case "order.paid":
        case "order.confirmed":
        case "order.preparing":
        case "order.ready_for_pickup":
        case "order.out_for_delivery":
        case "order.delivered":
        case "order.completed":
        case "order.cancelled":
        case "order.expired":
        case "order.refunded": {
            const number = text(p.orderNumber);
            const event = notification.type.slice(6);
            const staffSide = role === "staff" || role === "manager";
            const texts = {
                placed: staffSide
                    ? ["New online order", "Dalab cusub oo online ah", `Order ${number} (${text(p.total)} USD) was placed.`, `Dalabka ${number} (${text(p.total)} USD) waa la sameeyey.`]
                    : ["Order received", "Dalabka waa la helay", `We received order ${number}. Total ${text(p.total)} USD (demo).`, `Waxaan helnay dalabka ${number}. Wadarta ${text(p.total)} USD (tijaabo).`],
                paid: staffSide
                    ? ["Order paid (simulated)", "Dalab la bixiyey (tijaabo)", `Order ${number} was paid with a simulated payment.`, `Dalabka ${number} waxaa lagu bixiyey lacag-bixin tijaabo ah.`]
                    : ["Payment received (simulated)", "Lacagta waa la helay (tijaabo)", `Thank you. Order ${number} is paid. No real money was taken.`, `Mahadsanid. Dalabka ${number} waa la bixiyey. Lacag dhab ah lagama qaadin.`],
                confirmed: ["Order confirmed", "Dalabka waa la xaqiijiyey", `Order ${number} is confirmed.`, `Dalabka ${number} waa la xaqiijiyey.`],
                preparing: ["Order being prepared", "Dalabka waa la diyaarinayaa", `We are preparing order ${number}.`, `Waxaan diyaarinaynaa dalabka ${number}.`],
                ready_for_pickup: ["Ready for pickup", "Diyaar u ah in laga qaado", `Order ${number} is ready. Bring your order number to the store.`, `Dalabka ${number} waa diyaar. Lambarka dalabka la imow dukaanka.`],
                out_for_delivery: ["Out for delivery", "Waa la soo gaarsiinayaa", `Order ${number} is on its way to you.`, `Dalabka ${number} waa kuu soo socdaa.`],
                delivered: ["Order delivered", "Dalabka waa la gaarsiiyey", `Order ${number} was delivered. Your warranty has started.`, `Dalabka ${number} waa la gaarsiiyey. Dammaanaddaadu way bilaabatay.`],
                completed: ["Order completed", "Dalabka waa la dhammaystiray", `Order ${number} is complete. Your warranty has started.`, `Dalabka ${number} waa dhammaystiran yahay. Dammaanaddaadu way bilaabatay.`],
                cancelled: ["Order cancelled", "Dalabka waa la joojiyey", `Order ${number} was cancelled.`, `Dalabka ${number} waa la joojiyey.`],
                expired: ["Reservation expired", "Kaydintii way dhacday", `Order ${number} was not paid in time and was cancelled. The items were released.`, `Dalabka ${number} waqtigiisa lama bixin waana la joojiyey. Alaabta waa la sii daayay.`],
                refunded: ["Refund issued (simulated)", "Lacag-celin la sameeyey (tijaabo)", `A simulated refund of ${text(p.amount)} USD was recorded for order ${number}.`, `Lacag-celin tijaabo ah oo ${text(p.amount)} USD ah ayaa loo diiwaangeliyey dalabka ${number}.`]
            };
            const [titleEn, titleSo, bodyEn, bodySo] = texts[event];
            return { title: localText(titleEn, titleSo), body: localText(bodyEn, bodySo) };
        }
        case "order.discount_approval":
            return {
                title: localText("Discount waiting for approval", "Qiimo-dhimis sugaysa oggolaansho"),
                body: localText(`Store sale ${text(p.orderNumber)} has a discount of ${text(p.discount)} USD above the staff limit.`, `Iibka dukaanka ${text(p.orderNumber)} wuxuu leeyahay qiimo-dhimis ${text(p.discount)} USD ah oo ka badan xadka shaqaalaha.`)
            };
        case "return.requested":
            return {
                title: localText("Return requested", "Celin la codsaday"),
                body: localText(`A return was requested for order ${text(p.orderNumber)}. It needs a manager's decision.`, `Celin ayaa loo codsaday dalabka ${text(p.orderNumber)}. Waxay u baahan tahay go'aan maareeye.`)
            };
        case "return.approved":
        case "return.rejected":
        case "return.received":
        case "return.inspected":
        case "return.refunded":
        case "return.exchanged":
        case "return.closed": {
            const texts = {
                approved: ["Return approved", "Celinta waa la oggolaaday", "Bring the device and its accessories to the store.", "Qalabka iyo agabkiisa keen dukaanka."],
                rejected: ["Return not approved", "Celinta lama oggolaan", `Your return request was not approved.${reason}`, `Codsigaaga celinta lama oggolaan.${reason}`],
                received: ["Device received", "Qalabka waa la helay", "The store received the returned device. Its warranty has ended.", "Dukaanku wuxuu helay qalabka la celiyey. Dammaanaddiisu way dhammaatay."],
                inspected: ["Device inspected", "Qalabka waa la baaray", "The returned device was inspected. The store will tell you the result.", "Qalabka la celiyey waa la baaray. Dukaanka ayaa kuu sheegi doona natiijada."],
                refunded: ["Refund issued (simulated)", "Lacag-celin la sameeyey (tijaabo)", "A simulated refund was recorded for your return. No real money moved.", "Lacag-celin tijaabo ah ayaa loo diiwaangeliyey celintaada. Lacag dhab ah ma dhaqaaqin."],
                exchanged: ["Device exchanged", "Qalabka waa la beddelay", "You received a replacement unit with a new warranty.", "Waxaad heshay qalab kale oo leh dammaanad cusub."],
                closed: ["Return closed", "Celinta waa la xiray", "Your return request is closed.", "Codsigaaga celinta waa la xiray."]
            };
            const [titleEn, titleSo, bodyEn, bodySo] = texts[notification.type.slice(7)];
            return { title: localText(titleEn, titleSo), body: localText(bodyEn, bodySo) };
        }
        case "account_link.review_requested":
            return {
                title: localText("Purchase link needs review", "Isku-xidhka iibka wuxuu u baahan yahay dib-u-eegis"),
                body: localText("A customer used a valid linking code, but the contact details did not match. Check their identity before deciding.", "Macmiil ayaa isticmaalay koodh isku-xidh ah oo sax ah, laakiin xogta xiriirka ma waafaqsanayn. Hubi aqoonsigiisa ka hor go'aanka.")
            };
        case "account_link.approved":
            return {
                title: localText("Purchase linked", "Iibka waa lagu xidhay"),
                body: localText("Your store purchase is now in your account, with its warranty.", "Iibkaagii dukaanka hadda wuxuu ku jiraa akoonkaaga, oo ay la socoto dammaanaddiisa.")
            };
        case "account_link.rejected":
            return {
                title: localText("Purchase not linked", "Iibka laguma xidhin"),
                body: localText("The store could not confirm that this purchase is yours. Visit the store with your receipt and identification.", "Dukaanku ma xaqiijin karin in iibkani adiga kuu yahay. Booqo dukaanka adigoo wata rasiidka iyo aqoonsiga.")
            };
        default:
            return { title: localText("Notification", "Ogeysiis"), body: localText("Open the related record for details.", "Fur diiwaanka la xiriira si aad u aragto faahfaahinta.") };
    }
}

/** Where a notice leads for this role ("" when it has no record to open). */
export function notificationLink(notification, role) {
    const id = Number(notification.entityId);
    if (!Number.isInteger(id) || id < 1) return "";
    switch (notification.entityType) {
        case "warranty": return role === "customer" ? route("my-warranties", id) : route("warranty-lookup", id);
        case "claim": return role === "customer" ? route("claim-tracking", id) : route("claims", id);
        case "repair": return route("repairs", id);
        case "replacement": return route("replacements", id);
        // Phase 6E-6H: commerce records. Customers open their own order page.
        case "order": return role === "customer" ? route("my-orders", id) : route("orders", id);
        case "return_request": return route("returns", id);
        case "account_link_review": return role === "customer" ? route("my-devices") : route("link-reviews");
        case "user":
            if (notification.category === "security") return route("profile");
            return role === "administrator" ? route("users-and-roles", id) : "";
        default: return "";
    }
}

/** "Just now", "5 min ago", "3 h ago", "Yesterday", then the date. */
export function relativeTime(value, now = new Date()) {
    const created = typeof value === "string" ? new Date(`${value.replace(" ", "T")}Z`) : null;
    if (!created || Number.isNaN(created.getTime())) return "";
    const seconds = Math.max(0, Math.round((now.getTime() - created.getTime()) / 1000));
    if (seconds < 60) return localText("Just now", "Hadda");
    const minutes = Math.floor(seconds / 60);
    if (minutes < 60) return localText(`${minutes} min ago`, `${minutes} daqiiqo kahor`);
    const hours = Math.floor(minutes / 60);
    if (hours < 24) return localText(`${hours} h ago`, `${hours} saacadood kahor`);
    const daysAgo = Math.floor(hours / 24);
    if (daysAgo === 1) return localText("Yesterday", "Shalay");
    if (daysAgo < 7) return localText(`${daysAgo} days ago`, `${daysAgo} maalmood kahor`);
    // Phase 5D: the local calendar date (the stored time is UTC).
    return formatDate(created);
}

function createdDate(value) {
    const created = typeof value === "string" ? new Date(`${value.replace(" ", "T")}Z`) : null;
    return created && !Number.isNaN(created.getTime()) ? created : null;
}

/** Centre timestamps (Phase 5D): "5 min ago · 14:05"; older than a week: "12 Dec 2026, 14:05". */
export function centreTime(value, now = new Date()) {
    const created = createdDate(value);
    if (!created) return "";
    const clock = `${String(created.getHours()).padStart(2, "0")}:${String(created.getMinutes()).padStart(2, "0")}`;
    return now.getTime() - created.getTime() < 7 * 86400000 ? `${relativeTime(value, now)} · ${clock}` : formatDateTime(value);
}

/** Day group of a notice in the centre (Phase 5D): today, yesterday, this week, older. */
export function noticeGroup(value, now = new Date()) {
    const created = createdDate(value);
    if (!created) return "older";
    const startOfDay = (date) => new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime();
    const daysAgo = Math.round((startOfDay(now) - startOfDay(created)) / 86400000);
    if (daysAgo <= 0) return "today";
    if (daysAgo === 1) return "yesterday";
    if (daysAgo < 7) return "week";
    return "older";
}

function groupTitle(group) {
    return {
        today: localText("Today", "Maanta"),
        yesterday: localText("Yesterday", "Shalay"),
        week: localText("Earlier this week", "Toddobaadkan hore"),
        older: localText("Older", "Kuwii hore")
    }[group];
}

function unreadLabel(count) {
    if (count === 0) return localText("Notifications, none unread", "Ogeysiisyada, mid aan la akhrin ma jiro");
    return localText(`Notifications, ${count} unread`, `Ogeysiisyada, ${count} aan la akhrin`);
}

async function markRead(id) {
    return apiRequest(`/notifications/${encodeURIComponent(id)}/read`, { method: "POST", body: {} });
}

/** One notice as a list row (dropdown and centre). */
function notificationRow(notification, role, { compact = false, onRead = () => {} } = {}) {
    const { title, body } = describeNotification(notification, role);
    const href = notificationLink(notification, role);
    const row = node("li", `notification-item${notification.read ? "" : " is-unread"} category-${notification.category}`);
    row.dataset.notificationId = String(notification.id);
    const icon = node("span", "notification-icon");
    icon.setAttribute("aria-hidden", "true");
    icon.append(buildIcon(categoryIcons[notification.category] ?? "info"));
    const copy = node("span", "notification-copy");
    const heading = node("span", "notification-title", title);
    const message = node("span", "notification-body", body);
    const time = node("time", "notification-time", compact ? relativeTime(notification.createdAt) : centreTime(notification.createdAt));
    time.dateTime = `${String(notification.createdAt).replace(" ", "T")}Z`;
    time.title = formatDateTime(notification.createdAt);
    copy.append(heading, message, time);
    const state = node("span", "sr-only", notification.read ? localText("Read.", "La akhriyey.") : localText("Unread.", "Lama akhrin."));
    const dot = node("span", "notification-dot");
    dot.setAttribute("aria-hidden", "true");
    const target = href ? node("a", "notification-link") : node("div", "notification-link is-static");
    let mark = null;
    const markRowRead = () => {
        notification.read = true;
        row.classList.remove("is-unread");
        state.textContent = localText("Read.", "La akhriyey.");
        if (mark) {
            const hadFocus = document.activeElement === mark;
            mark.remove();
            mark = null;
            if (hadFocus) (href ? target : row.closest("ul"))?.focus?.();
        }
    };
    if (href) {
        target.href = href;
        target.addEventListener("click", async (event) => {
            if (notification.read || event.ctrlKey || event.metaKey || event.shiftKey || event.button !== 0) return;
            event.preventDefault();
            try {
                await markRead(notification.id);
                markRowRead();
                onRead(notification.id);
            } catch {
                // Opening the record matters more than the read mark.
            }
            window.location.assign(href);
        });
    }
    target.append(icon, copy, state, dot);
    row.append(target);
    if (!compact && !notification.read) {
        mark = button(localText("Mark as read", "U calaamadee la akhriyey"), "button button-ghost button-small notification-mark");
        mark.setAttribute("aria-label", localText(`Mark as read: ${title}`, `U calaamadee la akhriyey: ${title}`));
        mark.addEventListener("click", async () => {
            const control = mark;
            setBusy(control, true);
            try {
                await markRead(notification.id);
                markRowRead();
                onRead(notification.id);
            } catch (error) {
                showToast(errorMessage(error, t), "error");
                setBusy(control, false);
            }
        });
        row.append(mark);
    }
    return row;
}

// ---------------------------------------------------------------------------
// Header bell

let bellState = null;

export function stopNotificationBell() {
    if (!bellState) return;
    window.clearInterval(bellState.timer);
    document.removeEventListener("visibilitychange", bellState.onVisibility);
    bellState = null;
}

export function initializeNotificationBell(user) {
    const menu = document.getElementById("notificationMenu");
    const trigger = document.getElementById("notificationButton");
    const panel = document.getElementById("notificationPanel");
    const badge = document.getElementById("notificationBadge");
    if (!menu || !trigger || !panel || !badge || !user?.role || user.passwordChangeRequired) return;
    stopNotificationBell();
    menu.hidden = false;
    let unread = 0;
    let loading = false;

    const setUnread = (count) => {
        unread = Math.max(0, Number(count) || 0);
        badge.hidden = unread === 0;
        badge.textContent = unread > 9 ? "9+" : String(unread);
        trigger.setAttribute("aria-label", unreadLabel(unread));
        trigger.title = localText("Notifications", "Ogeysiisyada");
        trigger.classList.toggle("has-unread", unread > 0);
    };

    const refreshCount = async () => {
        try {
            const response = await apiRequest("/notifications/unread-count");
            setUnread(response.data?.unread);
        } catch (error) {
            // A failed poll leaves the last known count; a 401 is handled globally.
            if (error instanceof ApiError && error.code === "MIGRATION_REQUIRED") {
                stopNotificationBell();
                menu.hidden = true;
            }
        }
    };

    // Arrow keys move between the notices and "View all"; Tab also reaches "Mark all read".
    const items = () => [...panel.querySelectorAll(".notification-link[href], .notification-panel-footer a")];

    const renderPanel = async () => {
        if (loading) return;
        loading = true;
        const header = node("div", "notification-panel-header");
        const title = node("h2", "notification-panel-title", localText("Notifications", "Ogeysiisyada"));
        title.id = "notificationPanelTitle";
        const actions = node("div", "notification-panel-actions");
        const markAll = button(localText("Mark all read", "Dhammaan u calaamadee kuwo la akhriyey"), "button button-ghost button-small");
        markAll.id = "notificationMarkAll";
        actions.append(markAll);
        header.append(title, actions);
        const list = node("ul", "notification-list");
        list.setAttribute("aria-labelledby", "notificationPanelTitle");
        const body = node("div", "notification-panel-body");
        body.append(node("p", "notification-loading muted", localText("Loading…", "Waa la rarayaa…")));
        const footer = node("div", "notification-panel-footer");
        const viewAll = node("a", "text-link", localText("View all notifications", "Arag dhammaan ogeysiisyada"));
        viewAll.href = route("notifications");
        footer.append(viewAll);
        panel.replaceChildren(header, body, footer);
        try {
            const response = await apiRequest(`/notifications?limit=${DROPDOWN_LIMIT}`);
            const notices = Array.isArray(response.data) ? response.data : [];
            setUnread(response.meta?.unread ?? unread);
            markAll.disabled = unread === 0;
            if (!notices.length) {
                body.replaceChildren(createEmptyState(localText("You are all caught up", "Wax cusub ma jiraan"), localText("New notices about your work appear here.", "Ogeysiisyada cusub ee shaqadaada halkan ayay ka muuqdaan."), { icon: "bell" }));
            } else {
                list.replaceChildren(...notices.map((notice) => notificationRow(notice, user.role, {
                    compact: true,
                    onRead: () => setUnread(unread - 1)
                })));
                body.replaceChildren(list);
            }
        } catch (error) {
            const retry = () => { loading = false; void renderPanel(); };
            body.replaceChildren(createEmptyState(localText("Notifications are unavailable", "Ogeysiisyada lama heli karo"), errorMessage(error, t), { error: true, onRetry: retry }));
            markAll.disabled = true;
        } finally {
            loading = false;
        }
        markAll.addEventListener("click", async () => {
            setBusy(markAll, true);
            try {
                await apiRequest("/notifications/read-all", { method: "POST", body: {} });
                setUnread(0);
                panel.querySelectorAll(".notification-item.is-unread").forEach((row) => row.classList.remove("is-unread"));
                panel.querySelectorAll(".notification-item .sr-only").forEach((label) => { label.textContent = localText("Read.", "La akhriyey."); });
                setBusy(markAll, false);
                markAll.disabled = true;
                trigger.focus();
            } catch (error) {
                showToast(errorMessage(error, t), "error");
                setBusy(markAll, false);
            }
        });
    };

    const close = (restoreFocus = false) => {
        if (panel.hidden) return;
        panel.hidden = true;
        trigger.setAttribute("aria-expanded", "false");
        if (restoreFocus) trigger.focus();
    };
    const open = async (focusFirst = false) => {
        document.getElementById("accountDropdown")?.setAttribute("hidden", "");
        document.getElementById("accountMenuButton")?.setAttribute("aria-expanded", "false");
        panel.hidden = false;
        trigger.setAttribute("aria-expanded", "true");
        await renderPanel();
        if (focusFirst) items()[0]?.focus();
    };
    trigger.onclick = () => (panel.hidden ? void open(false) : close());
    trigger.onkeydown = (event) => {
        if (event.key === "ArrowDown") {
            event.preventDefault();
            void open(true);
        }
    };
    panel.onkeydown = (event) => {
        const list = items();
        const index = list.indexOf(document.activeElement);
        if (event.key === "ArrowDown") {
            event.preventDefault();
            list[(index + 1) % list.length]?.focus();
        } else if (event.key === "ArrowUp") {
            event.preventDefault();
            list[(index - 1 + list.length) % list.length]?.focus();
        } else if (event.key === "Home") {
            event.preventDefault();
            list[0]?.focus();
        } else if (event.key === "End") {
            event.preventDefault();
            list[list.length - 1]?.focus();
        } else if (event.key === "Escape") {
            event.preventDefault();
            close(true);
        }
    };
    if (!menu.dataset.bound) {
        menu.dataset.bound = "true";
        document.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && !panel.hidden) close(true);
        });
        document.addEventListener("click", (event) => {
            if (event.target instanceof Node && !menu.contains(event.target)) close();
        });
        document.getElementById("accountMenuButton")?.addEventListener("click", () => close());
    }

    const onVisibility = () => {
        if (document.visibilityState === "visible") void refreshCount();
    };
    document.addEventListener("visibilitychange", onVisibility);
    const timer = POLL_MILLISECONDS > 0 ? window.setInterval(() => {
        if (document.visibilityState === "visible") void refreshCount();
    }, POLL_MILLISECONDS) : 0;
    bellState = { timer, onVisibility, refresh: refreshCount, setUnread };
    setUnread(0);
    void refreshCount();
}

/** Lets the centre page keep the bell badge in step after marking notices read. */
function updateBell(count) {
    if (bellState) bellState.setUnread(count);
}

// ---------------------------------------------------------------------------
// Notification centre (?page=module&module=notifications)

export async function renderNotificationCentre(root, user) {
    const content = createPage(root, localText("Notifications", "Ogeysiisyada"), localText(
        "Updates about your warranties, claims, repairs and account. Open a notice to go to its record.",
        "Wararka ku saabsan dammaanadahaaga, codsiyada, dayactirka iyo akoonkaaga. Fur ogeysiis si aad u gaarto diiwaankiisa."
    ));
    const state = { filter: new URLSearchParams(window.location.search).get("filter") === "unread" ? "unread" : "all", page: 1 };
    const card = createCard("");
    card.classList.add("notification-centre");
    const toolbar = node("div", "notification-toolbar");
    const filters = node("div", "filter-chips");
    filters.setAttribute("role", "group");
    filters.setAttribute("aria-label", localText("Show", "Muuji"));
    const chips = {
        all: button(localText("All", "Dhammaan"), "filter-chip-button"),
        unread: button(localText("Unread", "Aan la akhrin"), "filter-chip-button")
    };
    filters.append(chips.all, chips.unread);
    const markAll = button(localText("Mark all read", "Dhammaan u calaamadee kuwo la akhriyey"), "button button-secondary");
    markAll.id = "notificationCentreMarkAll";
    toolbar.append(filters, markAll);
    const summary = node("p", "muted notification-summary");
    summary.setAttribute("aria-live", "polite");
    const listArea = node("div", "notification-centre-list");
    const pager = node("div", "notification-pager");
    card.append(toolbar, summary, listArea, pager);
    content.append(card);

    const showSummary = (unread) => {
        updateBell(unread);
        markAll.disabled = unread === 0;
        summary.textContent = unread === 0
            ? localText("Everything is read.", "Dhammaan waa la akhriyey.")
            : localText(`${countText(unread, "unread notice", "unread notices")}.`, `${countText(unread, "ogeysiis aan la akhrin", "ogeysiis aan la akhrin")}.`);
    };
    const refreshSummary = async () => {
        try {
            const response = await apiRequest("/notifications/unread-count");
            showSummary(Number(response.data?.unread) || 0);
        } catch {
            // The list is still correct; the count updates on the next load.
        }
    };
    const load = async () => {
        for (const [key, chip] of Object.entries(chips)) chip.setAttribute("aria-pressed", String(key === state.filter));
        listArea.replaceChildren(loadingState(localText("Loading notifications…", "Ogeysiisyada waa la rarayaa…")));
        listArea.setAttribute("aria-busy", "true");
        pager.replaceChildren();
        try {
            const response = await apiRequest(`/notifications?filter=${state.filter}&page=${state.page}&limit=${PAGE_LIMIT}`);
            const notices = Array.isArray(response.data) ? response.data : [];
            showSummary(Number(response.meta?.unread) || 0);
            if (!notices.length) {
                if (state.page > 1) {
                    state.page -= 1;
                    await load();
                    return;
                }
                listArea.replaceChildren(createEmptyState(
                    state.filter === "unread" ? localText("No unread notifications", "Ogeysiis aan la akhrin ma jiro") : localText("No notifications yet", "Weli ogeysiis ma jiro"),
                    state.filter === "unread" ? localText("You have read everything.", "Wax walba waad akhriday.") : localText("Notices about your work will appear here.", "Ogeysiisyada shaqadaada halkan ayay ka muuqan doonaan."),
                    { icon: "bell" }
                ));
            } else {
                // Phase 5D: grouped by day (newest first, as the server sends them).
                const sections = [];
                let currentGroup = "";
                let list = null;
                for (const notice of notices) {
                    const group = noticeGroup(notice.createdAt);
                    if (group !== currentGroup) {
                        currentGroup = group;
                        const section = node("section", "notification-group");
                        const title = node("h3", "notification-group-title", groupTitle(group));
                        title.id = `notificationGroup-${group}-${state.page}`;
                        list = node("ul", "notification-list notification-list-full");
                        list.setAttribute("aria-labelledby", title.id);
                        section.append(title, list);
                        sections.push(section);
                    }
                    list.append(notificationRow(notice, user.role, { onRead: () => void refreshSummary() }));
                }
                listArea.replaceChildren(...sections);
            }
            if (response.meta && Number(response.meta.total) > PAGE_LIMIT) {
                pager.replaceChildren(pagination(response.meta, (page) => {
                    state.page = page;
                    void load().then(() => card.scrollIntoView({ block: "start" }));
                }));
            }
        } catch (error) {
            listArea.replaceChildren(createEmptyState(localText("Notifications are unavailable", "Ogeysiisyada lama heli karo"), errorMessage(error, t), { error: true, onRetry: () => void load() }));
            markAll.disabled = true;
        } finally {
            listArea.removeAttribute("aria-busy");
        }
    };
    for (const [key, chip] of Object.entries(chips)) {
        chip.addEventListener("click", () => {
            if (state.filter === key) return;
            state.filter = key;
            state.page = 1;
            const url = new URL(window.location.href);
            if (key === "unread") url.searchParams.set("filter", "unread");
            else url.searchParams.delete("filter");
            window.history.replaceState(null, "", url);
            void load();
        });
    }
    markAll.addEventListener("click", async () => {
        setBusy(markAll, true);
        try {
            await apiRequest("/notifications/read-all", { method: "POST", body: {} });
            showToast(localText("All notifications marked as read.", "Dhammaan ogeysiisyada waxaa loo calaamadeeyey la akhriyey."));
            setBusy(markAll, false);
            await load();
        } catch (error) {
            showToast(errorMessage(error, t), "error");
            setBusy(markAll, false);
        }
    });
    await load();
}

// ---------------------------------------------------------------------------
// Preferences (Settings)

function categoryLabel(category, role) {
    const staffSide = role === "staff" || role === "manager";
    const labels = {
        warranty: [["Warranty registration and changes", "Diiwaangelinta iyo isbeddelka dammaanadda"], ["When a warranty is registered for you or revoked.", "Marka dammaanad laguu diiwaangeliyo ama la buriyo."]],
        reminder: [["Warranty expiry reminders", "Xusuusinta dhammaadka dammaanadda"], ["30, 7 and 1 day before a warranty ends, and on its last day.", "30, 7 iyo 1 maalin ka hor inta dammaanaddu dhammaan, iyo maalinteeda ugu dambaysa."]],
        claim: staffSide
            ? [["Claims", "Codsiyada"], [role === "manager" ? "New claims waiting for a decision." : "New claims, and approved claims that need a repair or replacement.", role === "manager" ? "Codsiyada cusub ee sugaya go'aan." : "Codsiyada cusub, iyo kuwa la oggolaaday ee u baahan dayactir ama beddel."]]
            : [["Claim status updates", "Wararka xaaladda codsiga"], ["When your claim is approved, rejected, repaired or resolved.", "Marka codsigaaga la oggolaado, la diido, la dayactiro ama la xalliyo."]],
        repair: [["Repair updates", "Wararka dayactirka"], ["When a repair of your product is completed or cancelled.", "Marka dayactirka alaabtaada la dhammeeyo ama la joojiyo."]],
        replacement: staffSide
            ? [["Replacements", "Beddelka"], [role === "manager" ? "Replacement requests waiting for your approval." : "Replacement decisions, including approvals that need review.", role === "manager" ? "Codsiyada beddelka ee sugaya oggolaanshahaaga." : "Go'aannada beddelka, oo ay ku jiraan kuwa u baahan dib-u-eegis."]]
            : [["Replacement decisions", "Go'aannada beddelka"], ["When a replacement is approved, rejected or issued.", "Marka beddel la oggolaado, la diido ama la bixiyo."]],
        account: [["Account changes", "Isbeddelka akoonnada"], ["New accounts, role changes, deactivations and password resets.", "Akoonno cusub, beddelka doorarka, joojinta iyo dib-u-dejinta furaha sirta."]],
        system: [["System alerts", "Digniinaha nidaamka"], ["For example an email that could not be delivered.", "Tusaale, iimayl aan la gaarsiin karin."]]
    };
    const [[english, somali], [hintEnglish, hintSomali]] = labels[category] ?? [[category, category], ["", ""]];
    return { label: localText(english, somali), hint: localText(hintEnglish, hintSomali) };
}

function toggle(name, checked, labelText, disabled = false) {
    const wrapper = node("label", `switch${disabled ? " is-disabled" : ""}`);
    const input = document.createElement("input");
    input.type = "checkbox";
    input.name = name;
    input.checked = checked;
    input.disabled = disabled;
    input.setAttribute("role", "switch");
    const track = node("span", "switch-track");
    track.setAttribute("aria-hidden", "true");
    wrapper.append(input, track, node("span", "sr-only", labelText));
    return { wrapper, input };
}

export function notificationPreferencesCard(user) {
    const card = createCard(localText("Notifications", "Ogeysiisyada"), user.role === "customer"
        ? localText("Choose what you hear about, in the app and by email. Emails go to your sign-in address.", "Dooro waxa lagaa ogeysiinayo, barnaamijka iyo iimaylka. Iimaylada waxay tagaan cinwaanka aad ku gasho.")
        : localText("Choose which notices appear under the bell. Staff notices are shown in the app only.", "Dooro ogeysiisyada ka muuqda gambaleelka. Ogeysiisyada shaqaalaha waxay ka muuqdaan barnaamijka oo keliya."));
    card.id = "notificationPreferences";
    const body = node("div", "notification-preferences");
    body.append(node("p", "module-loading", localText("Loading…", "Waa la rarayaa…")));
    card.append(body);
    void (async () => {
        let data;
        try {
            const response = await apiRequest("/me/notification-preferences");
            data = response.data;
        } catch (error) {
            body.replaceChildren();
            appendError(body, error);
            return;
        }
        const form = node("form", "module-form notification-preferences-form");
        form.id = "notificationPreferencesForm";
        const table = node("div", "preference-table");
        table.setAttribute("role", "table");
        table.setAttribute("aria-label", localText("Notification preferences", "Doorashada ogeysiisyada"));
        const head = node("div", "preference-row preference-head");
        head.setAttribute("role", "row");
        const headCells = [localText("Notice", "Ogeysiis"), localText("In the app", "Barnaamijka"), localText("Email", "Iimayl")];
        head.append(...headCells.map((label) => {
            const cell = node("span", "", label);
            cell.setAttribute("role", "columnheader");
            return cell;
        }));
        table.append(head);
        const controls = [];
        for (const entry of data.categories ?? []) {
            const { label, hint } = categoryLabel(entry.category, user.role);
            const row = node("div", "preference-row");
            row.setAttribute("role", "row");
            const name = node("span", "preference-name");
            name.setAttribute("role", "rowheader");
            name.append(node("strong", "", label), node("small", "muted", hint));
            const inApp = toggle(`${entry.category}-inApp`, entry.inApp === true, localText(`${label} in the app`, `${label} barnaamijka`));
            const emailOffered = entry.email !== null && entry.email !== undefined;
            const email = toggle(`${entry.category}-email`, entry.email === true, localText(`${label} by email`, `${label} iimayl ahaan`), !emailOffered);
            const inAppCell = node("span", "preference-cell");
            inAppCell.setAttribute("role", "cell");
            inAppCell.append(inApp.wrapper);
            const emailCell = node("span", "preference-cell");
            emailCell.setAttribute("role", "cell");
            if (emailOffered) emailCell.append(email.wrapper);
            else emailCell.append(node("span", "muted preference-na", localText("Not sent", "Lama diro")));
            row.append(name, inAppCell, emailCell);
            table.append(row);
            controls.push({ category: entry.category, inApp: inApp.input, email: emailOffered ? email.input : null });
        }
        const security = node("div", "preference-row is-locked");
        security.setAttribute("role", "row");
        const securityName = node("span", "preference-name");
        securityName.setAttribute("role", "rowheader");
        const securityLabel = node("strong", "");
        securityLabel.append(buildIcon("lock"), document.createTextNode(localText("Security alerts", "Digniinaha ammaanka")));
        securityName.append(securityLabel, node("small", "muted", localText("Password, role and sign-in email changes. Always on, so you notice changes you did not make.", "Beddelka furaha sirta, doorka iyo iimaylka gelitaanka. Had iyo jeer waa shidan yihiin si aad u ogaato isbeddel aanad adigu samayn.")));
        const lockedApp = toggle("security-inApp", true, localText("Security alerts in the app (always on)", "Digniinaha ammaanka barnaamijka (had iyo jeer)"), true);
        const lockedMail = toggle("security-email", true, localText("Security alerts by email (always on)", "Digniinaha ammaanka iimayl ahaan (had iyo jeer)"), true);
        const securityApp = node("span", "preference-cell");
        securityApp.setAttribute("role", "cell");
        securityApp.append(lockedApp.wrapper);
        const securityMail = node("span", "preference-cell");
        securityMail.setAttribute("role", "cell");
        securityMail.append(lockedMail.wrapper);
        security.append(securityName, securityApp, securityMail);
        table.append(security);

        const languageField = node("div", "form-field preference-language");
        const languageLabel = node("label", "", localText("Email language", "Luqadda iimaylka"));
        languageLabel.htmlFor = "notificationLanguage";
        const language = document.createElement("select");
        language.id = "notificationLanguage";
        language.name = "notificationLanguage";
        for (const [value, label] of [["en", "English"], ["so", "Soomaali"]]) {
            const option = document.createElement("option");
            option.value = value;
            option.textContent = label;
            option.selected = data.language === value;
            language.append(option);
        }
        languageField.append(languageLabel, language);
        const error = node("div", "form-error-slot");
        const save = button(localText("Save notification settings", "Kaydi dejinta ogeysiisyada"), "button button-primary", "submit");
        save.id = "notificationPreferencesSave";
        form.append(table, languageField, error, save);
        form.addEventListener("submit", async (event) => {
            event.preventDefault();
            error.replaceChildren();
            setBusy(save, true, localText("Saving…", "Waa la kaydinayaa…"));
            try {
                await apiRequest("/me/notification-preferences", {
                    method: "PUT",
                    body: {
                        language: language.value === "so" ? "so" : "en",
                        preferences: controls.map((control) => ({
                            category: control.category,
                            inApp: control.inApp.checked,
                            ...(control.email ? { email: control.email.checked } : {})
                        }))
                    }
                });
                showToast(localText("Notification settings saved.", "Dejinta ogeysiisyada waa la kaydiyey."));
            } catch (requestError) {
                appendError(error, requestError);
            } finally {
                setBusy(save, false);
            }
        });
        body.replaceChildren(form);
    })();
    return card;
}

/** For unit tests: the expiry-day wording and links without a DOM. */
export const notificationTesting = { days };
