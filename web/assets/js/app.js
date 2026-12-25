import { ApiError, errorMessage } from "./api.js";
import {
    clearAuthenticatedUser,
    getCurrentUser,
    restoreSession,
    signIn,
    signOut
} from "./auth.js";
import { getLanguage, hasTranslation, initializePreferences, t } from "./i18n.js";
import { renderDashboard } from "./dashboard.js";
import { renderModule, renderPublicVerification } from "./modules.js";
import { initializeNotificationBell } from "./notifications.js";
import { initializeRecoveryRequest, initializeResetPassword } from "./recovery.js";
import { renderStorePage, rerenderStorePage } from "./store.js";
import {
    buildIcon,
    createEmptyState,
    initializeUi,
    setButtonLoading,
    showToast
} from "./ui.js";

const navigation = {
    // Phase 2 permission policy (docs/ROLE_PERMISSIONS.md). Administrators get
    // read-only oversight screens; they do not register, decide or finalize.
    // Phase 6B: catalog (managers and administrators edit, staff read) and
    // inventory (staff and managers work, administrators read) follow the
    // existing entries, so the four phone bottom-bar destinations stay the same.
    administrator: [
        ["grid", "nav.dashboard", null],
        ["users", "nav.customers", "customers"],
        ["box", "nav.products", "products"],
        ["search", "nav.lookup", "warranty-lookup"],
        ["clipboard", "nav.claims", "claims"],
        ["wrench", "nav.repairs", "repairs"],
        ["arrows", "nav.replacements", "replacements"],
        ["tag", "nav.catalog", "catalog"],
        ["layers", "nav.inventory", "inventory"],
        ["receipt", "nav.orders", "orders"],
        ["return", "nav.returns", "returns"],
        ["chart", "nav.reports", "reports"],
        ["wallet", "nav.salesReports", "sales-reports"],
        ["store", "nav.storeSettings", "store-settings"],
        ["link", "nav.linkReviews", "link-reviews"],
        ["qr", "nav.qr", "qr-verification"],
        ["key", "nav.users", "users-and-roles"],
        ["settings", "nav.settings", "settings"],
        ["id-card", "nav.profile", "profile"]
    ],
    manager: [
        ["grid", "nav.dashboard", null],
        ["users", "nav.customers", "customers"],
        ["box", "nav.products", "products"],
        ["shield", "nav.registration", "warranty-registration"],
        ["search", "nav.lookup", "warranty-lookup"],
        ["qr", "nav.qr", "qr-verification"],
        ["clipboard", "nav.claims", "claims"],
        ["wrench", "nav.repairs", "repairs"],
        ["arrows", "nav.replacements", "replacements"],
        ["tag", "nav.catalog", "catalog"],
        ["layers", "nav.inventory", "inventory"],
        ["cash", "nav.pos", "pos"],
        ["receipt", "nav.orders", "orders"],
        ["return", "nav.returns", "returns"],
        ["chart", "nav.reports", "reports"],
        ["wallet", "nav.salesReports", "sales-reports"],
        ["link", "nav.linkReviews", "link-reviews"],
        ["settings", "nav.settings", "settings"],
        ["id-card", "nav.profile", "profile"]
    ],
    staff: [
        ["grid", "nav.dashboard", null],
        ["users", "nav.customers", "customers"],
        ["box", "nav.products", "products"],
        ["shield", "nav.registration", "warranty-registration"],
        ["search", "nav.lookup", "warranty-lookup"],
        ["qr", "nav.qr", "qr-verification"],
        ["clipboard", "nav.claims", "claims"],
        ["wrench", "nav.repairs", "repairs"],
        ["arrows", "nav.replacements", "replacements"],
        ["tag", "nav.catalog", "catalog"],
        ["layers", "nav.inventory", "inventory"],
        ["cash", "nav.pos", "pos"],
        ["receipt", "nav.orders", "orders"],
        ["return", "nav.returns", "returns"],
        ["settings", "nav.settings", "settings"],
        ["id-card", "nav.profile", "profile"]
    ],
    // Phase 6I: orders and devices sit next to warranties; returns open from an order.
    customer: [
        ["grid", "nav.dashboard", null],
        ["shield", "nav.myWarranties", "my-warranties"],
        ["receipt", "nav.myOrders", "my-orders"],
        ["phone", "nav.myDevices", "my-devices"],
        ["clipboard", "nav.submitClaim", "submit-claim"],
        ["clock", "nav.claimTracking", "claim-tracking"],
        ["wrench", "nav.repairs", "repairs"],
        ["arrows", "nav.replacements", "replacements"],
        ["qr", "nav.qr", "qr-verification"],
        ["map-pin", "nav.myAddresses", "my-addresses"],
        ["link", "nav.linkPurchase", "link-purchase"],
        ["settings", "nav.settings", "settings"],
        ["id-card", "nav.profile", "profile"]
    ]
};

