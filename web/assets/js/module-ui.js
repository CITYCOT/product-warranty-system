import { ApiError, apiRequest, errorMessage } from "./api.js";
import { getLanguage, t } from "./i18n.js";
import { formatImei, formatNumber, initials } from "./format.js";

export function localText(english, somali) {
    return getLanguage() === "so" ? somali : english;
}

export function node(tag, className = "", text = "") {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text !== "") element.textContent = String(text);
    return element;
}

export function link(href, label, className = "text-link") {
    const anchor = node("a", className, label);
    anchor.href = href;
    return anchor;
}

export function button(label, className = "button button-secondary", type = "button") {
    const control = node("button", className, label);
    control.type = type;
    return control;
}

export function preserveFilterState(form) {
    form.dataset.rerunAfterRestore = "true";
    return form;
}

export function createPage(root, title, description, eyebrow = t("nav.workspace")) {
    root.replaceChildren();
    const heading = node("section", "page-heading module-heading");
    const copy = node("div");
    copy.append(node("p", "eyebrow", eyebrow), node("h1", "", title), node("p", "muted", description));
    heading.append(copy);
    const content = node("div", "module-content");
    root.append(heading, content);
    return content;
}

export function createCard(title, description = "") {
    const card = node("section", "surface-card module-card");
    if (title) card.append(node("h2", "module-card-title", title));
    if (description) card.append(node("p", "muted module-card-description", description));
    return card;
}

export function createField({
    label,
    name,
    type = "text",
    required = false,
    value = "",
    placeholder = "",
    maxLength,
    min,
    max,
    step,
    help,
    options,
    autocomplete,
    rows,
    inputMode,
    pattern,
    blankLabel,
    disabled = false
}) {
    const wrapper = node("div", "form-field");
    const inputId = `field-${name}`;
    const labelElement = node("label", "", label);
    labelElement.htmlFor = inputId;
    let control;
    if (options) {
        control = node("select", "form-control");
        const blank = node("option", "", blankLabel ?? localText("Choose an option", "Dooro ikhtiyaar"));
        blank.value = "";
        control.append(blank);
        for (const option of options) {
            const element = node("option", "", option.label);
            element.value = String(option.value);
            control.append(element);
        }
    } else if (rows) {
        control = node("textarea", "form-control");
        control.rows = rows;
    } else {
        control = node("input", "form-control");
        control.type = type;
    }
    control.id = inputId;
    control.name = name;
    control.required = required;
    control.disabled = disabled;
    if (value !== "") control.value = String(value);
    if (placeholder) control.placeholder = placeholder;
    if (maxLength) control.maxLength = maxLength;
    if (min !== undefined) control.min = String(min);
    if (max !== undefined) control.max = String(max);
    if (step !== undefined) control.step = String(step);
    if (autocomplete) control.autocomplete = autocomplete;
    if (inputMode) control.inputMode = inputMode;
    if (pattern) control.pattern = pattern;
    if (rows && value) control.value = value;
    wrapper.append(labelElement, control);
    if (help) {
        const helpText = node("small", "field-help", help);
        helpText.id = `${inputId}-help`;
        control.setAttribute("aria-describedby", helpText.id);
        wrapper.append(helpText);
    }
    const error = node("small", "field-error");
    error.id = `${inputId}-error`;
    error.setAttribute("aria-live", "polite");
    wrapper.append(error);
    return { wrapper, control, error };
}

export function formGrid(...fields) {
    const grid = node("div", "form-grid");
    for (const field of fields) grid.append(field.wrapper);
    return grid;
}

export function table(headers, rows, emptyMessage) {
    const wrapper = node("div", "table-scroll");
    const tableElement = node("table", "data-table");
    const head = node("thead");
    const headerRow = node("tr");
    for (const title of headers) headerRow.append(node("th", "", title));
    head.append(headerRow);
    const body = node("tbody");
    for (const values of rows) {
        const row = node("tr");
        for (const value of values) {
            const cell = node("td");
            if (value instanceof Node) cell.append(value);
            else cell.textContent = value === null || value === undefined || value === "" ? "—" : String(value);
            row.append(cell);
        }
        body.append(row);
    }
    if (rows.length === 0) {
        const row = node("tr");
        const cell = node("td", "table-empty", emptyMessage);
        cell.colSpan = headers.length;
        row.append(cell);
        body.append(row);
    }
    tableElement.append(head, body);
    wrapper.append(tableElement);
    return wrapper;
}

const knownStatuses = new Set([
    "active", "expired", "revoked", "submitted", "approved", "rejected", "in_repair",
    "resolved", "closed", "requested", "in_progress", "completed", "cancelled", "pending", "finalized",
    "transferred"
]);

