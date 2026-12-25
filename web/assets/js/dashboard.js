import { apiRequest, ApiError, errorMessage } from "./api.js";
import { countText, daysUntil, formatDate, formatLongDate, formatNumber, productName, referenceNumber } from "./format.js";
import { t } from "./i18n.js";
import { distributionChart, monthLabel, monthlyBarChart } from "./charts.js";
import { localText, route, statusBadge } from "./module-ui.js";
import { productImage } from "./product-media.js";
import { announce, buildIcon, createEmptyState, setButtonLoading } from "./ui.js";

/*
 * Role dashboards (Lab 06 Phase 3). Every figure comes from GET /dashboard,
 * which returns only what the signed-in role may see, or from list endpoints
 * for the recent-record panels. Nothing is estimated; empty data shows an
 * explicit empty state.
 */

function isRecord(value) {
    return value !== null && typeof value === "object" && !Array.isArray(value);
}

function requireRecordList(response) {
    if (!response || !Array.isArray(response.data) || !isRecord(response.meta)) {
        throw new ApiError(200, "INVALID_RESPONSE", "Unexpected list response.");
    }
    return response.data;
}

function numberText(value) {
    return Number.isFinite(Number(value)) ? formatNumber(Number(value)) : "—";
}

function count(map, ...keys) {
    if (!isRecord(map)) return 0;
    return keys.reduce((sum, key) => sum + (Number(map[key]) || 0), 0);
}

function makeElement(tag, className = "", text = "") {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== "") element.textContent = String(text);
    return element;
}

function recordIcon(name) {
    const icon = makeElement("span", "record-icon");
    icon.append(buildIcon(name));
    return icon;
}

function appendRecordTitle(row, title, subtitle) {
    const copy = makeElement("span", "record-copy");
    copy.append(makeElement("strong", "", title), makeElement("small", "", subtitle));
    row.append(copy);
    return copy;
}

function createMetric(label, value, icon, tone = "", note = "", href = "") {
    const card = makeElement(href ? "a" : "article", `metric-card${href ? " metric-link" : ""}`);
    if (href) card.href = href;
    const top = makeElement("div", "metric-top");
    top.append(makeElement("span", "metric-label", label));
    const iconWrap = makeElement("span", `metric-icon${tone ? ` ${tone}` : ""}`);
    iconWrap.append(buildIcon(icon));
    top.append(iconWrap);
    card.append(top, makeElement("div", "metric-value", numberText(value)));
    if (note) card.append(makeElement("p", "metric-note", note));
    if (href) {
        card.setAttribute("aria-label", `${label}: ${numberText(value)}${note ? `. ${note}` : ""}. ${localText("Open the list", "Fur liiska")}`);
        card.append(buildIcon("arrow-right", "icon metric-arrow"));
    }
    return card;
}

function setMetrics(metrics) {
    const grid = document.getElementById("metricsSection");
    if (!grid) return;
    grid.hidden = false;
    grid.removeAttribute("aria-busy");
    grid.replaceChildren(...metrics);
}

/** Card with an eyebrow, a title and an optional "view all" link. */
function panel(eyebrow, title, linkHref = "", linkLabel = "", className = "") {
    const card = makeElement("section", `surface-card data-card ${className}`.trim());
    const heading = makeElement("div", "section-heading");
    const copy = makeElement("div");
    if (eyebrow) copy.append(makeElement("p", "eyebrow", eyebrow));
    copy.append(makeElement("h2", "", title));
    heading.append(copy);
    if (linkHref) {
        const anchor = makeElement("a", "text-link", linkLabel || localText("View all", "Dhammaan eeg"));
        anchor.href = linkHref;
        heading.append(anchor);
    }
    const body = makeElement("div", "data-card-body");
    card.append(heading, body);
    return { card, body };
}

function columns(...cards) {
    const wrapper = makeElement("div", "dashboard-columns");
    wrapper.append(...cards);
    return wrapper;
}

function shortcut(href, icon, title, hint, tone = "") {
    const row = makeElement("a", "shortcut-row");
    row.href = href;
    const iconWrap = makeElement("span", `shortcut-icon${tone ? ` ${tone}` : ""}`);
    iconWrap.append(buildIcon(icon));
    const copy = makeElement("span");
    copy.append(makeElement("strong", "", title), makeElement("small", "", hint));
    const arrow = buildIcon("arrow-right", "icon shortcut-arrow");
    row.append(iconWrap, copy, arrow);
    return row;
}

function shortcutPanel(title, items) {
    const { card, body } = panel(localText("SHORTCUTS", "GAABIYAYAAL"), title);
    const list = makeElement("div", "shortcut-list");
    list.append(...items);
    body.append(list);
    return card;
}

function renderWarrantyRow(warranty, customerView = false) {
    const row = makeElement("a", "record-row");
    row.href = route(customerView ? "my-warranties" : "warranty-lookup", warranty.id);
    const reference = referenceNumber("warranty", warranty.id);
    const thumb = makeElement("span", "record-thumb");
    thumb.append(productImage(warranty, "sm"));
    row.append(thumb);
    const title = productName(warranty);
    const details = [reference];
    if (!customerView && typeof warranty.customerName === "string") details.push(warranty.customerName);
    if (warranty.serialNumber) details.push(`S/N ${warranty.serialNumber}`);
    else if (warranty.imei) details.push(`IMEI ${warranty.imei}`);
    appendRecordTitle(row, title, details.join(" · "));
    row.setAttribute("aria-label", `${title}, ${reference}`);
    const trailing = makeElement("span", "record-trailing");
    trailing.append(statusBadge(warranty.status));
    if (typeof warranty.expiresOn === "string") {
        trailing.append(makeElement("small", "record-date", `${t("dashboard.expires")} ${formatDate(warranty.expiresOn)}`));
    }
    row.append(trailing);
    return row;
}

