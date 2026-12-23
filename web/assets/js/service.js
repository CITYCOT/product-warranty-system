import { apiRequest, errorMessage } from "./api.js";
import { formatDate, formatDateTime, formatImei, parseReference, productName, referenceNumber } from "./format.js";
import { t } from "./i18n.js";
import {
    appendError,
    appendSuccess,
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
    table
} from "./module-ui.js";
import { confirmDialog, showToast } from "./ui.js";

const pageSize = 25;
const claimStatuses = ["submitted", "approved", "rejected", "in_repair", "resolved", "closed"];
const openClaimStatuses = ["submitted", "approved", "in_repair"];
const repairStatuses = ["requested", "in_progress", "completed", "cancelled"];
const serviceRoles = ["staff", "manager"];
// Phase 2 policy: staff request and finalize replacements; managers decide them.
const replacementOperatorRoles = ["staff"];

function statusOptions(values) {
    return values.map((value) => ({ value, label: t(`status.${value}`) }));
}

function warrantyLink(user, warrantyId) {
    return link(route(user.role === "customer" ? "my-warranties" : "warranty-lookup", warrantyId), referenceNumber("warranty", warrantyId));
}

function claimLink(user, claimId) {
    return link(route(user.role === "customer" ? "claim-tracking" : "claims", claimId), referenceNumber("claim", claimId));
}

function truncate(text, length = 90) {
    const value = String(text ?? "").trim();
    return value.length > length ? `${value.slice(0, length - 1)}…` : value;
}

/** Warranty IDs that already have an open claim; best effort, never blocks the form. */
async function warrantiesWithOpenClaims() {
    const responses = await Promise.allSettled(openClaimStatuses.map((status) => apiRequest(`/claims?${queryString({ status, limit: 100 })}`)));
    const ids = new Set();
    for (const response of responses) {
        if (response.status !== "fulfilled") continue;
        for (const claim of response.value.data ?? []) ids.add(String(claim.warrantyId));
    }
    return ids;
}

