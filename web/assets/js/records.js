import { apiRequest } from "./api.js";
import { formatDate, productName, referenceNumber } from "./format.js";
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
    table
} from "./module-ui.js";
import { productImage } from "./product-media.js";
import { showToast } from "./ui.js";

const pageSize = 20;

/** Search toolbar placed directly above the results table. */
function createSearchToolbar(placeholder, onSearch) {
    const toolbar = preserveFilterState(node("form", "module-toolbar"));
    toolbar.setAttribute("role", "search");
    const search = createField({
        label: localText("Search", "Raadi"),
        name: "q",
        type: "search",
        placeholder
    });
    const searchButton = button(localText("Search", "Raadi"), "button button-secondary", "submit");
    toolbar.append(search.wrapper, searchButton);
    toolbar.addEventListener("submit", (event) => {
        event.preventDefault();
        void onSearch(search.control.value.trim());
    });
    return { toolbar, search };
}

function goTo(path) {
    window.location.assign(path);
}

function retryButton(onRetry) {
    const retry = button(localText("Try again", "Mar kale isku day"));
    retry.addEventListener("click", onRetry);
    return retry;
}

function customerEditor(customer, onDone) {
    const card = createCard(localText("Edit customer", "Wax ka beddel macmiilka"));
    const name = createField({ label: localText("Full name", "Magaca oo buuxa"), name: "fullName", required: true, maxLength: 160, value: customer.fullName, autocomplete: "name" });
    const phone = createField({ label: localText("Phone number", "Lambarka telefoonka"), name: "phone", type: "tel", maxLength: 32, value: customer.phone ?? "", autocomplete: "tel", placeholder: "+252 61 000 0000" });
    const email = createField({
        label: localText("Contact email", "Iimaylka xiriirka"),
        name: "email",
        type: "email",
        maxLength: 254,
        value: customer.email ?? "",
        autocomplete: "email",
        help: customer.userId
            ? localText(
                "This customer has an online account. Changing the contact email does not change the email they use to sign in.",
                "Macmiilkan wuxuu leeyahay akoon online ah. Beddelka iimaylka xiriirku ma beddelo iimaylka uu ku galo."
            )
            : ""
    });
    const form = node("form", "module-form");
    form.id = "customerEditForm";
    form.append(formGrid(name, phone, email));
    const error = node("div", "form-error-slot");
    const save = button(localText("Save changes", "Kaydi isbeddellada"), "button button-primary", "submit");
    form.append(error, save);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        if (!form.reportValidity()) return;
        setBusy(save, true);
        try {
            const response = await apiRequest(`/customers/${customer.id}`, {
                method: "PATCH",
                body: {
                    fullName: name.control.value.trim(),
                    phone: phone.control.value.trim() || null,
                    email: email.control.value.trim() || null
                }
            });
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

function customerCreateForm() {
    const details = node("details", "module-disclosure");
    const summary = node("summary", "", localText("Add a new customer", "Ku dar macmiil cusub"));
    const card = createCard("");
    const fullName = createField({ label: localText("Full name", "Magaca oo buuxa"), name: "fullName", required: true, maxLength: 160, autocomplete: "name", placeholder: localText("e.g. Aamina Maxamuud Warsame", "tusaale: Aamina Maxamuud Warsame") });
    const phone = createField({ label: localText("Phone number", "Lambarka telefoonka"), name: "phone", type: "tel", maxLength: 32, autocomplete: "tel", placeholder: "+252 61 000 0000" });
    const email = createField({ label: localText("Contact email (optional)", "Iimaylka xiriirka (ikhtiyaari)"), name: "email", type: "email", maxLength: 254, autocomplete: "email" });
    const form = node("form", "module-form");
    form.id = "customerCreateForm";
    form.append(formGrid(fullName, phone, email));
    const error = node("div", "form-error-slot");
    const submit = button(localText("Save customer", "Kaydi macmiilka"), "button button-primary", "submit");
    form.append(error, submit);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        if (!form.reportValidity()) return;
        setBusy(submit, true);
        try {
            const response = await apiRequest("/customers", {
                method: "POST",
                body: {
                    fullName: fullName.control.value.trim(),
                    phone: phone.control.value.trim() || null,
                    email: email.control.value.trim() || null
                }
            });
            goTo(route("customers", response.data.id));
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(submit, false);
        }
    });
    card.append(form);
    details.append(summary, card);
    return details;
}

