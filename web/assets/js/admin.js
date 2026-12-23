import { ApiError, apiRequest } from "./api.js";
import {
    appendError,
    appendSuccess,
    button,
    createCard,
    createField,
    createPage,
    fetchData,
    formGrid,
    localText,
    link,
    node,
    pagination,
    preserveFilterState,
    queryString,
    route,
    setBusy,
    statusBadge,
    table
} from "./module-ui.js";
import { getLanguage, t } from "./i18n.js";

const reportCategories = ["active", "expired", "revoked", "claim-related"];

function categoryLabel(category) {
    const labels = {
        active: localText("Active warranties", "Dammaanadaha shaqaynaya"),
        expired: localText("Expired warranties", "Dammaanadaha dhacay"),
        revoked: localText("Revoked warranties", "Dammaanadaha la buriyey"),
        "claim-related": localText("Claim-related warranties", "Dammaanadaha la xiriira codsi")
    };
    return labels[category] ?? category;
}

function createDateFields(from = "", to = "") {
    const start = createField({ label: localText("Coverage from", "Daboolista laga bilaabo"), name: "from", type: "date", value: from });
    const end = createField({ label: localText("Coverage to", "Daboolista ilaa"), name: "to", type: "date", value: to });
    return [start, end];
}

function csvCell(value) {
    const raw = value === null || value === undefined ? "" : String(value);
    const text = /^[=+\-@\t\r]/.test(raw) ? `'${raw}` : raw;
    return `"${text.replace(/"/g, '""')}"`;
}

