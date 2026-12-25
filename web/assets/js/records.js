import { apiRequest } from "./api.js";
import { formatDate, formatImei, imeiCheckDigitValid, productName, referenceNumber } from "./format.js";
import { t } from "./i18n.js";
import {
    appendError,
    appendInlineError,
    avatar,
    button,
    copyableIdentifier,
    createCard,
    createField,
    createPage,
    detailGrid,
    fetchData,
    formGrid,
    link,
    localText,
    node,
    pagination,
    personCell,
    preserveFilterState,
    queryString,
    route,
    setBusy,
    statusBadge,
    table,
    loadingState
} from "./module-ui.js";
import { availabilityBadge, availabilityLabel, itemDescription } from "./pickers.js";
import { productImage } from "./product-media.js";
import { showToast } from "./ui.js";

const pageSize = 20;
// Registration and editing: staff and managers. Administrators have read-only access.
const recordEditorRoles = ["staff", "manager"];

function params() {
    return new URLSearchParams(window.location.search);
}

/** Search toolbar placed directly above the results table. */
function createSearchToolbar(id, placeholder, onSearch) {
    const toolbar = preserveFilterState(node("form", "module-toolbar"));
    toolbar.id = id;
    toolbar.setAttribute("role", "search");
    const search = createField({ label: localText("Search", "Raadi"), name: "q", type: "search", placeholder });
    const searchButton = button(localText("Search", "Raadi"), "button button-secondary", "submit");
    toolbar.append(search.wrapper, searchButton);
    toolbar.addEventListener("submit", (event) => {
        event.preventDefault();
        void onSearch(search.control.value.trim());
    });
    return { toolbar, search };
}

function retryButton(onRetry) {
    const retry = button(localText("Try again", "Mar kale isku day"));
    retry.addEventListener("click", onRetry);
    return retry;
}

/* ------------------------------------------------------------ customers */

function customerFields(customer = {}) {
    return {
        fullName: createField({ label: localText("Full name", "Magaca oo buuxa"), name: "fullName", required: true, maxLength: 160, value: customer.fullName ?? "", autocomplete: "name", placeholder: localText("e.g. Aamina Maxamuud Warsame", "tusaale: Aamina Maxamuud Warsame") }),
        phone: createField({ label: localText("Phone number", "Lambarka telefoonka"), name: "phone", type: "tel", maxLength: 32, value: customer.phone ?? "", autocomplete: "tel", placeholder: "+252 61 000 0000" }),
        email: createField({
            label: localText("Contact email (optional)", "Iimaylka xiriirka (ikhtiyaari)"),
            name: "email",
            type: "email",
            maxLength: 254,
            value: customer.email ?? "",
            autocomplete: "email",
            help: customer.userId
                ? localText("This customer has an online account. Changing the contact email does not change the email they use to sign in.", "Macmiilkan wuxuu leeyahay akoon online ah. Beddelka iimaylka xiriirku ma beddelo iimaylka uu ku galo.")
                : ""
        })
    };
}

function customerPayload(fields) {
    return {
        fullName: fields.fullName.control.value.trim(),
        phone: fields.phone.control.value.trim() || null,
        email: fields.email.control.value.trim() || null
    };
}

function customerEditor(customer, onDone) {
    const card = createCard(localText("Edit customer", "Wax ka beddel macmiilka"));
    const fields = customerFields(customer);
    const form = node("form", "module-form");
    form.id = "customerEditForm";
    form.append(formGrid(fields.fullName, fields.phone, fields.email));
    const error = node("div", "form-error-slot");
    const save = button(localText("Save changes", "Kaydi isbeddellada"), "button button-primary", "submit");
    const cancel = button(localText("Cancel", "Ka noqo"));
    cancel.addEventListener("click", () => card.remove());
    const actions = node("div", "module-actions");
    actions.append(save, cancel);
    form.append(error, actions);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        if (!form.reportValidity()) return;
        setBusy(save, true);
        try {
            const response = await apiRequest(`/customers/${customer.id}`, { method: "PATCH", body: customerPayload(fields) });
            showToast(localText("Customer details saved.", "Xogta macmiilka waa la kaydiyey."));
            onDone(response.data);
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(save, false);
        }
    });
    card.append(form);
    return card;
}