// Phase 6C: public shop pages (rendered by store.js) and the shop pages a
// sign-in may return to (?page=login&next=checkout). Only these names are
// accepted, so the parameter can never send anyone to another site.
const storePages = ["home", "shop", "product", "compare", "wishlist", "cart", "checkout", "order", "register", "verify-email"];
const returnPages = ["cart", "checkout", "wishlist", "order"];

function afterSignInTarget(user) {
    const query = new URLSearchParams(window.location.search);
    const next = query.get("next") ?? "";
    if (user.role === "customer" && returnPages.includes(next)) {
        const id = query.get("id");
        const mode = query.get("mode");
        return `?page=${next}${next === "order" && /^\d{1,18}$/.test(id ?? "") ? `&id=${id}` : ""}${next === "checkout" && mode === "buy-now" ? "&mode=buy-now" : ""}`;
    }
    return "?page=dashboard";
}

// Screens every role can open without a navigation entry (reached from the
// header bell). Permissions are still enforced by the API.
const sharedModules = [["bell", "nav.notifications", "notifications"]];
// Customers reach a return from its order (My orders), not from the menu.
const hiddenModules = { customer: ["returns"] };

function initials(name) {
    return String(name)
        .trim()
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => Array.from(part)[0] ?? "")
        .join("")
        .toLocaleUpperCase();
}

function currentModule() {
    return new URLSearchParams(window.location.search).get("module") ?? "";
}

function moduleAccessible(role, moduleName) {
    if (!moduleName) return false;
    if (navigation[role] && sharedModules.some((item) => item[2] === moduleName)) return true;
    if ((hiddenModules[role] ?? []).includes(moduleName)) return true;
    return (navigation[role] ?? []).some((item) => item[2] === moduleName);
}

function createNavLink(item, activeModule, mobile = false) {
    const [iconName, labelKey, moduleName] = item;
    const anchor = document.createElement("a");
    const target = moduleName
        ? `?page=module&module=${encodeURIComponent(moduleName)}`
        : "?page=dashboard";
    anchor.className = "nav-item";
    anchor.href = target;
    const isCurrent = moduleName
        ? activeModule === moduleName && document.body.dataset.page === "module"
        : document.body.dataset.page === "dashboard";
    if (isCurrent) anchor.setAttribute("aria-current", "page");
    if (mobile) anchor.setAttribute("aria-label", t(labelKey));
    // The label stays in the accessibility tree; when the sidebar is collapsed
    // it is hidden visually and shown as a tooltip on hover and keyboard focus.
    anchor.dataset.tooltip = t(labelKey);
    const label = document.createElement("span");
    label.className = "nav-label";
    // Phase 5E: the phone bottom bar uses a shorter label where one exists
    // ("Dammaanado" instead of "Dammaanadahayga"); the link's accessible name
    // (aria-label above) and the tooltip keep the full label.
    const shortKey = `${labelKey}Short`;
    label.textContent = mobile && hasTranslation(shortKey) ? t(shortKey) : t(labelKey);
    anchor.append(buildIcon(iconName), label);
    return anchor;
}

/**
 * Phone bottom bar: four main destinations plus "More", which opens a small
 * menu with the rest. Nine labels do not fit in 360-412px.
 */
