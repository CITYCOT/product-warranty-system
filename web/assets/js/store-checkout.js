/*
 * Phase 6D-6F shop pages: cart, checkout, order (with the SIMULATED payment),
 * customer registration and email confirmation.
 *
 * Money is always the server's: the cart and checkout show the server quote,
 * and the order is placed with the total the customer saw (expectedTotal); if
 * a price or fee changed meanwhile the server refuses and the new total is
 * shown. One idempotency key per checkout makes a repeated click or a
 * resubmitted page return the same order instead of a second one.
 */
import { ApiError, apiRequest, errorMessage } from "./api.js";
import { getLanguage, t } from "./i18n.js";
import { node } from "./module-ui.js";
import { announce, confirmDialog, showToast } from "./ui.js";
import { formatDate, formatDateTime } from "./format.js";
import { printElement } from "./qr-code.js";
import {
    L, CART_KEY, CART_MAX_QUANTITY, guestCart, icon, isCustomer, money, newIdempotencyKey, orderStatusLabel,
    paymentMethodLabel, paymentStatusLabel, productHref, productImage, refreshCounters, storeError, storeSettings,
    storeUser, writeList, zoneName, variantText
} from "./store-core.js";

const params = () => new URLSearchParams(window.location.search);
const title = (text) => { document.title = `${text} | Dammaanad Electronics`; };
// The owner's wording for the pickup fee: "Free" in both languages (RC2).
const PICKUP_FEE_TEXT = "Free";

function issueText(code, line = {}) {
    const texts = {
        UNAVAILABLE: ["No longer for sale. Remove it to continue.", "Hadda lama iibinayo. Ka saar si aad u sii wadato."],
        WARRANTY_POLICY_MISSING: ["Cannot be ordered online at the moment.", "Hadda online lagama dalban karo."],
        OUT_OF_STOCK: ["Out of stock. Remove it to continue.", "Wuu dhammaaday. Ka saar si aad u sii wadato."],
        INSUFFICIENT_STOCK: [`Only ${line.availableQuantity ?? 0} available. Lower the quantity.`, `${line.availableQuantity ?? 0} keliya ayaa la heli karaa. Tirada yaree.`],
        PRICE_CHANGED: ["The price changed since you added it. Check the new price.", "Qiimuhu wuu isbeddelay markii aad ku dartay kadib. Eeg qiimaha cusub."],
        DELIVERY_ZONE_REQUIRED: ["Choose a delivery zone.", "Dooro aagga gaarsiinta."]
    };
    return texts[code] ? L(...texts[code]) : code;
}

function signInPrompt(root, next, message) {
    root.replaceChildren(node("section", "store-section store-narrow store-panel", [
        icon("user", "icon icon-large"),
        node("h1", "", L("Sign in to continue", "Gal si aad u sii wadato")),
        node("p", "muted", message),
        node("div", "store-panel-actions", [
            Object.assign(node("a", "button button-primary", L("Sign in", "Gal")), { href: `?page=login&next=${next}${params().get("mode") ? `&mode=${encodeURIComponent(params().get("mode"))}` : ""}` }),
            Object.assign(node("a", "button button-secondary", L("Create an account", "Isdiiwaangeli")), { href: "?page=register" })
        ])
    ]));
}

/* ------------------------------------------------------------------ cart */

export async function renderCart(root) {
    title(L("Shopping cart", "Dambiisha"));
    const heading = node("h1", "", L("Shopping cart", "Dambiisha"));
    root.replaceChildren(heading, node("p", "muted", L("Loading your cart…", "Dambiishaada waa la rarayaa…")));
    let quote;
    try {
        quote = isCustomer()
            ? (await apiRequest("/me/cart")).data
            : guestCart().length
                ? (await apiRequest("/catalog/quote", { method: "POST", csrf: false, authRequired: false, body: { lines: guestCart().map(({ variantId, color, quantity, price }) => ({ variantId, color, quantity, ...(price ? { price } : {}) })) } })).data
                : { lines: [], issues: [], subtotal: "0.00", savings: "0.00", total: "0.00", orderable: false, itemCount: 0 };
    } catch (error) {
        storeError(root, error, () => void renderCart(root));
        return;
    }
    if (!quote.lines.length) {
        root.replaceChildren(node("section", "store-section store-narrow store-empty", [heading, icon("bag", "icon icon-large"),
            node("p", "muted", L("Your cart is empty.", "Dambiishaadu waa madhan tahay.")),
            Object.assign(node("a", "button button-primary", L("Start shopping", "Bilow iibsashada")), { href: "?page=shop" })]));
        return;
    }
    const list = node("ul", "store-cart-list");
    quote.lines.forEach((line, index) => list.append(cartLine(line, index, () => void renderCart(root))));
    const summary = node("aside", "store-summary");
    summary.setAttribute("aria-labelledby", "cartSummaryTitle");
    const summaryTitle = node("h2", "", L("Summary", "Soo koobid"));
    summaryTitle.id = "cartSummaryTitle";
    const rows = node("dl", "store-summary-rows", [
        node("dt", "", L(`Items (${quote.itemCount})`, `Alaabta (${quote.itemCount})`)), node("dd", "", money(quote.subtotal)),
        Number(quote.savings) > 0 ? node("dt", "", L("You save", "Waad kaydsanaysaa")) : null,
        Number(quote.savings) > 0 ? node("dd", "store-savings", money(quote.savings)) : null,
        node("dt", "", L("Delivery", "Gaarsiin")), node("dd", "muted", L("At checkout", "Dhammaystirka"))
    ]);
    const blocking = quote.issues.filter((issue) => issue.code !== "PRICE_CHANGED");
    const priceChanged = quote.issues.some((issue) => issue.code === "PRICE_CHANGED");
    const checkout = Object.assign(node("a", "button button-primary button-large button-block", L("Go to checkout", "U gudub dhammaystirka")), { href: "?page=checkout" });
    if (blocking.length || priceChanged) {
        checkout.setAttribute("aria-disabled", "true");
        checkout.classList.add("is-disabled");
        checkout.addEventListener("click", (event) => event.preventDefault());
    }
    if (!isCustomer()) {
        checkout.href = storeUser() ? "#" : "?page=login&next=checkout";
        if (storeUser()) {
            checkout.setAttribute("aria-disabled", "true");
            checkout.classList.add("is-disabled");
        }
    }
    summary.append(summaryTitle, rows, node("p", "store-summary-total", [node("span", "", L("Total so far", "Wadarta ilaa hadda")), node("strong", "", money(quote.subtotal))]),
        blocking.length ? node("p", "store-notice store-notice-error", L("Fix the items marked above before checking out.", "Sax alaabta kor lagu calaamadeeyey ka hor dhammaystirka.")) : "",
        priceChanged ? node("p", "store-notice", L("A price changed. Accept the new price on the marked item to continue.", "Qiime ayaa isbeddelay. Aqbal qiimaha cusub ee alaabta la calaamadeeyey si aad u sii wadato.")) : "",
        storeUser() && !isCustomer() ? node("p", "store-notice", L("Staff accounts cannot place online orders. Use the point of sale in the workspace.", "Akoonnada shaqaaluhu online kama dalban karaan. Isticmaal goobta iibka ee shaqada.")) : "",
        checkout,
        node("p", "muted store-summary-note", L("Store pickup — Free. Delivery fees depend on the zone. Prices are checked again when you place the order.", "Dukaanka kasoo qaado — Free. Khidmadda gaarsiintu waxay ku xiran tahay aagga. Qiimayaasha mar kale ayaa la hubinayaa marka aad dalbato.")));
    root.replaceChildren(heading, node("div", "store-cart", [list, summary]));
}

