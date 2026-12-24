import { getLanguage } from "./i18n.js";

/*
 * Shared display formatting. Values arrive from the API as ISO dates
 * (YYYY-MM-DD) or database date-times (YYYY-MM-DD HH:MM:SS). Raw values are
 * never shown when a readable form is available.
 *
 * Date-times are stored and returned in UTC (docs/API_DESIGN.md; Phase 5B),
 * so a date-time without a zone is read as UTC and shown in the browser's
 * local time. Plain dates (coverage, purchase) are calendar days, not moments,
 * and are never shifted.
 */

function parseDate(value) {
    if (typeof value !== "string" || value.trim() === "") return null;
    const text = value.trim();
    let date;
    if (/^\d{4}-\d{2}-\d{2}$/.test(text)) {
        date = new Date(`${text}T00:00:00`);
    } else if (/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/.test(text)) {
        date = new Date(`${text.replace(" ", "T")}Z`);
    } else {
        date = new Date(text);
    }
    return Number.isNaN(date.getTime()) ? null : date;
}

/*
 * Somali dates are formatted here rather than with Intl: browser support for
 * the "so" locale is missing or inconsistent, and Intl may fall back to
 * English month names. Example: 15 Janaayo 2026.
 */
export const somaliMonths = ["Janaayo", "Febraayo", "Maarso", "Abriil", "Maajo", "Juun", "Luulyo", "Ogost", "Sebtembar", "Oktoobar", "Nofeembar", "Diseembar"];
export const somaliMonthsShort = ["Jan", "Feb", "Mar", "Abr", "Maj", "Jun", "Luu", "Ogs", "Seb", "Okt", "Nof", "Dis"];
const somaliWeekdays = ["Axad", "Isniin", "Talaado", "Arbaco", "Khamiis", "Jimco", "Sabti"];
// English names are fixed too, so every browser shows "Sep" (newer ICU data
// gives "Sept" for en-GB) and dates look the same everywhere.
const englishMonths = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
const englishMonthsShort = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
const englishWeekdays = ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"];

function monthNames(long) {
    if (getLanguage() === "so") return long ? somaliMonths : somaliMonthsShort;
    return long ? englishMonths : englishMonthsShort;
}

function pad(number) {
    return String(number).padStart(2, "0");
}

/** "15 Jan 2026" / "15 Janaayo 2026" (Somali), "15 Jan 2026" / "15 January 2026" (English). */
export function formatDate(value, { month = "short" } = {}) {
    const date = value instanceof Date ? value : parseDate(value);
    if (!date || Number.isNaN(date.getTime())) return "—";
    return `${date.getDate()} ${monthNames(month === "long")[date.getMonth()]} ${date.getFullYear()}`;
}

export function formatDateTime(value) {
    const date = parseDate(value);
    if (!date) return "—";
    if (/^\d{4}-\d{2}-\d{2}$/.test(String(value).trim())) return formatDate(value);
    return `${formatDate(date)}, ${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/** Month label for charts: "Jan 2026" / "Janaayo 2026" (long) or "Jan" (short, Somali "Jan"). */
export function formatMonth(date, { long = false, year = true } = {}) {
    if (!(date instanceof Date) || Number.isNaN(date.getTime())) return "—";
    const name = monthNames(long)[date.getMonth()];
    return year ? `${name} ${date.getFullYear()}` : name;
}

/** Heading date with weekday: "Wednesday, 23 December 2026" / "Arbaco, 23 Diseembar 2026". */
export function formatLongDate(date = new Date()) {
    const weekdays = getLanguage() === "so" ? somaliWeekdays : englishWeekdays;
    return `${weekdays[date.getDay()]}, ${formatDate(date, { month: "long" })}`;
}

/**
 * English count with the right noun: countText(1, "day", "days") -> "1 day".
 * Somali keeps the singular noun after a number, so Somali strings do not use it.
 */
export function countText(value, one, many) {
    const number = Number(value);
    if (value === null || value === undefined || value === "" || !Number.isFinite(number)) return `— ${many}`;
    return `${formatNumber(number)} ${number === 1 ? one : many}`;
}

/** Grouped whole numbers (1,234) in both languages; "—" for anything that is not a number. */
export function formatNumber(value) {
    if (value === null || value === undefined || value === "") return "—";
    const number = Number(value);
    if (!Number.isFinite(number)) return "—";
    return new Intl.NumberFormat("en-US", { maximumFractionDigits: 1 }).format(number);
}

/** Compact large numbers for chart axes: 1,200 → 1.2k, 2,500,000 → 2.5M. */
export function formatCompactNumber(value) {
    const number = Number(value);
    if (!Number.isFinite(number)) return "—";
    const abs = Math.abs(number);
    if (abs >= 1e6) return `${(number / 1e6).toFixed(abs >= 1e7 ? 0 : 1).replace(/\.0$/, "")}M`;
    if (abs >= 1e4) return `${Math.round(number / 1e3)}k`;
    if (abs >= 1e3) return `${(number / 1e3).toFixed(1).replace(/\.0$/, "")}k`;
    return formatNumber(number);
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
/** IMEI check digit (Luhn), as the API checks it (Phase 5C). */
export function imeiCheckDigitValid(value) {
    const digits = String(value ?? "");
    if (!/^\d{15}$/.test(digits)) return false;
    let sum = 0;
    for (let index = 0; index < 15; index += 1) {
        let digit = Number(digits[14 - index]);
        if (index % 2 === 1) {
            digit *= 2;
            if (digit > 9) digit -= 9;
        }
        sum += digit;
    }
    return sum % 10 === 0;
}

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
