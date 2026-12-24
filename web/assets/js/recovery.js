import { ApiError, apiRequest, errorMessage } from "./api.js";
import { t } from "./i18n.js";
import { passwordChecks, passwordStrength } from "./profile.js";
import { localText } from "./module-ui.js";
import { buildIcon, setButtonLoading } from "./ui.js";

/*
 * Self-service password recovery pages (Phase 5C).
 *
 * forgot-password: POST /auth/password-recovery. The answer is the same for
 * every address, so the page always shows "check your email" and never says
 * whether an account exists.
 *
 * reset-password: the link carries the token in the URL fragment
 * (#token=...). Browsers never send a fragment to a server, and this page
 * removes it from the address bar and the history entry before anything
 * else, so it is not left in history, bookmarks or screenshots. The token is
 * kept only in this module's memory and is cleared after use. After a
 * successful reset the person is NOT signed in: they sign in normally.
 */

/** Reads the token from the fragment, then removes the fragment from the address bar and history. */
export function takeResetToken(location = window.location, history = window.history) {
    const match = /(?:^#|&)token=([A-Za-z0-9_-]{43})(?:&|$)/.exec(location.hash ?? "");
    if ((location.hash ?? "") !== "") {
        try {
            history.replaceState(null, "", `${location.pathname}?page=reset-password`);
        } catch {
            // replaceState unavailable: nothing else to do.
        }
    }
    return match ? match[1] : "";
}

function fill(template, values) {
    return Object.entries(values).reduce((text, [key, value]) => text.split(`{${key}}`).join(String(value)), template);
}

function element(tag, className = "", text = "") {
    const item = document.createElement(tag);
    if (className) item.className = className;
    if (text) item.textContent = text;
    return item;
}

function setMessage(output, message) {
    if (!output) return;
    output.hidden = !message;
    output.textContent = message;
}

// ---------------------------------------------------------------------------
// forgot-password

export function initializeRecoveryRequest() {
    const form = document.getElementById("recoveryForm");
    const email = document.getElementById("recoveryEmail");
    const emailError = document.getElementById("recoveryEmailError");
    const submit = document.getElementById("recoverySubmit");
    const errorOutput = document.getElementById("recoveryError");
    const requestView = document.getElementById("recoveryRequestView");
    const sentView = document.getElementById("recoverySentView");
    const sentBody = document.getElementById("recoverySentBody");
    const again = document.getElementById("recoveryAgain");
    if (!form || !email || !emailError || !submit || !requestView || !sentView || !sentBody) return;
    let sentTo = "";
    let minutes = 30;
    const showSent = () => {
        sentBody.textContent = fill(t("recovery.sentBody"), { email: sentTo, minutes });
    };
    email.addEventListener("input", () => {
        email.removeAttribute("aria-invalid");
        emailError.textContent = "";
    });
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        setMessage(errorOutput, "");
        const value = email.value.trim();
        if (!value || !email.validity.valid) {
            email.setAttribute("aria-invalid", "true");
            emailError.textContent = t("login.emailRequired");
            email.focus();
            return;
        }
        setButtonLoading(submit, true);
        const label = submit.querySelector("span");
        if (label) label.textContent = t("recovery.sending");
        try {
            const response = await apiRequest("/auth/password-recovery", {
                method: "POST",
                body: { email: value, language: document.documentElement.lang === "so" ? "so" : "en" },
                csrf: false,
                authRequired: false
            });
            minutes = Number(response.data?.expiresInMinutes) || 30;
            sentTo = value;
            showSent();
            requestView.hidden = true;
            sentView.hidden = false;
            sentView.focus();
        } catch (error) {
            setMessage(errorOutput, error instanceof ApiError && error.status === 422
                ? t("login.emailRequired")
                : errorMessage(error, t));
            email.focus();
        } finally {
            setButtonLoading(submit, false);
            if (label) label.textContent = t("recovery.submit");
        }
    });
    again?.addEventListener("click", () => {
        sentView.hidden = true;
        requestView.hidden = false;
        email.select();
        email.focus();
    });
    document.addEventListener("dammaanad:language-changed", () => {
        if (!sentView.hidden) showSent();
    });
    // Prefill from the sign-in page (?email= is never used: the address is not put in URLs).
    form.dataset.ready = "true";
}

