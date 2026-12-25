/*
 * Serialized inventory (Lab 06 Phase 6B): stock summary, low-stock list,
 * unit search, receiving units, unit history and manual status changes.
 * Staff and managers work with stock; administrators read only; customers
 * have no access (the API refuses them). Stock is always counted from the
 * units themselves, never from a stored number.
 */
import { apiRequest } from "./api.js";
import {
    appendError, button, createCard, createPage, detailGrid, fetchData, link, loadingState, localText, node,
    pagination, preserveFilterState, queryString, route, setBusy, table, copyableIdentifier, svgIcon
} from "./module-ui.js";
import {
    acquisitionSourceLabel, acquisitionSources, catalogConditions, conditionLabel, formatMoney, inventoryStatusBadge,
    inventoryStatusLabel, inventoryStatuses, stockBandBadge
} from "./catalog-format.js";
import { checkboxField, scopedField } from "./catalog.js";
import { formatDate, formatDateTime, formatImei, formatNumber } from "./format.js";
import { showToast } from "./ui.js";

const writerRoles = ["staff", "manager"];
/** Older (untracked) units: managers link them, administrators read (Phase 6B final corrections). */
const legacyRoles = ["manager", "administrator"];
const pageSize = 25;

const textOrNull = (value) => {
    const text = String(value ?? "").trim();
    return text === "" ? null : text;
};

export async function renderInventoryModule(root, id, user) {
    const canWrite = writerRoles.includes(user?.role);
    const content = createPage(root, localText("Inventory", "Kaydka bakhaarka"), canWrite
        ? localText("Receive serialized units, follow their status and see what is in stock.", "Diiwaangeli qalabka leh lambar taxane, la soco xaaladdooda oo arag waxa bakhaarka ku jira.")
        : localText("Serialized units and stock levels (view only).", "Qalabka leh lambar taxane iyo heerarka kaydka (eegis keliya)."));
    if (id) {
        await renderUnitDetail(content, id, user, canWrite);
        return;
    }
    const legacyId = new URLSearchParams(window.location.search).get("legacy") ?? "";
    if (/^\d+$/.test(legacyId) && legacyRoles.includes(user?.role)) {
        await renderLegacyDetail(content, legacyId, user);
        return;
    }
    const summary = await fetchData("/inventory/summary");
    content.append(summaryCards(summary), lowStockCard(summary));
    if (canWrite) content.append(await receiveForm(user));
    const units = unitList();
    content.append(units.card);
    await units.load(1);
    if (legacyRoles.includes(user?.role) && (summary.untrackedUnits ?? 0) > 0) {
        const legacy = legacyList();
        content.append(legacy.card);
        await legacy.load(1);
    }
}

function metric(label, value, note, icon, tone = "") {
    const card = node("article", "metric-card");
    const top = node("div", "metric-top");
    const iconBox = node("span", `metric-icon ${tone}`.trim());
    iconBox.append(svgIcon(icon));
    top.append(node("span", "metric-label", label), iconBox);
    card.append(top, node("div", "metric-value", formatNumber(value)), node("div", "metric-note", note));
    return card;
}

function summaryCards(summary) {
    const grid = node("section", "metric-grid inventory-metrics");
    grid.setAttribute("aria-label", localText("Stock summary", "Soo koobidda kaydka"));
    const by = summary.byStatus ?? {};
    grid.append(
        metric(localText("Available units", "Agabka la heli karo"), summary.available ?? 0, localText("In stock and ready to sell", "Bakhaarka ku jira oo diyaar u ah iibka"), "box"),
        metric(localText("Repair or damaged", "Dayactir ama waxyeello"), (by.under_repair ?? 0) + (by.damaged ?? 0), localText("Not available until resolved", "Lama heli karo ilaa la xalliyo"), "wrench", "amber"),
        metric(localText("Sold or issued", "La iibiyey ama la bixiyey"), (by.sold ?? 0) + (by.replaced ?? 0), localText("Includes warranty replacements", "Waxaa ku jira beddelka dammaanadda"), "shield-check", "blue"),
        metric(localText("Tracked units", "Qalabka la raadraaco"), summary.trackedUnits ?? 0, localText(`${formatNumber(summary.untrackedUnits ?? 0)} older units not tracked`, `${formatNumber(summary.untrackedUnits ?? 0)} qalab hore oo aan la raadraacin`), "chart", "violet")
    );
    return grid;
}