function renderMobileNavigation(container, items, activeModule) {
    const primary = items.slice(0, 4);
    const rest = items.slice(4);
    const links = primary.map((item) => createNavLink(item, activeModule, true));
    const wrapper = document.createElement("div");
    wrapper.className = "mobile-more";
    const toggle = document.createElement("button");
    toggle.type = "button";
    toggle.className = "nav-item mobile-more-button";
    toggle.id = "mobileMoreButton";
    toggle.setAttribute("aria-expanded", "false");
    toggle.setAttribute("aria-controls", "mobileMoreMenu");
    const label = document.createElement("span");
    label.className = "nav-label";
    label.textContent = t("shell.more");
    toggle.append(buildIcon("menu"), label);
    const menu = document.createElement("div");
    menu.className = "mobile-more-menu";
    menu.id = "mobileMoreMenu";
    menu.hidden = true;
    const restLinks = rest.map((item) => {
        const link = createNavLink(item, activeModule, false);
        link.removeAttribute("aria-label");
        return link;
    });
    menu.append(...restLinks);
    if (restLinks.some((link) => link.getAttribute("aria-current") === "page")) toggle.classList.add("is-current");
    const close = (focus = false) => {
        if (menu.hidden) return;
        menu.hidden = true;
        toggle.setAttribute("aria-expanded", "false");
        if (focus) toggle.focus();
    };
    toggle.addEventListener("click", () => {
        const open = menu.hidden;
        menu.hidden = !open;
        toggle.setAttribute("aria-expanded", String(open));
        if (open) (restLinks.find((link) => link.getAttribute("aria-current") === "page") ?? restLinks[0])?.focus();
    });
    menu.addEventListener("keydown", (event) => {
        if (!["ArrowDown", "ArrowUp"].includes(event.key)) return;
        event.preventDefault();
        const index = restLinks.indexOf(document.activeElement);
        const next = event.key === "ArrowDown" ? (index + 1) % restLinks.length : (index - 1 + restLinks.length) % restLinks.length;
        restLinks[next]?.focus();
    });
    document.addEventListener("keydown", (event) => { if (event.key === "Escape") close(true); });
    document.addEventListener("click", (event) => { if (event.target instanceof Node && !wrapper.contains(event.target)) close(); });
    wrapper.append(menu, toggle);
    container.replaceChildren(...links, wrapper);
}

function renderNavigation(user) {
    const allItems = navigation[user.role] ?? [];
    // Only the profile is reachable until a required password change is done.
    const items = user.passwordChangeRequired ? allItems.filter((item) => item[2] === "profile") : allItems;
    const activeModule = currentModule();
    const containers = [
        [document.getElementById("sidebarNav"), false],
        [document.getElementById("customerTopNav"), false],
        [document.getElementById("mobileNav"), true]
    ];
    for (const [container, mobile] of containers) {
        if (!container) continue;
        if (mobile && items.length > 5) {
            renderMobileNavigation(container, items, activeModule);
            continue;
        }
        container.replaceChildren(...items.map((item) => createNavLink(item, activeModule, mobile)));
    }

    document.getElementById("sidebarName")?.replaceChildren(document.createTextNode(user.fullName));
    document.getElementById("headerName")?.replaceChildren(document.createTextNode(user.fullName));
    document.getElementById("accountMenuName")?.replaceChildren(document.createTextNode(user.fullName));
    document.getElementById("accountMenuEmail")?.replaceChildren(document.createTextNode(user.email ?? ""));
    document.getElementById("headerRole")?.replaceChildren(document.createTextNode(t(`role.${user.role}`)));
    document.getElementById("sidebarRole")?.replaceChildren(document.createTextNode(t(`role.${user.role}`)));
    for (const id of ["sidebarAvatar", "headerAvatar"]) {
        const avatar = document.getElementById(id);
        if (avatar) avatar.textContent = initials(user.fullName);
    }
    document.body.classList.toggle("customer-shell", user.role === "customer");
    renderBreadcrumb(items, activeModule);
}

/**
 * WORKSPACE (link to the role's dashboard) › module › record. The last crumb
 * carries aria-current="page"; a module crumb becomes a link back to its list
 * on detail and "new record" screens.
 */
function renderBreadcrumb(items, activeModule) {
    const currentLabel = document.getElementById("currentPageLabel");
    const list = currentLabel?.closest("ol");
    if (!currentLabel || !list) return;
    list.querySelectorAll(".breadcrumb-extra").forEach((element) => element.remove());
    const active = document.body.dataset.page === "module"
        ? [...items, ...sharedModules].find((item) => item[2] === activeModule && activeModule)
        : items.find((item) => item[2] === null);
    const moduleLabel = active ? t(active[1]) : t("nav.dashboard");
    const params = new URLSearchParams(window.location.search);
    const child = document.body.dataset.page === "module" && active
        ? (params.get("id") ? t("shell.details") : params.get("new") === "1" ? t("shell.new") : "")
        : "";
    currentLabel.removeAttribute("data-i18n");
    if (!child) {
        currentLabel.replaceChildren(document.createTextNode(moduleLabel));
        currentLabel.setAttribute("aria-current", "page");
        currentLabel.className = "breadcrumb-current";
    } else {
        const back = document.createElement("a");
        back.href = `?page=module&module=${encodeURIComponent(activeModule)}`;
        back.className = "breadcrumb-link";
        back.textContent = moduleLabel;
        currentLabel.replaceChildren(back);
        currentLabel.removeAttribute("aria-current");
        currentLabel.className = "breadcrumb-parent";
        const separator = document.createElement("li");
        separator.className = "breadcrumb-separator breadcrumb-extra";
        separator.setAttribute("aria-hidden", "true");
        separator.append(buildIcon("chevron-right"));
        const last = document.createElement("li");
        last.className = "breadcrumb-extra";
        const current = document.createElement("span");
        current.className = "breadcrumb-current";
        current.setAttribute("aria-current", "page");
        current.textContent = child;
        last.append(current);
        list.append(separator, last);
    }
    document.title = `${moduleLabel}${child ? ` · ${child}` : ""} | Dammaanad`;
}

