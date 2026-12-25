import { apiRequest, errorMessage } from "./api.js";
import { countText, formatDate, formatDateTime, formatImei, formatNumber, productName, referenceNumber } from "./format.js";
import { t } from "./i18n.js";
import {
    appendError,
    appendInlineError,
    button,
    createCard,
    createField,
    createPage,
    detailGrid,
    fetchData,
    formGrid,
    link,
    localText,
    node,
    pagination,
    preserveFilterState,
    queryString,
    route,
    setBusy,
    statusBadge,
    table,
    loadingState
} from "./module-ui.js";
import { customerPicker, itemDescription, itemPicker, recordPicker } from "./pickers.js";
import { productImage } from "./product-media.js";
import { createQrPanel } from "./qr-code.js";
import { buildIcon, confirmDialog, showToast } from "./ui.js";

/*
 * Claims, repairs and replacements (docs/ROLE_PERMISSIONS.md):
 *  - customers submit and follow claims on their own warranties;
 *  - staff submit claims, decide them, open and update repairs, request
 *    replacements and complete approved ones;
 *  - managers decide claims, manage repairs and approve or reject replacements;
 *  - administrators have read-only access.
 * Every screen explains why an action is not available instead of hiding it
 * silently. The server enforces all of these rules.
 */

const pageSize = 25;
const claimStatuses = ["submitted", "approved", "rejected", "in_repair", "resolved", "closed"];
const openClaimStatuses = ["submitted", "approved", "in_repair"];
const repairStatuses = ["requested", "in_progress", "completed", "cancelled"];
const replacementStatuses = ["pending", "approved", "rejected", "finalized"];
const serviceRoles = ["staff", "manager"];

const repairTransitions = {
    requested: ["in_progress", "completed", "cancelled"],
    in_progress: ["completed", "cancelled"],
    completed: [],
    cancelled: []
};

function statusOptions(values) {
    return values.map((value) => ({ value, label: t(`status.${value}`) }));
}

function warrantyLink(user, warrantyId) {
    if (!warrantyId) return null;
    return link(route(user.role === "customer" ? "my-warranties" : "warranty-lookup", warrantyId), referenceNumber("warranty", warrantyId));
}

function claimRoute(user, claimId = "") {
    return route(user.role === "customer" ? "claim-tracking" : "claims", claimId);
}

function claimLink(user, claimId) {
    return link(claimRoute(user, claimId), referenceNumber("claim", claimId));
}

function customerLink(user, record) {
    if (!record.customerName) return null;
    return user.role === "customer" ? record.customerName : link(route("customers", record.customerId), record.customerName);
}

function truncate(text, length = 90) {
    const value = String(text ?? "").trim();
    return value.length > length ? `${value.slice(0, length - 1)}…` : value;
}

function unitParts(serialNumber, imei) {
    return [imei ? `IMEI ${formatImei(imei)}` : "", serialNumber ? `S/N ${serialNumber}` : ""].filter(Boolean);
}

function unitText(serialNumber, imei) {
    return unitParts(serialNumber, imei).join(" · ") || "—";
}

/**
 * Phase 5E: the same text as unitText(), with the IMEI and the serial number
 * in their own spans. On phone cards each identifier then wraps onto its own
 * line as a whole instead of running past the card edge (see app.css).
 */
function unitIdentifiers(tag, className, serialNumber, imei) {
    const element = node(tag, className);
    const parts = unitParts(serialNumber, imei);
    if (!parts.length) {
        element.textContent = "—";
        return element;
    }
    parts.forEach((part, index) => {
        const id = node("span", "unit-id", part);
        // The separator stays with the identifier before it, so a line never starts with "·".
        if (index < parts.length - 1) id.append(node("span", "unit-separator", " · "));
        element.append(id);
    });
    return element;
}

/** Product image, name and unit identifiers in one table cell. */
function productUnitCell(product, serialNumber, imei) {
    const cell = node("span", "product-cell");
    cell.append(productImage(product, "sm"));
    const copy = node("span", "product-cell-copy");
    copy.append(node("strong", "", productName(product)), unitIdentifiers("small", "muted identifier unit-identifiers", serialNumber, imei));
    cell.append(copy);
    return cell;
}

function productBox(product, serialNumber, imei) {
    const box = node("div", "record-product");
    box.append(productImage(product, "md"));
    const copy = node("div");
    copy.append(node("strong", "", productName(product)), node("p", "muted", [product.category, product.sku].filter(Boolean).join(" · ")), node("p", "identifier", unitText(serialNumber, imei)));
    box.append(copy);
    return box;
}

/** Explains why an action is not offered on this screen. */
function notice(text, tone = "neutral") {
    const banner = node("div", `notice-banner notice-${tone}`);
    banner.append(buildIcon(tone === "warning" ? "alert" : "info"), node("p", "", text));
    return banner;
}

/** Phase 5C: coverage recorded when the replacement was approved ("53 days, approved 16 Jan 2025"). */
function approvalCoverageText(replacement) {
    if (replacement.approvedOn === null || replacement.approvedOn === undefined || replacement.approvalRemainingDays === null || replacement.approvalRemainingDays === undefined) return null;
    const left = Number(replacement.approvalRemainingDays);
    return localText(
        `${countText(left, "day", "days")} on ${formatDate(replacement.approvedOn)} (original warranty ends ${formatDate(replacement.approvalExpiresOn)})`,
        `${countText(left, "maalin", "maalmood")} ${formatDate(replacement.approvedOn)} (dammaanaddii hore waxay dhammaanaysaa ${formatDate(replacement.approvalExpiresOn)})`
    );
}

function coverageReviewWarning(replacement) {
    const warning = notice(localText(
        `Replacement ${referenceNumber("replacement", replacement.id)} was approved on ${formatDate(replacement.approvedOn)}, when the original warranty had no coverage left (it ended ${formatDate(replacement.approvalExpiresOn)}). It cannot be completed automatically: a manager must review it with the customer. Nothing has been changed.`,
        `Beddelka ${referenceNumber("replacement", replacement.id)} waxaa la oggolaaday ${formatDate(replacement.approvedOn)}, markii dammaanaddii hore daboolis uga harin (waxay dhammaatay ${formatDate(replacement.approvalExpiresOn)}). Si toos ah looma dhammaystiri karo: maareeye ayaa la eegaya macmiilka. Waxba lama beddelin.`
    ), "warning");
    warning.setAttribute("role", "alert");
    warning.classList.add("coverage-review-warning");
    return warning;
}

function backLink(href, label) {
    const actions = node("div", "module-actions");
    actions.append(link(href, label, "button button-secondary"));
    return actions;
}

function retryable(results, error, retry) {
    results.replaceChildren();
    appendError(results, error);
    const again = button(localText("Try again", "Mar kale isku day"));
    again.addEventListener("click", retry);
    results.append(again);
}

function listParams() {
    return new URLSearchParams(window.location.search);
}

/* ------------------------------------------------------------- claims */

/**
 * Explanation of the current claim status. Phase 5E: worded for the person
 * reading it. A customer reads about "your claim"; staff, managers and
 * administrators read about "this claim" (they are not its owner).
 */
function claimStatusExplanation(status, role = "customer") {
    const customerText = {
        submitted: ["Your claim has been received and is waiting for review by the service team.", "Codsigaaga waa la helay wuxuuna sugayaa dib u eegista kooxda adeegga."],
        approved: ["Your claim was approved. The service team will arrange a repair or a replacement.", "Codsigaaga waa la oggolaaday. Kooxda adeeggu waxay diyaarin doontaa dayactir ama beddel."],
        rejected: ["Your claim was not approved. The reason is shown in the progress history.", "Codsigaaga lama oggolaan. Sababta diidmada waxaad ka arki kartaa taariikhda codsiga."],
        in_repair: ["Your product is being repaired.", "Alaabtaada waa la dayactirayaa."],
        resolved: ["The service work for this claim is finished.", "Shaqada adeegga ee codsigan way dhammaatay."],
        closed: ["This claim is closed.", "Codsigan waa la xiray."]
    };
    const staffText = {
        submitted: ["This claim has been received and is waiting for review by the service team.", "Codsigan waa la helay wuxuuna sugayaa dib u eegista kooxda adeegga."],
        approved: ["This claim was approved. The next step is to arrange a repair or a replacement.", "Codsigan waa la oggolaaday. Tallaabada xigta waa in loo diyaariyo dayactir ama beddel."],
        rejected: ["This claim was not approved. The reason is shown in the progress history.", "Codsigan lama oggolaan. Sababta diidmada waxaad ka arki kartaa taariikhda codsiga."],
        in_repair: ["The product is being repaired.", "Alaabta waa la dayactirayaa."],
        resolved: customerText.resolved,
        closed: customerText.closed
    };
    const text = (role === "customer" ? customerText : staffText)[status];
    return text ? localText(...text) : "";
}

const claimJourney = [
    ["submitted", "Submitted", "La gudbiyey"],
    ["reviewed", "Reviewed", "Dib loo eegay"],
    ["service", "In service", "Adeeg ku jira"],
    ["resolved", "Resolved", "La xalliyey"],
    ["closed", "Closed", "La xiray"]
];

function journeyPosition(status) {
    return { submitted: 0, approved: 1, rejected: 1, in_repair: 2, resolved: 3, closed: 4 }[status] ?? 0;
}

function claimProgress(claim) {
    const position = journeyPosition(claim.status);
    const list = node("ol", "progress-steps");
    list.setAttribute("aria-label", localText("Claim progress", "Horumarka codsiga"));
    claimJourney.forEach(([key, english, somali], index) => {
        let label = localText(english, somali);
        if (key === "reviewed" && claim.status === "rejected") label = localText("Not approved", "Lama oggolaan");
        const skipped = claim.status === "rejected" && (key === "service" || key === "resolved");
        const item = node("li", `progress-step${index < position ? " is-done" : ""}${index === position ? " is-current" : ""}${skipped ? " is-skipped" : ""}${claim.status === "rejected" && index === 1 ? " is-negative" : ""}`);
        if (index === position) item.setAttribute("aria-current", "step");
        item.append(node("span", "progress-step-dot"), node("span", "progress-step-label", label));
        list.append(item);
    });
    return list;
}

function historyTimeline(history) {
    if (!history.length) return node("p", "muted", localText("No status changes have been recorded yet.", "Weli isbeddel xaalad lama diiwaangelin."));
    const list = node("ol", "status-timeline");
    for (const entry of history) {
        const item = node("li", "status-timeline-item");
        const heading = node("div", "status-timeline-heading");
        heading.append(statusBadge(entry.newStatus), node("time", "muted", formatDateTime(entry.changedAt)));
        item.append(heading);
        if (entry.reason) item.append(node("p", "status-timeline-reason", entry.reason));
        list.append(item);
    }
    return list;
}