function lowStockCard(summary) {
    const card = createCard(localText("Low stock", "Kaydku wuu yar yahay"), localText(
        "Active variants at or below their low-stock level.",
        "Noocyada firfircoon ee gaaray xadka kaydka hoose ama ka hooseeya."
    ));
    card.id = "inventoryLowStock";
    const rows = (summary.lowStock ?? []).map((row) => [
        link(route("catalog", row.productId), node("span", "variant-label", [node("strong", "", row.productName), node("small", "muted", `${row.label} · ${row.sku}`)]), "product-link"),
        stockBandBadge(row.band, row.available),
        localText(`Level ${row.lowStockThreshold}`, `Heer ${row.lowStockThreshold}`)
    ]);
    card.append(table([localText("Variant", "Nooc"), localText("Stock", "Kayd"), localText("Low-stock level", "Xadka kaydka hoose")], rows,
        localText("No variant is low on stock.", "Ma jiro nooc kaydkiisu yar yahay.")));
    return card;
}

function unitList() {
    const card = createCard(localText("Units", "Qalabka"), localText(
        "Search by IMEI (either SIM), serial number, product or SKU.",
        "Ku raadi IMEI (mid kasta oo SIM ah), lambarka taxanaha, alaabta ama SKU."
    ));
    card.id = "inventoryUnits";
    const params = new URLSearchParams(window.location.search);
    const form = preserveFilterState(node("form", "module-toolbar inventory-filters"));
    form.id = "inventoryFilterForm";
    form.setAttribute("role", "search");
    const q = scopedField("inventoryFilter", { label: localText("Search", "Raadi"), name: "q", type: "search", placeholder: localText("IMEI, serial or SKU", "IMEI, taxane ama SKU"), value: params.get("q") ?? "" });
    const status = scopedField("inventoryFilter", { label: localText("Status", "Xaalad"), name: "status", blankLabel: localText("All statuses", "Dhammaan xaaladaha"), options: inventoryStatuses.map((value) => ({ value, label: inventoryStatusLabel(value) })) });
    if (inventoryStatuses.includes(params.get("status") ?? "")) status.control.value = params.get("status");
    const condition = scopedField("inventoryFilter", { label: localText("Condition", "Xaaladda qalabka"), name: "condition", blankLabel: localText("Any condition", "Xaalad kasta"), options: catalogConditions.map((value) => ({ value, label: conditionLabel(value) })) });
    const productFilter = /^\d+$/.test(params.get("product") ?? "") ? params.get("product") : "";
    const submit = button(localText("Search", "Raadi"), "button button-secondary", "submit");
    form.append(q.wrapper, status.wrapper, condition.wrapper, submit);
    const results = node("div", "table-region");
    results.id = "inventoryResults";
    const load = async (page = 1) => {
        results.replaceChildren(loadingState(localText("Loading units…", "Qalabka waa la soo rarayaa…")));
        try {
            const response = await apiRequest(`/inventory/units?${queryString({ q: q.control.value.trim(), status: status.control.value, condition: condition.control.value, productId: productFilter, page, limit: pageSize })}`);
            const rows = response.data.map((unit) => [
                link(route("inventory", unit.id), unitIdentifiers(unit), "product-link"),
                node("span", "variant-label", [node("strong", "", unit.productName), node("small", "muted", unit.variantLabel)]),
                unit.color ?? "—",
                inventoryStatusBadge(unit.stockStatus),
                formatDate(unit.statusChangedAt ?? unit.createdAt)
            ]);
            results.replaceChildren(
                table([localText("Unit", "Qalab"), localText("Product", "Alaab"), localText("Colour", "Midab"), localText("Status", "Xaalad"), localText("Since", "Laga bilaabo")],
                    rows, localText("No units match this search.", "Qalab u dhigma raadintan lama helin.")),
                pagination(response.meta, (next) => void load(next))
            );
        } catch (error) {
            results.replaceChildren();
            appendError(results, error);
        }
    };
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        void load(1);
    });
    card.append(form, results);
    return { card, load };
}

function unitIdentifiers(unit) {
    const wrapper = node("span", "identifier-stack");
    if (unit.imei) wrapper.append(node("span", "identifier", `IMEI ${formatImei(unit.imei)}`));
    if (unit.secondaryImei) wrapper.append(node("span", "identifier", `IMEI 2 ${formatImei(unit.secondaryImei)}`));
    if (unit.serialNumber) wrapper.append(node("span", "identifier", `S/N ${unit.serialNumber}`));
    if (!wrapper.childElementCount) wrapper.textContent = "—";
    return wrapper;
}

