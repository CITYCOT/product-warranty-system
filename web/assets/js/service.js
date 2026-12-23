import { apiRequest } from "./api.js";
import {
    appendError,
    appendSuccess,
    button,
    createCard,
    createField,
    createPage,
    displayValue,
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
import { showToast } from "./ui.js";

const pageSize = 25;
const claimStatuses = ["submitted", "approved", "rejected", "in_repair", "resolved", "closed"];
const repairStatuses = ["requested", "in_progress", "completed", "cancelled"];

function detailsGrid(entries) {
    const list = node("dl", "detail-grid");
    for (const [label, value] of entries) {
        const row = node("div", "detail-item");
        row.append(node("dt", "", label));
        const valueCell = node("dd");
        if (value instanceof Node) valueCell.append(value);
        else valueCell.textContent = displayValue(value);
        row.append(valueCell);
        list.append(row);
    }
    return list;
}

function optionList(values) {
    return values.map((value) => ({
        value,
        label: localText(
            value.replaceAll("_", " ").replace(/\b\w/g, (letter) => letter.toUpperCase()),
            ({
                submitted: "La gudbiyey", approved: "La oggolaaday", rejected: "La diiday",
                in_repair: "Dayactir ku jira", resolved: "La xalliyey", closed: "La xiray",
                requested: "La codsaday", in_progress: "Socda", completed: "La dhammeeyey",
                cancelled: "La joojiyey"
            })[value] ?? value
        )
    }));
}

function claimCreateForm(user) {
    const details = node("details", "module-disclosure");
    details.open = true;
    details.append(node("summary", "", localText("Submit a claim", "Gudbi codsi")));
    const panel = createCard("", localText(
        "Choose a warranty visible to your account and describe the issue. The API validates ownership and authorization.",
        "Dooro dammaanad akoonkaagu arki karo oo sharax dhibaatada. API-gu wuxuu xaqiijiyaa lahaanshaha iyo oggolaanshaha."
    ));
    const warranty = createField({
        label: localText("Warranty", "Dammaanad"),
        name: "warrantyId",
        required: true,
        options: []
    });
    const loading = node("p", "muted", localText("Loading warranties…", "Dammaanadaha waa la rarayaa…"));
    const description = createField({
        label: localText("Describe the issue", "Sharax dhibaatada"),
        name: "description",
        required: true,
        maxLength: 10000,
        rows: 5,
        help: localText("Include relevant details for the service team.", "Ku dar faahfaahin waxtar u leh kooxda adeegga.")
    });
    const form = node("form", "module-form");
    form.id = "claimCreateForm";
    form.append(warranty.wrapper, description.wrapper);
    const error = node("div", "form-error-slot");
    const submit = button(localText("Submit claim", "Gudbi codsiga"), "button button-primary", "submit");
    form.append(error, submit);
    panel.append(loading, form);
    details.append(panel);
    const loadWarranties = async () => {
        try {
            const response = await apiRequest("/warranties?limit=100");
            const blank = node("option", "", localText("Choose a warranty", "Dooro dammaanad"));
            blank.value = "";
            warranty.control.replaceChildren(blank);
            for (const item of response.data) {
                const option = node("option", "", `#${item.id} · ${item.brand} ${item.model} · ${item.expiresOn} · ${item.status}`);
                option.value = String(item.id);
                warranty.control.append(option);
            }
            loading.remove();
            if (response.data.length === 0) {
                loading.textContent = localText("No warranties are available for this account.", "Akoonkan kuma jiro dammaanad.");
                panel.append(loading);
                submit.disabled = true;
            } else if (Number(response.meta?.pages) > 1) {
                const note = node("p", "field-help", localText(
                    "Only the first 100 warranties are available in this selector. Use warranty lookup if your record is not shown.",
                    "Doorashadani waxay muujinaysaa 100-ka dammaanad ee ugu horreeya. Haddii tanadu maqan tahay, adeegso raadinta dammaanadda."
                ));
                panel.append(note);
            }
        } catch (error) {
            loading.remove();
            appendError(panel, error);
            submit.disabled = true;
        }
    };
    void loadWarranties();
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        if (!form.reportValidity()) return;
        setBusy(submit, true);
        try {
            const response = await apiRequest(`/warranties/${encodeURIComponent(warranty.control.value)}/claims`, {
                method: "POST",
                body: { description: description.control.value.trim() }
            });
            showToast(localText("Claim submitted.", "Codsiga waa la gudbiyey."));
            const destination = user.role === "customer" ? "claim-tracking" : "claims";
            window.location.assign(route(destination, response.data.id));
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(submit, false);
        }
    });
    return details;
}