/**
 * Generic progress line: steps [[key, english, somali]], the current index,
 * and optionally a negative outcome shown at one step (rejected, cancelled).
 */
function stepProgress(steps, current, { negativeAt = -1, negativeLabel = null, label } = {}) {
    const list = node("ol", `progress-steps progress-steps-${steps.length}`);
    if (label) list.setAttribute("aria-label", label);
    steps.forEach(([, english, somali], index) => {
        const negative = index === negativeAt;
        const skipped = negativeAt >= 0 && index > negativeAt;
        const item = node("li", `progress-step${index < current ? " is-done" : ""}${index === current ? " is-current" : ""}${skipped ? " is-skipped" : ""}${negative ? " is-negative" : ""}`);
        if (index === current) item.setAttribute("aria-current", "step");
        item.append(node("span", "progress-step-dot"), node("span", "progress-step-label", negative && negativeLabel ? negativeLabel : localText(english, somali)));
        list.append(item);
    });
    return list;
}

const repairJourney = [
    ["requested", "Requested", "La codsaday"],
    ["in_progress", "In progress", "Socda"],
    ["completed", "Completed", "La dhammeeyey"]
];

function repairProgress(repair) {
    const cancelled = repair.status === "cancelled";
    const current = { requested: 0, in_progress: 1, completed: 2, cancelled: 2 }[repair.status] ?? 0;
    return stepProgress(repairJourney, current, {
        negativeAt: cancelled ? 2 : -1,
        negativeLabel: localText("Cancelled", "La joojiyey"),
        label: localText("Repair progress", "Horumarka dayactirka")
    });
}

const replacementJourney = [
    ["requested", "Requested", "La codsaday"],
    ["decision", "Manager approval", "Oggolaanshaha maareeyaha"],
    ["issued", "Unit issued", "Alaabta la bixiyey"]
];

function replacementProgress(replacement) {
    const current = { pending: 1, approved: 2, rejected: 1, finalized: 3 }[replacement.status] ?? 0;
    return stepProgress(replacementJourney, Math.min(current, 2) + (replacement.status === "finalized" ? 1 : 0), {
        negativeAt: replacement.status === "rejected" ? 1 : -1,
        negativeLabel: localText("Not approved", "Lama oggolaan"),
        label: localText("Replacement progress", "Horumarka beddelka")
    });
}

/**
 * Status totals above a queue, each a link that filters the list. Counts come
 * from the API (one request per status, limit 1); nothing is estimated.
 */
function statusSummary(path, statuses, moduleName, current) {
    const strip = node("div", "status-summary");
    strip.setAttribute("aria-label", localText("Totals by status", "Wadarta xaalad kasta"));
    const cards = statuses.map((status) => {
        const card = node("a", `status-summary-card status-summary-${status}${current === status ? " is-active" : ""}`);
        card.href = `${route(moduleName)}&status=${status}`;
        if (current === status) card.setAttribute("aria-current", "true");
        const value = node("strong", "status-summary-value", "—");
        card.append(node("span", "status-summary-label", t(`status.${status}`)), value);
        strip.append(card);
        return [status, value, card];
    });
    void Promise.all(cards.map(async ([status, value, card]) => {
        try {
            const response = await apiRequest(`${path}?${queryString({ status, page: 1, limit: 1 })}`);
            const total = Number(response.meta?.total);
            value.textContent = Number.isInteger(total) ? formatNumber(total) : "—";
            card.setAttribute("aria-label", `${t(`status.${status}`)}: ${value.textContent}`);
        } catch {
            value.textContent = "—";
        }
    }));
    return strip;
}

/** Next action for a repair, by role. Returns null when there is nothing to do. */
export function repairNextStep(repair, role) {
    const final = ["completed", "cancelled"].includes(repair.status);
    if (role === "customer") {
        if (final) return null;
        return { text: repair.status === "requested"
            ? localText("The service team has your repair request and will start the work soon.", "Kooxda adeeggu waxay heleen codsigaaga dayactirka, dhowaanna way bilaabi doonaan shaqada.")
            : localText("Your product is being repaired. This page updates when the work is finished.", "Alaabtaada waa la dayactirayaa. Boggan wuu is beddeli doonaa marka shaqadu dhammaato."), waiting: true };
    }
    if (!["staff", "manager"].includes(role)) return null;
    if (!final && ["resolved", "closed"].includes(repair.claimStatus)) {
        return { text: localText(`Claim ${referenceNumber("claim", repair.claimId)} is already ${repair.claimStatus === "closed" ? "closed" : "resolved"}. Complete or cancel this repair so the records agree.`, `Codsiga ${referenceNumber("claim", repair.claimId)} horey ayaa loo ${repair.claimStatus === "closed" ? "xiray" : "xalliyey"}. Dhammee ama jooji dayactirkan si diiwaannadu u is waafaqaan.`), label: localText("Update the repair", "Cusboonaysii dayactirka"), target: "#repairUpdateForm" };
    }
    if (repair.status === "requested") {
        return { text: localText("Mark the repair as in progress when work starts, or completed when it is done.", "U calaamadee dayactirka socda marka shaqadu bilaabato, ama la dhammeeyey marka ay dhammaato."), label: localText("Update the repair", "Cusboonaysii dayactirka"), target: "#repairUpdateForm" };
    }
    if (repair.status === "in_progress") {
        return { text: localText("When the work is finished, mark the repair as completed.", "Marka shaqadu dhammaato, u calaamadee dayactirka la dhammeeyey."), label: localText("Update the repair", "Cusboonaysii dayactirka"), target: "#repairUpdateForm" };
    }
    if (final && ["in_repair", "approved"].includes(repair.claimStatus)) {
        return repair.status === "completed"
            ? { text: localText(`The repair is finished. Open claim ${referenceNumber("claim", repair.claimId)} and mark it as resolved.`, `Dayactirku wuu dhammaaday. Fur codsiga ${referenceNumber("claim", repair.claimId)} oo u calaamadee la xalliyey.`), label: localText("Open the claim", "Fur codsiga"), href: route("claims", repair.claimId) }
            : { text: localText(`The repair was cancelled. Open claim ${referenceNumber("claim", repair.claimId)} to arrange another solution.`, `Dayactirka waa la joojiyey. Fur codsiga ${referenceNumber("claim", repair.claimId)} si aad u diyaariso xal kale.`), label: localText("Open the claim", "Fur codsiga"), href: route("claims", repair.claimId) };
    }
    return null;
}

/**
 * Next action for a replacement, by role. Returns null when there is nothing to
 * do. `openRepair` is a requested or in-progress repair of the same claim: the
 * API refuses finalization until it is completed or cancelled (Phase 5B).
 */
export function replacementNextStep(replacement, role, openRepair = null) {
    const claimHref = role === "customer" ? `${route("claim-tracking")}&id=${replacement.claimId}` : route("claims", replacement.claimId);
    if (replacement.status === "approved" && openRepair && (role === "staff" || role === "manager")) {
        const repair = referenceNumber("repair", openRepair.id);
        return role === "staff"
            ? { text: localText(`Repair ${repair} on this claim is still open. Complete or cancel it first; then you can issue the replacement unit.`, `Dayactirka ${repair} ee codsigan weli wuu furan yahay. Marka hore dhammee ama jooji; kadibna waad bixin kartaa qalabka beddelka.`), label: localText("Open the repair", "Fur dayactirka"), href: route("repairs", openRepair.id) }
            : { text: localText(`Approved. Repair ${repair} must be completed or cancelled before staff can issue the replacement unit.`, `La oggolaaday. Dayactirka ${repair} waa in la dhammeeyaa ama la joojiyaa ka hor inta shaqaaluhu bixin qalabka beddelka.`), waiting: true };
    }
    switch (replacement.status) {
        case "pending":
            if (role === "manager") return { text: localText("Approve the replacement, or reject it with a reason.", "Oggolow beddelka, ama ku diid sabab."), label: localText("Decide now", "Hadda go'aami"), target: "#replacementDecision" };
            if (role === "staff") return { text: localText("Waiting for a manager to approve or reject this request.", "Waxaa la sugayaa maareeye inuu oggolaado ama diido codsigan."), waiting: true };
            if (role === "customer") return { text: localText("A manager is reviewing the replacement for your product.", "Maareeye ayaa dib u eegaya beddelka alaabtaada."), waiting: true };
            return null;
        case "approved":
            if (role === "staff") return { text: localText("Approved. Choose an in-stock unit of the same model and complete the replacement.", "La oggolaaday. Dooro qalab isla nooca ah oo kayd ku jira oo dhammaystir beddelka."), label: localText("Issue the unit", "Bixi qalabka"), target: "#replacementFinalizeCard" };
            if (role === "manager") return { text: localText("Approved. Waiting for staff to issue the replacement unit.", "La oggolaaday. Waxaa la sugayaa in shaqaaluhu bixiyaan qalabka beddelka."), waiting: true };
            if (role === "customer") return { text: localText("Your replacement was approved. The store will contact you when the new unit is ready.", "Beddelkaaga waa la oggolaaday. Dukaanku wuu kula soo xiriiri doonaa marka alaabta cusub diyaar noqoto."), waiting: true };
            return null;
        case "rejected":
            if (role === "staff" || role === "manager") return { text: localText("Not approved. Open the claim to arrange a repair or another solution.", "Lama oggolaan. Fur codsiga si aad u diyaariso dayactir ama xal kale."), label: localText("Open the claim", "Fur codsiga"), href: claimHref };
            return null;
        default:
            return null;
    }
}

/** Warranties a claim can be submitted for, with open-claim warranties marked. */
async function claimableWarranties(customerId) {
    const filter = customerId ? { customerId } : {};
    const [warranties, ...open] = await Promise.all([
        apiRequest(`/warranties?${queryString({ ...filter, status: "active", limit: 100 })}`),
        ...openClaimStatuses.map((status) => apiRequest(`/claims?${queryString({ status, limit: 100 })}`).catch(() => ({ data: [] })))
    ]);
    const openIds = new Set(open.flatMap((response) => response.data ?? []).map((claim) => String(claim.warrantyId)));
    return warranties.data.map((warranty) => ({ ...warranty, hasOpenClaim: openIds.has(String(warranty.id)) }));
}

