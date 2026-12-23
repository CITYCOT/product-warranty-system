import { apiRequest, errorMessage } from "./api.js";
import { daysUntil, formatDate, formatImei, formatLongCode, formatNumber, parseReference, productName, referenceNumber } from "./format.js";
import { t } from "./i18n.js";
import {
    appendError,
    button,
    createCard,
    createField,
    createPage,
    detailGrid,
    fetchData,
    formGrid,
    identifier,
    link,
    localText,
    node,
    pagination,
    preserveFilterState,
    queryString,
    route,
    setBusy,
    statusBadge,
    table
} from "./module-ui.js";
import { productImage } from "./product-media.js";
import { createQrScanner, extractVerificationToken, scannerSupport } from "./qr-scanner.js";
import { productCell } from "./records.js";
import { confirmDialog, showToast } from "./ui.js";

const pageSize = 25;
const serviceRoles = ["staff", "manager"];

function warrantyHomeRoute(user) {
    return route(user?.role === "customer" ? "my-warranties" : "warranty-lookup");
}

function expiryCell(warranty) {
    const cell = node("span", "expiry-cell");
    cell.append(node("span", "", formatDate(warranty.expiresOn)));
    const days = daysUntil(warranty.expiresOn);
    if (warranty.status === "active" && days !== null && days <= 30) {
        cell.append(node("small", "expiry-soon", localText(
            days <= 0 ? "Ends today" : `${formatNumber(days)} days left`,
            days <= 0 ? "Maanta ayuu dhacayaa" : `${formatNumber(days)} maalmood ayaa haray`
        )));
    }
    return cell;
}

function warrantyTable(rows, emptyMessage, module) {
    const mine = module === "my-warranties";
    const destination = mine ? "my-warranties" : "warranty-lookup";
    const headers = [localText("Warranty", "Dammaanad")];
    if (!mine) headers.push(localText("Customer", "Macmiil"));
    headers.push(localText("Product", "Alaab"), localText("Serial / IMEI", "Taxane / IMEI"), localText("Expires", "Wuxuu dhacayaa"), localText("Status", "Xaalad"));
    return table(
        headers,
        rows.map((warranty) => {
            const values = [link(route(destination, warranty.id), referenceNumber("warranty", warranty.id))];
            if (!mine) values.push(warranty.customerName);
            values.push(productCell(warranty), identifier(warranty), expiryCell(warranty), statusBadge(warranty.status));
            return values;
        }),
        emptyMessage
    );
}