function renderClaimRow(claim, customerView = false) {
    const row = makeElement("a", "record-row");
    row.href = route(customerView ? "claim-tracking" : "claims", claim.id);
    const reference = referenceNumber("claim", claim.id);
    row.setAttribute("aria-label", `${localText("Claim", "Codsi")} ${reference}`);
    row.append(recordIcon("clipboard"));
    const subject = [productName(claim) !== "—" ? productName(claim) : "", customerView ? "" : claim.customerName ?? ""]
        .filter(Boolean).join(" · ");
    appendRecordTitle(row, subject ? `${reference} · ${subject}` : reference, String(claim.description ?? "").trim());
    const trailing = makeElement("span", "record-trailing");
    trailing.append(statusBadge(claim.status));
    if (claim.createdAt) trailing.append(makeElement("small", "record-date", formatDate(claim.createdAt)));
    row.append(trailing);
    return row;
}

function renderServiceRow(record, kind, customerView = false) {
    const row = makeElement("a", "record-row");
    const module = kind === "repair" ? "repairs" : "replacements";
    row.href = route(module, record.id);
    row.append(recordIcon(kind === "repair" ? "wrench" : "arrows"));
    const reference = referenceNumber(kind, record.id);
    const subject = [productName(record.product), customerView ? "" : record.customerName].filter(Boolean).join(" · ");
    appendRecordTitle(row, `${reference} · ${subject}`, `${localText("Claim", "Codsi")} ${referenceNumber("claim", record.claimId)}`);
    const trailing = makeElement("span", "record-trailing");
    trailing.append(statusBadge(record.status));
    const date = record.finalizedAt ?? record.completedAt ?? record.decisionAt ?? record.openedAt ?? record.createdAt;
    if (date) trailing.append(makeElement("small", "record-date", formatDate(date)));
    row.append(trailing);
    return row;
}

/** Fills a container from a list endpoint, with loading, empty and error states. */
async function fillList(container, endpoint, renderRow, emptyTitle, emptyDescription) {
    const load = async () => {
        container.setAttribute("aria-busy", "true");
        container.replaceChildren(makeElement("p", "muted", localText("Loading…", "Waa la rarayaa…")));
        try {
            const rows = requireRecordList(await apiRequest(endpoint));
            container.removeAttribute("aria-busy");
            container.classList.add("record-list");
            if (rows.length === 0) {
                container.replaceChildren(createEmptyState(emptyTitle, emptyDescription));
                return;
            }
            container.replaceChildren(...rows.map(renderRow));
        } catch (error) {
            container.removeAttribute("aria-busy");
            if (error instanceof DOMException && error.name === "AbortError") return;
            container.replaceChildren(createEmptyState(t("common.requestErrorTitle"), errorMessage(error, t), { error: true, onRetry: load }));
        }
    };
    await load();
}

function warrantyStatusEntries(map) {
    return [
        { label: t("status.active"), value: count(map, "active"), tone: "tone-emerald" },
        { label: t("status.expired"), value: count(map, "expired"), tone: "tone-amber" },
        { label: t("status.revoked"), value: count(map, "revoked"), tone: "tone-red" },
        { label: t("status.transferred"), value: count(map, "transferred"), tone: "tone-blue" }
    ];
}

function claimStatusEntries(map) {
    return ["submitted", "approved", "in_repair", "resolved", "rejected", "closed"].map((status, index) => ({
        label: t(`status.${status}`),
        value: count(map, status),
        tone: ["tone-amber", "tone-emerald", "tone-blue", "tone-emerald", "tone-red", "tone-slate"][index]
    }));
}

function rangeText(range) {
    if (!isRecord(range)) return "";
    return localText(
        `${monthLabel(String(range.from).slice(0, 7), true)} – ${monthLabel(String(range.to).slice(0, 7), true)}`,
        `${monthLabel(String(range.from).slice(0, 7), true)} – ${monthLabel(String(range.to).slice(0, 7), true)}`
    );
}

function monthlyPanel(charts, series, title) {
    const { card, body } = panel(localText("MONTHLY ACTIVITY", "HAWLAHA BISHA"), title, "", "", "dashboard-wide");
    body.append(
        makeElement("p", "muted chart-range", localText(`Records created per month, ${rangeText(charts?.range)}.`, `Diiwaannada bil kasta la abuuray, ${rangeText(charts?.range)}.`)),
        monthlyBarChart(charts?.monthlyRegistrations ?? [], series, { ranges: [6] })
    );
    return card;
}

function distributionPanel(eyebrow, title, entries, emptyText) {
    const { card, body } = panel(eyebrow, title);
    body.append(distributionChart(entries, { emptyText }));
    return card;
}