function setLoginMessage(message) {
    const output = document.getElementById("loginError");
    if (!output) return;
    output.hidden = !message;
    output.textContent = message;
}

function displayApiUnavailable(error, retry) {
    const main = document.getElementById("mainContent");
    if (!main) return;
    main.replaceChildren(createEmptyState(
        t("common.requestErrorTitle"),
        errorMessage(error, t),
        { error: true, onRetry: retry }
    ));
}

function setForbiddenLogoutVisible(visible) {
    const button = document.getElementById("stateLogoutButton");
    if (button) button.hidden = !visible;
}

async function handleLogout(button) {
    if (button) setButtonLoading(button, true);
    try {
        await signOut();
        window.location.replace("?page=login");
    } catch (error) {
        if (error instanceof ApiError && error.status === 401) {
            clearAuthenticatedUser();
            window.location.replace("?page=login");
            return;
        }
        showToast(errorMessage(error, t), "error");
        if (button) setButtonLoading(button, false);
    }
}

function initializeLogin() {
    const form = document.getElementById("loginForm");
    const submit = document.getElementById("loginSubmit");
    const email = document.getElementById("email");
    const password = document.getElementById("password");
    const emailError = document.getElementById("emailError");
    const passwordError = document.getElementById("passwordError");
    if (!form || !submit || !email || !password || !emailError || !passwordError) return;

    const clearFieldError = (input, messageElement) => {
        input.removeAttribute("aria-invalid");
        messageElement.textContent = "";
    };
    email.addEventListener("input", () => clearFieldError(email, emailError));
    password.addEventListener("input", () => clearFieldError(password, passwordError));

    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        setLoginMessage("");
        clearFieldError(email, emailError);
        clearFieldError(password, passwordError);

        const emailValue = email.value.trim();
        let valid = true;
        if (!emailValue || !email.validity.valid) {
            email.setAttribute("aria-invalid", "true");
            emailError.textContent = t("login.emailRequired");
            valid = false;
        }
        if (!password.value) {
            password.setAttribute("aria-invalid", "true");
            passwordError.textContent = t("login.passwordRequired");
            valid = false;
        }
        if (!valid) {
            (email.getAttribute("aria-invalid") ? email : password).focus();
            return;
        }

        setButtonLoading(submit, true);
        const label = submit.querySelector("span");
        if (label) label.textContent = t("login.signingIn");
        submit.setAttribute("aria-label", t("login.signingIn"));
        try {
            const user = await signIn(emailValue, password.value);
            password.value = "";
            if (!navigation[user.role]) {
                window.location.replace("?page=forbidden");
                return;
            }
            window.location.replace(afterSignInTarget(user));
        } catch (error) {
            const message = error instanceof ApiError && error.status === 401
                ? t("login.invalid")
                : errorMessage(error, t);
            setLoginMessage(message);
            password.focus();
            setButtonLoading(submit, false);
            submit.removeAttribute("aria-label");
        }
    });
    // The form is handled by script from here on (a submit before this point
    // would be a plain POST back to this page; never a URL with the password).
    form.dataset.ready = "true";

    void restoreSession()
        .then((user) => window.location.replace(afterSignInTarget(user)))
        .catch((error) => {
            if (!(error instanceof ApiError && error.status === 401)) {
                setLoginMessage(errorMessage(error, t));
            }
        });
}