async function renderWarrantyList(content, module, user) {
    const mine = module === "my-warranties";
    const panel = createCard(
        mine ? localText("Your registered products", "Alaabtaada diiwaangashan") : localText("Warranty records", "Diiwaannada dammaanadda"),
        mine
            ? localText("Every product registered under your name, with its warranty status.", "Alaab kasta oo magacaaga lagu diiwaangeliyey iyo xaaladda dammaanaddeeda.")
            : localText("Search by IMEI, serial number, customer or product.", "Ku raadi IMEI, lambarka taxanaha, macmiil ama alaab.")
    );
    content.append(panel);
    const options = [
        { value: "imei", label: "IMEI" },
        { value: "serialNumber", label: localText("Serial number", "Lambarka taxanaha") },
        { value: "product", label: localText("Product", "Alaab") }
    ];
    if (!mine) options.splice(2, 0, { value: "customer", label: localText("Customer name, phone or email", "Magaca, telefoonka ama iimaylka macmiilka") });
    const searchForm = preserveFilterState(node("form", "module-toolbar warranty-search-form"));
    searchForm.setAttribute("role", "search");
    const criterion = createField({ label: localText("Search by", "Ku raadi"), name: "criterion", options });
    criterion.control.value = "imei";
    const value = createField({
        label: localText("Search for", "Waxa la raadinayo"),
        name: "searchValue",
        type: "search",
        placeholder: localText("Enter what you are looking for", "Geli waxa aad raadinayso")
    });
    const search = button(localText("Search", "Raadi"), "button button-secondary", "submit");
    searchForm.append(criterion.wrapper, value.wrapper, search);
    if (serviceRoles.includes(user?.role) && !mine) {
        const actionRow = node("div", "module-actions module-actions-top");
        actionRow.append(link(route("warranty-registration"), localText("Register a warranty", "Diiwaangeli dammaanad"), "button button-primary"));
        panel.append(actionRow);
    }
    const results = node("div", "table-region");
    panel.append(searchForm, results);
    let activeFilter = {};
    let requestedPage = 1;
    const load = async (page = 1) => {
        requestedPage = page;
        results.replaceChildren(node("p", "muted", localText("Loading warranties…", "Dammaanadaha waa la soo rarayaa…")));
        try {
            const response = await apiRequest(`/warranties?${queryString({ ...activeFilter, page, limit: pageSize })}`);
            const searching = Object.keys(activeFilter).length > 0;
            results.replaceChildren(
                warrantyTable(response.data, searching
                    ? localText("No warranties match this search.", "Dammaanad u dhiganta raadintan lama helin.")
                    : mine
                        ? localText("You have no registered products yet.", "Weli alaab laguuma diiwaangelin.")
                        : localText("No warranties have been registered yet.", "Weli dammaanad lama diiwaangelin."), module),
                pagination(response.meta, (nextPage) => void load(nextPage))
            );
        } catch (error) {
            results.replaceChildren();
            appendError(results, error);
            const retry = button(localText("Try again", "Mar kale isku day"));
            retry.addEventListener("click", () => void load(requestedPage));
            results.append(retry);
        }
    };
    criterion.control.addEventListener("change", () => {
        const isImei = criterion.control.value === "imei";
        value.control.inputMode = isImei ? "numeric" : "text";
    });
    value.control.inputMode = "numeric";
    searchForm.addEventListener("submit", (event) => {
        event.preventDefault();
        const filterName = criterion.control.value;
        let filterValue = value.control.value.trim();
        if (!filterValue) {
            activeFilter = {};
            void load(1);
            return;
        }
        if (filterName === "imei") {
            filterValue = filterValue.replace(/\s+/g, "");
            if (!/^\d{15}$/.test(filterValue)) {
                value.control.setCustomValidity(localText("An IMEI must contain exactly 15 digits.", "IMEI-gu waa inuu ka koobnaadaa 15 lambar oo keliya."));
                value.control.reportValidity();
                value.control.setCustomValidity("");
                return;
            }
        }
        activeFilter = { [filterName]: filterValue };
        void load(1);
    });
    await load(1);
}

function coverageSummary(warranty) {
    const days = daysUntil(warranty.expiresOn);
    if (warranty.status === "active" && days !== null) {
        return localText(
            days <= 0 ? "Coverage ends today" : `${formatNumber(days)} days of coverage remaining`,
            days <= 0 ? "Daboolistu maanta ayay dhammaanaysaa" : `${formatNumber(days)} maalmood oo daboolis ah ayaa haray`
        );
    }
    if (warranty.status === "expired") return localText(`Coverage ended on ${formatDate(warranty.expiresOn)}`, `Daboolistu waxay dhammaatay ${formatDate(warranty.expiresOn)}`);
    if (warranty.status === "revoked") return localText("This warranty has been revoked and no longer provides coverage.", "Dammaanaddan waa la buriyey mana bixiso daboolis.");
    return "";
}