function customerCreateForm(open) {
    const details = node("details", "module-disclosure");
    details.id = "customerCreate";
    details.open = open;
    const summary = node("summary", "", localText("Register a new customer", "Diiwaangeli macmiil cusub"));
    const card = createCard("", localText(
        "A customer record holds the contact details used for warranties and service. An online account is separate and is created by an administrator.",
        "Diiwaanka macmiilku wuxuu hayaa xogta xiriirka ee loo isticmaalo dammaanadaha iyo adeegga. Akoonka online-ka waa gooni, waxaana abuura maamule."
    ));
    const fields = customerFields();
    const form = node("form", "module-form");
    form.id = "customerCreateForm";
    form.append(formGrid(fields.fullName, fields.phone, fields.email));
    const error = node("div", "form-error-slot");
    const submit = button(localText("Save customer", "Kaydi macmiilka"), "button button-primary", "submit");
    form.append(error, submit);
    let submitting = false;
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (submitting) return;
        error.replaceChildren();
        if (!form.reportValidity()) return;
        submitting = true;
        setBusy(submit, true);
        try {
            const response = await apiRequest("/customers", { method: "POST", body: customerPayload(fields) });
            showToast(localText("Customer registered.", "Macmiilka waa la diiwaangeliyey."));
            window.location.assign(route("customers", response.data.id));
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(submit, false);
            submitting = false;
        }
    });
    card.append(form);
    details.append(summary, card);
    return details;
}

async function renderCustomerList(content, canEdit) {
    const panel = createCard(localText("Customers", "Macaamiisha"), canEdit
        ? localText("Find a customer by name, phone number or email, or register a new customer.", "Ku raadi macmiil magac, lambar telefoon ama iimayl, ama diiwaangeli macmiil cusub.")
        : localText("Find a customer by name, phone number or email.", "Ku raadi macmiil magac, lambar telefoon ama iimayl."));
    const results = node("div", "table-region");
    let activeQuery = params().get("q") ?? "";
    const load = async (page = 1) => {
        results.replaceChildren(loadingState(localText("Loading customers…", "Macaamiisha waa la soo rarayaa…")));
        try {
            const response = await apiRequest(`/customers?${queryString({ q: activeQuery, page, limit: pageSize })}`);
            const rows = response.data.map((customer) => [
                personCell(customer.fullName, route("customers", customer.id)),
                customer.phone,
                customer.email,
                customer.userId ? node("span", "status-badge status-active", localText("Online account", "Akoon online ah")) : node("span", "muted", "—"),
                formatDate(customer.createdAt)
            ]);
            results.replaceChildren(
                table(
                    [localText("Customer", "Macmiil"), localText("Phone", "Telefoon"), localText("Email", "Iimayl"), localText("Account", "Akoon"), localText("Added", "La diiwaangeliyey")],
                    rows,
                    activeQuery
                        ? localText("No customers match this search.", "Macmiil u dhigma raadintan lama helin.")
                        : localText("No customers have been added yet.", "Weli macmiil lama diiwaangelin.")
                ),
                pagination(response.meta, (nextPage) => void load(nextPage))
            );
        } catch (error) {
            results.replaceChildren();
            appendError(results, error);
            results.append(retryButton(() => void load(page)));
        }
    };
    const { toolbar, search } = createSearchToolbar("customerSearchForm", localText("Name, phone number or email", "Magac, lambar telefoon ama iimayl"), (query) => {
        activeQuery = query;
        void load(1);
    });
    search.control.value = activeQuery;
    panel.append(toolbar, results);
    content.append(panel);
    if (canEdit) {
        const create = customerCreateForm(params().get("new") === "1");
        content.prepend(create);
        if (create.open) create.querySelector("input")?.focus();
    }
    await load(1);
}

function pagedSection(card, loader, render, emptyText) {
    const region = node("div", "table-region");
    card.append(region);
    const load = async (page = 1) => {
        region.replaceChildren(loadingState(localText("Loading…", "Waa la rarayaa…")));
        try {
            const response = await loader(page);
            region.replaceChildren(table(...render(response.data), emptyText), pagination(response.meta, (next) => void load(next)));
        } catch (error) {
            region.replaceChildren();
            appendError(region, error);
        }
    };
    return load;
}

