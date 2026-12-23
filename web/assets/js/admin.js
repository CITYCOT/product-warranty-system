import { ApiError, apiRequest } from "./api.js";
import { formatDate, formatNumber, parseReference, productName, referenceNumber } from "./format.js";
import { applyLanguage, applyTheme, getLanguage, hasTranslation, t } from "./i18n.js";
import {
    appendError,
    appendSuccess,
    avatar,
    button,
    createCard,
    createField,
    createPage,
    detailGrid,
    fetchData,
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
    table
} from "./module-ui.js";
import { confirmDialog } from "./ui.js";

const reportCategories = ["active", "expired", "revoked", "claim-related"];

function categoryLabel(category) {
    const labels = {
        active: localText("Active warranties", "Dammaanadaha shaqaynaya"),
        expired: localText("Expired warranties", "Dammaanadaha dhacay"),
        revoked: localText("Revoked warranties", "Dammaanadaha la buriyey"),
        "claim-related": localText("Warranties with claims", "Dammaanadaha leh codsiyo")
    };
    return labels[category] ?? category;
}

function roleLabel(name) {
    return hasTranslation(`role.${name}`) ? t(`role.${name}`) : String(name ?? "");
}

const roleDescriptions = {
    administrator: ["Manages user accounts and roles, looks up and revokes warranties, and verifies warranty codes.", "Maamula akoonnada iyo doorarka, raadiya oo burinaya dammaanadaha, xaqiijiyana koodhadhka dammaanadda."],
    manager: ["Oversees service operations, approves or rejects replacements, revokes warranties and views the dashboard and reports.", "Kormeera hawlaha adeegga, oggolaada ama diida beddelka, burisa dammaanadaha, arkana dashboard-ka iyo warbixinnada."],
    staff: ["Registers customers, products and warranties, reviews claims, and handles repairs and replacements.", "Diiwaangeliya macaamiisha, alaabta iyo dammaanadaha, dib u eega codsiyada, maamulana dayactirka iyo beddelka."],
    customer: ["Views their own warranties and submits and tracks their own claims.", "Arka dammaanadahiisa, gudbiya oo la socda codsiyadiisa."]
};

function roleDescription(role) {
    const text = roleDescriptions[role.name];
    return text ? localText(...text) : "";
}

function createDateFields(from = "", to = "") {
    const start = createField({ label: localText("Coverage starting from", "Daboolista laga bilaabo"), name: "from", type: "date", value: from });
    const end = createField({ label: localText("Coverage starting until", "Daboolista ilaa"), name: "to", type: "date", value: to });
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
        localText("Warranty", "Dammaanad"),
        localText("Customer", "Macmiil"),
        "SKU",
        localText("Brand", "Summad"),
        localText("Model", "Nooc"),
        localText("Serial number", "Lambarka taxanaha"),
        "IMEI",
        localText("Coverage start", "Bilowga daboolista"),
        localText("Expires", "Wuxuu dhacayaa"),
        localText("Status", "Xaalad")
    ];
    if (category === "claim-related") headers.push(localText("Claim", "Codsi"), localText("Claim status", "Xaaladda codsiga"));
    const rows = data.map((record) => {
        const row = [
            referenceNumber("warranty", record.id), record.customerName, record.sku, record.brand, record.model,
            record.serialNumber, record.imei, record.coverageStart, record.expiresOn, t(`status.${record.status}`)
        ];
        if (category === "claim-related") row.push(referenceNumber("claim", record.claimId), record.claimStatus ? t(`status.${record.claimStatus}`) : "");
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
            throw new ApiError(200, "INVALID_RESPONSE", "Invalid report total.");
        }
        return { category, total };
    }));
}

function renderBarChart(container, values) {
    container.replaceChildren();
    const title = node("h2", "module-card-title", localText("Warranties by status", "Dammaanadaha iyo xaaladahooda"));
    const description = node("p", "muted", localText(
        "Totals for the selected coverage start dates.",
        "Wadarta taariikhaha bilowga daboolista ee la doortay."
    ));
    const chart = node("div", "bar-chart");
    chart.setAttribute("role", "img");
    chart.setAttribute("aria-label", localText("Warranty totals by status", "Wadarta dammaanadaha xaalad kasta"));
    const max = Math.max(1, ...values.map((entry) => entry.total));
    for (const entry of values) {
        const row = node("div", "bar-chart-row");
        const label = node("span", "bar-chart-label", categoryLabel(entry.category));
        const track = node("div", "bar-chart-track");
        const bar = node("div", `bar-chart-fill bar-${entry.category}`);
        bar.style.width = `${Math.max(entry.total > 0 ? 2 : 0, (entry.total / max) * 100)}%`;
        bar.setAttribute("aria-hidden", "true");
        track.append(bar);
        row.append(label, track, node("strong", "bar-chart-value", formatNumber(entry.total)));
        chart.append(row);
    }
    container.append(title, description, chart);
    const accessible = table(
        [localText("Warranty status", "Xaaladda dammaanadda"), localText("Total", "Wadar")],
        values.map((entry) => [categoryLabel(entry.category), formatNumber(entry.total)]),
        localText("No data.", "Xog ma jirto.")
    );
    accessible.classList.add("sr-only");
    container.append(accessible);
}

