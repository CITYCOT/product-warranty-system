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
    statusBadge,
    table
} from "./module-ui.js";
import { showToast } from "./ui.js";

const pageSize = 25;

function detailsGrid(entries) {
    const list = node("dl", "detail-grid");
    for (const [label, value] of entries) {
        const row = node("div", "detail-item");
        const valueCell = node("dd");
        if (value instanceof Node) valueCell.append(value);
        else valueCell.textContent = displayValue(value);
        row.append(node("dt", "", label), valueCell);
        list.append(row);
    }
    return list;
}

function warrantyTable(rows, emptyMessage, module) {
    const destination = module === "my-warranties" ? "my-warranties" : "warranty-lookup";
    return table(
        ["ID", localText("Customer", "Macmiil"), localText("Product", "Alaab"), localText("Serial / IMEI", "Taxane / IMEI"), localText("Expires", "Dhacaya"), localText("Status", "Xaalad")],
        rows.map((warranty) => [
            link(route(destination, warranty.id), `#${warranty.id}`),
            warranty.customerName,
            `${warranty.brand} ${warranty.model}`,
            warranty.serialNumber || warranty.imei,
            warranty.expiresOn,
            statusBadge(warranty.status)
        ]),
        emptyMessage
    );
}

async function renderWarrantyList(content, module, initialPage = 1) {
    const mine = module === "my-warranties";
    const panel = createCard(mine ? localText("Your registered products", "Alaabtaada diiwaangashan") : localText("Warranty records", "Diiwaannada dammaanadda"), mine
        ? localText("Only warranties associated with your signed-in customer account are returned by the API.", "API-gu wuxuu soo celiyaa dammaanadaha ku xiran akoonkaaga oo keliya.")
        : localText("Search by one criterion at a time; the API scopes customer results to the signed-in account.", "Hal shuruud ku raadi; API-gu wuxuu ku xaddidayaa natiijooyinka macmiilka akoonka hadda galay."));
    content.append(panel);
    const searchForm = preserveFilterState(node("form", "module-toolbar warranty-search-form"));
    const criterion = createField({
        label: localText("Search by", "Ku raadi"),
        name: "criterion",
        options: [
            { value: "imei", label: "IMEI" },
            { value: "serialNumber", label: localText("Serial number", "Lambarka taxanaha") },
            { value: "customer", label: localText("Customer", "Macmiil") },
            { value: "product", label: localText("Product", "Alaab") },
            { value: "customerId", label: localText("Customer ID", "Aqoonsiga macmiilka") },
            { value: "productId", label: localText("Product ID", "Aqoonsiga alaabta") }
        ]
    });
    const value = createField({
        label: localText("Search value", "Qiimaha raadinta"),
        name: "searchValue",
        placeholder: localText("Enter a value", "Geli qiime")
    });
    const search = button(localText("Search", "Raadi"), "button button-secondary", "submit");
    searchForm.append(criterion.wrapper, value.wrapper, search);
    const registration = !mine
        ? link(route("warranty-registration"), localText("Register warranty", "Diiwaangeli dammaanad"), "button button-primary")
        : null;
    if (registration) {
        const actionRow = node("div", "module-actions");
        actionRow.append(registration);
        panel.append(actionRow);
    }
    const results = node("div", "table-region");
    panel.append(searchForm, results);
    let activeFilter = {};
    let requestedPage = initialPage;
    const load = async (page = 1) => {
        requestedPage = page;
        results.replaceChildren(node("p", "muted", localText("Loading warranties…", "Dammaanadaha waa la rarayaa…")));
        try {
            const response = await apiRequest(`/warranties?${queryString({ ...activeFilter, page, limit: pageSize })}`);
            results.replaceChildren(
                warrantyTable(response.data, localText("No warranties match this search.", "Lama helin dammaanad u dhiganta raadintan."), module),
                pagination(response.meta, (nextPage) => void load(nextPage))
            );
        } catch (error) {
            results.replaceChildren();
            appendError(results, error);
            const retry = button(localText("Retry", "Mar kale"));
            retry.addEventListener("click", () => void load(requestedPage));
            results.append(retry);
        }
    };
    searchForm.addEventListener("submit", (event) => {
        event.preventDefault();
        const filterName = criterion.control.value;
        const filterValue = value.control.value.trim();
        if (!filterName || !filterValue) {
            value.control.setCustomValidity(localText("Select a criterion and enter a search value.", "Dooro shuruud oo geli qiimaha raadinta."));
            value.control.reportValidity();
            value.control.setCustomValidity("");
            return;
        }
        activeFilter = { [filterName]: filterValue };
        void load(1);
    });
    await load(initialPage);
}