/* ------------------------------------------------------------ receive */

async function receiveForm(user) {
    const details = node("details", "surface-card module-disclosure");
    details.id = "receiveUnit";
    const params = new URLSearchParams(window.location.search);
    const presetProduct = /^\d+$/.test(params.get("product") ?? "") ? params.get("product") : "";
    details.open = presetProduct !== "" || window.location.hash === "#receiveUnitForm";
    details.append(node("summary", "", localText("Receive a unit", "Ku dar qalab kaydka")));
    const form = node("form", "module-disclosure-body");
    form.id = "receiveUnitForm";
    form.noValidate = true;
    const scope = "receiveUnit";
    const products = (await apiRequest("/catalog-admin/products?limit=100&sort=name")).data.filter((product) => product.stock.activeVariants > 0);
    const product = scopedField(scope, { label: localText("Product", "Alaab"), name: "productId", required: true, options: products.map((p) => ({ value: p.id, label: `${p.name} · ${p.sku}` })), help: products.length ? "" : localText("No product has an active variant yet. Add a variant in the catalog first.", "Weli alaab nooc firfircoon leh ma jirto. Marka hore nooc ku dar bogga Alaabta dukaanka.") });
    const variant = scopedField(scope, { label: localText("Variant", "Nooc"), name: "variantId", required: true, options: [] });
    variant.control.disabled = true;
    const serial = scopedField(scope, { label: localText("Serial number", "Lambarka taxanaha"), name: "serialNumber", maxLength: 100, autocomplete: "off" });
    const imei = scopedField(scope, { label: localText("IMEI (SIM 1)", "IMEI (SIM 1)"), name: "imei", inputMode: "numeric", maxLength: 15, autocomplete: "off", help: localText("15 digits; dial *#06# on the device.", "15 lambar; garaac *#06# qalabka.") });
    const imei2 = scopedField(scope, { label: localText("IMEI (SIM 2, optional)", "IMEI (SIM 2, ikhtiyaari)"), name: "secondaryImei", inputMode: "numeric", maxLength: 15, autocomplete: "off" });
    const color = scopedField(scope, { label: localText("Colour", "Midab"), name: "color", maxLength: 40 });
    const acquiredOn = scopedField(scope, { label: localText("Received on", "Taariikhda la helay"), name: "acquiredOn", type: "date", max: new Date().toISOString().slice(0, 10) });
    const source = scopedField(scope, { label: localText("Source", "Isha"), name: "acquisitionSource", blankLabel: localText("Not recorded", "Lama diiwaangelin"), options: acquisitionSources.map((value) => ({ value, label: acquisitionSourceLabel(value) })) });
    const reference = scopedField(scope, { label: localText("Supplier reference", "Tixraaca alaab-qeybiyaha"), name: "supplierReference", maxLength: 100 });
    const notes = scopedField(scope, { label: localText("Notes", "Qoraallo"), name: "notes", rows: 2, maxLength: 500 });
    const fields = [product, variant, serial, imei, imei2, color, acquiredOn, source, reference];
    let cost = null;
    if (user.role === "manager") {
        cost = scopedField(scope, { label: localText("Acquisition cost (USD, internal)", "Qiimaha lagu iibsaday (USD, gudaha)"), name: "acquisitionCost", inputMode: "decimal" });
        fields.push(cost);
    }
    const loadVariants = async () => {
        variant.control.replaceChildren(node("option", "", localText("Choose a variant", "Dooro nooc")));
        variant.control.firstChild.value = "";
        variant.control.disabled = true;
        if (!product.control.value) return;
        const detail = await fetchData(`/catalog-admin/products/${encodeURIComponent(product.control.value)}`);
        for (const item of detail.variants.filter((v) => v.isActive)) {
            const option = node("option", "", `${item.label} · ${item.sku}`);
            option.value = String(item.id);
            variant.control.append(option);
        }
        variant.control.disabled = false;
        if (variant.control.options.length === 2) variant.control.selectedIndex = 1;
    };
    product.control.addEventListener("change", () => void loadVariants());
    if (presetProduct && products.some((p) => String(p.id) === presetProduct)) {
        product.control.value = presetProduct;
        await loadVariants();
    }
    const message = node("div", "form-feedback");
    const submit = button(localText("Receive unit", "Ku dar kaydka"), "button button-primary", "submit");
    const grid = node("div", "form-grid");
    for (const field of fields) grid.append(field.wrapper);
    const notesGrid = node("div", "form-grid");
    notesGrid.append(notes.wrapper);
    form.append(grid, notesGrid, message, submit);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        message.replaceChildren();
        const body = {
            variantId: variant.control.value ? Number(variant.control.value) : null,
            serialNumber: textOrNull(serial.control.value), imei: textOrNull(imei.control.value?.replace(/\s+/g, "")),
            secondaryImei: textOrNull(imei2.control.value?.replace(/\s+/g, "")), color: textOrNull(color.control.value),
            acquiredOn: textOrNull(acquiredOn.control.value), acquisitionSource: textOrNull(source.control.value),
            supplierReference: textOrNull(reference.control.value), notes: textOrNull(notes.control.value)
        };
        if (cost && textOrNull(cost.control.value) !== null) body.acquisitionCost = cost.control.value.trim();
        setBusy(submit, true, localText("Saving…", "Waa la kaydinayaa…"));
        try {
            const response = await apiRequest("/inventory/units", { method: "POST", body });
            showToast(localText("Unit received into stock.", "Qalabka waa lagu daray kaydka."));
            window.location.assign(route("inventory", response.data.id));
        } catch (error) {
            appendError(message, error);
        } finally {
            setBusy(submit, false);
        }
    });
    details.append(form);
    return details;
}

