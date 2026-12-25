/*
 * Catalog management (Lab 06 Phase 6B): products, brands, variants, prices
 * and the image gallery. Staff, managers and administrators can read;
 * managers and administrators can change the catalog. The API enforces every
 * rule; the screen only hides what a role cannot do. Prices shown here are
 * demonstration prices until verified prices are entered (Phase 6C).
 */
import { apiRequest } from "./api.js";
import {
    appendError, appendInlineError, button, createCard, createField, createPage, detailGrid,
    fetchData, link, loadingState, localText, markInvalidFields, node, pagination, preserveFilterState,
    queryString, route, setBusy, table, copyableIdentifier
} from "./module-ui.js";
import {
    catalogConditions, catalogProductName, categoryName, conditionLabel, formatMoney, imageAlt, imageFileProblem,
    imageTypes, previewDiscount, priceSummary, productStatusBadge, productStockBadges, specificationKeys, specificationLabel, stockBandBadge
} from "./catalog-format.js";
import { formatDate } from "./format.js";
import { productImage } from "./product-media.js";
import { confirmDialog, showToast } from "./ui.js";

const editorRoles = ["manager", "administrator"];
const pageSize = 20;

/** createField with ids unique to one form, so two forms may share field names. */
export function scopedField(scope, options) {
    const field = createField(options);
    const id = `${scope}-${String(options.name).replace(/[^\w-]/g, "-")}`;
    field.control.id = id;
    field.wrapper.querySelector("label").htmlFor = id;
    const help = field.wrapper.querySelector(".field-help");
    if (help) {
        help.id = `${id}-help`;
        field.control.setAttribute("aria-describedby", help.id);
    }
    field.error.id = `${id}-error`;
    return field;
}

export function checkboxField(scope, name, label, checked = false) {
    const wrapper = node("div", "form-field form-check");
    const control = node("input");
    control.type = "checkbox";
    control.name = name;
    control.id = `${scope}-${name}`;
    control.checked = checked;
    const labelElement = node("label", "", label);
    labelElement.htmlFor = control.id;
    wrapper.append(control, labelElement);
    return { wrapper, control };
}

function grid(...fields) {
    const element = node("div", "form-grid");
    for (const field of fields) element.append(field.wrapper);
    return element;
}

const textOrNull = (value) => {
    const text = String(value ?? "").trim();
    return text === "" ? null : text;
};
const intOrNull = (value) => {
    const text = String(value ?? "").trim();
    return text === "" ? null : Number(text);
};

function demoPriceNotice() {
    const notice = node("p", "catalog-notice");
    notice.setAttribute("role", "note");
    notice.textContent = localText(
        "Prices are demonstration prices until verified prices are entered. Stock counts come from the registered units.",
        "Qiimayaashu waa tusaale ilaa qiimayaal la hubiyey la geliyo. Tirada kaydka waxaa laga xisaabiyaa qalabka la diiwaangeliyey."
    );
    return notice;
}

/** Product thumbnail: the primary photo, or the category illustration when there is none. */
function productThumb(product, size = "sm") {
    const image = product?.primaryImage;
    if (!image) return productImage({ category: product?.categorySlug ?? product?.category, sku: product?.sku, model: product?.model }, size);
    const element = node("img", `product-media product-media-${size} product-photo`);
    element.src = image.thumbUrl;
    element.alt = "";
    element.loading = "lazy";
    element.decoding = "async";
    element.width = size === "lg" ? 96 : size === "md" ? 56 : 40;
    element.height = element.width;
    return element;
}

export async function renderCatalogModule(root, id, user) {
    const canEdit = editorRoles.includes(user?.role);
    const content = createPage(root, localText("Store catalog", "Alaabta dukaanka"), canEdit
        ? localText("Products, variants, prices, photos and publication for the store.", "Alaabta, noocyada, qiimayaasha, sawirrada iyo daabacaadda dukaanka.")
        : localText("Products, variants, prices and stock (view only).", "Alaabta, noocyada, qiimayaasha iyo kaydka (eegis keliya)."));
    if (id) {
        await renderProductEditor(content, id, user);
        return;
    }
    await renderCatalogList(content, user, canEdit);
}

/* --------------------------------------------------------------- list */