async function loadWarrantyData(id) {
    return fetchData(`/warranties/${encodeURIComponent(id)}`);
}

function warrantyCard(content, warranty, user, showRevoke = true) {
    const certificate = createCard(localText("Digital warranty card", "Kaarka dammaanadda dijitaalka ah"));
    certificate.classList.add("warranty-certificate");
    const brand = node("div", "certificate-brand");
    const logo = node("img");
    logo.src = "assets/images/brand-mark.svg";
    logo.alt = "";
    logo.width = 36;
    logo.height = 36;
    brand.append(logo, node("strong", "", "Dammaanad"));
    const title = node("h3", "certificate-product", `${warranty.brand} ${warranty.model}`);
    const idText = node("p", "certificate-number", `W-${warranty.id}`);
    const contentGrid = detailsGrid([
        [localText("Customer", "Macmiil"), warranty.customerName],
        [localText("Product SKU", "SKU-ga alaabta"), warranty.sku],
        [localText("Serial number", "Lambarka taxanaha"), warranty.serialNumber],
        ["IMEI", warranty.imei],
        [localText("Purchase date", "Taariikhda iibsiga"), warranty.purchaseDate],
        [localText("Coverage starts", "Daboolistu bilaabataa"), warranty.coverageStart],
        [localText("Coverage days", "Maalmaha daboolista"), warranty.coverageDurationDays],
        [localText("Expires", "Dhacaya"), warranty.expiresOn],
        [localText("Receipt reference", "Tixraaca rasiidka"), warranty.receiptReference]
    ]);
    const status = statusBadge(warranty.status);
    const statusWrap = node("div", "certificate-status");
    statusWrap.append(node("span", "muted", localText("Warranty status", "Xaaladda dammaanadda")), status);
    certificate.append(brand, idText, title, statusWrap, contentGrid);
    const actionRow = node("div", "module-actions no-print");
    const print = button(localText("Print certificate", "Daabac shahaadada"), "button button-primary");
    print.addEventListener("click", () => window.print());
    actionRow.append(print, link(
        route(user.role === "customer" ? "my-warranties" : "warranty-lookup"),
        localText("Back to warranties", "Ku noqo dammaanadaha"),
        "button button-secondary"
    ));
    if (showRevoke && ["manager", "administrator"].includes(user.role) && warranty.status !== "revoked") {
        const revoke = button(localText("Revoke warranty", "Burri dammaanadda"), "button button-danger");
        revoke.addEventListener("click", async () => {
            if (!window.confirm(localText(
                `Revoke warranty #${warranty.id}? This cannot be undone.`,
                `Ma burinaysaa dammaanadda #${warranty.id}? Lama soo celin karo.`
            ))) return;
            revoke.disabled = true;
            try {
                await apiRequest(`/warranties/${warranty.id}/revoke`, { method: "POST", body: {} });
                showToast(localText("Warranty revoked.", "Dammaanadda waa la buriyey."));
                window.location.reload();
            } catch (error) {
                showToast(error instanceof Error ? error.message : localText("The warranty could not be revoked.", "Dammaanadda lama burin karin."), "error");
                revoke.disabled = false;
            }
        });
        actionRow.append(revoke);
    }
    content.append(certificate, actionRow);
}

async function renderWarrantyDetails(content, id, user) {
    const loading = node("p", "muted", localText("Loading warranty details…", "Faahfaahinta dammaanadda waa la rarayaa…"));
    content.append(loading);
    try {
        const warranty = await loadWarrantyData(id);
        loading.remove();
        warrantyCard(content, warranty, user);
    } catch (error) {
        loading.remove();
        const panel = createCard(localText("Warranty not available", "Dammaanadda lama heli karo"));
        appendError(panel, error);
        panel.append(link(route("warranty-lookup"), localText("Return to warranty lookup", "Ku noqo raadinta dammaanadda")));
        content.append(panel);
    }
}