/** Translated, colour-coded status label shared by every screen. */
export function statusBadge(status) {
    const value = typeof status === "string" && knownStatuses.has(status) ? status : "unknown";
    const badge = node("span", `status-badge status-${value}`, t(`status.${value}`));
    return badge;
}

/** Definition list of label/value pairs; values may be text or DOM nodes. */
export function detailGrid(entries) {
    const list = node("dl", "detail-grid");
    for (const [label, value] of entries) {
        const item = node("div", "detail-item");
        const valueCell = node("dd");
        if (value instanceof Node) valueCell.append(value);
        else valueCell.textContent = displayValue(value);
        item.append(node("dt", "", label), valueCell);
        list.append(item);
    }
    return list;
}

/** Initials avatar used in directories and profile headers. */
export function avatar(name, className = "avatar-initials") {
    const element = node("span", className, initials(name));
    element.setAttribute("aria-hidden", "true");
    return element;
}

/** Serial number / IMEI shown in a readable monospace format. */
export function identifier(record) {
    const wrapper = node("span", "identifier-stack");
    if (record?.imei) wrapper.append(node("span", "identifier", `IMEI ${formatImei(record.imei)}`));
    if (record?.serialNumber) wrapper.append(node("span", "identifier", `S/N ${record.serialNumber}`));
    if (!wrapper.childElementCount) wrapper.textContent = "—";
    return wrapper;
}

/** Name cell with an initials avatar. */
export function personCell(name, href = "") {
    const cell = node("span", "person-cell");
    const label = href ? link(href, name ?? "—", "person-cell-name") : node("span", "person-cell-name", name ?? "—");
    cell.append(avatar(name), label);
    return cell;
}

export function pagination(meta, onPage) {
    const page = Number(meta?.page);
    const limit = Number(meta?.limit);
    const total = Number(meta?.total);
    const pages = Number(meta?.pages);
    if (!Number.isInteger(page) || page < 1 ||
        !Number.isInteger(limit) || limit < 1 || limit > 100 ||
        !Number.isInteger(total) || total < 0 ||
        !Number.isInteger(pages) || pages !== Math.ceil(total / limit)) {
        throw new ApiError(200, "INVALID_RESPONSE", "The API returned invalid pagination metadata.");
    }
    const nav = node("nav", "pagination-bar");
    nav.setAttribute("aria-label", localText("Pagination", "Bogagga"));
    nav.append(node("span", "muted", localText(
        total === 0 ? "No records" : `Page ${formatNumber(page)} of ${formatNumber(pages)} · ${formatNumber(total)} records`,
        total === 0 ? "Diiwaan ma jiro" : `Bogga ${formatNumber(page)} ee ${formatNumber(pages)} · ${formatNumber(total)} diiwaan`
    )));
    const actions = node("div", "pagination-actions");
    const previous = button(localText("Previous", "Hore"));
    previous.disabled = page <= 1;
    previous.addEventListener("click", () => onPage(page - 1));
    const next = button(localText("Next", "Xiga"));
    next.disabled = total === 0 || page >= pages;
    next.addEventListener("click", () => onPage(page + 1));
    actions.append(previous, next);
    nav.append(actions);
    return nav;
}

export function queryString(values) {
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(values)) {
        if (value !== null && value !== undefined && String(value) !== "") {
            params.set(key, String(value));
        }
    }
    return params.toString();
}

export function appendError(container, error) {
    const message = node("p", "inline-error", errorMessage(error, t));
    message.setAttribute("role", "alert");
    container.append(message);
    return message;
}

export function appendSuccess(container, message) {
    const output = node("p", "inline-success", message);
    output.setAttribute("role", "status");
    container.append(output);
    return output;
}

export function setBusy(buttonElement, busy, pendingText = "") {
    if (!buttonElement) return;
    if (busy) {
        buttonElement.dataset.originalText = buttonElement.textContent;
        buttonElement.disabled = true;
        buttonElement.textContent = pendingText || localText("Working…", "Waa la shaqaynayaa…");
        buttonElement.setAttribute("aria-busy", "true");
    } else {
        buttonElement.disabled = false;
        buttonElement.removeAttribute("aria-busy");
        if (buttonElement.dataset.originalText) {
            buttonElement.textContent = buttonElement.dataset.originalText;
            delete buttonElement.dataset.originalText;
        }
    }
}

export function displayValue(value) {
    return value === null || value === undefined || value === "" ? "—" : String(value);
}

export async function fetchData(path, options) {
    const response = await apiRequest(path, options);
    return response.data;
}

export function route(module, id = "") {
    return `?page=module&module=${encodeURIComponent(module)}${id ? `&id=${encodeURIComponent(id)}` : ""}`;
}