async function renderCatalogList(content, user, canEdit) {
    const [brands, categories] = await Promise.all([fetchData("/catalog-admin/brands"), fetchData("/catalog-admin/categories")]);
    const panel = createCard(localText("Products", "Alaabta"), localText(
        "Search by name, brand, model or SKU, and filter by status and stock.",
        "Ku raadi magac, summad, nooc ama SKU, oo ku shaandhee xaalad iyo kayd."
    ));
    const form = preserveFilterState(node("form", "module-toolbar catalog-filters"));
    form.id = "catalogFilterForm";
    form.setAttribute("role", "search");
    const params = new URLSearchParams(window.location.search);
    const q = scopedField("catalogFilter", { label: localText("Search", "Raadi"), name: "q", type: "search", placeholder: localText("Name, model or SKU", "Magac, nooc ama SKU"), value: params.get("q") ?? "" });
    const brand = scopedField("catalogFilter", { label: localText("Brand", "Summad"), name: "brandId", blankLabel: localText("All brands", "Dhammaan summadaha"), options: brands.map((b) => ({ value: b.id, label: b.name })) });
    const category = scopedField("catalogFilter", { label: localText("Category", "Qayb"), name: "categoryId", blankLabel: localText("All categories", "Dhammaan qaybaha"), options: categories.map((c) => ({ value: c.id, label: localText(c.nameEn, c.nameSo) })) });
    const status = scopedField("catalogFilter", { label: localText("Status", "Xaalad"), name: "status", blankLabel: localText("Current (not archived)", "Hadda (aan meel la dhigin)"), options: [
        { value: "published", label: localText("Published", "La daabacay") },
        { value: "draft", label: localText("Draft", "Qabyo") },
        { value: "archived", label: localText("Archived", "Meel la dhigay") },
        { value: "all", label: localText("All, including archived", "Dhammaan, oo ay ku jiraan kuwa meel la dhigay") }
    ] });
    const stock = scopedField("catalogFilter", { label: localText("Stock", "Kayd"), name: "stock", blankLabel: localText("Any stock", "Kayd kasta"), options: [
        { value: "available", label: localText("Available", "La heli karo") },
        { value: "low", label: localText("Low stock", "Kaydku wuu yar yahay") },
        { value: "partial", label: localText("Some variants unavailable", "Noocyada qaar waa dhammaadeen") },
        { value: "out", label: localText("Out of stock", "Kaydku wuu dhammaaday") }
    ] });
    const sort = scopedField("catalogFilter", { label: localText("Sort by", "U kala sooc"), name: "sort", blankLabel: localText("Recently updated", "Dhowaan la cusboonaysiiyey"), options: [
        { value: "name", label: localText("Name", "Magac") },
        { value: "stock", label: localText("Fewest in stock", "Kaydka ugu yar") },
        { value: "price", label: localText("Lowest price", "Qiimaha ugu hooseeya") }
    ] });
    const submit = button(localText("Apply", "Ku dabaq"), "button button-secondary", "submit");
    form.append(q.wrapper, brand.wrapper, category.wrapper, status.wrapper, stock.wrapper, sort.wrapper, submit);
    const results = node("div", "table-region");
    results.id = "catalogResults";
    const load = async (page = 1) => {
        results.replaceChildren(loadingState(localText("Loading products…", "Alaabta waa la soo rarayaa…")));
        const query = queryString({
            q: q.control.value.trim(), brandId: brand.control.value, categoryId: category.control.value,
            status: status.control.value, stock: stock.control.value, sort: sort.control.value, page, limit: pageSize
        });
        try {
            const response = await apiRequest(`/catalog-admin/products?${query}`);
            const rows = response.data.map((product) => {
                const cell = node("span", "product-cell");
                const copy = node("span", "product-cell-copy");
                copy.append(node("strong", "", catalogProductName(product)), node("small", "muted", product.sku));
                cell.append(productThumb(product), copy);
                const badges = node("span", "badge-stack");
                badges.append(productStatusBadge(product.status));
                if (product.isFeatured) badges.append(node("span", "status-badge catalog-featured", localText("Featured", "La soo bandhigay")));
                return [
                    link(route("catalog", product.id), cell, "product-link"),
                    categoryName(product),
                    badges,
                    product.priceFrom ? localText(`from ${formatMoney(product.priceFrom)}`, `laga bilaabo ${formatMoney(product.priceFrom)}`) : "—",
                    node("span", "badge-stack", productStockBadges(product.stock)),
                    formatDate(product.updatedAt)
                ];
            });
            results.replaceChildren(
                table([
                    localText("Product", "Alaab"), localText("Category", "Qayb"), localText("Status", "Xaalad"),
                    localText("Price", "Qiime"), localText("Stock", "Kayd"), localText("Updated", "La cusboonaysiiyey")
                ], rows, localText("No products match these filters.", "Alaab u dhiganta shaandhayntan lama helin.")),
                pagination(response.meta, (next) => void load(next))
            );
        } catch (error) {
            results.replaceChildren();
            appendError(results, error);
        }
    };
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        void load(1);
    });
    panel.append(demoPriceNotice(), form, results);
    if (canEdit) {
        content.append(productCreateForm(brands, categories), brandManager(brands));
    }
    content.append(panel);
    await load(1);
}

function productCreateForm(brands, categories) {
    const details = node("details", "surface-card module-disclosure");
    details.id = "catalogCreate";
    details.append(node("summary", "", localText("Add a product", "Ku dar alaab")));
    const form = node("form", "module-disclosure-body");
    form.id = "catalogCreateForm";
    form.noValidate = true;
    const brand = scopedField("catalogCreate", { label: localText("Brand", "Summad"), name: "brandId", required: true, options: brands.filter((b) => b.isActive).map((b) => ({ value: b.id, label: b.name })), help: brands.length ? "" : localText("Add a brand first (below).", "Marka hore ku dar summad (hoose).") });
    const category = scopedField("catalogCreate", { label: localText("Category", "Qayb"), name: "categoryId", required: true, options: categories.map((c) => ({ value: c.id, label: localText(c.nameEn, c.nameSo) })) });
    const model = scopedField("catalogCreate", { label: localText("Model", "Nooc"), name: "model", required: true, maxLength: 120, placeholder: localText("e.g. Galaxy A15", "tusaale: Galaxy A15") });
    const sku = scopedField("catalogCreate", { label: "SKU", name: "sku", required: true, maxLength: 64, placeholder: "PH-SAM-A15", help: localText("Unique product code; it cannot be reused.", "Koodh gaar ah; dib looma isticmaali karo.") });
    const descriptionEn = scopedField("catalogCreate", { label: localText("Description (English)", "Sharaxaad (Ingiriisi)"), name: "descriptionEn", rows: 3, maxLength: 5000, help: localText("Needed before publishing. Use verified details only.", "Waa loo baahan yahay ka hor daabacaadda. Isticmaal xog la hubiyey oo keliya.") });
    const message = node("div", "form-feedback");
    const submit = button(localText("Create draft", "Samee qabyo"), "button button-primary", "submit");
    form.append(grid(brand, category, model, sku), grid(descriptionEn), message, submit);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        message.replaceChildren();
        setBusy(submit, true, localText("Creating…", "Waa la samaynayaa…"));
        try {
            const body = {
                sku: sku.control.value.trim(), brandId: intOrNull(brand.control.value), categoryId: intOrNull(category.control.value),
                model: model.control.value.trim(), descriptionEn: textOrNull(descriptionEn.control.value)
            };
            const response = await apiRequest("/catalog-admin/products", { method: "POST", body });
            showToast(localText("Draft product created.", "Alaabta qabyada ah waa la sameeyey."));
            window.location.assign(route("catalog", response.data.id));
        } catch (error) {
            appendError(message, error);
        } finally {
            setBusy(submit, false);
        }
    });
    details.append(form);
    return details;
}

