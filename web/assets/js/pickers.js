import { errorMessage } from "./api.js";
import { formatImei, formatNumber, productName } from "./format.js";
import { t } from "./i18n.js";
import { apiRequest } from "./api.js";
import { button, localText, node, queryString, statusBadge } from "./module-ui.js";
import { productImage } from "./product-media.js";

/*
 * Searchable record pickers. People choose customers, products and units by
 * name or identifier; internal numeric IDs are never typed. Each picker is a
 * search box with a radio list (keyboard and screen-reader friendly) and a
 * summary of the current choice.
 */

let pickerSequence = 0;

/**
 * search(term) → Promise<{ rows, total }>
 * describe(row) → { title, subtitle, media?: Node, badge?: Node, disabled?: string }
 */
export function recordPicker({ legend, help = "", placeholder, search, describe, emptyText, onSelect, autoLoad = true }) {
    const id = `picker-${++pickerSequence}`;
    const fieldset = node("fieldset", "record-picker");
    fieldset.append(node("legend", "", legend));
    if (help) fieldset.append(node("p", "field-help", help));
    const searchRow = node("div", "record-picker-search");
    const input = node("input", "form-control");
    input.type = "search";
    input.id = `${id}-search`;
    input.placeholder = placeholder;
    input.autocomplete = "off";
    input.setAttribute("aria-label", placeholder);
    input.setAttribute("aria-controls", `${id}-results`);
    searchRow.append(input);
    const status = node("p", "field-help record-picker-status");
    status.setAttribute("aria-live", "polite");
    const results = node("div", "record-picker-results");
    results.id = `${id}-results`;
    results.setAttribute("role", "radiogroup");
    results.setAttribute("aria-label", legend);
    const summary = node("div", "record-picker-summary");
    summary.hidden = true;
    const error = node("p", "field-error");
    fieldset.append(searchRow, status, results, summary, error);

    let selected = null;
    let requestNumber = 0;
    let debounce = null;

    const showSummary = () => {
        summary.replaceChildren();
        if (!selected) {
            summary.hidden = true;
            searchRow.hidden = false;
            results.hidden = false;
            status.hidden = false;
            return;
        }
        const info = describe(selected);
        const copy = node("div", "record-picker-choice");
        if (info.media) copy.append(info.media);
        const text = node("span", "record-picker-copy");
        text.append(node("strong", "", info.title), node("small", "", info.subtitle ?? ""));
        copy.append(text);
        const change = button(localText("Change", "Beddel"), "button button-secondary button-small");
        change.addEventListener("click", () => {
            selected = null;
            onSelect?.(null);
            showSummary();
            input.focus();
        });
        summary.append(copy, change);
        summary.hidden = false;
        searchRow.hidden = true;
        results.hidden = true;
        status.hidden = true;
    };

    const choose = (row) => {
        selected = row;
        error.textContent = "";
        fieldset.classList.remove("is-invalid");
        showSummary();
        onSelect?.(row);
    };

    const render = (rows, total) => {
        results.replaceChildren();
        rows.forEach((row) => {
            const info = describe(row);
            const option = node("label", `record-picker-option${info.disabled ? " is-disabled" : ""}`);
            const radio = node("input");
            radio.type = "radio";
            radio.name = id;
            radio.disabled = Boolean(info.disabled);
            radio.addEventListener("change", () => choose(row));
            option.append(radio);
            if (info.media) option.append(info.media);
            const text = node("span", "record-picker-copy");
            text.append(node("strong", "", info.title), node("small", "", info.disabled || info.subtitle || ""));
            option.append(text);
            if (info.badge) option.append(info.badge);
            results.append(option);
        });
        if (rows.length === 0) {
            status.textContent = emptyText;
        } else if (total > rows.length) {
            status.textContent = localText(
                `Showing ${formatNumber(rows.length)} of ${formatNumber(total)}. Type more to narrow the list.`,
                `Waxaa la muujiyey ${formatNumber(rows.length)} ka mid ah ${formatNumber(total)}. Qor wax badan si liiska loo yareeyo.`
            );
        } else {
            status.textContent = localText(`${formatNumber(rows.length)} found`, `${formatNumber(rows.length)} ayaa la helay`);
        }
    };

    const load = async (term = input.value.trim()) => {
        const current = ++requestNumber;
        status.textContent = localText("Searching…", "Waa la raadinayaa…");
        try {
            const { rows, total } = await search(term);
            if (current !== requestNumber) return;
            render(rows, total);
        } catch (loadError) {
            if (current !== requestNumber) return;
            results.replaceChildren();
            status.textContent = errorMessage(loadError, t);
        }
    };

    input.addEventListener("input", () => {
        window.clearTimeout(debounce);
        debounce = window.setTimeout(() => void load(), 300);
    });
    input.addEventListener("keydown", (event) => {
        if (event.key === "Enter") {
            event.preventDefault();
            window.clearTimeout(debounce);
            void load();
        }
    });
    if (autoLoad) void load("");

    return {
        element: fieldset,
        get value() { return selected; },
        select: choose,
        reload: (term) => load(term ?? input.value.trim()),
        clear() {
            selected = null;
            showSummary();
        },
        /** Marks the picker invalid with a message; returns false when nothing is selected. */
        validate(message) {
            if (selected) return true;
            error.textContent = message;
            fieldset.classList.add("is-invalid");
            input.focus();
            return false;
        }
    };
}

