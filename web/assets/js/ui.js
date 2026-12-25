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

    initializeSidebar();
    initializeAccountMenu();
    initializeDashboardLinks();
}

const SIDEBAR_PREFERENCE = "dammaanad-sidebar";
const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

function readPreference(key) {
    try { return window.localStorage.getItem(key); } catch { return null; }
}
function writePreference(key, value) {
    try { window.localStorage.setItem(key, value); } catch { /* storage unavailable: keep the default */ }
}

/** True when the layout shows the sidebar as an off-canvas drawer. */
function drawerMode() {
    return window.matchMedia("(max-width: 820px)").matches;
}

/**
 * Desktop: collapse/expand with a saved preference (icons with tooltips when
 * collapsed). Mobile: off-canvas drawer with focus trap, Escape and outside
 * click, and no background scrolling while open.
 */
function initializeSidebar() {
    const mainMenu = document.getElementById("mobileMenu");
    const sidebar = document.getElementById("sidebar");
    const closeButton = document.getElementById("sidebarClose");
    const scrim = document.getElementById("sidebarScrim");
    const collapse = document.getElementById("sidebarCollapse");
    if (!sidebar) return;

    const applyCollapsed = (collapsed) => {
        document.body.classList.toggle("sidebar-collapsed", collapsed);
        if (collapse) {
            collapse.setAttribute("aria-expanded", String(!collapsed));
            const key = collapsed ? "shell.expandNavigation" : "shell.collapseNavigation";
            collapse.dataset.i18nAriaLabel = key;
            collapse.dataset.i18nTitle = key;
            collapse.setAttribute("aria-label", t(key));
            collapse.title = t(key);
        }
    };
    applyCollapsed(readPreference(SIDEBAR_PREFERENCE) === "collapsed");
    collapse?.addEventListener("click", () => {
        const collapsed = !document.body.classList.contains("sidebar-collapsed");
        applyCollapsed(collapsed);
        writePreference(SIDEBAR_PREFERENCE, collapsed ? "collapsed" : "expanded");
        document.dispatchEvent(new CustomEvent("dammaanad:sidebar-changed", { detail: { collapsed } }));
    });
    document.addEventListener("dammaanad:language-changed", () => applyCollapsed(document.body.classList.contains("sidebar-collapsed")));
    initializeNavTooltip(sidebar);

    if (!mainMenu || !scrim) return;
    let lastFocus = null;
    const isOpen = () => sidebar.classList.contains("is-open");
    const closeSidebar = (restoreFocus = true) => {
        if (!isOpen()) return;
        sidebar.classList.remove("is-open");
        scrim.hidden = true;
        document.body.classList.remove("drawer-open");
        mainMenu.setAttribute("aria-expanded", "false");
        if (restoreFocus) (lastFocus ?? mainMenu).focus();
    };
    const openSidebar = () => {
        // Some browsers (Safari) do not focus a clicked button, leaving focus on
        // <body>; return focus to the menu button in that case.
        const active = document.activeElement;
        lastFocus = active instanceof HTMLElement && active !== document.body && !sidebar.contains(active) ? active : mainMenu;
        sidebar.classList.add("is-open");
        scrim.hidden = false;
        document.body.classList.add("drawer-open");
        mainMenu.setAttribute("aria-expanded", "true");
        (sidebar.querySelector('.nav-item[aria-current="page"]') ?? closeButton)?.focus();
    };
    mainMenu.addEventListener("click", () => (isOpen() ? closeSidebar() : openSidebar()));
    closeButton?.addEventListener("click", () => closeSidebar());
    scrim.addEventListener("click", () => closeSidebar());
    sidebar.addEventListener("click", (event) => {
        if (event.target instanceof Element && event.target.closest("a")) closeSidebar(false);
    });
    document.addEventListener("keydown", (event) => {
        if (!isOpen()) return;
        if (event.key === "Escape") {
            event.preventDefault();
            closeSidebar();
        } else if (event.key === "Tab") {
            // Keep keyboard focus inside the open drawer.
            const items = [...sidebar.querySelectorAll(focusableSelector)].filter((item) => item.offsetParent !== null);
            if (items.length === 0) return;
            const first = items[0];
            const last = items[items.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });
    window.addEventListener("resize", () => {
        if (isOpen() && !drawerMode()) closeSidebar(false);
    });
}

/**
 * Collapsed sidebar: one fixed tooltip next to the hovered or focused link, so
 * the scrolling navigation never clips it. The link text itself stays the
 * accessible name; the tooltip is a visual aid only.
 */
function initializeNavTooltip(sidebar) {
    const tooltip = document.createElement("div");
    tooltip.className = "nav-tooltip";
    tooltip.setAttribute("aria-hidden", "true");
    tooltip.hidden = true;
    document.body.append(tooltip);
    const show = (target) => {
        if (!document.body.classList.contains("sidebar-collapsed") || drawerMode()) return;
        const label = target.dataset.tooltip || target.getAttribute("title") || target.textContent.trim();
        if (!label) return;
        tooltip.textContent = label;
        tooltip.hidden = false;
        const box = target.getBoundingClientRect();
        tooltip.style.top = `${Math.round(box.top + box.height / 2)}px`;
        tooltip.style.left = `${Math.round(box.right + 10)}px`;
    };
    const hide = () => { tooltip.hidden = true; };
    sidebar.addEventListener("mouseover", (event) => {
        const target = event.target instanceof Element ? event.target.closest(".nav-item, .sidebar-profile") : null;
        if (target) show(target);
    });
    sidebar.addEventListener("mouseout", hide);
    sidebar.addEventListener("focusin", (event) => {
        const target = event.target instanceof Element ? event.target.closest(".nav-item, .sidebar-profile") : null;
        if (target && target.matches(":focus-visible")) show(target);
    });
    sidebar.addEventListener("focusout", hide);
    sidebar.querySelector(".sidebar-nav")?.addEventListener("scroll", hide, { passive: true });
    document.addEventListener("keydown", (event) => { if (event.key === "Escape") hide(); });
}

/** Account avatar button with a small disclosure menu (profile, settings, password, sign out). */
function initializeAccountMenu() {
    const trigger = document.getElementById("accountMenuButton");
    const dropdown = document.getElementById("accountDropdown");
    if (!trigger || !dropdown) return;
    const items = () => [...dropdown.querySelectorAll("a, button")];
    const close = (restoreFocus = false) => {
        if (dropdown.hidden) return;
        dropdown.hidden = true;
        trigger.setAttribute("aria-expanded", "false");
        if (restoreFocus) trigger.focus();
    };
    const open = (focusFirst = false) => {
        dropdown.hidden = false;
        trigger.setAttribute("aria-expanded", "true");
        if (focusFirst) items()[0]?.focus();
    };
    trigger.addEventListener("click", () => (dropdown.hidden ? open(false) : close()));
    trigger.addEventListener("keydown", (event) => {
        if (event.key === "ArrowDown") {
            event.preventDefault();
            open(true);
        }
    });
    dropdown.addEventListener("keydown", (event) => {
        const list = items();
        const index = list.indexOf(document.activeElement);
        if (event.key === "ArrowDown") {
            event.preventDefault();
            list[(index + 1) % list.length]?.focus();
        } else if (event.key === "ArrowUp") {
            event.preventDefault();
            list[(index - 1 + list.length) % list.length]?.focus();
        } else if (event.key === "Home") {
            event.preventDefault();
            list[0]?.focus();
        } else if (event.key === "End") {
            event.preventDefault();
            list[list.length - 1]?.focus();
        }
    });
    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape" && !dropdown.hidden) close(true);
    });
    document.addEventListener("click", (event) => {
        if (event.target instanceof Node && !trigger.closest(".account-menu")?.contains(event.target)) close();
    });
    dropdown.addEventListener("focusout", (event) => {
        if (event.relatedTarget instanceof Node && !trigger.closest(".account-menu")?.contains(event.relatedTarget)) close();
    });
}

