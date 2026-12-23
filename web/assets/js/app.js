import { ApiError, errorMessage } from "./api.js";
import {
    clearAuthenticatedUser,
    getCurrentUser,
    restoreSession,
    signIn,
    signOut
} from "./auth.js";
import { initializePreferences, t } from "./i18n.js";
import { renderDashboard } from "./dashboard.js";
import { renderModule, renderPublicVerification } from "./modules.js";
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
    administrator: [
        ["grid", "nav.dashboard", null],
        ["users", "nav.customers", "customers"],
        ["box", "nav.products", "products"],
        ["search", "nav.lookup", "warranty-lookup"],
        ["clipboard", "nav.claims", "claims"],
        ["chart", "nav.reports", "reports"],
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
        ["chart", "nav.reports", "reports"],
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
        ["settings", "nav.settings", "settings"],
        ["id-card", "nav.profile", "profile"]
    ],
    customer: [
        ["grid", "nav.dashboard", null],
        ["shield", "nav.myWarranties", "my-warranties"],
        ["clipboard", "nav.submitClaim", "submit-claim"],
        ["clock", "nav.claimTracking", "claim-tracking"],
        ["settings", "nav.settings", "settings"],
        ["id-card", "nav.profile", "profile"]
    ]
};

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
    anchor.append(buildIcon(iconName), document.createTextNode(t(labelKey)));
    return anchor;
}

function renderNavigation(user) {
    const items = navigation[user.role] ?? [];
    const activeModule = currentModule();
    const containers = [
        [document.getElementById("sidebarNav"), false],
        [document.getElementById("customerTopNav"), false],
        [document.getElementById("mobileNav"), true]
    ];
    for (const [container, mobile] of containers) {
        if (!container) continue;
        container.replaceChildren(...items.map((item) => createNavLink(item, activeModule, mobile)));
    }

    document.getElementById("sidebarName")?.replaceChildren(document.createTextNode(user.fullName));
    document.getElementById("headerName")?.replaceChildren(document.createTextNode(user.fullName));
    document.getElementById("headerRole")?.replaceChildren(document.createTextNode(t(`role.${user.role}`)));
    document.getElementById("sidebarRole")?.replaceChildren(document.createTextNode(t(`role.${user.role}`)));
    for (const id of ["sidebarAvatar", "headerAvatar"]) {
        const avatar = document.getElementById(id);
        if (avatar) avatar.textContent = initials(user.fullName);
    }
    document.body.classList.toggle("customer-shell", user.role === "customer");
    const currentLabel = document.getElementById("currentPageLabel");
    if (currentLabel) {
        const active = items.find((item) => item[2] === activeModule && activeModule) ?? items[0];
        if (active) currentLabel.textContent = t(active[1]);
    }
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
            window.location.replace("?page=dashboard");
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

    void restoreSession()
        .then(() => window.location.replace("?page=dashboard"))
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

    renderNavigation(user);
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
        if (navigation[user.role]) {
            window.location.replace("?page=dashboard");
            return;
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
    if (document.body.dataset.page !== "login" && document.body.dataset.page !== "forbidden") {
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
    document.getElementById("logoutButton")?.addEventListener("click", (event) => {
        const button = event.currentTarget;
        if (button instanceof HTMLButtonElement) void handleLogout(button);
    });

    const page = document.body.dataset.page;
    if (page === "login") {
        initializeLogin();
    } else if (page === "dashboard" || page === "module") {
        void initializeProtectedPage(page);
    } else if (page === "forbidden") {
        void initializeForbiddenPage();
    } else if (page === "verify") {
        void renderPublicVerification();
    }

    document.addEventListener("dammaanad:language-changed", () => {
        const activeUser = getCurrentUser();
        const activePage = document.body.dataset.page;
        if (activeUser && activePage === "dashboard") {
            renderNavigation(activeUser);
            void renderDashboard(activeUser);
        } else if (activeUser && activePage === "module") {
            renderNavigation(activeUser);
            void renderModule(currentModule(), activeUser, { preserveState: true });
        } else if (activePage === "verify") {
            const token = document.querySelector('#publicVerifyRoot [name="opaqueToken"]')?.value ?? "";
            void renderPublicVerification(token);
        }
    });
}

start();
