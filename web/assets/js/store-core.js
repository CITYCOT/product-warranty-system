/*
 * Phase 6C shop: shared state and helpers for the public storefront.
 *
 * Guests keep their cart, wishlist, comparison and recently viewed products
 * in this browser (localStorage, product and variant ids only: no personal
 * data). A signed-in customer's cart and wishlist live on the server; the
 * guest lists are merged into them once after sign-in. Prices shown here are
 * always the server's: the browser never sends a price that is trusted.
 */
import { ApiError, apiRequest, errorMessage } from "./api.js";
import { getCurrentUser, restoreSession } from "./auth.js";
import { getLanguage, t } from "./i18n.js";
import { localText, node } from "./module-ui.js";
import { buildIcon, showToast } from "./ui.js";
import { conditionLabel, formatMoney, stockBandLabel } from "./catalog-format.js";
import { productImageSrc } from "./product-media.js";

export const L = localText;
export const CART_KEY = "dammaanad-cart";
export const WISHLIST_KEY = "dammaanad-wishlist";
export const COMPARE_KEY = "dammaanad-compare";
export const RECENT_KEY = "dammaanad-recent";
export const COMPARE_MAX = 4;
export const CART_MAX_QUANTITY = 10;

const state = { settings: null, user: undefined, cartCount: 0, wishlistIds: new Set() };

export function readList(key) {
    try {
        const value = JSON.parse(window.localStorage.getItem(key) ?? "[]");
        return Array.isArray(value) ? value : [];
    } catch {
        return [];
    }
}

export function writeList(key, list) {
    try {
        window.localStorage.setItem(key, JSON.stringify(list));
    } catch {
        // Storage full or blocked: the list simply is not kept.
    }
}

/** Positive integer ids only (anything else in storage is ignored). */
export function idList(key) {
    return readList(key).map(Number).filter((id) => Number.isInteger(id) && id > 0);
}

/** Guest cart lines: [{variantId, color, quantity, price}]; invalid entries are dropped. */
export function guestCart() {
    return readList(CART_KEY)
        .filter((line) => line && Number.isInteger(line.variantId) && line.variantId > 0)
        .map((line) => ({
            variantId: line.variantId,
            color: typeof line.color === "string" ? line.color.slice(0, 40) : "",
            quantity: Math.min(CART_MAX_QUANTITY, Math.max(1, Number.parseInt(line.quantity, 10) || 1)),
            price: typeof line.price === "string" && /^\d{1,8}\.\d{2}$/.test(line.price) ? line.price : undefined
        }))
        .slice(0, 20);
}

export function isCustomer() {
    return state.user?.role === "customer";
}

export function storeUser() {
    return state.user ?? null;
}

export function storeSettings() {
    return state.settings;
}

export const money = formatMoney;

export function bandLabel(band) {
    return stockBandLabel(band);
}

export function conditionText(condition) {
    return conditionLabel(condition);
}

/**
 * The server's configuration label ("12 GB RAM · 128 GB · New") in the page
 * language: the trailing condition is translated, or left out when the
 * condition is shown next to it anyway.
 */
export function variantText(label, { withCondition = true } = {}) {
    const text = String(label ?? "");
    const match = /\s·\s(New|Used|Refurbished)$/.exec(text);
    if (!match) return text;
    const base = text.slice(0, match.index);
    return withCondition ? `${base} · ${conditionLabel(match[1].toLowerCase())}` : base;
}

export function productHref(slug) {
    return `?page=product&slug=${encodeURIComponent(slug)}`;
}

/**
 * RC3: a wa.me chat link from the WhatsApp number in the store settings, or null when the
 * number cannot work as an international WhatsApp number (8-15 digits, not starting with 0,
 * after removing spaces, "+" and dashes). The text only pre-fills the chat; nothing is sent
 * until the visitor presses Send in WhatsApp.
 */