/* ------------------------------------------------------------- detail */

async function renderUnitDetail(content, unitId, user, canWrite) {
    let unit;
    try {
        unit = await fetchData(`/inventory/units/${encodeURIComponent(unitId)}`);
    } catch (error) {
        const card = createCard("");
        appendError(card, error);
        const actions = node("div", "module-actions");
        actions.append(link(route("inventory"), localText("Back to inventory", "Ku noqo kaydka bakhaarka"), "button button-secondary"));
        card.append(actions);
        content.append(card);
        return;
    }
    const reload = () => void renderInventoryModule(document.getElementById("moduleView"), String(unit.id), user);
    const card = createCard("");
    const header = node("div", "record-header");
    const copy = node("div");
    copy.append(
        node("h2", "module-card-title", unit.productName),
        node("p", "muted record-header-meta", `${unit.variantLabel} · ${unit.variantSku}`),
        inventoryStatusBadge(unit.stockStatus)
    );
    header.append(copy);
    const entries = [
        ["IMEI", unit.imei ? copyableIdentifier(unit.imei, "IMEI") : null],
        [localText("IMEI (SIM 2)", "IMEI (SIM 2)"), unit.secondaryImei ? copyableIdentifier(unit.secondaryImei, "IMEI") : null],
        [localText("Serial number", "Lambarka taxanaha"), unit.serialNumber ? copyableIdentifier(unit.serialNumber, "S/N") : null],
        [localText("Condition", "Xaaladda qalabka"), conditionLabel(unit.condition)],
        [localText("Colour", "Midab"), unit.color],
        [localText("Received on", "Taariikhda la helay"), unit.acquiredOn ? formatDate(unit.acquiredOn) : null],
        [localText("Source", "Isha"), unit.acquisitionSource ? acquisitionSourceLabel(unit.acquisitionSource) : null],
        [localText("Supplier reference", "Tixraaca alaab-qeybiyaha"), unit.supplierReference],
        [localText("Notes", "Qoraallo"), unit.notes]
    ];
    if (user.role === "manager" || user.role === "administrator") {
        entries.push([localText("Acquisition cost (internal)", "Qiimaha lagu iibsaday (gudaha)"), unit.acquisitionCost ? formatMoney(unit.acquisitionCost) : null]);
    }
    if (unit.currentWarrantyId) {
        entries.push([localText("Warranty", "Dammaanad"), link(route("warranty-lookup", unit.currentWarrantyId), localText("Open the warranty", "Fur dammaanadda"))]);
    }
    const actions = node("div", "module-actions");
    actions.append(
        link(route("inventory"), localText("Back to inventory", "Ku noqo kaydka bakhaarka"), "button button-secondary"),
        link(route("catalog", unit.productId), localText("Open the product", "Fur alaabta"), "button button-secondary")
    );
    card.append(header, detailGrid(entries), actions);
    content.append(card);
    if (canWrite) {
        content.append(statusForm(unit, reload), detailsForm(unit, user, reload));
    }
    content.append(historyCard(unit));
}