function warrantyChoicePicker(user, rows, legend) {
    return recordPicker({
        legend,
        placeholder: localText("Filter by product, serial number or IMEI", "Ku shaandhee alaab, lambarka taxanaha ama IMEI"),
        emptyText: user.role === "customer"
            ? localText("You have no active warranties. A claim can only be submitted while coverage is active.", "Ma lihid dammaanad shaqaynaysa. Codsi waxaa la gudbin karaa oo keliya inta daboolistu socoto.")
            : localText("This customer has no active warranties.", "Macmiilkan ma laha dammaanad shaqaynaysa."),
        search: async (term) => {
            const needle = term.toLowerCase();
            const matches = rows.filter((row) => !needle || [productName(row), row.serialNumber, row.imei, row.sku].some((value) => String(value ?? "").toLowerCase().includes(needle)));
            return { rows: matches, total: matches.length };
        },
        describe: (row) => ({
            title: `${productName(row)} · ${referenceNumber("warranty", row.id)}`,
            subtitle: `${unitText(row.serialNumber, row.imei)} · ${localText(`covered until ${formatDate(row.expiresOn)}`, `daboolan ilaa ${formatDate(row.expiresOn)}`)}`,
            media: productImage(row, "sm"),
            disabled: row.hasOpenClaim ? localText("Already has an open claim — follow that claim instead", "Horey ayuu u leeyahay codsi furan — la soco codsigaas") : ""
        })
    });
}

async function renderClaimCreate(content, user) {
    const card = createCard(localText("Submit a claim", "Gudbi codsi"), user.role === "customer"
        ? localText("Choose the product with the problem and describe what happened. The service team will review your claim.", "Dooro alaabta dhibaatada leh oo sharax waxa dhacay. Kooxda adeeggu waxay dib u eegi doontaa codsigaaga.")
        : localText("Record a claim for a customer. Only active warranties without an open claim can be chosen.", "Diiwaangeli codsi macmiil. Waxaa la dooran karaa oo keliya dammaanadaha shaqaynaya ee aan lahayn codsi furan."));
    card.id = "claimCreateCard";
    content.append(card);
    if (!["customer", "staff"].includes(user.role)) {
        card.append(notice(localText("Claims are submitted by customers or by store staff. Managers and administrators review them.", "Codsiyada waxaa gudbiya macaamiisha ama shaqaalaha dukaanka. Maareeyayaasha iyo maamulayaashu dib ayay u eegaan.")));
        return;
    }
    const requested = listParams().get("warranty");
    const form = node("form", "module-form");
    form.id = "claimCreateForm";
    const warrantySlot = node("div", "claim-warranty-slot");
    const description = createField({
        label: localText("Describe the problem", "Sharax dhibaatada"),
        name: "description",
        required: true,
        maxLength: 10000,
        rows: 5,
        placeholder: localText("For example: the phone switches off by itself when the battery is above 50%.", "Tusaale: taleefanku wuu is-damiyaa marka baytarigu ka badan yahay 50%."),
        help: localText("Include when the problem started and what you have already tried.", "Ku dar goorta ay dhibaatadu bilaabatay iyo waxa aad horey u isku dayday.")
    });
    const error = node("div", "form-error-slot");
    const submit = button(localText("Submit claim", "Gudbi codsiga"), "button button-primary", "submit");
    const actions = node("div", "module-actions");
    actions.append(submit, link(claimRoute(user), localText("Cancel", "Ka noqo"), "button button-secondary"));
    let warrantyPicker = null;

    const loadWarranties = async (customerId) => {
        warrantySlot.replaceChildren(loadingState(localText("Loading warranties…", "Dammaanadaha waa la soo rarayaa…")));
        warrantyPicker = null;
        try {
            const rows = await claimableWarranties(customerId);
            warrantyPicker = warrantyChoicePicker(user, rows, user.role === "customer" ? localText("Which product has the problem?", "Alaabtee ayaa dhibaato leh?") : localText("Warranty", "Dammaanad"));
            warrantySlot.replaceChildren(warrantyPicker.element);
            const preset = rows.find((row) => String(row.id) === requested && !row.hasOpenClaim);
            if (preset) warrantyPicker.select(preset);
        } catch (loadError) {
            warrantySlot.replaceChildren();
            appendError(warrantySlot, loadError);
        }
    };

    if (user.role === "staff") {
        const picker = customerPicker({
            legend: localText("Customer", "Macmiil"),
            onSelect: (customer) => {
                if (customer) void loadWarranties(customer.id);
                else warrantySlot.replaceChildren();
            }
        });
        form.append(picker.element, warrantySlot);
        const requestedCustomer = listParams().get("customer");
        try {
            if (requested && /^\d+$/.test(requested)) {
                const warranty = await fetchData(`/warranties/${requested}`);
                picker.select({ id: warranty.customerId, fullName: warranty.customerName, phone: warranty.customerPhone, email: warranty.customerEmail });
            } else if (requestedCustomer && /^\d+$/.test(requestedCustomer)) {
                picker.select(await fetchData(`/customers/${requestedCustomer}`));
            }
        } catch {
            // Choose the customer manually.
        }
    } else {
        form.append(warrantySlot);
        void loadWarranties(null);
    }
    form.append(description.wrapper, error, actions);
    card.append(form);

    let submitting = false;
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (submitting) return;
        error.replaceChildren();
        if (!warrantyPicker) {
            appendInlineError(error, user.role === "staff" ? localText("Choose the customer first.", "Marka hore dooro macmiilka.") : localText("Your warranties are still loading.", "Dammaanadahaaga weli waa la rarayaa."));
            return;
        }
        if (!warrantyPicker.validate(localText("Choose the product the claim is about.", "Dooro alaabta codsigu ku saabsan yahay."))) return;
        if (!form.reportValidity()) return;
        submitting = true;
        setBusy(submit, true, localText("Submitting…", "Waa la gudbinayaa…"));
        try {
            const response = await apiRequest(`/warranties/${encodeURIComponent(warrantyPicker.value.id)}/claims`, {
                method: "POST",
                body: { description: description.control.value.trim() }
            });
            showToast(localText(`Claim ${referenceNumber("claim", response.data.id)} submitted.`, `Codsiga ${referenceNumber("claim", response.data.id)} waa la gudbiyey.`));
            window.location.assign(claimRoute(user, response.data.id));
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(submit, false);
            submitting = false;
        }
    });
}

async function renderClaimList(content, module, user) {
    const customer = user.role === "customer";
    const params = listParams();
    const panel = createCard(customer ? localText("Your claims", "Codsiyadaada") : localText("Claims", "Codsiyada"), customer
        ? localText("Follow the progress of every claim you have submitted.", "La soco horumarka codsi kasta oo aad gudbisay.")
        : localText("Review incoming claims and follow them through repair or replacement.", "Dib u eeg codsiyada soo galay oo la soco ilaa dayactir ama beddel."));
    content.append(panel);
    if (["customer", "staff"].includes(user.role)) {
        const actions = node("div", "module-actions module-actions-top");
        actions.append(link(customer ? route("submit-claim") : `${route("claims")}&new=1`, localText("Submit a claim", "Gudbi codsi"), "button button-primary"));
        panel.append(actions);
    }
    const toolbar = preserveFilterState(node("form", "module-toolbar"));
    toolbar.id = "claimFilterForm";
    toolbar.setAttribute("role", "search");
    const search = createField({ label: localText("Search", "Raadi"), name: "q", type: "search", placeholder: localText("Customer, product, serial number or IMEI", "Macmiil, alaab, lambarka taxanaha ama IMEI") });
    const status = createField({
        label: localText("Status", "Xaalad"),
        name: "status",
        options: statusOptions(claimStatuses),
        blankLabel: localText("All statuses", "Dhammaan xaaladaha")
    });
    if (claimStatuses.includes(params.get("status"))) status.control.value = params.get("status");
    if (!customer) toolbar.append(search.wrapper);
    toolbar.append(status.wrapper, button(localText("Show", "Muuji"), "button button-secondary", "submit"));
    const warrantyFilter = params.get("warranty");
    const chips = node("div", "filter-chips");
    if (warrantyFilter && /^\d+$/.test(warrantyFilter)) {
        chips.append(node("span", "filter-chip", localText(`Warranty ${referenceNumber("warranty", warrantyFilter)}`, `Dammaanad ${referenceNumber("warranty", warrantyFilter)}`)), link(claimRoute(user), localText("Show all claims", "Muuji dhammaan codsiyada")));
    }
    const result = node("div", "table-region");
    panel.append(toolbar, chips, result);
    let filters = { status: status.control.value, warrantyId: warrantyFilter && /^\d+$/.test(warrantyFilter) ? warrantyFilter : "" };
    const load = async (page = 1) => {
        result.replaceChildren(loadingState(localText("Loading claims…", "Codsiyada waa la soo rarayaa…")));
        try {
            const response = await apiRequest(`/claims?${queryString({ ...filters, page, limit: pageSize })}`);
            const headers = [localText("Claim", "Codsi")];
            if (!customer) headers.push(localText("Customer", "Macmiil"));
            headers.push(localText("Product", "Alaab"), localText("Problem", "Dhibaatada"), localText("Status", "Xaalad"), localText("Submitted", "La gudbiyey"));
            result.replaceChildren(
                table(headers, response.data.map((claim) => {
                    const row = [claimLink(user, claim.id)];
                    if (!customer) row.push(customerLink(user, claim));
                    row.push(
                        productUnitCell(claim, claim.serialNumber, claim.imei),
                        node("span", "table-text-clamp", truncate(claim.description)),
                        statusBadge(claim.status),
                        formatDate(claim.createdAt)
                    );
                    return row;
                }), Object.values(filters).some(Boolean)
                    ? localText("No claims match these filters.", "Codsi u dhigma shaandhayntan lama helin.")
                    : customer
                        ? localText("You have not submitted any claims.", "Weli wax codsi ah ma aadan gudbin.")
                        : localText("No claims have been submitted yet.", "Weli codsi lama gudbin.")),
                pagination(response.meta, (next) => void load(next))
            );
        } catch (error) {
            retryable(result, error, () => void load(page));
        }
    };
    toolbar.addEventListener("submit", (event) => {
        event.preventDefault();
        filters = { ...filters, q: customer ? "" : search.control.value.trim(), status: status.control.value };
        void load(1);
    });
    await load(1);
}