function expiringPanel(expiring, customerView) {
    const { card, body } = panel(localText("NEEDS ATTENTION", "U BAAHAN FIIRO"), localText(
        `Coverage ending within ${numberText(expiring?.withinDays ?? 30)} days`,
        `Daboolis dhammaanaysa ${numberText(expiring?.withinDays ?? 30)} maalmood gudahood`
    ), route(customerView ? "my-warranties" : "warranty-lookup"));
    const items = Array.isArray(expiring?.items) ? expiring.items : [];
    if (items.length === 0) {
        body.append(createEmptyState(
            Number(expiring?.total) > 0
                ? localText(expiring.total === 1 ? "1 warranty ends soon" : `${numberText(expiring.total)} warranties end soon`, `${numberText(expiring.total)} dammaanad ayaa dhawaan dhammaanaya`)
                : localText("Nothing ends soon", "Waxba dhawaan ma dhammaanayaan"),
            Number(expiring?.total) > 0
                ? localText("Open the warranty list to review them.", "Fur liiska dammaanadaha si aad u eegto.")
                : localText("No active coverage ends in the next 30 days.", "30-ka maalmood ee soo socda daboolis firfircoon kuma dhammaanayso."),
            { icon: "clock" }
        ));
        return card;
    }
    const list = makeElement("div", "record-list");
    for (const item of items) {
        const row = makeElement("a", "record-row");
        row.href = route(customerView ? "my-warranties" : "warranty-lookup", item.warrantyId);
        const thumb = makeElement("span", "record-thumb");
        thumb.append(productImage(item, "sm"));
        row.append(thumb);
        appendRecordTitle(row, productName(item), [referenceNumber("warranty", item.warrantyId), item.serialNumber ? `S/N ${item.serialNumber}` : ""].filter(Boolean).join(" · "));
        const days = daysUntil(item.expiresOn);
        const trailing = makeElement("span", "record-trailing");
        trailing.append(makeElement("span", "status-badge status-pending", days !== null && days > 0
            ? localText(`${countText(days, "day", "days")} left`, `${countText(days, "maalin", "maalmood")} ayaa haray`)
            : localText("Ends today", "Maanta ayuu dhammaanayaa")));
        trailing.append(makeElement("small", "record-date", formatDate(item.expiresOn)));
        row.append(trailing);
        list.append(row);
    }
    body.append(list);
    return card;
}

function migrationLabel(key) {
    const labels = {
        "001_warranty_transfer_links": localText("Warranty transfer links", "Xiriirinta wareejinta dammaanadda"),
        "002_user_password_change_flag": localText("Required password change", "Beddelka furaha sirta ee khasabka ah"),
        "003_audit_throttle_index": localText("Sign-in protection index", "Tusmada ilaalinta gelitaanka"),
        "004_replacement_coverage_audit_details": localText("Replacement coverage and audit details", "Daboolista beddelka iyo faahfaahinta diiwaanka"),
        "005_password_recovery": localText("Password recovery", "Soo celinta furaha sirta"),
        "006_notifications": localText("Notifications, email and reminders", "Ogeysiisyada, iimaylka iyo xusuusinta"),
        "007_catalog_foundation": localText("Store catalog, brands and categories", "Liiska dukaanka, summadaha iyo qaybaha"),
        "008_product_variants_images": localText("Product variants, prices and images", "Noocyada alaabta, qiimayaasha iyo sawirrada"),
        "009_inventory_units": localText("Inventory units and stock history", "Qalabka kaydka iyo taariikhdiisa"),
        "010_imei_registry": localText("IMEI uniqueness in both SIM slots (database)", "IMEI aan soo noqnoqon labada SIM (kaydka xogta)"),
        "011_storefront_customers": localText("Online store, delivery zones and customer accounts", "Dukaanka onlaynka, aagagga gaarsiinta iyo akoonnada macaamiisha"),
        "012_orders_demo_payments": localText("Carts, orders and demo payments", "Dambiisha, dalabyada iyo lacag-bixinta tijaabada"),
        "013_sales_warranty_links": localText("Store sales on warranties and purchase linking", "Iibka dukaanka ee dammaanadda iyo isku xidhka iibka"),
        "014_returns": localText("Returns and demo refunds", "Soo celinta iyo lacag-celinta tijaabada"),
        "015_foreign_key_update_restrict": localText("Database compatibility (MariaDB 10.11)", "Ku habboonaanta kaydka xogta (MariaDB 10.11)")
    };
    return labels[key] ?? key;
}

function systemPanel(data) {
    const { card, body } = panel(localText("SYSTEM", "NIDAAMKA"), localText("System status", "Xaaladda nidaamka"));
    const migrations = isRecord(data.system?.migrations) ? Object.entries(data.system.migrations) : [];
    const list = makeElement("ul", "status-list");
    for (const [key, applied] of migrations) {
        const item = makeElement("li");
        item.append(makeElement("span", "", migrationLabel(key)), makeElement("span", `status-badge ${applied ? "status-active" : "status-expired"}`, applied
            ? localText("Installed", "Lagu rakibay")
            : localText("Not installed", "Lama rakibin")));
        list.append(item);
    }
    if (!migrations.length) list.append(makeElement("li", "muted", localText("No database updates are recorded.", "Cusboonaysiin kayd xog lama diiwaangelin.")));
    body.append(makeElement("p", "muted", localText("Database updates required by the current version.", "Cusboonaysiinta kaydka xogta ee nuqulkan u baahan yahay.")), list);
    return card;
}

function oversightPanel(data, title) {
    const { card, body } = panel(localText("OPERATIONS", "HAWLAHA"), title);
    const list = makeElement("ul", "status-list");
    const rows = [
        [localText("Claims awaiting a decision", "Codsiyo sugaya go'aan"), count(data.claims, "submitted"), route("claims")],
        [localText("Claims being serviced", "Codsiyo adeeg ku jira"), count(data.claims, "approved", "in_repair"), route("claims")],
        [localText("Open repairs", "Dayactiro furan"), count(data.repairs, "requested", "in_progress"), route("repairs")],
        [localText("Replacements awaiting approval", "Beddel sugaya oggolaansho"), count(data.replacements, "pending"), route("replacements")],
        [localText("Approved replacements to complete", "Beddel la oggolaaday oo la dhammaystirayo"), count(data.replacements, "approved"), route("replacements")]
    ];
    for (const [label, value, href] of rows) {
        const item = makeElement("li");
        const anchor = makeElement("a", "text-link", label);
        anchor.href = href;
        item.append(anchor, makeElement("strong", "", numberText(value)));
        list.append(item);
    }
    body.append(list);
    return card;
}