function statusForm(unit, reload) {
    const card = createCard(localText("Change status", "Beddel xaaladda"), localText(
        "Sold, reserved, replaced and returned are set by the store's workflows, not by hand.",
        "Xaaladaha iibka, xijisashada, beddelka iyo soo celinta waxaa si toos ah u dejiya hawlaha dukaanka; gacan lagama dooran karo."
    ));
    card.id = "unitStatusCard";
    const allowed = unit.allowedTransitions ?? [];
    if (!allowed.length) {
        card.append(node("p", "muted", unit.stockStatus === "returned"
            ? localText("A manager decides what happens to a returned unit.", "Maareeye ayaa go'aamiya waxa lagu sameeyo qalab la soo celiyey.")
            : unit.currentWarrantyId
                ? localText("This unit has an active warranty, so it stays with the customer.", "Qalabkan wuxuu leeyahay dammaanad firfircoon, sidaas darteed wuxuu la joogaa macmiilka.")
                : localText("No manual status change is available for this unit.", "Qalabkan xaaladdiisa gacan lagama beddeli karo.")));
        return card;
    }
    const form = node("form");
    form.id = "unitStatusForm";
    form.noValidate = true;
    const status = scopedField("unitStatus", { label: localText("New status", "Xaaladda cusub"), name: "status", required: true, options: allowed.map((value) => ({ value, label: inventoryStatusLabel(value) })) });
    const reason = scopedField("unitStatus", { label: localText("Reason", "Sababta"), name: "reason", required: true, rows: 2, maxLength: 255, help: localText("Recorded in the unit history.", "Waxaa lagu diiwaangelinayaa taariikhda qalabka.") });
    const message = node("div", "form-feedback");
    const submit = button(localText("Change status", "Beddel xaaladda"), "button button-primary", "submit");
    const grid = node("div", "form-grid");
    grid.append(status.wrapper, reason.wrapper);
    form.append(grid, message, submit);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        message.replaceChildren();
        setBusy(submit, true, localText("Saving…", "Waa la kaydinayaa…"));
        try {
            await apiRequest(`/inventory/units/${unit.id}/status`, { method: "POST", body: { status: status.control.value, reason: reason.control.value.trim() } });
            showToast(localText("Status changed.", "Xaaladda waa la beddelay."));
            reload();
        } catch (error) {
            appendError(message, error);
        } finally {
            setBusy(submit, false);
        }
    });
    card.append(form);
    return card;
}

function detailsForm(unit, user, reload) {
    const details = node("details", "surface-card module-disclosure");
    details.id = "unitDetails";
    details.append(node("summary", "", localText("Edit unit details", "Wax ka beddel faahfaahinta qalabka")));
    const form = node("form", "module-disclosure-body");
    form.id = "unitDetailsForm";
    form.noValidate = true;
    const scope = "unitDetails";
    const color = scopedField(scope, { label: localText("Colour", "Midab"), name: "color", maxLength: 40, value: unit.color ?? "" });
    const acquiredOn = scopedField(scope, { label: localText("Received on", "Taariikhda la helay"), name: "acquiredOn", type: "date", value: unit.acquiredOn ?? "", max: new Date().toISOString().slice(0, 10) });
    const source = scopedField(scope, { label: localText("Source", "Isha"), name: "acquisitionSource", blankLabel: localText("Not recorded", "Lama diiwaangelin"), options: acquisitionSources.map((value) => ({ value, label: acquisitionSourceLabel(value) })) });
    source.control.value = unit.acquisitionSource ?? "";
    const reference = scopedField(scope, { label: localText("Supplier reference", "Tixraaca alaab-qeybiyaha"), name: "supplierReference", maxLength: 100, value: unit.supplierReference ?? "" });
    const notes = scopedField(scope, { label: localText("Notes", "Qoraallo"), name: "notes", rows: 2, maxLength: 500, value: unit.notes ?? "" });
    const fields = [color, acquiredOn, source, reference];
    let cost = null;
    if (user.role === "manager") {
        cost = scopedField(scope, { label: localText("Acquisition cost (USD, internal)", "Qiimaha lagu iibsaday (USD, gudaha)"), name: "acquisitionCost", inputMode: "decimal", value: unit.acquisitionCost ?? "" });
        fields.push(cost);
    }
    const grid = node("div", "form-grid");
    for (const field of fields) grid.append(field.wrapper);
    const notesGrid = node("div", "form-grid");
    notesGrid.append(notes.wrapper);
    const message = node("div", "form-feedback");
    const submit = button(localText("Save details", "Kaydi faahfaahinta"), "button button-primary", "submit");
    form.append(node("p", "muted", localText("Serial number and IMEI cannot be changed after receiving.", "Lambarka taxanaha iyo IMEI lama beddeli karo marka qalabka kaydka lagu daro kadib.")), grid, notesGrid, message, submit);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        message.replaceChildren();
        const body = {
            color: textOrNull(color.control.value), acquiredOn: textOrNull(acquiredOn.control.value),
            acquisitionSource: textOrNull(source.control.value), supplierReference: textOrNull(reference.control.value), notes: textOrNull(notes.control.value)
        };
        if (cost) body.acquisitionCost = textOrNull(cost.control.value);
        setBusy(submit, true, localText("Saving…", "Waa la kaydinayaa…"));
        try {
            await apiRequest(`/inventory/units/${unit.id}`, { method: "PATCH", body });
            showToast(localText("Unit details saved.", "Faahfaahinta qalabka waa la kaydiyey."));
            reload();
        } catch (error) {
            appendError(message, error);
        } finally {
            setBusy(submit, false);
        }
    });
    details.append(form);
    return details;
}