function registrationSelectors(customers, products) {
    const group = node("div", "selection-grid");
    const customerSearch = createField({
        label: localText("Find customer", "Raadi macmiil"),
        name: "customerSearch",
        placeholder: localText("Search name, phone or email", "Raadi magac, telefoon ama iimayl")
    });
    const customerSelect = createField({ label: localText("Customer", "Macmiil"), name: "customerId", required: true, options: [] });
    const productSearch = createField({
        label: localText("Find product", "Raadi alaab"),
        name: "productSearch",
        placeholder: localText("Search SKU, brand or model", "Raadi SKU, summad ama nooc")
    });
    const productSelect = createField({ label: localText("Expected product (reference only)", "Alaabta la filayo (tixraac keliya)"), name: "productId", options: [] });

    const populate = (control, options, term) => {
        const needle = term.trim().toLocaleLowerCase();
        const matching = options.filter((option) => !needle || option.label.toLocaleLowerCase().includes(needle));
        const placeholder = node("option", "", localText("Choose an option", "Dooro ikhtiyaar"));
        placeholder.value = "";
        control.replaceChildren(placeholder);
        for (const option of matching.slice(0, 100)) {
            const element = node("option", "", option.label);
            element.value = String(option.value);
            control.append(element);
        }
    };
    const customerOptions = customers.map((customer) => ({
        value: customer.id,
        label: `#${customer.id} · ${customer.fullName}${customer.email ? ` · ${customer.email}` : ""}${customer.phone ? ` · ${customer.phone}` : ""}`
    }));
    const productOptions = products.map((product) => ({
        value: product.id,
        label: `#${product.id} · ${product.brand} ${product.model} (${product.sku})`
    }));
    populate(customerSelect.control, customerOptions, "");
    populate(productSelect.control, productOptions, "");
    customerSearch.control.addEventListener("input", () => populate(customerSelect.control, customerOptions, customerSearch.control.value));
    productSearch.control.addEventListener("input", () => populate(productSelect.control, productOptions, productSearch.control.value));
    group.append(customerSearch.wrapper, customerSelect.wrapper, productSearch.wrapper, productSelect.wrapper);
    return { group, customerSelect, productSelect };
}