function warrantyCard(content, warranty, user) {
    const certificate = createCard("");
    certificate.classList.add("warranty-certificate");
    const brand = node("div", "certificate-brand");
    const logo = node("img");
    logo.src = "assets/images/brand-mark.svg";
    logo.alt = "";
    logo.width = 36;
    logo.height = 36;
    brand.append(logo, node("strong", "", "Dammaanad"), node("span", "certificate-label", localText("Digital warranty card", "Kaarka dammaanadda dijitaalka ah")));

    const hero = node("div", "certificate-hero");
    const heroCopy = node("div", "certificate-hero-copy");
    heroCopy.append(
        node("p", "certificate-number", referenceNumber("warranty", warranty.id)),
        node("h3", "certificate-product", productName(warranty)),
        node("p", "muted certificate-category", [warranty.category, warranty.sku].filter(Boolean).join(" · "))
    );
    const statusWrap = node("div", "certificate-status");
    statusWrap.append(statusBadge(warranty.status), node("span", "muted", coverageSummary(warranty)));
    heroCopy.append(statusWrap);
    hero.append(productImage(warranty, "lg"), heroCopy);

    const entries = [];
    if (user.role !== "customer") entries.push([localText("Customer", "Macmiil"), warranty.customerName]);
    entries.push(
        [localText("Serial number", "Lambarka taxanaha"), warranty.serialNumber ? node("span", "identifier", warranty.serialNumber) : null],
        ["IMEI", warranty.imei ? node("span", "identifier", formatImei(warranty.imei)) : null],
        [localText("Purchase date", "Taariikhda iibsiga"), formatDate(warranty.purchaseDate)],
        [localText("Coverage starts", "Daboolistu waxay bilaabataa"), formatDate(warranty.coverageStart)],
        [localText("Coverage period", "Muddada daboolista"), localText(`${formatNumber(warranty.coverageDurationDays)} days`, `${formatNumber(warranty.coverageDurationDays)} maalmood`)],
        [localText("Expires", "Wuxuu dhacayaa"), formatDate(warranty.expiresOn)],
        [localText("Receipt reference", "Tixraaca rasiidka"), warranty.receiptReference]
    );
    certificate.append(brand, hero, detailGrid(entries));

    const actionRow = node("div", "module-actions no-print");
    const print = button(localText("Print certificate", "Daabac shahaadada"), "button button-primary");
    print.addEventListener("click", () => window.print());
    actionRow.append(print);
    // Claims are submitted by the owning customer or by staff (Phase 2 policy).
    if (warranty.status === "active" && ["customer", "staff"].includes(user.role)) {
        const claimModule = user.role === "customer" ? "submit-claim" : "claims";
        actionRow.append(link(`${route(claimModule)}&warranty=${encodeURIComponent(warranty.id)}`, localText("Submit a claim", "Gudbi codsi"), "button button-secondary"));
    }
    actionRow.append(link(warrantyHomeRoute(user), localText("Back to warranties", "Ku noqo dammaanadaha"), "button button-secondary"));
    if (["manager", "administrator"].includes(user.role) && !["revoked", "transferred"].includes(warranty.status)) {
        const revoke = button(localText("Revoke warranty", "Buri dammaanadda"), "button button-danger");
        revoke.addEventListener("click", async () => {
            const confirmed = await confirmDialog({
                title: localText("Revoke this warranty?", "Ma burinaysaa dammaanaddan?"),
                message: localText(
                    `${referenceNumber("warranty", warranty.id)} will stop providing coverage and its verification code will no longer work. This cannot be undone.`,
                    `${referenceNumber("warranty", warranty.id)} mar dambe ma bixin doonto daboolis, koodhkeeda xaqiijintuna ma shaqayn doono. Tan dib looma celin karo.`
                ),
                confirmLabel: localText("Revoke warranty", "Buri dammaanadda"),
                danger: true
            });
            if (!confirmed) return;
            setBusy(revoke, true);
            try {
                await apiRequest(`/warranties/${warranty.id}/revoke`, { method: "POST", body: {} });
                showToast(localText("The warranty has been revoked.", "Dammaanadda waa la buriyey."));
                window.location.reload();
            } catch (error) {
                showToast(errorMessage(error, t), "error");
                setBusy(revoke, false);
            }
        });
        actionRow.append(revoke);
    }
    content.append(certificate, actionRow);
}