function downloadCsv(rows, headers, filename) {
    const contents = [headers, ...rows].map((row) => row.map(csvCell).join(",")).join("\r\n");
    const blob = new Blob(["\uFEFF", contents], { type: "text/csv;charset=utf-8" });
    const url = URL.createObjectURL(blob);
    const anchor = node("a");
    anchor.href = url;
    anchor.download = filename;
    document.body.append(anchor);
    anchor.click();
    anchor.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function reportRows(category, data) {
    const headers = [
        "ID",
        "Customer",
        "Customer ID",
        "SKU",
        "Brand",
        "Model",
        "Serial number",
        "IMEI",
        "Coverage start",
        "Expires",
        "Status"
    ];
    if (category === "claim-related") headers.push("Claim ID", "Claim status");
    const rows = data.map((record) => {
        const row = [
            record.id, record.customerName, record.customerId, record.sku, record.brand, record.model,
            record.serialNumber, record.imei, record.coverageStart, record.expiresOn, record.status
        ];
        if (category === "claim-related") row.push(record.claimId, record.claimStatus);
        return row;
    });
    return { headers, rows };
}

async function loadReportCounts(filters) {
    const categories = ["active", "expired", "revoked"];
    return Promise.all(categories.map(async (category) => {
        const query = queryString({ category, from: filters.from, to: filters.to, page: 1, limit: 1 });
        const response = await apiRequest(`/reports/warranties?${query}`);
        const total = Number(response.meta?.total);
        if (!Number.isInteger(total) || total < 0) {
            throw new ApiError(200, "INVALID_RESPONSE", "The reports API returned an invalid total.");
        }
        return { category, total };
    }));
}

function renderBarChart(container, values) {
    container.replaceChildren();
    const title = node("h2", "module-card-title", localText("Warranty status totals", "Wadarta xaaladaha dammaanadda"));
    const description = node("p", "muted", localText(
        "Counts are calculated by the reports API for the selected coverage-date range.",
        "Tirada waxaa xisaabiya API-ga warbixinta iyadoo la adeegsanayo xadka taariikhda daboolista."
    ));
    const chart = node("div", "bar-chart");
    chart.setAttribute("role", "img");
    chart.setAttribute("aria-label", localText("Warranty counts by status", "Tirada dammaanadaha xaalad kasta"));
    const max = Math.max(1, ...values.map((entry) => entry.total));
    for (const entry of values) {
        const row = node("div", "bar-chart-row");
        const label = node("span", "bar-chart-label", categoryLabel(entry.category));
        const track = node("div", "bar-chart-track");
        const bar = node("div", `bar-chart-fill bar-${entry.category}`);
        bar.style.width = `${Math.max(entry.total > 0 ? 2 : 0, (entry.total / max) * 100)}%`;
        bar.setAttribute("aria-hidden", "true");
        track.append(bar);
        row.append(label, track, node("strong", "bar-chart-value", entry.total.toLocaleString()));
        chart.append(row);
    }
    container.append(title, description, chart);
    const accessible = table(
        [localText("Warranty status", "Xaaladda dammaanadda"), localText("Total", "Wadar")],
        values.map((entry) => [categoryLabel(entry.category), entry.total]),
        localText("No data.", "Xog ma jirto.")
    );
    accessible.classList.add("sr-only");
    accessible.setAttribute("aria-label", localText("Accessible chart data", "Xogta jaantuska"));
    container.append(accessible);
}

async function renderReports(content) {
    const charts = createCard("");
    const report = createCard(localText("Warranty report", "Warbixinta dammaanadda"), localText(
        "Filter by warranty status and coverage start date. CSV export includes only the currently loaded page.",
        "Ku shaandhee xaaladda dammaanadda iyo taariikhda bilowga daboolista. CSV-gu wuxuu dhoofinayaa bogga hadda la raray oo keliya."
    ));
    content.append(charts, report);
    const category = createField({
        label: localText("Report category", "Qaybta warbixinta"),
        name: "category",
        required: true,
        options: reportCategories.map((value) => ({ value, label: categoryLabel(value) }))
    });
    category.control.value = "active";
    const [from, to] = createDateFields();
    const filterForm = preserveFilterState(node("form", "module-form"));
    filterForm.id = "reportFilterForm";
    const run = button(localText("Run report", "Samee warbixin"), "button button-primary", "submit");
    filterForm.append(formGrid(category, from, to), run);
    const error = node("div", "form-error-slot");
    const reportActions = node("div", "module-actions");
    const exportButton = button(localText("Export current page CSV", "Dhoofi boggan CSV"), "button button-secondary");
    const printButton = button(localText("Print report", "Daabac warbixinta"), "button button-secondary");
    exportButton.disabled = true;
    reportActions.append(exportButton, printButton);
    const results = node("div", "table-region");
    report.append(filterForm, error, reportActions, results);
    printButton.addEventListener("click", () => window.print());
    let activeFilters = { category: "active", from: "", to: "" };
    let currentRows = [];
    exportButton.addEventListener("click", () => {
        if (currentRows.length === 0) return;
        const { headers, rows } = reportRows(activeFilters.category, currentRows);
        downloadCsv(rows, headers, `dammaanad-${activeFilters.category}-page.csv`);
    });
    const load = async (page = 1) => {
        results.replaceChildren(node("p", "muted", localText("Loading report…", "Warbixinta waa la rarayaa…")));
        exportButton.disabled = true;
        try {
            const query = queryString({ ...activeFilters, page, limit: 25 });
            const response = await apiRequest(`/reports/warranties?${query}`);
            currentRows = response.data;
            const headers = [
                "ID", localText("Customer", "Macmiil"), localText("Product", "Alaab"),
                localText("Serial / IMEI", "Taxane / IMEI"),
                localText("Coverage start", "Daboolistu bilaabataa"),
                localText("Expires", "Dhacaya"), localText("Status", "Xaalad")
            ];
            if (activeFilters.category === "claim-related") {
                headers.push(localText("Claim ID", "Aqoonsiga codsiga"), localText("Claim status", "Xaaladda codsiga"));
            }
            results.replaceChildren(
                node("p", "report-summary", localText(
                    `${Number(response.meta?.total) || 0} records · page ${response.meta?.page ?? page} of ${response.meta?.pages || 1}`,
                    `${Number(response.meta?.total) || 0} diiwaan · bogga ${response.meta?.page ?? page} ee ${response.meta?.pages || 1}`
                )),
                table(
                    headers,
                    currentRows.map((row) => {
                        const values = [
                            link(route("warranty-lookup", row.id), `#${row.id}`),
                            `${row.customerName} (#${row.customerId})`,
                            `${row.brand} ${row.model} (${row.sku})`,
                            row.serialNumber || row.imei,
                            row.coverageStart,
                            row.expiresOn,
                            statusBadge(row.status)
                        ];
                        if (activeFilters.category === "claim-related") values.push(row.claimId, row.claimStatus);
                        return values;
                    }),
                    localText("No records match these filters.", "Lama helin diiwaan u dhigma shaandhayntan.")
                ),
                pagination(response.meta, (nextPage) => void load(nextPage))
            );
            exportButton.disabled = currentRows.length === 0;
        } catch (requestError) {
            currentRows = [];
            results.replaceChildren();
            appendError(results, requestError);
        }
    };
    filterForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        if (!filterForm.reportValidity()) return;
        if (from.control.value && to.control.value && from.control.value > to.control.value) {
            const validationError = node("p", "inline-error", localText(
                "The start date must not be after the end date.",
                "Taariikhda bilowgu kama dambayn karto taariikhda dhammaadka."
            ));
            validationError.setAttribute("role", "alert");
            error.append(validationError);
            return;
        }
        activeFilters = {
            category: category.control.value,
            from: from.control.value,
            to: to.control.value
        };
        try {
            const values = await loadReportCounts(activeFilters);
            renderBarChart(charts, values);
        } catch (requestError) {
            charts.replaceChildren();
            appendError(charts, requestError);
        }
        await load(1);
    });
    try {
        const values = await loadReportCounts(activeFilters);
        renderBarChart(charts, values);
    } catch (error) {
        appendError(charts, error);
    }
    await load(1);
}