async function renderWarrantyRegistration(content) {
    const panel = createCard(localText("New warranty registration", "Diiwaangelin dammaanad cusub"), localText(
        "The API calculates the expiry date and returns a one-time QR token after successful registration.",
        "API-gu wuxuu xisaabiyaa taariikhda dhicitaanka wuxuuna soo celiyaa token QR oo hal mar ah marka diiwaangelintu guulaysato."
    ));
    content.append(panel);
    const busy = node("p", "muted", localText("Loading customers and product catalog…", "Macaamiisha iyo kaydka alaabta waa la rarayaa…"));
    panel.append(busy);
    try {
        const [customerResponse, productResponse] = await Promise.all([
            apiRequest("/customers?limit=100"),
            apiRequest("/products?limit=100")
        ]);
        busy.remove();
        const selectors = registrationSelectors(customerResponse.data, productResponse.data);
        const itemId = createField({
            label: localText("Product item ID", "Aqoonsiga alaabta gaarka ah"),
            name: "productItemId",
            type: "number",
            required: true,
            min: 1,
            help: localText(
                "The API has no product-item list endpoint. Use the ID returned when registering the specific item in Product catalog.",
                "API-gu ma laha endpoint liiska alaabaha gaarka ah. Isticmaal ID-ga la helay markii alaabta lagu diiwaangeliyey kaydka."
            )
        });
        const purchaseDate = createField({ label: localText("Purchase date", "Taariikhda iibsiga"), name: "purchaseDate", type: "date" });
        const coverageStart = createField({ label: localText("Coverage start date", "Taariikhda bilaabashada"), name: "coverageStart", type: "date", required: true });
        const duration = createField({ label: localText("Coverage duration (days)", "Muddada daboolista (maalmo)"), name: "coverageDurationDays", type: "number", required: true, min: 1, max: 65535 });
        const receipt = createField({ label: localText("Receipt reference (optional)", "Tixraaca rasiidka (ikhtiyaari)"), name: "receiptReference", maxLength: 120 });
        const form = node("form", "module-form");
        form.id = "warrantyRegistrationForm";
        form.append(
            selectors.group,
            node("p", "field-help", localText(
                "The expected product is for reference only. The API determines the actual product from the product-item ID and the frontend cannot verify their match.",
                "Alaabta la filayo waa tixraac keliya. API-gu wuxuu alaabta dhabta ah ka go'aamiyaa aqoonsiga alaabta gaarka ah; frontend-ku ma xaqiijin karo inay is waafaqaan."
            )),
            formGrid(itemId, purchaseDate, coverageStart, duration, receipt)
        );
        if (Number(customerResponse.meta?.pages) > 1 || Number(productResponse.meta?.pages) > 1) {
            form.insertBefore(node("p", "field-help", localText(
                "The selector contains the first 100 customers and products only. If a record is not shown, use the customer/product search page and check the API pagination.",
                "Doorashadu waxay ka kooban tahay 100-ka macmiil iyo alaab ee ugu horreeya oo keliya. Haddii diiwaan maqan yahay, ka raadi bogga macaamiisha/alaabta oo hubi bogagga API-ga."
            )), selectors.group.nextSibling);
        }
        const error = node("div", "form-error-slot");
        const result = node("div", "form-result-slot");
        const submit = button(localText("Register warranty", "Diiwaangeli dammaanad"), "button button-primary", "submit");
        form.append(error, submit, result);
        form.addEventListener("submit", async (event) => {
            event.preventDefault();
            error.replaceChildren();
            result.replaceChildren();
            if (!form.reportValidity()) return;
            setBusy(submit, true);
            try {
                const response = await apiRequest("/warranties", {
                    method: "POST",
                    body: {
                        customerId: Number(selectors.customerSelect.control.value),
                        productItemId: Number(itemId.control.value),
                        purchaseDate: purchaseDate.control.value || null,
                        coverageStart: coverageStart.control.value,
                        coverageDurationDays: Number(duration.control.value),
                        receiptReference: receipt.control.value.trim() || null
                    }
                });
                const data = response.data;
                const success = createCard(localText("Registration complete", "Diiwaangelintu way dhammaatay"));
                success.append(
                    node("p", "inline-success", localText(
                        `Warranty #${data.id} registered. Expiry is calculated by the API.`,
                        `Dammaanadda #${data.id} waa la diiwaangeliyey. API-ga ayaa xisaabiyey dhicitaanka.`
                    )),
                    detailsGrid([
                        [localText("Status", "Xaalad"), data.status],
                        [localText("Coverage starts", "Daboolistu bilaabataa"), data.coverageStart],
                        [localText("Expires", "Dhacaya"), data.expiresOn]
                    ])
                );
                const token = createField({
                    label: localText("One-time QR token (copy now)", "Token-ka QR ee hal mar ah (hadda koobi garee)"),
                    name: "qrToken",
                    value: data.qr?.opaqueToken ?? "",
                    help: localText(
                        "This opaque token is shown only in the registration response. It is not stored in browser storage.",
                        "Token-kan waxaa la tusaa oo keliya jawaabta diiwaangelinta. Laguma kaydiyo browser-ka."
                    )
                });
                token.control.readOnly = true;
                const copy = button(localText("Copy token", "Koobi garee token-ka"), "button button-secondary");
                copy.addEventListener("click", async () => {
                    try {
                        await navigator.clipboard.writeText(token.control.value);
                        showToast(localText("Token copied.", "Token-ka waa la koobiyey."));
                    } catch {
                        token.control.focus();
                        token.control.select();
                        showToast(localText("Select and copy the token manually.", "Dooro oo gacanta ku koobi garee token-ka."), "error");
                    }
                });
                const detailLink = link(route("warranty-lookup", data.id), localText("Open warranty card", "Fur kaarka dammaanadda"), "button button-primary");
                const actions = node("div", "module-actions");
                actions.append(copy, detailLink);
                success.append(token.wrapper, actions);
                result.append(success);
                form.reset();
            } catch (requestError) {
                appendError(error, requestError);
            } finally {
                setBusy(submit, false);
            }
        });
        panel.append(form);
    } catch (error) {
        busy.remove();
        appendError(panel, error);
    }
}