async function renderWarrantyDetails(content, id, user) {
    const loading = node("p", "muted", localText("Loading warranty…", "Dammaanadda waa la soo rarayaa…"));
    content.append(loading);
    try {
        const warranty = await fetchData(`/warranties/${encodeURIComponent(id)}`);
        loading.remove();
        warrantyCard(content, warranty, user);
    } catch (error) {
        loading.remove();
        const panel = createCard(localText("Warranty unavailable", "Dammaanadda lama heli karo"));
        appendError(panel, error);
        const actions = node("div", "module-actions");
        actions.append(link(warrantyHomeRoute(user), localText("Back to warranties", "Ku noqo dammaanadaha"), "button button-secondary"));
        panel.append(actions);
        content.append(panel);
    }
}

function customerSelector() {
    const search = createField({
        label: localText("Find customer", "Raadi macmiil"),
        name: "customerSearch",
        type: "search",
        placeholder: localText("Type a name, phone number or email", "Qor magac, lambar telefoon ama iimayl"),
        autocomplete: "off"
    });
    const select = createField({ label: localText("Customer", "Macmiil"), name: "customerId", required: true, options: [] });
    const status = node("small", "field-help");
    status.setAttribute("aria-live", "polite");
    search.wrapper.append(status);
    let requestNumber = 0;
    let debounce = null;
    const populate = (customers) => {
        const placeholder = node("option", "", localText("Choose a customer", "Dooro macmiil"));
        placeholder.value = "";
        select.control.replaceChildren(placeholder);
        for (const customer of customers) {
            const label = [customer.fullName, customer.phone, customer.email].filter(Boolean).join(" · ");
            const option = node("option", "", label);
            option.value = String(customer.id);
            select.control.append(option);
        }
        if (customers.length === 1) select.control.value = String(customers[0].id);
    };
    const load = async (term) => {
        const current = ++requestNumber;
        status.textContent = localText("Searching…", "Waa la raadinayaa…");
        try {
            const response = await apiRequest(`/customers?${queryString({ q: term, limit: 50 })}`);
            if (current !== requestNumber) return;
            populate(response.data);
            const total = Number(response.meta?.total) || 0;
            status.textContent = total > response.data.length
                ? localText(`Showing ${formatNumber(response.data.length)} of ${formatNumber(total)}. Type more of the name to narrow the list.`, `Waxaa la muujiyey ${formatNumber(response.data.length)} ka mid ah ${formatNumber(total)}. Qor magaca intiisa kale si liiska loo yareeyo.`)
                : total === 0
                    ? localText("No matching customers. Add the customer in the customer directory first.", "Macmiil u dhigma lama helin. Marka hore ku dar macmiilka hagaha macaamiisha.")
                    : "";
        } catch (error) {
            if (current !== requestNumber) return;
            status.textContent = errorMessage(error, t);
        }
    };
    search.control.addEventListener("input", () => {
        window.clearTimeout(debounce);
        debounce = window.setTimeout(() => void load(search.control.value.trim()), 300);
    });
    return { search, select, load };
}

function todayIso() {
    const now = new Date();
    const offset = now.getTimezoneOffset() * 60000;
    return new Date(now.getTime() - offset).toISOString().slice(0, 10);
}