function cartLine(line, index, refresh) {
    const item = node("li", `store-cart-line${line.status !== "ok" ? " has-issue" : ""}`);
    const name = line.name ?? L("Product no longer available", "Alaab aan hadda la heli karin");
    const titleLink = line.slug ? Object.assign(node("a", "store-card-title", name), { href: productHref(line.slug) }) : node("span", "store-card-title", name);
    const details = node("p", "muted", [variantText(line.variantLabel), line.color ? ` · ${line.color}` : ""]);
    const priceLine = node("p", "store-cart-price", line.unitPrice ? [money(line.unitPrice), line.discountPercent > 0 ? node("s", "store-price-was", money(line.listPrice)) : null] : "");
    const issue = line.status !== "ok" || line.priceChanged
        ? node("p", "store-line-issue", [icon("alert", "icon icon-small"), issueText(line.priceChanged ? "PRICE_CHANGED" : ({ unavailable: "UNAVAILABLE", out_of_stock: "OUT_OF_STOCK", insufficient_stock: "INSUFFICIENT_STOCK" })[line.status] ?? "UNAVAILABLE", line)])
        : null;
    const quantity = Object.assign(document.createElement("input"), { type: "number", min: "1", max: String(CART_MAX_QUANTITY), value: String(line.quantity), inputMode: "numeric" });
    quantity.id = `cartQty${index}`;
    quantity.setAttribute("aria-label", L(`Quantity of ${name}`, `Tirada ${name}`));
    const remove = Object.assign(node("button", "button button-ghost button-small", [icon("trash", "icon icon-small"), L("Remove", "Ka saar")]), { type: "button" });
    remove.setAttribute("aria-label", L(`Remove ${name}`, `Ka saar ${name}`));
    const controls = node("div", "store-cart-controls", [quantity, remove]);
    if (line.priceChanged) {
        const accept = Object.assign(node("button", "button button-secondary button-small", L("Accept the new price", "Aqbal qiimaha cusub")), { type: "button" });
        accept.addEventListener("click", async () => {
            accept.disabled = true;
            try {
                if (isCustomer()) await apiRequest(`/me/cart/items/${line.cartItemId}`, { method: "PATCH", body: { acceptPrice: true } });
                else updateGuestLine(index, (entry) => ({ ...entry, price: line.unitPrice }));
                refresh();
            } catch (error) {
                showToast(errorMessage(error, t), "error");
                accept.disabled = false;
            }
        });
        controls.append(accept);
    }
    quantity.addEventListener("change", async () => {
        const value = Math.min(CART_MAX_QUANTITY, Math.max(1, Number.parseInt(quantity.value, 10) || 1));
        try {
            if (isCustomer()) await apiRequest(`/me/cart/items/${line.cartItemId}`, { method: "PATCH", body: { quantity: value } });
            else updateGuestLine(index, (entry) => ({ ...entry, quantity: value }));
            await refreshCounters();
            refresh();
        } catch (error) {
            showToast(errorMessage(error, t), "error");
        }
    });
    remove.addEventListener("click", async () => {
        try {
            if (isCustomer()) await apiRequest(`/me/cart/items/${line.cartItemId}`, { method: "DELETE" });
            else updateGuestLine(index, () => null);
            await refreshCounters();
            announce(L(`${name} was removed from the cart.`, `${name} waa laga saaray dambiisha.`));
            refresh();
        } catch (error) {
            showToast(errorMessage(error, t), "error");
        }
    });
    item.append(productImage(line.image, name, "store-cart-image", line), node("div", "store-cart-body", [titleLink, details, priceLine, issue]), controls,
        node("p", "store-cart-total", line.lineTotal && line.status === "ok" ? money(line.lineTotal) : "—"));
    return item;
}

function updateGuestLine(index, change) {
    const lines = guestCart();
    const next = change(lines[index]);
    if (next === null) lines.splice(index, 1);
    else lines[index] = next;
    writeList(CART_KEY, lines);
}

/* ------------------------------------------------------------------ checkout */