function claimCreateForm(user) {
    const details = node("details", "module-disclosure");
    details.open = true;
    details.append(node("summary", "", localText("Submit a new claim", "Gudbi codsi cusub")));
    const panel = createCard("", user.role === "customer"
        ? localText("Choose the product with the problem and describe what happened. Our service team will review your claim.", "Dooro alaabta dhibaatada leh oo sharax waxa dhacay. Kooxda adeeggu waxay dib u eegi doontaa codsigaaga.")
        : localText("Record a claim on behalf of a customer. Only active warranties without an open claim can be selected.", "Diiwaangeli codsi macmiil dartiis. Waxaa la dooran karaa oo keliya dammaanadaha shaqaynaya ee aan lahayn codsi furan."));
    const warranty = createField({
        label: localText("Product under warranty", "Alaabta dammaanadda leh"),
        name: "warrantyId",
        required: true,
        options: [],
        blankLabel: localText("Choose a product", "Dooro alaab")
    });
    const loading = node("p", "muted", localText("Loading your warranties…", "Dammaanadaha waa la soo rarayaa…"));
    const description = createField({
        label: localText("Describe the problem", "Sharax dhibaatada"),
        name: "description",
        required: true,
        maxLength: 10000,
        rows: 5,
        placeholder: localText("For example: the phone switches off by itself when the battery is above 50%.", "Tusaale: taleefanku wuu is-damiyaa marka baytarigu ka badan yahay 50%."),
        help: localText("Include when the problem started and what you have already tried.", "Ku dar goorta ay dhibaatadu bilaabatay iyo waxa aad horey u isku dayday.")
    });
    const form = node("form", "module-form");
    form.id = "claimCreateForm";
    form.append(warranty.wrapper, description.wrapper);
    const error = node("div", "form-error-slot");
    const submit = button(localText("Submit claim", "Gudbi codsiga"), "button button-primary", "submit");
    submit.disabled = true;
    form.append(error, submit);
    panel.append(loading, form);
    details.append(panel);
    const requestedWarranty = parseReference(new URLSearchParams(window.location.search).get("warranty"));
    const loadWarranties = async () => {
        try {
            const [response, openIds] = await Promise.all([
                apiRequest("/warranties?limit=100"),
                warrantiesWithOpenClaims()
            ]);
            const eligible = response.data.filter((item) => item.status === "active" && !openIds.has(String(item.id)));
            for (const item of eligible) {
                const identifierText = item.imei ? `IMEI ${formatImei(item.imei)}` : item.serialNumber ? `S/N ${item.serialNumber}` : "";
                const parts = [referenceNumber("warranty", item.id), productName(item)];
                if (user.role !== "customer" && item.customerName) parts.push(item.customerName);
                if (identifierText) parts.push(identifierText);
                parts.push(localText(`covered until ${formatDate(item.expiresOn)}`, `daboolan ilaa ${formatDate(item.expiresOn)}`));
                const option = node("option", "", parts.join(" · "));
                option.value = String(item.id);
                warranty.control.append(option);
            }
            loading.remove();
            if (eligible.length === 0) {
                panel.insertBefore(node("p", "notice-banner notice-neutral", user.role === "customer"
                    ? localText("You have no active warranties available for a new claim. Products whose coverage has ended, or that already have an open claim, are not listed.", "Ma lihid dammaanad shaqaynaysa oo codsi cusub loo gudbin karo. Alaabta daboolistoodu dhammaatay ama leh codsi furan halkan kuma jiraan.")
                    : localText("No active warranties are available for a new claim on this page.", "Boggan kuma jiraan dammaanado shaqaynaya oo codsi cusub loo gudbin karo.")), form);
                return;
            }
            submit.disabled = false;
            if (requestedWarranty && eligible.some((item) => String(item.id) === requestedWarranty)) {
                warranty.control.value = requestedWarranty;
            }
            const excluded = response.data.length - eligible.length;
            if (excluded > 0) {
                form.insertBefore(node("p", "field-help", localText(
                    `${excluded} product(s) are not listed because their coverage has ended or they already have an open claim.`,
                    `${excluded} alaab ah halkan kuma jiraan sababtoo ah daboolistoodu way dhammaatay ama waxay leeyihiin codsi furan.`
                )), description.wrapper);
            }
        } catch (loadError) {
            loading.remove();
            appendError(panel, loadError);
        }
    };
    void loadWarranties();
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        if (!form.reportValidity()) return;
        setBusy(submit, true, localText("Submitting…", "Waa la gudbinayaa…"));
        try {
            const response = await apiRequest(`/warranties/${encodeURIComponent(warranty.control.value)}/claims`, {
                method: "POST",
                body: { description: description.control.value.trim() }
            });
            showToast(localText(`Claim ${referenceNumber("claim", response.data.id)} submitted.`, `Codsiga ${referenceNumber("claim", response.data.id)} waa la gudbiyey.`));
            window.location.assign(route(user.role === "customer" ? "claim-tracking" : "claims", response.data.id));
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(submit, false);
        }
    });
    return details;
}

async function renderClaimList(content, module, user) {
    const customer = module === "claim-tracking";
    const panel = createCard(customer ? localText("Your claims", "Codsiyadaada") : localText("Claims", "Codsiyada"), customer
        ? localText("Follow the progress of every claim you have submitted.", "La soco horumarka codsi kasta oo aad gudbisay.")
        : localText("Review incoming claims and follow them through repair or replacement.", "Dib u eeg codsiyada soo galay oo la soco ilaa dayactir ama beddel."));
    content.append(panel);
    const toolbar = preserveFilterState(node("form", "module-toolbar"));
    const status = createField({
        label: localText("Status", "Xaalad"),
        name: "status",
        options: statusOptions(claimStatuses),
        blankLabel: localText("All statuses", "Dhammaan xaaladaha")
    });
    const submit = button(localText("Show", "Muuji"), "button button-secondary", "submit");
    toolbar.append(status.wrapper, submit);
    const result = node("div", "table-region");
    panel.append(toolbar, result);
    // Claims are submitted by customers (own warranties) and staff only.
    if (!customer && user.role === "staff") content.append(claimCreateForm(user));
    let activeStatus = "";
    const load = async (page = 1) => {
        result.replaceChildren(node("p", "muted", localText("Loading claims…", "Codsiyada waa la soo rarayaa…")));
        try {
            const response = await apiRequest(`/claims?${queryString({ status: activeStatus, page, limit: pageSize })}`);
            result.replaceChildren(
                table(
                    [localText("Claim", "Codsi"), localText("Warranty", "Dammaanad"), localText("Problem", "Dhibaatada"), localText("Status", "Xaalad"), localText("Submitted", "La gudbiyey"), ""],
                    response.data.map((claim) => [
                        claimLink(user, claim.id),
                        warrantyLink(user, claim.warrantyId),
                        node("span", "table-text-clamp", truncate(claim.description)),
                        statusBadge(claim.status),
                        formatDate(claim.createdAt),
                        link(route(customer ? "claim-tracking" : "claims", claim.id), localText("Open", "Fur"))
                    ]),
                    activeStatus
                        ? localText("No claims have this status.", "Ma jiraan codsiyo xaaladdan leh.")
                        : customer
                            ? localText("You have not submitted any claims.", "Weli wax codsi ah ma aadan gudbin.")
                            : localText("No claims have been submitted yet.", "Weli codsi lama gudbin.")
                ),
                pagination(response.meta, (nextPage) => void load(nextPage))
            );
        } catch (error) {
            result.replaceChildren();
            appendError(result, error);
            const retry = button(localText("Try again", "Mar kale isku day"));
            retry.addEventListener("click", () => void load(page));
            result.append(retry);
        }
    };
    toolbar.addEventListener("submit", (event) => {
        event.preventDefault();
        activeStatus = status.control.value;
        void load(1);
    });
    await load(1);
}