function brandManager(brands) {
    const details = node("details", "surface-card module-disclosure");
    details.id = "catalogBrands";
    details.append(node("summary", "", localText(`Brands (${brands.length})`, `Summadaha (${brands.length})`)));
    const body = node("div", "module-disclosure-body");
    const list = node("ul", "brand-list");
    for (const brand of brands) {
        const item = node("li", "brand-list-item");
        item.append(node("span", "", brand.name), node("small", "muted", localText(`${brand.productCount ?? 0} products`, `${brand.productCount ?? 0} alaab`)));
        if (!brand.isActive) item.append(node("span", "status-badge status-expired", localText("Inactive", "Aan firfircoonayn")));
        list.append(item);
    }
    const form = node("form", "inline-form");
    form.id = "brandCreateForm";
    form.noValidate = true;
    const name = scopedField("brandCreate", { label: localText("New brand name", "Magaca summadda cusub"), name: "name", required: true, maxLength: 100 });
    const message = node("div", "form-feedback");
    const submit = button(localText("Add brand", "Ku dar summad"), "button button-secondary", "submit");
    form.append(name.wrapper, submit, message);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        message.replaceChildren();
        setBusy(submit, true);
        try {
            await apiRequest("/catalog-admin/brands", { method: "POST", body: { name: name.control.value.trim() } });
            showToast(localText("Brand added.", "Summadda waa la daray."));
            window.location.reload();
        } catch (error) {
            appendError(message, error);
        } finally {
            setBusy(submit, false);
        }
    });
    body.append(brands.length ? list : node("p", "muted", localText("No brands yet.", "Weli summad ma jirto.")), form);
    details.append(body);
    return details;
}

/* ------------------------------------------------------------- editor */

async function renderProductEditor(content, productId, user) {
    let product;
    try {
        product = await fetchData(`/catalog-admin/products/${encodeURIComponent(productId)}`);
    } catch (error) {
        const card = createCard("");
        appendError(card, error);
        const actions = node("div", "module-actions");
        actions.append(link(route("catalog"), localText("Back to catalog", "Ku noqo liiska alaabta"), "button button-secondary"));
        card.append(actions);
        content.append(card);
        return;
    }
    const reload = () => void renderCatalogModule(document.getElementById("moduleView"), String(product.id), user);
    const canEdit = product.permissions?.edit === true;
    const [brands, categories] = canEdit
        ? await Promise.all([fetchData("/catalog-admin/brands"), fetchData("/catalog-admin/categories")])
        : [[], []];
    content.append(
        productHeader(product, canEdit, reload),
        canEdit ? productDetailsForm(product, brands, categories, reload) : productDetailsView(product),
        variantsCard(product, canEdit, reload),
        galleryCard(product, canEdit, reload)
    );
}

function productHeader(product, canEdit, reload) {
    const card = createCard("");
    card.classList.add("catalog-header-card");
    const header = node("div", "record-header");
    const copy = node("div");
    const badges = node("span", "badge-stack");
    badges.append(productStatusBadge(product.status));
    if (product.isFeatured) badges.append(node("span", "status-badge catalog-featured", localText("Featured", "La soo bandhigay")));
    badges.append(...productStockBadges(product.stock));
    copy.append(
        node("h2", "module-card-title", catalogProductName(product)),
        node("p", "muted record-header-meta", [categoryName(product), product.sku].filter(Boolean).join(" · ")),
        badges
    );
    header.append(productThumb(product, "lg"), copy);
    card.append(header, demoPriceNotice());
    if (product.untrackedUnits > 0) {
        card.append(node("p", "muted catalog-untracked", localText(
            `${product.untrackedUnits} older units were registered before stock tracking; they are not counted as stock.`,
            `${product.untrackedUnits} qalab hore ayaa la diiwaangeliyey ka hor intaan kaydka la raadraacin; kayd ahaan looma tiriyo.`
        )));
    }
    const actions = node("div", "module-actions");
    actions.append(link(route("catalog"), localText("Back to catalog", "Ku noqo liiska alaabta"), "button button-secondary"));
    if (product.permissions?.receiveStock && product.status !== "archived") {
        actions.append(link(`${route("inventory")}&product=${encodeURIComponent(product.id)}#receiveUnitForm`, localText("Receive stock", "Geli kayd"), "button button-secondary"));
    }
    const message = node("div", "form-feedback");
    const act = (label, path, confirmation = null, style = "button button-secondary") => {
        const control = button(label, style);
        control.dataset.action = path;
        control.addEventListener("click", async () => {
            message.replaceChildren();
            if (confirmation && !(await confirmDialog(confirmation))) return;
            setBusy(control, true);
            try {
                await apiRequest(`/catalog-admin/products/${product.id}/${path}`, { method: "POST" });
                showToast(localText("Product updated.", "Alaabta waa la cusboonaysiiyey."));
                reload();
            } catch (error) {
                appendError(message, error);
                const missing = (error.details ?? []).map((detail) => detail.field).filter(Boolean);
                if (error.code === "PRODUCT_INCOMPLETE" && missing.length) {
                    appendInlineError(message, localText(`Still needed: ${missing.map(missingLabel).join(", ")}.`, `Weli loo baahan yahay: ${missing.map(missingLabel).join(", ")}.`));
                }
            } finally {
                setBusy(control, false);
            }
        });
        actions.append(control);
    };
    if (canEdit) {
        if (product.status === "draft") act(localText("Publish", "Daabac"), "publish", null, "button button-primary");
        if (product.status === "published") act(localText("Unpublish", "Ka saar daabacaadda"), "unpublish");
        if (product.status !== "archived") {
            act(localText("Archive", "Meel dhig"), "archive", {
                title: localText("Archive this product?", "Ma meel dhigaysaa alaabtan?"),
                message: localText("It is unpublished and hidden from the catalog list. Units, warranties and history are kept, and it can be restored.", "Daabacaadda waa laga saarayaa, liiska alaabtana waa laga qarinayaa. Qalabka, dammaanadaha iyo taariikhda waa la hayaa, dibna waa la soo celin karaa."),
                confirmLabel: localText("Archive", "Meel dhig"),
                danger: true
            });
        } else {
            act(localText("Restore as draft", "Ku soo celi qabyo ahaan"), "restore");
        }
    }
    card.append(actions, message);
    return card;
}

