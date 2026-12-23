import { apiRequest } from "./api.js";
import {
    appendError,
    appendSuccess,
    button,
    createCard,
    createField,
    createPage,
    displayValue,
    fetchData,
    formGrid,
    link,
    localText,
    node,
    pagination,
    preserveFilterState,
    queryString,
    route,
    setBusy,
    table
} from "./module-ui.js";
import { showToast } from "./ui.js";

const pageSize = 20;

function addListHeader(panel, onSearch, createLink) {
    const toolbar = preserveFilterState(node("form", "module-toolbar"));
    const search = createField({
        label: localText("Search", "Raadi"),
        name: "q",
        placeholder: localText("Name, email, phone, SKU, brand or model", "Magac, iimayl, telefoon, SKU, summad ama nooc")
    });
    const searchButton = button(localText("Search", "Raadi"), "button button-secondary", "submit");
    toolbar.append(search.wrapper, searchButton);
    toolbar.addEventListener("submit", (event) => {
        event.preventDefault();
        void onSearch(search.control.value.trim());
    });
    panel.append(toolbar);
    if (createLink) panel.append(createLink);
    return search;
}

function detailList(entries) {
    const list = node("dl", "detail-grid");
    for (const [label, value] of entries) {
        const item = node("div", "detail-item");
        item.append(node("dt", "", label), node("dd", "", displayValue(value)));
        list.append(item);
    }
    return list;
}

function goTo(path) {
    window.location.assign(path);
}