function decisionForm(claim, onUpdated) {
    const card = createCard(localText("Review this claim", "Dib u eeg codsigan"), localText(
        "Approve the claim to arrange a repair or replacement, or reject it with a reason the customer will see.",
        "Oggolow codsiga si loo diyaariyo dayactir ama beddel, ama diid adigoo qoraya sabab macmiilku arki doono."
    ));
    card.id = "claimDecision";
    const reason = createField({ label: localText("Reason (required when rejecting)", "Sababta (waa khasab marka la diidayo)"), name: "decisionReason", maxLength: 5000, rows: 3 });
    const error = node("div", "form-error-slot");
    const approve = button(localText("Approve claim", "Oggolow codsiga"), "button button-primary");
    const reject = button(localText("Reject claim", "Diid codsiga"), "button button-danger");
    const actions = node("div", "module-actions");
    actions.append(approve, reject);
    card.append(reason.wrapper, error, actions);
    const decide = async (decision, control) => {
        error.replaceChildren();
        if (decision === "rejected" && !reason.control.value.trim()) {
            appendInlineError(error, localText("Enter the reason for rejecting this claim. The customer will see it.", "Geli sababta codsigan loo diidayo. Macmiilku wuu arki doonaa."));
            reason.control.focus();
            return;
        }
        const reference = referenceNumber("claim", claim.id);
        const confirmed = await confirmDialog(decision === "approved"
            ? { title: localText("Approve this claim?", "Ma oggolaanaysaa codsigan?"), message: localText(`${reference} will be approved and can then be sent for repair or replacement.`, `${reference} waa la oggolaan doonaa, kadibna waxaa loo diri karaa dayactir ama beddel.`), confirmLabel: localText("Approve claim", "Oggolow codsiga") }
            : { title: localText("Reject this claim?", "Ma diidaysaa codsigan?"), message: localText(`${reference} will be rejected. The customer will see the reason you entered.`, `${reference} waa la diidi doonaa. Macmiilku wuxuu arki doonaa sababta aad qortay.`), confirmLabel: localText("Reject claim", "Diid codsiga"), danger: true });
        if (!confirmed) return;
        setBusy(control, true);
        approve.disabled = true;
        reject.disabled = true;
        try {
            await apiRequest(`/claims/${claim.id}/decision`, { method: "POST", body: { decision, reason: reason.control.value.trim() || null } });
            showToast(decision === "approved" ? localText("Claim approved.", "Codsiga waa la oggolaaday.") : localText("Claim rejected.", "Codsiga waa la diiday."));
            onUpdated();
        } catch (requestError) {
            appendError(error, requestError);
            approve.disabled = false;
            reject.disabled = false;
            setBusy(control, false);
        }
    };
    approve.addEventListener("click", () => void decide("approved", approve));
    reject.addEventListener("click", () => void decide("rejected", reject));
    return card;
}

function repairCreateCard(claim, onUpdated) {
    const card = createCard(localText("Open a repair", "Fur dayactir"), localText(
        "Opening a repair moves the claim to “In repair” so the customer can see that work has started.",
        "Furitaanka dayactirku wuxuu codsiga u wareejiyaa “Dayactir ku jira” si macmiilku u arko in shaqadu bilaabatay."
    ));
    card.id = "repairCreateCard";
    const status = createField({ label: localText("Starting status", "Xaaladda bilowga"), name: "repairStatus", options: statusOptions(["requested", "in_progress"]), required: true });
    status.control.querySelector('option[value=""]')?.remove();
    status.control.value = "requested";
    const notes = createField({ label: localText("Notes for the service team", "Qoraallo kooxda adeegga"), name: "repairNotes", rows: 3, maxLength: 10000, help: localText("Notes are not shown to the customer.", "Qoraallada macmiilka looma muujiyo.") });
    const error = node("div", "form-error-slot");
    const submit = button(localText("Open repair", "Fur dayactirka"), "button button-primary", "submit");
    const form = node("form", "module-form");
    form.id = "repairCreateForm";
    form.append(formGrid(status, notes), error, submit);
    let submitting = false;
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (submitting) return;
        error.replaceChildren();
        if (!form.reportValidity()) return;
        submitting = true;
        setBusy(submit, true);
        try {
            const response = await apiRequest(`/claims/${claim.id}/repairs`, { method: "POST", body: { status: status.control.value, notes: notes.control.value.trim() || null } });
            showToast(localText(`Repair ${referenceNumber("repair", response.data.id)} opened.`, `Dayactirka ${referenceNumber("repair", response.data.id)} waa la furay.`));
            onUpdated();
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(submit, false);
            submitting = false;
        }
    });
    card.append(form);
    return card;
}

function replacementRequestCard(claim, onUpdated) {
    const card = createCard(localText("Request a replacement", "Codso beddel"), localText(
        "Use this when the product cannot be repaired. A manager must approve the request; staff then issue an unused unit of the same model.",
        "Isticmaal tan marka alaabta aan la dayactiri karin. Maareeye ayaa oggolaanaya codsiga; kadib shaqaaluhu waxay bixiyaan qalab aan la isticmaalin oo isla nooca ah."
    ));
    card.id = "replacementRequestCard";
    const error = node("div", "form-error-slot");
    const submit = button(localText("Request replacement", "Codso beddel"), "button button-primary");
    submit.addEventListener("click", async () => {
        error.replaceChildren();
        const confirmed = await confirmDialog({
            title: localText("Request a replacement?", "Ma codsanaysaa beddel?"),
            message: localText(`A replacement request for ${referenceNumber("claim", claim.id)} will be sent to a manager for approval.`, `Codsi beddel oo loogu talagalay ${referenceNumber("claim", claim.id)} ayaa loo diri doonaa maareeye si uu u oggolaado.`),
            confirmLabel: localText("Send request", "Dir codsiga")
        });
        if (!confirmed) return;
        setBusy(submit, true);
        try {
            const response = await apiRequest(`/claims/${claim.id}/replacements`, { method: "POST", body: {} });
            showToast(localText(`Replacement request ${referenceNumber("replacement", response.data.id)} sent for approval.`, `Codsiga beddelka ${referenceNumber("replacement", response.data.id)} waxaa loo diray oggolaansho.`));
            onUpdated();
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(submit, false);
        }
    });
    card.append(error, submit);
    return card;
}

function transitionCard(claim, onUpdated, openWork) {
    const card = createCard(localText("Finish this claim", "Dhammaystir codsigan"));
    card.id = "claimFinish";
    const labels = {
        resolved: [localText("Mark as resolved", "U calaamadee la xalliyey"), localText("The repair or replacement is finished.", "Dayactirka ama beddelku wuu dhammaaday.")],
        closed: [localText("Close claim", "Xir codsiga"), localText("No further action is needed. Closed claims cannot be reopened.", "Ficil kale looma baahna. Codsiyada la xiray dib looma furi karo.")]
    };
    const reason = createField({ label: localText("Note for the customer (optional)", "Qoraal macmiilka (ikhtiyaari)"), name: "transitionReason", rows: 2, maxLength: 5000 });
    const error = node("div", "form-error-slot");
    const actions = node("div", "module-actions");
    card.append(reason.wrapper);
    if (claim.allowedTransitions.includes("resolved") && openWork) {
        card.append(notice(localText("Finish or cancel the open repair or replacement before marking this claim as resolved.", "Dhammee ama jooji dayactirka ama beddelka furan ka hor intaadan codsigan u calaamadin la xalliyey."), "warning"));
    }
    for (const target of claim.allowedTransitions) {
        const [label, help] = labels[target];
        const control = button(label, target === "closed" ? "button button-secondary" : "button button-primary");
        control.title = help;
        if (target === "resolved" && openWork) control.disabled = true;
        control.addEventListener("click", async () => {
            error.replaceChildren();
            const confirmed = await confirmDialog({
                title: target === "resolved" ? localText("Mark this claim as resolved?", "Ma u calaamadinaysaa codsigan la xalliyey?") : localText("Close this claim?", "Ma xiraysaa codsigan?"),
                message: help,
                confirmLabel: label
            });
            if (!confirmed) return;
            setBusy(control, true);
            try {
                await apiRequest(`/claims/${claim.id}/status`, { method: "POST", body: { status: target, reason: reason.control.value.trim() || null } });
                showToast(target === "resolved" ? localText("Claim resolved.", "Codsiga waa la xalliyey.") : localText("Claim closed.", "Codsiga waa la xiray."));
                onUpdated();
            } catch (requestError) {
                appendError(error, requestError);
                setBusy(control, false);
            }
        });
        actions.append(control);
    }
    card.append(error, actions);
    return card;
}

function serviceList(title, rows, describe, emptyText) {
    const card = createCard(title);
    if (!rows.length) {
        card.append(node("p", "muted", emptyText));
        return card;
    }
    const list = node("ul", "status-list");
    for (const row of rows) {
        const item = node("li", "status-list-item");
        const { href, heading, meta, status } = describe(row);
        const copy = node("div", "status-list-copy");
        copy.append(link(href, heading, "status-list-title"), node("small", "muted", meta));
        item.append(copy, statusBadge(status));
        list.append(item);
    }
    card.append(list);
    return card;
}

/**
 * The one action this role can take next on a claim, derived from the claim,
 * its repairs and replacements and the role policy. Returns null when there is
 * nothing for this person to do.
 */
export function claimNextStep(claim, role) {
    const repairs = claim.repairs ?? [];
    const replacements = claim.replacements ?? [];
    const openRepair = repairs.find((repair) => ["requested", "in_progress"].includes(repair.status));
    const pending = replacements.find((replacement) => replacement.status === "pending");
    const approved = replacements.find((replacement) => replacement.status === "approved");
    const blocking = replacements.some((replacement) => replacement.status !== "rejected");
    const transitions = claim.allowedTransitions ?? [];
    if (!["staff", "manager"].includes(role)) return null;
    if (claim.status === "submitted") {
        return { text: localText("Decide on this claim: approve it, or reject it with a reason.", "Go'aan ka gaar codsigan: oggolow, ama ku diid sabab."), label: localText("Review the claim", "Dib u eeg codsiga"), target: "#claimDecision" };
    }
    if (["approved", "in_repair"].includes(claim.status)) {
        if (openRepair) {
            return { text: localText(`Repair ${referenceNumber("repair", openRepair.id)} is open. Update it when the work progresses or finishes.`, `Dayactirka ${referenceNumber("repair", openRepair.id)} waa furan yahay. Cusboonaysii marka shaqadu socoto ama dhammaato.`), label: localText("Open the repair", "Fur dayactirka"), href: route("repairs", openRepair.id) };
        }
        if (pending) {
            return role === "manager"
                ? { text: localText(`Replacement ${referenceNumber("replacement", pending.id)} needs your decision.`, `Beddelka ${referenceNumber("replacement", pending.id)} wuxuu u baahan yahay go'aankaaga.`), label: localText("Decide on the replacement", "Go'aan ka gaar beddelka"), href: route("replacements", pending.id) }
                : { text: localText(`Replacement ${referenceNumber("replacement", pending.id)} is waiting for a manager's decision.`, `Beddelka ${referenceNumber("replacement", pending.id)} wuxuu sugayaa go'aanka maareeyaha.`), label: localText("View the request", "Eeg codsiga"), href: route("replacements", pending.id), waiting: true };
        }
        if (approved) {
            return role === "staff"
                ? { text: localText(`Replacement ${referenceNumber("replacement", approved.id)} is approved. Issue the replacement unit.`, `Beddelka ${referenceNumber("replacement", approved.id)} waa la oggolaaday. Bixi qalabka beddelka.`), label: localText("Finalize the replacement", "Dhammaystir beddelka"), href: route("replacements", approved.id) }
                : { text: localText(`Replacement ${referenceNumber("replacement", approved.id)} is approved and waiting for staff to issue the unit.`, `Beddelka ${referenceNumber("replacement", approved.id)} waa la oggolaaday wuxuuna sugayaa in shaqaaluhu bixiyaan qalabka.`), label: localText("View the replacement", "Eeg beddelka"), href: route("replacements", approved.id), waiting: true };
        }
        const serviced = repairs.some((repair) => repair.status === "completed") || replacements.some((replacement) => replacement.status === "finalized");
        if (serviced && transitions.includes("resolved")) {
            return { text: localText("The service work is finished. Mark the claim as resolved.", "Shaqada adeeggu way dhammaatay. U calaamadee codsiga la xalliyey."), label: localText("Resolve the claim", "Xalli codsiga"), target: "#claimFinish" };
        }
        if (role === "staff" && !blocking) {
            return { text: localText("Arrange the service: open a repair, or request a replacement if the product cannot be repaired.", "Diyaari adeegga: fur dayactir, ama codso beddel haddii alaabta aan la dayactiri karin."), label: localText("Open a repair", "Fur dayactir"), target: "#repairCreateCard" };
        }
        return { text: localText("Arrange the service by opening a repair.", "Diyaari adeegga adoo furaya dayactir."), label: localText("Open a repair", "Fur dayactir"), target: "#repairCreateCard" };
    }
    if (claim.status === "resolved" && transitions.includes("closed")) {
        return { text: localText("The claim is resolved. Close it when nothing else is needed.", "Codsiga waa la xalliyey. Xir marka aan wax kale loo baahnayn."), label: localText("Close the claim", "Xir codsiga"), target: "#claimFinish" };
    }
    return null;
}