export async function renderWarrantyModule(root, module, id, user) {
    const title = module === "my-warranties" ? localText("My warranties", "Dammaanadahayga")
        : module === "warranty-registration" ? localText("Register a warranty", "Diiwaangeli dammaanad")
            : localText("Warranty lookup", "Raadi dammaanad");
    const content = createPage(root, title, module === "warranty-registration"
        ? localText("Create a warranty with verified customer and product records.", "Samee dammaanad adigoo adeegsanaya diiwaanno macmiil iyo alaab oo jira.")
        : localText("View warranty records and digital warranty cards returned by the API.", "Arag diiwaannada dammaanadda iyo kaararka dijitaalka ah ee API-gu soo celiyo."));
    if (module === "warranty-registration") {
        await renderWarrantyRegistration(content);
    } else if (id) {
        await renderWarrantyDetails(content, id, user);
    } else {
        await renderWarrantyList(content, module);
    }
}

function qrResult(container, data) {
    container.replaceChildren();
    const result = createCard(localText("Verification result", "Natiijada hubinta"));
    result.append(
        node("p", "inline-success", localText("The QR token is recognized.", "Token-ka QR waa la aqoonsaday.")),
        detailsGrid([
            [localText("Warranty status", "Xaaladda dammaanadda"), statusBadge(data.warrantyStatus)],
            [localText("Expires", "Dhacaya"), data.expiresOn]
        ]),
        node("p", "muted", localText(
            "For privacy, public verification does not reveal the customer's name, phone, email, or product identifiers.",
            "Asturnaanta awgeed, hubinta dadweynaha ma muujiso magaca, telefoonka, iimaylka macmiilka ama aqoonsiyada alaabta."
        ))
    );
    container.append(result);
}