export async function renderCheckout(root) {
    title(L("Checkout", "Dhammaystir iibka"));
    const user = storeUser();
    if (!user) {
        signInPrompt(root, "checkout", L("Sign in or create a customer account to place your order. Your cart is kept.", "Gal ama samee akoon macmiil si aad u dalbato. Dambiishaada waa la hayaa."));
        return;
    }
    if (!isCustomer()) {
        root.replaceChildren(node("section", "store-section store-narrow store-panel", [node("h1", "", L("Checkout is for customers", "Dhammaystirka waxaa iska leh macaamiisha")),
            node("p", "muted", L("Staff record in-store sales at the point of sale in the workspace.", "Shaqaaluhu iibka dukaanka waxay ku diiwaangeliyaan goobta iibka ee shaqada.")),
            Object.assign(node("a", "button button-primary", L("Open the workspace", "Fur goobta shaqada")), { href: "?page=module&module=pos" })]));
        return;
    }
    const settings = storeSettings();
    if (!settings.demoPayments || !settings.ordersReady) {
        root.replaceChildren(node("section", "store-section store-narrow store-panel", [node("h1", "", L("Online ordering is unavailable", "Dalabka online lama heli karo")),
            node("p", "muted", L("Visit the store to buy. Your cart is kept.", "Booqo dukaanka si aad u iibsato. Dambiishaada waa la hayaa."))]));
        return;
    }
    let profile;
    let addresses = [];
    try {
        [profile, addresses] = await Promise.all([apiRequest("/me").then((r) => r.data), apiRequest("/me/addresses").then((r) => r.data)]);
    } catch (error) {
        storeError(root, error, () => void renderCheckout(root));
        return;
    }
    const heading = node("h1", "", L("Checkout", "Dhammaystir iibka"));
    if (!profile.emailVerified) {
        const resend = Object.assign(node("button", "button button-primary", L("Send a new confirmation email", "Ii soo dir iimayl xaqiijin cusub")), { type: "button" });
        resend.addEventListener("click", async () => {
            resend.disabled = true;
            try {
                const response = await apiRequest("/me/email-verification", { method: "POST", body: {} });
                showToast(L(`We sent a new link to ${response.data.email}.`, `Waxaan xiriiriye cusub u dirnay ${response.data.email}.`));
            } catch (error) {
                showToast(errorMessage(error, t), "error");
                resend.disabled = false;
            }
        });
        root.replaceChildren(node("section", "store-section store-narrow store-panel", [heading, icon("mail", "icon icon-large"),
            node("h2", "", L("Confirm your email first", "Marka hore xaqiiji iimaylkaaga")),
            node("p", "muted", L("Open the link we emailed you when you created your account. Then come back to place your order.", "Fur xiriiriyaha aan kuu soo dirnay markii aad akoonka samaysay. Kadib ku soo noqo si aad u dalbato.")), resend]));
        return;
    }

    let buyNow = null;
    if (params().get("mode") === "buy-now") {
        try { buyNow = JSON.parse(window.sessionStorage.getItem("dammaanad-buy-now") ?? "null"); } catch { buyNow = null; }
        if (!buyNow || !Number.isInteger(buyNow.variantId)) buyNow = null;
    }
    const keyStore = "dammaanad-checkout-key";
    let checkoutKey = buyNow?.key ?? window.sessionStorage.getItem(keyStore);
    if (!checkoutKey) {
        checkoutKey = newIdempotencyKey();
        try { window.sessionStorage.setItem(keyStore, checkoutKey); } catch { /* the key lives for this page only */ }
    }

    const form = node("form", "store-checkout");
    form.noValidate = true;
    const fulfilment = node("fieldset", "store-step");
    const zones = settings.deliveryZones;
    const radio = (name, value, label, description, checked = false, disabled = false) => {
        const id = `${name}-${value}`;
        const input = Object.assign(document.createElement("input"), { type: "radio", name, value, id, checked, disabled });
        const card = node("label", "store-choice", [node("span", "store-choice-title", label), description ? node("span", "store-choice-text", description) : null]);
        card.htmlFor = id;
        return [input, card];
    };
    fulfilment.append(node("legend", "", [node("span", "store-step-number", "1"), L("Store pickup or delivery", "Dukaanka kasoo qaado ama gaarsiin")]),
        node("div", "store-choice-list", [
            ...radio("fulfilment", "pickup", L("Store pickup — Free", "Dukaanka kasoo qaado — Free"), L("Collect in Boosaaso when we tell you the order is ready.", "Boosaaso kasoo qaado marka aan kuu sheegno in dalabku diyaar yahay."), true),
            ...radio("fulfilment", "delivery", L("Delivery", "Gaarsiin"), zones.length ? L("Fee by zone, shown below.", "Khidmadda aagga, hoos ayaa lagu tusayaa.") : L("No delivery zones are available yet.", "Weli aag gaarsiin ah lama heli karo."), false, zones.length === 0)
        ]));
    const deliveryBox = node("div", "store-delivery-box");
    deliveryBox.hidden = true;
    const zoneSelect = document.createElement("select");
    zoneSelect.name = "deliveryZoneId";
    zoneSelect.id = "checkoutZone";
    zoneSelect.append(new Option(L("Choose a zone", "Dooro aag"), ""));
    for (const zone of zones) zoneSelect.append(new Option(`${zoneName(zone)} – ${money(zone.fee)}${zone.isDemo ? L(" (demo fee)", " (khidmad tijaabo)") : ""}`, String(zone.id)));
    const addressSelect = document.createElement("select");
    addressSelect.name = "addressId";
    addressSelect.id = "checkoutAddress";
    for (const address of addresses) addressSelect.append(new Option(`${address.label ? `${address.label}: ` : ""}${address.addressLine} (${address.recipientName})`, String(address.id), false, address.isDefault));
    addressSelect.append(new Option(L("A new address…", "Cinwaan cusub…"), "new"));
    const newAddress = node("div", "store-form-grid");
    const field = (label, input, hint = "") => {
        const wrapper = node("label", "store-field", [node("span", "", label), input, hint ? node("small", "muted", hint) : null]);
        return wrapper;
    };
    const textInput = (name, max, autocomplete = "") => Object.assign(document.createElement("input"), { type: name === "phone" ? "tel" : "text", name, maxLength: max, autocomplete });
    const recipient = textInput("recipientName", 160, "name");
    recipient.value = profile.fullName ?? "";
    const phone = textInput("phone", 32, "tel");
    const addressLine = textInput("addressLine", 255, "street-address");
    const directions = textInput("directions", 255);
    const saveAddress = Object.assign(document.createElement("input"), { type: "checkbox", name: "saveAddress", checked: true });
    newAddress.append(field(L("Recipient name", "Magaca qaataha"), recipient), field(L("Phone", "Telefoon"), phone, L("7 to 15 digits", "7 ilaa 15 lambar")),
        field(L("Address", "Cinwaanka"), addressLine), field(L("Directions (optional)", "Tilmaamo (ikhtiyaari)"), directions),
        node("label", "store-check", [saveAddress, node("span", "", L("Save this address to my account", "Cinwaankan ku kaydi akoonkayga"))]));
    const syncAddress = () => { newAddress.hidden = addressSelect.value !== "new"; };
    addressSelect.addEventListener("change", () => {
        const chosen = addresses.find((a) => String(a.id) === addressSelect.value);
        if (chosen?.deliveryZoneId) zoneSelect.value = String(chosen.deliveryZoneId);
        syncAddress();
        void refreshQuote();
    });
    deliveryBox.append(field(L("Delivery zone", "Aagga gaarsiinta"), zoneSelect), field(L("Deliver to", "U geey"), addressSelect), newAddress);
    fulfilment.append(deliveryBox);

    const payment = node("fieldset", "store-step");
    payment.append(node("legend", "", [node("span", "store-step-number", "2"), L("Payment method", "Habka lacag-bixinta")]),
        node("p", "store-notice store-notice-demo", [icon("info", "icon icon-small"), L("Demonstration only: payments are simulated and no money moves. We will never ask for your PIN, a one-time code or card details.", "Tijaabo keliya: lacag-bixintu waa jilid, lacagna ma dhaqaaqdo. Weligeen ku weydiin maayno PIN-kaaga, koodh hal mar ah ama xogta kaarka.")]));
    const methods = node("div", "store-choice-list");
    for (const method of settings.paymentMethods) {
        const [input, card] = radio("paymentMethod", method, paymentMethodLabel(method), method === "pay_at_store" ? L("Pay when you collect (store pickup only).", "Bixi marka aad qaadanayso (Dukaanka kasoo qaado oo keliya).") : L("You confirm a simulated payment on the next page.", "Waxaad xaqiijinaysaa lacag-bixin jilid ah bogga xiga."), method === "evc_plus");
        methods.append(input, card);
    }
    payment.append(methods);

    const review = node("section", "store-step store-review");
    review.setAttribute("aria-labelledby", "reviewTitle");
    const reviewTitle = node("h2", "", [node("span", "store-step-number", "3"), L("Review and place the order", "Dib u eeg oo dalbo")]);
    reviewTitle.id = "reviewTitle";
    const reviewBody = node("div", "store-review-body");
    reviewBody.setAttribute("aria-live", "polite");
    const message = node("div", "store-form-message");
    message.setAttribute("role", "alert");
    const place = Object.assign(node("button", "button button-primary button-large button-block", L("Place order", "Dalbo")), { type: "submit" });
    review.append(reviewTitle, reviewBody, message, place,
        node("p", "muted store-summary-note", L(`Unpaid orders are reserved for ${settings.reservationHours} hours.`, `Dalabyada aan la bixin waxaa la xijinayaa ${settings.reservationHours} saacadood.`)));
    form.append(fulfilment, payment, review);
    root.replaceChildren(heading, buyNow ? node("p", "store-notice", L("Buy now: only this product is ordered; your cart stays as it is.", "Hadda iibso: alaabtan oo keliya ayaa la dalbanayaa; dambiishaadu sideeda ayay ahaanaysaa.")) : "", form);

    let quote = null;
    const selected = (name) => form.querySelector(`input[name="${name}"]:checked`)?.value ?? "";
    const refreshQuote = async () => {
        const mode = selected("fulfilment");
        deliveryBox.hidden = mode !== "delivery";
        syncAddress();
        const payAtStore = form.querySelector('input[value="pay_at_store"]');
        if (payAtStore) {
            payAtStore.disabled = mode === "delivery";
            if (payAtStore.checked && mode === "delivery") form.querySelector('input[name="paymentMethod"]:not(:disabled)')?.click();
        }
        reviewBody.replaceChildren(node("p", "muted", L("Calculating…", "Waa la xisaabinayaa…")));
        try {
            const zone = mode === "delivery" && zoneSelect.value ? Number(zoneSelect.value) : null;
            if (buyNow) {
                quote = (await apiRequest("/catalog/quote", { method: "POST", csrf: false, authRequired: false, body: { lines: [{ variantId: buyNow.variantId, color: buyNow.color, quantity: buyNow.quantity }], fulfilment: mode, ...(zone ? { deliveryZoneId: zone } : {}) } })).data;
            } else {
                quote = (await apiRequest(`/me/cart?fulfilment=${mode}${zone ? `&deliveryZoneId=${zone}` : ""}`)).data;
            }
            drawReview(reviewBody, quote, mode, zone);
            const blocking = quote.issues.filter((issue) => issue.code !== "DELIVERY_ZONE_REQUIRED" || mode === "delivery");
            place.disabled = !quote.lines.length || blocking.length > 0 || (mode === "delivery" && !zone);
        } catch (error) {
            quote = null;
            place.disabled = true;
            reviewBody.replaceChildren(node("p", "inline-error", errorMessage(error, t)));
        }
    };
    form.addEventListener("change", (event) => {
        if (event.target.name === "fulfilment" || event.target.name === "deliveryZoneId") void refreshQuote();
    });
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        message.replaceChildren();
        if (!quote) return;
        const mode = selected("fulfilment");
        const body = { fulfilment: mode, paymentMethod: selected("paymentMethod"), expectedTotal: quote.total, idempotencyKey: checkoutKey };
        if (buyNow) body.lines = [{ variantId: buyNow.variantId, color: buyNow.color, quantity: buyNow.quantity }];
        if (mode === "delivery") {
            body.deliveryZoneId = Number(zoneSelect.value);
            if (addressSelect.value === "new") {
                body.address = { recipientName: recipient.value.trim(), phone: phone.value.trim(), addressLine: addressLine.value.trim(), ...(directions.value.trim() ? { directions: directions.value.trim() } : {}) };
                body.saveAddress = saveAddress.checked;
            } else {
                body.addressId = Number(addressSelect.value);
            }
        }
        place.disabled = true;
        place.textContent = L("Placing your order…", "Dalabkaaga waa la gudbinayaa…");
        try {
            const response = await apiRequest("/orders", { method: "POST", body });
            window.sessionStorage.removeItem(keyStore);
            window.sessionStorage.removeItem("dammaanad-buy-now");
            window.location.href = `?page=order&id=${response.data.id}&placed=1`;
        } catch (error) {
            place.textContent = L("Place order", "Dalbo");
            if (error instanceof ApiError && error.code === "PRICE_CHANGED") {
                message.replaceChildren(node("p", "store-notice store-notice-error", L("A price or the delivery fee changed. Check the new total below and place the order again.", "Qiime ama khidmadda gaarsiinta ayaa isbeddelay. Eeg wadarta cusub hoose oo mar kale dalbo.")));
                await refreshQuote();
                return;
            }
            message.replaceChildren(node("p", "store-notice store-notice-error", errorMessage(error, t)));
            place.disabled = false;
        }
    });
    syncAddress();
    await refreshQuote();
}