/* ------------------------------------------------------------------ roles */

function renderAdministrator(data, content) {
    const users = data.users ?? {};
    setMetrics([
        createMetric(localText("User accounts", "Akoonnada isticmaalayaasha"), users.total, "users", "blue", localText(`${numberText(users.active)} active · ${numberText(users.inactive)} inactive`, `${numberText(users.active)} firfircoon · ${numberText(users.inactive)} aan firfircoonayn`), route("users-and-roles")),
        createMetric(localText("Accounts without a role", "Akoonno aan door lahayn"), users.withoutRole, "key", "amber", localText("They cannot sign in until a role is assigned", "Ma geli karaan ilaa door loo qoondeeyo"), `${route("users-and-roles")}&role=none`),
        createMetric(localText("Active warranties", "Dammaanado firfircoon"), data.warranties?.active, "shield-check", "", localText(`${numberText(data.warranties?.total)} registered in total`, `${numberText(data.warranties?.total)} wadar ahaan la diiwaangeliyey`), route("warranty-lookup")),
        createMetric(t("dashboard.customers"), data.customers?.total, "users", "violet", "", route("customers")),
        createMetric(t("dashboard.products"), data.products?.catalog, "box", "blue", `${numberText(data.products?.items)} ${t("dashboard.itemCount")}`, route("products")),
        createMetric(localText("Awaiting decisions", "Sugaya go'aan"), count(data.pendingApprovals, "replacements", "claims"), "clock", "amber", localText(`${countText(data.pendingApprovals?.claims, "claim", "claims")} · ${countText(data.pendingApprovals?.replacements, "replacement", "replacements")} (view only)`, `${numberText(data.pendingApprovals?.claims)} codsi · ${numberText(data.pendingApprovals?.replacements)} beddel (eegid keliya)`), `${route("claims")}&status=submitted`)
    ]);
    const roleEntries = ["administrator", "manager", "staff", "customer"].map((role, index) => ({
        label: t(`role.${role}`),
        value: Number(users.byRole?.[role]) || 0,
        tone: ["tone-violet", "tone-blue", "tone-emerald", "tone-slate"][index]
    }));
    roleEntries.push({ label: localText("No role", "Door la'aan"), value: Number(users.withoutRole) || 0, tone: "tone-amber" });
    const recent = panel(localText("LATEST RECORDS", "DIIWAANNADII UGU DAMBEEYEY"), t("dashboard.recentWarranties"), route("warranty-lookup"));
    content.append(
        columns(
            distributionPanel(localText("ACCOUNTS", "AKOONNADA"), localText("Role distribution", "Qaybinta doorarka"), roleEntries),
            distributionPanel(localText("COVERAGE", "DABOOLISTA"), localText("Warranty status", "Xaaladda dammaanadda"), warrantyStatusEntries(data.warranties))
        ),
        monthlyPanel(data.charts, [
            { key: "customers", label: localText("Customers", "Macaamiil"), tone: "tone-violet" },
            { key: "productItems", label: localText("Product units", "Qalabka alaabta"), tone: "tone-blue" },
            { key: "warranties", label: localText("Warranties", "Dammaanado"), tone: "tone-emerald" },
            { key: "claims", label: localText("Claims", "Codsiyo"), tone: "tone-amber" }
        ], localText("System activity", "Hawlaha nidaamka")),
        columns(oversightPanel(data, localText("Operational oversight (read-only)", "Kormeerka hawlaha (akhris keliya)")), systemPanel(data)),
        columns(
            shortcutPanel(localText("Administration", "Maamulka"), [
                shortcut(route("users-and-roles"), "key", localText("Manage user accounts", "Maamul akoonnada"), localText("Create accounts, assign roles, reset passwords", "Abuur akoonno, qoondee doorar, dib u deji furayaasha")),
                shortcut(route("reports"), "chart", localText("Open reports", "Fur warbixinnada"), localText("Summary, monthly trends and warranty lists", "Soo koobid, isbeddellada bisha iyo liisaska dammaanadda"), "shortcut-blue"),
                shortcut(route("warranty-lookup"), "search", t("dashboard.lookupWarranty"), t("dashboard.lookupWarrantyHint")),
                shortcut(route("qr-verification"), "qr", t("dashboard.verifyQr"), t("dashboard.verifyQrHint"), "shortcut-blue")
            ]),
            recent.card
        )
    );
    return fillList(recent.body, "/warranties?limit=5", (row) => renderWarrantyRow(row), t("common.emptyTitle"), t("common.emptyDescription"));
}