function registrationResult(data) {
    const success = createCard(localText("Warranty registered", "Dammaanadda waa la diiwaangeliyey"));
    success.classList.add("registration-result");
    success.append(
        node("p", "inline-success", localText(
            `${referenceNumber("warranty", data.id)} is now active for the customer.`,
            `${referenceNumber("warranty", data.id)} hadda waa u shaqaynaysaa macmiilka.`
        )),
        detailGrid([
            [localText("Status", "Xaalad"), statusBadge(data.status)],
            [localText("Coverage starts", "Daboolistu waxay bilaabataa"), formatDate(data.coverageStart)],
            [localText("Expires", "Wuxuu dhacayaa"), formatDate(data.expiresOn)]
        ])
    );
    const token = data.qr?.opaqueToken ?? "";
    if (token) {
        const codeBlock = node("div", "verification-code");
        codeBlock.append(
            node("p", "verification-code-label", localText("Warranty verification code", "Koodhka xaqiijinta dammaanadda")),
            node("p", "verification-code-value", formatLongCode(token)),
            node("p", "field-help", localText(
                "Give this code to the customer or print it now. For security it is shown only once and cannot be displayed again.",
                "Sii macmiilka koodhkan ama hadda daabac. Ammaan awgeed hal mar oo keliya ayaa la muujinayaa, dib looma soo bandhigi karo."
            ))
        );
        const copy = button(localText("Copy code", "Koobi koodhka"), "button button-secondary");
        copy.addEventListener("click", async () => {
            try {
                await navigator.clipboard.writeText(token);
                showToast(localText("Verification code copied.", "Koodhka xaqiijinta waa la koobiyey."));
            } catch {
                showToast(localText("Copying is not available. Select the code and copy it manually.", "Koobigu ma shaqaynayo. Dooro koodhka oo gacanta ku koobi."), "error");
            }
        });
        codeBlock.append(copy);
        success.append(codeBlock);
    }
    const actions = node("div", "module-actions");
    actions.append(link(route("warranty-lookup", data.id), localText("Open warranty card", "Fur kaarka dammaanadda"), "button button-primary"));
    success.append(actions);
    return success;
}

async function renderWarrantyRegistration(content) {
    const panel = createCard(localText("New warranty", "Dammaanad cusub"), localText(
        "Select the customer, enter the unit number of the registered item, and set the coverage period. The expiry date is calculated automatically.",
        "Dooro macmiilka, geli lambarka unugga alaabta diiwaangashan, oo deji muddada daboolista. Taariikhda dhicitaanka si toos ah ayaa loo xisaabiyaa."
    ));
    content.append(panel);
    const selector = customerSelector();
    const prefillItem = parseReference(new URLSearchParams(window.location.search).get("item"));
    const itemId = createField({
        label: localText("Unit number", "Lambarka unugga"),
        name: "productItemId",
        required: true,
        inputMode: "numeric",
        value: prefillItem,
        placeholder: localText("e.g. 14", "tusaale: 14"),
        help: localText(
            "Shown after the unit is registered in the product catalog (Products → product → Register a unit).",
            "Waxaa la muujiyaa marka unugga lagu diiwaangeliyo kaydka alaabta (Alaabooyinka → alaab → Diiwaangeli hal unug)."
        )
    });
    const purchaseDate = createField({ label: localText("Purchase date", "Taariikhda iibsiga"), name: "purchaseDate", type: "date", value: todayIso(), max: todayIso() });
    const coverageStart = createField({ label: localText("Coverage start date", "Taariikhda bilowga daboolista"), name: "coverageStart", type: "date", required: true, value: todayIso() });
    const duration = createField({
        label: localText("Coverage period (days)", "Muddada daboolista (maalmo)"),
        name: "coverageDurationDays",
        type: "number",
        required: true,
        min: 1,
        max: 65535,
        value: "365",
        inputMode: "numeric",
        help: localText("Common periods: 90, 180, 365 (one year) or 730 (two years).", "Muddooyinka caadiga ah: 90, 180, 365 (hal sano) ama 730 (laba sano).")
    });
    const receipt = createField({ label: localText("Receipt number (optional)", "Lambarka rasiidka (ikhtiyaari)"), name: "receiptReference", maxLength: 120 });
    const form = node("form", "module-form");
    form.id = "warrantyRegistrationForm";
    const customerGrid = node("div", "selection-grid");
    customerGrid.append(selector.search.wrapper, selector.select.wrapper);
    form.append(customerGrid, formGrid(itemId, receipt, purchaseDate, coverageStart, duration));
    const error = node("div", "form-error-slot");
    const result = node("div", "form-result-slot");
    const submit = button(localText("Register warranty", "Diiwaangeli dammaanadda"), "button button-primary", "submit");
    form.append(error, submit);
    panel.append(form);
    content.append(result);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        result.replaceChildren();
        const unit = parseReference(itemId.control.value);
        itemId.control.setCustomValidity(unit ? "" : localText("Enter the unit number, for example 14.", "Geli lambarka unugga, tusaale 14."));
        if (purchaseDate.control.value && coverageStart.control.value && coverageStart.control.value < purchaseDate.control.value) {
            coverageStart.control.setCustomValidity(localText("Coverage cannot start before the purchase date.", "Daboolistu ma bilaabmi karto ka hor taariikhda iibsiga."));
        } else {
            coverageStart.control.setCustomValidity("");
        }
        if (!form.reportValidity()) return;
        setBusy(submit, true);
        try {
            const response = await apiRequest("/warranties", {
                method: "POST",
                body: {
                    customerId: Number(selector.select.control.value),
                    productItemId: Number(unit),
                    purchaseDate: purchaseDate.control.value || null,
                    coverageStart: coverageStart.control.value,
                    coverageDurationDays: Number(duration.control.value),
                    receiptReference: receipt.control.value.trim() || null
                }
            });
            result.append(registrationResult(response.data));
            form.reset();
            purchaseDate.control.value = todayIso();
            coverageStart.control.value = todayIso();
            duration.control.value = "365";
            result.scrollIntoView({ behavior: "smooth", block: "start" });
        } catch (requestError) {
            appendError(error, requestError);
        } finally {
            setBusy(submit, false);
        }
    });
    await selector.load("");
}