function customerEditor(customer, onDone) {
    const card = createCard(localText("Edit customer", "Wax ka beddel macmiilka"));
    const name = createField({ label: localText("Full name", "Magaca oo buuxa"), name: "fullName", required: true, maxLength: 160, value: customer.fullName });
    const phone = createField({ label: localText("Phone", "Telefoon"), name: "phone", type: "tel", maxLength: 32, value: customer.phone ?? "" });
    const email = createField({ label: localText("Email", "Iimayl"), name: "email", type: "email", maxLength: 254, value: customer.email ?? "" });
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
            showToast(localText("Customer updated.", "Macmiilka waa la cusboonaysiiyey."));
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
    const summary = node("summary", "", localText("Add a customer", "Ku dar macmiil"));
    const card = createCard("");
    const fullName = createField({ label: localText("Full name", "Magaca oo buuxa"), name: "fullName", required: true, maxLength: 160 });
    const phone = createField({ label: localText("Phone", "Telefoon"), name: "phone", type: "tel", maxLength: 32 });
    const email = createField({ label: localText("Email", "Iimayl"), name: "email", type: "email", maxLength: 254 });
    const form = node("form", "module-form");
    form.id = "customerCreateForm";
    form.append(formGrid(fullName, phone, email));
    const error = node("div", "form-error-slot");
    const submit = button(localText("Create customer", "Samee macmiil"), "button button-primary", "submit");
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

async function renderCustomerList(content, initialSearch = "") {
    const panel = createCard(localText("Customers", "Macaamiisha"), localText(
        "Search and maintain customer records. Warranty and claim access remains scoped by the API.",
        "Raadi oo maamul diiwaannada macaamiisha. API-gu ayaa xaddidaya helitaanka dammaanadaha iyo codsiyada."
    ));
    content.append(panel, customerCreateForm());
    const results = node("div", "table-region");
    panel.append(results);
    let activeQuery = initialSearch;
    const load = async (page = 1) => {
        results.replaceChildren(node("p", "muted", localText("Loading customers…", "Macaamiisha waa la rarayaa…")));
        try {
            const response = await apiRequest(`/customers?${queryString({ q: activeQuery, page, limit: pageSize })}`);
            const rows = response.data.map((customer) => {
                const customerName = link(route("customers", customer.id), customer.fullName);
                return [
                    customerName,
                    customer.email,
                    customer.phone,
                    link(route("customers", customer.id), localText("View", "Arag"))
                ];
            });
            results.replaceChildren(
                table(
                    [localText("Customer", "Macmiil"), localText("Email", "Iimayl"), localText("Phone", "Telefoon"), localText("Details", "Faahfaahin")],
                    rows,
                    localText("No customers found for this search.", "Lama helin macaamiil u dhigma raadintan.")
                ),
                pagination(response.meta, (nextPage) => void load(nextPage))
            );
        } catch (error) {
            results.replaceChildren();
            appendError(results, error);
            const retry = button(localText("Retry", "Mar kale"));
            retry.addEventListener("click", () => void load(page));
            results.append(retry);
        }
    };
    const search = addListHeader(panel, (query) => {
        activeQuery = query;
        void load(1);
    });
    search.control.value = initialSearch;
    await load(1);
}

async function renderCustomerDetails(content, customerId, onEdit) {
    const card = createCard(localText("Customer record", "Diiwaanka macmiilka"));
    content.append(card);
    try {
        const customer = await fetchData(`/customers/${encodeURIComponent(customerId)}`);
        card.append(detailList([
            ["ID", customer.id],
            [localText("Full name", "Magaca oo buuxa"), customer.fullName],
            [localText("Email", "Iimayl"), customer.email],
            [localText("Phone", "Telefoon"), customer.phone],
            [localText("Created", "La sameeyey"), customer.createdAt]
        ]));
        const actions = node("div", "module-actions");
        const back = link(route("customers"), localText("Back to customers", "Ku noqo macaamiisha"), "button button-secondary");
        const edit = button(localText("Edit customer", "Wax ka beddel macmiilka"));
        edit.addEventListener("click", () => onEdit(customer));
        actions.append(back, edit);
        card.append(actions);
        const warrantyPanel = createCard(localText("Customer warranties", "Dammaanadaha macmiilka"));
        content.append(warrantyPanel);
        try {
            const response = await apiRequest(`/warranties?${queryString({ customerId: customer.id, limit: 10 })}`);
            warrantyPanel.append(table(
                ["ID", localText("Product", "Alaab"), localText("Expires", "Dhacaya"), localText("Status", "Xaalad")],
                response.data.map((warranty) => [
                    link(route("warranty-lookup", warranty.id), `#${warranty.id}`),
                    `${warranty.brand} ${warranty.model}`,
                    warranty.expiresOn,
                    warranty.status
                ]),
                localText("No warranties are linked to this customer.", "Macmiilkan kuma xirna dammaanad.")
            ));
        } catch (error) {
            appendError(warrantyPanel, error);
        }
    } catch (error) {
        appendError(card, error);
    }
}

export async function renderCustomerModule(root, id) {
    const content = createPage(root, localText("Customer directory", "Hagaha macaamiisha"), localText(
        "Customer records used by warranty registration and service workflows.",
        "Diiwaannada macaamiisha ee loo adeegsado diiwaangelinta dammaanadaha iyo adeegga."
    ));
    if (!id) {
        await renderCustomerList(content);
        return;
    }
    const editRegion = node("div");
    content.append(editRegion);
    await renderCustomerDetails(content, id, (customer) => {
        editRegion.replaceChildren(customerEditor(customer, () => void renderCustomerModule(root, String(customer.id))));
    });
}

function productEditor(product, onDone) {
    const card = createCard(localText("Edit product", "Wax ka beddel alaabta"));
    const sku = createField({ label: "SKU", name: "sku", required: true, maxLength: 64, value: product.sku });
    const brand = createField({ label: localText("Brand", "Summad"), name: "brand", required: true, maxLength: 100, value: product.brand });
    const model = createField({ label: localText("Model", "Nooc"), name: "model", required: true, maxLength: 120, value: product.model });
    const category = createField({ label: localText("Category", "Qayb"), name: "category", required: true, maxLength: 80, value: product.category });
    const description = createField({ label: localText("Description", "Sharaxaad"), name: "description", rows: 3, maxLength: 500, value: product.description ?? "" });
    const form = node("form", "module-form");
    form.id = "productEditForm";
    form.append(formGrid(sku, brand, model, category, description));
    const error = node("div", "form-error-slot");
    const save = button(localText("Save changes", "Kaydi isbeddellada"), "button button-primary", "submit");
    form.append(error, save);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        if (!form.reportValidity()) return;
        setBusy(save, true);
        try {
            const response = await apiRequest(`/products/${product.id}`, {
                method: "PATCH",
                body: {
                    sku: sku.control.value.trim(),
                    brand: brand.control.value.trim(),
                    model: model.control.value.trim(),
                    category: category.control.value.trim(),
                    description: description.control.value.trim() || null
                }
            });
            showToast(localText("Product updated.", "Alaabta waa la cusboonaysiiyey."));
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
    const sku = createField({ label: "SKU", name: "sku", required: true, maxLength: 64 });
    const brand = createField({ label: localText("Brand", "Summad"), name: "brand", required: true, maxLength: 100 });
    const model = createField({ label: localText("Model", "Nooc"), name: "model", required: true, maxLength: 120 });
    const category = createField({ label: localText("Category", "Qayb"), name: "category", required: true, maxLength: 80 });
    const description = createField({ label: localText("Description", "Sharaxaad"), name: "description", rows: 3, maxLength: 500 });
    const form = node("form", "module-form");
    form.id = "productCreateForm";
    form.append(formGrid(sku, brand, model, category, description));
    const error = node("div", "form-error-slot");
    const submit = button(localText("Create product", "Samee alaab"), "button button-primary", "submit");
    form.append(error, submit);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        if (!form.reportValidity()) return;
        setBusy(submit, true);
        try {
            const response = await apiRequest("/products", {
                method: "POST",
                body: {
                    sku: sku.control.value.trim(),
                    brand: brand.control.value.trim(),
                    model: model.control.value.trim(),
                    category: category.control.value.trim(),
                    description: description.control.value.trim() || null
                }
            });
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

async function renderProductList(content) {
    const panel = createCard(localText("Product catalog", "Kaydka alaabta"), localText(
        "Catalog entries and identifiers are loaded from the API.",
        "Alaabta iyo aqoonsiyadeeda waxaa laga soo qaadaa API-ga."
    ));
    content.append(panel, productCreateForm());
    const results = node("div", "table-region");
    panel.append(results);
    let activeQuery = "";
    const load = async (page = 1) => {
        results.replaceChildren(node("p", "muted", localText("Loading products…", "Alaabta waa la rarayaa…")));
        try {
            const response = await apiRequest(`/products?${queryString({ q: activeQuery, page, limit: pageSize })}`);
            const rows = response.data.map((product) => {
                const productCell = node("div", "product-table-cell");
                const image = node("img", "product-thumb");
                image.src = "assets/images/product-default.svg";
                image.alt = "";
                productCell.append(image, node("span", "", `${product.brand} ${product.model}`));
                return [
                    productCell,
                    product.sku,
                    product.category,
                    link(route("products", product.id), localText("Open catalog entry", "Fur diiwaanka"))
                ];
            });
            results.replaceChildren(
                table(
                    [localText("Product", "Alaab"), "SKU", localText("Category", "Qayb"), localText("Details", "Faahfaahin")],
                    rows,
                    localText("No products found.", "Lama helin alaab.")
                ),
                pagination(response.meta, (nextPage) => void load(nextPage))
            );
        } catch (error) {
            results.replaceChildren();
            appendError(results, error);
            const retry = button(localText("Retry", "Mar kale"));
            retry.addEventListener("click", () => void load(page));
            results.append(retry);
        }
    };
    const search = addListHeader(panel, (query) => {
        activeQuery = query;
        void load(1);
    });
    search.control.placeholder = localText("SKU, brand, model or category", "SKU, summad, nooc ama qayb");
    await load(1);
}

function productItemForm(product) {
    const card = createCard(localText("Register an individual product item", "Diiwaangeli hal alaab oo gaar ah"), localText(
        "The API accepts a serial number, an IMEI, or both. Product items cannot currently be listed or searched by the frontend.",
        "API-gu wuxuu aqbalaa lambarka taxanaha, IMEI ama labadaba. Hadda alaabaha gaarka ah lama soo bandhigi karo ama laguma raadin karo frontend-ka."
    ));
    const serial = createField({ label: localText("Serial number", "Lambarka taxanaha"), name: "serialNumber", maxLength: 100 });
    const imei = createField({ label: "IMEI", name: "imei", maxLength: 15, min: 15, max: 15, help: localText("If provided, enter exactly 15 digits.", "Haddii la geliyo, geli 15 lambar oo sax ah.") });
    const form = node("form", "module-form");
    form.id = "productItemCreateForm";
    form.append(formGrid(serial, imei));
    const error = node("div", "form-error-slot");
    const result = node("div", "form-result-slot");
    const submit = button(localText("Register item", "Diiwaangeli alaabta"), "button button-primary", "submit");
    form.append(error, submit, result);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        result.replaceChildren();
        if (!serial.control.value.trim() && !imei.control.value.trim()) {
            const validationError = node("p", "inline-error", localText(
                "Provide a serial number, an IMEI, or both.",
                "Geli lambarka taxanaha, IMEI ama labadaba."
            ));
            validationError.setAttribute("role", "alert");
            error.append(validationError);
            return;
        }
        if (imei.control.value.trim() && !/^\d{15}$/.test(imei.control.value.trim())) {
            const validationError = node("p", "inline-error", localText(
                "IMEI must contain exactly 15 digits.",
                "IMEI-gu waa inuu ka koobnaadaa 15 lambar oo sax ah."
            ));
            validationError.setAttribute("role", "alert");
            error.append(validationError);
            return;
        }
        setBusy(submit, true);
        try {
            const response = await apiRequest(`/products/${product.id}/items`, {
                method: "POST",
                body: {
                    serialNumber: serial.control.value.trim() || null,
                    imei: imei.control.value.trim() || null
                }
            });
            appendSuccess(result, localText(
                `Item #${response.data.id} registered. Use this ID when registering its warranty.`,
                `Alaabta #${response.data.id} waa la diiwaangeliyey. Isticmaal lambarkan markaad diiwaangelinayso dammaanaddeeda.`
            ));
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

async function renderProductDetails(content, productId, onEdit) {
    const card = createCard(localText("Catalog entry", "Diiwaanka kaydka"));
    content.append(card);
    try {
        const product = await fetchData(`/products/${encodeURIComponent(productId)}`);
        card.append(detailList([
            ["ID", product.id],
            ["SKU", product.sku],
            [localText("Brand", "Summad"), product.brand],
            [localText("Model", "Nooc"), product.model],
            [localText("Category", "Qayb"), product.category],
            [localText("Description", "Sharaxaad"), product.description]
        ]));
        const actions = node("div", "module-actions");
        actions.append(link(route("products"), localText("Back to products", "Ku noqo alaabta"), "button button-secondary"));
        const edit = button(localText("Edit product", "Wax ka beddel alaabta"));
        edit.addEventListener("click", () => onEdit(product));
        actions.append(edit);
        card.append(actions);
        content.append(productItemForm(product));
    } catch (error) {
        appendError(card, error);
    }
}

export async function renderProductModule(root, id) {
    const content = createPage(root, localText("Product catalog", "Kaydka alaabta"), localText(
        "Maintain catalog models and register individual serialised items.",
        "Maamul noocyada alaabta oo diiwaangeli alaab kasta oo leh aqoonsi u gaar ah."
    ));
    if (!id) {
        await renderProductList(content);
        return;
    }
    const editRegion = node("div");
    content.append(editRegion);
    await renderProductDetails(content, id, (product) => {
        editRegion.replaceChildren(productEditor(product, () => void renderProductModule(root, String(product.id))));
    });
}