async function renderReports(content) {
    const charts = createCard("");
    const report = createCard(localText("Warranty report", "Warbixinta dammaanadda"), localText(
        "Filter by warranty status and coverage start date. The spreadsheet download contains the rows shown on the current page.",
        "Ku shaandhee xaaladda dammaanadda iyo taariikhda bilowga daboolista. Faylka la soo dejiyo wuxuu ka kooban yahay safafka bogga hadda muuqda."
    ));
    content.append(charts, report);
    const category = createField({
        label: localText("Report type", "Nooca warbixinta"),
        name: "category",
        required: true,
        options: reportCategories.map((value) => ({ value, label: categoryLabel(value) }))
    });
    category.control.value = "active";
    const [from, to] = createDateFields();
    const filterForm = preserveFilterState(node("form", "module-form"));
    filterForm.id = "reportFilterForm";
    const run = button(localText("Show report", "Muuji warbixinta"), "button button-primary", "submit");
    filterForm.append(formGrid(category, from, to), run);
    const error = node("div", "form-error-slot");
    const reportActions = node("div", "module-actions no-print");
    const exportButton = button(localText("Download this page (CSV)", "Soo deji boggan (CSV)"), "button button-secondary");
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
        downloadCsv(rows, headers, `dammaanad-${activeFilters.category}.csv`);
    });
    const load = async (page = 1) => {
        results.replaceChildren(node("p", "muted", localText("Loading report…", "Warbixinta waa la rarayaa…")));
        exportButton.disabled = true;
        try {
            const query = queryString({ ...activeFilters, page, limit: 25 });
            const response = await apiRequest(`/reports/warranties?${query}`);
            currentRows = response.data;
            const claimRelated = activeFilters.category === "claim-related";
            const headers = [
                localText("Warranty", "Dammaanad"), localText("Customer", "Macmiil"), localText("Product", "Alaab"),
                localText("Serial / IMEI", "Taxane / IMEI"),
                localText("Coverage start", "Bilowga daboolista"),
                localText("Expires", "Wuxuu dhacayaa"), localText("Status", "Xaalad")
            ];
            if (claimRelated) headers.push(localText("Claim", "Codsi"), localText("Claim status", "Xaaladda codsiga"));
            results.replaceChildren(
                table(
                    headers,
                    currentRows.map((row) => {
                        const values = [
                            link(route("warranty-lookup", row.id), referenceNumber("warranty", row.id)),
                            row.customerName,
                            productName(row),
                            identifier(row),
                            formatDate(row.coverageStart),
                            formatDate(row.expiresOn),
                            statusBadge(row.status)
                        ];
                        if (claimRelated) {
                            values.push(
                                row.claimId ? link(route("claims", row.claimId), referenceNumber("claim", row.claimId)) : "",
                                row.claimStatus ? statusBadge(row.claimStatus) : ""
                            );
                        }
                        return values;
                    }),
                    localText("No warranties match these filters.", "Dammaanad u dhiganta shaandhayntan lama helin.")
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
        activeFilters = { category: category.control.value, from: from.control.value, to: to.control.value };
        try {
            renderBarChart(charts, await loadReportCounts(activeFilters));
        } catch (requestError) {
            charts.replaceChildren();
            appendError(charts, requestError);
        }
        await load(1);
    });
    try {
        renderBarChart(charts, await loadReportCounts(activeFilters));
    } catch (requestError) {
        appendError(charts, requestError);
    }
    await load(1);
}

async function renderRoleManagement(content, currentUser) {
    const panel = createCard(localText("Access roles", "Doorarka gelitaanka"), localText(
        "Each person signs in with one role, which decides the screens and actions available to them.",
        "Qof kastaa wuxuu ku galaa hal door, kaas oo go'aamiya shaashadaha iyo ficillada uu heli karo."
    ));
    content.append(panel);
    const loading = node("p", "muted", localText("Loading roles…", "Doorarka waa la rarayaa…"));
    panel.append(loading);
    try {
        const roles = await fetchData("/roles");
        loading.remove();
        panel.append(table(
            [localText("Role", "Door"), localText("What it allows", "Waxa uu oggol yahay")],
            roles.map((role) => [roleLabel(role.name), roleDescription(role)]),
            localText("No roles are configured.", "Wax door ah lama dejin.")
        ));
        const accountHelp = localText(
            "Use the account number from your organisation\u2019s user records.",
            "Isticmaal lambarka akoonka ee ku jira diiwaannada isticmaalayaasha hay\u2019addaada."
        );
        const grid = node("div", "role-management-grid");

        const assignment = createCard(localText("Change a person's role", "Beddel doorka qof"));
        const userId = createField({ label: localText("User account number", "Lambarka akoonka isticmaalaha"), name: "userId", required: true, inputMode: "numeric", help: accountHelp });
        const roleId = createField({
            label: localText("New role", "Doorka cusub"),
            name: "roleId",
            required: true,
            options: roles.map((role) => ({ value: role.id, label: roleLabel(role.name) })),
            blankLabel: localText("Choose a role", "Dooro door")
        });
        const assignForm = node("form", "module-form");
        assignForm.id = "roleAssignForm";
        const assignResult = node("div", "form-error-slot");
        const assignSubmit = button(localText("Save role", "Kaydi doorka"), "button button-primary", "submit");
        assignForm.append(formGrid(userId, roleId), assignResult, assignSubmit);
        assignForm.addEventListener("submit", async (event) => {
            event.preventDefault();
            assignResult.replaceChildren();
            const accountId = parseReference(userId.control.value);
            userId.control.setCustomValidity(accountId ? "" : localText("Enter a valid account number.", "Geli lambar akoon oo sax ah."));
            if (!assignForm.reportValidity()) return;
            const roleName = roleId.control.selectedOptions[0]?.textContent ?? "";
            if (String(accountId) === String(currentUser.id)) {
                const confirmed = await confirmDialog({
                    title: localText("Change your own role?", "Ma beddelaysaa doorkaaga?"),
                    message: localText(`Your account will become “${roleName}” and you may lose access to this screen.`, `Akoonkaagu wuxuu noqonayaa “${roleName}”, waxaana laga yaabaa inaad waydo gelitaanka shaashaddan.`),
                    confirmLabel: localText("Change role", "Beddel doorka"),
                    danger: true
                });
                if (!confirmed) return;
            }
            setBusy(assignSubmit, true);
            try {
                await apiRequest(`/users/${encodeURIComponent(accountId)}/role`, {
                    method: "PUT",
                    body: { roleId: Number(roleId.control.value) }
                });
                appendSuccess(assignResult, localText(
                    `Account ${accountId} now has the role “${roleName}”.`,
                    `Akoonka ${accountId} hadda wuxuu leeyahay doorka “${roleName}”.`
                ));
            } catch (requestError) {
                appendError(assignResult, requestError);
            } finally {
                setBusy(assignSubmit, false);
            }
        });
        assignment.append(assignForm);

        const revocation = createCard(localText("Remove a person's role", "Ka qaad doorka qof"), localText(
            "The person keeps their account but cannot use any workspace screens until a new role is given.",
            "Qofku wuxuu haynayaa akoonkiisa laakiin ma isticmaali karo shaashadaha shaqada ilaa door cusub la siiyo."
        ));
        const revokeUserId = createField({ label: localText("User account number", "Lambarka akoonka isticmaalaha"), name: "userId", required: true, inputMode: "numeric" });
        const revokeResult = node("div", "form-error-slot");
        const revokeSubmit = button(localText("Remove role", "Ka qaad doorka"), "button button-danger", "submit");
        const revokeForm = node("form", "module-form");
        revokeForm.id = "roleRevokeForm";
        revokeForm.append(revokeUserId.wrapper, revokeResult, revokeSubmit);
        revokeForm.addEventListener("submit", async (event) => {
            event.preventDefault();
            revokeResult.replaceChildren();
            const accountId = parseReference(revokeUserId.control.value);
            revokeUserId.control.setCustomValidity(accountId ? "" : localText("Enter a valid account number.", "Geli lambar akoon oo sax ah."));
            if (!revokeForm.reportValidity()) return;
            const confirmed = await confirmDialog({
                title: localText("Remove this role?", "Ma ka qaadaysaa doorkan?"),
                message: localText(
                    `Account ${accountId} will no longer be able to use the workspace until a new role is assigned.`,
                    `Akoonka ${accountId} ma isticmaali karo goobta shaqada ilaa door cusub loo qoondeeyo.`
                ),
                confirmLabel: localText("Remove role", "Ka qaad doorka"),
                danger: true
            });
            if (!confirmed) return;
            setBusy(revokeSubmit, true);
            try {
                await apiRequest(`/users/${encodeURIComponent(accountId)}/role`, { method: "DELETE" });
                appendSuccess(revokeResult, localText(`The role was removed from account ${accountId}.`, `Doorka waa laga qaaday akoonka ${accountId}.`));
            } catch (requestError) {
                appendError(revokeResult, requestError);
            } finally {
                setBusy(revokeSubmit, false);
            }
        });
        revocation.append(revokeForm);
        grid.append(assignment, revocation);
        content.append(grid);
    } catch (error) {
        loading.remove();
        appendError(panel, error);
    }
}

function renderProfile(content, user) {
    const card = createCard("");
    const header = node("div", "record-header");
    const copy = node("div");
    copy.append(node("h2", "module-card-title", user.fullName), node("p", "muted record-header-meta", roleLabel(user.role)));
    header.append(avatar(user.fullName, "avatar-initials avatar-large"), copy);
    card.append(header, detailGrid([
        [localText("Full name", "Magaca oo buuxa"), user.fullName],
        [localText("Sign-in email", "Iimaylka gelitaanka"), user.email],
        [localText("Role", "Door"), roleLabel(user.role)]
    ]));
    const security = createCard(localText("Password and security", "Furaha sirta iyo ammaanka"));
    security.append(node("p", "muted", localText(
        "To change your name, sign-in email or password, contact your system administrator.",
        "Si aad u beddesho magacaaga, iimaylka gelitaanka ama furaha sirta, la xiriir maamulaha nidaamka."
    )));
    content.append(card, security);
}

function renderSettings(content) {
    const card = createCard(localText("Display", "Muuqaalka"), localText(
        "These choices are saved on this device.",
        "Doorashooyinkan waxaa lagu kaydiyaa qalabkan."
    ));
    const language = createField({
        label: localText("Language", "Luqad"),
        name: "language",
        options: [{ value: "en", label: "English" }, { value: "so", label: "Soomaali" }]
    });
    language.control.querySelector('option[value=""]')?.remove();
    language.control.value = getLanguage();
    const theme = createField({
        label: localText("Appearance", "Midabka"),
        name: "theme",
        options: [
            { value: "light", label: localText("Light", "Iftiin") },
            { value: "dark", label: localText("Dark", "Madow") }
        ]
    });
    theme.control.querySelector('option[value=""]')?.remove();
    theme.control.value = document.documentElement.dataset.theme === "dark" ? "dark" : "light";
    language.control.addEventListener("change", () => {
        applyLanguage(language.control.value);
        document.dispatchEvent(new CustomEvent("dammaanad:language-changed"));
    });
    theme.control.addEventListener("change", () => applyTheme(theme.control.value));
    const form = node("form", "module-form settings-form");
    form.id = "settingsForm";
    form.addEventListener("submit", (event) => event.preventDefault());
    form.append(formGrid(language, theme));
    card.append(form);
    content.append(card);
}

export async function renderAdminModule(root, module, user) {
    const pages = {
        reports: [["Warranty reports", "Warbixinnada dammaanadda"], ["Warranty totals and detailed lists by status and coverage date.", "Wadarta dammaanadaha iyo liisas faahfaahsan oo xaalad iyo taariikh daboolis leh."]],
        "users-and-roles": [["Users and roles", "Isticmaalayaasha iyo doorarka"], ["Control what each person can see and do.", "Maamul waxa qof kastaa arki karo iyo waxa uu samayn karo."]],
        settings: [["Settings", "Dejinta"], ["Choose your language and appearance.", "Dooro luqaddaada iyo muuqaalka."]],
        profile: [["My profile", "Xogtayda"], ["Your account details.", "Faahfaahinta akoonkaaga."]]
    };
    const [title, description] = pages[module] ?? pages.settings;
    const content = createPage(root, localText(...title), localText(...description));
    if (module === "reports") await renderReports(content);
    else if (module === "users-and-roles") await renderRoleManagement(content, user);
    else if (module === "profile") renderProfile(content, user);
    else renderSettings(content);
}