/** WORKSPACE / home shortcuts: already on the dashboard, return to its top instead of reloading. */
function initializeDashboardLinks() {
    document.querySelectorAll("#breadcrumbHome, #dashboardShortcut").forEach((anchor) => {
        anchor.addEventListener("click", (event) => {
            if (document.body.dataset.page !== "dashboard" || event.ctrlKey || event.metaKey || event.shiftKey) return;
            event.preventDefault();
            const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
            window.scrollTo({ top: 0, behavior: reduce ? "auto" : "smooth" });
            document.getElementById("mainContent")?.focus({ preventScroll: true });
        });
    });
}

/**
 * Phase 5E: a short message for screen readers (for example "Claims is
 * ready."), spoken once through the page's single hidden status region.
 * Whole screens are deliberately not live regions: those would read every
 * card and table aloud each time they render.
 */
let announceTimer = 0;
export function announce(message) {
    const region = document.getElementById("screenAnnouncer");
    if (!region || !message) return;
    window.clearTimeout(announceTimer);
    // Clear first so the same text is announced again on a later render.
    region.textContent = "";
    announceTimer = window.setTimeout(() => { region.textContent = message; }, 80);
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

    // RC3: a short fade-out first (none with reduced motion); the message stays readable until then.
    const removeToast = () => {
        if (toast.classList.contains("is-leaving")) return;
        if (!toast.isConnected || window.matchMedia?.("(prefers-reduced-motion: reduce)").matches) {
            toast.remove();
            return;
        }
        toast.classList.add("is-leaving");
        window.setTimeout(() => toast.remove(), 170);
    };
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
        // Focus goes back to the control that opened the dialog (Phase 5B).
        const opener = document.activeElement instanceof HTMLElement && document.activeElement !== document.body ? document.activeElement : null;
        const close = (result) => {
            dialog.close();
            dialog.remove();
            if (opener?.isConnected) opener.focus({ preventScroll: true });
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