export function customerPicker(options = {}) {
    return recordPicker({
        legend: options.legend ?? localText("Customer", "Macmiil"),
        help: options.help ?? "",
        placeholder: localText("Search by name, phone number or email", "Ku raadi magac, lambar telefoon ama iimayl"),
        emptyText: options.emptyText ?? localText("No matching customers.", "Macmiil u dhigma lama helin."),
        onSelect: options.onSelect,
        autoLoad: options.autoLoad ?? true,
        search: async (term) => {
            const response = await apiRequest(`/customers?${queryString({ q: term, limit: 20 })}`);
            return { rows: response.data, total: Number(response.meta?.total) || 0 };
        },
        describe: (customer) => ({
            title: customer.fullName,
            subtitle: [customer.phone, customer.email].filter(Boolean).join(" · "),
            disabled: options.disableLinked && customer.userId
                ? localText("Already linked to an online account", "Horey ugu xiran akoon online ah")
                : ""
        })
    });
}

export function productPicker(options = {}) {
    return recordPicker({
        legend: options.legend ?? localText("Product", "Alaab"),
        placeholder: localText("Search by brand, model, category or SKU", "Ku raadi summad, nooc, qayb ama SKU"),
        emptyText: localText("No matching products.", "Alaab u dhiganta lama helin."),
        onSelect: options.onSelect,
        search: async (term) => {
            const response = await apiRequest(`/products?${queryString({ q: term, limit: 20 })}`);
            return { rows: response.data, total: Number(response.meta?.total) || 0 };
        },
        describe: (product) => ({
            title: productName(product),
            subtitle: [product.category, product.sku].filter(Boolean).join(" · "),
            media: productImage(product, "sm")
        })
    });
}

export function availabilityLabel(availability) {
    const labels = {
        in_stock: localText("In stock", "Kayd ku jira"),
        under_warranty: localText("Under warranty", "Dammaanad ku jira"),
        previously_registered: localText("Previously registered", "Horey loo diiwaangeliyey")
    };
    return labels[availability] ?? availability;
}

export function availabilityBadge(availability) {
    const tone = availability === "in_stock" ? "status-active" : availability === "under_warranty" ? "status-transferred" : "status-closed";
    return node("span", `status-badge ${tone}`, availabilityLabel(availability));
}

export function itemDescription(item) {
    return [item.imei ? `IMEI ${formatImei(item.imei)}` : "", item.serialNumber ? `S/N ${item.serialNumber}` : ""].filter(Boolean).join(" · ") || "—";
}

/**
 * Units of one product. `availability` is passed to the API filter
 * (eligible_for_warranty for registration, in_stock for replacements).
 */
export function itemPicker({ productId, availability, legend, emptyText, onSelect }) {
    return recordPicker({
        legend: legend ?? localText("Unit", "Qalab"),
        placeholder: localText("Search by serial number or IMEI", "Ku raadi lambarka taxanaha ama IMEI"),
        emptyText,
        onSelect,
        search: async (term) => {
            const response = await apiRequest(`/product-items?${queryString({ productId, availability, q: term, limit: 25 })}`);
            return { rows: response.data, total: Number(response.meta?.total) || 0 };
        },
        describe: (item) => ({
            title: itemDescription(item),
            subtitle: productName(item),
            badge: availabilityBadge(item.availability)
        })
    });
}

export { statusBadge };
