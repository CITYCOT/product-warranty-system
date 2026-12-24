import { apiDownload, apiRequest } from "./api.js";
import { distributionChart, monthlyBarChart } from "./charts.js";
import { countText, formatDate, formatNumber, productName, referenceNumber } from "./format.js";
import { t } from "./i18n.js";
import {
    appendError,
    appendInlineError,
    button,
    createCard,
    createField,
    formGrid,
    identifier,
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
import { printElement } from "./qr-code.js";
import { buildIcon, showToast } from "./ui.js";

/*
 * Reports (managers and administrators). Summary cards, monthly activity and
 * status distributions come from GET /reports/summary; detailed lists come
 * from GET /reports/warranties. "Download this page" builds a CSV in the
 * browser from the rows on screen. "Download all matching rows" (Phase 5D)
 * streams every matching row from GET /reports/warranties/export, with no row
 * limit; the server builds the file in bounded memory.
 */

const categories = ["active", "expired", "revoked", "transferred", "claim-related"];
const pageSize = 25;
const exportPageSize = 100;
/** Written by the server at the end of an export it could not finish (ReportController::EXPORT_INCOMPLETE_MARKER). */
const exportIncompleteMarker = "# EXPORT INCOMPLETE";
/** Rows a printed report holds at most (about 20 A4 pages); the printout says when it is cut. */
const printRowLimit = 500;

function categoryLabel(category) {
    const labels = {
        active: localText("Active warranties", "Dammaanadaha shaqaynaya"),
        expired: localText("Expired warranties", "Dammaanadaha dhacay"),
        revoked: localText("Revoked warranties", "Dammaanadaha la buriyey"),
        transferred: localText("Transferred by replacement", "Lagu wareejiyey beddel"),
        "claim-related": localText("Warranties with claims", "Dammaanadaha leh codsiyo")
    };
    return labels[category] ?? category;
}

function statusText(status) {
    return status ? t(`status.${status}`) : "";
}

function csvCell(value) {
    const raw = value === null || value === undefined ? "" : String(value);
    // Prevent spreadsheet formula injection from stored text.
    const text = /^[=+\-@\t\r]/.test(raw) ? `'${raw}` : raw;
    return `"${text.replace(/"/g, '""')}"`;
}

export function csvText(headers, rows) {
    return [headers, ...rows].map((row) => row.map(csvCell).join(",")).join("\r\n");
}

function downloadCsv(headers, rows, filename) {
    saveBlob(new Blob(["\uFEFF", csvText(headers, rows)], { type: "text/csv;charset=utf-8" }), filename);
}

function saveBlob(blob, filename) {
    const url = URL.createObjectURL(blob);
    const anchor = node("a");
    anchor.href = url;
    anchor.download = filename;
    document.body.append(anchor);
    anchor.click();
    anchor.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function csvRows(category, data) {
    const headers = [
        localText("Warranty", "Dammaanad"),
        localText("Customer", "Macmiil"),
        "SKU",
        localText("Brand", "Summad"),
        localText("Model", "Nooc"),
        localText("Category", "Qayb"),
        localText("Serial number", "Lambarka taxanaha"),
        "IMEI",
        localText("Purchase date", "Taariikhda iibka"),
        localText("Coverage start", "Bilowga daboolista"),
        localText("Expires", "Wuxuu dhacayaa"),
        localText("Status", "Xaalad")
    ];
    if (category === "claim-related") headers.push(localText("Claim", "Codsi"), localText("Claim status", "Xaaladda codsiga"));
    const rows = data.map((record) => {
        const row = [
            referenceNumber("warranty", record.id), record.customerName, record.sku, record.brand, record.model, record.category,
            record.serialNumber, record.imei, record.purchaseDate, record.coverageStart, record.expiresOn, statusText(record.status)
        ];
        if (category === "claim-related") row.push(record.claimId ? referenceNumber("claim", record.claimId) : "", statusText(record.claimStatus));
        return row;
    });
    return { headers, rows };
}

function isoDate(date) {
    const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
    return local.toISOString().slice(0, 10);
}

function defaultRange() {
    const today = new Date();
    const start = new Date(today.getFullYear(), today.getMonth() - 11, 1);
    return { from: isoDate(start), to: isoDate(today) };
}

function monthsBetween(from, to) {
    const [fy, fm] = from.split("-").map(Number);
    const [ty, tm] = to.split("-").map(Number);
    return (ty - fy) * 12 + (tm - fm) + 1;
}

function summaryMetric(label, value, icon, tone = "") {
    const card = node("article", "metric-card");
    const top = node("div", "metric-top");
    const iconWrap = node("span", `metric-icon${tone ? ` ${tone}` : ""}`);
    iconWrap.append(buildIcon(icon));
    top.append(node("span", "metric-label", label), iconWrap);
    card.append(top, node("div", "metric-value", formatNumber(Number(value) || 0)));
    return card;
}

function sum(map) {
    return Object.values(map ?? {}).reduce((total, value) => total + (Number(value) || 0), 0);
}

function renderSummary(container, data) {
    container.replaceChildren();
    const w = data.warranties ?? {};
    const metrics = node("section", "metric-grid report-metrics");
    metrics.setAttribute("aria-label", localText("Summary for the selected period", "Soo koobid muddada la doortay"));
    metrics.append(
        summaryMetric(localText("Warranties registered", "Dammaanado la diiwaangeliyey"), w.total, "shield"),
        summaryMetric(localText("Still active", "Weli shaqaynaya"), w.active, "shield-check"),
        summaryMetric(localText("Claims submitted", "Codsiyo la gudbiyey"), sum(data.claims), "clipboard", "amber"),
        summaryMetric(localText("Repairs opened", "Dayactir la furay"), sum(data.repairs), "wrench", "blue"),
        summaryMetric(localText("Replacement requests", "Codsiyo beddel"), sum(data.replacements), "arrows", "violet")
    );
    const rangeText = node("p", "chart-range", localText(
        `Records created from ${formatDate(data.range.from)} to ${formatDate(data.range.to)}. Warranty status is the status today.`,
        `Diiwaannada la abuuray laga bilaabo ${formatDate(data.range.from)} ilaa ${formatDate(data.range.to)}. Xaaladda dammaanaddu waa tan maanta.`
    ));
    const monthly = createCard(localText("Monthly activity", "Hawlaha bishii"));
    monthly.classList.add("dashboard-wide");
    monthly.append(monthlyBarChart(data.monthlyRegistrations ?? [], [
        { key: "warranties", label: localText("Warranties", "Dammaanado"), tone: "tone-emerald" },
        { key: "claims", label: localText("Claims", "Codsiyo"), tone: "tone-amber" },
        { key: "customers", label: localText("New customers", "Macaamiil cusub"), tone: "tone-blue" },
        { key: "productItems", label: localText("Units received", "Unugyo la helay"), tone: "tone-slate" }
    ], { caption: localText("Records created each month", "Diiwaannada la abuuray bil kasta") }));
    const tones = {
        active: "tone-emerald", expired: "tone-slate", revoked: "tone-red", transferred: "tone-blue",
        submitted: "tone-amber", approved: "tone-emerald", rejected: "tone-red", in_repair: "tone-blue", resolved: "tone-violet", closed: "tone-slate",
        requested: "tone-amber", in_progress: "tone-blue", completed: "tone-emerald", cancelled: "tone-slate",
        pending: "tone-amber", finalized: "tone-violet"
    };
    const distribution = (title, map, skip = []) => {
        const card = createCard(title);
        card.append(distributionChart(
            Object.entries(map ?? {}).filter(([key]) => !skip.includes(key)).map(([key, value]) => ({ label: statusText(key), value: Number(value) || 0, tone: tones[key] ?? "tone-slate" })),
            { emptyText: localText("No records in this period.", "Diiwaan kuma jiro muddadan.") }
        ));
        return card;
    };
    const grid = node("div", "dashboard-grid report-grid");
    grid.append(
        monthly,
        distribution(localText("Warranty status", "Xaaladda dammaanadda"), w, ["total"]),
        distribution(localText("Claim status", "Xaaladda codsiga"), data.claims),
        distribution(localText("Repair status", "Xaaladda dayactirka"), data.repairs),
        distribution(localText("Replacement status", "Xaaladda beddelka"), data.replacements)
    );
    container.append(rangeText, metrics, grid);
}

/** Preset periods ending today (local time). */
export function summaryPresets(today = new Date()) {
    const end = isoDate(today);
    const monthsBack = (count) => isoDate(new Date(today.getFullYear(), today.getMonth() - count + 1, 1));
    return [
        { label: localText("This month", "Bishan"), range: { from: monthsBack(1), to: end } },
        { label: localText("Last 3 months", "3dii bilood ee la soo dhaafay"), range: { from: monthsBack(3), to: end } },
        { label: localText("This year", "Sannadkan"), range: { from: isoDate(new Date(today.getFullYear(), 0, 1)), to: end } },
        { label: localText("Last 12 months", "12kii bilood ee la soo dhaafay"), range: { from: monthsBack(12), to: end } }
    ];
}

async function renderSummarySection(content) {
    const card = createCard(localText("Activity summary", "Soo koobidda hawlaha"), localText(
        "Choose a period of up to 36 months. Counts include records created in the period.",
        "Dooro muddo ilaa 36 bilood ah. Tirooyinku waxay ka kooban yihiin diiwaannada la abuuray muddadaas."
    ));
    const range = defaultRange();
    const from = createField({ label: localText("From", "Laga bilaabo"), name: "summaryFrom", type: "date", value: range.from, required: true });
    const to = createField({ label: localText("To", "Ilaa"), name: "summaryTo", type: "date", value: range.to, required: true });
    const form = preserveFilterState(node("form", "module-toolbar no-print"));
    form.id = "summaryFilterForm";
    form.dataset.reset = "off";
    const apply = button(localText("Update summary", "Cusboonaysii soo koobidda"), "button button-secondary", "submit");
    form.append(from.wrapper, to.wrapper, apply);
    // Quick periods: they only fill in the dates above and update the summary.
    const presets = node("div", "period-presets no-print");
    presets.setAttribute("role", "group");
    presets.setAttribute("aria-label", localText("Quick periods", "Muddooyin degdeg ah"));
    const presetButtons = summaryPresets().map(({ label, range: preset }) => {
        const control = button(label, "button button-ghost period-preset");
        control.setAttribute("aria-pressed", String(preset.from === from.control.value && preset.to === to.control.value));
        control.addEventListener("click", () => {
            from.control.value = preset.from;
            to.control.value = preset.to;
            presetButtons.forEach((other) => other.setAttribute("aria-pressed", String(other === control)));
            form.requestSubmit();
        });
        presets.append(control);
        return control;
    });
    [from.control, to.control].forEach((control) => control.addEventListener("input", () => presetButtons.forEach((other) => other.setAttribute("aria-pressed", "false"))));
    const error = node("div", "form-error-slot");
    const body = node("div", "report-summary");
    card.append(form, presets, error, body);
    content.append(card);
    const load = async () => {
        body.replaceChildren(loadingState(localText("Loading summary…", "Soo koobidda waa la rarayaa…")));
        try {
            const response = await apiRequest(`/reports/summary?${queryString({ from: from.control.value, to: to.control.value })}`);
            renderSummary(body, response.data);
        } catch (requestError) {
            body.replaceChildren();
            appendError(body, requestError);
        }
    };
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        error.replaceChildren();
        if (!form.reportValidity()) return;
        if (from.control.value > to.control.value) {
            appendInlineError(error, localText("The start date must not be after the end date.", "Taariikhda bilowgu kama dambayn karto taariikhda dhammaadka."));
            return;
        }
        if (monthsBetween(from.control.value, to.control.value) > 36) {
            appendInlineError(error, localText("Choose a period of 36 months or less.", "Dooro muddo 36 bilood ama ka yar."));
            return;
        }
        setBusy(apply, true);
        void load().finally(() => setBusy(apply, false));
    });
    await load();
}

