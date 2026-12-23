import { apiRequest, ApiError, errorMessage } from "./api.js";
import { formatDate, formatNumber, productName, referenceNumber } from "./format.js";
import { getLanguage, t } from "./i18n.js";
import { statusBadge } from "./module-ui.js";
import { productImage } from "./product-media.js";
import { buildIcon, createEmptyState, setButtonLoading } from "./ui.js";

function isRecord(value) {
    return value !== null && typeof value === "object" && !Array.isArray(value);
}

function requireRecordList(response) {
    if (!response || !Array.isArray(response.data) || !isRecord(response.meta)) {
        throw new ApiError(200, "INVALID_RESPONSE", "Unexpected list response.");
    }
    return response.data;
}

function requireTotal(response) {
    requireRecordList(response);
    const total = Number(response.meta.total);
    if (!Number.isInteger(total) || total < 0) {
        throw new ApiError(200, "INVALID_RESPONSE", "Invalid pagination metadata.");
    }
    return total;
}

function numberText(value) {
    return Number.isFinite(Number(value)) ? formatNumber(Number(value)) : "—";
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

function setContainerError(container, error, retry) {
    container.replaceChildren(createEmptyState(
        t("common.requestErrorTitle"),
        errorMessage(error, t) || t("dashboard.unavailable"),
        { error: true, onRetry: retry }
    ));
}

function setContainerEmpty(container, title = t("common.emptyTitle"), description = t("common.emptyDescription")) {
    container.replaceChildren(createEmptyState(title, description));
}

function createMetric(label, value, icon, tone = "", note = "") {
    const card = makeElement("article", "metric-card");
    const top = makeElement("div", "metric-top");
    top.append(makeElement("span", "metric-label", label));
    const iconWrap = makeElement("span", `metric-icon${tone ? ` ${tone}` : ""}`);
    iconWrap.append(buildIcon(icon));
    top.append(iconWrap);
    card.append(top, makeElement("div", "metric-value", numberText(value)));
    if (note) card.append(makeElement("p", "metric-note", note));
    return card;
}

function setMetrics(metrics) {
    const grid = document.getElementById("metricsSection");
    if (!grid) return;
    grid.replaceChildren(...metrics);
}

function renderWarrantyRow(warranty, customerView = false) {
    const row = makeElement("a", "record-row");
    const module = customerView ? "my-warranties" : "warranty-lookup";
    row.href = `?page=module&module=${module}&id=${encodeURIComponent(warranty.id)}`;
    const reference = referenceNumber("warranty", warranty.id);
    const thumb = makeElement("span", "record-thumb");
    thumb.append(productImage(warranty, "sm"));
    row.append(thumb);
    const title = productName(warranty) || t("dashboard.unknownProduct");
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
    const module = customerView ? "claim-tracking" : "claims";
    row.href = `?page=module&module=${module}&id=${encodeURIComponent(claim.id)}`;
    const title = `${t("dashboard.claimNumber")} ${referenceNumber("claim", claim.id)}`;
    row.setAttribute("aria-label", title);
    row.append(recordIcon("clipboard"));
    const description = typeof claim.description === "string" && claim.description.trim() !== ""
        ? claim.description.trim()
        : `${t("dashboard.warrantyRecord")} ${referenceNumber("warranty", claim.warrantyId)}`;
    appendRecordTitle(row, title, description);
    const trailing = makeElement("span", "record-trailing");
    trailing.append(statusBadge(claim.status));
    if (claim.createdAt) trailing.append(makeElement("small", "record-date", formatDate(claim.createdAt)));
    row.append(trailing);
    return row;
}

async function loadList(containerId, endpoint, renderRow, emptyTitle, emptyDescription) {
    const container = document.getElementById(containerId);
    if (!container) return;
    const load = async () => {
        container.setAttribute("aria-busy", "true");
        try {
            const response = await apiRequest(endpoint);
            const rows = requireRecordList(response);
            container.removeAttribute("aria-busy");
            if (rows.length === 0) {
                setContainerEmpty(container, emptyTitle, emptyDescription);
                return;
            }
            container.replaceChildren(...rows.map(renderRow));
        } catch (error) {
            container.removeAttribute("aria-busy");
            if (error instanceof DOMException && error.name === "AbortError") return;
            setContainerError(container, error, load);
        }
    };
    await load();
}

function requireDashboardSummary(response) {
    const data = response?.data;
    // An empty status map may arrive as [] from older API builds.
    if (isRecord(data)) {
        for (const key of ["claims", "repairs"]) {
            if (Array.isArray(data[key]) && data[key].length === 0) data[key] = {};
        }
    }
    const countPaths = [
        ["customers", "total"],
        ["products", "catalog"],
        ["products", "items"],
        ["warranties", "total"],
        ["warranties", "active"],
        ["warranties", "expired"],
        ["claims"],
        ["repairs"]
    ];
    const isCount = (value) => Number.isInteger(value) && value >= 0;
    if (!isRecord(data) || countPaths.some((path) => {
        let value = data;
        for (const key of path) value = value?.[key];
        return path.length === 1
            ? !isRecord(value) || Object.values(value).some((count) => !isCount(count))
            : !isCount(value);
    })) {
        throw new ApiError(200, "INVALID_RESPONSE", "Unexpected dashboard response.");
    }
    return data;
}

async function loadOperationsMetrics(role) {
    const grid = document.getElementById("metricsSection");
    grid.setAttribute("aria-busy", "true");
    try {
        const response = await apiRequest("/dashboard");
        const data = requireDashboardSummary(response);
        const submitted = Number(data.claims.submitted ?? 0);
        const inRepair = Number(data.claims.in_repair ?? 0);
        const metrics = [
            createMetric(t("dashboard.activeWarranties"), data.warranties.active, "shield-check", "", `${numberText(data.warranties.total)} ${t("dashboard.totalWarranties").toLocaleLowerCase()}`),
            createMetric(t("dashboard.claimsAwaitingReview"), submitted, "clipboard", "amber"),
            createMetric(t("dashboard.claimsInRepair"), inRepair, "wrench", "blue"),
            createMetric(t("dashboard.expiredWarranties"), data.warranties.expired, "clock", "amber"),
            createMetric(t("dashboard.products"), data.products.catalog, "box", "violet", `${numberText(data.products.items)} ${t("dashboard.itemCount")}`),
            createMetric(t("dashboard.customers"), data.customers.total, "users", "blue")
        ];
        grid.removeAttribute("aria-busy");
        setMetrics(metrics);
    } catch (error) {
        grid.removeAttribute("aria-busy");
        if (error instanceof DOMException && error.name === "AbortError") return;
        setMetrics([
            createEmptyState(
                t("common.requestErrorTitle"),
                errorMessage(error, t),
                { error: true, onRetry: () => loadOperationsMetrics(role) }
            )
        ]);
    }
}

async function loadStaffMetrics() {
    const grid = document.getElementById("metricsSection");
    grid.setAttribute("aria-busy", "true");
    try {
        const paths = ["/claims?status=submitted&limit=1", "/warranties?limit=1", "/customers?limit=1", "/products?limit=1"];
        const responses = await Promise.all(paths.map((path) => apiRequest(path)));
        const totals = responses.map(requireTotal);
        const metrics = [
            createMetric(t("dashboard.claimsAwaitingReview"), totals[0], "clipboard", "amber"),
            createMetric(t("dashboard.totalWarranties"), totals[1], "shield-check"),
            createMetric(t("dashboard.customers"), totals[2], "users", "blue"),
            createMetric(t("dashboard.products"), totals[3], "box", "violet")
        ];
        grid.removeAttribute("aria-busy");
        setMetrics(metrics);
    } catch (error) {
        grid.removeAttribute("aria-busy");
        if (error instanceof DOMException && error.name === "AbortError") return;
        setMetrics([
            createEmptyState(
                t("common.requestErrorTitle"),
                errorMessage(error, t),
                { error: true, onRetry: loadStaffMetrics }
            )
        ]);
    }
}

async function loadAdminMetrics() {
    const grid = document.getElementById("metricsSection");
    grid.setAttribute("aria-busy", "true");
    try {
        // The warranty list has no status filter, so only the overall total is shown here.
        const [warranties, roles] = await Promise.all([apiRequest("/warranties?limit=1"), apiRequest("/roles")]);
        const metrics = [
            createMetric(t("dashboard.totalWarranties"), requireTotal(warranties), "shield-check"),
            createMetric(t("dashboard.rolesConfigured"), Array.isArray(roles?.data) ? roles.data.length : 0, "key", "violet")
        ];
        grid.removeAttribute("aria-busy");
        setMetrics(metrics);
    } catch (error) {
        grid.removeAttribute("aria-busy");
        setMetrics([createEmptyState(t("common.requestErrorTitle"), errorMessage(error, t), { error: true, onRetry: loadAdminMetrics })]);
    }
}

async function loadCustomerLists() {
    const warrantyContainer = document.getElementById("customerWarranties");
    const claimContainer = document.getElementById("customerClaims");
    const warrantyCount = document.getElementById("customerWarrantyCount");
    const claimCount = document.getElementById("customerClaimCount");
    const fetchOwnedList = async (container, countElement, endpoint, renderRow, emptyCopy) => {
        const load = async () => {
            container.setAttribute("aria-busy", "true");
            try {
                const response = await apiRequest(endpoint);
                const rows = requireRecordList(response);
                const total = requireTotal(response);
                countElement.textContent = numberText(total);
                container.removeAttribute("aria-busy");
                if (rows.length === 0) {
                    setContainerEmpty(container, emptyCopy[0], emptyCopy[1]);
                    return;
                }
                container.replaceChildren(...rows.map(renderRow));
                if (total > rows.length) {
                    container.append(makeElement(
                        "p",
                        "muted record-date",
                        `${t("dashboard.showingRecords")} ${numberText(rows.length)} ${t("dashboard.ofRecords")} ${numberText(total)}`
                    ));
                }
            } catch (error) {
                container.removeAttribute("aria-busy");
                if (error instanceof DOMException && error.name === "AbortError") return;
                setContainerError(container, error, load);
            }
        };
        await load();
    };

    await Promise.all([
        fetchOwnedList(
            warrantyContainer,
            warrantyCount,
            "/warranties?limit=5",
            (row) => renderWarrantyRow(row, true),
            [t("common.emptyTitle"), t("common.emptyDescription")]
        ),
        fetchOwnedList(
            claimContainer,
            claimCount,
            "/claims?limit=5",
            (row) => renderClaimRow(row, true),
            [t("common.emptyTitle"), t("common.emptyDescription")]
        )
    ]);
}

async function runWarrantySearch(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const type = form.elements.searchType.value;
    const value = form.elements.searchValue.value.trim();
    const results = document.getElementById("warrantySearchResults");
    const button = document.getElementById("searchSubmit");
    if (!value) {
        results.replaceChildren(createEmptyState(t("common.noResultsTitle"), t("dashboard.searchRequired")));
        form.elements.searchValue.focus();
        return;
    }
    const query = new URLSearchParams({ [type]: value, limit: "25" });
    const endpoint = `/warranties?${query.toString()}`;
    setButtonLoading(button, true);
    const label = button.querySelector("span");
    if (label) label.textContent = t("dashboard.searching");
    results.setAttribute("aria-busy", "true");
    results.replaceChildren();
    try {
        const response = await apiRequest(endpoint);
        const rows = requireRecordList(response);
        results.removeAttribute("aria-busy");
        if (rows.length === 0) {
            results.replaceChildren(createEmptyState(t("common.noResultsTitle"), t("dashboard.noWarrantyMatch"), { icon: "search" }));
            return;
        }
        results.replaceChildren(
            makeElement("p", "eyebrow search-result-label", `${t("dashboard.searchResults")} · ${numberText(requireTotal(response))}`),
            ...rows.map((row) => renderWarrantyRow(row, false))
        );
    } catch (error) {
        results.removeAttribute("aria-busy");
        if (error instanceof DOMException && error.name === "AbortError") return;
        results.replaceChildren(createEmptyState(
            t("common.requestErrorTitle"),
            errorMessage(error, t),
            { error: true, icon: "alert" }
        ));
    } finally {
        setButtonLoading(button, false);
    }
}

export async function renderDashboard(user) {
    const pageTitle = document.getElementById("dashboardHeading");
    const subtitle = document.getElementById("dashboardWelcome");
    const eyebrow = document.getElementById("dashboardEyebrow");
    const date = document.getElementById("todayDate");
    const roleContent = {
        administrator: ["dashboard.adminTitle", "dashboard.adminSubtitle"],
        manager: ["dashboard.managerTitle", "dashboard.managerSubtitle"],
        staff: ["dashboard.staffTitle", "dashboard.staffSubtitle"],
        customer: ["dashboard.customerTitle", "dashboard.customerSubtitle"]
    };
    const copy = roleContent[user.role];
    if (!copy) return;

    document.body.classList.toggle("customer-shell", user.role === "customer");
    pageTitle.textContent = t(copy[0]);
    subtitle.textContent = `${t("dashboard.greeting")}, ${user.fullName}. ${t(copy[1])}`;
    eyebrow.textContent = t("dashboard.eyebrow");
    if (date) {
        date.dateTime = new Date().toISOString();
        date.textContent = new Intl.DateTimeFormat(getLanguage() === "so" ? "so-SO" : "en-GB", {
            weekday: "short",
            day: "numeric",
            month: "short",
            year: "numeric"
        }).format(new Date());
    }

    const customerSections = document.getElementById("customerDashboardSections");
    const staffSections = document.getElementById("staffDashboardSections");
    const operationsSections = document.getElementById("operationsSections");
    const quickSearch = document.getElementById("quickSearchSection");
    const adminSections = document.getElementById("adminDashboardSections");
    customerSections.hidden = user.role !== "customer";
    staffSections.hidden = user.role !== "staff";
    operationsSections.hidden = user.role !== "manager";
    if (adminSections) adminSections.hidden = user.role !== "administrator";
    quickSearch.hidden = user.role !== "staff";

    if (user.role === "customer") {
        document.getElementById("metricsSection").hidden = true;
        await loadCustomerLists();
        return;
    }
    document.getElementById("metricsSection").hidden = false;

    if (user.role === "staff") {
        await Promise.all([
            loadStaffMetrics(),
            loadList("staffClaims", "/claims?status=submitted&limit=5", renderClaimRow, t("common.emptyTitle"), t("common.emptyDescription"))
        ]);
        const form = document.getElementById("warrantySearchForm");
        if (form && form.dataset.bound !== "true") {
            form.dataset.bound = "true";
            form.addEventListener("submit", runWarrantySearch);
        }
        return;
    }

    if (user.role === "administrator") {
        await Promise.all([
            loadAdminMetrics(),
            loadList("adminWarranties", "/warranties?limit=5", (row) => renderWarrantyRow(row), t("common.emptyTitle"), t("common.emptyDescription"))
        ]);
        return;
    }

    await Promise.all([
        loadOperationsMetrics(user.role),
        loadList("recentClaims", "/claims?limit=5", renderClaimRow, t("common.emptyTitle"), t("common.emptyDescription")),
        loadList("recentWarranties", "/warranties?limit=5", (row) => renderWarrantyRow(row), t("common.emptyTitle"), t("common.emptyDescription"))
    ]);
}