export function whatsappChatUrl(number, text = "") {
    const digits = String(number ?? "").replace(/[\s+().-]/g, "");
    if (!/^[1-9]\d{7,14}$/.test(digits)) return null;
    return `https://wa.me/${digits}${text ? `?text=${encodeURIComponent(text)}` : ""}`;
}

/**
 * RC3: the pre-filled WhatsApp text. On a product page it adds the public product name and
 * the public product address (built from the slug, never from the current URL, so no other
 * query value can leak). No customer, order, IMEI, serial number or token is ever included.
 */
export function whatsappMessage(language, product = null, origin = "", path = "") {
    const greeting = language === "so"
        ? "Salaan Dammaanad Electronics, waxaan rabaa faahfaahin dheeraad ah."
        : "Hello Dammaanad Electronics, I would like more information.";
    if (!product?.name || !product?.slug) return greeting;
    const link = origin ? `${origin}${path}${productHref(product.slug)}` : "";
    const about = language === "so" ? `Alaabta: ${product.name}` : `Product: ${product.name}`;
    return [greeting, about, link].filter(Boolean).join("\n");
}

export function icon(name, className = "icon") {
    return buildIcon(name, className);
}

/** Loads the session (if any) and the public settings once per page. */
export async function loadStoreContext() {
    const [settings] = await Promise.all([
        apiRequest("/store/settings", { authRequired: false }).then((response) => response.data),
        restoreSession().catch((error) => {
            if (!(error instanceof ApiError && error.status === 401)) throw error;
            return null;
        })
    ]);
    state.settings = settings;
    state.user = getCurrentUser();
    if (isCustomer()) await mergeGuestLists();
    await refreshCounters();
    return { settings, user: state.user };
}

/** After sign-in, the guest cart and wishlist are added to the account once. */
async function mergeGuestLists() {
    const lines = guestCart().map(({ variantId, color, quantity }) => ({ variantId, color, quantity }));
    const wished = idList(WISHLIST_KEY).slice(0, 100);
    try {
        if (lines.length) {
            const response = await apiRequest("/me/cart/merge", { method: "POST", body: { lines } });
            writeList(CART_KEY, []);
            if (response.data.skippedUnavailable > 0) {
                showToast(L("Some items from your earlier cart are no longer for sale and were left out.", "Alaab qaar oo dambiishaadii hore ku jirtay hadda lama iibinayo, waana laga saaray."), "info");
            }
        }
        if (wished.length) {
            await apiRequest("/me/wishlist/merge", { method: "POST", body: { productIds: wished } });
            writeList(WISHLIST_KEY, []);
        }
    } catch (error) {
        // The lists stay in this browser and are merged next time.
        if (!(error instanceof ApiError)) throw error;
    }
}

export async function refreshCounters() {
    if (isCustomer()) {
        try {
            const [cart, wishlist] = await Promise.all([
                apiRequest("/me/cart").then((r) => r.data),
                apiRequest("/me/wishlist").then((r) => r.data)
            ]);
            state.cartCount = cart.lines.reduce((sum, line) => sum + (line.status === "ok" ? line.quantity : 0), 0);
            state.wishlistIds = new Set(wishlist.map((item) => item.productId));
        } catch {
            state.cartCount = 0;
        }
    } else {
        state.cartCount = guestCart().reduce((sum, line) => sum + line.quantity, 0);
        state.wishlistIds = new Set(idList(WISHLIST_KEY));
    }
    renderCounters();
}

function renderCounters() {
    const setCount = (id, value) => {
        const badge = document.getElementById(id);
        if (!badge) return;
        badge.hidden = value <= 0;
        badge.textContent = value > 99 ? "99+" : String(value);
    };
    setCount("storeCartCount", state.cartCount);
    setCount("storeWishlistCount", state.wishlistIds.size);
    const cartLabel = document.getElementById("storeCartLabel");
    if (cartLabel) cartLabel.textContent = L(`Cart, ${state.cartCount} item(s)`, `Dambiisha, ${state.cartCount} shay`);
    const wishLabel = document.getElementById("storeWishlistLabel");
    if (wishLabel) wishLabel.textContent = L(`Wishlist, ${state.wishlistIds.size} product(s)`, `Liiska rabitaanka, ${state.wishlistIds.size} alaab`);
}