// ---------------------------------------------------------------------------
// reset-password

function passwordInput(id, labelKey, placeholderKey, autocomplete, describedBy, signal) {
    const field = element("div", "form-field");
    const label = element("label", "", t(labelKey));
    label.htmlFor = id;
    label.dataset.i18n = labelKey;
    const wrapper = element("div", "input-with-icon");
    wrapper.append(buildIcon("lock"));
    const input = document.createElement("input");
    input.id = id;
    input.name = id;
    input.type = "password";
    input.autocomplete = autocomplete;
    input.maxLength = 1024;
    input.required = true;
    input.placeholder = t(placeholderKey);
    input.dataset.i18nPlaceholder = placeholderKey;
    input.setAttribute("aria-describedby", describedBy);
    const toggle = element("button", "password-toggle");
    toggle.type = "button";
    toggle.setAttribute("aria-pressed", "false");
    const toggleLabel = () => {
        const hidden = input.type === "password";
        toggle.setAttribute("aria-label", hidden ? t("login.showPassword") : t("login.hidePassword"));
        toggle.title = toggle.getAttribute("aria-label");
        toggle.replaceChildren(buildIcon(hidden ? "eye" : "eye-off"));
    };
    toggle.addEventListener("click", () => {
        input.type = input.type === "password" ? "text" : "password";
        toggle.setAttribute("aria-pressed", String(input.type === "text"));
        toggleLabel();
        input.focus();
    });
    toggleLabel();
    document.addEventListener("dammaanad:language-changed", toggleLabel, { signal });
    wrapper.append(input, toggle);
    field.append(label, wrapper);
    return { field, input };
}

function stateView({ icon, tone, titleKey, bodyKey, actionHref, actionKey }) {
    const view = element("div", "recovery-state");
    view.tabIndex = -1;
    const badge = element("span", `recovery-state-icon ${tone}`);
    badge.setAttribute("aria-hidden", "true");
    badge.append(buildIcon(icon, "icon icon-large"));
    const title = element("h2", "recovery-title", t(titleKey));
    title.dataset.i18n = titleKey;
    const body = element("p", "recovery-state-body", t(bodyKey));
    body.dataset.i18n = bodyKey;
    const action = element("a", "button button-primary button-wide", t(actionKey));
    action.href = actionHref;
    action.dataset.i18n = actionKey;
    view.append(badge, title, body, action);
    return view;
}

function showInvalid(root, bodyKey = "reset.invalidBody") {
    const view = stateView({ icon: "alert", tone: "is-warning", titleKey: "reset.invalidTitle", bodyKey, actionHref: "?page=forgot-password", actionKey: "reset.requestNew" });
    view.id = "resetInvalid";
    root.replaceChildren(view);
    view.focus();
}

function showSuccess(root) {
    const view = stateView({ icon: "shield-check", tone: "is-success", titleKey: "reset.successTitle", bodyKey: "reset.successBody", actionHref: "?page=login", actionKey: "reset.signIn" });
    view.id = "resetSuccess";
    root.replaceChildren(view);
    // One clear way forward: the primary "Go to sign in" button. The secondary
    // "Back to sign in" link would lead to the same page.
    const back = document.querySelector(".recovery-back");
    if (back) back.hidden = true;
    view.focus();
}

/**
 * Shows the new-password form for one reset link. `run` belongs to that link:
 * run.token holds the token in memory, run.signal ends this form's document
 * listeners and run.isCurrent() turns false once another link has been opened.
 */