function decisionForm(claim, user, onUpdated) {
    if (claim.status !== "submitted" || !serviceRoles.includes(user.role)) return null;
    const card = createCard(localText("Review this claim", "Dib u eeg codsigan"), localText(
        "Approve the claim to arrange a repair or replacement, or reject it with a reason the customer will see.",
        "Oggolow codsiga si loo diyaariyo dayactir ama beddel, ama diid adigoo qoraya sabab macmiilku arki doono."
    ));
    const reason = createField({
        label: localText("Reason (required when rejecting)", "Sababta (waa khasab marka la diidayo)"),
        name: "reason",
        maxLength: 5000,
        rows: 3
    });
    const error = node("div", "form-error-slot");
    const approve = button(localText("Approve claim", "Oggolow codsiga"), "button button-primary");
    const reject = button(localText("Reject claim", "Diid codsiga"), "button button-danger");
    const actions = node("div", "module-actions");
    actions.append(approve, reject);
    card.append(reason.wrapper, error, actions);
    const decide = async (decision, control) => {
        error.replaceChildren();
        if (decision === "rejected" && !reason.control.value.trim()) {
            reason.control.setCustomValidity(localText("Enter the reason for rejecting this claim.", "Geli sababta codsigan loo diidayo."));
            reason.control.reportValidity();
            reason.control.setCustomValidity("");
            return;
        }
        const reference = referenceNumber("claim", claim.id);
        const confirmed = await confirmDialog(decision === "approved"
            ? {
                title: localText("Approve this claim?", "Ma oggolaanaysaa codsigan?"),
                message: localText(`${reference} will be approved and can then be sent for repair or replacement.`, `${reference} waa la oggolaan doonaa, kadibna waxaa loo diri karaa dayactir ama beddel.`),
                confirmLabel: localText("Approve claim", "Oggolow codsiga")
            }
            : {
                title: localText("Reject this claim?", "Ma diidaysaa codsigan?"),
                message: localText(`${reference} will be rejected. The customer will see the reason you entered.`, `${reference} waa la diidi doonaa. Macmiilku wuxuu arki doonaa sababta aad qortay.`),
                confirmLabel: localText("Reject claim", "Diid codsiga"),
                danger: true
            });
        if (!confirmed) return;
        setBusy(control, true);
        approve.disabled = true;
        reject.disabled = true;
        try {
            await apiRequest(`/claims/${claim.id}/decision`, {
                method: "POST",
                body: { decision, reason: reason.control.value.trim() || null }
            });
            showToast(decision === "approved"
                ? localText("Claim approved.", "Codsiga waa la oggolaaday.")
                : localText("Claim rejected.", "Codsiga waa la diiday."));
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

function repairSummary(repair, user) {
    return detailGrid([
        [localText("Repair number", "Lambarka dayactirka"), referenceNumber("repair", repair.id)],
        [localText("Claim", "Codsi"), claimLink(user, repair.claimId)],
        [localText("Status", "Xaalad"), statusBadge(repair.status)],
        [localText("Opened", "La furay"), formatDateTime(repair.openedAt)],
        [localText("Completed", "La dhammeeyey"), formatDateTime(repair.completedAt)],
        [localText("Notes", "Qoraallo"), repair.notes]
    ]);
}

function replacementSummary(replacement, user) {
    const entries = [
        [localText("Replacement number", "Lambarka beddelka"), referenceNumber("replacement", replacement.id)],
        [localText("Claim", "Codsi"), claimLink(user, replacement.claimId)],
        [localText("Status", "Xaalad"), statusBadge(replacement.status)],
        [localText("Requested", "La codsaday"), formatDateTime(replacement.createdAt)]
    ];
    if (replacement.decisionAt) entries.push([localText("Decision date", "Taariikhda go'aanka"), formatDateTime(replacement.decisionAt)]);
    if (replacement.decisionReason) entries.push([localText("Decision reason", "Sababta go'aanka"), replacement.decisionReason]);
    if (replacement.replacementProductItemId) {
        const unit = [replacement.replacementImei ? `IMEI ${formatImei(replacement.replacementImei)}` : "", replacement.replacementSerialNumber ? `S/N ${replacement.replacementSerialNumber}` : ""].filter(Boolean).join(" · ");
        entries.push([localText("Replacement unit", "Unugga beddelka"), unit || referenceNumber("item", replacement.replacementProductItemId)]);
    }
    if (replacement.finalizedAt) entries.push([localText("Completed", "La dhammaystiray"), formatDateTime(replacement.finalizedAt)]);
    return detailGrid(entries);
}

function repairCreateForm(claim, user) {
    const details = node("details", "module-disclosure");
    details.append(node("summary", "", localText("Open a repair", "Fur dayactir")));
    const card = createCard("", localText(
        "Opening a repair moves the claim to “In repair” so the customer can see that work has started.",
        "Furitaanka dayactirku wuxuu codsiga u wareejiyaa “Dayactir ku jira” si macmiilku u arko in shaqadu bilaabatay."
    ));
    const status = createField({ label: localText("Starting status", "Xaaladda bilowga"), name: "status", options: statusOptions(["requested", "in_progress"]), required: true });
    status.control.value = "requested";
    const notes = createField({ label: localText("Notes for the service team", "Qoraallo kooxda adeegga"), name: "notes", rows: 3, maxLength: 10000 });
    const error = node("div", "form-error-slot");
    const result = node("div", "form-result-slot");
    const submit = button(localText("Open repair", "Fur dayactirka"), "button button-primary", "submit");
    const form = node("form", "module-form");
    form.id = "repairCreateForm";
    form.append(formGrid(status, notes), error, submit, result);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        result.replaceChildren();
        if (!form.reportValidity()) return;
        setBusy(submit, true);
        try {
            const response = await apiRequest(`/claims/${claim.id}/repairs`, {
                method: "POST",
                body: { status: status.control.value, notes: notes.control.value.trim() || null }
            });
            appendSuccess(result, localText(
                `Repair ${referenceNumber("repair", response.data.id)} opened. Keep this number to update the repair.`,
                `Dayactirka ${referenceNumber("repair", response.data.id)} waa la furay. Hayso lambarkan si aad u cusboonaysiiso dayactirka.`
            ));
            result.append(repairSummary(response.data, user));
            const actions = node("div", "module-actions");
            actions.append(link(route("repairs", response.data.id), localText("Update this repair", "Cusboonaysii dayactirkan"), "button button-secondary"));
            result.append(actions);
            submit.disabled = true;
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(submit, false);
            return;
        }
        setBusy(submit, false);
        submit.disabled = true;
    });
    card.append(form);
    details.append(card);
    return details;
}

function replacementRequestForm(claim, user) {
    const details = node("details", "module-disclosure");
    details.append(node("summary", "", localText("Request a replacement", "Codso beddel")));
    const card = createCard("", localText(
        "A manager must approve the request. Once approved, staff complete it by issuing an unused unit of the same model.",
        "Maareeye ayaa oggolaanaya codsiga. Marka la oggolaado, shaqaaluhu waxay ku dhammaystiraan iyagoo bixinaya unug aan la isticmaalin oo isla nooca ah."
    ));
    const error = node("div", "form-error-slot");
    const result = node("div", "form-result-slot");
    const submit = button(localText("Request replacement", "Codso beddel"), "button button-primary");
    submit.addEventListener("click", async () => {
        error.replaceChildren();
        result.replaceChildren();
        const confirmed = await confirmDialog({
            title: localText("Request a replacement?", "Ma codsanaysaa beddel?"),
            message: localText(`A replacement request for ${referenceNumber("claim", claim.id)} will be sent to a manager for approval.`, `Codsi beddel oo loogu talagalay ${referenceNumber("claim", claim.id)} ayaa loo diri doonaa maareeye si uu u oggolaado.`),
            confirmLabel: localText("Send request", "Dir codsiga")
        });
        if (!confirmed) return;
        setBusy(submit, true);
        try {
            const response = await apiRequest(`/claims/${claim.id}/replacements`, { method: "POST", body: {} });
            appendSuccess(result, localText(
                `Replacement request ${referenceNumber("replacement", response.data.id)} sent for manager approval.`,
                `Codsiga beddelka ${referenceNumber("replacement", response.data.id)} waxaa loo diray maareeye si uu u oggolaado.`
            ));
            result.append(replacementSummary(response.data, user));
            setBusy(submit, false);
            submit.disabled = true;
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(submit, false);
        }
    });
    card.append(error, submit, result);
    details.append(card);
    return details;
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

async function renderClaimDetails(content, id, user) {
    const panel = createCard("");
    content.append(panel);
    try {
        const claim = await fetchData(`/claims/${encodeURIComponent(id)}`);
        const heading = node("div", "record-header");
        const copy = node("div");
        copy.append(
            node("h2", "module-card-title", localText(`Claim ${referenceNumber("claim", claim.id)}`, `Codsi ${referenceNumber("claim", claim.id)}`)),
            node("p", "muted record-header-meta", localText(`Submitted ${formatDateTime(claim.createdAt)}`, `La gudbiyey ${formatDateTime(claim.createdAt)}`))
        );
        heading.append(copy, statusBadge(claim.status));
        heading.classList.add("record-header-split");
        const description = node("p", "claim-description", claim.description);
        panel.append(heading, detailGrid([
            [localText("Warranty", "Dammaanad"), warrantyLink(user, claim.warrantyId)],
            [localText("Current status", "Xaaladda hadda"), statusBadge(claim.status)],
            [localText("Last updated", "La cusboonaysiiyey"), formatDateTime(claim.updatedAt)]
        ]), node("h3", "detail-subheading", localText("Problem description", "Sharaxaadda dhibaatada")), description);
        const actions = node("div", "module-actions");
        actions.append(link(route(user.role === "customer" ? "claim-tracking" : "claims"), localText("Back to claims", "Ku noqo codsiyada"), "button button-secondary"));
        panel.append(actions);
        const historyPanel = createCard(localText("Progress", "Horumarka"));
        historyPanel.append(historyTimeline(claim.history ?? []));
        content.append(historyPanel);
        const decision = decisionForm(claim, user, () => window.location.reload());
        if (decision) content.append(decision);
        if (serviceRoles.includes(user.role) && ["approved", "in_repair"].includes(claim.status)) {
            content.append(repairCreateForm(claim, user));
            if (replacementOperatorRoles.includes(user.role)) content.append(replacementRequestForm(claim, user));
        }
    } catch (error) {
        appendError(panel, error);
        const actions = node("div", "module-actions");
        actions.append(link(route(user.role === "customer" ? "claim-tracking" : "claims"), localText("Back to claims", "Ku noqo codsiyada"), "button button-secondary"));
        panel.append(actions);
    }
}

export async function renderClaimModule(root, module, id, user) {
    const title = module === "claim-tracking" ? localText("Claim tracking", "La socodka codsiga")
        : module === "submit-claim" ? localText("Submit a claim", "Gudbi codsi")
            : localText("Claims and service", "Codsiyada iyo adeegga");
    const description = module === "claim-tracking"
        ? localText("See where each of your claims stands.", "Arag halka uu marayo codsi kasta oo aad leedahay.")
        : module === "submit-claim"
            ? localText("Report a problem with a product that is under warranty.", "Soo sheeg dhibaato ku jirta alaab dammaanad leh.")
            : localText("Review claims, record decisions and arrange repairs or replacements.", "Dib u eeg codsiyada, diiwaangeli go'aannada oo diyaari dayactir ama beddel.");
    const content = createPage(root, title, description);
    if (id) {
        await renderClaimDetails(content, id, user);
        return;
    }
    if (module === "submit-claim") {
        content.append(claimCreateForm(user));
        return;
    }
    await renderClaimList(content, module, user);
}

/** Form that acts on a record identified by its reference number. */
function referenceForm({ name, label, placeholder, initialId, fields = [], submitLabel, action, payload, onSuccess }) {
    const form = node("form", "module-form");
    form.id = `${name}Form`;
    const reference = createField({ label, name: "reference", required: true, placeholder, autocomplete: "off" });
    if (initialId) reference.control.value = initialId;
    form.append(reference.wrapper);
    if (fields.length) form.append(formGrid(...fields));
    const error = node("div", "form-error-slot");
    const result = node("div", "form-result-slot");
    const submit = button(submitLabel, "button button-primary", "submit");
    form.append(error, submit, result);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        result.replaceChildren();
        const id = parseReference(reference.control.value);
        reference.control.setCustomValidity(id ? "" : localText("Enter a valid reference number.", "Geli lambar tixraac oo sax ah."));
        if (!form.reportValidity()) return;
        setBusy(submit, true);
        try {
            const response = await action(id, payload ? payload(fields) : {});
            onSuccess(result, response?.data ?? null);
        } catch (requestError) {
            appendError(error, requestError);
        } finally {
            setBusy(submit, false);
        }
    });
    return form;
}