function drawReview(container, quote, mode, zone) {
    const list = node("ul", "store-review-lines");
    for (const line of quote.lines) {
        // RC4: each line shows the product's photo (or the drawing when the model has none).
        list.append(node("li", "", [productImage(line.image, line.name ?? "—", "store-review-image", line),
            node("span", "store-review-copy", [node("strong", "", `${line.quantity} × ${line.name ?? "—"}`), node("small", "muted", [variantText(line.variantLabel), line.color ? ` · ${line.color}` : ""])]),
            node("span", "", line.status === "ok" ? money(line.lineTotal) : issueText(({ unavailable: "UNAVAILABLE", out_of_stock: "OUT_OF_STOCK", insufficient_stock: "INSUFFICIENT_STOCK" })[line.status] ?? "UNAVAILABLE", line))]));
    }
    const issues = quote.issues.filter((issue) => issue.code !== "DELIVERY_ZONE_REQUIRED" || mode === "delivery");
    container.replaceChildren(list, node("dl", "store-summary-rows", [
        node("dt", "", L("Items", "Alaabta")), node("dd", "", money(quote.subtotal)),
        node("dt", "", mode === "pickup" ? L("Store pickup", "Dukaanka kasoo qaado") : L("Delivery", "Gaarsiin")),
        node("dd", "", mode === "pickup" ? PICKUP_FEE_TEXT : zone ? money(quote.deliveryFee) : L("Choose a zone", "Dooro aag"))
    ]), node("p", "store-summary-total", [node("span", "", L("Total (USD)", "Wadarta (USD)")), node("strong", "", money(quote.total))]),
    issues.length ? node("ul", "store-issue-list", issues.map((issue) => node("li", "", issueText(issue.code, quote.lines.find((l) => l.variantId === issue.variantId))))) : "");
}