async function renderClaimList(content, module, user) {
    const customer = module === "claim-tracking";
    const panel = createCard(customer ? localText("Your claims", "Codsiyadaada") : localText("Claim records", "Diiwaannada codsiyada"), customer
        ? localText("Claim visibility is limited to warranties associated with your account.", "Aragtida codsiyada waxay ku xaddidan tahay dammaanadaha akoonkaaga.")
        : localText("Filter claim records by their current API status.", "Ku kala shaandhee codsiyada xaaladdooda hadda ee API-ga."));
    content.append(panel);
    const toolbar = preserveFilterState(node("form", "module-toolbar"));
    const status = createField({
        label: localText("Status", "Xaalad"),
        name: "status",
        options: claimStatuses.map((value) => ({ value, label: optionList([value])[0].label }))
    });
    const submit = button(localText("Apply filter", "Adeegso shaandhaynta"), "button button-secondary", "submit");
    toolbar.append(status.wrapper, submit);
    const result = node("div", "table-region");
    panel.append(toolbar, result);
    if (module !== "claim-tracking") content.append(claimCreateForm(user));
    let activeStatus = "";
    const load = async (page = 1) => {
        result.replaceChildren(node("p", "muted", localText("Loading claims…", "Codsiyada waa la rarayaa…")));
        try {
            const response = await apiRequest(`/claims?${queryString({ status: activeStatus, page, limit: pageSize })}`);
            result.replaceChildren(
                table(
                    ["ID", localText("Warranty", "Dammaanad"), localText("Description", "Sharaxaad"), localText("Status", "Xaalad"), localText("Submitted", "La gudbiyey"), localText("Details", "Faahfaahin")],
                    response.data.map((claim) => [
                        `#${claim.id}`,
                        link(route(customer ? "my-warranties" : "warranty-lookup", claim.warrantyId), `#${claim.warrantyId}`),
                        claim.description,
                        statusBadge(claim.status),
                        claim.createdAt,
                        link(route(customer ? "claim-tracking" : "claims", claim.id), localText("Open", "Fur"))
                    ]),
                    localText("No claims found.", "Lama helin codsiyo.")
                ),
                pagination(response.meta, (nextPage) => void load(nextPage))
            );
        } catch (error) {
            result.replaceChildren();
            appendError(result, error);
            const retry = button(localText("Retry", "Mar kale"));
            retry.addEventListener("click", () => void load(1));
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
    if (claim.status !== "submitted" || !["staff", "manager", "administrator"].includes(user.role)) return null;
    const card = createCard(localText("Review this claim", "Dib u eeg codsigan"));
    const reason = createField({
        label: localText("Decision reason (required when rejecting)", "Sababta go'aanka (waa khasab marka la diidayo)"),
        name: "reason",
        maxLength: 5000,
        rows: 3
    });
    const error = node("div", "form-error-slot");
    const approve = button(localText("Approve", "Oggolow"), "button button-primary");
    const reject = button(localText("Reject", "Diid"), "button button-danger");
    const actions = node("div", "module-actions");
    actions.append(approve, reject);
    card.append(reason.wrapper, error, actions);
    const decide = async (decision, control) => {
        error.replaceChildren();
        if (decision === "rejected" && !reason.control.value.trim()) {
            reason.control.setCustomValidity(localText("Enter a reason when rejecting.", "Geli sabab markaad diidayso."));
            reason.control.reportValidity();
            reason.control.setCustomValidity("");
            return;
        }
        if (!window.confirm(localText(
            `Confirm ${decision} for claim #${claim.id}?`,
            `Ma xaqiijinaysaa ${decision === "approved" ? "oggolaanshaha" : "diidmada"} codsiga #${claim.id}?`
        ))) return;
        setBusy(control, true);
        approve.disabled = true;
        reject.disabled = true;
        try {
            const response = await apiRequest(`/claims/${claim.id}/decision`, {
                method: "POST",
                body: { decision, reason: reason.control.value.trim() || null }
            });
            showToast(localText("Claim decision saved.", "Go'aanka codsiga waa la kaydiyey."));
            onUpdated(response.data);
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

function repairCreateForm(claimId) {
    const details = node("details", "module-disclosure");
    details.append(node("summary", "", localText("Open a repair record", "Fur diiwaanka dayactirka")));
    const card = createCard("", localText(
        "A repair can be created for this claim. The API does not expose a repair list or fetch-by-ID endpoint.",
        "Dayactir ayaa loo furi karaa codsigan. API-gu ma bixiyo liis dayactir ama endpoint lagu soo qaado ID."
    ));
    const status = createField({
        label: localText("Initial status", "Xaaladda bilowga"),
        name: "status",
        options: optionList(repairStatuses)
    });
    status.control.value = "requested";
    const notes = createField({ label: localText("Notes", "Qoraallo"), name: "notes", rows: 3, maxLength: 10000 });
    const error = node("div", "form-error-slot");
    const result = node("div", "form-result-slot");
    const submit = button(localText("Create repair", "Samee dayactir"), "button button-primary", "submit");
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
            const response = await apiRequest(`/claims/${claimId}/repairs`, {
                method: "POST",
                body: { status: status.control.value, notes: notes.control.value.trim() || null }
            });
            appendSuccess(result, localText(
                `Repair #${response.data.id} created with status ${response.data.status}.`,
                `Dayactirka #${response.data.id} waa la sameeyey, xaaladdiisuna waa ${response.data.status}.`
            ));
            result.append(detailsGrid([
                ["ID", response.data.id],
                [localText("Claim", "Codsi"), response.data.claimId],
                [localText("Opened", "La furay"), response.data.openedAt],
                [localText("Status", "Xaalad"), statusBadge(response.data.status)]
            ]));
        } catch (requestError) {
            appendError(error, requestError);
        } finally {
            setBusy(submit, false);
        }
    });
    card.append(form);
    details.append(card);
    return details;
}

function replacementRequestForm(claimId) {
    const details = node("details", "module-disclosure");
    details.append(node("summary", "", localText("Request a replacement", "Codso beddel")));
    const card = createCard("", localText(
        "A new request starts as pending. The manager decides it; staff or manager can finalize an approved request using an eligible same-model item ID.",
        "Codsi cusub wuxuu ku bilaabmaa sugaya. Maareeyaha ayaa go'aamiya; shaqaalaha ama maareeyuhu wuxuu ku dhammeystiri karaa aqoonsi alaab isla nooca ah."
    ));
    const error = node("div", "form-error-slot");
    const result = node("div", "form-result-slot");
    const submit = button(localText("Create replacement request", "Samee codsiga beddelka"), "button button-primary");
    submit.addEventListener("click", async () => {
        error.replaceChildren();
        result.replaceChildren();
        if (!window.confirm(localText(
            `Create a replacement request for claim #${claimId}?`,
            `Ma samaynaysaa codsi beddel oo loogu talagalay codsiga #${claimId}?`
        ))) return;
        setBusy(submit, true);
        try {
            const response = await apiRequest(`/claims/${claimId}/replacements`, {
                method: "POST",
                body: {}
            });
            const replacement = response.data;
            appendSuccess(result, localText(`Replacement #${replacement.id} created.`, `Beddelka #${replacement.id} waa la sameeyey.`));
            result.append(detailsGrid([
                ["ID", replacement.id],
                [localText("Status", "Xaalad"), statusBadge(replacement.status)],
                [localText("Claim", "Codsi"), replacement.claimId]
            ]));
        } catch (requestError) {
            appendError(error, requestError);
        } finally {
            setBusy(submit, false);
        }
    });
    card.append(error, submit, result);
    details.append(card);
    return details;
}

async function renderClaimDetails(content, id, user) {
    const panel = createCard(localText("Claim details", "Faahfaahinta codsiga"));
    content.append(panel);
    try {
        const claim = await fetchData(`/claims/${encodeURIComponent(id)}`);
        panel.append(detailsGrid([
            ["ID", claim.id],
            [localText("Warranty", "Dammaanad"), link(route(user.role === "customer" ? "my-warranties" : "warranty-lookup", claim.warrantyId), `#${claim.warrantyId}`)],
            [localText("Submitted by user ID", "Aqoonsiga soo gudbiyaha"), claim.submittedBy],
            [localText("Status", "Xaalad"), statusBadge(claim.status)],
            [localText("Submitted", "La gudbiyey"), claim.createdAt],
            [localText("Description", "Sharaxaad"), claim.description]
        ]));
        const actions = node("div", "module-actions");
        actions.append(link(route(user.role === "customer" ? "claim-tracking" : "claims"), localText("Back to claims", "Ku noqo codsiyada"), "button button-secondary"));
        panel.append(actions);
        const historyPanel = createCard(localText("Status history", "Taariikhda xaaladda"));
        historyPanel.append(table(
            [localText("Previous", "Hore"), localText("New status", "Xaalad cusub"), localText("Reason", "Sabab"), localText("Changed", "La beddelay")],
            (claim.history ?? []).map((entry) => [
                entry.previousStatus,
                statusBadge(entry.newStatus),
                entry.reason,
                entry.changedAt
            ]),
            localText("No history is available.", "Taariikh lama hayo.")
        ));
        content.append(historyPanel);
        const decision = decisionForm(claim, user, () => window.location.reload());
        if (decision) content.append(decision);
        if (["staff", "manager", "administrator"].includes(user.role) && ["approved", "in_repair"].includes(claim.status)) {
            const repair = repairCreateForm(claim.id);
            content.append(repair);
        }
        if (["staff", "manager"].includes(user.role) && ["approved", "in_repair"].includes(claim.status)) {
            content.append(replacementRequestForm(claim.id));
        }
    } catch (error) {
        appendError(panel, error);
    }
}

export async function renderClaimModule(root, module, id, user) {
    const title = module === "claim-tracking" ? localText("Claim tracking", "La socodka codsiga")
        : module === "submit-claim" ? localText("Submit a claim", "Gudbi codsi")
            : localText("Claims and service", "Codsiyada iyo adeegga");
    const content = createPage(root, title, localText(
        "Submit claims, review their status history, and take only the actions supported for your role.",
        "Gudbi codsiyo, dib u eeg taariikhdooda, oo samee tallaabooyinka doorkaagu taageerayo."
    ));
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

function directIdForm(name, label, action, fieldConfig = {}) {
    const form = node("form", "module-form");
    form.id = `${name}Form`;
    const idField = createField({ label, name: "id", type: "number", required: true, min: 1 });
    if (fieldConfig.initialId) idField.control.value = fieldConfig.initialId;
    form.append(idField.wrapper);
    const extraFields = fieldConfig.fields ?? [];
    if (extraFields.length) form.append(formGrid(...extraFields));
    const error = node("div", "form-error-slot");
    const result = node("div", "form-result-slot");
    const submit = button(fieldConfig.submitLabel ?? localText("Update", "Cusboonaysii"), "button button-primary", "submit");
    form.append(error, submit, result);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        result.replaceChildren();
        if (!form.reportValidity()) return;
        const payload = fieldConfig.payload ? fieldConfig.payload(extraFields) : {};
        setBusy(submit, true);
        try {
            const response = await action(idField.control.value, payload);
            const data = response?.data ?? null;
            appendSuccess(result, fieldConfig.successText?.(data) ?? localText(
                "The API accepted the update.", "API-gu wuxuu aqbalay cusboonaysiinta."
            ));
            if (data) {
                const entries = Object.entries(data).filter(([key]) => !["createdAt", "updatedAt"].includes(key))
                    .map(([key, value]) => [key, value]);
                result.append(detailsGrid(entries));
            }
        } catch (requestError) {
            appendError(error, requestError);
        } finally {
            setBusy(submit, false);
        }
    });
    return form;
}

export async function renderRepairModule(root, id) {
    const content = createPage(root, localText("Repair updates", "Cusboonaysiinta dayactirka"), localText(
        "Update a repair using its ID. No repair list or read-by-ID API endpoint exists.",
        "Cusboonaysii dayactir adigoo adeegsanaya aqoonsigiisa. API-gu ma laha liis dayactir ama endpoint lagu akhriyo ID."
    ));
    const panel = createCard(localText("Update a repair", "Cusboonaysii dayactir"));
    const status = createField({ label: localText("Current status", "Xaaladda hadda"), name: "status", options: optionList(repairStatuses), required: true });
    const notes = createField({
        label: localText("New notes (leave blank to keep existing notes)", "Qoraallo cusub (madhan uga tag si loo ilaaliyo kuwii hore)"),
        name: "notes",
        rows: 3,
        maxLength: 10000
    });
    const completedAt = createField({ label: localText("Completed at (optional)", "La dhammeeyey (ikhtiyaari)"), name: "completedAt", type: "datetime-local" });
    const form = directIdForm("repairUpdate", localText("Repair ID", "Aqoonsiga dayactirka"), (id, payload) =>
        apiRequest(`/repairs/${encodeURIComponent(id)}`, { method: "PATCH", body: payload }), {
        fields: [status, notes, completedAt],
        initialId: id,
        payload: (fields) => {
            const [statusField, notesField, completedField] = fields;
            const data = { status: statusField.control.value };
            if (notesField.control.value.trim()) data.notes = notesField.control.value.trim();
            if (completedField.control.value) data.completedAt = new Date(completedField.control.value).toISOString();
            return data;
        },
        submitLabel: localText("Save repair update", "Kaydi cusboonaysiinta"),
        successText: (data) => localText(`Repair #${data?.id} updated.`, `Dayactirka #${data?.id} waa la cusboonaysiiyey.`)
    });
    panel.append(form);
    content.append(panel);
}

export async function renderReplacementModule(root, id, user) {
    const content = createPage(root, localText("Replacement requests", "Codsiyada beddelka"), localText(
        "Create from an approved claim, decide by replacement ID as a manager, or finalize an approved request by ID.",
        "Ka samee codsi la oggolaaday, maareeye ahaan go'aan uga gaar aqoonsiga beddelka, ama ku dhammeystir aqoonsi."
    ));
    const limitation = createCard(localText("API limitation", "Xaddidaadda API-ga"), localText(
        "Replacement requests cannot be listed or fetched independently. Keep the ID returned on creation and use the direct-ID actions below.",
        "Codsiyada beddelka lama liis gareyn karo ama si madax-bannaan looma soo qaadi karo. Hayso aqoonsiga la soo celiyo marka la sameeyo."
    ));
    content.append(limitation);
    const createPanel = createCard(localText("Create a replacement request", "Samee codsi beddel"));
    const claimId = createField({ label: localText("Claim ID", "Aqoonsiga codsiga"), name: "claimId", type: "number", required: true, min: 1 });
    const createError = node("div", "form-error-slot");
    const createResult = node("div", "form-result-slot");
    const createButton = button(localText("Request replacement", "Codso beddel"), "button button-primary", "submit");
    const createForm = node("form", "module-form");
    createForm.append(claimId.wrapper, createError, createButton, createResult);
    createForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        createError.replaceChildren();
        createResult.replaceChildren();
        if (!createForm.reportValidity()) return;
        setBusy(createButton, true);
        try {
            const response = await apiRequest(`/claims/${encodeURIComponent(claimId.control.value)}/replacements`, {
                method: "POST",
                body: {}
            });
            appendSuccess(createResult, localText(
                `Replacement #${response.data.id} created with status ${response.data.status}.`,
                `Beddelka #${response.data.id} waa la sameeyey, xaaladdiisuna waa ${response.data.status}.`
            ));
            createResult.append(detailsGrid(Object.entries(response.data)));
        } catch (error) {
            appendError(createError, error);
        } finally {
            setBusy(createButton, false);
        }
    });
    createPanel.append(createForm);
    content.append(createPanel);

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
        const reason = createField({ label: localText("Reason (required when rejecting)", "Sabab (waa khasab marka la diidayo)"), name: "reason", maxLength: 5000 });
        const decisionFormElement = directIdForm("replacementDecision", localText("Replacement ID", "Aqoonsiga beddelka"), (replacementId, payload) =>
            apiRequest(`/replacements/${encodeURIComponent(replacementId)}/decision`, { method: "POST", body: payload }), {
            fields: [decision, reason],
            initialId: id,
            payload: (fields) => ({
                decision: fields[0].control.value,
                reason: fields[1].control.value.trim() || null
            }),
            submitLabel: localText("Save decision", "Kaydi go'aanka"),
            successText: (data) => localText(
                `Decision recorded for replacement #${data?.id}.`,
                `Go'aanka beddelka #${data?.id} waa la diiwaangeliyey.`
            )
        });
        decisionPanel.append(decisionFormElement);
        content.append(decisionPanel);
    }

    const finalizePanel = createCard(localText("Finalize an approved replacement", "Dhammeystir beddel la oggolaaday"), localText(
        "Use an unused product item from the same model, not the original item. The backend checks both conditions.",
        "Isticmaal alaab aan la adeegsan oo isla nooca ah, kana duwan tii hore. Backend-ku wuu xaqiijiyaa labadan shuruudood."
    ));
    const itemId = createField({
        label: localText("Replacement product item ID", "Aqoonsiga alaabta beddelka"),
        name: "replacementProductItemId",
        type: "number",
        required: true,
        min: 1,
        help: localText("Product items cannot currently be listed by the API.", "API-gu hadda ma bixiyo liiska alaabaha gaarka ah.")
    });
    const finalizeForm = directIdForm("replacementFinalize", localText("Replacement ID", "Aqoonsiga beddelka"), (replacementId, payload) =>
        apiRequest(`/replacements/${encodeURIComponent(replacementId)}/finalize`, { method: "POST", body: payload }), {
        fields: [itemId],
        initialId: id,
        payload: (fields) => ({ replacementProductItemId: Number(fields[0].control.value) }),
        submitLabel: localText("Finalize replacement", "Dhammeystir beddelka"),
        successText: (data) => localText(`Replacement #${data?.id} finalized.`, `Beddelka #${data?.id} waa la dhammeystiray.`)
    });
    finalizePanel.append(finalizeForm);
    content.append(finalizePanel);
    if (id) {
        const note = node("p", "muted", localText(
            `Replacement ID from this URL: ${id}. The API does not provide a detail endpoint.`,
            `Aqoonsiga beddelka URL-kan: ${id}. API-gu ma bixiyo endpoint faahfaahin.`
        ));
        limitation.append(note);
    }
}