export async function renderRepairModule(root, id, user) {
    const content = createPage(root, localText("Repairs", "Dayactirka"), localText(
        "Update the progress of a repair using its repair number (for example RPR-000012).",
        "Cusboonaysii horumarka dayactirka adigoo isticmaalaya lambarkiisa (tusaale RPR-000012)."
    ));
    const panel = createCard(localText("Update a repair", "Cusboonaysii dayactir"), localText(
        "The repair number is shown when a repair is opened from an approved claim.",
        "Lambarka dayactirka waxaa la muujiyaa marka dayactir laga furo codsi la oggolaaday."
    ));
    const status = createField({ label: localText("New status", "Xaaladda cusub"), name: "status", options: statusOptions(repairStatuses), required: true });
    const notes = createField({
        label: localText("Notes (leave blank to keep the current notes)", "Qoraallo (banaan uga tag si qoraalladii hore loo hayo)"),
        name: "notes",
        rows: 3,
        maxLength: 10000
    });
    const completedAt = createField({ label: localText("Completion date and time (optional)", "Taariikhda iyo saacadda dhammaystirka (ikhtiyaari)"), name: "completedAt", type: "datetime-local" });
    const form = referenceForm({
        name: "repairUpdate",
        label: localText("Repair number", "Lambarka dayactirka"),
        placeholder: "RPR-000012",
        initialId: id ? referenceNumber("repair", id) : "",
        fields: [status, notes, completedAt],
        submitLabel: localText("Save repair update", "Kaydi cusboonaysiinta"),
        action: (repairId, payload) => apiRequest(`/repairs/${encodeURIComponent(repairId)}`, { method: "PATCH", body: payload }),
        payload: ([statusField, notesField, completedField]) => {
            const data = { status: statusField.control.value };
            if (notesField.control.value.trim()) data.notes = notesField.control.value.trim();
            if (completedField.control.value) data.completedAt = new Date(completedField.control.value).toISOString();
            return data;
        },
        onSuccess: (result, data) => {
            appendSuccess(result, localText(`Repair ${referenceNumber("repair", data?.id)} updated.`, `Dayactirka ${referenceNumber("repair", data?.id)} waa la cusboonaysiiyey.`));
            if (data) result.append(repairSummary(data, user));
        }
    });
    panel.append(form);
    content.append(panel);
}