async function renderRoleManagement(content) {
    const panel = createCard(localText("Role administration", "Maamulka doorarka"), localText(
        "There is no API user-directory endpoint. Provide the existing user ID explicitly; only the backend can validate whether it exists.",
        "API-gu ma laha endpoint liiska isticmaalayaasha. Geli aqoonsiga isticmaalaha jira; backend-ka ayaa xaqiijin kara inuu jiro."
    ));
    content.append(panel);
    const loading = node("p", "muted", localText("Loading available roles…", "Doorarka la heli karo waa la rarayaa…"));
    panel.append(loading);
    try {
        const roles = await fetchData("/roles");
        loading.remove();
        const roleText = table(
            ["ID", localText("Role", "Door"), localText("Description", "Sharaxaad")],
            roles.map((role) => [role.id, role.name, role.description]),
            localText("No roles are available.", "Doorar lama hayo.")
        );
        panel.append(roleText);
        const formGridElement = node("div", "role-management-grid");
        const assignment = createCard(localText("Assign a role", "U qoondee door"));
        const userId = createField({ label: localText("User ID", "Aqoonsiga isticmaalaha"), name: "userId", type: "number", required: true, min: 1 });
        const roleId = createField({
            label: localText("Role", "Door"),
            name: "roleId",
            required: true,
            options: roles.map((role) => ({ value: role.id, label: `${role.name} — ${role.description}` }))
        });
        const assignForm = node("form", "module-form");
        assignForm.id = "roleAssignForm";
        const assignError = node("div", "form-error-slot");
        const assignSubmit = button(localText("Assign role", "U qoondee door"), "button button-primary", "submit");
        assignForm.append(formGrid(userId, roleId), assignError, assignSubmit);
        assignForm.addEventListener("submit", async (event) => {
            event.preventDefault();
            assignError.replaceChildren();
            if (!assignForm.reportValidity()) return;
            setBusy(assignSubmit, true);
            try {
                const response = await apiRequest(`/users/${encodeURIComponent(userId.control.value)}/role`, {
                    method: "PUT",
                    body: { roleId: Number(roleId.control.value) }
                });
                appendSuccess(assignError, localText(
                    `Role ${roleId.control.selectedOptions[0]?.textContent ?? roleId.control.value} assigned to user #${response.data.userId}.`,
                    `Doorka ${roleId.control.selectedOptions[0]?.textContent ?? roleId.control.value} waxaa loo qoondeeyey isticmaalaha #${response.data.userId}.`
                ));
            } catch (requestError) {
                appendError(assignError, requestError);
            } finally {
                setBusy(assignSubmit, false);
            }
        });
        assignment.append(assignForm);

        const revocation = createCard(localText("Revoke a role", "Ka qaad door"));
        const revokeUserId = createField({ label: localText("User ID", "Aqoonsiga isticmaalaha"), name: "userId", type: "number", required: true, min: 1 });
        const revokeError = node("div", "form-error-slot");
        const revokeSubmit = button(localText("Revoke role", "Ka qaad door"), "button button-danger", "submit");
        const revokeForm = node("form", "module-form");
        revokeForm.id = "roleRevokeForm";
        revokeForm.append(revokeUserId.wrapper, revokeError, revokeSubmit);
        revokeForm.addEventListener("submit", async (event) => {
            event.preventDefault();
            revokeError.replaceChildren();
            if (!revokeForm.reportValidity()) return;
            if (!window.confirm(localText(
                `Revoke the current role for user #${revokeUserId.control.value}? This removes that user's role-based access.`,
                `Ma ka qaadaysaa isticmaalaha #${revokeUserId.control.value} doorkiisa hadda? Tani waxay ka saaraysaa gelitaanka ku salaysan doorka.`
            ))) return;
            setBusy(revokeSubmit, true);
            try {
                await apiRequest(`/users/${encodeURIComponent(revokeUserId.control.value)}/role`, {
                    method: "DELETE"
                });
                appendSuccess(revokeError, localText(
                    "Role revoked. The user's next authenticated request will be denied until a role is assigned.",
                    "Doorka waa laga qaaday. Codsiga xiga waa la diidi doonaa ilaa door cusub loo qoondeeyo."
                ));
            } catch (requestError) {
                appendError(revokeError, requestError);
            } finally {
                setBusy(revokeSubmit, false);
            }
        });
        revocation.append(revokeForm);
        formGridElement.append(assignment, revocation);
        panel.append(formGridElement);
    } catch (error) {
        loading.remove();
        appendError(panel, error);
    }
}