async function renderWarrantyReport(content) {
    const card = createCard(localText("Warranty list", "Liiska dammaanadaha"), localText(
        "Filter by status and by the date coverage started. Download the current page, or every matching row.",
        "Ku shaandhee xaaladda iyo taariikhda daboolistu bilaabatay. Soo deji bogga hadda, ama dhammaan safafka u dhigma."
    ));
    card.id = "warrantyReport";
    const params = new URLSearchParams(window.location.search);
    const category = createField({
        label: localText("Report type", "Nooca warbixinta"),
        name: "category",
        required: true,
        options: categories.map((value) => ({ value, label: categoryLabel(value) }))
    });
    category.control.querySelector('option[value=""]')?.remove();
    category.control.value = categories.includes(params.get("category")) ? params.get("category") : "active";
    const from = createField({ label: localText("Coverage started from", "Dammaanaddu waxay bilaabatay laga bilaabo"), name: "from", type: "date" });
    const to = createField({ label: localText("Coverage started until", "Dammaanaddu waxay bilaabatay ilaa"), name: "to", type: "date" });
    const form = preserveFilterState(node("form", "module-form no-print"));
    form.id = "reportFilterForm";
    form.dataset.reset = "off";
    const run = button(localText("Show report", "Muuji warbixinta"), "button button-primary", "submit");
    const filterGrid = formGrid(category, from, to);
    filterGrid.classList.add("form-grid-3");
    form.append(filterGrid, run);
    const error = node("div", "form-error-slot");
    const actions = node("div", "module-actions no-print");
    const exportPage = button(localText("Download this page (CSV)", "Soo deji boggan (CSV)"));
    const exportAll = button(localText("Download all matching rows (CSV)", "Soo deji dhammaan safafka u dhigma (CSV)"));
    const cancelExport = button(localText("Cancel download", "Jooji soo dejinta"));
    cancelExport.hidden = true;
    const print = button(localText("Print report", "Daabac warbixinta"));
    exportPage.disabled = true;
    exportAll.disabled = true;
    actions.append(exportPage, exportAll, cancelExport, print);
    const exportStatus = node("p", "field-help no-print");
    exportStatus.setAttribute("aria-live", "polite");
    const heading = node("h3", "report-print-heading");
    const results = node("div", "table-region");
    card.append(form, error, actions, exportStatus, heading, results);
    content.append(card);

    let filters = { category: category.control.value, from: "", to: "" };
    let current = { rows: [], meta: null };

    const describeFilters = () => {
        const parts = [categoryLabel(filters.category)];
        if (filters.from || filters.to) {
            parts.push(localText(
                `coverage started ${filters.from ? `from ${formatDate(filters.from)}` : ""} ${filters.to ? `until ${formatDate(filters.to)}` : ""}`.replace(/\s+/g, " ").trim(),
                `dammaanaddu waxay bilaabatay ${filters.from ? `laga bilaabo ${formatDate(filters.from)}` : ""} ${filters.to ? `ilaa ${formatDate(filters.to)}` : ""}`.replace(/\s+/g, " ").trim()
            ));
        }
        return parts.join(" · ");
    };

    const tableHeaders = () => {
        const headers = [
            localText("Warranty", "Dammaanad"), localText("Customer", "Macmiil"), localText("Product", "Alaab"),
            localText("Serial / IMEI", "Taxane / IMEI"), localText("Coverage start", "Bilowga daboolista"),
            localText("Expires", "Wuxuu dhacayaa"), localText("Status", "Xaalad")
        ];
        if (filters.category === "claim-related") headers.push(localText("Claim", "Codsi"), localText("Claim status", "Xaaladda codsiga"));
        return headers;
    };
    const rowValues = (row) => {
        const values = [
            link(route("warranty-lookup", row.id), referenceNumber("warranty", row.id)),
            row.customerName,
            productName(row),
            identifier(row),
            formatDate(row.coverageStart),
            formatDate(row.expiresOn),
            statusBadge(row.status)
        ];
        if (filters.category === "claim-related") {
            values.push(
                row.claimId ? link(route("claims", row.claimId), referenceNumber("claim", row.claimId)) : "—",
                row.claimStatus ? statusBadge(row.claimStatus) : "—"
            );
        }
        return values;
    };
    /** Every matching row up to `limit`, fetched page by page. */
    const collectRows = async (total, limit, progress) => {
        const collected = [];
        const pages = Math.ceil(Math.min(total, limit) / exportPageSize);
        for (let page = 1; page <= pages; page += 1) {
            progress?.(page, pages);
            const response = await apiRequest(`/reports/warranties?${queryString({ ...filters, page, limit: exportPageSize })}`);
            collected.push(...response.data);
            if (response.data.length < exportPageSize) break;
        }
        return collected.slice(0, limit);
    };
    const clearPrintCopy = () => {
        card.querySelector(".report-print-all")?.remove();
        card.classList.remove("has-print-all");
    };

    const load = async (page = 1) => {
        clearPrintCopy();
        results.replaceChildren(loadingState(localText("Loading report…", "Warbixinta waa la rarayaa…")));
        exportPage.disabled = true;
        exportAll.disabled = true;
        heading.textContent = describeFilters();
        try {
            const response = await apiRequest(`/reports/warranties?${queryString({ ...filters, page, limit: pageSize })}`);
            current = { rows: response.data, meta: response.meta };
            const total = Number(response.meta?.total) || 0;
            const summary = node("p", "muted report-count", total
                ? localText(countText(total, "matching warranty", "matching warranties"), `${countText(total, "dammaanad", "dammaanadood")} oo u dhigma`)
                : "");
            results.replaceChildren(
                summary,
                table(tableHeaders(), current.rows.map(rowValues), localText("No warranties match these filters.", "Dammaanad u dhiganta shaandhayntan lama helin.")),
                pagination(response.meta, (next) => void load(next))
            );
            exportPage.disabled = current.rows.length === 0;
            exportAll.disabled = total === 0;
        } catch (requestError) {
            current = { rows: [], meta: null };
            results.replaceChildren();
            appendError(results, requestError);
        }
    };

    exportPage.addEventListener("click", () => {
        if (!current.rows.length) return;
        const { headers, rows } = csvRows(filters.category, current.rows);
        const page = current.meta?.page ?? 1;
        downloadCsv(headers, rows, `dammaanad-${filters.category}-page-${page}.csv`);
        exportStatus.textContent = localText(
            `Downloaded page ${page} (${formatNumber(rows.length)} rows). This is not the complete report.`,
            `Waxaa la soo dejiyey bogga ${page} (${formatNumber(rows.length)} saf). Kani ma aha warbixinta oo dhan.`
        );
    });

    let exportController = null;
    exportAll.addEventListener("click", async () => {
        const total = Number(current.meta?.total) || 0;
        if (!total || exportController) return;
        error.replaceChildren();
        exportController = new AbortController();
        setBusy(exportAll, true, localText("Preparing…", "Waa la diyaarinayaa…"));
        cancelExport.hidden = false;
        exportStatus.textContent = localText(`Preparing ${countText(total, "row", "rows")}…`, `${formatNumber(total)} saf ayaa la diyaarinayaa…`);
        const language = document.documentElement.lang === "so" ? "so" : "en";
        try {
            const { blob, filename, rows } = await apiDownload(`/reports/warranties/export?${queryString({ ...filters, lang: language })}`, {
                signal: exportController.signal,
                incompleteMarker: exportIncompleteMarker,
                onProgress: ({ bytes }) => {
                    const size = bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
                    exportStatus.textContent = localText(`Downloading… ${size} received`, `Waa la soo dejinayaa… ${size} ayaa la helay`);
                }
            });
            saveBlob(blob, filename);
            const count = rows ?? total;
            exportStatus.textContent = localText(
                `Downloaded all ${countText(count, "matching row", "matching rows")} (${filename}).`,
                `Waxaa la soo dejiyey dhammaan ${formatNumber(count)} saf ee u dhigma (${filename}).`
            );
            showToast(localText("Report downloaded.", "Warbixinta waa la soo dejiyey."));
        } catch (requestError) {
            if (requestError instanceof DOMException && requestError.name === "AbortError") {
                exportStatus.textContent = localText("Download cancelled. No file was saved.", "Soo dejinta waa la joojiyey. Fayl lama kaydin.");
            } else {
                exportStatus.textContent = "";
                appendError(error, requestError);
            }
        } finally {
            exportController = null;
            cancelExport.hidden = true;
            setBusy(exportAll, false);
        }
    });
    cancelExport.addEventListener("click", () => exportController?.abort());

    // Phase 5B: the printout holds every matching row (up to printRowLimit), not
    // only the 25 on screen, and states how many it holds. Headings repeat on
    // each printed page and rows are not split (see the print rules in app.css).
    print.addEventListener("click", async () => {
        clearPrintCopy();
        const total = Number(current.meta?.total) || 0;
        if (total > current.rows.length) {
            setBusy(print, true, localText("Preparing…", "Waa la diyaarinayaa…"));
            try {
                const rows = await collectRows(total, printRowLimit);
                const copy = node("div", "report-print-all");
                copy.append(
                    node("p", "muted report-count", rows.length >= total
                        ? localText(total === 1 ? "The 1 matching warranty" : `All ${formatNumber(total)} matching warranties`, total === 1 ? "Dammaanadda keliya ee u dhiganta" : `Dhammaan ${formatNumber(total)} dammaanadood oo u dhigma`)
                        : localText(`First ${formatNumber(rows.length)} of ${formatNumber(total)} matching warranties. Narrow the dates to print the rest.`, `${formatNumber(rows.length)} ugu horreeya ee ${formatNumber(total)} dammaanadood oo u dhigma. Yaree taariikhaha si aad u daabacdo inta kale.`)),
                    table(tableHeaders(), rows.map(rowValues), "")
                );
                card.append(copy);
                card.classList.add("has-print-all");
            } catch (requestError) {
                appendError(error, requestError);
                return;
            } finally {
                setBusy(print, false);
            }
        }
        printElement(card);
    });

    form.addEventListener("submit", (event) => {
        event.preventDefault();
        error.replaceChildren();
        exportStatus.textContent = "";
        if (!form.reportValidity()) return;
        if (from.control.value && to.control.value && from.control.value > to.control.value) {
            appendInlineError(error, localText("The start date must not be after the end date.", "Taariikhda bilowgu kama dambayn karto taariikhda dhammaadka."));
            return;
        }
        filters = { category: category.control.value, from: from.control.value, to: to.control.value };
        void load(1);
    });
    await load(1);
}

export async function renderReports(content) {
    await renderSummarySection(content);
    await renderWarrantyReport(content);
}
