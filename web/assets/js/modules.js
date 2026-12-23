import { renderCustomerModule, renderProductModule } from "./records.js";
import { renderWarrantyModule, renderQrVerification } from "./warranties.js";
import { renderClaimModule, renderRepairModule, renderReplacementModule } from "./service.js";
import { renderAdminModule } from "./admin.js";
import { localText, node } from "./module-ui.js";
import { renderPublicQrForm } from "./warranties.js";

let activeCleanup = null;
let publicCleanup = null;

const moduleTitles = {
    customers: ["Customer directory", "Hagaha macaamiisha"],
    products: ["Product catalog", "Kaydka alaabta"],
    "warranty-registration": ["Register a warranty", "Diiwaangeli dammaanad"],
    "warranty-lookup": ["Warranty lookup", "Raadi dammaanad"],
    "qr-verification": ["QR verification", "Hubinta QR"],
    claims: ["Claims and service", "Codsiyada iyo adeegga"],
    "repairs": ["Repair updates", "Cusboonaysiinta dayactirka"],
    replacements: ["Replacement requests", "Codsiyada beddelka"],
    reports: ["Warranty reports", "Warbixinnada dammaanadda"],
    "users-and-roles": ["Users and roles", "Isticmaalayaasha iyo doorarka"],
    settings: ["Preferences and integration status", "Doorbidyada iyo xaaladda isku-xirka"],
    "my-warranties": ["My warranties", "Dammaanadahayga"],
    "submit-claim": ["Submit a claim", "Gudbi codsi"],
    "claim-tracking": ["Claim tracking", "La socodka codsiga"],
    profile: ["My profile", "Xogtayda"]
};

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
        else if (["reports", "users-and-roles", "settings", "profile"].includes(module)) {
            cleanup = await renderAdminModule(root, module, user);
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
        root.replaceChildren();
        const panel = node("section", "surface-card module-error");
        panel.append(
            node("h2", "", localText("This screen could not be loaded", "Boggan lama soo rari karin")),
            node("p", "muted", error instanceof Error ? error.message : localText(
                "An unexpected error occurred.", "Cilad lama filaan ah ayaa dhacday."
            ))
        );
        const retry = node("button", "button button-secondary", localText("Try again", "Mar kale isku day"));
        retry.type = "button";
        retry.addEventListener("click", () => void renderModule(module, user));
        panel.append(retry);
        root.append(panel);
    }
    const currentLabel = document.getElementById("currentPageLabel");
    if (currentLabel && moduleTitles[module]) currentLabel.textContent = localText(...moduleTitles[module]);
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
        if (token) token.value = previousToken;
    } catch {
        root.replaceChildren(node("p", "inline-error", localText(
            "The verification screen could not be initialized.", "Shaashadda hubinta lama bilaabi karin."
        )));
    }
}