function buildQrForm(root, publicMode) {
    root.replaceChildren();
    const pageTitle = localText("Verify a warranty", "Hubi dammaanad");
    const intro = localText(
        "Enter the 64-character opaque token from a warranty registration response, or scan a supported QR code.",
        "Geli token-ka 64 xaraf ah ee jawaabta diiwaangelinta dammaanadda, ama ku baadh QR code la taageero."
    );
    const card = createCard(pageTitle, intro);
    const form = node("form", "module-form qr-token-form");
    form.id = "qrVerificationForm";
    const token = createField({
        label: localText("Opaque QR token", "Token-ka QR"),
        name: "opaqueToken",
        required: true,
        maxLength: 64,
        min: 64,
        placeholder: localText("64 lowercase hexadecimal characters", "64 xaraf oo hexadecimal ah")
    });
    token.control.autocapitalize = "off";
    token.control.autocomplete = "off";
    token.control.spellcheck = false;
    const error = node("div", "form-error-slot");
    const result = node("div", "form-result-slot");
    const submit = button(localText("Verify token", "Hubi token-ka"), "button button-primary", "submit");
    form.append(token.wrapper, error, submit);
    const cameraPanel = createCard(localText("Camera scan", "Ku baadh kamaradda"), localText(
        "Scanning uses the browser's BarcodeDetector API when supported. Camera access requires permission and a secure context.",
        "Baadhistu waxay isticmaashaa BarcodeDetector-ka browser-ka marka la taageero. Kamaraddu waxay u baahan tahay oggolaansho iyo xiriir ammaan ah."
    ));
    const camera = button(localText("Start camera", "Bilow kamaradda"), "button button-secondary");
    const stop = button(localText("Stop camera", "Jooji kamaradda"), "button button-secondary");
    stop.hidden = true;
    const video = node("video", "qr-camera-preview");
    video.autoplay = true;
    video.playsInline = true;
    video.muted = true;
    video.hidden = true;
    const cameraMessage = node("p", "muted", "");
    const cameraControls = node("div", "module-actions");
    cameraControls.append(camera, stop);
    cameraPanel.append(cameraControls, cameraMessage, video);
    const body = node("div", "qr-layout");
    body.append(card, cameraPanel);
    root.append(body);
    const verificationResult = node("div", "form-result-slot");
    card.append(form, result, verificationResult);

    let stream = null;
    let timer = null;
    let detector = null;
    let detecting = false;
    let verificationBusy = false;
    const stopCamera = () => {
        if (timer !== null) window.clearInterval(timer);
        timer = null;
        if (stream) {
            for (const track of stream.getTracks()) track.stop();
        }
        stream = null;
        video.srcObject = null;
        video.hidden = true;
        stop.hidden = true;
        camera.disabled = false;
    };
    const verify = async (rawToken) => {
        const value = rawToken.trim();
        error.replaceChildren();
        verificationResult.replaceChildren();
        if (!/^[a-f0-9]{64}$/.test(value)) {
            const invalid = node("p", "inline-error", localText(
                "The token must contain exactly 64 lowercase hexadecimal characters.",
                "Token-ku waa inuu ka koobnaadaa 64 xaraf oo hexadecimal ah oo yaryar."
            ));
            invalid.setAttribute("role", "alert");
            error.append(invalid);
            return;
        }
        if (verificationBusy) return;
        verificationBusy = true;
        setBusy(submit, true);
        try {
            const response = await apiRequest("/verification/qr", {
                method: "POST",
                body: { opaqueToken: value },
                csrf: false,
                authRequired: false
            });
            qrResult(verificationResult, response.data);
            stopCamera();
        } catch (requestError) {
            appendError(error, requestError);
        } finally {
            verificationBusy = false;
            setBusy(submit, false);
        }
    };
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (!form.reportValidity()) return;
        void verify(token.control.value);
    });
    if (!("BarcodeDetector" in window) || !navigator.mediaDevices?.getUserMedia) {
        camera.disabled = true;
        cameraMessage.textContent = localText(
            "Camera scanning is not supported in this browser. You can still enter the token manually.",
            "Browser-kan ma taageero baadhista kamaradda. Weli gacanta ayaad token-ka u geli kartaa."
        );
    }
    camera.addEventListener("click", async () => {
        camera.disabled = true;
        cameraMessage.textContent = localText("Requesting camera access…", "Oggolaanshaha kamaradda ayaa la codsanayaa…");
        try {
            detector = new window.BarcodeDetector({ formats: ["qr_code"] });
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: "environment" } }, audio: false });
            video.srcObject = stream;
            video.hidden = false;
            stop.hidden = false;
            await video.play();
            cameraMessage.textContent = localText("Point the camera at the warranty QR code.", "Kamaradda ku fiiq QR code-ka dammaanadda.");
            timer = window.setInterval(async () => {
                if (!video.videoWidth || detecting || verificationBusy) return;
                detecting = true;
                try {
                    const codes = await detector.detect(video);
                    const value = codes[0]?.rawValue;
                    if (typeof value === "string" && value !== "") {
                        token.control.value = value;
                        if (/^[a-f0-9]{64}$/.test(value)) {
                            stopCamera();
                            await verify(value);
                        } else {
                            cameraMessage.textContent = localText(
                                "A QR code was found, but it does not contain a supported warranty token.",
                                "QR code waa la helay, balse kuma jiro token dammaanad oo la taageero."
                            );
                        }
                    }
                } catch {
                    cameraMessage.textContent = localText(
                        "The camera could not read this QR code. Try adjusting the lighting or enter the token manually.",
                        "Kamaraddu ma akhrin QR code-kan. Iftiinka hagaaji ama token-ka gacanta geli."
                    );
                } finally {
                    detecting = false;
                }
            }, 450);
        } catch (error) {
            stopCamera();
            cameraMessage.textContent = error instanceof DOMException && error.name === "NotAllowedError"
                ? localText("Camera permission was denied. Enter the token manually.", "Oggolaanshaha kamaradda waa la diiday. Gacanta geli token-ka.")
                : localText("Camera unavailable. Enter the token manually.", "Kamarad lama heli karo. Gacanta geli token-ka.");
        }
    });
    stop.addEventListener("click", stopCamera);
    root.dataset.publicMode = publicMode ? "true" : "false";
    return stopCamera;
}

export async function renderQrVerification(root) {
    return buildQrForm(root, false);
}

export async function renderPublicQrForm(root) {
    return buildQrForm(root, true);
}