async function renderCustomerDetails(content, customerId, user, onEdit) {
    const card = createCard("");
    content.append(card);
    let customer;
    try {
        customer = await fetchData(`/customers/${encodeURIComponent(customerId)}`);
    } catch (error) {
        appendError(card, error);
        const back = node("div", "module-actions");
        back.append(link(route("customers"), localText("Back to customers", "Ku noqo macaamiisha"), "button button-secondary"));
        card.append(back);
        return;
    }
    const canEdit = recordEditorRoles.includes(user.role);
    const header = node("div", "record-header");
    const headerCopy = node("div");
    headerCopy.append(
        node("h2", "module-card-title", customer.fullName),
        node("p", "muted record-header-meta", localText(`Customer since ${formatDate(customer.createdAt)}`, `Macmiil tan iyo ${formatDate(customer.createdAt)}`))
    );
    header.append(avatar(customer.fullName, "avatar-initials avatar-large"), headerCopy);
    let accountValue = customer.userId ? localText("Has an online account", "Wuxuu leeyahay akoon online ah") : localText("No online account", "Akoon online ah ma leh");
    if (user.role === "administrator") {
        accountValue = customer.userId
            ? link(route("users-and-roles", customer.userId), localText("Manage online account", "Maamul akoonka online-ka"))
            : link(`${route("users-and-roles")}&new=1&customer=${customer.id}`, localText("Create an online account", "Abuur akoon online ah"));
    }
    card.append(header, detailGrid([
        [localText("Phone number", "Lambarka telefoonka"), customer.phone],
        [localText("Contact email", "Iimaylka xiriirka"), customer.email],
        [localText("Online account", "Akoon online ah"), accountValue],
        [localText("Last updated", "La cusboonaysiiyey"), formatDate(customer.updatedAt)]
    ]));
    const actions = node("div", "module-actions");
    actions.append(link(route("customers"), localText("Back to customers", "Ku noqo macaamiisha"), "button button-secondary"));
    if (canEdit) {
        actions.prepend(link(`${route("warranty-registration")}&customer=${customer.id}`, localText("Register a warranty", "Diiwaangeli dammaanad"), "button button-primary"));
        const edit = button(localText("Edit details", "Wax ka beddel xogta"));
        edit.addEventListener("click", () => onEdit(customer));
        actions.append(edit);
    }
    if (user.role === "staff") actions.append(link(`${route("claims")}&new=1&customer=${customer.id}`, localText("Submit a claim", "Gudbi codsi"), "button button-secondary"));
    card.append(actions);

    const warrantyPanel = createCard(localText("Warranties", "Dammaanadaha"));
    const claimsPanel = createCard(localText("Claims history", "Taariikhda codsiyada"));
    content.append(warrantyPanel, claimsPanel);
    const loadWarranties = pagedSection(
        warrantyPanel,
        (page) => apiRequest(`/warranties?${queryString({ customerId: customer.id, page, limit: 10 })}`),
        (rows) => [
            [localText("Warranty", "Dammaanad"), localText("Product", "Alaab"), localText("Serial / IMEI", "Taxane / IMEI"), localText("Expires", "Wuxuu dhacayaa"), localText("Status", "Xaalad")],
            rows.map((warranty) => [
                link(route("warranty-lookup", warranty.id), referenceNumber("warranty", warranty.id)),
                productCell(warranty),
                node("span", "identifier", itemDescription(warranty)),
                formatDate(warranty.expiresOn),
                statusBadge(warranty.status)
            ])
        ],
        localText("This customer has no registered warranties yet.", "Macmiilkan weli dammaanad looma diiwaangelin.")
    );
    const loadClaims = pagedSection(
        claimsPanel,
        (page) => apiRequest(`/claims?${queryString({ customerId: customer.id, page, limit: 10 })}`),
        (rows) => [
            [localText("Claim", "Codsi"), localText("Product", "Alaab"), localText("Problem", "Dhibaatada"), localText("Status", "Xaalad"), localText("Submitted", "La gudbiyey")],
            rows.map((claim) => [
                link(route("claims", claim.id), referenceNumber("claim", claim.id)),
                productCell(claim),
                node("span", "table-text-clamp", String(claim.description ?? "").slice(0, 90)),
                statusBadge(claim.status),
                formatDate(claim.createdAt)
            ])
        ],
        localText("This customer has not submitted any claims.", "Macmiilkan wax codsi ah ma gudbin.")
    );
    await Promise.all([loadWarranties(1), loadClaims(1)]);
}

export async function renderCustomerModule(root, id, user) {
    const canEdit = recordEditorRoles.includes(user?.role);
    const content = createPage(root, localText("Customer directory", "Hagaha macaamiisha"), canEdit
        ? localText("Customer records used for warranty registration and after-sales service.", "Diiwaannada macaamiisha ee loo isticmaalo diiwaangelinta dammaanadda iyo adeegga iibka kadib.")
        : localText("Customer records, their warranties and claims (view only).", "Diiwaannada macaamiisha, dammaanadahooda iyo codsiyadooda (eegis keliya)."));
    if (!id) {
        await renderCustomerList(content, canEdit);
        return;
    }
    const editRegion = node("div");
    await renderCustomerDetails(content, id, user, (customer) => {
        editRegion.replaceChildren(customerEditor(customer, () => void renderCustomerModule(root, String(customer.id), user)));
        content.querySelector(".module-card")?.after(editRegion);
        editRegion.querySelector("input")?.focus();
    });
}