function nextStepCallout(step) {
    const box = node("div", `next-step${step.waiting ? " is-waiting" : ""}`);
    box.setAttribute("role", "note");
    const copy = node("div", "next-step-copy");
    copy.append(node("strong", "", step.waiting ? localText("Waiting", "Sugitaan") : localText("Next step", "Tallaabada xigta")), node("p", "", step.text));
    if (!step.label) {
        box.append(copy);
        return box;
    }
    const action = node("a", step.waiting ? "button button-secondary" : "button button-primary", step.label);
    action.href = step.href ?? step.target;
    if (step.target) {
        action.addEventListener("click", (event) => {
            const target = document.querySelector(step.target);
            if (!target) return;
            event.preventDefault();
            const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
            target.scrollIntoView({ behavior: reduce ? "auto" : "smooth", block: "start" });
            target.querySelector("textarea, select, input, button")?.focus({ preventScroll: true });
        });
    }
    box.append(copy, action);
    return box;
}

async function renderClaimDetails(content, id, user) {
    const panel = createCard("");
    content.append(panel);
    let claim;
    try {
        claim = await fetchData(`/claims/${encodeURIComponent(id)}`);
    } catch (error) {
        appendError(panel, error);
        panel.append(backLink(claimRoute(user), localText("Back to claims", "Ku noqo codsiyada")));
        return;
    }
    const reload = () => {
        content.replaceChildren();
        void renderClaimDetails(content, id, user);
    };
    const heading = node("div", "record-header record-header-split");
    const copy = node("div");
    copy.append(
        node("h2", "module-card-title", localText(`Claim ${referenceNumber("claim", claim.id)}`, `Codsi ${referenceNumber("claim", claim.id)}`)),
        node("p", "muted record-header-meta", localText(`Submitted ${formatDateTime(claim.createdAt)}`, `La gudbiyey ${formatDateTime(claim.createdAt)}`))
    );
    heading.append(copy, statusBadge(claim.status));
    const product = { id: claim.productId, sku: claim.sku, brand: claim.brand, model: claim.model, category: claim.category };
    const entries = [];
    if (user.role !== "customer") entries.push([localText("Customer", "Macmiil"), customerLink(user, claim)]);
    entries.push(
        [localText("Warranty", "Dammaanad"), warrantyLink(user, claim.warrantyId)],
        [localText("Current status", "Xaaladda hadda"), statusBadge(claim.status)],
        [localText("Last updated", "La cusboonaysiiyey"), formatDateTime(claim.updatedAt)]
    );
    panel.append(
        heading,
        claimProgress(claim),
        node("p", "claim-status-explanation", claimStatusExplanation(claim.status, user.role)),
        ...(() => {
            const step = claimNextStep(claim, user.role);
            return step ? [nextStepCallout(step)] : [];
        })(),
        productBox(product, claim.serialNumber, claim.imei),
        detailGrid(entries),
        node("h3", "detail-subheading", localText("Problem description", "Sharaxaadda dhibaatada")),
        node("p", "claim-description", claim.description),
        backLink(claimRoute(user), localText("Back to claims", "Ku noqo codsiyada"))
    );

    const grid = node("div", "detail-columns");
    const historyPanel = createCard(localText("Progress history", "Taariikhda horumarka"));
    historyPanel.append(historyTimeline(claim.history ?? []));
    grid.append(historyPanel);
    const repairs = claim.repairs ?? [];
    const replacements = claim.replacements ?? [];
    const side = node("div", "detail-stack");
    side.append(
        serviceList(localText("Repairs", "Dayactirka"), repairs, (repair) => ({
            href: route("repairs", repair.id),
            heading: referenceNumber("repair", repair.id),
            meta: repair.completedAt
                ? localText(`Opened ${formatDate(repair.openedAt)} · completed ${formatDate(repair.completedAt)}`, `La furay ${formatDate(repair.openedAt)} · la dhammeeyey ${formatDate(repair.completedAt)}`)
                : localText(`Opened ${formatDate(repair.openedAt)}`, `La furay ${formatDate(repair.openedAt)}`),
            status: repair.status
        }), localText("No repair has been opened for this claim.", "Codsigan dayactir looma furin.")),
        serviceList(localText("Replacements", "Beddelka"), replacements, (replacement) => ({
            href: route("replacements", replacement.id),
            heading: referenceNumber("replacement", replacement.id),
            meta: replacement.replacementWarrantyId
                ? localText(`New warranty ${referenceNumber("warranty", replacement.replacementWarrantyId)}`, `Dammaanad cusub ${referenceNumber("warranty", replacement.replacementWarrantyId)}`)
                : localText(`Requested ${formatDate(replacement.requestedAt)}`, `La codsaday ${formatDate(replacement.requestedAt)}`),
            status: replacement.status
        }), localText("No replacement has been requested for this claim.", "Codsigan beddel looma codsan."))
    );
    grid.append(side);
    content.append(grid);

    // Actions, with an explanation whenever one is not available.
    const openRepair = repairs.some((repair) => ["requested", "in_progress"].includes(repair.status));
    const openReplacement = replacements.some((replacement) => ["pending", "approved"].includes(replacement.status));
    const blockingReplacement = replacements.some((replacement) => replacement.status !== "rejected");
    if (user.role === "administrator") {
        content.append(notice(localText("Administrators can view claims but not change them. Staff and managers handle claim decisions and service.", "Maamulayaashu way arki karaan codsiyada laakiin ma beddeli karaan. Shaqaalaha iyo maareeyayaasha ayaa go'aamiya codsiyada iyo adeegga.")));
        return;
    }
    if (user.role === "customer") {
        if (["submitted", "approved", "in_repair"].includes(claim.status)) {
            content.append(notice(localText("The service team updates this claim. You will see each change here.", "Kooxda adeeggu waxay cusboonaysiisaa codsigan. Isbeddel kasta halkan ayaad ka arki doontaa.")));
        }
        return;
    }
    if (claim.status === "submitted") content.append(decisionForm(claim, reload));
    if (["approved", "in_repair"].includes(claim.status)) {
        if (openRepair) {
            content.append(notice(localText("A repair is already open for this claim. Update it from the repair page.", "Codsigan dayactir furan ayuu leeyahay. Ka cusboonaysii bogga dayactirka.")));
        } else {
            content.append(repairCreateCard(claim, reload));
        }
        if (user.role === "staff") {
            // One replacement per claim unless an earlier request was rejected.
            if (blockingReplacement) content.append(notice(localText("This claim already has a replacement request. Follow it on the replacements page.", "Codsigan horey ayuu u leeyahay codsi beddel. Kala soco bogga beddelka.")));
            else content.append(replacementRequestCard(claim, reload));
        } else {
            content.append(notice(localText("Replacement requests are made by staff. You approve or reject them on the replacements page.", "Codsiyada beddelka waxaa sameeya shaqaalaha. Waxaad oggolaataa ama diidaa bogga beddelka.")));
        }
    }
    if ((claim.allowedTransitions ?? []).length) content.append(transitionCard(claim, reload, openRepair || openReplacement));
    if (claim.status === "closed") content.append(notice(localText("This claim is closed. No further changes can be made.", "Codsigan waa la xiray. Isbeddel kale lama samayn karo.")));
}

export async function renderClaimModule(root, module, id, user) {
    const params = listParams();
    const creating = module === "submit-claim" || (module === "claims" && params.get("new") === "1");
    const title = module === "claim-tracking" ? localText("Claim tracking", "La socodka codsiga")
        : creating ? localText("Submit a claim", "Gudbi codsi")
            : localText("Claims", "Codsiyada");
    const description = module === "claim-tracking"
        ? localText("See where each of your claims stands.", "Arag halka uu marayo codsi kasta oo aad leedahay.")
        : creating
            ? localText("Report a problem with a product that is under warranty.", "Soo sheeg dhibaato ku jirta alaab dammaanad leh.")
            : localText("Review claims, record decisions and arrange repairs or replacements.", "Dib u eeg codsiyada, diiwaangeli go'aannada oo diyaari dayactir ama beddel.");
    const content = createPage(root, title, description);
    if (id) await renderClaimDetails(content, id, user);
    else if (creating) await renderClaimCreate(content, user);
    else await renderClaimList(content, module, user);
}

/* ------------------------------------------------------------- repairs */

