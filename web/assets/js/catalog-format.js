/*
 * Display helpers for the catalog and inventory screens (Lab 06 Phase 6B).
 * Pure functions apart from the current language, so tests/frontend.html
 * checks them directly. Prices arrive from the API as exact strings
 * ("1234.50") and are formatted as text, never through floating point.
 */
import { localText, node } from "./module-ui.js";

export const inventoryStatuses = ["in_stock", "reserved", "sold", "returned", "under_repair", "replaced", "damaged", "unavailable"];
export const catalogConditions = ["new", "used", "refurbished"];
export const acquisitionSources = ["supplier", "trade_in", "customer_return", "other"];
export const specificationKeys = ["processor", "display", "battery", "rearCamera", "frontCamera", "operatingSystem", "connectivity", "weight"];
export const imageTypes = ["image/jpeg", "image/png", "image/webp"];
export const imageMaxBytes = 5 * 1024 * 1024;

const statusText = {
    in_stock: ["In stock", "Bakhaarka ku jira"],
    reserved: ["Reserved", "La xijisay"],
    sold: ["Sold", "La iibiyey"],
    returned: ["Returned", "La soo celiyey"],
    under_repair: ["Under repair", "Dayactir ku jira"],
    replaced: ["Issued as replacement", "Beddel ahaan loo bixiyey"],
    damaged: ["Damaged", "Waxyeelloobay"],
    unavailable: ["Unavailable", "Lama heli karo"]
};

const bandText = {
    in_stock: ["In stock", "Waa la heli karaa"],
    low_stock: ["Low stock", "Kaydku wuu yar yahay"],
    out_of_stock: ["Out of stock", "Kaydku wuu dhammaaday"],
    not_for_sale: ["No active variant", "Nooc firfircoon ma leh"]
};

/** Shown next to a product's band when units are available but some active variants are sold out. */
export const someVariantsUnavailableText = ["Some variants unavailable", "Noocyada qaar waa dhammaadeen"];

const conditionText = {
    new: ["New", "Cusub"],
    used: ["Used", "La isticmaalay"],
    refurbished: ["Refurbished", "Dib loo habeeyey"]
};

const productStatusText = {
    draft: ["Draft", "Qabyo"],
    published: ["Published", "La daabacay"],
    archived: ["Archived", "Meel la dhigay"]
};

const sourceText = {
    supplier: ["Supplier", "Alaab-qeybiye"],
    trade_in: ["Trade-in", "Is-weydaarsi"],
    customer_return: ["Customer return", "Macmiil soo celiyey"],
    other: ["Other", "Kale"]
};

const specificationText = {
    processor: ["Processor", "Habrogeeye"],
    display: ["Display", "Shaashad"],
    battery: ["Battery", "Baytari"],
    rearCamera: ["Rear camera", "Kamarada dambe"],
    frontCamera: ["Front camera", "Kamarada hore"],
    operatingSystem: ["Operating system", "Nidaamka hawlgalka"],
    connectivity: ["Connectivity", "Isku xirnaanta"],
    weight: ["Weight", "Miisaan"]
};

const pick = (table, key) => (table[key] ? localText(...table[key]) : String(key ?? "—"));

export const inventoryStatusLabel = (status) => pick(statusText, status);
export const stockBandLabel = (band) => pick(bandText, band);
export const conditionLabel = (condition) => pick(conditionText, condition);
export const productStatusLabel = (status) => pick(productStatusText, status);
export const acquisitionSourceLabel = (source) => pick(sourceText, source);
export const specificationLabel = (key) => pick(specificationText, key);

/** "1234.5" or "1234.50" -> "$1,234.50"; anything else -> "—". */
export function formatMoney(value) {
    const text = value === null || value === undefined ? "" : String(value).trim();
    const match = /^(-?)(\d+)(?:\.(\d{1,2}))?$/.exec(text);
    if (!match) return "—";
    const whole = match[2].replace(/^0+(?=\d)/, "").replace(/\B(?=(\d{3})+(?!\d))/g, ",");
    return `${match[1]}$${whole}.${(match[3] ?? "").padEnd(2, "0")}`;
}