/* ------------------------------------------------------------------ order page */

export async function renderOrderPage(root) {
    title(L("Order", "Dalab"));
    const id = params().get("id") ?? "";
    const user = storeUser();
    if (!/^\d{1,18}$/.test(id)) {
        root.replaceChildren(node("p", "inline-error", L("This order link is not valid.", "Xiriiriyahan dalabku sax ma aha.")));
        return;
    }
    if (!user) {
        signInPrompt(root, `order&id=${id}`, L("Sign in to see your order.", "Gal si aad u aragto dalabkaaga."));
        return;
    }
    if (!isCustomer()) {
        window.location.replace(`?page=module&module=orders&id=${encodeURIComponent(id)}`);
        return;
    }
    let order;
    try {
        order = (await apiRequest(`/orders/${id}`)).data;
    } catch (error) {
        storeError(root, error, () => void renderOrderPage(root));
        return;
    }
    title(L(`Order ${order.orderNumber}`, `Dalab ${order.orderNumber}`));
    root.replaceChildren(orderView(order, () => void renderOrderPage(root)));
    if (params().get("placed") === "1") {
        announce(L(`Order ${order.orderNumber} was placed.`, `Dalabka ${order.orderNumber} waa la sameeyey.`));
        void refreshCounters();
    }
}

/** Order view for the customer (also used by the workspace "My orders" screen). */
export function orderView(order, refresh) {
    const wrapper = node("article", "store-order");
    wrapper.id = "orderSummary";
    const placedNotice = params().get("placed") === "1" && order.status === "pending"
        ? node("p", "store-notice store-notice-success", [icon("check", "icon icon-small"), L("Thank you. Your order is reserved. Complete the payment below.", "Mahadsanid. Dalabkaaga waa la xijiyey. Hoos ka dhammaystir lacag-bixinta.")])
        : null;
    const header = node("header", "store-order-head", [
        node("div", "", [node("p", "store-eyebrow", L("Order", "Dalab")), node("h1", "", order.orderNumber),
            node("p", "muted", L(`Placed ${formatDateTime(order.createdAt)}`, `La sameeyey ${formatDateTime(order.createdAt)}`))]),
        node("div", "store-order-status", [statusPill(order.status), node("span", `store-pay-status store-pay-${order.paymentStatus}`, paymentStatusLabel(order.paymentStatus))])
    ]);
    const print = Object.assign(node("button", "button button-ghost button-small", [icon("printer", "icon icon-small"), L("Print summary", "Daabac soo koobidda")]), { type: "button" });
    print.addEventListener("click", () => printElement(wrapper));
    header.append(print);
    const reservation = order.status === "pending" && order.reservedUntil
        ? node("p", "store-notice", [icon("clock", "icon icon-small"), L(`Reserved until ${formatDateTime(order.reservedUntil)}. Unpaid orders are cancelled after that.`, `Waa la xijiyey ilaa ${formatDateTime(order.reservedUntil)}. Dalabyada aan la bixin waa la joojinayaa kadib.`)])
        : null;
    const cancelled = order.status === "cancelled"
        ? node("p", "store-notice store-notice-error", order.cancelReason === "reservation_expired"
            ? L("This order was cancelled because it was not paid in time.", "Dalabkan waa la joojiyey sababtoo ah waqtigiisa lama bixin.")
            : L(`Cancelled. ${order.cancelReason ?? ""}`, `La joojiyey. ${order.cancelReason ?? ""}`))
        : null;
    const items = node("ul", "store-order-items");
    for (const item of order.items) {
        const units = node("ul", "store-unit-list");
        for (const unit of item.units) {
            const row = node("li", "", [node("span", "", unitStatusText(unit))]);
            if (unit.imei || unit.serialNumber) row.append(node("span", "store-identifier", unit.imei ? `IMEI ${unit.imei}` : `S/N ${unit.serialNumber}`));
            if (unit.warrantyId) {
                row.append(Object.assign(node("a", "store-text-link", [icon("shield-check", "icon icon-small"), unit.warrantyRevoked ? L("Warranty ended", "Dammaanaddu way dhammaatay") : L(`Warranty until ${formatDate(unit.warrantyExpiresOn)}`, `Dammaanad ilaa ${formatDate(unit.warrantyExpiresOn)}`)]),
                    { href: `?page=module&module=my-warranties&id=${unit.warrantyId}` }));
            }
            if (unit.return) row.append(node("span", "store-badge", L(`Return: ${unit.return.status}`, `Celin: ${unit.return.status}`)));
            if (unit.canRequestReturn) row.append(returnButton(unit, refresh));
            units.append(row);
        }
        items.append(node("li", "store-order-item", [
            productImage(item.image, item.name, "store-cart-image", item),
            node("div", "", [Object.assign(node("a", "store-card-title", item.name), { href: productHref(item.slug) }),
                node("p", "muted", [variantText(item.variantLabel), item.color ? ` · ${item.color}` : ""]),
                node("p", "muted", L(`Warranty: ${item.warrantyDays} days from hand-over`, `Dammaanad: ${item.warrantyDays} maalmood laga bilaabo dhiibista`)),
                units]),
            node("p", "store-order-line", [node("span", "", `${item.quantity} × ${money(item.unitPrice)}`), node("strong", "", money(item.lineTotal))])
        ]));
    }
    const totals = node("dl", "store-summary-rows", [
        node("dt", "", L("Items", "Alaabta")), node("dd", "", money(order.subtotal)),
        Number(order.discountTotal) > 0 ? node("dt", "", L("Discount", "Qiimo-dhimis")) : null,
        Number(order.discountTotal) > 0 ? node("dd", "", `−${money(order.discountTotal)}`) : null,
        node("dt", "", order.fulfilment === "pickup" ? L("Store pickup", "Dukaanka kasoo qaado") : L(`Delivery (${order.deliveryZoneName})`, `Gaarsiin (${order.deliveryZoneName})`)),
        node("dd", "", order.fulfilment === "pickup" ? PICKUP_FEE_TEXT : money(order.deliveryFee))
    ]);
    const totalLine = node("p", "store-summary-total", [node("span", "", L("Total (USD)", "Wadarta (USD)")), node("strong", "", money(order.total))]);
    const delivery = order.fulfilment === "delivery"
        ? node("p", "muted", [icon("map-pin", "icon icon-small"), `${order.recipientName} · ${order.recipientPhone} · ${order.addressLine}${order.deliveryDirections ? ` (${order.deliveryDirections})` : ""}`])
        : node("p", "muted", [icon("store", "icon icon-small"), L("Collect at the store in Boosaaso. Bring the order number.", "Dukaanka Boosaaso kasoo qaado. Keen lambarka dalabka.")]);
    const side = node("aside", "store-summary", [node("h2", "", L("Payment", "Lacag-bixin")), totals, totalLine, delivery,
        node("p", "muted", L(`Method: ${paymentMethodLabel(order.paymentMethod)}`, `Habka: ${paymentMethodLabel(order.paymentMethod)}`))]);
    if (order.actions.pay) side.append(paymentForm(order, refresh));
    const pending = order.payments.find((p) => p.status === "pending");
    if (pending) side.append(pendingPaymentBox(pending, refresh));
    if (order.payments.length) side.append(paymentHistory(order));
    if (order.actions.cancel) {
        const cancel = Object.assign(node("button", "button button-ghost button-block", L("Cancel this order", "Jooji dalabkan")), { type: "button" });
        cancel.addEventListener("click", async () => {
            const confirmed = await confirmDialog({ title: L("Cancel the order?", "Ma joojinaysaa dalabka?"), message: order.paymentStatus === "paid" ? L("The simulated payment is refunded in full.", "Lacag-bixinta jilidda ah si buuxda ayaa loo celinayaa.") : L("The reserved items are released.", "Alaabta la xijiyey waa la sii daynayaa."), confirmLabel: L("Cancel order", "Jooji dalabka"), cancelLabel: L("Keep it", "Hay"), danger: true });
            if (!confirmed) return;
            try {
                await apiRequest(`/orders/${order.id}/cancel`, { method: "POST", body: {} });
                showToast(L("The order was cancelled.", "Dalabka waa la joojiyey."));
                refresh();
            } catch (error) {
                showToast(errorMessage(error, t), "error");
            }
        });
        side.append(cancel);
    }
    const history = node("section", "store-section", [node("h2", "", L("Order history", "Taariikhda dalabka")), timeline(order)]);
    wrapper.append(placedNotice ?? "", header, reservation ?? "", cancelled ?? "", node("div", "store-order-grid", [node("section", "", [node("h2", "", L("Items", "Alaabta")), items]), side]), history);
    return wrapper;
}