async function renderRepairList(content, user) {
    const customer = user.role === "customer";
    const params = listParams();
    const panel = createCard(customer ? localText("Your repairs", "Dayactirkaaga") : localText("Repair queue", "Safka dayactirka"), customer
        ? localText("Repairs opened for your claims, and how far each one has progressed.", "Dayactirka loo furay codsiyadaada, iyo halka mid walba marayo.")
        : localText("Repairs are opened from approved claims. Update their status as work progresses.", "Dayactirka waxaa laga furaa codsiyada la oggolaaday. Cusboonaysii xaaladdooda marka shaqadu socoto."));
    content.append(panel);
    if (serviceRoles.includes(user.role)) {
        const actions = node("div", "module-actions module-actions-top");
        actions.append(link(`${route("claims")}&status=approved`, localText("Approved claims waiting for service", "Codsiyo la oggolaaday oo sugaya adeeg"), "button button-secondary"));
        panel.append(actions);
    }
    if (!customer) panel.append(statusSummary("/repairs", repairStatuses, "repairs", params.get("status")));
    const toolbar = preserveFilterState(node("form", "module-toolbar"));
    toolbar.id = "repairFilterForm";
    toolbar.setAttribute("role", "search");
    const search = createField({ label: localText("Search", "Raadi"), name: "q", type: "search", placeholder: localText("Customer, product, serial number or IMEI", "Macmiil, alaab, lambarka taxanaha ama IMEI") });
    const status = createField({ label: localText("Status", "Xaalad"), name: "status", options: statusOptions(repairStatuses), blankLabel: localText("All statuses", "Dhammaan xaaladaha") });
    if (repairStatuses.includes(params.get("status"))) status.control.value = params.get("status");
    if (!customer) toolbar.append(search.wrapper);
    toolbar.append(status.wrapper, button(localText("Show", "Muuji"), "button button-secondary", "submit"));
    const result = node("div", "table-region");
    panel.append(toolbar, result);
    let filters = { status: status.control.value };
    const load = async (page = 1) => {
        result.replaceChildren(loadingState(localText("Loading repairs…", "Dayactirka waa la soo rarayaa…")));
        try {
            const response = await apiRequest(`/repairs?${queryString({ ...filters, page, limit: pageSize })}`);
            const headers = [localText("Repair", "Dayactir")];
            if (!customer) headers.push(localText("Customer", "Macmiil"));
            headers.push(localText("Product", "Alaab"), localText("Claim", "Codsi"), localText("Status", "Xaalad"), localText("Opened", "La furay"), localText("Completed", "La dhammeeyey"));
            result.replaceChildren(
                table(headers, response.data.map((repair) => {
                    const row = [link(route("repairs", repair.id), referenceNumber("repair", repair.id))];
                    if (!customer) row.push(customerLink(user, repair));
                    row.push(productUnitCell(repair.product, repair.serialNumber, repair.imei), claimLink(user, repair.claimId), statusBadge(repair.status), formatDate(repair.openedAt), repair.completedAt ? formatDate(repair.completedAt) : "—");
                    return row;
                }), Object.values(filters).some(Boolean)
                    ? localText("No repairs match these filters.", "Dayactir u dhigma shaandhayntan lama helin.")
                    : customer ? localText("No repairs have been opened for your claims.", "Codsiyadaada dayactir looma furin.") : localText("No repairs have been opened yet.", "Weli dayactir lama furin.")),
                pagination(response.meta, (next) => void load(next))
            );
        } catch (error) {
            retryable(result, error, () => void load(page));
        }
    };
    toolbar.addEventListener("submit", (event) => {
        event.preventDefault();
        filters = { q: customer ? "" : search.control.value.trim(), status: status.control.value };
        void load(1);
    });
    await load(1);
}

function repairUpdateCard(repair, onUpdated) {
    const card = createCard(localText("Update repair", "Cusboonaysii dayactirka"), localText(
        "Choose the new status and keep the service notes up to date. Completed and cancelled repairs cannot be changed later.",
        "Dooro xaaladda cusub oo cusboonaysii qoraallada adeegga. Dayactir la dhammeeyey ama la joojiyey mar dambe lama beddeli karo."
    ));
    card.id = "repairUpdateCard";
    const next = repairTransitions[repair.status] ?? [];
    const status = createField({ label: localText("New status", "Xaaladda cusub"), name: "repairStatus", options: statusOptions([repair.status, ...next]) });
    status.control.querySelector('option[value=""]')?.remove();
    status.control.value = repair.status;
    const notes = createField({ label: localText("Service notes", "Qoraallada adeegga"), name: "repairNotes", rows: 4, maxLength: 10000, value: repair.notes ?? "", help: localText("Notes are visible to staff, managers and administrators only.", "Qoraalladu waxay u muuqdaan shaqaalaha, maareeyayaasha iyo maamulayaasha oo keliya.") });
    const error = node("div", "form-error-slot");
    const save = button(localText("Save update", "Kaydi cusboonaysiinta"), "button button-primary", "submit");
    const form = node("form", "module-form");
    form.id = "repairUpdateForm";
    form.append(formGrid(status, notes), error, save);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        const body = {};
        if (status.control.value !== repair.status) body.status = status.control.value;
        if (notes.control.value.trim() !== (repair.notes ?? "")) body.notes = notes.control.value.trim() || null;
        if (!Object.keys(body).length) {
            showToast(localText("Nothing has changed.", "Waxba isma beddelin."), "info");
            return;
        }
        if (body.status === "completed" || body.status === "cancelled") {
            const confirmed = await confirmDialog({
                title: body.status === "completed" ? localText("Mark the repair as completed?", "Ma u calaamadinaysaa dayactirka la dhammeeyey?") : localText("Cancel this repair?", "Ma joojinaysaa dayactirkan?"),
                message: localText("A completed or cancelled repair cannot be changed again. The claim can then be resolved.", "Dayactir la dhammeeyey ama la joojiyey mar dambe lama beddeli karo. Kadib codsiga waa la xallin karaa."),
                confirmLabel: body.status === "completed" ? localText("Mark completed", "U calaamadee la dhammeeyey") : localText("Cancel repair", "Jooji dayactirka"),
                danger: body.status === "cancelled"
            });
            if (!confirmed) return;
        }
        setBusy(save, true);
        try {
            await apiRequest(`/repairs/${repair.id}`, { method: "PATCH", body });
            showToast(localText("Repair updated.", "Dayactirka waa la cusboonaysiiyey."));
            onUpdated();
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(save, false);
        }
    });
    card.append(form);
    return card;
}

async function renderRepairDetails(content, id, user) {
    const panel = createCard("");
    content.append(panel);
    let repair;
    try {
        repair = await fetchData(`/repairs/${encodeURIComponent(id)}`);
    } catch (error) {
        appendError(panel, error);
        panel.append(backLink(route("repairs"), localText("Back to repairs", "Ku noqo dayactirka")));
        return;
    }
    const reload = () => {
        content.replaceChildren();
        void renderRepairDetails(content, id, user);
    };
    const heading = node("div", "record-header record-header-split");
    const copy = node("div");
    copy.append(node("h2", "module-card-title", localText(`Repair ${referenceNumber("repair", repair.id)}`, `Dayactir ${referenceNumber("repair", repair.id)}`)), node("p", "muted record-header-meta", localText(`Opened ${formatDateTime(repair.openedAt)}`, `La furay ${formatDateTime(repair.openedAt)}`)));
    heading.append(copy, statusBadge(repair.status));
    const entries = [];
    if (user.role !== "customer") entries.push([localText("Customer", "Macmiil"), customerLink(user, repair)]);
    entries.push(
        [localText("Claim", "Codsi"), claimLink(user, repair.claimId)],
        [localText("Claim status", "Xaaladda codsiga"), statusBadge(repair.claimStatus)],
        [localText("Warranty", "Dammaanad"), warrantyLink(user, repair.warrantyId)],
        [localText("Status", "Xaalad"), statusBadge(repair.status)],
        [localText("Completed", "La dhammeeyey"), repair.completedAt ? formatDateTime(repair.completedAt) : null]
    );
    if (user.role !== "customer") entries.push([localText("Service notes", "Qoraallada adeegga"), repair.notes]);
    const repairStep = repairNextStep(repair, user.role);
    panel.append(heading, repairProgress(repair), ...(repairStep ? [nextStepCallout(repairStep)] : []), productBox(repair.product, repair.serialNumber, repair.imei), detailGrid(entries), backLink(route("repairs"), localText("Back to repairs", "Ku noqo dayactirka")));
    const history = createCard(localText("Activity", "Hawlaha"));
    const events = repair.history ?? [];
    if (!events.length) history.append(node("p", "muted", localText("No activity has been recorded yet.", "Weli hawl lama diiwaangelin.")));
    else {
        const list = node("ol", "status-timeline");
        for (const entry of events) {
            const item = node("li", "status-timeline-item");
            const row = node("div", "status-timeline-heading");
            row.append(node("strong", "", entry.event === "opened" ? localText("Repair opened", "Dayactirka waa la furay") : localText("Repair updated", "Dayactirka waa la cusboonaysiiyey")), node("time", "muted", formatDateTime(entry.occurredAt)));
            item.append(row);
            list.append(item);
        }
        history.append(list);
    }
    content.append(history);
    const final = ["completed", "cancelled"].includes(repair.status);
    if (serviceRoles.includes(user.role)) {
        if (final) content.append(notice(localText("This repair is finished and can no longer be changed.", "Dayactirkan wuu dhammaaday mana la beddeli karo.")));
        else content.append(repairUpdateCard(repair, reload));
    } else if (user.role === "administrator") {
        content.append(notice(localText("Administrators can view repairs but not change them.", "Maamulayaashu way arki karaan dayactirka laakiin ma beddeli karaan.")));
    }
}

export async function renderRepairModule(root, id, user) {
    const content = createPage(root, localText("Repairs", "Dayactirka"), user.role === "customer"
        ? localText("Follow the repairs of your products.", "La soco dayactirka alaabtaada.")
        : localText("Follow repairs from opening to completion.", "La soco dayactirka laga bilaabo furitaanka ilaa dhammaystirka."));
    if (id) await renderRepairDetails(content, id, user);
    else await renderRepairList(content, user);
}

/* -------------------------------------------------------- replacements */

