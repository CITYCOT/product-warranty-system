import qrcode from "../vendor/qrcode-generator/qrcode.js";
import { formatLongCode } from "./format.js";
import { button, localText, node } from "./module-ui.js";
import { showToast } from "./ui.js";

/*
 * Warranty QR codes, drawn locally with the bundled qrcode-generator library
 * (MIT, see assets/vendor/README.md). Nothing is sent to an external service.
 *
 * Security: the verification token is returned by the API only once (after
 * registration, replacement finalization or reissue). It is kept in memory and
 * in the page only while that screen is open: never written to localStorage,
 * sessionStorage, cookies, the URL of this page or the console.
 */

const SVG_NS = "http://www.w3.org/2000/svg";
const TOKEN_PATTERN = /^[a-f0-9]{64}$/;

/** Accepts only an http(s) verification link that carries a valid #token= fragment. */
export function safeVerificationUrl(value) {
    try {
        const url = new URL(String(value ?? ""), window.location.href);
        const token = new URLSearchParams(url.hash.replace(/^#/, "")).get("token") ?? "";
        if (!["http:", "https:"].includes(url.protocol) || !TOKEN_PATTERN.test(token)) return "";
        return url.href;
    } catch {
        return "";
    }
}

/** Builds the module matrix for a text, with error correction level M (15% damage tolerance). */
function qrMatrix(text) {
    const code = qrcode(0, "M");
    code.addData(text);
    code.make();
    const count = code.getModuleCount();
    const rows = [];
    for (let row = 0; row < count; row += 1) {
        const line = [];
        for (let col = 0; col < count; col += 1) line.push(code.isDark(row, col));
        rows.push(line);
    }
    return rows;
}

/** Scannable SVG QR code (dark modules on white, 4-module quiet zone). */
export function qrSvg(text, label) {
    const matrix = qrMatrix(text);
    const margin = 4;
    const size = matrix.length + margin * 2;
    const svg = document.createElementNS(SVG_NS, "svg");
    svg.setAttribute("viewBox", `0 0 ${size} ${size}`);
    svg.setAttribute("class", "qr-image");
    svg.setAttribute("role", "img");
    svg.setAttribute("aria-label", label);
    svg.setAttribute("shape-rendering", "crispEdges");
    const background = document.createElementNS(SVG_NS, "rect");
    background.setAttribute("width", String(size));
    background.setAttribute("height", String(size));
    background.setAttribute("fill", "#ffffff");
    svg.append(background);
    let path = "";
    matrix.forEach((line, row) => {
        line.forEach((dark, col) => {
            if (dark) path += `M${col + margin} ${row + margin}h1v1h-1z`;
        });
    });
    const modules = document.createElementNS(SVG_NS, "path");
    modules.setAttribute("d", path);
    modules.setAttribute("fill", "#000000");
    svg.append(modules);
    return svg;
}

/** PNG data of the QR code for download (8 pixels per module). */
export function qrPngBlob(text, scale = 8) {
    const matrix = qrMatrix(text);
    const margin = 4;
    const size = (matrix.length + margin * 2) * scale;
    const canvas = document.createElement("canvas");
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext("2d");
    context.fillStyle = "#ffffff";
    context.fillRect(0, 0, size, size);
    context.fillStyle = "#000000";
    matrix.forEach((line, row) => {
        line.forEach((dark, col) => {
            if (dark) context.fillRect((col + margin) * scale, (row + margin) * scale, scale, scale);
        });
    });
    return new Promise((resolve) => canvas.toBlob((blob) => resolve(blob), "image/png"));
}

function downloadBlob(blob, filename) {
    const url = URL.createObjectURL(blob);
    const anchor = node("a");
    anchor.href = url;
    anchor.download = filename;
    document.body.append(anchor);
    anchor.click();
    anchor.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/**
 * Prints only the given element. Adds a class that the print stylesheet uses
 * to hide everything else, and removes it after the print dialog closes.
 */
export function printElement(element) {
    element.classList.add("print-target");
    document.body.classList.add("print-isolated");
    const reset = () => {
        element.classList.remove("print-target");
        document.body.classList.remove("print-isolated");
        window.removeEventListener("afterprint", reset);
    };
    window.addEventListener("afterprint", reset);
    window.print();
    // Some browsers do not fire afterprint; reset on the next interaction.
    window.setTimeout(() => document.addEventListener("pointerdown", reset, { once: true }), 500);
}

/**
 * Panel with the QR image, the code printed beneath it, and copy, download and
 * print actions. `reference` is the human warranty reference (e.g. W-000012).
 */
export function createQrPanel({ verificationUrl, token, reference, heading, note }) {
    const url = safeVerificationUrl(verificationUrl);
    const panel = node("section", "qr-panel");
    if (!url || !TOKEN_PATTERN.test(String(token ?? ""))) {
        panel.append(node("p", "inline-error", localText(
            "The QR code could not be prepared. Reissue the code from the warranty card.",
            "Koodhka QR lama diyaarin karin. Dib u bixi koodhka kaarka dammaanadda."
        )));
        return panel;
    }
    const printable = node("div", "qr-printable");
    const title = node("p", "qr-panel-title", heading ?? localText("Warranty verification QR code", "Koodhka QR ee xaqiijinta dammaanadda"));
    const image = node("div", "qr-image-frame");
    image.append(qrSvg(url, localText(`QR code for warranty ${reference}`, `Koodhka QR ee dammaanadda ${reference}`)));
    const code = node("p", "verification-code-value", formatLongCode(token));
    const caption = node("p", "qr-caption", localText(
        `${reference} · Scan with a phone camera, or enter the code at the Dammaanad verification page.`,
        `${reference} · Ku baar kamaradda taleefanka, ama geli koodhka bogga xaqiijinta Dammaanad.`
    ));
    printable.append(title, image, code, caption);
    panel.append(printable);
    panel.append(node("p", "field-help qr-once-note", note ?? localText(
        "For security this code is shown only now. Print it, download it or give it to the customer before leaving this page. If it is lost, reissue a new code; the old one then stops working.",
        "Ammaan awgeed koodhkan hadda oo keliya ayaa la muujinayaa. Daabac, soo deji ama sii macmiilka ka hor intaadan bogga ka bixin. Haddii uu lumo, bixi koodh cusub; kii hore wuu joogsanayaa."
    )));
    const actions = node("div", "module-actions no-print");
    const copy = button(localText("Copy verification link", "Koobi xiriirka xaqiijinta"));
    copy.addEventListener("click", async () => {
        try {
            await navigator.clipboard.writeText(url);
            showToast(localText("Verification link copied.", "Xiriirka xaqiijinta waa la koobiyey."));
        } catch {
            showToast(localText("Copying is not available here. Select the code and copy it manually.", "Koobigu halkan ma shaqaynayo. Dooro koodhka oo gacanta ku koobi."), "error");
        }
    });
    const download = button(localText("Download QR image", "Soo deji sawirka QR"));
    download.addEventListener("click", async () => {
        const blob = await qrPngBlob(url);
        if (blob) downloadBlob(blob, `dammaanad-${reference}-qr.png`);
    });
    const print = button(localText("Print QR code", "Daabac koodhka QR"));
    print.addEventListener("click", () => printElement(printable));
    actions.append(copy, download, print);
    panel.append(actions);
    return panel;
}
