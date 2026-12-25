import { ApiError, apiRequest, errorMessage, validationMessage } from "./api.js";
import { getLanguage, t } from "./i18n.js";
import { formatImei, formatNumber, initials } from "./format.js";

export function localText(english, somali) {
    return getLanguage() === "so" ? somali : english;
}

/**
 * Creates an element. `content` may be text, a number, a DOM Node, or an array
 * of those. Nodes are appended as nodes and everything else is set as text, so
 * markup in data is never interpreted (no innerHTML). null/undefined/"" add
 * nothing.
 */
export function node(tag, className = "", content = "") {
    const element = document.createElement(tag);
    if (className) element.className = className;
    appendContent(element, content);
    return element;
}

/** Appends text or nodes safely; used by node(), link() and button(). */
export function appendContent(element, content) {
    if (content === null || content === undefined || content === "" || content === false) return element;
    if (Array.isArray(content)) {
        for (const part of content) appendContent(element, part);
    } else if (content instanceof Node) {
        element.append(content);
    } else if (element.childNodes.length === 0 && typeof content !== "object") {
        element.textContent = String(content);
    } else {
        element.append(document.createTextNode(typeof content === "object" ? "" : String(content)));
    }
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
    // Fields are appended by the caller after this returns; attach the reset control afterwards.
    setTimeout(() => attachFilterReset(form), 0);
    return form;
}

/** Filter parameters that may arrive in the URL from dashboards and links. */
const urlFilterKeys = ["q", "status", "role", "availability", "warranty", "customer", "product", "imei", "serialNumber", "category"];

function fieldIsActive(field) {
    if (field.type === "submit" || field.type === "button" || field.disabled || !field.name) return false;
    if (field.dataset.resetIgnore === "true") return false;
    if (field instanceof HTMLSelectElement) {
        const fallback = field.querySelector('option[value=""]') ? "" : field.options[0]?.value ?? "";
        return field.value !== (field.dataset.resetValue ?? fallback);
    }
    if (field.type === "checkbox" || field.type === "radio") return false;
    return String(field.value ?? "").trim() !== "";
}

/**
 * "Clear filters (n)" button for list toolbars: visible only while a filter
 * is set; it resets the fields, removes filter parameters from the address
 * bar and runs the search again through the form's own submit handler.
 * Report forms (with date ranges and defaults) opt out with data-reset="off".
 */