export async function renderWarrantyModule(root, module, id, user) {
    const title = module === "my-warranties" ? localText("My warranties", "Dammaanadahayga")
        : module === "warranty-registration" ? localText("Register a warranty", "Diiwaangeli dammaanad")
            : localText("Warranty lookup", "Raadi dammaanad");
    const description = module === "warranty-registration"
        ? localText("Register warranty coverage for a product sold to a customer.", "Diiwaangeli daboolista dammaanadda alaab macmiil la iibiyey.")
        : module === "my-warranties"
            ? localText("Your products, coverage dates and digital warranty cards.", "Alaabtaada, taariikhaha daboolista iyo kaararka dammaanadda dijitaalka ah.")
            : localText("Find warranty records and open their digital warranty cards.", "Hel diiwaannada dammaanadda oo fur kaararkooda dijitaalka ah.");
    const content = createPage(root, title, description);
    if (module === "warranty-registration") {
        await renderWarrantyRegistration(content);
    } else if (id) {
        await renderWarrantyDetails(content, id, user);
    } else {
        await renderWarrantyList(content, module, user);
    }
}

function qrResult(container, data) {
    container.replaceChildren();
    const active = data.warrantyStatus === "active";
    const result = createCard("");
    result.classList.add("verification-result", active ? "is-valid" : "is-invalid");
    const heading = node("div", "verification-result-heading");
    heading.append(
        node("h2", "module-card-title", active
            ? localText("Valid warranty", "Dammaanad sax ah")
            : localText("Warranty not active", "Dammaanadda ma shaqaynayso")),
        statusBadge(data.warrantyStatus)
    );
    result.append(
        heading,
        detailGrid([
            [localText("Warranty status", "Xaaladda dammaanadda"), statusBadge(data.warrantyStatus)],
            [localText("Coverage until", "Daboolistu waxay socotaa ilaa"), formatDate(data.expiresOn)]
        ]),
        node("p", "muted", localText(
            "For privacy, verification does not show the owner's name, contact details or device identifiers.",
            "Asturnaanta awgeed, xaqiijintu ma muujiso magaca milkiilaha, xogta xiriirka ama aqoonsiga qalabka."
        ))
    );
    container.append(result);
}