async function initializeProtectedPage(page) {
    let user;
    try {
        user = await restoreSession();
    } catch (error) {
        if (error instanceof ApiError && error.status === 401) {
            clearAuthenticatedUser();
            window.location.replace("?page=login");
            return;
        }
        showToast(errorMessage(error, t), "error", 0);
        displayApiUnavailable(error, () => initializeProtectedPage(page));
        return;
    }

    if (!navigation[user.role]) {
        window.location.replace("?page=forbidden");
        return;
    }
    if (page === "module" && !moduleAccessible(user.role, currentModule())) {
        window.location.replace("?page=forbidden");
        return;
    }
    // After an administrator password reset the person must choose a new
    // password before any other screen opens.
    if (user.passwordChangeRequired && !(page === "module" && currentModule() === "profile")) {
        window.location.replace("?page=module&module=profile");
        return;
    }

    renderNavigation(user);
    initializeNotificationBell(user);
    if (page === "dashboard") {
        await renderDashboard(user);
    } else if (page === "module") {
        await renderModule(currentModule(), user);
    }
}

async function initializeForbiddenPage() {
    const button = document.getElementById("stateLogoutButton");
    button?.addEventListener("click", () => void handleLogout(button));
    try {
        const user = await restoreSession();
        const message = document.getElementById("stateMessage");
        if (navigation[user.role]) {
            // A signed-in person opened a screen their role does not include:
            // explain it and offer the way back instead of bouncing silently.
            if (message) {
                message.removeAttribute("data-i18n");
                message.textContent = getLanguage() === "so"
                    ? "Doorkaagu ma laha shaashaddan. Ku noqo dashboard-kaaga si aad u aragto waxa aad samayn karto."
                    : "Your role does not include this screen. Go back to your dashboard to see what you can do.";
            }
            const back = document.createElement("a");
            back.className = "button button-primary";
            back.href = "?page=dashboard";
            back.textContent = t("common.backToDashboard");
            button?.before(back);
            return;
        }
        if (message) {
            message.removeAttribute("data-i18n");
            message.textContent = getLanguage() === "so"
                ? "Akoonkaaga weli door looma qoondayn. Weydii maamulaha inuu ku siiyo door, kadibna mar kale gal."
                : "Your account has not been given a role yet. Ask an administrator to assign one, then sign in again.";
        }
        setForbiddenLogoutVisible(true);
    } catch (error) {
        if (error instanceof ApiError && error.status === 401) {
            window.location.replace("?page=login");
            return;
        }
        const message = document.getElementById("stateMessage");
        if (message) message.textContent = errorMessage(error, t);
    }
}

function handleSessionExpired() {
    // The public shop works without a session: an ended session there just shows the guest view.
    if (storePages.includes(document.body.dataset.page)) return;
    if (!["login", "forbidden", "forgot-password", "reset-password"].includes(document.body.dataset.page)) {
        clearAuthenticatedUser();
        window.location.replace("?page=login");
    }
}

function start() {
    initializePreferences();
    initializeUi();
    document.querySelectorAll("img").forEach((image) => {
        image.addEventListener("error", () => {
            image.closest(".showcase-art")?.classList.add("image-unavailable");
        });
    });
    window.addEventListener("dammaanad:session-expired", handleSessionExpired);
    window.addEventListener("dammaanad:password-change-required", () => {
        const onProfile = document.body.dataset.page === "module" && currentModule() === "profile";
        if (!onProfile && document.body.dataset.page !== "login") window.location.replace("?page=module&module=profile");
    });
    document.getElementById("logoutButton")?.addEventListener("click", (event) => {
        const button = event.currentTarget;
        if (button instanceof HTMLButtonElement) void handleLogout(button);
    });

    const page = document.body.dataset.page;
    if (page === "login") {
        initializeLogin();
    } else if (page === "forgot-password") {
        initializeRecoveryRequest();
    } else if (page === "reset-password") {
        void initializeResetPassword();
    } else if (page === "dashboard" || page === "module") {
        void initializeProtectedPage(page);
    } else if (page === "forbidden") {
        void initializeForbiddenPage();
    } else if (page === "verify") {
        void renderPublicVerification();
    } else if (storePages.includes(page)) {
        void renderStorePage(page);
    }

    document.addEventListener("dammaanad:language-changed", () => {
        const activeUser = getCurrentUser();
        const activePage = document.body.dataset.page;
        if (activeUser && activePage === "dashboard") {
            renderNavigation(activeUser);
            initializeNotificationBell(activeUser);
            void renderDashboard(activeUser);
        } else if (activeUser && activePage === "module") {
            renderNavigation(activeUser);
            initializeNotificationBell(activeUser);
            void renderModule(currentModule(), activeUser, { preserveState: true });
        } else if (activePage === "verify") {
            const token = document.querySelector('#publicVerifyRoot [name="opaqueToken"]')?.value ?? "";
            void renderPublicVerification(token);
        } else if (storePages.includes(activePage)) {
            void rerenderStorePage();
        }
    });
}

start();