function resetForm(root, run, maskedEmail) {
    const { token, signal, isCurrent } = run;
    const wrapper = element("div", "recovery-reset-form");
    const heading = element("div", "login-heading");
    const mark = element("span", "recovery-mark");
    mark.setAttribute("aria-hidden", "true");
    mark.append(buildIcon("key", "icon icon-large"));
    const eyebrow = element("p", "eyebrow", t("recovery.eyebrow"));
    eyebrow.dataset.i18n = "recovery.eyebrow";
    const title = element("h2", "recovery-title", t("reset.title"));
    title.dataset.i18n = "reset.title";
    title.tabIndex = -1;
    const subtitle = element("p", "muted");
    const renderSubtitle = () => { subtitle.textContent = fill(t("reset.subtitle"), { email: maskedEmail }); };
    renderSubtitle();
    heading.append(mark, eyebrow, title, subtitle);

    const form = element("form", "form-stack");
    form.id = "resetForm";
    form.noValidate = true;
    const next = passwordInput("newPassword", "reset.newPassword", "reset.newPlaceholder", "new-password", "resetStrength resetChecklist", signal);
    const confirm = passwordInput("confirmPassword", "reset.confirmPassword", "reset.confirmPlaceholder", "new-password", "resetConfirmError", signal);
    const meter = element("div", "password-meter");
    meter.id = "resetStrength";
    meter.setAttribute("aria-live", "polite");
    const meterBar = element("span", "password-meter-bar");
    const meterLabel = element("span", "password-meter-label");
    meter.append(meterBar, meterLabel);
    const checklist = element("ul", "password-checklist");
    checklist.id = "resetChecklist";
    const confirmError = element("p", "field-error");
    confirmError.id = "resetConfirmError";
    confirmError.setAttribute("aria-live", "polite");
    const formError = element("p", "form-message form-message-error");
    formError.setAttribute("role", "alert");
    formError.hidden = true;
    const submit = element("button", "button button-primary button-wide login-submit");
    submit.type = "submit";
    submit.id = "resetSubmit";
    const submitLabel = element("span", "", t("reset.submit"));
    submit.append(submitLabel);
    // The masked address cannot be used by the policy check; the server checks the real one.
    const update = () => {
        const value = next.input.value;
        const strength = passwordStrength(value);
        meter.dataset.level = value ? strength.level : "";
        meterLabel.textContent = value ? localText(`Strength: ${strength.label}`, `Adkaanta: ${strength.label}`) : "";
        checklist.replaceChildren(...passwordChecks(value, "").filter((check) => check.key !== "email").map((check) => {
            const item = element("li", check.ok ? "is-met" : "");
            item.append(buildIcon(check.ok ? "check" : "close"), document.createTextNode(check.label));
            return item;
        }));
    };
    next.input.addEventListener("input", () => { update(); next.input.removeAttribute("aria-invalid"); });
    confirm.input.addEventListener("input", () => { confirm.input.removeAttribute("aria-invalid"); confirmError.textContent = ""; });
    update();
    next.field.append(meter, checklist);
    confirm.field.append(confirmError);
    form.append(next.field, confirm.field, formError, submit);

    let submitting = false;
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (submitting || !isCurrent()) return;
        setMessage(formError, "");
        const value = next.input.value;
        if (!value) {
            next.input.setAttribute("aria-invalid", "true");
            setMessage(formError, t("reset.required"));
            next.input.focus();
            return;
        }
        const failed = passwordChecks(value, "").filter((check) => !check.ok && check.key !== "email");
        if (failed.length) {
            next.input.setAttribute("aria-invalid", "true");
            setMessage(formError, fill(t("reset.needs"), { list: failed.map((check) => check.label.toLowerCase()).join(", ") }));
            next.input.focus();
            return;
        }
        if (value !== confirm.input.value) {
            confirm.input.setAttribute("aria-invalid", "true");
            confirmError.textContent = t("reset.mismatch");
            confirm.input.focus();
            return;
        }
        submitting = true;
        setButtonLoading(submit, true);
        submitLabel.textContent = t("reset.saving");
        try {
            await apiRequest("/auth/password-reset", {
                method: "POST",
                body: { token: token.value, newPassword: value },
                csrf: false,
                authRequired: false
            });
            token.value = "";
            next.input.value = "";
            confirm.input.value = "";
            // Another reset link was opened meanwhile: its screen stays.
            if (!isCurrent()) return;
            showSuccess(root);
        } catch (error) {
            if (!isCurrent()) return;
            if (error instanceof ApiError && error.code === "RESET_LINK_INVALID") {
                token.value = "";
                showInvalid(root);
                return;
            }
            setMessage(formError, errorMessage(error, t));
            next.input.focus();
            setButtonLoading(submit, false);
            submitLabel.textContent = t("reset.submit");
            submitting = false;
        }
    });
    document.addEventListener("dammaanad:language-changed", () => {
        renderSubtitle();
        update();
        if (!submitting) submitLabel.textContent = t("reset.submit");
    }, { signal });
    wrapper.append(heading, form);
    root.replaceChildren(wrapper);
    title.focus();
}