function missingLabel(field) {
    const labels = {
        brandId: [localText("brand", "summad")], categoryId: [localText("category", "qayb")], name: [localText("name", "magac")],
        descriptionEn: [localText("English description", "sharaxaadda Ingiriisiga")], variants: [localText("an active variant with a price", "nooc firfircoon oo qiime leh")],
        slug: [localText("web address", "ciwaanka shabakadda")]
    };
    return labels[field]?.[0] ?? field;
}

function productDetailsView(product) {
    const card = createCard(localText("Product details", "Faahfaahinta alaabta"));
    const specs = product.specifications ?? {};
    card.append(detailGrid([
        [localText("Brand", "Summad"), product.brand],
        [localText("Model", "Nooc"), product.model],
        [localText("Category", "Qayb"), categoryName(product)],
        ["SKU", copyableIdentifier(product.sku, "SKU")],
        [localText("Release year", "Sannadka soo bixidda"), product.releaseYear],
        [localText("Standard warranty", "Dammaanadda caadiga ah"), product.warrantyDays ? localText(`${product.warrantyDays} days`, `${product.warrantyDays} maalmood`) : null],
        [localText("Description", "Sharaxaad"), localText(product.descriptionEn, product.descriptionSo || product.descriptionEn)],
        [localText("Warranty coverage", "Daboolka dammaanadda"), localText(product.warrantySummaryEn, product.warrantySummarySo || product.warrantySummaryEn)],
        ...specificationKeys.filter((key) => specs[key]).map((key) => [specificationLabel(key), specs[key]]),
        [localText("Last updated", "La cusboonaysiiyey"), formatDate(product.updatedAt)]
    ]));
    return card;
}