const eventText = {
    legacy_linked: ["Linked to a variant (older unit)", "Lagu xiray nooc (qalab hore)"],
    received: ["Received into stock", "Waxaa lagu daray kaydka"],
    status_changed: ["Status changed", "Xaaladda waa la beddelay"],
    details_updated: ["Details updated", "Faahfaahinta waa la cusboonaysiiyey"],
    warranty_registered: ["Warranty registered (sold)", "Dammaanad la diiwaangeliyey (la iibiyey)"],
    replacement_issued: ["Issued as a warranty replacement", "Beddel dammaanad ahaan loo bixiyey"]
};

function historyCard(unit) {
    const card = createCard(localText("History", "Taariikhda"), localText("Newest first.", "Kuwa ugu dambeeya ayaa ugu horreeya."));
    card.id = "unitHistory";
    const list = node("ol", "unit-history");
    for (const event of unit.history ?? []) {
        const item = node("li", "unit-history-item");
        const title = node("strong", "", eventText[event.type] ? localText(...eventText[event.type]) : event.type);
        const meta = node("small", "muted", [formatDateTime(event.createdAt), event.actorName ?? localText("System", "Nidaamka")].filter(Boolean).join(" · "));
        item.append(title);
        if (event.fromStatus || event.toStatus) {
            const change = node("span", "badge-stack");
            if (event.fromStatus) change.append(inventoryStatusBadge(event.fromStatus), node("span", "muted", "→"));
            if (event.toStatus) change.append(inventoryStatusBadge(event.toStatus));
            item.append(change);
        }
        if (event.reason) item.append(node("p", "", event.reason));
        if (event.basis && legacyBasisText[event.basis]) item.append(node("p", "muted", localText(...legacyBasisText[event.basis])));
        if (event.fields?.length) item.append(node("p", "muted", localText(`Changed: ${event.fields.join(", ")}`, `La beddelay: ${event.fields.join(", ")}`)));
        item.append(meta);
        list.append(item);
    }
    card.append(list.childElementCount ? list : node("p", "muted", localText("No history yet.", "Weli taariikh ma jirto.")));
    return card;
}


/* ------------------------------------------------------- older units */

const legacyBasisText = {
    issued_as_replacement: ["Starting status from its history: issued as a warranty replacement.", "Xaaladda bilowga waxaa laga qaatay taariikhdiisa: waxaa loo bixiyey beddel dammaanad."],
    warranty_history: ["Starting status from its warranty history: sold, never available stock.", "Xaaladda bilowga waxaa laga qaatay taariikhda dammaanadda: la iibiyey, marna kayd la heli karo ma noqonayo."],
    no_history: ["No warranty history; the manager chose the starting status.", "Taariikh dammaanad ma leh; xaaladda bilowga waxaa doortay maareeyaha."]
};