function renderManager(data, content) {
    setMetrics([
        createMetric(t("dashboard.activeWarranties"), data.warranties?.active, "shield-check", "", localText(`${numberText(data.warranties?.total)} registered in total`, `${numberText(data.warranties?.total)} wadar ahaan la diiwaangeliyey`), `${route("warranty-lookup")}&status=active`),
        createMetric(t("dashboard.expiredWarranties"), data.warranties?.expired, "clock", "amber", localText(`${numberText(data.expiringSoon?.total)} more ${Number(data.expiringSoon?.total) === 1 ? "ends" : "end"} within 30 days`, `${numberText(data.expiringSoon?.total)} kale ayaa 30 maalmood gudahood dhammaanaya`), `${route("warranty-lookup")}&status=expired`),
        createMetric(t("dashboard.claimsAwaitingReview"), count(data.claims, "submitted"), "clipboard", "amber", localText("Approve or reject", "Oggolow ama diid"), `${route("claims")}&status=submitted`),
        createMetric(localText("Replacements to approve", "Beddel la oggolaanayo"), count(data.pendingApprovals, "replacements"), "arrows", "violet", localText("Your decision is needed", "Go'aankaaga ayaa loo baahan yahay"), `${route("replacements")}&status=pending`),
        createMetric(localText("Repairs in progress", "Dayactir socda"), count(data.repairs, "in_progress"), "wrench", "blue", localText(`${numberText(count(data.repairs, "requested"))} more requested`, `${numberText(count(data.repairs, "requested"))} kale ayaa la codsaday`), `${route("repairs")}&status=in_progress`),
        createMetric(t("dashboard.customers"), data.customers?.total, "users", "blue", `${numberText(data.products?.items)} ${t("dashboard.itemCount")}`, route("customers"))
    ]);
    const approvals = panel(localText("YOUR DECISION", "GO'AANKAAGA"), localText("Replacements awaiting approval", "Beddel sugaya oggolaanshahaaga"), `${route("replacements")}&status=pending`);
    const claims = panel(localText("WORK QUEUE", "SAFKA SHAQADA"), t("dashboard.recentClaims"), route("claims"));
    const repairs = panel(localText("SERVICE", "ADEEGGA"), localText("Repair oversight", "Kormeerka dayactirka"), route("repairs"));
    const warranties = panel(localText("LATEST RECORDS", "DIIWAANNADII UGU DAMBEEYEY"), t("dashboard.recentWarranties"), route("warranty-lookup"));
    content.append(
        columns(approvals.card, expiringPanel(data.expiringSoon, false)),
        monthlyPanel(data.charts, [
            { key: "warranties", label: localText("Warranties", "Dammaanado"), tone: "tone-emerald" },
            { key: "claims", label: localText("Claims", "Codsiyo"), tone: "tone-amber" }
        ], localText("Monthly warranties and claims", "Dammaanadaha iyo codsiyada bishii")),
        columns(
            distributionPanel(localText("COVERAGE", "DABOOLISTA"), localText("Warranty status", "Xaaladda dammaanadda"), warrantyStatusEntries(data.charts?.warrantyStatus ?? data.warranties)),
            distributionPanel(localText("CLAIMS", "CODSIYADA"), localText("Claim status", "Xaaladda codsiyada"), claimStatusEntries(data.charts?.claimStatus ?? data.claims))
        ),
        columns(claims.card, repairs.card),
        columns(
            warranties.card,
            shortcutPanel(localText("Management", "Maamulka"), [
                shortcut(route("reports"), "chart", localText("Open reports", "Fur warbixinnada"), localText("Summary, monthly trends and printable lists", "Soo koobid, isbeddellada bisha iyo liisas la daabici karo")),
                shortcut(route("warranty-registration"), "shield", t("dashboard.registerWarranty"), t("dashboard.registerWarrantyHint"), "shortcut-blue"),
                shortcut(route("claims"), "clipboard", localText("Review claims", "Dib u eeg codsiyada"), localText("Approve, reject, resolve or close", "Oggolow, diid, xalli ama xir"))
            ])
        )
    );
    return Promise.all([
        fillList(approvals.body, "/replacements?status=pending&limit=5", (row) => renderServiceRow(row, "replacement"),
            localText("No replacements are waiting", "Beddel sugaya ma jiro"), localText("New requests from staff will appear here.", "Codsiyada cusub ee shaqaalaha halkan ayay ka muuqan doonaan.")),
        fillList(claims.body, "/claims?limit=5", (row) => renderClaimRow(row), t("common.emptyTitle"), t("common.emptyDescription")),
        fillList(repairs.body, "/repairs?limit=5", (row) => renderServiceRow(row, "repair"), t("common.emptyTitle"), t("common.emptyDescription")),
        fillList(warranties.body, "/warranties?limit=5", (row) => renderWarrantyRow(row), t("common.emptyTitle"), t("common.emptyDescription"))
    ]);
}