async function renderReplacementList(content, user) {
    const customer = user.role === "customer";
    const params = listParams();
    const description = {
        manager: localText("Approve or reject replacement requests, and follow those being completed.", "Oggolow ama diid codsiyada beddelka, oo la soco kuwa la dhammaystirayo."),
        staff: localText("Request replacements from approved claims and complete those a manager approved.", "Ka codso beddel codsiyada la oggolaaday oo dhammaystir kuwa maareeyuhu oggolaaday."),
        customer: localText("Replacement units issued for your claims.", "Qalabka beddelka ee loo bixiyey codsiyadaada."),
        administrator: localText("Read-only view of replacement requests.", "Muuqaal akhris keliya ah oo codsiyada beddelka.")
    }[user.role];
    const panel = createCard(customer ? localText("Your replacements", "Beddelkaaga") : localText("Replacement requests", "Codsiyada beddelka"), description);
    content.append(panel);
    if (!customer) panel.append(statusSummary("/replacements", replacementStatuses, "replacements", params.get("status")));
    const toolbar = preserveFilterState(node("form", "module-toolbar"));
    toolbar.id = "replacementFilterForm";
    toolbar.setAttribute("role", "search");
    const search = createField({ label: localText("Search", "Raadi"), name: "q", type: "search", placeholder: localText("Customer, product, serial number or IMEI", "Macmiil, alaab, lambarka taxanaha ama IMEI") });
    const status = createField({ label: localText("Status", "Xaalad"), name: "status", options: statusOptions(replacementStatuses), blankLabel: localText("All statuses", "Dhammaan xaaladaha") });
    if (replacementStatuses.includes(params.get("status"))) status.control.value = params.get("status");
    if (!customer) toolbar.append(search.wrapper);
    toolbar.append(status.wrapper, button(localText("Show", "Muuji"), "button button-secondary", "submit"));
    const result = node("div", "table-region");
    panel.append(toolbar, result);
    let filters = { status: status.control.value };
    const load = async (page = 1) => {
        result.replaceChildren(loadingState(localText("Loading replacements…", "Beddelka waa la soo rarayaa…")));
        try {
            const response = await apiRequest(`/replacements?${queryString({ ...filters, page, limit: pageSize })}`);
            const headers = [localText("Replacement", "Beddel")];
            if (!customer) headers.push(localText("Customer", "Macmiil"));
            headers.push(localText("Original unit", "Qalabka asalka"), localText("Claim", "Codsi"), localText("Status", "Xaalad"), localText("Requested", "La codsaday"));
            result.replaceChildren(
                table(headers, response.data.map((replacement) => {
                    const row = [link(route("replacements", replacement.id), referenceNumber("replacement", replacement.id))];
                    if (!customer) row.push(customerLink(user, replacement));
                    row.push(productUnitCell(replacement.product, replacement.originalSerialNumber, replacement.originalImei), claimLink(user, replacement.claimId), statusBadge(replacement.status), formatDate(replacement.createdAt));
                    return row;
                }), Object.values(filters).some(Boolean)
                    ? localText("No replacements match these filters.", "Beddel u dhigma shaandhayntan lama helin.")
                    : customer ? localText("No replacements have been requested for your claims.", "Codsiyadaada beddel looma codsan.") : localText("No replacement requests yet.", "Weli codsi beddel ma jiro.")),
                pagination(response.meta, (next) => void load(next))
            );
        } catch (error) {
            retryable(result, error, () => void load(page));
        }
    };
    toolbar.addEventListener("submit", (event) => {
        event.preventDefault();
        filters = { q: customer ? "" : search.control.value.trim(), status: status.control.value };
        void load(1);
    });
    await load(1);
}

function replacementDecisionCard(replacement, onUpdated) {
    const card = createCard(localText("Your decision", "Go'aankaaga"), localText(
        "Approve to let staff issue a new unit of the same model, or reject with a reason.",
        "Oggolow si shaqaaluhu u bixiyaan alaab cusub oo isla nooca ah, ama diid adigoo sabab qoraya."
    ));
    card.id = "replacementDecision";
    const reason = createField({ label: localText("Reason (required when rejecting)", "Sababta (waa khasab marka la diidayo)"), name: "replacementReason", rows: 3, maxLength: 5000 });
    const error = node("div", "form-error-slot");
    const approve = button(localText("Approve replacement", "Oggolow beddelka"), "button button-primary");
    const reject = button(localText("Reject replacement", "Diid beddelka"), "button button-danger");
    const actions = node("div", "module-actions");
    actions.append(approve, reject);
    card.append(reason.wrapper, error, actions);
    const decide = async (decision, control) => {
        error.replaceChildren();
        if (decision === "rejected" && !reason.control.value.trim()) {
            appendInlineError(error, localText("Enter the reason for rejecting this replacement.", "Geli sababta beddelkan loo diidayo."));
            reason.control.focus();
            return;
        }
        const reference = referenceNumber("replacement", replacement.id);
        const confirmed = await confirmDialog(decision === "approved"
            ? { title: localText("Approve this replacement?", "Ma oggolaanaysaa beddelkan?"), message: localText(`Staff will then complete ${reference} by issuing a new ${productName(replacement.product)}.`, `Kadib shaqaaluhu waxay dhammaystiri doonaan ${reference} iyagoo bixinaya ${productName(replacement.product)} cusub.`), confirmLabel: localText("Approve", "Oggolow") }
            : { title: localText("Reject this replacement?", "Ma diidaysaa beddelkan?"), message: localText(`${reference} will be rejected. The claim stays open so staff can arrange another solution.`, `${reference} waa la diidi doonaa. Codsigu wuu furnaan doonaa si shaqaaluhu u diyaariyaan xal kale.`), confirmLabel: localText("Reject", "Diid"), danger: true });
        if (!confirmed) return;
        setBusy(control, true);
        approve.disabled = true;
        reject.disabled = true;
        try {
            await apiRequest(`/replacements/${replacement.id}/decision`, { method: "POST", body: { decision, reason: reason.control.value.trim() || null } });
            showToast(decision === "approved" ? localText("Replacement approved.", "Beddelka waa la oggolaaday.") : localText("Replacement rejected.", "Beddelka waa la diiday."));
            onUpdated();
        } catch (requestError) {
            appendError(error, requestError);
            approve.disabled = false;
            reject.disabled = false;
            setBusy(control, false);
        }
    };
    approve.addEventListener("click", () => void decide("approved", approve));
    reject.addEventListener("click", () => void decide("rejected", reject));
    return card;
}

function finalizeCard(replacement, originalWarranty, content, openRepair = null, reload = async () => {}, onFinalized = async () => {}) {
    const remaining = replacement.approvalRemainingDays === null || replacement.approvalRemainingDays === undefined ? null : Number(replacement.approvalRemainingDays);
    const card = createCard(localText("Complete the replacement", "Dhammaystir beddelka"), remaining !== null
        ? localText(
            `Choose the new ${productName(replacement.product)} unit to give the customer. Its warranty keeps the ${countText(remaining, "day", "days")} of coverage left when the replacement was approved, counted from today, and a new QR code is created.`,
            `Dooro alaabta cusub ee ${productName(replacement.product)} ee macmiilka la siinayo. Dammaanaddiisu waxay haynaysaa ${countText(remaining, "maalin", "maalmood")} ee daboolista haray markii beddelka la oggolaaday, laga bilaabo maanta, koodh QR cusubna waa la abuurayaa.`
        )
        : localText(
            `Choose the new ${productName(replacement.product)} unit to give the customer. The remaining coverage moves to the new unit and a new QR code is created.`,
            `Dooro alaabta cusub ee ${productName(replacement.product)} ee macmiilka la siinayo. Daboolista haray waxay u wareegaysaa alaabta cusub, koodh QR cusubna waa la abuurayaa.`
        ));
    card.id = "replacementFinalizeCard";
    if (remaining === 0) {
        // Phase 5C: approved without coverage left; the API refuses completion.
        card.classList.add("is-blocked");
        card.append(coverageReviewWarning(replacement));
        return card;
    }
    const picker = itemPicker({
        productId: replacement.product.id,
        availability: "in_stock",
        legend: localText("Replacement unit (in stock)", "Alaabta beddelka (kayd ku jira)"),
        emptyText: localText("No unit of this model is in stock. Register a new unit on the product page first.", "Qalab noocan ah kayd kuma jiro. Marka hore qalab cusub ka diiwaangeli bogga alaabta.")
    });
    const addUnit = node("p", "field-help");
    addUnit.append(link(`${route("products", replacement.product.id)}`, localText("Register a unit for this product", "Qalab u diiwaangeli alaabtan")));
    const error = node("div", "form-error-slot");
    error.id = "replacementFinalizeError";
    const submit = button(localText("Complete replacement", "Dhammaystir beddelka"), "button button-primary");
    if (openRepair) {
        // Phase 5B: the API refuses finalization while a repair of the claim is
        // open (it would resolve the claim with unfinished work). The repair is
        // never closed for the user; staff finish or cancel it on its own page.
        card.classList.add("is-blocked");
        const warning = openRepairWarning(openRepair);
        const actions = node("div", "module-actions");
        const recheck = button(localText("Check again", "Mar kale hubi"), "button button-secondary");
        recheck.addEventListener("click", () => void reload("#replacementFinalizeCard .notice-banner"));
        actions.append(link(route("repairs", openRepair.id), localText("Open the repair", "Fur dayactirka"), "button button-primary"), recheck);
        card.append(warning, actions);
        return card;
    }
    card.append(picker.element, addUnit, error, submit);
    let submitting = false;
    submit.addEventListener("click", async () => {
        if (submitting) return;
        error.replaceChildren();
        if (!picker.validate(localText("Choose the unit to give the customer.", "Dooro qalabka macmiilka la siinayo."))) return;
        const unit = picker.value;
        const confirmed = await confirmDialog({
            title: localText("Complete this replacement?", "Ma dhammaystiraysaa beddelkan?"),
            message: localText(
                `${itemDescription(unit)} will be issued to ${replacement.customerName}. Warranty ${referenceNumber("warranty", replacement.warrantyId)} will be marked as transferred, and ${remaining !== null ? `the ${countText(remaining, "day", "days")} of coverage left at approval` : `its remaining coverage${originalWarranty ? ` (until ${formatDate(originalWarranty.expiresOn)})` : ""}`} move to a new warranty for this unit. This cannot be undone.`,
                `${itemDescription(unit)} waxaa la siin doonaa ${replacement.customerName}. Dammaanadda ${referenceNumber("warranty", replacement.warrantyId)} waxaa loo calaamadin doonaa la wareejiyey, ${remaining !== null ? `${countText(remaining, "maalin", "maalmood")} ee daboolista haray markii la oggolaaday` : `daboolisteeda haray${originalWarranty ? ` (ilaa ${formatDate(originalWarranty.expiresOn)})` : ""}`} waxay u wareegayaan dammaanad cusub oo qalabkan ah. Tan dib looma celin karo.`
            ),
            confirmLabel: localText("Complete replacement", "Dhammaystir beddelka")
        });
        if (!confirmed) return;
        submitting = true;
        setBusy(submit, true, localText("Completing…", "Waa la dhammaystirayaa…"));
        try {
            const response = await apiRequest(`/replacements/${replacement.id}/finalize`, { method: "POST", body: { replacementProductItemId: Number(unit.id) } });
            const transfer = response.data.transfer ?? {};
            const result = createCard(localText("Replacement completed", "Beddelka waa la dhammaystiray"));
            result.classList.add("registration-result");
            const reference = referenceNumber("warranty", transfer.replacementWarrantyId);
            result.append(
                // Phase 5C: the API never creates an already-expired warranty; the
                // coverage left at approval is kept, so a delay extends the end date.
                node("p", "inline-success", localText(`New warranty ${reference} is active for ${replacement.customerName}.`, `Dammaanadda cusub ${reference} waa u shaqaynaysaa ${replacement.customerName}.`)),
                ...(Number(transfer.extensionDays) > 0 ? [notice(localText(
                    `The replacement was issued ${countText(transfer.extensionDays, "day", "days")} after approval, so the new warranty ends ${countText(transfer.extensionDays, "day", "days")} later than the original (${formatDate(transfer.originalExpiresOn)}). The customer keeps the coverage left at approval.`,
                    `Beddelka waxaa la bixiyey ${countText(transfer.extensionDays, "maalin", "maalmood")} kadib oggolaanshaha, sidaas darteed dammaanadda cusub waxay dhammaanaysaa ${countText(transfer.extensionDays, "maalin", "maalmood")} ka dib tii hore (${formatDate(transfer.originalExpiresOn)}). Macmiilku wuxuu haystaa daboolistii haray markii la oggolaaday.`
                ))] : []),
                detailGrid([
                    [localText("New unit", "Alaabta cusub"), itemDescription(unit)],
                    [localText("New warranty", "Dammaanadda cusub"), transfer.replacementWarrantyId ? link(route("warranty-lookup", transfer.replacementWarrantyId), reference) : null],
                    [localText("Original warranty", "Dammaanaddii hore"), link(route("warranty-lookup", transfer.originalWarrantyId ?? replacement.warrantyId), referenceNumber("warranty", transfer.originalWarrantyId ?? replacement.warrantyId))],
                    [localText("Coverage starts", "Dammaanaddu waxay bilaabataa"), formatDate(transfer.coverageStart)],
                    [localText("Coverage ends", "Dammaanaddu waxay dhammaanaysaa"), formatDate(transfer.expiresOn)],
                    [localText("Remaining coverage", "Daboolista haray"), transfer.coverageDurationDays ? localText(countText(transfer.coverageDurationDays, "day", "days"), countText(transfer.coverageDurationDays, "maalin", "maalmood")) : null]
                ])
            );
            if (transfer.qr) result.append(createQrPanel({ verificationUrl: transfer.qr.verificationUrl, token: transfer.qr.opaqueToken, reference, heading: localText("QR code for the replacement unit", "Koodhka QR ee qalabka beddelka") }));
            card.replaceWith(result);
            // Bring the summary above up to date (status, next step, issued unit,
            // new warranty) without reloading the page: the QR code in the result
            // card is shown only this once.
            await onFinalized(response.data);
            result.scrollIntoView({ block: "start", behavior: "smooth" });
            showToast(localText("Replacement completed.", "Beddelka waa la dhammaystiray."));
        } catch (requestError) {
            if (requestError?.code === "OPEN_REPAIR_EXISTS") {
                // A repair was opened after this page loaded: reload so the next
                // step and the blocked completion card both name it.
                showToast(errorMessage(requestError, t), "error");
                await reload("#replacementFinalizeCard .notice-banner");
                return;
            }
            appendError(error, requestError);
            setBusy(submit, false);
            submitting = false;
        }
    });
    return card;
}

