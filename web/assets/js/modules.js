import { renderCustomerModule, renderProductModule } from "./records.js";
import { renderWarrantyModule, renderQrVerification } from "./warranties.js";
import { renderClaimModule, renderRepairModule, renderReplacementModule } from "./service.js";
import { renderAdminModule } from "./admin.js";
import { renderNotificationCentre } from "./notifications.js";
import { renderCatalogModule } from "./catalog.js";
import { renderInventoryModule } from "./inventory.js";
import { renderCommerceModule } from "./commerce.js";
import { errorMessage } from "./api.js";
import { t } from "./i18n.js";
import { localText, node } from "./module-ui.js";
import { announce } from "./ui.js";
import { renderPublicQrForm } from "./warranties.js";

let activeCleanup = null;
let publicCleanup = null;

const moduleTitles = {
    customers: ["Customer directory", "Hagaha macaamiisha"],
    products: ["Product catalog", "Kaydka alaabta"],
    "warranty-registration": ["Register a warranty", "Diiwaangeli dammaanad"],
    "warranty-lookup": ["Warranty lookup", "Raadi dammaanad"],
    "qr-verification": ["Verify a warranty", "Hubi dammaanadda"],
    claims: ["Claims", "Codsiyada"],
    repairs: ["Repairs", "Dayactirka"],
    replacements: ["Replacement requests", "Codsiyada beddelka"],
    reports: ["Reports", "Warbixinno"],
    "users-and-roles": ["Users and roles", "Isticmaalayaasha iyo doorarka"],
    settings: ["Settings", "Dejinta"],
    "my-warranties": ["My warranties", "Dammaanadahayga"],
    "submit-claim": ["Submit a claim", "Gudbi codsi"],
    "claim-tracking": ["Claim tracking", "La socodka codsiga"],
    profile: ["My profile", "Xogtayda"],
    notifications: ["Notifications", "Ogeysiisyada"],
    catalog: ["Store catalog", "Kaydka dukaanka"],
    inventory: ["Inventory", "Kaydka bakhaarka"],
    orders: ["Orders", "Dalabyada"],
    pos: ["Point of sale", "Goobta iibka"],
    returns: ["Returns", "Celinta"],
    "sales-reports": ["Sales reports", "Warbixinnada iibka"],
    "store-settings": ["Shop settings", "Dejinta dukaanka"],
    "link-reviews": ["Purchase links", "Isku-xidhka iibka"],
    "my-orders": ["My orders", "Dalabyadayda"],
    "my-devices": ["My devices", "Qalabkayga"],
    "my-addresses": ["My addresses", "Cinwaannadayda"],
    "link-purchase": ["Link a store purchase", "Isku xidh iib dukaan"]
};
const commerceModules = ["orders", "pos", "returns", "sales-reports", "store-settings", "link-reviews", "my-orders", "my-devices", "my-addresses", "link-purchase"];

function captureFormState(root) {
    return Array.from(root.querySelectorAll("input[name], select[name], textarea[name]"))
        .map((control) => ({
            form: control.form?.id ?? "",
            name: control.name,
            type: control.type,
            value: control.type === "checkbox" ? control.checked : control.value
        }));
}

function restoreFormState(root, saved) {
    for (const entry of saved) {
        const form = entry.form ? root.querySelector(`#${CSS.escape(entry.form)}`) : root;
        const control = form?.querySelector(`[name="${CSS.escape(entry.name)}"]`);
        if (!control) continue;
        if (entry.type === "checkbox") control.checked = entry.value;
        else control.value = entry.value;
    }
}