function renderProfile(content, user) {
    const card = createCard(localText("Authenticated account", "Akoonka la xaqiijiyey"), localText(
        "This information comes from the current-session endpoint. Profile editing is not available in the backend.",
        "Xogtan waxay ka timid endpoint-ka kalfadhiga hadda. Backend-ku ma taageero wax ka beddelka xogta."
    ));
    const details = node("dl", "detail-grid");
    for (const [label, value] of [
        ["User ID", user.id],
        [localText("Full name", "Magaca oo buuxa"), user.fullName],
        [localText("Email", "Iimayl"), user.email],
        [localText("Role", "Door"), t(`role.${user.role}`)]
    ]) {
        const item = node("div", "detail-item");
        item.append(node("dt", "", label), node("dd", "", value));
        details.append(item);
    }
    card.append(details);
    content.append(card);
}

function renderSettings(content) {
    const card = createCard(localText("Display preferences", "Doorbidyada muuqaalka"), localText(
        "Use the language and theme controls in the application header. Your current browser preference is shown below.",
        "Adeegso badhamada luqadda iyo muuqaalka ee madaxa bogga. Doorbidka browser-kaaga hadda ayaa hoos ku qoran."
    ));
    const language = localText(
        getLanguage() === "so" ? "Somali" : "English",
        getLanguage() === "so" ? "Soomaali" : "Ingiriisi"
    );
    const theme = document.documentElement.dataset.theme === "dark"
        ? localText("Dark", "Madow")
        : localText("Light", "Iftiin");
    const details = node("dl", "detail-grid");
    for (const [label, value] of [
        [localText("Language", "Luqad"), language],
        [localText("Color theme", "Muuqaalka midabka"), theme],
        [localText("Authentication", "Xaqiijin"), localText("PHP session cookie", "Kuki-ga kalfadhiga PHP")],
        [localText("CSRF protection", "Ilaalinta CSRF"), localText("Required for protected writes", "Waa khasab marka xog la beddelayo")]
    ]) {
        const item = node("div", "detail-item");
        item.append(node("dt", "", label), node("dd", "", value));
        details.append(item);
    }
    card.append(details);
    const unsupported = createCard(localText("Not connected to an API", "Kuma xirna API"));
    unsupported.append(node("p", "muted", localText(
        "Notifications, password changes, password reset, and Google sign-in are unavailable in this backend. No simulated settings or actions are offered.",
        "Ogeysiisyada, beddelka furaha sirta, dib u dejinta furaha iyo Google sign-in kuma jiraan backend-kan. Ficillo la iska sameeyey lama bixiyo."
    )));
    content.append(card, unsupported);
}

export async function renderAdminModule(root, module, user) {
    const titles = {
        reports: ["Warranty reports", "Warbixinnada dammaanadda"],
        "users-and-roles": ["Users and roles", "Isticmaalayaasha iyo doorarka"],
        settings: ["Preferences and integration status", "Doorbidyada iyo xaaladda isku-xirka"],
        profile: ["My profile", "Xogtayda"]
    };
    const content = createPage(root, localText(...titles[module]), localText(
        "Use the existing session and API capabilities. Unsupported operations are clearly identified rather than simulated.",
        "Adeegso kalfadhiga iyo awoodaha API-ga ee jira. Hawlaha aan la taageerin si cad ayaa loo muujiyey, lama iska dhigin."
    ));
    if (module === "reports") await renderReports(content);
    else if (module === "users-and-roles") await renderRoleManagement(content);
    else if (module === "profile") renderProfile(content, user);
    else renderSettings(content);
}