function productDetailsForm(product, brands, categories, reload) {
    const card = createCard(localText("Product details", "Faahfaahinta alaabta"), localText(
        "Enter only verified information. Specifications stay empty until confirmed from the manufacturer.",
        "Geli xog la hubiyey oo keliya. Tilmaamaha waa banaan yihiin ilaa laga xaqiijiyo soo saaraha."
    ));
    const form = node("form", "catalog-details-form");
    form.id = "catalogDetailsForm";
    form.noValidate = true;
    const scope = "catalogDetails";
    const archived = product.status === "archived";
    const fields = {
        brandId: scopedField(scope, { label: localText("Brand", "Summad"), name: "brandId", required: true, options: brands.map((b) => ({ value: b.id, label: b.name })) }),
        categoryId: scopedField(scope, { label: localText("Category", "Qayb"), name: "categoryId", required: true, options: categories.map((c) => ({ value: c.id, label: localText(c.nameEn, c.nameSo) })) }),
        model: scopedField(scope, { label: localText("Model", "Nooc"), name: "model", required: true, maxLength: 120, value: product.model ?? "" }),
        name: scopedField(scope, { label: localText("Display name", "Magaca la muujinayo"), name: "name", maxLength: 160, value: product.customName ?? "", help: localText("Leave empty to use brand and model.", "Banaan u dhaaf si loo isticmaalo summadda iyo nooca.") }),
        sku: scopedField(scope, { label: "SKU", name: "sku", required: true, maxLength: 64, value: product.sku ?? "" }),
        slug: scopedField(scope, { label: localText("Web address", "Ciwaanka shabakadda"), name: "slug", maxLength: 160, value: product.slug ?? "", help: localText("Lower-case letters, numbers and dashes.", "Xarfo yaryar, lambarro iyo jiitooyin.") }),
        releaseYear: scopedField(scope, { label: localText("Release year", "Sannadka soo bixidda"), name: "releaseYear", type: "number", min: 2000, max: 2100, value: product.releaseYear ?? "" }),
        warrantyDays: scopedField(scope, { label: localText("Standard warranty (days)", "Dammaanadda caadiga ah (maalmo)"), name: "warrantyDays", type: "number", min: 1, max: 3650, value: product.warrantyDays ?? "" }),
        descriptionEn: scopedField(scope, { label: localText("Description (English)", "Sharaxaad (Ingiriisi)"), name: "descriptionEn", rows: 4, maxLength: 5000, value: product.descriptionEn ?? "" }),
        descriptionSo: scopedField(scope, { label: localText("Description (Somali)", "Sharaxaad (Soomaali)"), name: "descriptionSo", rows: 4, maxLength: 5000, value: product.descriptionSo ?? "" }),
        warrantySummaryEn: scopedField(scope, { label: localText("Warranty coverage (English)", "Daboolka dammaanadda (Ingiriisi)"), name: "warrantySummaryEn", rows: 2, maxLength: 500, value: product.warrantySummaryEn ?? "" }),
        warrantySummarySo: scopedField(scope, { label: localText("Warranty coverage (Somali)", "Daboolka dammaanadda (Soomaali)"), name: "warrantySummarySo", rows: 2, maxLength: 500, value: product.warrantySummarySo ?? "" })
    };
    fields.brandId.control.value = String(product.brandId ?? "");
    fields.categoryId.control.value = String(product.categoryId ?? "");
    const featured = checkboxField(scope, "isFeatured", localText("Featured in the store", "Lagu soo bandhigo dukaanka"), product.isFeatured);
    const specs = product.specifications ?? {};
    const specFields = specificationKeys.map((key) => scopedField(scope, { label: specificationLabel(key), name: `specifications.${key}`, maxLength: 200, value: specs[key] ?? "" }));
    const specGroup = node("fieldset", "catalog-spec-group");
    specGroup.append(node("legend", "", localText("Specifications", "Tilmaamaha")), grid(...specFields));
    const message = node("div", "form-feedback");
    const submit = button(localText("Save details", "Kaydi faahfaahinta"), "button button-primary", "submit");
    form.append(
        grid(fields.brandId, fields.categoryId, fields.model, fields.name, fields.sku, fields.slug, fields.releaseYear, fields.warrantyDays),
        featured.wrapper,
        grid(fields.descriptionEn, fields.descriptionSo, fields.warrantySummaryEn, fields.warrantySummarySo),
        specGroup, message, submit
    );
    if (archived) {
        for (const control of form.elements) control.disabled = true;
        message.append(node("p", "muted", localText("Restore the product to edit it.", "Soo celi alaabta si aad wax uga beddesho.")));
    }
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        message.replaceChildren();
        const specifications = {};
        for (const key of specificationKeys) {
            const value = textOrNull(form.querySelector(`[name="specifications.${key}"]`).value);
            if (value !== null) specifications[key] = value;
        }
        const body = {
            brandId: intOrNull(fields.brandId.control.value), categoryId: intOrNull(fields.categoryId.control.value),
            model: fields.model.control.value.trim(), sku: fields.sku.control.value.trim(),
            releaseYear: intOrNull(fields.releaseYear.control.value), warrantyDays: intOrNull(fields.warrantyDays.control.value),
            descriptionEn: textOrNull(fields.descriptionEn.control.value), descriptionSo: textOrNull(fields.descriptionSo.control.value),
            warrantySummaryEn: textOrNull(fields.warrantySummaryEn.control.value), warrantySummarySo: textOrNull(fields.warrantySummarySo.control.value),
            isFeatured: featured.control.checked, specifications
        };
        const name = textOrNull(fields.name.control.value);
        if (name !== null || product.customName === null) body.name = name;
        const slug = textOrNull(fields.slug.control.value);
        if (slug !== null && slug !== product.slug) body.slug = slug;
        setBusy(submit, true, localText("Saving…", "Waa la kaydinayaa…"));
        try {
            await apiRequest(`/catalog-admin/products/${product.id}`, { method: "PATCH", body });
            showToast(localText("Product details saved.", "Faahfaahinta alaabta waa la kaydiyey."));
            reload();
        } catch (error) {
            appendError(message, error);
        } finally {
            setBusy(submit, false);
        }
    });
    card.append(form);
    return card;
}

/* ----------------------------------------------------------- variants */

function variantsCard(product, canEdit, reload) {
    const card = createCard(localText("Variants and prices", "Noocyada iyo qiimayaasha"), localText(
        "Each variant is a configuration and condition with its own SKU, price and stock.",
        "Nooc kastaa waa habayn iyo xaalad leh SKU, qiime iyo kayd u gaar ah."
    ));
    card.id = "catalogVariants";
    const editorRegion = node("div", "variant-editor-region");
    const rows = product.variants.map((variant) => {
        const actions = node("span", "row-actions");
        if (canEdit && product.status !== "archived") {
            const edit = button(localText("Edit", "Wax ka beddel"), "button button-ghost button-small");
            edit.setAttribute("aria-label", localText(`Edit variant ${variant.sku}`, `Wax ka beddel nooca ${variant.sku}`));
            edit.addEventListener("click", () => {
                editorRegion.replaceChildren(variantForm(product, variant, reload, () => editorRegion.replaceChildren()));
                editorRegion.querySelector("input, select")?.focus();
            });
            actions.append(edit);
        }
        const state = variant.isActive ? stockBandBadge(variant.stock.band, variant.stock.available) : node("span", "status-badge status-expired", localText("Inactive", "Aan firfircoonayn"));
        return [
            node("span", "variant-label", [node("strong", "", variant.label), node("small", "muted", variant.sku)]),
            priceSummary(variant),
            state,
            localText(`${variant.stock.byStatus.sold ?? 0} sold · ${(variant.stock.byStatus.damaged ?? 0) + (variant.stock.byStatus.under_repair ?? 0)} in repair or damaged`,
                `${variant.stock.byStatus.sold ?? 0} la iibiyey · ${(variant.stock.byStatus.damaged ?? 0) + (variant.stock.byStatus.under_repair ?? 0)} dayactir ama waxyeello`),
            actions
        ];
    });
    card.append(table([
        localText("Variant", "Nooc"), localText("Price", "Qiime"), localText("Stock", "Kayd"), localText("Other units", "Qalab kale"), ""
    ], rows, localText("No variants yet. A product needs an active variant with a price before it can be published.", "Weli nooc ma jiro. Alaabtu waxay u baahan tahay nooc firfircoon oo qiime leh ka hor daabacaadda.")));
    if (canEdit && product.status !== "archived") {
        const add = button(localText("Add a variant", "Ku dar nooc"), "button button-secondary");
        add.id = "addVariantButton";
        add.addEventListener("click", () => {
            editorRegion.replaceChildren(variantForm(product, null, reload, () => editorRegion.replaceChildren()));
            editorRegion.querySelector("input, select")?.focus();
        });
        const actions = node("div", "module-actions");
        actions.append(add);
        card.append(actions);
    }
    card.append(editorRegion);
    return card;
}