/*
 * Phase 5E: a second reset link opened in the same tab (only the fragment
 * changes, so the page does not reload) starts again from the new link. The
 * previous link's token is cleared from memory, its form and listeners are
 * removed, and any answer still on its way for it is ignored.
 */
let resetGeneration = 0;
let resetRun = null;
let resetHashListening = false;

export async function initializeResetPassword() {
    const root = document.getElementById("resetRoot");
    // Remove the token from the address bar first, whatever happens next.
    const value = takeResetToken();
    if (!root) return;
    if (!resetHashListening) {
        resetHashListening = true;
        window.addEventListener("hashchange", () => {
            // Only a new reset link restarts the page; any other fragment is left alone.
            if (!/(?:^#|&)token=/.test(window.location.hash)) return;
            const currentRoot = document.getElementById("resetRoot");
            const next = takeResetToken();
            if (currentRoot) void startReset(currentRoot, next);
        });
    }
    await startReset(root, value);
}

function startReset(root, value) {
    const generation = ++resetGeneration;
    if (resetRun) {
        resetRun.token.value = "";
        resetRun.controller.abort();
    }
    const controller = new AbortController();
    const run = {
        token: { value },
        controller,
        signal: controller.signal,
        isCurrent: () => generation === resetGeneration
    };
    resetRun = run;
    const back = document.querySelector(".recovery-back");
    if (back) back.hidden = false;
    if (!value) {
        showInvalid(root, "reset.missingToken");
        return Promise.resolve();
    }
    return verifyReset(root, run, generation > 1);
}

function showChecking(root, focus) {
    const view = element("div", "recovery-state");
    view.id = "resetChecking";
    view.setAttribute("role", "status");
    view.tabIndex = -1;
    const spinner = element("span", "spinner spinner-dark");
    spinner.setAttribute("aria-hidden", "true");
    const label = element("p", "muted", t("reset.checking"));
    label.dataset.i18n = "reset.checking";
    view.append(spinner, label);
    root.replaceChildren(view);
    if (focus) view.focus();
}

async function verifyReset(root, run, focus = false) {
    const { token, signal, isCurrent } = run;
    showChecking(root, focus);
    try {
        const response = await apiRequest("/auth/password-reset/verify", {
            method: "POST",
            body: { token: token.value },
            csrf: false,
            authRequired: false,
            signal
        });
        if (!isCurrent()) return;
        resetForm(root, run, String(response.data?.email ?? ""));
    } catch (error) {
        if (!isCurrent() || signal.aborted) return;
        if (error instanceof ApiError && error.code === "RESET_LINK_INVALID") {
            token.value = "";
            showInvalid(root);
            return;
        }
        const view = element("div", "recovery-state");
        view.append(element("p", "form-message form-message-error", errorMessage(error, t)));
        const retry = element("button", "button button-secondary button-wide", t("common.retry"));
        retry.type = "button";
        retry.addEventListener("click", () => {
            // The token is still in memory: verify again without reloading the page.
            if (isCurrent()) void verifyReset(root, run, true);
        }, { signal });
        view.append(retry);
        root.replaceChildren(view);
    }
}