const cameraMessages = {
    requesting: ["Waiting for camera permission… Allow access when your browser asks.", "Waxaa la sugayaa oggolaanshaha kamaradda… Oggolow marka browser-ku ku weydiiyo."],
    scanning: ["Point the camera at the warranty QR code.", "Kamaradda u jeedi koodhka QR ee dammaanadda."],
    timeout: ["The camera did not start. Check the permission prompt, then try again.", "Kamaraddu ma bilaabmin. Hubi codsiga oggolaanshaha, kadibna mar kale isku day."],
    denied: ["Camera access was blocked. Allow camera access in your browser settings, or type the code instead.", "Gelitaanka kamaradda waa la xannibay. U oggolow kamaradda dejinta browser-ka, ama qor koodhka."],
    "not-found": ["No camera was found on this device. Type the verification code instead.", "Qalabkan kamarad laguma helin. Halkii qor koodhka xaqiijinta."],
    busy: ["The camera is being used by another app or was disconnected. Close other camera apps and try again.", "Kamaradda waxaa isticmaalaya barnaamij kale ama way go'day. Xir barnaamijyada kale oo mar kale isku day."],
    insecure: ["Camera scanning needs a secure (https) connection. Type the verification code instead.", "Baaritaanka kamaraddu wuxuu u baahan yahay xiriir ammaan ah (https). Halkii qor koodhka xaqiijinta."],
    unsupported: ["Camera scanning is not available in this browser yet. Type the code printed under the QR code.", "Baaritaanka kamaraddu weli kuma shaqeeyo browser-kan. Qor koodhka ku qoran QR-ka hoostiisa."],
    error: ["The camera could not be started. Try again or type the code instead.", "Kamaradda lama bilaabi karin. Mar kale isku day ama qor koodhka."],
    paused: ["The camera was paused while the page was hidden.", "Kamaradda waa la hakiyey intii boggu qarsoonaa."],
    stopped: ["The camera is off.", "Kamaraddu waa demsan tahay."]
};