export function attachFilterReset(form) {
    if (!(form instanceof HTMLFormElement) || form.dataset.reset === "off" || form.querySelector(".filter-reset")) return;
    const fields = () => [...form.elements].filter((field) => field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement);
    if (!fields().some((field) => field.name && field.type !== "submit")) return;
    const reset = node("button", "button button-ghost filter-reset");
    reset.type = "button";
    const update = () => {
        const active = fields().filter(fieldIsActive).length;
        reset.hidden = active === 0;
        reset.replaceChildren(svgIcon("x-circle"), document.createTextNode(active > 1
            ? localText(`Clear filters (${active})`, `Nadiifi shaandhaynta (${active})`)
            : localText("Clear filter", "Nadiifi shaandhaynta")));
    };
    reset.addEventListener("click", () => {
        for (const field of fields()) {
            if (field.type === "submit" || field.type === "button" || !field.name || field.dataset.resetIgnore === "true") continue;
            if (field instanceof HTMLSelectElement) {
                field.value = field.dataset.resetValue ?? (field.querySelector('option[value=""]') ? "" : field.options[0]?.value ?? "");
            } else if (field.type !== "checkbox" && field.type !== "radio") {
                field.value = "";
            }
        }
        const url = new URL(window.location.href);
        let changed = false;
        for (const key of urlFilterKeys) {
            if (url.searchParams.has(key)) {
                url.searchParams.delete(key);
                changed = true;
            }
        }
        if (changed) window.history.replaceState(window.history.state, "", url);
        update();
        form.requestSubmit();
        fields().find((field) => field.type === "search" || field.type === "text")?.focus();
    });
    form.addEventListener("input", update);
    form.addEventListener("change", update);
    form.addEventListener("submit", () => setTimeout(update, 0));
    const submit = form.querySelector('button[type="submit"]');
    if (submit) submit.after(reset);
    else form.append(reset);
    update();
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
    // On phones each row becomes a small card; data-label gives every value its heading.
    const tableElement = node("table", "data-table data-table-stack");
    const head = node("thead");
    const headerRow = node("tr");
    for (const title of headers) headerRow.append(node("th", "", title));
    head.append(headerRow);
    const labels = headers.map((title) => (typeof title === "string" ? title : title instanceof Node ? title.textContent ?? "" : "").trim());
    const body = node("tbody");
    for (const values of rows) {
        const row = node("tr");
        for (const [index, value] of values.entries()) {
            const cell = node("td");
            if (labels[index]) cell.dataset.label = labels[index];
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

/**
 * Long identifier (SKU, serial, IMEI, email, reference) that never breaks the
 * layout: shown truncated when needed, with the full value in a tooltip and
 * a copy button.
 */
export function copyableIdentifier(value, label = "") {
    if (value === null || value === undefined || value === "") return node("span", "muted", "—");
    const text = String(value);
    const wrapper = node("span", "copyable");
    const shown = node("span", "identifier copyable-value", text);
    shown.title = text;
    const copy = node("button", "copy-button");
    copy.type = "button";
    const copyLabel = label ? localText(`Copy ${label} ${text}`, `Koobiyee ${label} ${text}`) : localText(`Copy ${text}`, `Koobiyee ${text}`);
    copy.setAttribute("aria-label", copyLabel);
    copy.title = localText("Copy", "Koobiyee");
    copy.append(svgIcon("copy"));
    copy.addEventListener("click", async (event) => {
        event.preventDefault();
        event.stopPropagation();
        try {
            await navigator.clipboard.writeText(text);
            copy.classList.add("copied");
            copy.title = localText("Copied", "Waa la koobiyeeyey");
            setTimeout(() => { copy.classList.remove("copied"); copy.title = localText("Copy", "Koobiyee"); }, 1500);
        } catch {
            copy.title = localText("Copy is not available in this browser", "Koobiyeyntu kuma shaqayso biraawsarkan");
        }
    });
    wrapper.append(shown, copy);
    return wrapper;
}

/** Inline SVG icon from the local sprite. */
export function svgIcon(name, className = "icon") {
    const svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
    svg.setAttribute("class", className);
    svg.setAttribute("aria-hidden", "true");
    const use = document.createElementNS("http://www.w3.org/2000/svg", "use");
    use.setAttribute("href", `assets/icons.svg#${name}`);
    svg.append(use);
    return svg;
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

/** Loading placeholder for lists: a status line plus skeleton rows. */
export function loadingState(message = localText("Loading…", "Waa la rarayaa…")) {
    const wrapper = node("div", "table-loading");
    wrapper.setAttribute("role", "status");
    wrapper.setAttribute("aria-live", "polite");
    const bars = [node("span"), node("span"), node("span")];
    bars.forEach((bar) => bar.setAttribute("aria-hidden", "true"));
    wrapper.append(node("p", "muted", message), ...bars);
    return wrapper;
}

export function appendError(container, error) {
    const message = node("p", "inline-error", errorMessage(error, t));
    message.setAttribute("role", "alert");
    container.append(message);
    markInvalidFields(container.closest("form"), error);
    return message;
}

function clearServerInvalid(control) {
    const slotId = control.dataset.serverInvalid;
    control.removeAttribute("aria-invalid");
    delete control.dataset.serverInvalid;
    const slot = slotId ? document.getElementById(slotId) : null;
    if (slot) slot.textContent = "";
    const described = (control.getAttribute("aria-describedby") ?? "").split(/\s+/).filter((id) => id && id !== slotId);
    if (described.length) control.setAttribute("aria-describedby", described.join(" "));
    else control.removeAttribute("aria-describedby");
}

/**
 * Phase 5B: ties the server's field-level validation details (422) to the
 * matching fields: aria-invalid, the field's own message linked through
 * aria-describedby, and focus on the first invalid field. Cleared as soon as
 * the person edits the field or the form reports a new result.
 */
export function markInvalidFields(form, error) {
    if (!form) return [];
    form.querySelectorAll("[data-server-invalid]").forEach(clearServerInvalid);
    const details = error?.status === 422 && Array.isArray(error.details) ? error.details : [];
    const marked = [];
    for (const detail of details) {
        const name = typeof detail?.field === "string" ? detail.field : "";
        const control = name && /^[A-Za-z][\w.-]*$/.test(name) ? form.querySelector(`[name="${name}"]`) : null;
        if (!control || marked.includes(control)) continue;
        const slot = control.id ? document.getElementById(`${control.id}-error`) : null;
        control.setAttribute("aria-invalid", "true");
        control.dataset.serverInvalid = slot?.id ?? "";
        if (slot) {
            slot.textContent = validationMessage(detail, t);
            const described = new Set((control.getAttribute("aria-describedby") ?? "").split(/\s+/).filter(Boolean));
            described.add(slot.id);
            control.setAttribute("aria-describedby", [...described].join(" "));
        }
        control.addEventListener("input", () => clearServerInvalid(control), { once: true });
        marked.push(control);
    }
    marked[0]?.focus();
    return marked;
}

/** Inline validation or business-rule message written by the screen itself. */
export function appendInlineError(container, message) {
    const output = node("p", "inline-error", message);
    output.setAttribute("role", "alert");
    container.append(output);
    return output;
}

export function appendSuccess(container, message) {
    const output = node("p", "inline-success", message);
    output.setAttribute("role", "status");
    container.append(output);
    return output;
}

const busyContent = new WeakMap();

export function setBusy(buttonElement, busy, pendingText = "") {
    if (!buttonElement) return;
    if (busy) {
        if (!busyContent.has(buttonElement)) busyContent.set(buttonElement, [...buttonElement.childNodes]);
        buttonElement.disabled = true;
        const spinner = node("span", "button-spinner");
        spinner.setAttribute("aria-hidden", "true");
        buttonElement.replaceChildren(spinner, document.createTextNode(pendingText || localText("Working…", "Waa la shaqaynayaa…")));
        buttonElement.setAttribute("aria-busy", "true");
    } else {
        buttonElement.disabled = false;
        buttonElement.removeAttribute("aria-busy");
        const original = busyContent.get(buttonElement);
        if (original) {
            buttonElement.replaceChildren(...original);
            busyContent.delete(buttonElement);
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