/** Selling price with the original price and discount when there is a sale price. */
export function priceSummary(variant) {
    if (!variant) return "—";
    if (variant.salePrice && variant.discountPercent > 0) {
        return localText(
            `${formatMoney(variant.price)} (was ${formatMoney(variant.listPrice)}, ${variant.discountPercent}% off)`,
            `${formatMoney(variant.price)} (hore ${formatMoney(variant.listPrice)}, ${variant.discountPercent}% dhimis)`
        );
    }
    return formatMoney(variant.price ?? variant.listPrice);
}

/** Discount the editor previews from the two price fields; null when not a valid discount. */
export function previewDiscount(listPrice, salePrice) {
    const cents = (value) => {
        const match = /^(\d{1,8})(?:\.(\d{1,2}))?$/.exec(String(value ?? "").trim());
        return match ? Number(match[1]) * 100 + Number((match[2] ?? "0").padEnd(2, "0")) : null;
    };
    const list = cents(listPrice);
    const sale = cents(salePrice);
    if (list === null || sale === null || list <= 0 || sale <= 0 || sale >= list) return null;
    return { amountCents: list - sale, percent: Math.floor(((list - sale) * 100) / list) };
}

/** Coloured stock status badge (one of inventoryStatuses). */
export function inventoryStatusBadge(status) {
    const value = inventoryStatuses.includes(status) ? status : "unknown";
    return node("span", `status-badge stock-status stock-${value}`, inventoryStatusLabel(status));
}

/** Availability band badge, optionally with the number of units in stock. */
export function stockBandBadge(band, available = null) {
    const value = Object.hasOwn(bandText, band) ? band : "unknown";
    const label = stockBandLabel(band);
    const text = available === null || available === undefined ? label : `${label} · ${available}`;
    return node("span", `status-badge stock-band band-${value}`, text);
}

/** Separate indicator: units are available, but at least one active variant is sold out. */
export function someVariantsUnavailableBadge() {
    return node("span", "status-badge stock-band band-partial", localText(...someVariantsUnavailableText));
}

/**
 * Product-level stock badges: the band with the number of units available
 * (none for a product without active variants) and, when some active
 * variants are sold out while others have units, the separate indicator.
 */
export function productStockBadges(stock) {
    const badges = [stockBandBadge(stock?.band, (stock?.activeVariants ?? 0) > 0 ? (stock?.available ?? 0) : null)];
    if (stock?.someVariantsUnavailable === true) badges.push(someVariantsUnavailableBadge());
    return badges;
}

export function productStatusBadge(status) {
    const value = Object.hasOwn(productStatusText, status) ? status : "unknown";
    return node("span", `status-badge catalog-status catalog-${value}`, productStatusLabel(status));
}

/**
 * Checks a chosen image before uploading. Returns "" when it may be sent, or
 * a short message. The server checks the real content again.
 */
export function imageFileProblem(file) {
    if (!file) return localText("Choose an image file.", "Dooro fayl sawir ah.");
    if (!imageTypes.includes(file.type)) {
        return localText("Use a JPEG, PNG or WebP image.", "Isticmaal sawir JPEG, PNG ama WebP ah.");
    }
    if (file.size > imageMaxBytes) {
        return localText("The image is larger than 5 MB.", "Sawirku wuu ka weyn yahay 5 MB.");
    }
    if (file.size === 0) return localText("The file is empty.", "Faylku waa madhan yahay.");
    return "";
}

/** Localised product name: the catalog name or brand and model. */
export function catalogProductName(product) {
    return product?.name || [product?.brand, product?.model].filter(Boolean).join(" ") || "—";
}

/** Category name in the current language, falling back to the stored text. */
export function categoryName(product) {
    return localText(product?.categoryNameEn ?? product?.category ?? "—", product?.categoryNameSo ?? product?.categoryNameEn ?? product?.category ?? "—");
}

/** Image description in the current language (English is required, Somali optional). */
export function imageAlt(image) {
    return localText(image?.altEn ?? "", image?.altSo || image?.altEn || "");
}