export async function renderModule(module, user, options = {}) {
    if (activeCleanup) {
        activeCleanup();
        activeCleanup = null;
    }
    const root = document.getElementById("moduleView");
    if (!root) return;
    const savedState = options.preserveState ? captureFormState(root) : [];
    const id = root.dataset.recordId ?? "";
    root.replaceChildren(node("div", "module-loading", localText("Loading…", "Waa la rarayaa…")));
    let loadFailed = false;
    try {
        let cleanup;
        if (module === "customers") cleanup = await renderCustomerModule(root, id, user);
        else if (module === "products") cleanup = await renderProductModule(root, id, user);
        else if (["warranty-registration", "warranty-lookup", "my-warranties"].includes(module)) {
            cleanup = await renderWarrantyModule(root, module, id, user);
        } else if (module === "qr-verification") cleanup = await renderQrVerification(root);
        else if (["claims", "submit-claim", "claim-tracking"].includes(module)) {
            cleanup = await renderClaimModule(root, module, id, user);
        } else if (module === "repairs") cleanup = await renderRepairModule(root, id, user);
        else if (module === "replacements") cleanup = await renderReplacementModule(root, id, user);
        else if (module === "notifications") cleanup = await renderNotificationCentre(root, user);
        else if (module === "catalog") cleanup = await renderCatalogModule(root, id, user);
        else if (module === "inventory") cleanup = await renderInventoryModule(root, id, user);
        else if (commerceModules.includes(module)) cleanup = await renderCommerceModule(root, module, id, user);
        else if (["reports", "users-and-roles", "settings", "profile"].includes(module)) {
            cleanup = await renderAdminModule(root, module, user, id);
        } else {
            root.replaceChildren(node("p", "inline-error", localText(
                "This module is unavailable.", "Qaybtan lama heli karo."
            )));
        }
        if (typeof cleanup === "function") activeCleanup = cleanup;
        if (savedState.length) {
            restoreFormState(root, savedState);
            for (const form of root.querySelectorAll('form[data-rerun-after-restore="true"]')) {
                form.dispatchEvent(new Event("submit", { bubbles: true, cancelable: true }));
            }
        }
    } catch (error) {
        loadFailed = true;
        root.replaceChildren();
        const panel = node("section", "surface-card module-error");
        panel.append(
            node("h2", "", localText("This screen could not be loaded", "Boggan lama soo rari karin")),
            node("p", "muted", errorMessage(error, t))
        );
        const retry = node("button", "button button-secondary", localText("Try again", "Mar kale isku day"));
        retry.type = "button";
        retry.addEventListener("click", () => void renderModule(module, user));
        panel.append(retry);
        root.append(panel);
    }
    // Phase 5E: one short announcement instead of a live region around the screen.
    if (moduleTitles[module]) {
        announce(loadFailed
            ? localText("This screen could not be loaded", "Boggan lama soo rari karin")
            : t("common.screenReady").replace("{screen}", localText(...moduleTitles[module])));
    }
    const currentLabel = document.getElementById("currentPageLabel");
    if (currentLabel && moduleTitles[module]) {
        const title = localText(...moduleTitles[module]);
        // On detail screens the module crumb is a link back to the list; keep the link.
        const target = currentLabel.querySelector(".breadcrumb-link") ?? currentLabel;
        target.textContent = title;
        const child = document.querySelector(".breadcrumb .breadcrumb-extra .breadcrumb-current")?.textContent;
        document.title = `${title}${child ? ` · ${child}` : ""} | Dammaanad`;
    }
    focusHashTarget(root);
}

/** After an asynchronous render, honour links such as #change-password or #unitLookupForm. */
function focusHashTarget(root) {
    const id = decodeURIComponent(window.location.hash.slice(1));
    if (!id || !/^[A-Za-z][\w-]*$/.test(id)) return;
    const target = document.getElementById(id);
    if (!target || !root.contains(target)) return;
    const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    target.scrollIntoView({ behavior: reduce ? "auto" : "smooth", block: "start" });
    const field = target.matches("input, select, textarea") ? target : target.querySelector("input:not([type=hidden]), select, textarea");
    field?.focus({ preventScroll: true });
}

export async function renderPublicVerification(tokenToPreserve) {
    const root = document.getElementById("publicVerifyRoot");
    if (!root) return;
    const previousToken = typeof tokenToPreserve === "string"
        ? tokenToPreserve
        : root.querySelector('[name="opaqueToken"]')?.value ?? "";
    if (publicCleanup) {
        publicCleanup();
        publicCleanup = null;
    }
    root.replaceChildren();
    try {
        const cleanup = await renderPublicQrForm(root);
        if (typeof cleanup === "function") publicCleanup = cleanup;
        const token = root.querySelector('[name="opaqueToken"]');
        if (token && previousToken) token.value = previousToken;
    } catch {
        root.replaceChildren(node("p", "inline-error", localText(
            "The verification screen could not be initialized.", "Shaashadda hubinta lama bilaabi karin."
        )));
    }
}