/* -------------------------------------------------------------- products */

/**
 * Product name with its category illustration. Set `meta: false` when the
 * table already has separate category and SKU columns, to avoid repeating them.
 */
export function productCell(record, { meta = true } = {}) {
    const cell = node("span", "product-table-cell");
    const copy = node("span", "product-table-copy");
    copy.append(node("strong", "product-table-name", productName(record)));
    if (meta && (record?.category || record?.sku)) {
        copy.append(node("small", "", [record.category, record.sku].filter(Boolean).join(" · ")));
    }
    cell.append(productImage(record, "sm"), copy);
    return cell;
}

function productFields(product = {}) {
    return {
        sku: createField({ label: "SKU", name: "sku", required: true, maxLength: 64, value: product.sku ?? "", placeholder: localText("e.g. PH-SAM-A15", "tusaale: PH-SAM-A15"), help: localText("The store's stock code for this model.", "Koodhka kaydka dukaanka ee noocan.") }),
        brand: createField({ label: localText("Brand", "Summad"), name: "brand", required: true, maxLength: 100, value: product.brand ?? "", placeholder: localText("e.g. Samsung", "tusaale: Samsung") }),
        model: createField({ label: localText("Model", "Nooc"), name: "model", required: true, maxLength: 120, value: product.model ?? "", placeholder: localText("e.g. Galaxy A15", "tusaale: Galaxy A15") }),
        category: createField({
            label: localText("Category", "Qayb"),
            name: "category",
            required: true,
            maxLength: 80,
            value: product.category ?? "",
            placeholder: localText("e.g. Smartphone, Laptop, Television", "tusaale: Smartphone, Laptop, Television"),
            help: localText("The category selects the product picture shown across the system.", "Qaybtu waxay go'aamisaa sawirka alaabta ee nidaamka oo dhan ka muuqda.")
        }),
        description: createField({ label: localText("Description (optional)", "Sharaxaad (ikhtiyaari)"), name: "description", rows: 3, maxLength: 500, value: product.description ?? "" })
    };
}

function productPayload(fields) {
    return {
        sku: fields.sku.control.value.trim(),
        brand: fields.brand.control.value.trim(),
        model: fields.model.control.value.trim(),
        category: fields.category.control.value.trim(),
        description: fields.description.control.value.trim() || null
    };
}

/** Live preview of the category picture while typing. */
function categoryPreview(fields) {
    const preview = node("div", "category-preview");
    const update = () => preview.replaceChildren(productImage({ category: fields.category.control.value, sku: fields.sku.control.value, brand: fields.brand.control.value, model: fields.model.control.value }, "md"), node("span", "muted", localText("Picture shown for this product", "Sawirka alaabtan loo muujiyo")));
    [fields.category.control, fields.sku.control, fields.model.control].forEach((control) => control.addEventListener("input", update));
    update();
    return preview;
}

function productEditor(product, onDone) {
    const card = createCard(localText("Edit product", "Wax ka beddel alaabta"));
    const fields = productFields(product);
    const form = node("form", "module-form");
    form.id = "productEditForm";
    form.append(formGrid(fields.sku, fields.brand, fields.model, fields.category, fields.description), categoryPreview(fields));
    const error = node("div", "form-error-slot");
    const save = button(localText("Save changes", "Kaydi isbeddellada"), "button button-primary", "submit");
    const cancel = button(localText("Cancel", "Ka noqo"));
    cancel.addEventListener("click", () => card.remove());
    const actions = node("div", "module-actions");
    actions.append(save, cancel);
    form.append(error, actions);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        if (!form.reportValidity()) return;
        setBusy(save, true);
        try {
            const response = await apiRequest(`/products/${product.id}`, { method: "PATCH", body: productPayload(fields) });
            showToast(localText("Product details saved.", "Xogta alaabta waa la kaydiyey."));
            onDone(response.data);
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(save, false);
        }
    });
    card.append(form);
    return card;
}