// Registration and editing: staff and managers. Administrators have read-only access.
const recordEditorRoles = ["staff", "manager"];

async function renderCustomerList(content, initialSearch = "", canEdit = true) {
    const panel = createCard(localText("Customers", "Macaamiisha"), localText(
        "Find a customer by name, phone number or email, or add a new customer.",
        "Ku raadi macmiil magac, lambar telefoon ama iimayl, ama ku dar macmiil cusub."
    ));
    const results = node("div", "table-region");
    let activeQuery = initialSearch;
    const load = async (page = 1) => {
        results.replaceChildren(node("p", "muted", localText("Loading customers…", "Macaamiisha waa la soo rarayaa…")));
        try {
            const response = await apiRequest(`/customers?${queryString({ q: activeQuery, page, limit: pageSize })}`);
            const rows = response.data.map((customer) => [
                personCell(customer.fullName, route("customers", customer.id)),
                customer.phone,
                customer.email,
                formatDate(customer.createdAt),
                link(route("customers", customer.id), localText("View", "Eeg"))
            ]);
            results.replaceChildren(
                table(
                    [localText("Customer", "Macmiil"), localText("Phone", "Telefoon"), localText("Email", "Iimayl"), localText("Added", "La diiwaangeliyey"), ""],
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
    const { toolbar, search } = createSearchToolbar(
        localText("Name, phone number or email", "Magac, lambar telefoon ama iimayl"),
        (query) => {
            activeQuery = query;
            void load(1);
        }
    );
    search.control.value = initialSearch;
    panel.append(toolbar, results);
    content.append(panel);
    if (canEdit) content.append(customerCreateForm());
    await load(1);
}

async function renderCustomerDetails(content, customerId, onEdit, canEdit = true) {
    const card = createCard("");
    content.append(card);
    try {
        const customer = await fetchData(`/customers/${encodeURIComponent(customerId)}`);
        const header = node("div", "record-header");
        const headerCopy = node("div");
        headerCopy.append(
            node("h2", "module-card-title", customer.fullName),
            node("p", "muted record-header-meta", `${referenceNumber("customer", customer.id)} · ${localText("Added", "La diiwaangeliyey")} ${formatDate(customer.createdAt)}`)
        );
        header.append(avatar(customer.fullName, "avatar-initials avatar-large"), headerCopy);
        card.append(header, detailGrid([
            [localText("Phone number", "Lambarka telefoonka"), customer.phone],
            [localText("Contact email", "Iimaylka xiriirka"), customer.email],
            [localText("Online account", "Akoon online ah"), customer.userId ? localText("Yes", "Haa") : localText("No", "Maya")],
            [localText("Last updated", "La cusboonaysiiyey"), formatDate(customer.updatedAt)]
        ]));
        const actions = node("div", "module-actions");
        const back = link(route("customers"), localText("Back to customers", "Ku noqo macaamiisha"), "button button-secondary");
        const edit = button(localText("Edit details", "Wax ka beddel xogta"));
        edit.addEventListener("click", () => onEdit(customer));
        actions.append(back);
        if (canEdit) actions.append(edit);
        card.append(actions);
        const warrantyPanel = createCard(localText("Registered warranties", "Dammaanadaha diiwaangashan"));
        content.append(warrantyPanel);
        try {
            const response = await apiRequest(`/warranties?${queryString({ customerId: customer.id, limit: 10 })}`);
            warrantyPanel.append(table(
                [localText("Warranty", "Dammaanad"), localText("Product", "Alaab"), localText("Expires", "Wuxuu dhacayaa"), localText("Status", "Xaalad")],
                response.data.map((warranty) => [
                    link(route("warranty-lookup", warranty.id), referenceNumber("warranty", warranty.id)),
                    productCell(warranty),
                    formatDate(warranty.expiresOn),
                    statusBadge(warranty.status)
                ]),
                localText("This customer has no registered warranties yet.", "Macmiilkan weli dammaanad looma diiwaangelin.")
            ));
        } catch (error) {
            appendError(warrantyPanel, error);
        }
    } catch (error) {
        appendError(card, error);
    }
}

export async function renderCustomerModule(root, id, user) {
    const canEdit = recordEditorRoles.includes(user?.role);
    const content = createPage(root, localText("Customer directory", "Hagaha macaamiisha"), localText(
        "Customer records used for warranty registration and after-sales service.",
        "Diiwaannada macaamiisha ee loo isticmaalo diiwaangelinta dammaanadda iyo adeegga iibka kadib."
    ));
    if (!id) {
        await renderCustomerList(content, "", canEdit);
        return;
    }
    const editRegion = node("div");
    content.append(editRegion);
    await renderCustomerDetails(content, id, (customer) => {
        editRegion.replaceChildren(customerEditor(customer, () => void renderCustomerModule(root, String(customer.id), user)));
        editRegion.querySelector("input")?.focus();
    }, canEdit);
}

/** Product name with its category illustration. */
export function productCell(record) {
    const cell = node("span", "product-table-cell");
    const copy = node("span", "product-table-copy");
    copy.append(node("strong", "", productName(record)));
    if (record?.category || record?.sku) {
        copy.append(node("small", "", [record.category, record.sku].filter(Boolean).join(" · ")));
    }
    cell.append(productImage(record, "sm"), copy);
    return cell;
}

function productFields(product = {}) {
    return {
        sku: createField({ label: "SKU", name: "sku", required: true, maxLength: 64, value: product.sku ?? "", placeholder: localText("e.g. PH-SAM-A15", "tusaale: PH-SAM-A15") }),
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

function productEditor(product, onDone) {
    const card = createCard(localText("Edit product", "Wax ka beddel alaabta"));
    const fields = productFields(product);
    const form = node("form", "module-form");
    form.id = "productEditForm";
    form.append(formGrid(fields.sku, fields.brand, fields.model, fields.category, fields.description));
    const error = node("div", "form-error-slot");
    const save = button(localText("Save changes", "Kaydi isbeddellada"), "button button-primary", "submit");
    form.append(error, save);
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

function productCreateForm() {
    const details = node("details", "module-disclosure");
    const summary = node("summary", "", localText("Add a product to the catalog", "Ku dar alaab kaydka"));
    const card = createCard("");
    const fields = productFields();
    const form = node("form", "module-form");
    form.id = "productCreateForm";
    form.append(formGrid(fields.sku, fields.brand, fields.model, fields.category, fields.description));
    const error = node("div", "form-error-slot");
    const submit = button(localText("Save product", "Kaydi alaabta"), "button button-primary", "submit");
    form.append(error, submit);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        if (!form.reportValidity()) return;
        setBusy(submit, true);
        try {
            const response = await apiRequest("/products", { method: "POST", body: productPayload(fields) });
            goTo(route("products", response.data.id));
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(submit, false);
        }
    });
    card.append(form);
    details.append(summary, card);
    return details;
}

async function renderProductList(content, canEdit = true) {
    const panel = createCard(localText("Product catalog", "Kaydka alaabta"), localText(
        "Search the catalog by SKU, brand, model or category.",
        "Ka raadi kaydka SKU, summad, nooc ama qayb."
    ));
    const results = node("div", "table-region");
    let activeQuery = "";
    const load = async (page = 1) => {
        results.replaceChildren(node("p", "muted", localText("Loading products…", "Alaabta waa la soo rarayaa…")));
        try {
            const response = await apiRequest(`/products?${queryString({ q: activeQuery, page, limit: pageSize })}`);
            const rows = response.data.map((product) => [
                productCell(product),
                product.category,
                node("span", "identifier", product.sku),
                link(route("products", product.id), localText("View", "Eeg"))
            ]);
            results.replaceChildren(
                table(
                    [localText("Product", "Alaab"), localText("Category", "Qayb"), "SKU", ""],
                    rows,
                    activeQuery
                        ? localText("No products match this search.", "Alaab u dhiganta raadintan lama helin.")
                        : localText("The catalog is empty. Add the first product below.", "Kaydku waa madhan yahay. Hoos ku dar alaabta ugu horreysa.")
                ),
                pagination(response.meta, (nextPage) => void load(nextPage))
            );
        } catch (error) {
            results.replaceChildren();
            appendError(results, error);
            results.append(retryButton(() => void load(page)));
        }
    };
    const { toolbar } = createSearchToolbar(
        localText("SKU, brand, model or category", "SKU, summad, nooc ama qayb"),
        (query) => {
            activeQuery = query;
            void load(1);
        }
    );
    panel.append(toolbar, results);
    content.append(panel);
    if (canEdit) content.append(productCreateForm());
    await load(1);
}

function productItemForm(product) {
    const card = createCard(localText("Register a unit", "Diiwaangeli hal unug"), localText(
        "Record the serial number and/or IMEI of a unit before registering its warranty.",
        "Diiwaangeli lambarka taxanaha iyo/ama IMEI-ga unugga ka hor intaadan diiwaangelin dammaanaddiisa."
    ));
    const serial = createField({ label: localText("Serial number", "Lambarka taxanaha"), name: "serialNumber", maxLength: 100, autocomplete: "off" });
    const imei = createField({
        label: "IMEI",
        name: "imei",
        maxLength: 15,
        inputMode: "numeric",
        pattern: "\\d{15}",
        autocomplete: "off",
        placeholder: "356789012345678",
        help: localText("15 digits. Dial *#06# on the phone to display it.", "15 lambar. Taleefanka ku garaac *#06# si uu u muuqdo.")
    });
    const form = node("form", "module-form");
    form.id = "productItemCreateForm";
    form.append(formGrid(serial, imei));
    const error = node("div", "form-error-slot");
    const result = node("div", "form-result-slot");
    const submit = button(localText("Register unit", "Diiwaangeli unugga"), "button button-primary", "submit");
    form.append(error, submit, result);
    imei.control.addEventListener("input", () => {
        const digits = imei.control.value.replace(/\D/g, "").slice(0, 15);
        if (digits !== imei.control.value) imei.control.value = digits;
    });
    const showError = (message) => {
        const validationError = node("p", "inline-error", message);
        validationError.setAttribute("role", "alert");
        error.append(validationError);
    };
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        result.replaceChildren();
        const serialValue = serial.control.value.trim();
        const imeiValue = imei.control.value.trim();
        if (!serialValue && !imeiValue) {
            showError(localText("Enter a serial number, an IMEI, or both.", "Geli lambarka taxanaha, IMEI, ama labadaba."));
            serial.control.focus();
            return;
        }
        if (imeiValue && !/^\d{15}$/.test(imeiValue)) {
            showError(localText("An IMEI must contain exactly 15 digits.", "IMEI-gu waa inuu ka koobnaadaa 15 lambar oo keliya."));
            imei.control.focus();
            return;
        }
        setBusy(submit, true);
        try {
            const response = await apiRequest(`/products/${product.id}/items`, {
                method: "POST",
                body: { serialNumber: serialValue || null, imei: imeiValue || null }
            });
            appendSuccess(result, localText(
                `Unit registered. Unit number: ${response.data.id}. Enter this number when registering the warranty.`,
                `Unugga waa la diiwaangeliyey. Lambarka unugga: ${response.data.id}. Geli lambarkan markaad diiwaangelinayso dammaanadda.`
            ));
            const actions = node("div", "module-actions");
            actions.append(link(`${route("warranty-registration")}&item=${encodeURIComponent(response.data.id)}`, localText("Register its warranty", "Diiwaangeli dammaanaddiisa"), "button button-primary"));
            result.append(actions);
            serial.control.value = "";
            imei.control.value = "";
        } catch (requestError) {
            appendError(error, requestError);
        } finally {
            setBusy(submit, false);
        }
    });
    card.append(form);
    return card;
}

async function renderProductDetails(content, productId, onEdit, user) {
    const card = createCard("");
    content.append(card);
    try {
        const product = await fetchData(`/products/${encodeURIComponent(productId)}`);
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
        const canEdit = ["staff", "manager"].includes(user?.role);
        if (canEdit) {
            const edit = button(localText("Edit product", "Wax ka beddel alaabta"));
            edit.addEventListener("click", () => onEdit(product));
            actions.append(edit);
        }
        card.append(actions);
        if (canEdit) content.append(productItemForm(product));
    } catch (error) {
        appendError(card, error);
    }
}

export async function renderProductModule(root, id, user) {
    const content = createPage(root, localText("Product catalog", "Kaydka alaabta"), localText(
        "Manage product models and register individual units by serial number or IMEI.",
        "Maamul noocyada alaabta oo diiwaangeli unug kasta lambarka taxanaha ama IMEI."
    ));
    if (!id) {
        await renderProductList(content, recordEditorRoles.includes(user?.role));
        return;
    }
    const editRegion = node("div");
    content.append(editRegion);
    await renderProductDetails(content, id, (product) => {
        editRegion.replaceChildren(productEditor(product, () => void renderProductModule(root, String(product.id), user)));
        editRegion.querySelector("input")?.focus();
    }, user);
}