function buildQrForm(root, publicMode) {
    root.replaceChildren();
    const card = createCard(localText("Verify a warranty", "Hubi dammaanad"), localText(
        "Scan the QR code on the warranty card, or type the verification code printed beneath it.",
        "Baar koodhka QR ee kaarka dammaanadda, ama qor koodhka xaqiijinta ee ku qoran hoostiisa."
    ));
    const form = node("form", "module-form qr-token-form");
    form.id = "qrVerificationForm";
    const token = createField({
        label: localText("Verification code", "Koodhka xaqiijinta"),
        name: "opaqueToken",
        required: true,
        maxLength: 200,
        autocomplete: "off",
        placeholder: localText("64-character code (spaces are ignored)", "Koodh 64 xaraf ah (meelaha bannaan lama tixgeliyo)")
    });
    token.control.autocapitalize = "off";
    token.control.spellcheck = false;
    token.control.classList.add("identifier-input");
    const error = node("div", "form-error-slot");
    const submit = button(localText("Verify", "Hubi"), "button button-primary", "submit");
    form.append(token.wrapper, error, submit);
    const verificationResult = node("div", "form-result-slot");
    verificationResult.setAttribute("aria-live", "polite");
    card.append(form, verificationResult);

    const cameraPanel = createCard(localText("Scan with camera", "Ku baar kamaradda"));
    const support = scannerSupport();
    const cameraMessage = node("p", "camera-message muted");
    cameraMessage.setAttribute("role", "status");
    const startCamera = button(localText("Start camera", "Bilow kamaradda"), "button button-secondary");
    const stopCamera = button(localText("Stop camera", "Jooji kamaradda"), "button button-secondary");
    const retryCamera = button(localText("Try again", "Mar kale isku day"), "button button-secondary");
    stopCamera.hidden = true;
    retryCamera.hidden = true;
    const video = node("video", "qr-camera-preview");
    video.autoplay = true;
    video.playsInline = true;
    video.muted = true;
    video.hidden = true;
    video.setAttribute("aria-label", localText("Camera preview", "Muuqaalka kamaradda"));
    const cameraControls = node("div", "module-actions");
    cameraControls.append(startCamera, retryCamera, stopCamera);
    cameraPanel.append(cameraMessage, cameraControls, video);
    const body = node("div", "qr-layout");
    body.append(card, cameraPanel);
    root.append(body);

    let verificationBusy = false;
    const verify = async (rawValue) => {
        error.replaceChildren();
        verificationResult.replaceChildren();
        const value = extractVerificationToken(rawValue);
        if (!value) {
            const invalid = node("p", "inline-error", localText(
                "This is not a valid verification code. Check that all 64 characters were entered.",
                "Kani ma aha koodh xaqiijin oo sax ah. Hubi in dhammaan 64-ta xaraf la geliyey."
            ));
            invalid.setAttribute("role", "alert");
            error.append(invalid);
            return;
        }
        if (verificationBusy) return;
        verificationBusy = true;
        setBusy(submit, true, localText("Verifying…", "Waa la hubinayaa…"));
        try {
            const response = await apiRequest("/verification/qr", {
                method: "POST",
                body: { opaqueToken: value },
                csrf: false,
                authRequired: false
            });
            qrResult(verificationResult, response.data);
        } catch (requestError) {
            appendError(error, requestError);
        } finally {
            verificationBusy = false;
            setBusy(submit, false);
        }
    };

    const setCameraState = (status) => {
        const [english, somali] = cameraMessages[status] ?? cameraMessages.error;
        cameraMessage.textContent = localText(english, somali);
        const active = status === "requesting" || status === "scanning";
        const failed = ["timeout", "denied", "busy", "error", "paused"].includes(status);
        startCamera.hidden = active || failed;
        startCamera.disabled = active;
        retryCamera.hidden = !failed;
        stopCamera.hidden = !active;
        cameraPanel.dataset.cameraState = status;
    };

    const scanner = createQrScanner({
        video,
        onStatus: setCameraState,
        onDetected: (rawValue) => {
            const value = extractVerificationToken(rawValue);
            if (!value) {
                cameraMessage.textContent = localText(
                    "A QR code was found, but it is not a Dammaanad warranty code.",
                    "Koodh QR ayaa la helay, laakiin ma aha koodh dammaanad Dammaanad."
                );
                return false;
            }
            token.control.value = formatLongCode(value);
            void verify(value);
            return true;
        }
    });

    if (!support.secureContext) setCameraState("insecure");
    else if (!support.camera || !support.decoder) setCameraState("unsupported");
    else setCameraState("stopped");
    if (!support.secureContext || !support.camera || !support.decoder) {
        startCamera.hidden = true;
        cameraPanel.classList.add("is-unavailable");
    }
    startCamera.addEventListener("click", () => void scanner.start());
    retryCamera.addEventListener("click", () => void scanner.start());
    stopCamera.addEventListener("click", () => scanner.stop());
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (!form.reportValidity()) return;
        scanner.stop();
        void verify(token.control.value);
    });

    // A verification link (…?page=verify#token=…) pre-fills and checks the code.
    if (publicMode) {
        const fromLink = extractVerificationToken(window.location.href);
        if (fromLink) {
            token.control.value = formatLongCode(fromLink);
            void verify(fromLink);
        }
    }
    root.dataset.publicMode = publicMode ? "true" : "false";
    return () => scanner.dispose();
}

export async function renderQrVerification(root) {
    return buildQrForm(root, false);
}

export async function renderPublicQrForm(root) {
    return buildQrForm(root, true);
}