function productCreateForm(open) {
    const details = node("details", "module-disclosure");
    details.id = "productCreate";
    details.open = open;
    const summary = node("summary", "", localText("Add a product model to the catalog", "Ku dar nooc alaab kaydka"));
    const card = createCard("", localText("Add the model once. Individual units (serial number or IMEI) are registered on the product page.", "Ku dar noocan hal mar. Qalabka gaarka ah (lambarka taxanaha ama IMEI) waxaa lagu diiwaangeliyaa bogga alaabta."));
    const fields = productFields();
    const form = node("form", "module-form");
    form.id = "productCreateForm";
    form.append(formGrid(fields.sku, fields.brand, fields.model, fields.category, fields.description), categoryPreview(fields));
    const error = node("div", "form-error-slot");
    const submit = button(localText("Save product", "Kaydi alaabta"), "button button-primary", "submit");
    form.append(error, submit);
    let submitting = false;
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (submitting) return;
        error.replaceChildren();
        if (!form.reportValidity()) return;
        submitting = true;
        setBusy(submit, true);
        try {
            const response = await apiRequest("/products", { method: "POST", body: productPayload(fields) });
            showToast(localText("Product added. Register its units below.", "Alaabta waa la daray. Hoos ka diiwaangeli qalabkeeda."));
            window.location.assign(route("products", response.data.id));
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(submit, false);
            submitting = false;
        }
    });
    card.append(form);
    details.append(summary, card);
    return details;
}

/** Finds one unit by serial number or IMEI and shows its warranty history. */
function unitLookup(user) {
    const card = createCard(localText("Find a unit", "Hel qalab"), localText(
        "Look up one device by its exact serial number or IMEI to see its availability and warranty history.",
        "Ku raadi hal qalab lambarkiisa taxanaha ama IMEI-giisa saxda ah si aad u aragto heerkiisa iyo taariikhda dammaanaddiisa."
    ));
    const form = preserveFilterState(node("form", "module-toolbar"));
    form.id = "unitLookupForm";
    form.setAttribute("role", "search");
    const kind = createField({ label: localText("Search by", "Ku raadi"), name: "unitKind", options: [{ value: "serialNumber", label: localText("Serial number", "Lambarka taxanaha") }, { value: "imei", label: "IMEI" }] });
    kind.control.querySelector('option[value=""]')?.remove();
    const value = createField({ label: localText("Serial number or IMEI", "Lambarka taxanaha ama IMEI"), name: "unitValue", type: "search", required: true, maxLength: 100, autocomplete: "off" });
    form.append(kind.wrapper, value.wrapper, button(localText("Find unit", "Hel qalabka"), "button button-secondary", "submit"));
    const result = node("div", "form-result-slot");
    card.append(form, result);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        result.replaceChildren();
        const raw = value.control.value.trim();
        if (!raw) return;
        const filterValue = kind.control.value === "imei" ? raw.replace(/\s+/g, "") : raw;
        if (kind.control.value === "imei" && !/^\d{15}$/.test(filterValue)) {
            appendInlineError(result, localText("An IMEI must contain exactly 15 digits.", "IMEI-gu waa inuu ka koobnaadaa 15 lambar oo keliya."));
            return;
        }
        result.append(node("p", "muted", localText("Searching…", "Waa la raadinayaa…")));
        try {
            const response = await apiRequest(`/product-items?${queryString({ [kind.control.value]: filterValue, limit: 5 })}`);
            result.replaceChildren();
            if (!response.data.length) {
                result.append(node("p", "muted", localText("No unit with this identifier is registered.", "Qalab aqoonsigan leh lama diiwaangelin.")));
                return;
            }
            for (const item of response.data) result.append(await unitDetail(item.id, user));
        } catch (error) {
            result.replaceChildren();
            appendError(result, error);
        }
    });
    return card;
}

async function unitDetail(itemId, user) {
    const item = await fetchData(`/product-items/${itemId}`);
    const box = node("div", "unit-detail");
    const head = node("div", "record-product");
    head.append(productImage(item, "md"));
    const copy = node("div");
    const title = node("strong");
    title.append(link(route("products", item.productId), productName(item)));
    copy.append(title, node("p", "identifier", itemDescription(item)), availabilityBadge(item.availability));
    head.append(copy);
    box.append(head);
    if (item.issuedByReplacement) {
        box.append(node("p", "muted", localText("Issued as a replacement unit.", "Waxaa loo bixiyey qalab beddel ah.")));
    }
    const history = item.warranties ?? [];
    box.append(table(
        [localText("Warranty", "Dammaanad"), localText("Customer", "Macmiil"), localText("Coverage", "Daboolis"), localText("Status", "Xaalad")],
        history.map((warranty) => [
            link(route("warranty-lookup", warranty.id), referenceNumber("warranty", warranty.id)),
            warranty.customerName ?? "—",
            `${formatDate(warranty.coverageStart)} – ${formatDate(warranty.expiresOn)}`,
            statusBadge(warranty.status)
        ]),
        localText("This unit has never been registered to a warranty.", "Qalabkan weligiis looma diiwaangelin dammaanad.")
    ));
    if (recordEditorRoles.includes(user.role) && item.eligibility?.warrantyRegistration) {
        const actions = node("div", "module-actions");
        actions.append(link(`${route("warranty-registration")}&item=${item.id}`, localText("Register a warranty for this unit", "U diiwaangeli dammaanad qalabkan"), "button button-primary"));
        box.append(actions);
    }
    return box;
}