export function inWishlist(productId) {
    return state.wishlistIds.has(productId);
}

export async function toggleWishlist(productId) {
    const saved = state.wishlistIds.has(productId);
    if (isCustomer()) {
        await apiRequest(`/me/wishlist/${productId}`, { method: saved ? "DELETE" : "PUT", body: saved ? undefined : {} });
    } else {
        const list = idList(WISHLIST_KEY).filter((id) => id !== productId);
        if (!saved) list.unshift(productId);
        writeList(WISHLIST_KEY, list.slice(0, 100));
    }
    if (saved) state.wishlistIds.delete(productId);
    else state.wishlistIds.add(productId);
    renderCounters();
    showToast(saved ? L("Removed from your wishlist.", "Waa laga saaray liiska rabitaanka.") : L("Saved to your wishlist.", "Waa lagu kaydiyey liiska rabitaanka."));
    return !saved;
}

/** Adds a variant to the cart (server cart for customers, browser cart for guests). */
export async function addToCart(variantId, color, quantity, seenPrice) {
    if (isCustomer()) {
        await apiRequest("/me/cart/items", { method: "POST", body: { variantId, color: color ?? "", quantity } });
    } else {
        const lines = guestCart();
        const existing = lines.find((line) => line.variantId === variantId && line.color === (color ?? ""));
        if (existing) existing.quantity = Math.min(CART_MAX_QUANTITY, existing.quantity + quantity);
        else {
            if (lines.length >= 20) throw new ApiError(409, "CART_FULL", L("Your cart is full (20 lines).", "Dambiishaadu way buuxdaa (20 xariiq)."));
            lines.push({ variantId, color: color ?? "", quantity, price: seenPrice });
        }
        writeList(CART_KEY, lines);
    }
    await refreshCounters();
}

export function compareIds() {
    return idList(COMPARE_KEY).slice(0, COMPARE_MAX);
}

export function toggleCompare(productId) {
    const list = compareIds();
    if (list.includes(productId)) {
        writeList(COMPARE_KEY, list.filter((id) => id !== productId));
        showToast(L("Removed from comparison.", "Waa laga saaray isbarbardhigga."));
        return false;
    }
    if (list.length >= COMPARE_MAX) {
        showToast(L(`You can compare up to ${COMPARE_MAX} products. Remove one first.`, `Waxaad isbarbardhigi kartaa ugu badnaan ${COMPARE_MAX} alaabood. Mid ka saar marka hore.`), "info");
        return false;
    }
    writeList(COMPARE_KEY, [...list, productId]);
    showToast(L("Added to comparison.", "Waa lagu daray isbarbardhigga."));
    return true;
}

export function rememberViewed(productId) {
    writeList(RECENT_KEY, [productId, ...idList(RECENT_KEY).filter((id) => id !== productId)].slice(0, 8));
}

export function storeError(container, error, onRetry) {
    const box = node("div", "store-error", [
        node("p", "", errorMessage(error, t))
    ]);
    if (onRetry) {
        const retry = node("button", "button button-secondary", L("Try again", "Mar kale isku day"));
        retry.type = "button";
        retry.addEventListener("click", onRetry);
        box.append(retry);
    }
    container.replaceChildren(box);
}

export function skeletonGrid(count = 4) {
    const grid = node("div", "store-grid store-grid-loading");
    grid.setAttribute("aria-hidden", "true");
    for (let i = 0; i < count; i += 1) grid.append(node("div", "store-card store-card-skeleton"));
    return grid;
}

/**
 * Product image or the neutral placeholder (an original drawing of a phone or
 * laptop, chosen from the record's category or SKU; clearly not a photo).
 * RC4: "image" may be an image object ({thumbUrl, url, altEn, altSo}) or the
 * thumbnail URL string that cart, order, wishlist and device lines carry.
 */