function renderStaff(data, content) {
    const work = data.workload ?? {};
    const mine = work.registeredByMe ?? {};
    setMetrics([
        createMetric(t("dashboard.claimsAwaitingReview"), work.claimsAwaitingDecision, "clipboard", "amber", "", `${route("claims")}&status=submitted`),
        createMetric(localText("Approved, no service yet", "La oggolaaday, adeeg weli ma bilaabmin"), work.approvedClaimsWithoutService, "clipboard", "violet", localText("Open a repair or request a replacement", "Fur dayactir ama codso beddel"), `${route("claims")}&status=approved`),
        createMetric(localText("Repair queue", "Safka dayactirka"), work.openRepairs, "wrench", "blue", localText("Requested and in progress", "La codsaday iyo socda"), route("repairs")),
        createMetric(localText("Replacements to complete", "Beddel la dhammaystirayo"), work.replacementsReadyToFinalize, "arrows", "", localText(`${numberText(work.replacementsAwaitingManager)} waiting for a manager`, `${numberText(work.replacementsAwaitingManager)} sugaya maareeye`), `${route("replacements")}&status=approved`),
        createMetric(localText("My registrations today", "Diiwaangelintayda maanta"), mine.warrantiesToday, "shield-check", "", localText(`${numberText(mine.warrantiesLast30Days)} in the last 30 days`, `${numberText(mine.warrantiesLast30Days)} 30-kii maalmood ee la soo dhaafay`)),
        createMetric(t("dashboard.expiredWarranties"), data.warranties?.expired, "clock", "amber", localText(`${numberText(data.expiringSoon?.total)} end within 30 days`, `${numberText(data.expiringSoon?.total)} ayaa 30 maalmood gudahood dhammaanaya`), `${route("warranty-lookup")}&status=expired`)
    ]);
    const claims = panel(localText("WORK QUEUE", "SAFKA SHAQADA"), localText("Claims awaiting a decision", "Codsiyo sugaya go'aan"), `${route("claims")}&status=submitted`);
    const repairs = panel(localText("SERVICE", "ADEEGGA"), localText("Repair queue", "Safka dayactirka"), route("repairs"));
    const replacements = panel(localText("READY TO COMPLETE", "DIYAAR U AH DHAMMAYSTIR"), localText("Approved replacements", "Beddel la oggolaaday"), `${route("replacements")}&status=approved`);
    content.append(
        columns(
            shortcutPanel(t("dashboard.commonTasks"), [
                shortcut(`${route("customers")}&new=1`, "users", localText("Register a customer", "Diiwaangeli macmiil"), localText("Add a new customer record", "Ku dar diiwaan macmiil cusub")),
                shortcut(`${route("products")}&new=1`, "box", t("dashboard.registerProduct"), t("dashboard.registerProductHint"), "shortcut-blue"),
                shortcut(route("warranty-registration"), "shield", t("dashboard.registerWarranty"), t("dashboard.registerWarrantyHint")),
                shortcut(route("qr-verification"), "qr", t("dashboard.verifyQr"), t("dashboard.verifyQrHint"), "shortcut-blue"),
                shortcut(route("customers"), "search", localText("Find a customer", "Raadi macmiil"), localText("Search by name, phone or email", "Ku raadi magac, telefoon ama iimayl")),
                shortcut(`${route("products")}#unitLookupForm`, "box", localText("Find a unit by serial or IMEI", "Ku raadi qalab lambarka taxanaha ama IMEI"), localText("See availability and warranty history", "Arag helitaanka iyo taariikhda dammaanadda"), "shortcut-blue")
            ]),
            claims.card
        ),
        columns(repairs.card, replacements.card),
        quickSearchPanel()
    );
    return Promise.all([
        fillList(claims.body, "/claims?status=submitted&limit=5", (row) => renderClaimRow(row),
            localText("No claims are waiting", "Codsi sugaya ma jiro"), localText("New claims will appear here.", "Codsiyada cusub halkan ayay ka muuqan doonaan.")),
        fillList(repairs.body, "/repairs?status=in_progress&limit=5", (row) => renderServiceRow(row, "repair"),
            localText("No repairs in progress", "Dayactir socda ma jiro"), localText("Repairs you open from approved claims appear here.", "Dayactirka aad ka furto codsiyada la oggolaaday halkan ayuu ka muuqdaa.")),
        fillList(replacements.body, "/replacements?status=approved&limit=5", (row) => renderServiceRow(row, "replacement"),
            localText("Nothing to complete", "Wax la dhammaystiro ma jiro"), localText("Replacements approved by a manager appear here.", "Beddelka maareeyuhu oggolaaday halkan ayuu ka muuqdaa."))
    ]);
}

function quickSearchPanel() {
    const { card, body } = panel(t("dashboard.quickVerifyEyebrow"), t("dashboard.quickVerifyTitle"), "", "", "dashboard-wide quick-search-card");
    const form = makeElement("form", "search-form");
    form.id = "warrantySearchForm";
    const typeLabel = makeElement("label", "sr-only", t("dashboard.searchType"));
    typeLabel.htmlFor = "searchType";
    const select = makeElement("select");
    select.id = "searchType";
    select.name = "searchType";
    for (const [value, key] of [["imei", "dashboard.imei"], ["serialNumber", "dashboard.serialNumber"], ["customer", "dashboard.customer"], ["product", "dashboard.product"]]) {
        const option = makeElement("option", "", t(key));
        option.value = value;
        select.append(option);
    }
    const valueLabel = makeElement("label", "sr-only", t("dashboard.searchValue"));
    valueLabel.htmlFor = "searchValue";
    const input = makeElement("input");
    input.id = "searchValue";
    input.name = "searchValue";
    input.type = "search";
    input.maxLength = 160;
    input.placeholder = t("dashboard.searchPlaceholder");
    const submit = makeElement("button", "button button-primary");
    submit.type = "submit";
    submit.id = "searchSubmit";
    submit.append(buildIcon("search"), makeElement("span", "", t("dashboard.search")));
    form.append(typeLabel, select, valueLabel, input, submit);
    const results = makeElement("div", "search-results");
    results.id = "warrantySearchResults";
    results.setAttribute("aria-live", "polite");
    form.addEventListener("submit", (event) => void runWarrantySearch(event, results, submit));
    body.append(makeElement("p", "muted", t("dashboard.quickVerifyDescription")), form, results);
    return card;
}

async function runWarrantySearch(event, results, submit) {
    event.preventDefault();
    const form = event.currentTarget;
    const type = form.elements.searchType.value;
    let value = form.elements.searchValue.value.trim();
    if (!value) {
        results.replaceChildren(createEmptyState(t("common.noResultsTitle"), t("dashboard.searchRequired")));
        form.elements.searchValue.focus();
        return;
    }
    if (type === "imei") {
        value = value.replace(/\s+/g, "");
        if (!/^\d{15}$/.test(value)) {
            results.replaceChildren(createEmptyState(t("common.noResultsTitle"), localText("An IMEI must contain exactly 15 digits.", "IMEI-gu waa inuu ka koobnaadaa 15 lambar oo keliya.")));
            return;
        }
    }
    setButtonLoading(submit, true);
    results.setAttribute("aria-busy", "true");
    try {
        const response = await apiRequest(`/warranties?${new URLSearchParams({ [type]: value, limit: "10" })}`);
        const rows = requireRecordList(response);
        results.removeAttribute("aria-busy");
        if (rows.length === 0) {
            results.replaceChildren(createEmptyState(t("common.noResultsTitle"), t("dashboard.noWarrantyMatch"), { icon: "search" }));
            return;
        }
        results.replaceChildren(
            makeElement("p", "eyebrow search-result-label", `${t("dashboard.searchResults")} · ${numberText(response.meta.total)}`),
            ...rows.map((row) => renderWarrantyRow(row))
        );
    } catch (error) {
        results.removeAttribute("aria-busy");
        results.replaceChildren(createEmptyState(t("common.requestErrorTitle"), errorMessage(error, t), { error: true }));
    } finally {
        setButtonLoading(submit, false);
    }
}