export async function renderReplacementModule(root, id, user) {
    const content = createPage(root, localText("Replacements", "Beddelka"), localText(
        "Request a replacement for an approved claim, record the manager's decision, and complete approved replacements.",
        "Codso beddel codsi la oggolaaday, diiwaangeli go'aanka maareeyaha, oo dhammaystir beddelka la oggolaaday."
    ));
    const initial = id ? referenceNumber("replacement", id) : "";
    const showResult = (result, data, message) => {
        appendSuccess(result, message);
        if (data) result.append(replacementSummary(data, user));
    };

    const createPanel = createCard(localText("Request a replacement", "Codso beddel"), localText(
        "Use the claim number of an approved claim (for example CLM-000005).",
        "Isticmaal lambarka codsi la oggolaaday (tusaale CLM-000005)."
    ));
    createPanel.append(referenceForm({
        name: "replacementCreate",
        label: localText("Claim number", "Lambarka codsiga"),
        placeholder: "CLM-000005",
        submitLabel: localText("Request replacement", "Codso beddel"),
        action: (claimId) => apiRequest(`/claims/${encodeURIComponent(claimId)}/replacements`, { method: "POST", body: {} }),
        onSuccess: (result, data) => showResult(result, data, localText(
            `Replacement request ${referenceNumber("replacement", data?.id)} sent for manager approval.`,
            `Codsiga beddelka ${referenceNumber("replacement", data?.id)} waxaa loo diray maareeye si uu u oggolaado.`
        ))
    }));
    if (replacementOperatorRoles.includes(user.role)) content.append(createPanel);

    if (user.role === "manager") {
        const decisionPanel = createCard(localText("Manager decision", "Go'aanka maareeyaha"));
        const decision = createField({
            label: localText("Decision", "Go'aan"),
            name: "decision",
            required: true,
            options: [
                { value: "approved", label: localText("Approve", "Oggolow") },
                { value: "rejected", label: localText("Reject", "Diid") }
            ]
        });
        const reason = createField({ label: localText("Reason (required when rejecting)", "Sababta (waa khasab marka la diidayo)"), name: "reason", maxLength: 5000 });
        decisionPanel.append(referenceForm({
            name: "replacementDecision",
            label: localText("Replacement number", "Lambarka beddelka"),
            placeholder: "RPL-000004",
            initialId: initial,
            fields: [decision, reason],
            submitLabel: localText("Save decision", "Kaydi go'aanka"),
            action: (replacementId, payload) => apiRequest(`/replacements/${encodeURIComponent(replacementId)}/decision`, { method: "POST", body: payload }),
            payload: ([decisionField, reasonField]) => ({
                decision: decisionField.control.value,
                reason: reasonField.control.value.trim() || null
            }),
            onSuccess: (result, data) => showResult(result, data, localText(
                `Decision saved for ${referenceNumber("replacement", data?.id)}.`,
                `Go'aanka ${referenceNumber("replacement", data?.id)} waa la kaydiyey.`
            ))
        }));
        content.append(decisionPanel);
    }

    if (replacementOperatorRoles.includes(user.role)) {
        const finalizePanel = createCard(localText("Complete an approved replacement", "Dhammaystir beddel la oggolaaday"), localText(
            "Issue a new, unused unit of the same model. Units already sold under a warranty or issued in another replacement cannot be used.",
            "Bixi unug cusub oo aan la isticmaalin oo isla nooca ah. Unugyada horey loogu iibiyey dammaanad ama beddel kale lagu bixiyey lama isticmaali karo."
        ));
        const itemId = createField({
            label: localText("Replacement unit number", "Lambarka unugga beddelka"),
            name: "replacementProductItemId",
            required: true,
            inputMode: "numeric",
            placeholder: localText("e.g. 13", "tusaale: 13"),
            help: localText("Shown when the unit is registered in the product catalog.", "Waxaa la muujiyaa marka unugga lagu diiwaangeliyo kaydka alaabta.")
        });
        finalizePanel.append(referenceForm({
            name: "replacementFinalize",
            label: localText("Replacement number", "Lambarka beddelka"),
            placeholder: "RPL-000004",
            initialId: initial,
            fields: [itemId],
            submitLabel: localText("Complete replacement", "Dhammaystir beddelka"),
            action: (replacementId, payload) => {
                if (!payload.replacementProductItemId) {
                    return Promise.reject(Object.assign(new Error("invalid"), { invalidUnit: true }));
                }
                return apiRequest(`/replacements/${encodeURIComponent(replacementId)}/finalize`, { method: "POST", body: payload });
            },
            payload: ([unitField]) => ({ replacementProductItemId: Number(parseReference(unitField.control.value)) || 0 }),
            onSuccess: (result, data) => showResult(result, data, localText(
                `Replacement ${referenceNumber("replacement", data?.id)} completed.`,
                `Beddelka ${referenceNumber("replacement", data?.id)} waa la dhammaystiray.`
            ))
        }));
        content.append(finalizePanel);
    }
}

export { errorMessage };