export function productImage(image, name, className = "store-card-image", record = null) {
    const placeholder = record ? productImageSrc(record) : "assets/images/product-default.svg";
    const figure = node("div", className);
    const img = document.createElement("img");
    img.loading = "lazy";
    img.decoding = "async";
    const photo = typeof image === "string" && image.trim() !== "" ? { thumbUrl: image } : image;
    if (photo?.thumbUrl || photo?.url) {
        img.src = photo.thumbUrl || photo.url;
        img.alt = (getLanguage() === "so" ? photo.altSo : photo.altEn) || name;
        img.width = 400;
        img.height = 400;
    } else {
        img.src = placeholder;
        img.alt = L(`No photo yet: ${name}`, `Sawir weli ma jiro: ${name}`);
        figure.classList.add("is-placeholder");
    }
    img.addEventListener("error", () => {
        img.src = placeholder;
        figure.classList.add("is-placeholder");
    }, { once: true });
    figure.append(img);
    return figure;
}

/** Listing card. Every control on it works: open, wishlist and compare. */
export function productCard(card, { onChange } = {}) {
    const article = node("article", "store-card");
    article.dataset.productId = String(card.id);
    const media = productImage(card.image, card.name, "store-card-image", card);
    const titleLink = node("a", "store-card-title", card.name);
    titleLink.href = productHref(card.slug);
    const badges = node("div", "store-card-badges");
    if (card.maxDiscountPercent > 0) badges.append(node("span", "store-badge store-badge-offer", L(`Up to ${card.maxDiscountPercent}% off`, `Ilaa ${card.maxDiscountPercent}% dhimis`)));
    for (const condition of card.conditions ?? []) {
        if (condition !== "new") badges.append(node("span", `store-badge store-badge-${condition}`, conditionText(condition)));
    }
    const price = node("p", "store-card-price");
    if (card.priceFrom) {
        price.append(node("span", "store-price-from", L("From", "Laga bilaabo")), " ", node("strong", "", money(card.priceFrom)));
        if (card.listPrice) price.append(" ", node("s", "store-price-was", money(card.listPrice)));
    } else {
        price.append(node("span", "muted", L("Price on request", "Qiimaha waa la weydiin karaa")));
    }
    const band = node("p", `store-stock store-stock-${card.stockBand}`, [icon(card.stockBand === "out_of_stock" ? "x-circle" : "check", "icon icon-small"), bandLabel(card.stockBand)]);
    const meta = node("p", "store-card-meta", [
        card.warrantyDays ? node("span", "", [icon("shield-check", "icon icon-small"), L(`Up to ${warrantyText(card.warrantyDays)} warranty`, `Dammaanad ilaa ${warrantyText(card.warrantyDays)}`)]) : null
    ]);
    const actions = node("div", "store-card-actions");
    const wish = iconToggle("heart", inWishlist(card.id), L(`Save ${card.name} to wishlist`, `Ku kaydi ${card.name} liiska rabitaanka`));
    wish.addEventListener("click", async () => {
        wish.disabled = true;
        try {
            const saved = await toggleWishlist(card.id);
            wish.setAttribute("aria-pressed", String(saved));
            onChange?.();
        } catch (error) {
            showToast(errorMessage(error, t), "error");
        } finally {
            wish.disabled = false;
        }
    });
    const compare = iconToggle("scale", compareIds().includes(card.id), L(`Compare ${card.name}`, `Isbarbardhig ${card.name}`));
    compare.addEventListener("click", () => {
        toggleCompare(card.id);
        compare.setAttribute("aria-pressed", String(compareIds().includes(card.id)));
        onChange?.();
    });
    actions.append(wish, compare);
    const brand = node("p", "store-card-brand", card.brand);
    article.append(media, node("div", "store-card-body", [brand, node("h3", "store-card-heading", titleLink), badges, price, band, meta]), actions);
    // The whole picture opens the product too (the title link stays the accessible target).
    media.addEventListener("click", () => { window.location.href = titleLink.href; });
    return article;
}