function statusPill(status) {
    return node("span", `store-status store-status-${status}`, orderStatusLabel(status));
}

function unitStatusText(unit) {
    const texts = { reserved: ["Reserved for you", "Laguu xijiyey"], sold: ["Handed over", "Lagu dhiibay"], released: ["Released", "La sii daayay"], returned: ["Returned", "La soo celiyey"] };
    return texts[unit.status] ? L(...texts[unit.status]) : unit.status;
}

function timeline(order) {
    const list = node("ol", "store-timeline");
    for (const entry of order.history) {
        list.append(node("li", "", [node("strong", "", entry.from === entry.to && entry.from ? orderStatusLabel(entry.to) : orderStatusLabel(entry.to)),
            node("span", "muted", formatDateTime(entry.at)), entry.note ? node("span", "", entry.note) : null]));
    }
    return list;
}

function paymentForm(order, refresh) {
    const form = node("form", "store-pay-form");
    const method = document.createElement("select");
    method.id = "payMethod";
    for (const value of order.actions.payMethods) method.append(new Option(paymentMethodLabel(value), value, false, value === order.paymentMethod));
    const scenario = document.createElement("select");
    scenario.id = "payScenario";
    const scenarios = { success: ["Payment succeeds", "Lacag-bixintu way guulaysataa"], failure: ["Payment fails", "Lacag-bixintu way fashilantaa"], cancelled: ["Customer cancels", "Macmiilku wuu joojiyaa"], pending: ["Provider is slow (pending)", "Bixiyuhu wuu daahay (sugid)"] };
    for (const [value, label] of Object.entries(scenarios)) scenario.append(new Option(L(...label), value));
    const submit = Object.assign(node("button", "button button-primary button-block", [icon("wallet", "icon icon-small"), L(`Pay ${money(order.total)} (simulated)`, `Bixi ${money(order.total)} (jilid)`)]), { type: "submit" });
    const output = node("div", "store-form-message");
    output.setAttribute("role", "status");
    if (!order.actions.payMethods.length) return node("p", "muted", L("This order is paid at the store when you collect it.", "Dalabkan waxaa lagu bixiyaa dukaanka marka aad qaadanayso."));
    form.append(node("h3", "", L("Simulated payment", "Lacag-bixin jilid ah")),
        node("p", "store-notice store-notice-demo", L("No phone number, PIN or code is needed: this only simulates what the payment provider would answer.", "Lambar telefoon, PIN ama koodh looma baahna: tani waxay jilaysaa oo keliya jawaabta bixiyaha lacagta.")),
        node("label", "store-field", [node("span", "", L("Method", "Habka")), method]),
        node("label", "store-field", [node("span", "", L("Simulation outcome", "Natiijada jilidda")), scenario]), submit, output);
    let key = newIdempotencyKey();
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        submit.disabled = true;
        try {
            const response = await apiRequest(`/orders/${order.id}/payments`, { method: "POST", body: { method: method.value, scenario: scenario.value, idempotencyKey: key } });
            key = newIdempotencyKey();
            const status = response.data.payment.status;
            const messages = { succeeded: ["Payment received (simulated). Your order is confirmed.", "Lacagta waa la helay (jilid). Dalabkaaga waa la xaqiijiyey."], failed: ["The simulated payment failed. You can try again.", "Lacag-bixinta jilidda ah way fashilantay. Mar kale isku day."], cancelled: ["The simulated payment was cancelled.", "Lacag-bixinta jilidda ah waa la joojiyey."], pending: ["The simulated payment is pending.", "Lacag-bixinta jilidda ah waa sugaysaa."] };
            showToast(L(...messages[status]), status === "failed" ? "error" : status === "succeeded" ? "success" : "info");
            refresh();
        } catch (error) {
            output.replaceChildren(node("p", "inline-error", errorMessage(error, t)));
            submit.disabled = false;
        }
    });
    return form;
}

