import { applyLanguage, applyTheme, getLanguage, t, updatePasswordToggleLabel } from "./i18n.js";

export function initializeUi() {
    document.querySelectorAll(".language-toggle").forEach((button) => {
        button.addEventListener("click", () => {
            applyLanguage(getLanguage() === "en" ? "so" : "en");
            document.dispatchEvent(new CustomEvent("dammaanad:language-changed"));
        });
    });
    document.querySelectorAll(".theme-toggle").forEach((button) => {
        button.addEventListener("click", () => {
            applyTheme(document.documentElement.dataset.theme === "dark" ? "light" : "dark");
        });
    });

    const passwordToggle = document.getElementById("passwordToggle");
    const password = document.getElementById("password");
    if (passwordToggle && password) {
        passwordToggle.addEventListener("click", () => {
            const shouldShow = password.type === "password";
            password.type = shouldShow ? "text" : "password";
            passwordToggle.setAttribute("aria-pressed", String(shouldShow));
            updatePasswordToggleLabel();
            password.focus();
        });
    }

    const year = document.getElementById("currentYear");
    if (year) year.textContent = String(new Date().getFullYear());

    const mainMenu = document.getElementById("mobileMenu");
    const sidebar = document.getElementById("sidebar");
    const closeButton = document.getElementById("sidebarClose");
    const scrim = document.getElementById("sidebarScrim");
    if (mainMenu && sidebar && scrim) {
        const closeSidebar = () => {
            sidebar.classList.remove("is-open");
            scrim.hidden = true;
            mainMenu.setAttribute("aria-expanded", "false");
        };
        mainMenu.addEventListener("click", () => {
            sidebar.classList.add("is-open");
            scrim.hidden = false;
            mainMenu.setAttribute("aria-expanded", "true");
            closeButton?.focus();
        });
        closeButton?.addEventListener("click", closeSidebar);
        scrim.addEventListener("click", closeSidebar);
        sidebar.addEventListener("click", (event) => {
            if (event.target instanceof Element && event.target.closest("a")) closeSidebar();
        });
        document.addEventListener("keydown", (event) => {
            if (event.key === "Escape" && sidebar.classList.contains("is-open")) {
                closeSidebar();
                mainMenu.focus();
            }
        });
    }
}

export function showToast(message, type = "success", timeout = 4800) {
    const region = document.getElementById("toastRegion");
    if (!region) return;

    const toast = document.createElement("div");
    toast.className = `toast toast-${type}`;
    toast.setAttribute("role", type === "error" ? "alert" : "status");

    const icon = document.createElementNS("http://www.w3.org/2000/svg", "svg");
    icon.setAttribute("class", "icon");
    icon.setAttribute("aria-hidden", "true");
    const use = document.createElementNS("http://www.w3.org/2000/svg", "use");
    use.setAttribute("href", `assets/icons.svg#${type === "error" ? "alert" : type === "info" ? "info" : "check"}`);
    icon.append(use);

    const text = document.createElement("span");
    text.className = "toast-message";
    text.textContent = message;

    const dismiss = document.createElement("button");
    dismiss.className = "toast-dismiss";
    dismiss.type = "button";
    dismiss.setAttribute("aria-label", t("common.dismiss"));
    const closeIcon = document.createElementNS("http://www.w3.org/2000/svg", "svg");
    closeIcon.setAttribute("class", "icon");
    closeIcon.setAttribute("aria-hidden", "true");
    const closeUse = document.createElementNS("http://www.w3.org/2000/svg", "use");
    closeUse.setAttribute("href", "assets/icons.svg#close");
    closeIcon.append(closeUse);
    dismiss.append(closeIcon);

    const removeToast = () => toast.remove();
    dismiss.addEventListener("click", removeToast);
    toast.append(icon, text, dismiss);
    region.append(toast);
    if (timeout > 0) window.setTimeout(removeToast, timeout);
}

