/*
 * Product pictures for the workspace screens. RC4: when the record carries the
 * product's photo (API field "image": a thumbnail URL, or an image object with
 * thumbUrl/url; catalogue records use "primaryImage"), the photo is shown.
 * Otherwise, or if the photo cannot be loaded, a local drawing is chosen from
 * the stored product details. Category names are free text, so matching is
 * normalised and tolerant of plural forms, spacing and common Somali terms.
 * Stored data is never changed.
 */

const imageBase = "assets/images/products/";

export const productImageKeys = [
    "smartphone", "laptop", "tablet", "television", "speaker",
    "headphones", "smartwatch", "accessory", "device"
];

// Order matters: accessories first ("phone charger" is an accessory), then
// more specific device types before general ones.
const rules = [
    ["accessory", /\b(accessor(y|ies)|chargers?|cables?|power ?banks?|adapters?|phone cases?|qalab(ka)?)\b/],
    ["smartwatch", /\b(smart ?watch(es)?|watch(es)?|wearables?|saacad(da)?)\b/],
    ["headphones", /\b(head ?phones?|ear ?phones?|ear ?buds?|buds|headsets?|airpods|dhegaha)\b/],
    ["speaker", /\b(speakers?|sound ?bars?|soundbar|boombox|af ?hayeen|codbaahiye)\b/],
    ["television", /\b(tv|tvs|televisions?|smart ?tv|telefishin(ka)?|telefishan)\b/],
    ["tablet", /\b(tablets?|ipad|tab|taablet)\b/],
    ["laptop", /\b(laptops?|notebooks?|macbook|computers?|pc|kombiyuutar|kumbuyuutar)\b/],
    ["smartphone", /\b(smart ?phones?|phones?|mobiles?|handsets?|iphone|telefoon(ka)?|moobil)\b/]
];

// Categories that describe a family rather than a device type.
const broadCategories = new Set(["", "audio", "electronics", "electronic", "devices", "device", "other", "general", "misc"]);

const skuPrefixes = { PH: "smartphone", LT: "laptop", TB: "tablet", TV: "television", AU: "speaker", WT: "smartwatch", AC: "accessory" };

function normalise(value) {
    return String(value ?? "")
        .normalize("NFKD")
        .replace(/[\u0300-\u036f]/g, "")
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, " ")
        .trim();
}

function classify(text) {
    for (const [key, pattern] of rules) {
        if (pattern.test(text)) return key;
    }
    return null;
}

/** Returns one of productImageKeys for a product-like record. */
export function productImageKey(record) {
    const category = normalise(record?.category);
    if (!broadCategories.has(category)) {
        const fromCategory = classify(category);
        if (fromCategory) return fromCategory;
    }
    const details = normalise([record?.model, record?.description, record?.brand].join(" "));
    const fromDetails = classify(details);
    if (fromDetails) return fromDetails;
    const prefix = String(record?.sku ?? "").toUpperCase().match(/^([A-Z]{2})-/)?.[1];
    if (prefix && skuPrefixes[prefix]) return skuPrefixes[prefix];
    if (category === "audio") return "speaker";
    return "device";
}

export function productImageSrc(record) {
    return `${imageBase}${productImageKey(record)}.svg`;
}

/**
 * URL of the product photo carried by a record, or null. Accepts the API's
 * thumbnail URL string ("image") and image objects ({thumbUrl, url}); the
 * smaller thumbnail is preferred.
 */
export function productPhotoUrl(record) {
    for (const candidate of [record?.image, record?.primaryImage, record?.product?.image]) {
        if (typeof candidate === "string" && candidate.trim() !== "") return candidate;
        if (candidate && typeof candidate === "object") {
            const url = candidate.thumbUrl || candidate.url;
            if (typeof url === "string" && url.trim() !== "") return url;
        }
    }
    return null;
}

/**
 * Decorative product image; the product name is always shown as text beside it.
 * size: "xs" (chips), "sm" (table rows), "md" (cards) or "lg" (detail and warranty card).
 * The photo is shown whole (object-fit: contain); the drawing replaces it if it fails to load.
 */
export function productImage(record, size = "sm") {
    const image = document.createElement("img");
    image.className = `product-media product-media-${size}`;
    const photo = productPhotoUrl(record);
    const drawing = productImageSrc(record);
    image.src = photo ?? drawing;
    if (photo) image.classList.add("product-media-photo");
    image.alt = "";
    image.loading = "lazy";
    image.decoding = "async";
    image.width = size === "lg" ? 96 : size === "md" ? 56 : 40;
    image.height = image.width;
    image.addEventListener("error", function fallback() {
        if (image.classList.contains("product-media-photo")) {
            // Missing or broken photo: show the drawing for the product's type instead.
            image.classList.remove("product-media-photo");
            image.src = drawing;
            return;
        }
        image.removeEventListener("error", fallback);
        if (!image.src.endsWith("device.svg")) image.src = `${imageBase}device.svg`;
    });
    return image;
}