function warrantyCardTile(warranty) {
    const tile = makeElement("a", `warranty-tile status-tile-${warranty.status}`);
    tile.href = route("my-warranties", warranty.id);
    const top = makeElement("div", "warranty-tile-top");
    top.append(productImage(warranty, "md"), statusBadge(warranty.status));
    const days = daysUntil(warranty.expiresOn);
    const remaining = warranty.status === "active" && days !== null
        ? localText(days > 0 ? `${countText(days, "day", "days")} of coverage left` : "Coverage ends today", days > 0 ? `${countText(days, "maalin", "maalmood")} oo daboolis ah ayaa haray` : "Dammaanaddu maanta ayay dhammaanaysaa")
        : warranty.status === "transferred"
            ? localText("Moved to a replacement unit", "Loo wareejiyey qalab beddel ah")
            : localText(`Ended ${formatDate(warranty.expiresOn)}`, `Dhammaaday ${formatDate(warranty.expiresOn)}`);
    tile.append(
        top,
        makeElement("strong", "warranty-tile-name", productName(warranty)),
        makeElement("span", "warranty-tile-ref", referenceNumber("warranty", warranty.id)),
        makeElement("span", "warranty-tile-meta", remaining)
    );
    if (warranty.status === "active" && days !== null && warranty.coverageDurationDays > 0) {
        const progress = makeElement("span", "coverage-meter");
        const fill = makeElement("span");
        fill.style.width = `${Math.max(0, Math.min(100, (days / warranty.coverageDurationDays) * 100))}%`;
        progress.append(fill);
        progress.setAttribute("aria-hidden", "true");
        tile.append(progress);
    }
    return tile;
}

function renderCustomer(data, content, user) {
    if (data.linked === false) {
        setMetrics([]);
        content.append(createEmptyState(
            localText("Your account is not linked to a customer record", "Akoonkaagu kuma xirna diiwaan macmiil"),
            localText("Ask the store to link your account so your warranties appear here.", "Weydii dukaanka inay akoonkaaga ku xiraan si dammaanadahaagu halkan uga muuqdaan."),
            { icon: "users" }
        ));
        return Promise.resolve();
    }
    const openClaims = count(data.claims, "submitted", "approved", "in_repair");
    setMetrics([
        createMetric(localText("My warranties", "Dammaanadahayga"), data.warranties?.total, "shield-check", "", localText(`${numberText(data.warranties?.active)} active · ${numberText(data.warranties?.expired)} expired`, `${numberText(data.warranties?.active)} firfircoon · ${numberText(data.warranties?.expired)} dhacay`), route("my-warranties")),
        createMetric(localText("Active coverage", "Daboolis firfircoon"), data.warranties?.active, "shield", "blue", localText(`${numberText(data.expiringSoon?.total)} ending within 30 days`, `${numberText(data.expiringSoon?.total)} ayaa 30 maalmood gudahood dhammaanaya`), `${route("my-warranties")}&status=active`),
        createMetric(localText("Expired coverage", "Daboolis dhacday"), data.warranties?.expired, "clock", "amber", localText("You can still view these cards", "Weli waad arki kartaa kaararkan"), `${route("my-warranties")}&status=expired`),
        createMetric(localText("Open claims", "Codsiyo furan"), openClaims, "clipboard", "violet", localText(`${countText(count(data.repairs, "requested", "in_progress"), "repair", "repairs")} in progress`, `${numberText(count(data.repairs, "requested", "in_progress"))} dayactir socda`), route("claim-tracking"))
    ]);
    const cards = panel(localText("YOUR COVERAGE", "DABOOLISTAADA"), localText("Digital warranty cards", "Kaararka dammaanadda dijitaalka ah"), route("my-warranties"), "", "dashboard-wide");
    const claims = panel(localText("YOUR REQUESTS", "CODSIYADAADA"), localText("Claim progress", "Horumarka codsiyada"), route("claim-tracking"));
    const repairs = panel(localText("SERVICE", "ADEEGGA"), localText("Repairs and replacements", "Dayactirka iyo beddelka"), route("repairs"));
    content.append(
        cards.card,
        columns(claims.card, repairs.card),
        columns(
            expiringPanel(data.expiringSoon, true),
            shortcutPanel(localText("Quick actions", "Ficillo degdeg ah"), [
                shortcut(route("submit-claim"), "clipboard", localText("Submit a claim", "Gudbi codsi"), localText("Report a problem with a covered product", "Soo sheeg dhibaato alaab daboolan")),
                // Phase 6I: orders, devices with days left, and the shop.
                shortcut(route("my-orders"), "receipt", localText("My orders", "Dalabyadayda"), localText("Track online orders and store purchases", "La soco dalabyada online iyo iibka dukaanka"), "shortcut-blue"),
                shortcut(route("my-devices"), "phone", localText("My devices", "Qalabkayga"), localText("Warranty days left for each device", "Maalmaha dammaanadda ee haray qalab kasta")),
                shortcut("?page=shop", "bag", localText("Shop", "Dukaanka"), localText("Phones and laptops with a warranty", "Taleefanno iyo laabtoobyo dammaanad leh"), "shortcut-blue"),
                shortcut(route("qr-verification"), "qr", t("dashboard.verifyQr"), localText("Check a warranty code", "Hubi koodhka dammaanadda")),
                shortcut(route("profile"), "id-card", localText("Profile and security", "Xogta iyo ammaanka"), localText("Update your details and password", "Cusboonaysii xogtaada iyo furaha sirta")),
                shortcut(route("settings"), "settings", localText("Language and appearance", "Luqadda iyo muuqaalka"), localText("English or Somali, light or dark", "Ingiriis ama Soomaali, iftiin ama madow"), "shortcut-blue")
            ])
        )
    );
    const fillCards = async () => {
        cards.body.replaceChildren(makeElement("p", "muted", localText("Loading…", "Waa la rarayaa…")));
        try {
            const rows = requireRecordList(await apiRequest("/warranties?limit=6"));
            if (rows.length === 0) {
                cards.body.replaceChildren(createEmptyState(
                    localText("No registered products yet", "Weli alaab diiwaangashan ma jirto"),
                    localText("When the store registers a product for you, its warranty card appears here.", "Marka dukaanku kuu diiwaangeliyo alaab, kaarka dammaanaddeedu halkan ayuu ka muuqanayaa."),
                    { icon: "shield" }
                ));
                return;
            }
            const grid = makeElement("div", "warranty-tile-grid");
            grid.append(...rows.map(warrantyCardTile));
            cards.body.replaceChildren(grid);
        } catch (error) {
            cards.body.replaceChildren(createEmptyState(t("common.requestErrorTitle"), errorMessage(error, t), { error: true, onRetry: fillCards }));
        }
    };
    const fillService = async () => {
        repairs.body.replaceChildren(makeElement("p", "muted", localText("Loading…", "Waa la rarayaa…")));
        try {
            const [repairRows, replacementRows] = await Promise.all([
                apiRequest("/repairs?limit=4").then(requireRecordList),
                apiRequest("/replacements?limit=4").then(requireRecordList)
            ]);
            const rows = [...repairRows.map((row) => renderServiceRow(row, "repair", true)), ...replacementRows.map((row) => renderServiceRow(row, "replacement", true))];
            if (rows.length === 0) {
                repairs.body.replaceChildren(createEmptyState(
                    localText("No repairs or replacements", "Dayactir ama beddel ma jiro"),
                    localText("When the service team works on one of your claims, the progress appears here.", "Marka kooxda adeeggu ka shaqeyso codsigaaga, horumarku halkan ayuu ka muuqanayaa.")
                ));
                return;
            }
            const list = makeElement("div", "record-list");
            list.append(...rows);
            repairs.body.replaceChildren(list);
        } catch (error) {
            repairs.body.replaceChildren(createEmptyState(t("common.requestErrorTitle"), errorMessage(error, t), { error: true, onRetry: fillService }));
        }
    };
    void user;
    return Promise.all([
        fillCards(),
        fillList(claims.body, "/claims?limit=5", (row) => renderClaimRow(row, true),
            localText("No claims yet", "Weli codsi ma jiro"), localText("Submit a claim if a covered product develops a fault.", "Gudbi codsi haddii alaab daboolan ay cillad yeelato.")),
        fillService()
    ]);
}