function iconToggle(name, pressed, label) {
    const control = node("button", "store-icon-toggle");
    control.type = "button";
    control.setAttribute("aria-pressed", String(Boolean(pressed)));
    control.setAttribute("aria-label", label);
    control.title = label;
    control.append(icon(name));
    // RC3: a short "pop" when the visitor presses it (CSS; none with reduced motion). Only on a
    // click, so cards that are already saved do not animate every time a page is drawn.
    control.addEventListener("click", () => {
        control.classList.remove("is-popping");
        void control.offsetWidth;
        control.classList.add("is-popping");
    });
    control.addEventListener("animationend", () => control.classList.remove("is-popping"));
    return control;
}

export function warrantyText(days) {
    const value = Number(days);
    if (value % 365 === 0) {
        const years = value / 365;
        return L(years === 1 ? "1 year" : `${years} years`, years === 1 ? "1 sano" : `${years} sano`);
    }
    if (value % 30 === 0) {
        const months = value / 30;
        return L(months === 1 ? "1 month" : `${months} months`, months === 1 ? "1 bil" : `${months} bilood`);
    }
    return L(`${value} days`, `${value} maalmood`);
}

export function productGrid(cards, options = {}) {
    const grid = node("div", "store-grid");
    for (const card of cards) grid.append(productCard(card, options));
    return grid;
}

export function sectionHeading(title, description = "", actionHref = "", actionLabel = "") {
    const header = node("div", "store-section-head");
    const text = node("div", "", [node("h2", "", title), description ? node("p", "muted", description) : null]);
    header.append(text);
    if (actionHref) {
        const action = node("a", "store-text-link", [actionLabel, icon("arrow-right", "icon icon-small")]);
        action.href = actionHref;
        header.append(action);
    }
    return header;
}

/** A browser-generated key that makes a repeated submission return the first result. */
export function newIdempotencyKey() {
    const bytes = new Uint8Array(16);
    window.crypto.getRandomValues(bytes);
    return Array.from(bytes, (b) => b.toString(16).padStart(2, "0")).join("");
}

export function paymentMethodLabel(method) {
    const labels = {
        evc_plus: ["EVC Plus (simulated)", "EVC Plus (jilid)"],
        zaad: ["ZAAD (simulated)", "ZAAD (jilid)"],
        edahab: ["eDahab (simulated)", "eDahab (jilid)"],
        pay_at_store: ["Pay at the store", "Ka bixi dukaanka"]
    };
    return labels[method] ? L(...labels[method]) : String(method ?? "—");
}

export function orderStatusLabel(status) {
    const labels = {
        pending: ["Waiting for payment", "Sugaya lacag-bixin"],
        confirmed: ["Confirmed", "La xaqiijiyey"],
        preparing: ["Being prepared", "Waa la diyaarinayaa"],
        ready_for_pickup: ["Ready for pickup", "Diyaar u ah in laga qaado"],
        out_for_delivery: ["Out for delivery", "Waa la soo gaarsiinayaa"],
        delivered: ["Delivered", "La gaarsiiyey"],
        completed: ["Completed", "La dhammaystiray"],
        cancelled: ["Cancelled", "La joojiyey"],
        returned: ["Returned", "La soo celiyey"],
        refunded: ["Refunded", "Lacagta waa la celiyey"]
    };
    return labels[status] ? L(...labels[status]) : String(status ?? "—");
}

export function paymentStatusLabel(status) {
    const labels = {
        unpaid: ["Not paid", "Lama bixin"],
        paid: ["Paid (simulated)", "La bixiyey (jilid)"],
        partially_refunded: ["Partly refunded (simulated)", "Qayb ahaan loo celiyey (jilid)"],
        refunded: ["Refunded (simulated)", "La celiyey (jilid)"]
    };
    return labels[status] ? L(...labels[status]) : String(status ?? "—");
}

export function zoneName(zone) {
    return getLanguage() === "so" ? zone.nameSo || zone.nameEn : zone.nameEn;
}