async function renderProductList(content, user) {
    const canEdit = recordEditorRoles.includes(user.role);
    const panel = createCard(localText("Product catalog", "Kaydka alaabta"), localText(
        "Search the catalog by SKU, brand, model or category.",
        "Ka raadi kaydka SKU, summad, nooc ama qayb."
    ));
    const results = node("div", "table-region");
    const chips = node("div", "filter-chips category-chips");
    chips.setAttribute("aria-label", localText("Quick category filters", "Shaandhaynta degdegga ah ee qaybaha"));
    let activeQuery = params().get("q") ?? "";
    const load = async (page = 1) => {
        results.replaceChildren(loadingState(localText("Loading products…", "Alaabta waa la soo rarayaa…")));
        try {
            const response = await apiRequest(`/products?${queryString({ q: activeQuery, page, limit: pageSize })}`);
            const rows = response.data.map((product) => [
                link(route("products", product.id), productCell(product, { meta: false }), "product-link"),
                product.category,
                copyableIdentifier(product.sku, "SKU")
            ]);
            results.replaceChildren(
                table(
                    [localText("Product", "Alaab"), localText("Category", "Qayb"), "SKU"],
                    rows,
                    activeQuery
                        ? localText("No products match this search.", "Alaab u dhiganta raadintan lama helin.")
                        : canEdit ? localText("The catalog is empty. Add the first product above.", "Kaydku waa madhan yahay. Kor ku dar alaabta ugu horreysa.") : localText("The catalog is empty.", "Kaydku waa madhan yahay.")
                ),
                pagination(response.meta, (nextPage) => void load(nextPage))
            );
        } catch (error) {
            results.replaceChildren();
            appendError(results, error);
            results.append(retryButton(() => void load(page)));
        }
    };
    const { toolbar, search } = createSearchToolbar("productSearchForm", localText("SKU, brand, model or category", "SKU, summad, nooc ama qayb"), (query) => {
        activeQuery = query;
        syncChips();
        void load(1);
    });
    search.control.value = activeQuery;
    const syncChips = () => chips.querySelectorAll("button").forEach((chip) => chip.setAttribute("aria-pressed", String(chip.dataset.value === activeQuery)));
    // Quick filters from the categories in the catalog (first 100 models).
    try {
        const sample = await apiRequest("/products?limit=100");
        const categories = [...new Set(sample.data.map((product) => String(product.category ?? "").trim()).filter(Boolean))].sort((a, b) => a.localeCompare(b));
        if (categories.length > 1) {
            for (const category of ["", ...categories]) {
                const chip = button(category || localText("All", "Dhammaan"), "filter-chip-button");
                chip.dataset.value = category;
                if (category) chip.prepend(productImage({ category }, "xs"));
                chip.addEventListener("click", () => {
                    activeQuery = category;
                    search.control.value = category;
                    syncChips();
                    void load(1);
                });
                chips.append(chip);
            }
            syncChips();
        }
    } catch {
        // Quick filters are optional.
    }
    panel.append(toolbar, chips, results);
    if (canEdit) {
        const create = productCreateForm(params().get("new") === "1");
        content.append(create);
        if (create.open) create.querySelector("input")?.focus();
    }
    content.append(panel, unitLookup(user));
    await load(1);
}