function variantForm(product, variant, reload, close) {
    const scope = "variantForm";
    const form = node("form", "variant-form surface-inset");
    form.id = "variantForm";
    form.noValidate = true;
    form.append(node("h3", "module-subtitle", variant
        ? localText(`Edit ${variant.label}`, `Wax ka beddel ${variant.label}`)
        : localText("New variant", "Nooc cusub")));
    const f = {
        sku: scopedField(scope, { label: "SKU", name: "sku", required: true, maxLength: 64, value: variant?.sku ?? `${product.sku}-` }),
        condition: scopedField(scope, { label: localText("Condition", "Xaalad"), name: "condition", required: true, options: catalogConditions.map((c) => ({ value: c, label: conditionLabel(c) })) }),
        ramGb: scopedField(scope, { label: localText("RAM (GB)", "RAM (GB)"), name: "ramGb", type: "number", min: 1, max: 1024, value: variant?.ramGb ?? "" }),
        storageGb: scopedField(scope, { label: localText("Storage (GB)", "Kaydin (GB)"), name: "storageGb", type: "number", min: 1, max: 65536, value: variant?.storageGb ?? "" }),
        processor: scopedField(scope, { label: localText("Processor option (laptops)", "Habrogeeyaha (laabtoob)"), name: "processor", maxLength: 120, value: variant?.processor ?? "" }),
        listPrice: scopedField(scope, { label: localText("Original price (USD)", "Qiimaha asalka ah (USD)"), name: "listPrice", required: true, inputMode: "decimal", value: variant?.listPrice ?? "", placeholder: "499.00" }),
        salePrice: scopedField(scope, { label: localText("Sale price (USD, optional)", "Qiimaha dhimista (USD, ikhtiyaari)"), name: "salePrice", inputMode: "decimal", value: variant?.salePrice ?? "", help: localText("Lower than the original price, or empty.", "Ka hooseeya qiimaha asalka ah, ama banaan.") }),
        warrantyDays: scopedField(scope, { label: localText("Warranty days (if different)", "Maalmaha dammaanadda (haddii ay kala duwan yihiin)"), name: "warrantyDays", type: "number", min: 1, max: 3650, value: variant?.warrantyDays ?? "" }),
        lowStockThreshold: scopedField(scope, { label: localText("Low-stock level", "Xadka kaydka hoose"), name: "lowStockThreshold", type: "number", min: 0, max: 1000, value: variant?.lowStockThreshold ?? 2 })
    };
    f.condition.control.value = variant?.condition ?? "new";
    const active = checkboxField(scope, "isActive", localText("Active (offered for sale)", "Firfircoon (iib ahaan loo soo bandhigay)"), variant ? variant.isActive : true);
    const preview = node("p", "muted variant-discount-preview");
    preview.setAttribute("aria-live", "polite");
    const updatePreview = () => {
        const discount = previewDiscount(f.listPrice.control.value, f.salePrice.control.value);
        preview.textContent = discount
            ? localText(`Discount: ${formatMoney((discount.amountCents / 100).toFixed(2))} (${discount.percent}%)`, `Dhimis: ${formatMoney((discount.amountCents / 100).toFixed(2))} (${discount.percent}%)`)
            : "";
    };
    f.listPrice.control.addEventListener("input", updatePreview);
    f.salePrice.control.addEventListener("input", updatePreview);
    updatePreview();
    const message = node("div", "form-feedback");
    const submit = button(variant ? localText("Save variant", "Kaydi nooca") : localText("Add variant", "Ku dar nooca"), "button button-primary", "submit");
    const cancel = button(localText("Cancel", "Ka noqo"));
    cancel.addEventListener("click", close);
    const actions = node("div", "module-actions");
    actions.append(submit, cancel);
    form.append(grid(f.sku, f.condition, f.ramGb, f.storageGb, f.processor, f.listPrice, f.salePrice, f.warrantyDays, f.lowStockThreshold), preview);
    if (variant) form.append(active.wrapper);
    form.append(message, actions);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        message.replaceChildren();
        const body = {
            sku: f.sku.control.value.trim(), condition: f.condition.control.value,
            ramGb: intOrNull(f.ramGb.control.value), storageGb: intOrNull(f.storageGb.control.value), processor: textOrNull(f.processor.control.value),
            listPrice: f.listPrice.control.value.trim(), salePrice: textOrNull(f.salePrice.control.value),
            warrantyDays: intOrNull(f.warrantyDays.control.value), lowStockThreshold: intOrNull(f.lowStockThreshold.control.value) ?? 2
        };
        if (variant) body.isActive = active.control.checked;
        setBusy(submit, true, localText("Saving…", "Waa la kaydinayaa…"));
        try {
            await apiRequest(variant ? `/catalog-admin/variants/${variant.id}` : `/catalog-admin/products/${product.id}/variants`, { method: variant ? "PATCH" : "POST", body });
            showToast(variant ? localText("Variant saved.", "Nooca waa la kaydiyey.") : localText("Variant added.", "Nooca waa la daray."));
            reload();
        } catch (error) {
            appendError(message, error);
        } finally {
            setBusy(submit, false);
        }
    });
    return form;
}

