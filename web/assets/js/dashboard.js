import { apiRequest, ApiError, errorMessage } from "./api.js";
import { getLanguage, t } from "./i18n.js";
import { buildIcon, createEmptyState, setButtonLoading } from "./ui.js";

const knownStatuses = new Set([
    "active", "expired", "revoked", "submitted", "approved", "rejected",
    "in_repair", "resolved", "closed", "requested", "in_progress",
    "completed", "cancelled", "pending", "finalized"
]);

function isRecord(value) {
    return value !== null && typeof value === "object" && !Array.isArray(value);
}

function requireRecordList(response) {
    if (!response || !Array.isArray(response.data) || !isRecord(response.meta)) {
        throw new ApiError(200, "INVALID_RESPONSE", "The API returned an unexpected list response.");
    }
    return response.data;
}

function requireTotal(response) {
    requireRecordList(response);
    const total = Number(response.meta.total);
    if (!Number.isInteger(total) || total < 0) {
        throw new ApiError(200, "INVALID_RESPONSE", "The API returned invalid pagination metadata.");
    }
    return total;
}

function numberText(value) {
    if (!Number.isFinite(Number(value))) return "—";
    return new Intl.NumberFormat(getLanguage() === "so" ? "so-SO" : "en").format(Number(value));
}

function formatDate(value) {
    if (typeof value !== "string" || value === "") return "—";
    const date = /^\d{4}-\d{2}-\d{2}$/.test(value)
        ? new Date(`${value}T00:00:00`)
        : new Date(value);
    if (Number.isNaN(date.getTime())) return value;
    return new Intl.DateTimeFormat(getLanguage() === "so" ? "so-SO" : "en-GB", {
        day: "numeric",
        month: "short",
        year: "numeric"
    }).format(date);
}

function makeElement(tag, className = "", text = "") {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== "") element.textContent = String(text);
    return element;
}

function statusBadge(status) {
    const safeStatus = typeof status === "string" && knownStatuses.has(status) ? status : "";
    const badge = makeElement("span", `status-badge${safeStatus ? ` status-${safeStatus}` : ""}`);
    badge.textContent = safeStatus ? t(`status.${safeStatus}`) : (typeof status === "string" ? status : "—");
    return badge;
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
    row.setAttribute("aria-label", `${t("dashboard.warrantyRecord")} #${warranty.id ?? "—"}`);
    row.append(recordIcon("shield"));
    const productName = [warranty.brand, warranty.model].filter((part) => typeof part === "string" && part !== "").join(" ");
    const identifier = warranty.imei || warranty.serialNumber || "";
    const title = productName || `${t("dashboard.warrantyRecord")} #${warranty.id ?? "—"}`;
    const details = [];
    if (!customerView && typeof warranty.customerName === "string") details.push(warranty.customerName);
    if (identifier) details.push(`${t("dashboard.productIdentifier")}: ${identifier}`);
    if (warranty.sku) details.push(`SKU ${warranty.sku}`);
    appendRecordTitle(row, title, details.join(" · ") || t("dashboard.unknownProduct"));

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
    row.setAttribute("aria-label", `${t("dashboard.claimNumber")} #${claim.id ?? "—"}`);
    row.append(recordIcon("clipboard"));
    const title = `${t("dashboard.claimNumber")} #${claim.id ?? "—"}`;
    const description = typeof claim.description === "string" && claim.description.trim() !== ""
        ? claim.description.trim()
        : `${t("dashboard.warrantyRecord")} #${claim.warrantyId ?? "—"}`;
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
        throw new ApiError(200, "INVALID_RESPONSE", "The API returned an unexpected dashboard response.");
    }
    return data;
}

async function loadOperationsMetrics(role) {
    const grid = document.getElementById("metricsSection");
    grid.setAttribute("aria-busy", "true");
    try {
        const response = await apiRequest("/dashboard");
        const data = requireDashboardSummary(response);
        let metrics;
        if (role === "administrator") {
            metrics = [
                createMetric(t("dashboard.customers"), data.customers.total, "users", "blue"),
                createMetric(t("dashboard.products"), data.products.catalog, "box", "violet", `${numberText(data.products.items)} ${t("dashboard.itemCount")}`),
                createMetric(t("dashboard.activeWarranties"), data.warranties.active, "shield-check"),
                createMetric(t("dashboard.expiredWarranties"), data.warranties.expired, "clock", "amber"),
                createMetric(t("dashboard.totalWarranties"), data.warranties.total, "clipboard", "blue")
            ];
        } else {
            const submitted = Number(data.claims.submitted ?? 0);
            const inRepair = Number(data.claims.in_repair ?? 0);
            metrics = [
                createMetric(t("dashboard.activeWarranties"), data.warranties.active, "shield-check"),
                createMetric(t("dashboard.claimsSubmitted"), submitted, "clipboard", "amber"),
                createMetric(t("dashboard.claimsInRepair"), inRepair, "wrench", "blue"),
                createMetric(t("dashboard.productsRegistered"), data.products.items, "box", "violet"),
                createMetric(t("dashboard.customers"), data.customers.total, "users", "blue")
            ];
        }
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
        const paths = ["/customers?limit=1", "/products?limit=1", "/warranties?limit=1", "/claims?limit=1"];
        const responses = await Promise.all(paths.map((path) => apiRequest(path)));
        const totals = responses.map(requireTotal);
        const metrics = [
            createMetric(t("dashboard.customers"), totals[0], "users", "blue"),
            createMetric(t("dashboard.products"), totals[1], "box", "violet"),
            createMetric(t("dashboard.totalWarranties"), totals[2], "shield-check"),
            createMetric(t("dashboard.claimsSubmitted"), totals[3], "clipboard", "amber")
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
    const managerLimits = document.getElementById("managerLimits");
    customerSections.hidden = user.role !== "customer";
    staffSections.hidden = user.role !== "staff";
    operationsSections.hidden = !["administrator", "manager"].includes(user.role);
    quickSearch.hidden = user.role !== "staff";
    managerLimits.hidden = user.role !== "manager";

    if (user.role === "customer") {
        document.getElementById("metricsSection").hidden = true;
        await loadCustomerLists();
        return;
    }
    document.getElementById("metricsSection").hidden = false;

    if (user.role === "staff") {
        await Promise.all([
            loadStaffMetrics(),
            loadList("staffClaims", "/claims?limit=5", renderClaimRow, t("common.emptyTitle"), t("common.emptyDescription"))
        ]);
        const form = document.getElementById("warrantySearchForm");
        if (form && form.dataset.bound !== "true") {
            form.dataset.bound = "true";
            form.addEventListener("submit", runWarrantySearch);
        }
        return;
    }

    await Promise.all([
        loadOperationsMetrics(user.role),
        loadList("recentClaims", "/claims?limit=5", renderClaimRow, t("common.emptyTitle"), t("common.emptyDescription")),
        loadList("recentWarranties", "/warranties?limit=5", (row) => renderWarrantyRow(row), t("common.emptyTitle"), t("common.emptyDescription"))
    ]);
}