function productItemForm(product, onCreated) {
    const card = createCard(localText("Register a unit", "Diiwaangeli hal qalab"), localText(
        "Record the serial number and/or IMEI of a unit when it arrives in stock. Its warranty can then be registered when it is sold.",
        "Diiwaangeli lambarka taxanaha iyo/ama IMEI-ga qalabka marka uu kaydka yimaado. Kadib dammaanaddiisa waa la diiwaangelin karaa marka la iibiyo."
    ));
    const serial = createField({ label: localText("Serial number", "Lambarka taxanaha"), name: "serialNumber", maxLength: 100, autocomplete: "off" });
    const imei = createField({
        label: "IMEI",
        name: "imei",
        maxLength: 15,
        inputMode: "numeric",
        pattern: "\\d{15}",
        autocomplete: "off",
        placeholder: "356789012345672",
        help: localText("15 digits. Dial *#06# on the phone to display it. The last digit is a check digit.", "15 lambar. Taleefanka ku garaac *#06# si uu u muuqdo. Lambarka ugu dambeeya waa lambar hubin.")
    });
    const form = node("form", "module-form");
    form.id = "productItemCreateForm";
    form.append(formGrid(serial, imei));
    const error = node("div", "form-error-slot");
    const result = node("div", "form-result-slot");
    const submit = button(localText("Register unit", "Diiwaangeli qalabka"), "button button-primary", "submit");
    form.append(error, submit, result);
    imei.control.addEventListener("input", () => {
        const digits = imei.control.value.replace(/\D/g, "").slice(0, 15);
        if (digits !== imei.control.value) imei.control.value = digits;
        imei.control.removeAttribute("aria-invalid");
    });
    let submitting = false;
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (submitting) return;
        error.replaceChildren();
        result.replaceChildren();
        const serialValue = serial.control.value.trim();
        const imeiValue = imei.control.value.trim();
        if (!serialValue && !imeiValue) {
            appendInlineError(error, localText("Enter a serial number, an IMEI, or both.", "Geli lambarka taxanaha, IMEI, ama labadaba."));
            serial.control.focus();
            return;
        }
        if (imeiValue && !/^\d{15}$/.test(imeiValue)) {
            appendInlineError(error, localText("An IMEI must contain exactly 15 digits.", "IMEI-gu waa inuu ka koobnaadaa 15 lambar oo keliya."));
            imei.control.focus();
            return;
        }
        if (imeiValue && !imeiCheckDigitValid(imeiValue)) {
            appendInlineError(error, t("validation.code.INVALID_CHECK_DIGIT"));
            imei.control.setAttribute("aria-invalid", "true");
            imei.control.focus();
            return;
        }
        submitting = true;
        setBusy(submit, true);
        try {
            const response = await apiRequest(`/products/${product.id}/items`, { method: "POST", body: { serialNumber: serialValue || null, imei: imeiValue || null } });
            const success = node("p", "inline-success", localText(`Unit ${itemDescription(response.data)} registered and in stock.`, `Qalabka ${itemDescription(response.data)} waa la diiwaangeliyey wuxuuna ku jiraa kaydka.`));
            const actions = node("div", "module-actions");
            actions.append(link(`${route("warranty-registration")}&item=${encodeURIComponent(response.data.id)}`, localText("Register its warranty now", "Hadda diiwaangeli dammaanaddiisa"), "button button-primary"));
            result.append(success, actions);
            serial.control.value = "";
            imei.control.value = "";
            onCreated();
        } catch (requestError) {
            appendError(error, requestError);
        } finally {
            setBusy(submit, false);
            submitting = false;
        }
    });
    card.append(form);
    return card;
}