/* ------------------------------------------------------------ gallery */

function galleryCard(product, canEdit, reload) {
    const card = createCard(localText("Photos", "Sawirrada"), localText(
        "Up to 12 photos. Use only photos the store has taken or is licensed to use. Each photo needs a short description for screen readers.",
        "Ilaa 12 sawir. Isticmaal sawirro dukaanku qaaday ama ruqsad loo haysto oo keliya. Sawir kastaa wuxuu u baahan yahay sharaxaad gaaban oo loogu talagalay akhristayaasha shaashadda."
    ));
    card.id = "catalogGallery";
    const editable = canEdit && product.status !== "archived";
    const message = node("div", "form-feedback");
    const list = node("ol", "gallery-grid");
    list.setAttribute("aria-label", localText("Product photos in display order", "Sawirrada alaabta sida loo kala horreysiiyey"));
    const ids = product.images.map((image) => image.id);
    const run = async (operation, success) => {
        message.replaceChildren();
        try {
            await operation();
            showToast(success);
            reload();
        } catch (error) {
            appendError(message, error);
        }
    };
    product.images.forEach((image, index) => {
        const item = node("li", `gallery-item${image.isPrimary ? " is-primary" : ""}`);
        const picture = node("img", "gallery-image");
        picture.src = image.thumbUrl;
        picture.alt = imageAlt(image);
        picture.loading = "lazy";
        picture.width = 160;
        picture.height = 160;
        const caption = node("div", "gallery-caption");
        caption.append(node("span", "gallery-alt", imageAlt(image)));
        if (image.isPrimary) caption.append(node("span", "status-badge status-active", localText("Main photo", "Sawirka koowaad")));
        item.append(picture, caption);
        if (editable) {
            const tools = node("div", "gallery-tools");
            const make = (label, aria, handler) => {
                const control = button(label, "button button-ghost button-small");
                control.setAttribute("aria-label", aria);
                control.addEventListener("click", handler);
                tools.append(control);
                return control;
            };
            const name = imageAlt(image);
            if (!image.isPrimary) {
                make(localText("Make main", "Ka dhig sawirka koowaad"), localText(`Make "${name}" the main photo`, `Ka dhig "${name}" sawirka ugu muhiimsan`),
                    () => void run(() => apiRequest(`/catalog-admin/images/${image.id}`, { method: "PATCH", body: { isPrimary: true } }), localText("Main photo changed.", "Sawirka koowaad waa la beddelay.")));
            }
            const move = (offset) => {
                const order = [...ids];
                [order[index], order[index + offset]] = [order[index + offset], order[index]];
                void run(() => apiRequest(`/catalog-admin/products/${product.id}/images/order`, { method: "PUT", body: { imageIds: order } }), localText("Photo order saved.", "Kala horreynta sawirrada waa la kaydiyey."));
            };
            const up = make("↑", localText(`Move "${name}" earlier`, `Hore u dhaqaaji "${name}"`), () => move(-1));
            up.disabled = index === 0;
            const down = make("↓", localText(`Move "${name}" later`, `Gadaal u dhaqaaji "${name}"`), () => move(1));
            down.disabled = index === ids.length - 1;
            make(localText("Edit", "Wax ka beddel"), localText(`Edit "${name}"`, `Wax ka beddel "${name}"`), () => {
                editor.replaceChildren(imageEditForm(image, reload, () => editor.replaceChildren()));
                editor.querySelector("input")?.focus();
            });
            make(localText("Remove", "Ka saar"), localText(`Remove "${name}"`, `Ka saar "${name}"`), async () => {
                const confirmed = await confirmDialog({
                    title: localText("Remove this photo?", "Ma ka saaraysaa sawirkan?"),
                    message: localText("The photo files are deleted. If it is the main photo, the next photo becomes the main one.", "Faylasha sawirka waa la tirtirayaa. Haddii uu yahay sawirka koowaad, sawirka xiga ayaa noqonaya kan koowaad."),
                    confirmLabel: localText("Remove", "Ka saar"), danger: true
                });
                if (confirmed) void run(() => apiRequest(`/catalog-admin/images/${image.id}`, { method: "DELETE" }), localText("Photo removed.", "Sawirka waa la saaray."));
            });
            item.append(tools);
        }
        list.append(item);
    });
    const editor = node("div", "image-editor-region");
    if (product.images.length) card.append(list);
    else card.append(node("p", "muted gallery-empty", localText("No photos yet. The category illustration is shown instead.", "Weli sawir ma jiro. Sawirka guud ee qaybta ayaa la muujinayaa.")));
    card.append(message, editor);
    if (editable) card.append(imageUploadForm(product, reload));
    return card;
}