function pendingPaymentBox(payment, refresh) {
    const box = node("div", "store-pending-box", [node("p", "", L(`A simulated ${paymentMethodLabel(payment.method)} payment is pending.`, `Lacag-bixin jilid ah oo ${paymentMethodLabel(payment.method)} ah ayaa sugaysa.`))]);
    for (const [outcome, label] of [["success", L("Simulate: provider confirms", "Jili: bixiyuhu wuu xaqiijiyey")], ["failure", L("Simulate: provider declines", "Jili: bixiyuhu wuu diiday")]]) {
        const control = Object.assign(node("button", `button ${outcome === "success" ? "button-primary" : "button-ghost"} button-small`, label), { type: "button" });
        control.addEventListener("click", async () => {
            control.disabled = true;
            try {
                await apiRequest(`/demo-payments/${payment.id}/resolve`, { method: "POST", body: { outcome } });
                refresh();
            } catch (error) {
                showToast(errorMessage(error, t), "error");
                control.disabled = false;
            }
        });
        box.append(control);
    }
    return box;
}

function paymentHistory(order) {
    const list = node("ul", "store-payment-history");
    const statusText = { pending: ["pending", "sugaya"], succeeded: ["succeeded", "guulaystay"], failed: ["failed", "fashilmay"], cancelled: ["cancelled", "la joojiyey"] };
    for (const payment of order.payments) {
        list.append(node("li", "", [node("span", "", `${paymentMethodLabel(payment.method)}: ${L(...(statusText[payment.status] ?? [payment.status, payment.status]))}`), node("small", "muted", `${payment.reference} · ${formatDateTime(payment.createdAt)}`)]));
    }
    for (const refund of order.refunds) {
        list.append(node("li", "", [node("span", "", L(`Refund (simulated): ${money(refund.amount)}`, `Lacag-celin (jilid): ${money(refund.amount)}`)), node("small", "muted", `${refund.reference} · ${formatDateTime(refund.createdAt)}`)]));
    }
    return node("details", "store-details", [node("summary", "", L("Payment record", "Diiwaanka lacag-bixinta")), list]);
}

function returnButton(unit, refresh) {
    const control = Object.assign(node("button", "button button-ghost button-small", [icon("return", "icon icon-small"), L("Request a return", "Codso celin")]), { type: "button" });
    control.addEventListener("click", async () => {
        const dialog = document.createElement("dialog");
        dialog.className = "store-dialog";
        const form = node("form", "store-dialog-form");
        form.method = "dialog";
        const reason = Object.assign(document.createElement("textarea"), { name: "reason", maxLength: 500, rows: 4, required: true });
        reason.id = "returnReason";
        const resolution = document.createElement("select");
        resolution.name = "preferredResolution";
        resolution.append(new Option(L("Refund", "Lacag-celin"), "refund"), new Option(L("Exchange for the same model", "Ku beddel isla nooca"), "exchange"));
        const output = node("div", "store-form-message");
        const send = Object.assign(node("button", "button button-primary", L("Send request", "Dir codsiga")), { type: "submit", value: "send" });
        const close = Object.assign(node("button", "button button-ghost", L("Close", "Xir")), { type: "button" });
        close.addEventListener("click", () => { dialog.close(); dialog.remove(); });
        form.append(node("h2", "", L("Request a return", "Codso celin")),
            node("p", "muted", L(`Allowed until ${formatDate(unit.returnUntil)}. A manager reviews the request; the device is inspected before any refund or exchange.`, `Waa la oggol yahay ilaa ${formatDate(unit.returnUntil)}. Maareeye ayaa eegaya codsiga; qalabka waa la baarayaa ka hor lacag-celin ama beddel kasta.`)),
            node("label", "store-field", [node("span", "", L("What is wrong?", "Maxaa khaldan?")), reason]),
            node("label", "store-field", [node("span", "", L("You would prefer", "Waxaad door bidaysaa")), resolution]), output, node("div", "store-panel-actions", [send, close]));
        form.addEventListener("submit", async (event) => {
            event.preventDefault();
            if (!reason.value.trim()) {
                output.replaceChildren(node("p", "inline-error", L("Describe the problem.", "Sharax dhibaatada.")));
                reason.focus();
                return;
            }
            send.disabled = true;
            try {
                await apiRequest("/returns", { method: "POST", body: { orderItemUnitId: unit.id, reason: reason.value.trim(), preferredResolution: resolution.value } });
                dialog.close();
                dialog.remove();
                showToast(L("Your return request was sent.", "Codsigaaga celinta waa la diray."));
                refresh();
            } catch (error) {
                output.replaceChildren(node("p", "inline-error", errorMessage(error, t)));
                send.disabled = false;
            }
        });
        dialog.append(form);
        document.body.append(dialog);
        dialog.showModal();
        reason.focus();
    });
    return control;
}

/* ------------------------------------------------------------------ register */