/** Warning shown instead of the completion form while a repair of the claim is open. */
function openRepairWarning(openRepair) {
    const repair = referenceNumber("repair", openRepair.id);
    const status = openRepair.status === "in_progress" ? localText("in progress", "socda") : localText("requested", "la codsaday");
    const warning = notice(localText(
        `Repair ${repair} on this claim is still open (${status}). Completing the replacement resolves the claim, so the repair must be completed or cancelled first. Nothing has been changed.`,
        `Dayactirka ${repair} ee codsigan weli wuu furan yahay (${status}). Dhammaystirka beddelku wuxuu xalliyaa codsiga, sidaas darteed dayactirka waa in marka hore la dhammeeyaa ama la joojiyaa. Waxba lama beddelin.`
    ), "warning");
    warning.setAttribute("role", "alert");
    warning.tabIndex = -1;
    return warning;
}

async function renderReplacementDetails(content, id, user) {
    const panel = createCard("");
    content.append(panel);
    let replacement;
    try {
        replacement = await fetchData(`/replacements/${encodeURIComponent(id)}`);
    } catch (error) {
        appendError(panel, error);
        panel.append(backLink(route("replacements"), localText("Back to replacements", "Ku noqo beddelka")));
        return;
    }
    const reload = async (focusSelector = "") => {
        content.replaceChildren();
        await renderReplacementDetails(content, id, user);
        if (focusSelector) content.querySelector(focusSelector)?.focus();
    };
    // Staff and managers need to know about an open repair on the claim before
    // the next step is chosen: finalization is refused until it is closed.
    let openRepair = null;
    if (replacement.status === "approved" && ["staff", "manager"].includes(user.role)) {
        try {
            const claim = await fetchData(`/claims/${replacement.claimId}`);
            openRepair = (claim.repairs ?? []).find((repair) => ["requested", "in_progress"].includes(repair.status)) ?? null;
        } catch {
            openRepair = null;
        }
    }
    /** Fills the summary card; returns the next step shown in it (or null). */
    const fillSummary = (replacement, openRepair) => {
        const heading = node("div", "record-header record-header-split");
        const copy = node("div");
        copy.append(node("h2", "module-card-title", localText(`Replacement ${referenceNumber("replacement", replacement.id)}`, `Beddel ${referenceNumber("replacement", replacement.id)}`)), node("p", "muted record-header-meta", localText(`Requested ${formatDateTime(replacement.createdAt)}`, `La codsaday ${formatDateTime(replacement.createdAt)}`)));
        heading.append(copy, statusBadge(replacement.status));
        const entries = [];
        if (user.role !== "customer") entries.push([localText("Customer", "Macmiil"), customerLink(user, replacement)]);
        entries.push(
            [localText("Claim", "Codsi"), claimLink(user, replacement.claimId)],
            [localText("Original warranty", "Dammaanaddii hore"), warrantyLink(user, replacement.warrantyId)],
            [localText("Status", "Xaalad"), statusBadge(replacement.status)],
            [localText("Decision date", "Taariikhda go'aanka"), replacement.decisionAt ? formatDateTime(replacement.decisionAt) : null],
            [localText("Decision reason", "Sababta go'aanka"), replacement.decisionReason],
            [localText("Coverage left at approval", "Daboolista haray markii la oggolaaday"), approvalCoverageText(replacement)],
            [localText("New warranty", "Dammaanadda cusub"), warrantyLink(user, replacement.replacementWarrantyId)],
            [localText("Completed", "La dhammaystiray"), replacement.finalizedAt ? formatDateTime(replacement.finalizedAt) : null]
        );
        // Original and replacement unit side by side (the replacement is always the same model).
        const units = node("div", "unit-compare");
        const original = node("div", "unit-compare-item");
        original.append(node("span", "unit-compare-label", localText("Original unit", "Qalabka asalka")), productBox(replacement.product, replacement.originalSerialNumber, replacement.originalImei));
        const issued = node("div", `unit-compare-item${replacement.replacementProductItemId ? " is-issued" : " is-waiting"}`);
        issued.append(node("span", "unit-compare-label", localText("Replacement unit", "Alaabta beddelka")));
        if (replacement.replacementProductItemId) issued.append(productBox(replacement.product, replacement.replacementSerialNumber, replacement.replacementImei));
        else issued.append(node("p", "muted unit-compare-empty", replacement.status === "rejected"
            ? localText("No unit will be issued for this request.", "Codsigan qalab looma bixin doono.")
            : localText("Chosen from stock when staff complete the replacement.", "Waxaa laga doortaa kaydka marka shaqaaluhu dhammaystiraan beddelka.")));
        units.append(original, issued);
        const replacementStep = replacementNextStep(replacement, user.role, openRepair);
        const review = replacement.status === "approved" && Number(replacement.approvalRemainingDays) === 0 && replacement.approvedOn && user.role !== "customer"
            ? [coverageReviewWarning(replacement)] : [];
        panel.replaceChildren(heading, replacementProgress(replacement), ...review, ...(replacementStep ? [nextStepCallout(replacementStep)] : []), units, detailGrid(entries), backLink(route("replacements"), localText("Back to replacements", "Ku noqo beddelka")));
        return replacementStep;
    };
    const replacementStep = fillSummary(replacement, openRepair);
    // After a successful completion: refresh only the summary (the result
    // card below holds a QR code that is shown just this once).
    const refreshAfterFinalize = async (finalized) => {
        let fresh;
        try {
            fresh = await fetchData(`/replacements/${encodeURIComponent(id)}`);
        } catch {
            fresh = { ...replacement, ...finalized };
        }
        fillSummary(fresh, null);
    };

    const explanations = {
        pending: {
            staff: localText("Waiting for a manager to approve or reject this request.", "Waxaa la sugayaa maareeye inuu oggolaado ama diido codsigan."),
            customer: localText("A manager is reviewing the replacement for your product.", "Maareeye ayaa dib u eegaya beddelka alaabtaada."),
            administrator: localText("Managers decide replacement requests. Administrators have read-only access.", "Maareeyayaasha ayaa go'aamiya codsiyada beddelka. Maamulayaashu waxay leeyihiin akhris keliya.")
        },
        approved: {
            manager: localText("Approved. Staff complete the replacement by issuing a unit from stock.", "La oggolaaday. Shaqaaluhu waxay dhammaystiraan beddelka iyagoo bixinaya qalab kaydka ku jira."),
            customer: localText("Your replacement was approved. The store will contact you when the new unit is ready.", "Beddelkaaga waa la oggolaaday. Dukaanku wuu kula soo xiriiri doonaa marka alaabta cusub diyaar noqoto."),
            administrator: localText("Approved and waiting for staff to complete it.", "La oggolaaday wuxuuna sugayaa in shaqaaluhu dhammaystiraan.")
        },
        rejected: {
            all: localText("This replacement was rejected. The reason is shown above.", "Beddelkan waa la diiday. Sababta kor ayaa lagu muujiyey.")
        },
        finalized: {
            all: localText("The replacement is complete. The new unit carries the remaining coverage of the original warranty.", "Beddelku wuu dhammaystirmay. Alaabta cusub waxay sidaa daboolista haray ee dammaanaddii hore.")
        }
    };
    if (replacement.status === "pending" && user.role === "manager") {
        content.append(replacementDecisionCard(replacement, reload));
    } else if (replacement.status === "approved" && user.role === "staff") {
        let originalWarranty = null;
        try {
            originalWarranty = await fetchData(`/warranties/${replacement.warrantyId}`);
        } catch {
            originalWarranty = null;
        }
        content.append(finalizeCard(replacement, originalWarranty, content, openRepair, reload, refreshAfterFinalize));
    } else if (!replacementStep) {
        const text = explanations[replacement.status]?.[user.role] ?? explanations[replacement.status]?.all;
        if (text) content.append(notice(text));
    }
}

export async function renderReplacementModule(root, id, user) {
    const content = createPage(root, localText("Replacements", "Beddelka"), user.role === "customer"
        ? localText("Follow replacement units issued for your claims.", "La soco qalabka beddelka ee loo bixiyey codsiyadaada.")
        : localText("Replacement requests, approvals and completed exchanges.", "Codsiyada beddelka, oggolaanshaha iyo isweydaarsiga la dhammaystiray."));
    if (id) await renderReplacementDetails(content, id, user);
    else await renderReplacementList(content, user);
}

export { errorMessage };