function imageUploadForm(product, reload) {
    const form = node("form", "image-upload-form surface-inset");
    form.id = "imageUploadForm";
    form.noValidate = true;
    const scope = "imageUpload";
    const file = scopedField(scope, { label: localText("Photo (JPEG, PNG or WebP, up to 5 MB)", "Sawir (JPEG, PNG ama WebP, ilaa 5 MB)"), name: "image", type: "file", required: true });
    file.control.accept = imageTypes.join(",");
    const altEn = scopedField(scope, { label: localText("Description (English)", "Sharaxaad (Ingiriisi)"), name: "altEn", required: true, maxLength: 200, placeholder: localText("e.g. Front and back of the phone in blue", "tusaale: Hore iyo gadaal taleefanka buluugga ah") });
    const altSo = scopedField(scope, { label: localText("Description (Somali)", "Sharaxaad (Soomaali)"), name: "altSo", maxLength: 200 });
    const sourceNote = scopedField(scope, { label: localText("Photo credit (shown in the shop)", "Xuquuqda sawirka (waxaa lagu muujiyaa dukaanka)"), name: "sourceNote", maxLength: 255, placeholder: localText("e.g. Taken in store, 2026", "tusaale: Dukaanka lagu qaaday, 2026") });
    const primary = checkboxField(scope, "makePrimary", localText("Use as the main photo", "Ka dhig sawirka koowaad"), product.images.length === 0);
    const message = node("div", "form-feedback");
    const submit = button(localText("Upload photo", "Soo geli sawirka"), "button button-primary", "submit");
    form.append(node("h3", "module-subtitle", localText("Add a photo", "Ku dar sawir")), grid(file, altEn, altSo, sourceNote), primary.wrapper, message, submit);
    if (product.images.length >= 12) {
        for (const control of form.elements) control.disabled = true;
        message.append(node("p", "muted", localText("This product already has 12 photos. Remove one to add another.", "Alaabtan waxay hore u leedahay 12 sawir. Ka saar mid si aad mid kale ugu darto.")));
    }
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        message.replaceChildren();
        markInvalidFields(form, null);
        const chosen = file.control.files?.[0] ?? null;
        const problem = imageFileProblem(chosen);
        if (problem) {
            file.error.textContent = problem;
            file.control.setAttribute("aria-invalid", "true");
            file.control.focus();
            return;
        }
        file.error.textContent = "";
        file.control.removeAttribute("aria-invalid");
        const data = new FormData();
        data.append("image", chosen);
        data.append("altEn", altEn.control.value.trim());
        if (altSo.control.value.trim()) data.append("altSo", altSo.control.value.trim());
        if (sourceNote.control.value.trim()) data.append("sourceNote", sourceNote.control.value.trim());
        data.append("makePrimary", primary.control.checked ? "1" : "0");
        setBusy(submit, true, localText("Uploading…", "Waa la soo gelinayaa…"));
        try {
            await apiRequest(`/catalog-admin/products/${product.id}/images`, { method: "POST", body: data });
            showToast(localText("Photo added.", "Sawirka waa la daray."));
            reload();
        } catch (error) {
            appendError(message, error);
        } finally {
            setBusy(submit, false);
        }
    });
    return form;
}

function imageEditForm(image, reload, close) {
    const form = node("form", "image-edit-form surface-inset");
    form.id = "imageEditForm";
    form.noValidate = true;
    const scope = "imageEdit";
    const altEn = scopedField(scope, { label: localText("Description (English)", "Sharaxaad (Ingiriisi)"), name: "altEn", required: true, maxLength: 200, value: image.altEn ?? "" });
    const altSo = scopedField(scope, { label: localText("Description (Somali)", "Sharaxaad (Soomaali)"), name: "altSo", maxLength: 200, value: image.altSo ?? "" });
    const sourceNote = scopedField(scope, { label: localText("Photo credit (shown in the shop)", "Xuquuqda sawirka (waxaa lagu muujiyaa dukaanka)"), name: "sourceNote", maxLength: 255, value: image.sourceNote ?? "" });
    const replace = scopedField(scope, { label: localText("Replace the photo file (optional)", "Beddel faylka sawirka (ikhtiyaari)"), name: "image", type: "file" });
    replace.control.accept = imageTypes.join(",");
    const message = node("div", "form-feedback");
    const submit = button(localText("Save photo", "Kaydi sawirka"), "button button-primary", "submit");
    const cancel = button(localText("Cancel", "Ka noqo"));
    cancel.addEventListener("click", close);
    const actions = node("div", "module-actions");
    actions.append(submit, cancel);
    form.append(node("h3", "module-subtitle", localText("Edit photo", "Wax ka beddel sawirka")), grid(altEn, altSo, sourceNote, replace), message, actions);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        message.replaceChildren();
        const chosen = replace.control.files?.[0] ?? null;
        if (chosen) {
            const problem = imageFileProblem(chosen);
            if (problem) {
                replace.error.textContent = problem;
                replace.control.focus();
                return;
            }
        }
        setBusy(submit, true, localText("Saving…", "Waa la kaydinayaa…"));
        try {
            await apiRequest(`/catalog-admin/images/${image.id}`, { method: "PATCH", body: {
                altEn: altEn.control.value.trim(), altSo: textOrNull(altSo.control.value), sourceNote: textOrNull(sourceNote.control.value)
            } });
            if (chosen) {
                const data = new FormData();
                data.append("image", chosen);
                await apiRequest(`/catalog-admin/images/${image.id}/file`, { method: "POST", body: data });
            }
            showToast(localText("Photo saved.", "Sawirka waa la kaydiyey."));
            reload();
        } catch (error) {
            appendError(message, error);
        } finally {
            setBusy(submit, false);
        }
    });
    return form;
}

