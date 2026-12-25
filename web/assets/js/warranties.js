import { apiRequest, errorMessage } from "./api.js";
import { countText, daysUntil, formatDate, formatDateTime, formatImei, formatLongCode, formatNumber, productName, referenceNumber } from "./format.js";
import { t } from "./i18n.js";
import {
    appendError,
    appendInlineError,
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
    table,
    loadingState,
    copyableIdentifier
} from "./module-ui.js";
import { customerPicker, itemDescription, itemPicker, productPicker } from "./pickers.js";
import { productImage } from "./product-media.js";
import { createQrPanel, printElement } from "./qr-code.js";
import { createQrScanner, decodeImageFile, extractVerificationToken, listCameras, scannerSupport } from "./qr-scanner.js";
import { productCell } from "./records.js";
import { buildIcon, confirmDialog, showToast } from "./ui.js";

const pageSize = 25;
const registrationRoles = ["staff", "manager"];
const statuses = ["active", "expired", "revoked", "transferred"];

function warrantyHomeRoute(user) {
    return route(user?.role === "customer" ? "my-warranties" : "warranty-lookup");
}

function warrantyRoute(user, id) {
    return route(user?.role === "customer" ? "my-warranties" : "warranty-lookup", id);
}

export function remainingDays(warranty) {
    if (warranty.status !== "active") return null;
    const days = daysUntil(warranty.expiresOn);
    return days === null ? null : Math.max(0, days);
}

function expiryCell(warranty) {
    const cell = node("span", "expiry-cell");
    cell.append(node("span", "", formatDate(warranty.expiresOn)));
    const days = remainingDays(warranty);
    if (days !== null && days <= 30) {
        cell.append(node("small", "expiry-soon", days <= 0
            ? localText("Ends today", "Maanta ayuu dhacayaa")
            : localText(`${countText(days, "day", "days")} left`, `${countText(days, "maalin", "maalmood")} ayaa haray`)));
    }
    return cell;
}

/** Share of the coverage period still remaining (0–100). */
function coverageShare(warranty) {
    const days = remainingDays(warranty);
    const total = Number(warranty.coverageDurationDays) || 0;
    if (days === null || total <= 0) return 0;
    return Math.max(0, Math.min(100, Math.round((days / total) * 100)));
}

function coverageMeter(warranty) {
    const meter = node("div", "coverage-meter");
    const share = coverageShare(warranty);
    meter.setAttribute("role", "meter");
    meter.setAttribute("aria-valuemin", "0");
    meter.setAttribute("aria-valuemax", "100");
    meter.setAttribute("aria-valuenow", String(share));
    meter.setAttribute("aria-label", localText("Coverage remaining", "Daboolista haray"));
    const fill = node("span", "coverage-meter-fill");
    fill.style.width = `${share}%`;
    meter.append(fill);
    return meter;
}

/** Start → end strip with the share of coverage remaining; shown for every status. */
function coverageStrip(warranty) {
    const strip = node("div", `coverage-strip is-${warranty.status}`);
    const start = node("span", "coverage-strip-end");
    start.append(node("small", "", localText("Starts", "Bilaabmay")), node("strong", "", formatDate(warranty.coverageStart)));
    const end = node("span", "coverage-strip-end coverage-strip-right");
    end.append(node("small", "", warranty.status === "expired" ? localText("Ended", "Dhammaaday") : localText("Ends", "Dhammaanaya")), node("strong", "", formatDate(warranty.expiresOn)));
    strip.append(start, warranty.status === "active" ? coverageMeter(warranty) : node("span", "coverage-meter coverage-meter-static"), end);
    return strip;
}

function warrantyTable(rows, emptyMessage, user) {
    const mine = user.role === "customer";
    const headers = [localText("Warranty", "Dammaanad")];
    if (!mine) headers.push(localText("Customer", "Macmiil"));
    headers.push(localText("Product", "Alaab"), localText("Serial / IMEI", "Taxane / IMEI"), localText("Expires", "Wuxuu dhacayaa"), localText("Status", "Xaalad"));
    return table(
        headers,
        rows.map((warranty) => {
            const values = [link(warrantyRoute(user, warranty.id), referenceNumber("warranty", warranty.id))];
            if (!mine) values.push(warranty.customerName);
            values.push(productCell(warranty), identifier(warranty), expiryCell(warranty), statusBadge(warranty.status));
            return values;
        }),
        emptyMessage
    );
}