function legacyHistoryText(unit) {
    if (unit.issuedAsReplacement) return localText("Issued as a warranty replacement", "Waxaa loo bixiyey beddel dammaanad");
    if (unit.warrantyCount > 0) {
        return localText(`Warranty history: ${unit.warrantyCount} (${unit.activeWarrantyCount} active)`,
            `Taariikh dammaanad: ${unit.warrantyCount} (${unit.activeWarrantyCount} firfircoon)`);
    }
    return localText("No warranty history", "Taariikh dammaanad ma leh");
}

function legacyStatusCell(unit) {
    return unit.linkStatus ? inventoryStatusBadge(unit.linkStatus) : node("span", "muted", localText("Chosen by a manager", "Maareeye ayaa dooranaya"));
}

function legacyList() {
    const card = createCard(localText("Older units (not tracked)", "Qalab hore oo aan la raadraacin"), localText(
        "Registered before stock tracking. A manager can link each one to a variant; units with warranty history are linked as sold, never as available stock.",
        "Waxaa la diiwaangeliyey ka hor raadraaca kaydka. Maareeye ayaa mid kasta ku xiri kara nooc; qalabka leh taariikh dammaanad waxaa loo xiraa sidii la iibiyey, marna kayd la heli karo ma noqdo."
    ));
    card.id = "legacyUnits";
    // Final corrections: a search, so one unit can be found among many older units.
    const form = node("form", "module-toolbar legacy-filters");
    form.id = "legacyFilterForm";
    form.setAttribute("role", "search");
    const q = scopedField("legacyFilter", { label: localText("Search older units", "Raadi qalabka hore"), name: "q", type: "search", placeholder: localText("IMEI, serial, product or SKU", "IMEI, taxane, alaab ama SKU") });
    form.append(q.wrapper, button(localText("Search", "Raadi"), "button button-secondary", "submit"));
    const results = node("div", "table-region");
    results.id = "legacyResults";
    const load = async (page = 1) => {
        results.replaceChildren(loadingState(localText("Loading units…", "Qalabka waa la soo rarayaa…")));
        try {
            const response = await apiRequest(`/inventory/legacy-units?${queryString({ q: q.control.value.trim(), page, limit: pageSize })}`);
            const rows = response.data.map((unit) => [
                link(`${route("inventory")}&legacy=${encodeURIComponent(unit.id)}`, unitIdentifiers(unit), "product-link"),
                node("span", "variant-label", [node("strong", "", unit.productName), node("small", "muted", unit.productSku ?? "")]),
                legacyHistoryText(unit),
                legacyStatusCell(unit)
            ]);
            results.replaceChildren(
                table([localText("Unit", "Qalab"), localText("Product", "Alaab"), localText("History", "Taariikhda"), localText("Linked as", "Loo xirayo sida")],
                    rows, q.control.value.trim()
                        ? localText("No older units match this search.", "Qalab hore oo u dhigma raadintan lama helin.")
                        : localText("No older units are waiting.", "Ma jiro qalab hore oo sugaya.")),
                pagination(response.meta, (next) => void load(next))
            );
        } catch (error) {
            results.replaceChildren();
            appendError(results, error);
        }
    };
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        void load(1);
    });
    card.append(form, results);
    return { card, load };
}

async function renderLegacyDetail(content, unitId, user) {
    const back = () => link(route("inventory"), localText("Back to inventory", "Ku noqo kaydka bakhaarka"), "button button-secondary");
    let unit;
    try {
        unit = (await apiRequest(`/inventory/legacy-units/${encodeURIComponent(unitId)}`)).data;
    } catch (error) {
        const card = createCard("");
        appendError(card, error);
        const actions = node("div", "module-actions");
        actions.append(back());
        card.append(actions);
        content.append(card);
        return;
    }
    const card = createCard("");
    card.id = "legacyUnitCard";
    const header = node("div", "record-header");
    const copy = node("div");
    copy.append(
        node("h2", "module-card-title", unit.productName),
        node("p", "muted record-header-meta", unit.productSku ?? ""),
        node("span", "status-badge stock-status stock-unknown", localText("Not tracked", "Lama raadraaco"))
    );
    header.append(copy);
    const actions = node("div", "module-actions");
    actions.append(back(), link(route("catalog", unit.productId), localText("Open the product", "Fur alaabta"), "button button-secondary"));
    card.append(header, detailGrid([
        ["IMEI", unit.imei ? copyableIdentifier(unit.imei, "IMEI") : null],
        [localText("Serial number", "Lambarka taxanaha"), unit.serialNumber ? copyableIdentifier(unit.serialNumber, "S/N") : null],
        [localText("Registered on", "Taariikhda la diiwaangeliyey"), formatDate(unit.createdAt)],
        [localText("History", "Taariikhda"), legacyHistoryText(unit)]
    ]), actions);
    content.append(card, legacyLinkCard(unit, user));
}