export function renderRegister(root) {
    title(L("Create an account", "Isdiiwaangeli"));
    if (storeUser()) {
        root.replaceChildren(node("section", "store-section store-narrow store-panel", [node("h1", "", L("You are signed in", "Waad gashay")),
            Object.assign(node("a", "button button-primary", L("Open my account", "Fur akoonkayga")), { href: "?page=dashboard" })]));
        return;
    }
    const form = node("form", "store-register");
    form.noValidate = true;
    const input = (name, type, autocomplete, max) => {
        const element = Object.assign(document.createElement("input"), { name, type, autocomplete, maxLength: max, required: true });
        element.id = `register-${name}`;
        return element;
    };
    const fields = {
        fullName: input("fullName", "text", "name", 160),
        email: input("email", "email", "email", 254),
        phone: input("phone", "tel", "tel", 32),
        password: input("password", "password", "new-password", 128),
        passwordConfirm: input("passwordConfirm", "password", "new-password", 128)
    };
    const language = document.createElement("select");
    language.name = "language";
    language.id = "register-language";
    language.append(new Option("Soomaali", "so", false, getLanguage() === "so"), new Option("English", "en", false, getLanguage() === "en"));
    const errors = {};
    const row = (key, label, hint = "") => {
        const error = node("span", "field-error");
        error.id = `register-${key}-error`;
        errors[key] = error;
        const control = fields[key] ?? language;
        control.setAttribute("aria-describedby", error.id);
        const wrapper = node("div", "store-field", [Object.assign(node("label", "", label), { htmlFor: control.id }), control, hint ? node("small", "muted", hint) : null, error]);
        return wrapper;
    };
    const message = node("div", "store-form-message");
    message.setAttribute("role", "alert");
    const submit = Object.assign(node("button", "button button-primary button-large button-block", L("Create account", "Isdiiwaangeli")), { type: "submit" });
    form.append(row("fullName", L("Full name", "Magaca oo dhan")), row("email", L("Email", "Iimayl"), L("We send a confirmation link to this address.", "Cinwaankan ayaan u dirnaa xiriiriye xaqiijin.")),
        row("phone", L("Phone", "Telefoon"), L("7 to 15 digits, for example +252 …", "7 ilaa 15 lambar, tusaale +252 …")),
        row("password", L("Password", "Furaha sirta"), L("At least 10 characters, without spaces at the start or end, and not your email address.", "Ugu yaraan 10 xaraf, aan bilowga ama dhammaadka ka lahayn meel bannaan, aanna ahayn iimaylkaaga.")),
        row("passwordConfirm", L("Repeat the password", "Ku celi furaha sirta")), row("language", L("Language for emails", "Luqadda iimaylada")), message, submit,
        node("p", "muted", [L("Already have an account? ", "Akoon ma leedahay? "), Object.assign(node("a", "store-text-link", L("Sign in", "Gal")), { href: "?page=login" })]));
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        message.replaceChildren();
        Object.values(errors).forEach((e) => { e.textContent = ""; });
        Object.values(fields).forEach((f) => f.removeAttribute("aria-invalid"));
        let firstInvalid = null;
        const fail = (key, text) => {
            errors[key].textContent = text;
            fields[key]?.setAttribute("aria-invalid", "true");
            firstInvalid ??= fields[key];
        };
        if (!fields.fullName.value.trim()) fail("fullName", L("Enter your name.", "Geli magacaaga."));
        if (!fields.email.value.trim() || !fields.email.validity.valid) fail("email", L("Enter a valid email address.", "Geli iimayl sax ah."));
        if ((fields.phone.value.match(/\d/g) ?? []).length < 7) fail("phone", L("Enter a phone number with 7 to 15 digits.", "Geli lambar telefoon oo leh 7 ilaa 15 lambar."));
        if (fields.password.value.length < 10) fail("password", L("Use at least 10 characters.", "Isticmaal ugu yaraan 10 xaraf."));
        if (fields.password.value !== fields.passwordConfirm.value) fail("passwordConfirm", L("The passwords do not match.", "Furayaasha sirta isma waafaqsana."));
        if (firstInvalid) {
            firstInvalid.focus();
            return;
        }
        submit.disabled = true;
        try {
            await apiRequest("/auth/register", { method: "POST", csrf: false, authRequired: false, body: {
                fullName: fields.fullName.value.trim(), email: fields.email.value.trim(), phone: fields.phone.value.trim(),
                password: fields.password.value, passwordConfirm: fields.passwordConfirm.value, language: language.value
            } });
            fields.password.value = "";
            fields.passwordConfirm.value = "";
            root.replaceChildren(node("section", "store-section store-narrow store-panel", [icon("mail", "icon icon-large"),
                node("h1", "", L("Check your email", "Eeg iimaylkaaga")),
                node("p", "", L("If the address can be used, we have sent a link to confirm it. Open the link, then sign in. You can browse and fill your cart meanwhile.", "Haddii cinwaanka la isticmaali karo, waxaan u dirnay xiriiriye lagu xaqiijiyo. Fur xiriiriyaha, kadib gal. Inta lagu jiro waad daalacan kartaa oo buuxin kartaa dambiishaada.")),
                Object.assign(node("a", "button button-primary", L("Sign in", "Gal")), { href: "?page=login" })]));
        } catch (error) {
            for (const detail of error instanceof ApiError ? error.details : []) {
                if (errors[detail.field]) fail(detail.field, detail.message || errorMessage(error, t));
            }
            message.replaceChildren(node("p", "inline-error", errorMessage(error, t)));
            submit.disabled = false;
            firstInvalid?.focus();
        }
    });
    root.replaceChildren(node("section", "store-section store-narrow store-panel store-auth", [
        node("h1", "", L("Create a customer account", "Samee akoon macmiil")),
        node("p", "muted", L("Order online, follow your orders and keep every warranty in one place.", "Online ka dalbo, la soco dalabyadaada oo dhammaan dammaanadahaaga meel ku hay.")), form]));
}

/* ------------------------------------------------------------------ verify email */

export async function renderVerifyEmail(root) {
    title(L("Confirm your email", "Xaqiiji iimaylkaaga"));
    const match = /^#token=([A-Za-z0-9_-]{43})$/.exec(window.location.hash);
    // The token never stays in the address bar or browser history.
    if (window.location.hash) window.history.replaceState(null, "", "?page=verify-email");
    const panel = node("section", "store-section store-narrow store-panel");
    root.replaceChildren(panel);
    if (!match) {
        panel.append(icon("alert", "icon icon-large"), node("h1", "", L("This link is incomplete", "Xiriiriyahan waa dhiman yahay")),
            node("p", "muted", L("Open the link from your email again, or sign in and ask for a new one.", "Mar kale fur xiriiriyaha iimaylkaaga, ama gal oo codso mid cusub.")),
            Object.assign(node("a", "button button-primary", L("Sign in", "Gal")), { href: "?page=login" }));
        return;
    }
    panel.append(node("p", "muted", L("Confirming…", "Waa la xaqiijinayaa…")));
    try {
        await apiRequest("/auth/verify-email", { method: "POST", csrf: false, authRequired: false, body: { token: match[1] } });
        panel.replaceChildren(icon("check", "icon icon-large"), node("h1", "", L("Your email is confirmed", "Iimaylkaaga waa la xaqiijiyey")),
            node("p", "", L("You can now place orders and link purchases made in the store.", "Hadda waad dalban kartaa waadna isku xidhi kartaa iibkii aad dukaanka ka samaysay.")),
            node("div", "store-panel-actions", [
                Object.assign(node("a", "button button-primary", storeUser() ? L("Continue to checkout", "U gudub dhammaystirka") : L("Sign in", "Gal")), { href: storeUser() ? "?page=checkout" : "?page=login&next=checkout" }),
                Object.assign(node("a", "button button-secondary", L("Keep shopping", "Sii wad iibsashada")), { href: "?page=shop" })
            ]));
    } catch (error) {
        panel.replaceChildren(icon("alert", "icon icon-large"), node("h1", "", L("This link cannot be used", "Xiriiriyahan lama isticmaali karo")),
            node("p", "muted", error instanceof ApiError && error.status === 410
                ? L("It has expired or was already used. Sign in and ask for a new confirmation email.", "Wuu dhacay ama horay ayaa loo isticmaalay. Gal oo codso iimayl xaqiijin cusub.")
                : errorMessage(error, t)),
            Object.assign(node("a", "button button-primary", L("Sign in", "Gal")), { href: "?page=login&next=checkout" }));
    }
}