async function renderWarrantyList(content, module, user) {
    const mine = module === "my-warranties";
    const params = new URLSearchParams(window.location.search);
    const panel = createCard(
        mine ? localText("Your registered products", "Alaabtaada diiwaangashan") : localText("Warranty records", "Diiwaannada dammaanadda"),
        mine
            ? localText("Every product registered under your name, with its warranty status.", "Alaab kasta oo magacaaga lagu diiwaangeliyey iyo xaaladda dammaanaddeeda.")
            : localText("Search by IMEI, serial number, customer or product, and filter by status.", "Ku raadi IMEI, lambarka taxanaha, macmiil ama alaab, kuna shaandhee xaalad.")
    );
    content.append(panel);
    const options = [
        { value: "imei", label: "IMEI" },
        { value: "serialNumber", label: localText("Serial number", "Lambarka taxanaha") },
        { value: "product", label: localText("Product", "Alaab") }
    ];
    if (!mine) options.splice(2, 0, { value: "customer", label: localText("Customer name, phone or email", "Magaca, telefoonka ama iimaylka macmiilka") });
    const searchForm = preserveFilterState(node("form", "module-toolbar warranty-search-form"));
    searchForm.id = "warrantySearchForm";
    searchForm.setAttribute("role", "search");
    const criterion = createField({ label: localText("Search by", "Ku raadi"), name: "criterion", options });
    criterion.control.querySelector('option[value=""]')?.remove();
    const value = createField({
        label: localText("Search for", "Waxa la raadinayo"),
        name: "searchValue",
        type: "search",
        placeholder: localText("Leave empty to list all", "Banaan u daa si dhammaan loo muujiyo")
    });
    const status = createField({
        label: localText("Status", "Xaalad"),
        name: "status",
        options: statuses.map((entry) => ({ value: entry, label: t(`status.${entry}`) })),
        blankLabel: localText("All statuses", "Dhammaan xaaladaha")
    });
    const search = button(localText("Search", "Raadi"), "button button-secondary", "submit");
    searchForm.append(criterion.wrapper, value.wrapper, status.wrapper, search);
    if (registrationRoles.includes(user.role) && !mine) {
        const actionRow = node("div", "module-actions module-actions-top");
        actionRow.append(link(route("warranty-registration"), localText("Register a warranty", "Diiwaangeli dammaanad"), "button button-primary"));
        panel.append(actionRow);
    }
    const results = node("div", "table-region");
    panel.append(searchForm, results);

    // Links from dashboards and other screens: &status=, &imei=, &serialNumber=, &customer=, &product=
    const initialCriterion = options.find((option) => params.get(option.value));
    if (initialCriterion) {
        criterion.control.value = initialCriterion.value;
        value.control.value = params.get(initialCriterion.value);
    } else {
        criterion.control.value = "imei";
    }
    if (statuses.includes(params.get("status"))) status.control.value = params.get("status");

    let activeFilter = {};
    let requestedPage = 1;
    const load = async (page = 1) => {
        requestedPage = page;
        results.replaceChildren(loadingState(localText("Loading warranties…", "Dammaanadaha waa la soo rarayaa…")));
        try {
            const response = await apiRequest(`/warranties?${queryString({ ...activeFilter, page, limit: pageSize })}`);
            const searching = Object.values(activeFilter).some(Boolean);
            results.replaceChildren(
                warrantyTable(response.data, searching
                    ? localText("No warranties match this search.", "Dammaanad u dhiganta raadintan lama helin.")
                    : mine
                        ? localText("You have no registered products yet. Products bought from the store appear here once their warranty is registered.", "Weli alaab laguuma diiwaangelin. Alaabta laga iibsado dukaanka halkan ayay ka muuqan doontaa marka dammaanaddeeda la diiwaangeliyo.")
                        : localText("No warranties have been registered yet.", "Weli dammaanad lama diiwaangelin."), user),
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
    const syncInputMode = () => {
        value.control.inputMode = criterion.control.value === "imei" ? "numeric" : "text";
    };
    criterion.control.addEventListener("change", syncInputMode);
    syncInputMode();
    const buildFilter = () => {
        const filterName = criterion.control.value;
        let filterValue = value.control.value.trim();
        const filter = { status: status.control.value };
        if (!filterValue) return filter;
        if (filterName === "imei") {
            filterValue = filterValue.replace(/\s+/g, "");
            if (!/^\d{15}$/.test(filterValue)) {
                value.control.setCustomValidity(localText("An IMEI must contain exactly 15 digits.", "IMEI-gu waa inuu ka koobnaadaa 15 lambar oo keliya."));
                value.control.reportValidity();
                value.control.setCustomValidity("");
                return null;
            }
        }
        filter[filterName] = filterValue;
        return filter;
    };
    searchForm.addEventListener("submit", (event) => {
        event.preventDefault();
        const filter = buildFilter();
        if (!filter) return;
        activeFilter = filter;
        void load(1);
    });
    activeFilter = buildFilter() ?? {};
    await load(1);
}

function coverageSummary(warranty) {
    const days = remainingDays(warranty);
    if (days !== null) {
        return days <= 0
            ? localText("Coverage ends today", "Dammaanaddu maanta ayay dhammaanaysaa")
            : localText(`${countText(days, "day", "days")} of coverage remaining`, `${countText(days, "maalin", "maalmood")} oo daboolis ah ayaa haray`);
    }
    if (warranty.status === "expired") return localText(`Coverage ended on ${formatDate(warranty.expiresOn)}`, `Dammaanaddu waxay dhammaatay ${formatDate(warranty.expiresOn)}`);
    if (warranty.status === "revoked") return localText("This warranty has been revoked and no longer provides coverage.", "Dammaanaddan waa la buriyey mana bixiso daboolis.");
    if (warranty.status === "transferred") return localText("Coverage moved to a replacement unit.", "Dammaanaddu waxay u wareegtay alaab beddel ah.");
    return "";
}

function transferHistory(warranty, user) {
    const items = [];
    if (warranty.transferredFromWarrantyId) {
        items.push([
            localText("Replaces", "Wuxuu beddelayaa"),
            link(warrantyRoute(user, warranty.transferredFromWarrantyId), referenceNumber("warranty", warranty.transferredFromWarrantyId)),
            localText("This unit was issued as a replacement. The remaining coverage of the original warranty continues here.", "Alaabtan waxaa loo bixiyey beddel ahaan. Daboolista haray ee dammaanaddii hore halkan ayay ka sii socotaa.")
        ]);
    }
    if (warranty.transferredToWarrantyId) {
        items.push([
            localText("Replaced by", "Waxaa beddelay"),
            link(warrantyRoute(user, warranty.transferredToWarrantyId), referenceNumber("warranty", warranty.transferredToWarrantyId)),
            warranty.transferredAt
                ? localText(`Coverage moved to the replacement unit on ${formatDate(warranty.transferredAt)}.`, `Dammaanaddu waxay u wareegtay alaabta beddelka ${formatDate(warranty.transferredAt)}.`)
                : localText("Coverage moved to the replacement unit.", "Dammaanaddu waxay u wareegtay alaabta beddelka.")
        ]);
    }
    if (!items.length) return null;
    const section = node("section", "transfer-history");
    section.append(node("h3", "section-subtitle", localText("Replacement history", "Taariikhda beddelka")));
    const list = node("ol", "timeline");
    for (const [label, target, text] of items) {
        const item = node("li", "timeline-item");
        const heading = node("p", "timeline-title");
        heading.append(document.createTextNode(`${label} `), target);
        item.append(heading, node("p", "muted", text));
        list.append(item);
    }
    section.append(list);
    return section;
}

function canReissue(warranty, user) {
    return ["customer", "staff", "manager"].includes(user.role) && !["revoked", "transferred"].includes(warranty.status);
}

function qrSection(warranty, user) {
    const section = node("section", "certificate-qr");
    section.id = "warrantyQrSection";
    const reference = referenceNumber("warranty", warranty.id);
    const intro = node("div", "certificate-qr-intro no-print");
    intro.append(node("h3", "section-subtitle", localText("Verification QR code", "Koodhka QR ee xaqiijinta")));
    if (warranty.status === "revoked") {
        intro.append(node("p", "muted", localText("Revoked warranties have no working verification code.", "Dammaanadaha la buriyey ma laha koodh xaqiijin oo shaqeeya.")));
    } else if (warranty.status === "transferred") {
        intro.append(node("p", "muted", localText("This warranty was transferred. Use the QR code of the replacement warranty.", "Dammaanaddan waa la wareejiyey. Isticmaal koodhka QR ee dammaanadda beddelka.")));
    } else if (canReissue(warranty, user)) {
        intro.append(node("p", "muted", localText(
            "For security, QR codes are shown only when they are created. If the printed code is lost or damaged, create a new one here.",
            "Ammaan awgeed, koodhadhka QR waxaa la muujiyaa oo keliya marka la abuuro. Haddii koodhka la daabacay lumo ama dhaawacmo, halkan ka abuur mid cusub."
        )));
        const reissue = button(localText("Create a new QR code", "Abuur koodh QR cusub"), "button button-secondary");
        reissue.id = "reissueQrButton";
        reissue.addEventListener("click", async () => {
            const confirmed = await confirmDialog({
                title: localText("Create a new QR code?", "Ma abuuraysaa koodh QR cusub?"),
                message: localText(
                    `The current QR code for ${reference} stops working immediately, including any printed copies. Only the new code will verify this warranty.`,
                    `Koodhka QR ee hadda ee ${reference} isla markiiba wuu joogsanayaa, oo ay ku jiraan nuqullada la daabacay. Koodhka cusub oo keliya ayaa xaqiijin doona dammaanaddan.`
                ),
                confirmLabel: localText("Create new code", "Abuur koodh cusub"),
                danger: true
            });
            if (!confirmed) return;
            setBusy(reissue, true, localText("Creating…", "Waa la abuurayaa…"));
            try {
                const response = await apiRequest(`/warranties/${warranty.id}/qr-token`, { method: "POST", body: {} });
                reissue.remove();
                intro.querySelector("p")?.remove();
                section.append(createQrPanel({
                    verificationUrl: response.data.qr?.verificationUrl,
                    token: response.data.qr?.opaqueToken,
                    reference,
                    heading: localText("New verification QR code", "Koodhka QR ee xaqiijinta cusub")
                }));
                showToast(localText("New QR code created. The previous code no longer works.", "Koodh QR cusub ayaa la abuuray. Koodhkii hore mar dambe ma shaqaynayo."));
            } catch (error) {
                appendError(intro, error);
                setBusy(reissue, false);
            }
        });
        intro.append(reissue);
    } else {
        intro.append(node("p", "muted", localText(
            "Anyone holding the printed QR code can confirm this warranty on the public verification page. New codes are issued by store staff or the customer.",
            "Qof kasta oo haysta koodhka QR ee la daabacay wuxuu ku xaqiijin karaa dammaanaddan bogga xaqiijinta guud. Koodhadhka cusub waxaa bixiya shaqaalaha dukaanka ama macmiilka."
        )));
    }
    section.append(intro);
    return section;
}

function warrantyCard(content, warranty, user) {
    const certificate = createCard("");
    certificate.classList.add("warranty-certificate", `is-${warranty.status}`);
    const brand = node("div", "certificate-brand");
    const logo = node("img");
    logo.src = "assets/images/brand-mark.svg";
    logo.alt = "";
    logo.width = 36;
    logo.height = 36;
    brand.append(logo, node("strong", "", "Dammaanad"), node("span", "certificate-label", localText("Digital warranty card", "Kaarka dammaanadda dijitaalka ah")));

    const hero = node("div", "certificate-hero");
    const heroCopy = node("div", "certificate-hero-copy");
    const referenceRow = node("p", "certificate-number");
    referenceRow.append(node("span", "certificate-number-label", localText("Warranty reference", "Tixraaca dammaanadda")), copyableIdentifier(referenceNumber("warranty", warranty.id), localText("warranty reference", "tixraaca dammaanadda")));
    heroCopy.append(
        referenceRow,
        node("h3", "certificate-product", productName(warranty)),
        node("p", "muted certificate-category", [warranty.category, warranty.sku].filter(Boolean).join(" · "))
    );
    const statusWrap = node("div", "certificate-status");
    statusWrap.append(statusBadge(warranty.status), node("span", "muted", coverageSummary(warranty)));
    heroCopy.append(statusWrap);
    heroCopy.append(coverageStrip(warranty));
    hero.append(productImage(warranty, "lg"), heroCopy);

    const entries = [];
    if (user.role !== "customer") entries.push([localText("Customer", "Macmiil"), warranty.customerName]);
    entries.push(
        [localText("Serial number", "Lambarka taxanaha"), warranty.serialNumber ? node("span", "identifier", warranty.serialNumber) : null],
        ["IMEI", warranty.imei ? node("span", "identifier", formatImei(warranty.imei)) : null],
        [localText("Purchase date", "Taariikhda iibsiga"), formatDate(warranty.purchaseDate)],
        [localText("Coverage starts", "Dammaanaddu waxay bilaabataa"), formatDate(warranty.coverageStart)],
        [localText("Coverage period", "Muddada daboolista"), localText(countText(warranty.coverageDurationDays, "day", "days"), countText(warranty.coverageDurationDays, "maalin", "maalmood"))],
        [localText("Expires", "Wuxuu dhacayaa"), formatDate(warranty.expiresOn)],
        [localText("Receipt reference", "Tixraaca rasiidka"), warranty.receiptReference]
    );
    if (warranty.revokedAt) entries.push([localText("Revoked on", "La buriyey"), formatDateTime(warranty.revokedAt)]);
    certificate.append(brand, hero, detailGrid(entries));
    const history = transferHistory(warranty, user);
    if (history) certificate.append(history);
    certificate.append(qrSection(warranty, user));
    certificate.append(node("p", "certificate-footnote", localText(
        "Verify this warranty at any time by scanning its QR code. Verification shows only the warranty status and expiry date.",
        "Xaqiiji dammaanaddan wakhti kasta adiga oo baaraya koodhkeeda QR. Xaqiijintu waxay muujisaa oo keliya xaaladda dammaanadda iyo taariikhda dhicitaanka."
    )));

    const actionRow = node("div", "module-actions no-print");
    const print = button(localText("Print or save as PDF", "Daabac ama u kaydi PDF ahaan"), "button button-primary");
    print.prepend(buildIcon("printer"));
    print.addEventListener("click", () => printElement(certificate));
    actionRow.append(print);
    // Claims are submitted by the owning customer or by staff (docs/ROLE_PERMISSIONS.md).
    if (warranty.status === "active" && ["customer", "staff"].includes(user.role)) {
        const claimModule = user.role === "customer" ? "submit-claim" : "claims";
        actionRow.append(link(`${route(claimModule)}&new=1&warranty=${encodeURIComponent(warranty.id)}`, localText("Submit a claim", "Gudbi codsi"), "button button-secondary"));
    }
    if (user.role !== "customer") {
        actionRow.append(link(`${route("claims")}&warranty=${encodeURIComponent(warranty.id)}`, localText("Claims for this warranty", "Codsiyada dammaanaddan"), "button button-secondary"));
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
                content.replaceChildren();
                await renderWarrantyDetails(content, warranty.id, user);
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
    const loading = loadingState(localText("Loading warranty…", "Dammaanadda waa la soo rarayaa…"));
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

/* ----------------------------------------------------- guided registration */

function todayIso() {
    const now = new Date();
    const offset = now.getTimezoneOffset() * 60000;
    return new Date(now.getTime() - offset).toISOString().slice(0, 10);
}

function addDays(iso, days) {
    const [year, month, day] = iso.split("-").map(Number);
    const date = new Date(Date.UTC(year, month - 1, day + Number(days)));
    return date.toISOString().slice(0, 10);
}

const wizardSteps = [
    ["Customer", "Macmiil"],
    ["Product", "Alaab"],
    ["Unit", "Qalab"],
    ["Coverage", "Daboolis"],
    ["Review", "Dib u eeg"]
];

function stepIndicator(current, onJump = null) {
    const list = node("ol", "wizard-steps");
    list.setAttribute("aria-label", localText("Registration steps", "Tallaabooyinka diiwaangelinta"));
    wizardSteps.forEach(([english, somali], index) => {
        const item = node("li", `wizard-step${index < current ? " is-done" : ""}${index === current ? " is-current" : ""}`);
        if (index === current) item.setAttribute("aria-current", "step");
        const label = localText(english, somali);
        const content = [node("span", "wizard-step-number", index < current ? "✓" : String(index + 1)), node("span", "wizard-step-label", label)];
        if (index < current && onJump) {
            // Completed steps can be reopened; later steps stay locked until reached.
            const jump = node("button", "wizard-step-button", content);
            jump.type = "button";
            jump.setAttribute("aria-label", localText(`Go back to step ${index + 1}: ${label}`, `Ku noqo tallaabada ${index + 1}: ${label}`));
            jump.addEventListener("click", () => onJump(index));
            item.append(jump);
            list.append(item);
            return;
        }
        item.append(...content);
        list.append(item);
    });
    return list;
}

/** Inline unit registration (staff and managers) used inside the wizard. */
function inlineItemForm(product, onCreated) {
    const wrapper = node("details", "inline-item-form");
    wrapper.append(node("summary", "", localText("The unit is not listed — register it now", "Qalabku kuma jiro liiska — hadda diiwaangeli")));
    const serial = createField({ label: localText("Serial number", "Lambarka taxanaha"), name: "newSerialNumber", maxLength: 100, autocomplete: "off" });
    const imei = createField({
        label: "IMEI",
        name: "newImei",
        maxLength: 15,
        inputMode: "numeric",
        autocomplete: "off",
        placeholder: "356789012345678",
        help: localText("15 digits. Dial *#06# on the phone to display it.", "15 lambar. Taleefanka ku garaac *#06# si uu u muuqdo.")
    });
    imei.control.addEventListener("input", () => {
        const digits = imei.control.value.replace(/\D/g, "").slice(0, 15);
        if (digits !== imei.control.value) imei.control.value = digits;
    });
    const error = node("div", "form-error-slot");
    const save = button(localText("Register unit", "Diiwaangeli qalabka"), "button button-secondary");
    save.addEventListener("click", async () => {
        error.replaceChildren();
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
        setBusy(save, true);
        try {
            const response = await apiRequest(`/products/${product.id}/items`, { method: "POST", body: { serialNumber: serialValue || null, imei: imeiValue || null } });
            serial.control.value = "";
            imei.control.value = "";
            wrapper.open = false;
            showToast(localText("Unit registered.", "Qalabka waa la diiwaangeliyey."));
            onCreated({ ...response.data, brand: product.brand, model: product.model, sku: product.sku, category: product.category, availability: "in_stock" });
        } catch (requestError) {
            appendError(error, requestError);
        } finally {
            setBusy(save, false);
        }
    });
    wrapper.append(formGrid(serial, imei), error, save);
    return wrapper;
}

function registrationSuccess(data, state, onAnother) {
    const card = createCard(localText("Warranty registered", "Dammaanadda waa la diiwaangeliyey"));
    card.classList.add("registration-result");
    card.setAttribute("tabindex", "-1");
    const reference = referenceNumber("warranty", data.id);
    card.append(
        node("p", "inline-success", localText(
            `${reference} is now registered for ${state.customer.fullName}.`,
            `${reference} hadda waxaa loo diiwaangeliyey ${state.customer.fullName}.`
        )),
        detailGrid([
            [localText("Product", "Alaab"), productName(state.product)],
            [localText("Unit", "Qalab"), itemDescription(state.item)],
            [localText("Status", "Xaalad"), statusBadge(data.status)],
            [localText("Coverage starts", "Dammaanaddu waxay bilaabataa"), formatDate(data.coverageStart)],
            [localText("Expires", "Wuxuu dhacayaa"), formatDate(data.expiresOn)]
        ])
    );
    if (data.qr) {
        card.append(createQrPanel({ verificationUrl: data.qr.verificationUrl, token: data.qr.opaqueToken, reference }));
    }
    const actions = node("div", "module-actions no-print");
    const another = button(localText("Register another warranty", "Diiwaangeli dammaanad kale"));
    another.addEventListener("click", onAnother);
    actions.append(link(route("warranty-lookup", data.id), localText("Open digital warranty card", "Fur kaarka dammaanadda dijitaalka ah"), "button button-primary"), another);
    card.append(actions);
    return card;
}

async function renderWarrantyRegistration(content, user) {
    const params = new URLSearchParams(window.location.search);
    const state = { step: 0, customer: null, product: null, item: null, coverage: null };
    const shell = createCard(localText("Register a warranty", "Diiwaangeli dammaanad"), localText(
        "Follow the steps: choose the customer, the product and the exact unit sold, set the coverage, then confirm.",
        "Raac tallaabooyinka: dooro macmiilka, alaabta iyo qalabka saxda ah ee la iibiyey, deji daboolista, kadibna xaqiiji."
    ));
    shell.id = "warrantyWizard";
    const steps = node("div", "wizard-indicator");
    const body = node("div", "wizard-body");
    const summary = node("aside", "wizard-summary");
    summary.setAttribute("aria-label", localText("Warranty summary", "Soo koobidda dammaanadda"));
    const layout = node("div", "wizard-layout");
    layout.append(body, summary);
    shell.append(steps, layout);
    content.append(shell);

    // Prefill from links such as a customer record (&customer=) or a product unit (&item=).
    const presetCustomer = params.get("customer");
    const presetItem = params.get("item");
    try {
        if (presetCustomer && /^\d+$/.test(presetCustomer)) state.customer = await fetchData(`/customers/${presetCustomer}`);
        if (presetItem && /^\d+$/.test(presetItem)) {
            const item = await fetchData(`/product-items/${presetItem}`);
            if (item.eligibility?.warrantyRegistration) {
                state.item = item;
                state.product = { id: item.productId, sku: item.sku, brand: item.brand, model: item.model, category: item.category };
            }
        }
    } catch {
        // Fall back to choosing manually.
    }
    if (state.customer) state.step = state.item ? 3 : 1;

    const navRow = (onBack, nextLabel, onNext) => {
        const row = node("div", "module-actions wizard-actions");
        if (onBack) {
            const back = button(localText("Back", "Dib u noqo"));
            back.addEventListener("click", onBack);
            row.append(back);
        }
        if (onNext) {
            const next = button(nextLabel, "button button-primary");
            next.addEventListener("click", () => onNext(next));
            row.append(next);
            return { row, next };
        }
        return { row };
    };
    const go = (step) => {
        state.step = step;
        render();
        body.querySelector("input, button")?.focus({ preventScroll: true });
        shell.scrollIntoView({ block: "start", behavior: "smooth" });
    };

    // What has been chosen so far. Nothing is saved until the last step is confirmed.
    const renderSummary = (draft = null) => {
        const pending = localText("Not chosen yet", "Weli lama dooran");
        const header = node("div", "wizard-summary-header");
        header.append(node("span", "wizard-summary-eyebrow", localText("Warranty summary", "Soo koobidda dammaanadda")), node("span", "wizard-summary-draft", localText("Not registered yet", "Weli lama diiwaangelin")));
        const productRow = node("div", "wizard-summary-product");
        if (state.product) {
            productRow.append(productImage(state.product, "sm"));
            const copy = node("div");
            copy.append(node("strong", "", productName(state.product)), node("small", "muted", state.item ? itemDescription(state.item) : localText("Unit not chosen yet", "Qalabka weli lama dooran")));
            productRow.append(copy);
        } else {
            productRow.append(node("p", "muted", localText("Choose the customer and the product to see the warranty here.", "Dooro macmiilka iyo alaabta si aad dammaanadda halkan ugu aragto.")));
        }
        const c = draft ?? state.coverage;
        const rows = node("dl", "wizard-summary-list");
        const add = (term, value) => {
            const item = node("div", value ? "" : "is-pending");
            item.append(node("dt", "", term), node("dd", "", value || pending));
            rows.append(item);
        };
        add(localText("Customer", "Macmiil"), state.customer?.fullName);
        add(localText("Coverage starts", "Dammaanaddu waxay bilaabataa"), c ? formatDate(c.coverageStart) : null);
        add(localText("Coverage ends", "Dammaanaddu waxay dhammaanaysaa"), c ? formatDate(addDays(c.coverageStart, c.coverageDurationDays)) : null);
        summary.replaceChildren(header, productRow, rows);
    };

    const render = () => {
        steps.replaceChildren(
            stepIndicator(state.step, (index) => go(index)),
            node("p", "wizard-step-count", localText(`Step ${state.step + 1} of ${wizardSteps.length}`, `Tallaabada ${state.step + 1} ee ${wizardSteps.length}`))
        );
        renderSummary();
        body.replaceChildren();
        if (state.step === 0) {
            const picker = customerPicker({
                legend: localText("Who bought the product?", "Yaa iibsaday alaabta?"),
                help: localText("Search the customer directory. New customer? Register them first.", "Raadi hagaha macaamiisha. Macmiil cusub? Marka hore diiwaangeli.")
            });
            if (state.customer) picker.select(state.customer);
            const add = link(`${route("customers")}&new=1`, localText("Register a new customer", "Diiwaangeli macmiil cusub"));
            const { row } = navRow(null, localText("Continue", "Sii wad"), () => {
                if (!picker.validate(localText("Choose the customer.", "Dooro macmiilka."))) return;
                state.customer = picker.value;
                go(1);
            });
            const addRow = node("p", "field-help");
            addRow.append(add);
            body.append(picker.element, addRow, row);
        } else if (state.step === 1) {
            const picker = productPicker({ legend: localText("Which product was sold?", "Alaabtee ayaa la iibiyey?") });
            if (state.product) picker.select(state.product);
            const { row } = navRow(() => go(0), localText("Continue", "Sii wad"), () => {
                if (!picker.validate(localText("Choose the product.", "Dooro alaabta."))) return;
                if (state.product?.id !== picker.value.id) state.item = null;
                state.product = picker.value;
                go(2);
            });
            body.append(picker.element, row);
        } else if (state.step === 2) {
            const picker = itemPicker({
                productId: state.product.id,
                availability: "eligible_for_warranty",
                legend: localText(`Which ${productName(state.product)} unit?`, `Qalabkee ${productName(state.product)}?`),
                emptyText: localText("No unit of this product is available for a new warranty. Register the unit below.", "Qalab alaabtan ah oo diyaar u ah dammaanad cusub ma jiro. Hoos ka diiwaangeli qalabka.")
            });
            if (state.item) picker.select(state.item);
            const help = node("p", "field-help", localText(
                "Only units without a current warranty are listed. Units issued as replacements already carry a warranty.",
                "Waxaa la muujiyaa oo keliya qalabka aan haysan dammaanad hadda socota. Qalabka loo bixiyey beddel ahaan horey ayay dammaanad u leeyihiin."
            ));
            const inline = registrationRoles.includes(user.role)
                ? inlineItemForm(state.product, (item) => {
                    picker.select(item);
                    void picker.reload("");
                })
                : null;
            const { row } = navRow(() => go(1), localText("Continue", "Sii wad"), () => {
                if (!picker.validate(localText("Choose the unit that was sold.", "Dooro qalabka la iibiyey."))) return;
                state.item = picker.value;
                go(3);
            });
            body.append(picker.element, help);
            if (inline) body.append(inline);
            body.append(row);
        } else if (state.step === 3) {
            const saved = state.coverage ?? { purchaseDate: todayIso(), coverageStart: todayIso(), coverageDurationDays: "365", receiptReference: "" };
            const purchaseDate = createField({ label: localText("Purchase date", "Taariikhda iibsiga"), name: "purchaseDate", type: "date", value: saved.purchaseDate, max: todayIso() });
            const coverageStart = createField({ label: localText("Coverage start date", "Taariikhda bilowga daboolista"), name: "coverageStart", type: "date", required: true, value: saved.coverageStart });
            const duration = createField({
                label: localText("Coverage period", "Muddada daboolista"),
                name: "coverageDurationDays",
                options: [
                    { value: "90", label: localText("90 days", "90 maalmood") },
                    { value: "180", label: localText("6 months (180 days)", "6 bilood (180 maalmood)") },
                    { value: "365", label: localText("1 year (365 days)", "1 sano (365 maalmood)") },
                    { value: "730", label: localText("2 years (730 days)", "2 sano (730 maalmood)") },
                    { value: "custom", label: localText("Other number of days", "Tiro maalmood oo kale") }
                ],
                required: true
            });
            duration.control.querySelector('option[value=""]')?.remove();
            const customDays = createField({ label: localText("Number of days", "Tirada maalmaha"), name: "customDays", type: "number", min: 1, max: 65535, inputMode: "numeric" });
            const preset = ["90", "180", "365", "730"].includes(String(saved.coverageDurationDays));
            duration.control.value = preset ? String(saved.coverageDurationDays) : "custom";
            customDays.control.value = preset ? "" : String(saved.coverageDurationDays);
            customDays.wrapper.hidden = preset;
            const receipt = createField({ label: localText("Receipt number (optional)", "Lambarka rasiidka (ikhtiyaari)"), name: "receiptReference", maxLength: 120, value: saved.receiptReference });
            const expiry = node("p", "coverage-preview");
            expiry.setAttribute("aria-live", "polite");
            const days = () => duration.control.value === "custom" ? Number(customDays.control.value) : Number(duration.control.value);
            const updatePreview = () => {
                const total = days();
                const valid = coverageStart.control.value && Number.isInteger(total) && total > 0 && total <= 65535;
                expiry.textContent = valid
                    ? localText(`Coverage will end on ${formatDate(addDays(coverageStart.control.value, total))}.`, `Dammaanaddu waxay dhammaanaysaa ${formatDate(addDays(coverageStart.control.value, total))}.`)
                    : "";
                // Keep the summary in step with the form while it is being filled in.
                renderSummary(valid ? { coverageStart: coverageStart.control.value, coverageDurationDays: total } : null);
            };
            duration.control.addEventListener("change", () => {
                customDays.wrapper.hidden = duration.control.value !== "custom";
                customDays.control.required = duration.control.value === "custom";
                updatePreview();
            });
            customDays.control.required = !preset;
            [coverageStart.control, customDays.control].forEach((control) => control.addEventListener("input", updatePreview));
            updatePreview();
            const form = node("form", "module-form");
            form.id = "warrantyCoverageForm";
            form.append(formGrid(purchaseDate, coverageStart, duration, customDays, receipt), expiry);
            const error = node("div", "form-error-slot");
            const { row } = navRow(() => go(2), localText("Review", "Dib u eeg"), () => form.requestSubmit());
            form.addEventListener("submit", (event) => {
                event.preventDefault();
                error.replaceChildren();
                coverageStart.control.setCustomValidity(
                    purchaseDate.control.value && coverageStart.control.value && coverageStart.control.value < purchaseDate.control.value
                        ? localText("Coverage cannot start before the purchase date.", "Dammaanaddu ma bilaabmi karto ka hor taariikhda iibsiga.")
                        : ""
                );
                if (!form.reportValidity()) return;
                const total = days();
                if (!Number.isInteger(total) || total < 1 || total > 65535) {
                    appendInlineError(error, localText("Enter a coverage period between 1 and 65,535 days.", "Geli muddo daboolis ah oo u dhexeysa 1 iyo 65,535 maalmood."));
                    return;
                }
                state.coverage = {
                    purchaseDate: purchaseDate.control.value,
                    coverageStart: coverageStart.control.value,
                    coverageDurationDays: total,
                    receiptReference: receipt.control.value.trim()
                };
                go(4);
            });
            body.append(form, error, row);
        } else {
            const c = state.coverage;
            const review = node("div", "wizard-review");
            const productBox = node("div", "wizard-review-product");
            productBox.append(productImage(state.product, "md"));
            const productCopy = node("div");
            productCopy.append(node("strong", "", productName(state.product)), node("p", "muted", itemDescription(state.item)));
            productBox.append(productCopy);
            review.append(productBox, detailGrid([
                [localText("Customer", "Macmiil"), state.customer.fullName],
                [localText("Contact", "Xiriir"), [state.customer.phone, state.customer.email].filter(Boolean).join(" · ")],
                [localText("Purchase date", "Taariikhda iibsiga"), c.purchaseDate ? formatDate(c.purchaseDate) : null],
                [localText("Coverage starts", "Dammaanaddu waxay bilaabataa"), formatDate(c.coverageStart)],
                [localText("Coverage period", "Muddada daboolista"), localText(countText(c.coverageDurationDays, "day", "days"), countText(c.coverageDurationDays, "maalin", "maalmood"))],
                [localText("Coverage ends", "Dammaanaddu waxay dhammaanaysaa"), formatDate(addDays(c.coverageStart, c.coverageDurationDays))],
                [localText("Receipt number", "Lambarka rasiidka"), c.receiptReference]
            ]));
            const error = node("div", "form-error-slot");
            let submitting = false;
            const { row, next } = navRow(() => go(3), localText("Confirm and register", "Xaqiiji oo diiwaangeli"), async (submit) => {
                if (submitting) return;
                submitting = true;
                error.replaceChildren();
                setBusy(submit, true, localText("Registering…", "Waa la diiwaangelinayaa…"));
                row.querySelectorAll("button").forEach((control) => { control.disabled = true; });
                try {
                    const response = await apiRequest("/warranties", {
                        method: "POST",
                        body: {
                            customerId: Number(state.customer.id),
                            productItemId: Number(state.item.id),
                            purchaseDate: c.purchaseDate || null,
                            coverageStart: c.coverageStart,
                            coverageDurationDays: Number(c.coverageDurationDays),
                            receiptReference: c.receiptReference || null
                        }
                    });
                    steps.replaceChildren();
                    const success = registrationSuccess(response.data, state, () => {
                        Object.assign(state, { step: 0, customer: null, product: null, item: null, coverage: null });
                        shell.hidden = false;
                        success.remove();
                        render();
                    });
                    shell.hidden = true;
                    content.append(success);
                    success.focus({ preventScroll: true });
                    success.scrollIntoView({ block: "start", behavior: "smooth" });
                } catch (requestError) {
                    appendError(error, requestError);
                    row.querySelectorAll("button").forEach((control) => { control.disabled = false; });
                    setBusy(submit, false);
                    submitting = false;
                }
            });
            next.classList.add("wizard-confirm");
            body.append(review, error, row);
        }
    };
    render();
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
        await renderWarrantyRegistration(content, user);
    } else if (id) {
        await renderWarrantyDetails(content, id, user);
    } else {
        await renderWarrantyList(content, module, user);
    }
}

/* ----------------------------------------------------------- verification */

function qrResult(container, data) {
    container.replaceChildren();
    const active = data.warrantyStatus === "active";
    const result = createCard("");
    result.classList.add("verification-result", active ? "is-valid" : "is-invalid");
    const heading = node("div", "verification-result-heading");
    heading.append(
        buildIcon(active ? "shield-check" : "alert"),
        node("h2", "module-card-title", active
            ? localText("Valid warranty", "Dammaanad sax ah")
            : localText("Warranty not active", "Dammaanadda ma shaqaynayso")),
        statusBadge(data.warrantyStatus)
    );
    // Phase 5D: say what the status means for the person holding the card.
    const explanation = {
        active: localText(`This warranty is valid until ${formatDate(data.expiresOn)}.`, `Dammaanaddan way shaqaynaysaa ilaa ${formatDate(data.expiresOn)}.`),
        expired: localText(`This warranty ended on ${formatDate(data.expiresOn)}. Repairs are no longer covered by it.`, `Dammaanaddan waxay dhammaatay ${formatDate(data.expiresOn)}. Dayactirka hadda kuma jiro.`),
        transferred: localText("This product was replaced under warranty. The remaining coverage continues on the replacement product, which has its own card and code.", "Alaabtan waxaa lagu beddelay dammaanadda. Dammaanadda haray waxay ku socotaa alaabta beddelka ah, oo leh kaar iyo koodh u gaar ah.")
    }[data.warrantyStatus] ?? "";
    const facts = [[localText("Warranty status", "Xaaladda dammaanadda"), statusBadge(data.warrantyStatus)]];
    if (data.expiresOn) {
        facts.push([data.warrantyStatus === "expired" ? localText("Coverage ended", "Dammaanaddu waxay dhammaatay") : localText("Coverage until", "Dammaanaddu waxay socotaa ilaa"), formatDate(data.expiresOn)]);
    }
    result.append(
        heading,
        ...(explanation ? [node("p", "verification-explanation", explanation)] : []),
        // Without a date the grid would only repeat the heading's status badge.
        ...(data.expiresOn ? [detailGrid(facts)] : []),
        node("p", "muted", localText(
            "For privacy, verification does not show the owner's name, contact details or device identifiers.",
            "Asturnaanta awgeed, xaqiijintu ma muujiso magaca milkiilaha, xogta xiriirka ama aqoonsiga qalabka."
        ))
    );
    container.append(result);
}

const cameraMessages = {
    preparing: ["Preparing the scanner…", "Baaraha waa la diyaarinayaa…"],
    requesting: ["Waiting for camera permission… Allow access when your browser asks.", "Waxaa la sugayaa oggolaanshaha kamaradda… Oggolow marka browser-ku ku weydiiyo."],
    scanning: ["Point the camera at the warranty QR code.", "Kamaradda u jeedi koodhka QR ee dammaanadda."],
    timeout: ["The camera did not start. Check the permission prompt, then try again.", "Kamaraddu ma bilaabmin. Hubi codsiga oggolaanshaha, kadibna mar kale isku day."],
    denied: ["Camera access was blocked. Allow camera access in your browser settings, upload a photo, or type the code instead.", "Gelitaanka kamaradda waa la xannibay. U oggolow kamaradda dejinta browser-ka, soo geli sawir, ama qor koodhka."],
    "not-found": ["No camera was found on this device. Upload a photo of the QR code or type the code instead.", "Qalabkan kamarad laguma helin. Soo geli sawirka koodhka QR ama qor koodhka."],
    busy: ["The camera is being used by another app or was disconnected. Close other camera apps and try again.", "Kamaradda waxaa isticmaalaya barnaamij kale ama way go'day. Xir barnaamijyada kale oo mar kale isku day."],
    insecure: ["Browsers allow the camera only on secure pages (https:// addresses, or localhost on this computer). Upload a photo of the QR code or type the code instead.", "Browser-yadu waxay oggol yihiin kamaradda oo keliya bogag ammaan ah (ciwaannada https://, ama localhost kombiyuutarkan). Soo geli sawirka koodhka QR ama qor koodhka."],
    unsupported: ["Camera scanning is not available in this browser. Upload a photo of the QR code or type the code printed beneath it.", "Baaritaanka kamaraddu kuma shaqeeyo browser-kan. Soo geli sawirka koodhka QR ama qor koodhka ku qoran hoostiisa."],
    error: ["The camera could not be started. Try again, upload a photo, or type the code instead.", "Kamaradda lama bilaabi karin. Mar kale isku day, soo geli sawir, ama qor koodhka."],
    paused: ["The camera was paused while the page was hidden.", "Kamaradda waa la hakiyey intii boggu qarsoonaa."],
    stopped: ["The camera is off.", "Kamaraddu waa demsan tahay."]
};

function buildQrForm(root, publicMode) {
    root.replaceChildren();
    const card = createCard(localText("Verify a warranty", "Hubi dammaanadda"), localText(
        "Scan the QR code on the warranty card, upload a photo of it, or type the verification code printed beneath it.",
        "Baar koodhka QR ee kaarka dammaanadda, soo geli sawirkiisa, ama qor koodhka xaqiijinta ee ku qoran hoostiisa."
    ));
    const form = node("form", "module-form qr-token-form");
    form.id = "qrVerificationForm";
    const token = createField({
        label: localText("Verification code", "Koodhka xaqiijinta"),
        name: "opaqueToken",
        required: true,
        maxLength: 400,
        autocomplete: "off",
        placeholder: localText("64-character code or verification link", "Koodh 64 xaraf ah ama xiriirka xaqiijinta")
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

    const cameraPanel = createCard(localText("Scan the QR code", "Baar koodhka QR"));
    const support = scannerSupport();
    const cameraMessage = node("p", "camera-message muted");
    cameraMessage.setAttribute("role", "status");
    // Phase 5D: say what happens before the browser asks for the camera.
    const cameraPrivacy = node("p", "field-help qr-camera-privacy", localText(
        "Your browser will ask to use the camera. The picture is read on this device only: nothing is recorded or uploaded.",
        "Browser-kaagu wuxuu ku weydiin doonaa inuu isticmaalo kamaradda. Sawirka waxaa lagu akhriyaa qalabkan oo keliya: waxba lama duubo lamana diro."
    ));
    // On an http:// address (for example a phone on the same Wi-Fi) browsers
    // block the camera. When the administrator has configured an https
    // address, offer it; never redirect automatically (no redirect loops).
    const secureLink = node("p", "qr-secure-link");
    secureLink.hidden = true;
    const publicUrl = String(window.DAMMAANAD_CONFIG?.publicUrl ?? "");
    if (!support.secureContext && publicUrl.startsWith("https://") && window.location.protocol === "http:") {
        const target = new URL(`${publicUrl.replace(/\/+$/, "")}/web/`);
        target.search = window.location.search;
        target.hash = window.location.hash;
        const anchor = node("a", "button button-primary", localText("Open the secure (https) address", "Fur ciwaanka ammaanka ah (https)"));
        anchor.href = target.href;
        secureLink.append(anchor);
        secureLink.hidden = false;
    }
    const startCamera = button(localText("Start camera", "Bilow kamaradda"), "button button-secondary");
    startCamera.prepend(buildIcon("camera"));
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
    // Viewfinder: the live preview with corner guides and a gentle scan line.
    const viewfinder = node("div", "qr-viewfinder");
    viewfinder.hidden = true;
    const guide = node("div", "qr-viewfinder-guide");
    guide.setAttribute("aria-hidden", "true");
    guide.append(node("span", "qr-corner qr-corner-tl"), node("span", "qr-corner qr-corner-tr"), node("span", "qr-corner qr-corner-bl"), node("span", "qr-corner qr-corner-br"), node("span", "qr-scanline"));
    viewfinder.append(video, guide);
    const cameraChoice = createField({ label: localText("Camera", "Kamarad"), name: "cameraDevice", options: [] });
    cameraChoice.control.querySelector('option[value=""]')?.remove();
    cameraChoice.wrapper.hidden = true;
    cameraChoice.wrapper.classList.add("qr-camera-choice");
    const cameraControls = node("div", "module-actions");
    cameraControls.append(startCamera, retryCamera, stopCamera);
    const tips = node("ul", "qr-tips");
    for (const tip of [
        localText("Hold the code inside the frame, about 15–25 cm away.", "Koodhka ku hay gudaha qolka, qiyaastii 15–25 sm u jirta."),
        localText("Use good light and avoid glare on glossy cards.", "Isticmaal iftiin fiican oo ka fogee dhalaalka kaararka siman."),
        localText("Scanning stops automatically when the code is read.", "Baaritaanku si toos ah ayuu u istaagaa marka koodhka la akhriyo.")
    ]) tips.append(node("li", "", tip));

    const upload = node("div", "qr-upload");
    const uploadLabel = node("label", "button button-secondary qr-upload-button");
    const fileInput = node("input");
    fileInput.type = "file";
    fileInput.accept = "image/*";
    fileInput.className = "sr-only";
    fileInput.id = "qrImageInput";
    uploadLabel.htmlFor = fileInput.id;
    uploadLabel.append(buildIcon("qr"), document.createTextNode(localText("Upload a photo of the QR code", "Soo geli sawirka koodhka QR")));
    const uploadMessage = node("p", "field-help");
    uploadMessage.setAttribute("aria-live", "polite");
    upload.append(fileInput, uploadLabel, uploadMessage);
    cameraPanel.append(cameraMessage, secureLink, cameraPrivacy, cameraControls, cameraChoice.wrapper, viewfinder, tips, node("p", "qr-or", localText("or", "ama")), upload);
    const body = node("div", "qr-layout");
    body.append(card, cameraPanel);
    root.append(body);

    // Phase 5E: the most recent code always wins. Each check gets a sequence
    // number and its own AbortController; starting a new check cancels the
    // previous request, and an answer that arrives for an older code is
    // ignored, so a slow first answer can never replace the result of a
    // newer code (for example a second verification link opened in this tab).
    let verifySequence = 0;
    let verifyController = null;
    const verify = async (rawValue) => {
        const sequence = ++verifySequence;
        verifyController?.abort();
        verifyController = null;
        error.replaceChildren();
        verificationResult.replaceChildren();
        const value = extractVerificationToken(rawValue);
        if (!value) {
            setBusy(submit, false);
            appendInlineError(error, localText(
                "This is not a valid verification code. Check that all 64 characters were entered.",
                "Kani ma aha koodh xaqiijin oo sax ah. Hubi in dhammaan 64-ta xaraf la geliyey."
            ));
            return;
        }
        const controller = new AbortController();
        verifyController = controller;
        setBusy(submit, true, localText("Verifying…", "Waa la hubinayaa…"));
        try {
            const response = await apiRequest("/verification/qr", {
                method: "POST",
                body: { opaqueToken: value },
                csrf: false,
                authRequired: false,
                signal: controller.signal
            });
            if (sequence !== verifySequence) return;
            qrResult(verificationResult, response.data);
            verificationResult.scrollIntoView({ block: "nearest", behavior: "smooth" });
        } catch (requestError) {
            if (sequence !== verifySequence || controller.signal.aborted) return;
            appendError(error, requestError);
        } finally {
            if (sequence === verifySequence) {
                verifyController = null;
                setBusy(submit, false);
            }
        }
    };

    const setCameraState = (status) => {
        const [english, somali] = cameraMessages[status] ?? cameraMessages.error;
        cameraMessage.textContent = localText(english, somali);
        const active = status === "preparing" || status === "requesting" || status === "scanning";
        cameraPrivacy.hidden = status === "scanning" || !support.secureContext || !support.camera || !support.decoder;
        const failed = ["timeout", "denied", "busy", "error", "paused"].includes(status);
        startCamera.hidden = active || failed;
        startCamera.disabled = active;
        retryCamera.hidden = !failed;
        stopCamera.hidden = !active;
        viewfinder.hidden = !active;
        tips.hidden = !active && status !== "stopped";
        if (!active) cameraChoice.wrapper.hidden = true;
        cameraPanel.dataset.cameraState = status;
        if (status === "scanning") void offerCameraChoice();
    };
    // After permission is granted, offer a camera choice when there is more than one.
    let preferredCamera = "";
    const offerCameraChoice = async () => {
        const cameras = await listCameras();
        if (cameras.length < 2) return;
        const current = scanner.currentDeviceId() || preferredCamera;
        cameraChoice.control.replaceChildren(...cameras.map((camera) => {
            const option = node("option", "", camera.label);
            option.value = camera.id;
            option.selected = camera.id === current;
            return option;
        }));
        cameraChoice.wrapper.hidden = false;
    };
    cameraChoice.control.addEventListener("change", () => {
        preferredCamera = cameraChoice.control.value;
        void scanner.start(preferredCamera);
    });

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
    startCamera.addEventListener("click", () => void scanner.start(preferredCamera));
    retryCamera.addEventListener("click", () => void scanner.start(preferredCamera));
    stopCamera.addEventListener("click", () => scanner.stop());
    fileInput.addEventListener("change", async () => {
        const file = fileInput.files?.[0];
        fileInput.value = "";
        if (!file) return;
        scanner.stop();
        uploadMessage.textContent = localText("Reading the image…", "Sawirka waa la akhrinayaa…");
        try {
            const { raw, token: found } = await decodeImageFile(file);
            if (!raw) {
                uploadMessage.textContent = localText("No QR code was found in this image. Use a sharper, well-lit photo, or type the code.", "Sawirkan koodh QR laguma helin. Isticmaal sawir cad oo iftiin leh, ama qor koodhka.");
                return;
            }
            if (!found) {
                uploadMessage.textContent = localText("This QR code is not a Dammaanad warranty code.", "Koodhkan QR ma aha koodh dammaanad Dammaanad.");
                return;
            }
            uploadMessage.textContent = localText("QR code read.", "Koodhka QR waa la akhriyey.");
            token.control.value = formatLongCode(found);
            void verify(found);
        } catch {
            uploadMessage.textContent = localText("This file could not be read as an image.", "Faylkan looma akhrin karo sawir ahaan.");
        }
    });
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (!form.reportValidity()) return;
        scanner.stop();
        void verify(token.control.value);
    });

    // A verification link (…?page=verify#token=…) pre-fills and checks the code.
    // The token stays in the fragment, which browsers do not send to the server.
    // Phase 5E: also when a second link is opened in this tab. Only the part
    // after "#" changes then, so the browser does not reload the page; the
    // hashchange event reads the new code, clears the previous result and
    // checks again.
    const readLinkToken = () => {
        const href = window.location.href;
        if (!/[#&?]token=/.test(href)) return;
        const fromLink = extractVerificationToken(href);
        // Phase 5D/5E: take the code out of the address bar and history once
        // read (also a malformed one), so it is not left on screen or in a screenshot.
        const clean = new URL(href);
        clean.searchParams.delete("token");
        clean.hash = "";
        window.history.replaceState(null, "", `${clean.pathname}${clean.search}`);
        scanner.stop();
        token.control.value = fromLink ? formatLongCode(fromLink) : "";
        void verify(fromLink);
    };
    if (publicMode) {
        readLinkToken();
        window.addEventListener("hashchange", readLinkToken);
    }
    root.dataset.publicMode = publicMode ? "true" : "false";
    return () => {
        window.removeEventListener("hashchange", readLinkToken);
        verifySequence += 1;
        verifyController?.abort();
        scanner.dispose();
    };
}

export async function renderQrVerification(root) {
    const content = createPage(root, localText("Verify a warranty", "Hubi dammaanadda"), localText(
        "Check whether a warranty is valid by scanning or entering its verification code.",
        "Hubi in dammaanad ay sax tahay adiga oo baaraya ama gelinaya koodhkeeda xaqiijinta."
    ));
    return buildQrForm(content, false);
}

export async function renderPublicQrForm(root) {
    return buildQrForm(root, true);
}