function legacyLinkCard(unit, user) {
    const card = createCard(localText("Link to a variant", "Ku xir nooc"), localText(
        "Warranties, claims, repairs and replacements of this unit are not changed. The link is recorded in the unit history and the audit log.",
        "Dammaanadaha, codsiyada, dayactirka iyo beddelka qalabkan isma beddelaan. Xiriirinta waxaa lagu diiwaangelinayaa taariikhda qalabka iyo diiwaanka hubinta."
    ));
    card.id = "legacyLinkCard";
    if (user.role !== "manager") {
        card.append(node("p", "muted", localText("Only a manager can link older units.", "Maareeye oo keliya ayaa ku xiri kara qalabka hore.")));
        return card;
    }
    if (!unit.variants?.length) {
        card.append(node("p", "muted", localText("Add an active variant to this product first.", "Marka hore alaabtan ku dar nooc firfircoon.")));
        return card;
    }
    const form = node("form");
    form.id = "legacyLinkForm";
    form.noValidate = true;
    const variant = scopedField("legacyLink", { label: localText("Variant", "Nooc"), name: "variantId", required: true, blankLabel: localText("Choose a variant", "Dooro nooc"),
        options: unit.variants.map((item) => ({ value: String(item.id), label: `${item.label} · ${item.sku}` })) });
    if (unit.variants.length === 1) variant.control.value = String(unit.variants[0].id);
    const fields = [variant];
    let status = null;
    const fixedNote = node("p", "surface-inset legacy-fixed-status");
    if (unit.linkStatus) {
        fixedNote.append(
            node("strong", "", localText("Starting status: ", "Xaaladda bilowga: ")),
            inventoryStatusBadge(unit.linkStatus),
            node("span", "", " " + localText(...legacyBasisText[unit.linkBasis]))
        );
    } else {
        status = scopedField("legacyLink", { label: localText("Current status", "Xaaladda hadda"), name: "status", required: true, blankLabel: localText("Choose a status", "Dooro xaalad"),
            help: localText("The unit has no warranty history. Choose \u201cIn stock\u201d only if it is in the store and ready to sell.", "Qalabku taariikh dammaanad ma leh. Dooro \u201cBakhaarka ku jira\u201d keliya haddii uu dukaanka yaal oo diyaar u yahay iibka."),
            options: unit.allowedStatuses.map((value) => ({ value, label: inventoryStatusLabel(value) })) });
        fields.push(status);
    }
    const reason = scopedField("legacyLink", { label: localText("Reason", "Sababta"), name: "reason", required: true, rows: 2, maxLength: 255, help: localText("Recorded in the unit history.", "Waxaa lagu diiwaangelinayaa taariikhda qalabka.") });
    fields.push(reason);
    const confirm = checkboxField("legacyLink", "confirm", localText("I have checked this device and its history; the variant and status are correct.", "Waan hubiyey qalabkan iyo taariikhdiisa; nooca iyo xaaladda waa sax."));
    const message = node("div", "form-feedback");
    const submit = button(localText("Link unit", "Ku xir qalabka"), "button button-primary", "submit");
    const grid = node("div", "form-grid");
    for (const field of fields) grid.append(field.wrapper);
    form.append(grid);
    if (unit.linkStatus) form.append(fixedNote);
    form.append(confirm.wrapper, message, submit);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        message.replaceChildren();
        setBusy(submit, true, localText("Saving…", "Waa la kaydinayaa…"));
        try {
            const body = { variantId: Number(variant.control.value) || null, reason: reason.control.value.trim(), confirm: confirm.control.checked };
            if (status) body.status = status.control.value || null;
            await apiRequest(`/inventory/legacy-units/${unit.id}/link`, { method: "POST", body });
            showToast(localText("Unit linked to the variant.", "Qalabka waa lagu xiray nooca."));
            window.location.assign(route("inventory", unit.id));
        } catch (error) {
            appendError(message, error);
        } finally {
            setBusy(submit, false);
        }
    });
    card.append(form);
    return card;
}