export function setButtonLoading(button, loading, label = "") {
    if (!(button instanceof HTMLButtonElement)) return;
    if (loading) {
        button.dataset.originalContent = button.innerHTML;
        button.disabled = true;
        button.classList.add("is-loading");
        if (label) {
            const text = button.querySelector("[data-button-label]");
            if (text) text.textContent = label;
        }
        button.setAttribute("aria-busy", "true");
    } else {
        if (button.dataset.originalContent) {
            button.innerHTML = button.dataset.originalContent;
            delete button.dataset.originalContent;
        }
        button.disabled = false;
        button.classList.remove("is-loading");
        button.removeAttribute("aria-busy");
    }
}

export function buildIcon(name, className = "icon") {
    const icon = document.createElementNS("http://www.w3.org/2000/svg", "svg");
    icon.setAttribute("class", className);
    icon.setAttribute("aria-hidden", "true");
    const use = document.createElementNS("http://www.w3.org/2000/svg", "use");
    use.setAttribute("href", `assets/icons.svg#${name}`);
    icon.append(use);
    return icon;
}

/**
 * Accessible confirmation dialog. Resolves true when confirmed, false when
 * cancelled or dismissed with Escape. Falls back to window.confirm where
 * <dialog> is unavailable.
 */
export function confirmDialog({ title, message, confirmLabel, cancelLabel, danger = false }) {
    if (typeof HTMLDialogElement !== "function") {
        return Promise.resolve(window.confirm(`${title}\n\n${message}`));
    }
    return new Promise((resolve) => {
        const dialog = document.createElement("dialog");
        dialog.className = "confirm-dialog";
        dialog.setAttribute("aria-labelledby", "confirmDialogTitle");
        dialog.setAttribute("aria-describedby", "confirmDialogMessage");
        const icon = document.createElement("span");
        icon.className = `confirm-dialog-icon${danger ? " is-danger" : ""}`;
        icon.append(buildIcon(danger ? "alert" : "info"));
        const heading = document.createElement("h2");
        heading.id = "confirmDialogTitle";
        heading.textContent = title;
        const text = document.createElement("p");
        text.id = "confirmDialogMessage";
        text.textContent = message;
        const actions = document.createElement("div");
        actions.className = "confirm-dialog-actions";
        const cancel = document.createElement("button");
        cancel.type = "button";
        cancel.className = "button button-secondary";
        cancel.textContent = cancelLabel || t("common.cancel");
        const confirm = document.createElement("button");
        confirm.type = "button";
        confirm.className = `button ${danger ? "button-danger-solid" : "button-primary"}`;
        confirm.textContent = confirmLabel || t("common.confirm");
        actions.append(cancel, confirm);
        dialog.append(icon, heading, text, actions);
        document.body.append(dialog);
        const close = (result) => {
            dialog.close();
            dialog.remove();
            resolve(result);
        };
        cancel.addEventListener("click", () => close(false));
        confirm.addEventListener("click", () => close(true));
        dialog.addEventListener("cancel", (event) => {
            event.preventDefault();
            close(false);
        });
        dialog.showModal();
        cancel.focus();
    });
}

export function createEmptyState(title, description, options = {}) {
    const container = document.createElement("div");
    container.className = `empty-state${options.error ? " is-error" : ""}`;
    const icon = document.createElement("span");
    icon.className = "empty-icon";
    icon.append(buildIcon(options.error ? "alert" : options.icon ?? "clipboard"));
    const heading = document.createElement("strong");
    heading.textContent = title;
    const message = document.createElement("p");
    message.textContent = description;
    container.append(icon, heading, message);
    if (options.onRetry) {
        const retry = document.createElement("button");
        retry.type = "button";
        retry.className = "button button-primary";
        retry.textContent = t("common.retry");
        retry.addEventListener("click", options.onRetry);
        container.append(retry);
    }
    return container;
}