export async function renderDashboard(user) {
    const pageTitle = document.getElementById("dashboardHeading");
    const subtitle = document.getElementById("dashboardWelcome");
    const eyebrow = document.getElementById("dashboardEyebrow");
    const date = document.getElementById("todayDate");
    const content = document.getElementById("dashboardRoleContent");
    const roleContent = {
        administrator: ["dashboard.adminTitle", "dashboard.adminSubtitle"],
        manager: ["dashboard.managerTitle", "dashboard.managerSubtitle"],
        staff: ["dashboard.staffTitle", "dashboard.staffSubtitle"],
        customer: ["dashboard.customerTitle", "dashboard.customerSubtitle"]
    };
    const copy = roleContent[user.role];
    if (!copy || !content) return;

    document.body.classList.toggle("customer-shell", user.role === "customer");
    pageTitle.textContent = t(copy[0]);
    const hour = new Date().getHours();
    const greeting = hour < 12 ? localText("Good morning", "Subax wanaagsan") : hour < 18 ? localText("Good afternoon", "Galab wanaagsan") : localText("Good evening", "Fiid wanaagsan");
    subtitle.textContent = `${greeting}, ${String(user.fullName).split(/\s+/)[0]}. ${t(copy[1])}`;
    eyebrow.textContent = t("dashboard.eyebrow");
    if (date) {
        date.dateTime = new Date().toISOString();
        date.textContent = formatLongDate(new Date());
    }

    const grid = document.getElementById("metricsSection");
    grid?.setAttribute("aria-busy", "true");
    content.replaceChildren();
    let data;
    try {
        const response = await apiRequest("/dashboard");
        data = response?.data;
        if (!isRecord(data) || data.role !== user.role) throw new ApiError(200, "INVALID_RESPONSE", "Unexpected dashboard response.");
    } catch (error) {
        grid?.removeAttribute("aria-busy");
        setMetrics([createEmptyState(t("common.requestErrorTitle"), errorMessage(error, t), { error: true, onRetry: () => void renderDashboard(user) })]);
        announce(t("common.requestErrorTitle"));
        return;
    }
    if (user.role === "administrator") await renderAdministrator(data, content);
    else if (user.role === "manager") await renderManager(data, content);
    else if (user.role === "staff") await renderStaff(data, content);
    else await renderCustomer(data, content, user);
    // Phase 5E: one short announcement instead of a live region around the dashboard.
    announce(t("common.screenReady").replace("{screen}", t(copy[0])));
}