function productItemsCard(product, user) {
    const card = createCard(localText("Units", "Qalabka"), localText(
        "Every registered unit of this model and whether it can be sold with a new warranty.",
        "Qalab kasta oo diiwaangashan oo noocan ah iyo haddii lagu iibin karo dammaanad cusub."
    ));
    card.id = "productUnits";
    const toolbar = preserveFilterState(node("form", "module-toolbar"));
    toolbar.id = "productItemFilterForm";
    const availability = createField({
        label: localText("Availability", "Heerka"),
        name: "availability",
        options: ["in_stock", "under_warranty", "previously_registered"].map((value) => ({ value, label: availabilityLabel(value) })),
        blankLabel: localText("All units", "Dhammaan qalabka")
    });
    const search = createField({ label: localText("Serial number or IMEI", "Lambarka taxanaha ama IMEI"), name: "itemQuery", type: "search" });
    toolbar.append(search.wrapper, availability.wrapper, button(localText("Show", "Muuji"), "button button-secondary", "submit"));
    const results = node("div", "table-region");
    const detail = node("div", "form-result-slot");
    card.append(toolbar, results, detail);
    const canRegister = recordEditorRoles.includes(user.role);
    let filters = {};
    const load = async (page = 1) => {
        results.replaceChildren(loadingState(localText("Loading units…", "Qalabka waa la soo rarayaa…")));
        try {
            const response = await apiRequest(`/product-items?${queryString({ productId: product.id, ...filters, page, limit: 20 })}`);
            results.replaceChildren(
                table(
                    [localText("Unit", "Qalab"), localText("Availability", "Heerka"), localText("Current warranty", "Dammaanadda hadda"), ""],
                    response.data.map((item) => {
                        const actions = node("span", "row-actions");
                        const history = button(localText("History", "Taariikh"), "button button-secondary button-small");
                        history.addEventListener("click", async () => {
                            detail.replaceChildren(loadingState(localText("Loading…", "Waa la rarayaa…")));
                            try {
                                detail.replaceChildren(await unitDetail(item.id, user));
                                detail.scrollIntoView({ block: "nearest", behavior: "smooth" });
                            } catch (error) {
                                detail.replaceChildren();
                                appendError(detail, error);
                            }
                        });
                        actions.append(history);
                        if (canRegister && item.eligibility?.warrantyRegistration) {
                            actions.append(link(`${route("warranty-registration")}&item=${item.id}`, localText("Register warranty", "Diiwaangeli dammaanad"), "button button-primary button-small"));
                        }
                        return [
                            node("span", "identifier", [item.imei ? `IMEI ${formatImei(item.imei)}` : "", item.serialNumber ? `S/N ${item.serialNumber}` : ""].filter(Boolean).join(" · ")),
                            availabilityBadge(item.availability),
                            item.currentWarrantyId ? link(route("warranty-lookup", item.currentWarrantyId), referenceNumber("warranty", item.currentWarrantyId)) : "—",
                            actions
                        ];
                    }),
                    Object.values(filters).some(Boolean)
                        ? localText("No units match these filters.", "Qalab u dhigma shaandhayntan lama helin.")
                        : localText("No units of this model have been registered yet.", "Weli qalab noocan ah lama diiwaangelin.")
                ),
                pagination(response.meta, (next) => void load(next))
            );
        } catch (error) {
            results.replaceChildren();
            appendError(results, error);
        }
    };
    toolbar.addEventListener("submit", (event) => {
        event.preventDefault();
        filters = { q: search.control.value.trim(), availability: availability.control.value };
        void load(1);
    });
    return { card, load };
}

async function renderProductDetails(content, productId, onEdit, user) {
    const card = createCard("");
    content.append(card);
    let product;
    try {
        product = await fetchData(`/products/${encodeURIComponent(productId)}`);
    } catch (error) {
        appendError(card, error);
        const back = node("div", "module-actions");
        back.append(link(route("products"), localText("Back to catalog", "Ku noqo kaydka"), "button button-secondary"));
        card.append(back);
        return;
    }
    const header = node("div", "record-header");
    const headerCopy = node("div");
    headerCopy.append(
        node("h2", "module-card-title", productName(product)),
        node("p", "muted record-header-meta", [product.category, product.sku].filter(Boolean).join(" · "))
    );
    header.append(productImage(product, "lg"), headerCopy);
    card.append(header, detailGrid([
        ["SKU", product.sku],
        [localText("Brand", "Summad"), product.brand],
        [localText("Model", "Nooc"), product.model],
        [localText("Category", "Qayb"), product.category],
        [localText("Description", "Sharaxaad"), product.description],
        [localText("Last updated", "La cusboonaysiiyey"), formatDate(product.updatedAt)]
    ]));
    const actions = node("div", "module-actions");
    actions.append(link(route("products"), localText("Back to catalog", "Ku noqo kaydka"), "button button-secondary"));
    const canEdit = recordEditorRoles.includes(user?.role);
    if (canEdit) {
        const edit = button(localText("Edit product", "Wax ka beddel alaabta"));
        edit.addEventListener("click", () => onEdit(product));
        actions.append(edit);
    }
    card.append(actions);
    const units = productItemsCard(product, user);
    if (canEdit) content.append(productItemForm(product, () => void units.load(1)));
    content.append(units.card);
    await units.load(1);
}

export async function renderProductModule(root, id, user) {
    const canEdit = recordEditorRoles.includes(user?.role);
    const content = createPage(root, localText("Product catalog", "Kaydka alaabta"), canEdit
        ? localText("Manage product models and register individual units by serial number or IMEI.", "Maamul noocyada alaabta oo diiwaangeli qalab kasta lambarka taxanaha ama IMEI.")
        : localText("Product models and their registered units (view only).", "Noocyada alaabta iyo qalabkooda diiwaangashan (eegis keliya)."));
    if (!id) {
        await renderProductList(content, user);
        return;
    }
    const editRegion = node("div");
    await renderProductDetails(content, id, (product) => {
        editRegion.replaceChildren(productEditor(product, () => void renderProductModule(root, String(product.id), user)));
        content.querySelector(".module-card")?.after(editRegion);
        editRegion.querySelector("input")?.focus();
    }, user);
}
