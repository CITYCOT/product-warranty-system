import { getLanguage } from "./i18n.js";

/*
 * Shared display formatting. Values arrive from the API as ISO dates
 * (YYYY-MM-DD) or database date-times (YYYY-MM-DD HH:MM:SS). Raw values are
 * never shown when a readable form is available.
 */

function locale() {
    return getLanguage() === "so" ? "so-SO" : "en-GB";
}

function parseDate(value) {
    if (typeof value !== "string" || value.trim() === "") return null;
    const text = value.trim();
    let date;
    if (/^\d{4}-\d{2}-\d{2}$/.test(text)) {
        date = new Date(`${text}T00:00:00`);
    } else if (/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/.test(text)) {
        date = new Date(text.replace(" ", "T"));
    } else {
        date = new Date(text);
    }
    return Number.isNaN(date.getTime()) ? null : date;
}

export function formatDate(value) {
    const date = parseDate(value);
    if (!date) return "—";
    return new Intl.DateTimeFormat(locale(), { day: "numeric", month: "short", year: "numeric" }).format(date);
}

export function formatDateTime(value) {
    const date = parseDate(value);
    if (!date) return "—";
    if (/^\d{4}-\d{2}-\d{2}$/.test(String(value).trim())) return formatDate(value);
    return new Intl.DateTimeFormat(locale(), {
        day: "numeric",
        month: "short",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit"
    }).format(date);
}

export function formatNumber(value) {
    const number = Number(value);
    if (!Number.isFinite(number)) return "—";
    return new Intl.NumberFormat(getLanguage() === "so" ? "so-SO" : "en").format(number);
}

/** Whole days from today until an ISO date; negative when the date has passed. */
export function daysUntil(value) {
    const date = parseDate(value);
    if (!date) return null;
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    return Math.round((date.getTime() - today.getTime()) / 86400000);
}

const referencePrefixes = {
    warranty: "W",
    claim: "CLM",
    repair: "RPR",
    replacement: "RPL",
    item: "ITM",
    customer: "CUS",
    product: "PRD"
};

/** Human-friendly record reference, e.g. W-000012. */
export function referenceNumber(kind, id) {
    const number = Number(id);
    if (!Number.isInteger(number) || number < 1) return "—";
    return `${referencePrefixes[kind] ?? "#"}-${String(number).padStart(6, "0")}`;
}

/** Accepts "RPR-000012", "#12" or "12" and returns "12", or "" when invalid. */
export function parseReference(value) {
    const match = String(value ?? "").trim().match(/^(?:[A-Za-z]{1,4}-?|#)?0*(\d{1,18})$/);
    return match && Number(match[1]) > 0 ? match[1] : "";
}

/** IMEI grouped as TAC · serial · check digit for readability. */
export function formatImei(value) {
    const text = String(value ?? "").trim();
    if (!/^\d{15}$/.test(text)) return text || "—";
    return `${text.slice(0, 2)} ${text.slice(2, 8)} ${text.slice(8, 14)} ${text.slice(14)}`;
}

/** Long opaque codes are split into blocks of four for reading aloud or comparing. */
export function formatLongCode(value) {
    const text = String(value ?? "").trim();
    return text.replace(/(.{4})(?=.)/g, "$1 ");
}

export function initials(name) {
    return String(name ?? "")
        .trim()
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => Array.from(part)[0] ?? "")
        .join("")
        .toLocaleUpperCase() || "—";
}

export function productName(record) {
    const name = [record?.brand, record?.model]
        .filter((part) => typeof part === "string" && part.trim() !== "")
        .join(" ");
    return name || "—";
}
