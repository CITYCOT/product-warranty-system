import { apiRequest, ApiError } from "./api.js";
import { clearAuthenticatedUser, signOut } from "./auth.js";
import { formatDate } from "./format.js";
import { applyLanguage, applyTheme, getLanguage, hasTranslation, t } from "./i18n.js";
import {
    appendError,
    appendInlineError,
    avatar,
    button,
    createCard,
    createField,
    detailGrid,
    formGrid,
    localText,
    node,
    setBusy
} from "./module-ui.js";
import { buildIcon, showToast } from "./ui.js";
import { notificationPreferencesCard } from "./notifications.js";

/*
 * Profile, security and display settings (Lab 06 Phase 3).
 * PATCH /me and POST /me/password are available to every role. Changing the
 * sign-in email or the password needs the current password. After an
 * administrator reset (passwordChangeRequired) the person must choose a new
 * password before using any other screen.
 *
 * RC4: My profile holds personal information only. The everyday password
 * change lives in Settings > Security (#change-password); the profile keeps
 * the mandatory change after a reset, which must work before Settings opens.
 */

function roleLabel(role) {
    return role && hasTranslation(`role.${role}`) ? t(`role.${role}`) : localText("No role", "Door la'aan");
}

/** Client-side version of the server password policy; the server stays authoritative. */
export function passwordChecks(password, email) {
    const value = String(password ?? "");
    return [
        { key: "length", ok: value.length >= 10 && value.length <= 72, label: localText("10 to 72 characters", "10 ilaa 72 xaraf") },
        { key: "spaces", ok: value === value.trim() && value !== "", label: localText("No space at the start or end", "Meel bannaan bilowga ama dhammaadka ma leh") },
        { key: "email", ok: value !== "" && value.toLowerCase() !== String(email ?? "").toLowerCase(), label: localText("Not your email address", "Ma aha iimaylkaaga") },
        { key: "variety", ok: new Set(Array.from(value)).size >= 4, label: localText("At least 4 different characters", "Ugu yaraan 4 xaraf oo kala duwan") }
    ];
}

/** Rough strength estimate shown to the person; it never blocks submission. */
export function passwordStrength(password) {
    const value = String(password ?? "");
    let score = 0;
    if (value.length >= 10) score += 1;
    if (value.length >= 14) score += 1;
    if (/[a-z]/.test(value) && /[A-Z]/.test(value)) score += 1;
    if (/\d/.test(value)) score += 1;
    if (/[^A-Za-z0-9]/.test(value)) score += 1;
    if (new Set(Array.from(value)).size < 6) score = Math.min(score, 1);
    if (score <= 1) return { level: "weak", label: localText("Weak", "Daciif") };
    if (score <= 3) return { level: "fair", label: localText("Fair", "Dhexdhexaad") };
    return { level: "strong", label: localText("Strong", "Adag") };
}

function passwordField(label, name, autocomplete) {
    const field = createField({ label, name, type: "password", required: true, maxLength: 72, autocomplete });
    const wrap = node("div", "password-input");
    field.control.replaceWith(wrap);
    wrap.append(field.control);
    const toggle = node("button", "password-reveal");
    toggle.type = "button";
    toggle.setAttribute("aria-label", localText("Show password", "Muuji furaha sirta"));
    toggle.setAttribute("aria-pressed", "false");
    toggle.append(buildIcon("eye"));
    toggle.addEventListener("click", () => {
        const show = field.control.type === "password";
        field.control.type = show ? "text" : "password";
        toggle.setAttribute("aria-pressed", String(show));
        toggle.setAttribute("aria-label", show ? localText("Hide password", "Qari furaha sirta") : localText("Show password", "Muuji furaha sirta"));
        toggle.replaceChildren(buildIcon(show ? "eye-off" : "eye"));
    });
    wrap.append(toggle);
    return field;
}

function profileHeader(profile) {
    const card = createCard("");
    const header = node("div", "record-header");
    const copy = node("div");
    copy.append(node("h2", "module-card-title", profile.fullName), node("p", "muted record-header-meta", `${roleLabel(profile.role)} · ${profile.email}`));
    header.append(avatar(profile.fullName, "avatar-initials avatar-large"), copy);
    const entries = [
        [localText("Full name", "Magaca oo buuxa"), profile.fullName],
        [localText("Sign-in email", "Iimaylka gelitaanka"), profile.email],
        [localText("Role", "Door"), roleLabel(profile.role)]
    ];
    if (profile.role === "customer") {
        entries.push([localText("Phone number", "Lambarka telefoonka"), profile.phone], [localText("Contact email", "Iimaylka xiriirka"), profile.contactEmail]);
    }
    if (profile.createdAt) entries.push([localText("Member since", "Xubin tan iyo"), formatDate(profile.createdAt)]);
    card.append(header, detailGrid(entries));
    return card;
}

function profileForm(profile, onSaved) {
    const card = createCard(localText("Edit profile", "Wax ka beddel xogta"), profile.role === "customer"
        ? localText("Your name, phone number and contact email are also updated on your customer record.", "Magacaaga, lambarka telefoonka iyo iimaylka xiriirka waxaa sidoo kale lagu cusboonaysiiyaa diiwaankaaga macmiil.")
        : "");
    const fullName = createField({ label: localText("Full name", "Magaca oo buuxa"), name: "fullName", required: true, maxLength: 160, value: profile.fullName, autocomplete: "name" });
    const email = createField({
        label: localText("Sign-in email", "Iimaylka gelitaanka"),
        name: "email",
        type: "email",
        required: true,
        maxLength: 254,
        value: profile.email,
        autocomplete: "email",
        help: localText("The address you use to sign in. Changing it needs your current password.", "Ciwaanka aad ku gasho. Beddelkiisu wuxuu u baahan yahay furaha sirta hadda.")
    });
    const fields = [fullName, email];
    let phone = null;
    let contactEmail = null;
    if (profile.role === "customer") {
        phone = createField({ label: localText("Phone number", "Lambarka telefoonka"), name: "phone", type: "tel", maxLength: 32, value: profile.phone ?? "", autocomplete: "tel" });
        contactEmail = createField({
            label: localText("Contact email (optional)", "Iimaylka xiriirka (ikhtiyaari)"),
            name: "contactEmail",
            type: "email",
            maxLength: 254,
            value: profile.contactEmail ?? "",
            help: localText("Where the store contacts you. It can differ from your sign-in email.", "Halka dukaanku kula xiriiro. Wuu ka duwanaan karaa iimaylka gelitaanka.")
        });
        fields.push(phone, contactEmail);
    }
    const current = passwordField(localText("Current password", "Furaha sirta hadda"), "emailCurrentPassword", "current-password");
    current.wrapper.hidden = true;
    current.control.required = false;
    email.control.addEventListener("input", () => {
        const changed = email.control.value.trim().toLowerCase() !== profile.email.toLowerCase();
        current.wrapper.hidden = !changed;
        current.control.required = changed;
    });
    const form = node("form", "module-form");
    form.id = "profileForm";
    const error = node("div", "form-error-slot");
    const save = button(localText("Save profile", "Kaydi xogta"), "button button-primary", "submit");
    form.append(formGrid(...fields), current.wrapper, error, save);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        if (!form.reportValidity()) return;
        const body = {};
        if (fullName.control.value.trim() !== profile.fullName) body.fullName = fullName.control.value.trim();
        if (email.control.value.trim().toLowerCase() !== profile.email.toLowerCase()) {
            body.email = email.control.value.trim();
            body.currentPassword = current.control.value;
        }
        if (phone && phone.control.value.trim() !== (profile.phone ?? "")) body.phone = phone.control.value.trim() || null;
        if (contactEmail && contactEmail.control.value.trim() !== (profile.contactEmail ?? "")) body.contactEmail = contactEmail.control.value.trim() || null;
        if (!Object.keys(body).length) {
            showToast(localText("Nothing has changed.", "Waxba isma beddelin."), "info");
            return;
        }
        setBusy(save, true);
        try {
            await apiRequest("/me", { method: "PATCH", body });
            current.control.value = "";
            showToast(localText("Your profile has been saved.", "Xogtaada waa la kaydiyey."));
            onSaved();
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(save, false);
        }
    });
    card.append(form);
    return card;
}

/** The password form: Current password, New password, Confirm new password, Update password. */
function passwordFormElement(profile, required) {
    const current = passwordField(required ? localText("Temporary password", "Furaha sirta ku meel gaarka ah") : localText("Current password", "Furaha sirta hadda"), "currentPassword", "current-password");
    const next = passwordField(localText("New password", "Furaha sirta cusub"), "newPassword", "new-password");
    const confirm = passwordField(localText("Confirm new password", "Xaqiiji furaha sirta cusub"), "confirmPassword", "new-password");
    const meter = node("div", "password-meter");
    const meterBar = node("span", "password-meter-bar");
    const meterLabel = node("span", "password-meter-label");
    meter.append(meterBar, meterLabel);
    meter.setAttribute("aria-live", "polite");
    const checklist = node("ul", "password-checklist");
    const update = () => {
        const value = next.control.value;
        const strength = passwordStrength(value);
        meter.dataset.level = value ? strength.level : "";
        meterLabel.textContent = value ? localText(`Strength: ${strength.label}`, `Adkaanta: ${strength.label}`) : "";
        checklist.replaceChildren(...passwordChecks(value, profile.email).map((check) => {
            const item = node("li", check.ok ? "is-met" : "");
            item.append(buildIcon(check.ok ? "check" : "close"), document.createTextNode(check.label));
            return item;
        }));
    };
    next.control.addEventListener("input", update);
    update();
    next.wrapper.append(meter, checklist);
    const form = node("form", "module-form");
    form.id = "passwordForm";
    const error = node("div", "form-error-slot");
    const save = button(localText("Update password", "Cusboonaysii furaha sirta"), "button button-primary", "submit");
    form.append(current.wrapper, next.wrapper, confirm.wrapper, error, save);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        error.replaceChildren();
        if (!form.reportValidity()) return;
        const failed = passwordChecks(next.control.value, profile.email).filter((check) => !check.ok);
        if (failed.length) {
            appendInlineError(error, localText(`The new password needs: ${failed.map((check) => check.label.toLowerCase()).join(", ")}.`, `Furaha cusub wuxuu u baahan yahay: ${failed.map((check) => check.label.toLowerCase()).join(", ")}.`));
            next.control.focus();
            return;
        }
        if (next.control.value !== confirm.control.value) {
            appendInlineError(error, localText("The two new passwords do not match.", "Labada furaha cusub isma laha."));
            confirm.control.focus();
            return;
        }
        if (next.control.value === current.control.value) {
            appendInlineError(error, t("validation.code.PASSWORD_UNCHANGED"));
            next.control.focus();
            return;
        }
        setBusy(save, true, localText("Changing…", "Waa la beddelayaa…"));
        try {
            await apiRequest("/me/password", { method: "POST", body: { currentPassword: current.control.value, newPassword: next.control.value } });
            form.reset();
            update();
            showToast(localText("Password changed. Your other devices have been signed out.", "Furaha sirta waa la beddelay. Qalabkaaga kale waa laga saaray."));
            if (required) {
                window.location.replace("?page=dashboard");
                return;
            }
            setBusy(save, false);
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(save, false);
        }
    });
    return form;
}

/** Mandatory change after an administrator reset (shown on the profile screen). */
function passwordForm(profile, required) {
    const card = createCard(localText("Change password", "Beddel furaha sirta"), required
        ? localText("Your administrator reset your password. Choose a new password to continue.", "Maamulahaagu wuxuu dib u dejiyey furahaaga sirta. Dooro fure cusub si aad u sii wadato.")
        : localText("Changing your password signs out your other devices. This device stays signed in.", "Beddelka furaha sirta wuxuu kaa saarayaa qalabkaaga kale. Qalabkan wuu sii jirayaa."));
    card.id = "change-password";
    card.append(passwordFormElement(profile, required));
    return card;
}

/** Settings > Security > Change password (RC4). */
function passwordSection(profile) {
    const section = node("section", "settings-subsection");
    section.id = "change-password";
    section.setAttribute("aria-labelledby", "changePasswordTitle");
    const title = node("h3", "settings-subsection-title", localText("Change password", "Beddel furaha sirta"));
    title.id = "changePasswordTitle";
    section.append(
        title,
        node("p", "muted", localText(
            "Changing your password signs out your other devices. This device stays signed in.",
            "Beddelka furaha sirta wuxuu kaa saarayaa qalabkaaga kale. Qalabkan wuu sii jirayaa."
        )),
        passwordFormElement(profile, false)
    );
    return section;
}

function sessionCard() {
    const card = createCard(localText("Sign out", "Ka bax"), localText(
        "Sign out when you finish, especially on a shared computer.",
        "Ka bax marka aad dhammayso, gaar ahaan kombiyuutar la wadaago."
    ));
    const signOutButton = button(localText("Sign out of this device", "Ka bax qalabkan"), "button button-secondary");
    signOutButton.addEventListener("click", async () => {
        setBusy(signOutButton, true);
        try {
            await signOut();
        } catch (error) {
            if (!(error instanceof ApiError && error.status === 401)) {
                showToast(localText("Signing out failed. Try again.", "Ka bixitaanku wuu fashilmay. Mar kale isku day."), "error");
                setBusy(signOutButton, false);
                return;
            }
            clearAuthenticatedUser();
        }
        window.location.replace("?page=login");
    });
    card.append(signOutButton);
    return card;
}

export async function renderProfile(content, user) {
    const required = user.passwordChangeRequired === true;
    let profile;
    try {
        // The full profile (phone, contact email, member since) comes from /me;
        // restoreSession() keeps only the fields the navigation needs.
        profile = (await apiRequest("/me")).data;
    } catch (error) {
        appendError(content, error);
        return;
    }
    if (required) {
        const banner = node("div", "notice-banner notice-warning");
        banner.setAttribute("role", "alert");
        banner.append(buildIcon("lock"), node("p", "", localText(
            "For your security you must choose a new password before you continue.",
            "Ammaankaaga awgeed waa inaad doorataa fure sir cusub ka hor intaadan sii wadan."
        )));
        content.append(banner, passwordForm(profile, true), sessionCard());
        content.querySelector("#passwordForm input")?.focus();
        return;
    }
    if (window.location.hash === "#change-password") {
        // Older links and bookmarks: the password form now lives in Settings.
        window.location.replace("?page=module&module=settings#change-password");
        return;
    }
    const reload = () => {
        content.replaceChildren();
        void renderProfile(content, user);
    };
    const security = createCard(localText("Password and security", "Furaha sirta iyo ammaanka"), localText(
        "Change your password in Settings, under Security.",
        "Furaha sirta ka beddel Dejinta, qaybta Ammaanka."
    ));
    const openSecurity = node("a", "button button-secondary", localText("Open security settings", "Fur dejinta ammaanka"));
    openSecurity.href = "?page=module&module=settings#change-password";
    const securityActions = node("div", "module-actions");
    securityActions.append(openSecurity);
    security.append(securityActions);
    const grid = node("div", "role-management-grid");
    grid.append(profileForm(profile, reload), security);
    content.append(profileHeader(profile), grid);
}

/** Choice cards (radio buttons) used for theme and language. */
function choiceGroup({ name, legend, help, options, value, onChange }) {
    const fieldset = node("fieldset", "choice-group");
    fieldset.append(node("legend", "", legend));
    if (help) fieldset.append(node("p", "field-help", help));
    const list = node("div", "choice-list");
    for (const option of options) {
        const label = node("label", "choice-card");
        const input = node("input");
        input.type = "radio";
        input.name = name;
        input.value = option.value;
        input.checked = option.value === value;
        input.addEventListener("change", () => { if (input.checked) onChange(option.value); });
        const copy = node("span", "choice-copy");
        copy.append(node("strong", "", option.label), node("small", "", option.hint ?? ""));
        label.append(input, option.icon ? buildIcon(option.icon) : "", copy);
        list.append(label);
    }
    fieldset.append(list);
    return fieldset;
}

/**
 * Settings: appearance, language, security and account. Only real options are
 * shown: theme, language and sidebar width are stored on this device. RC4:
 * Security holds the password change form; account links to the profile.
 */
export function renderSettings(content, user = null) {
    const form = node("form", "module-form settings-form");
    form.id = "settingsForm";
    form.addEventListener("submit", (event) => event.preventDefault());

    const appearance = createCard(localText("Appearance", "Muuqaalka"), localText("Saved on this device only.", "Waxaa lagu kaydiyaa qalabkan oo keliya."));
    appearance.append(choiceGroup({
        name: "theme",
        legend: localText("Colour theme", "Midabka"),
        value: document.documentElement.dataset.theme === "dark" ? "dark" : "light",
        options: [
            { value: "light", label: localText("Light", "Iftiin"), hint: localText("Bright background", "Gadaal iftiin leh"), icon: "sun" },
            { value: "dark", label: localText("Dark", "Madow"), hint: localText("Easier in low light", "Ku fudud iftiinka yar"), icon: "moon" }
        ],
        onChange: (value) => applyTheme(value)
    }));
    // The header toggle and this choice stay in step (RC4).
    const syncTheme = (event) => {
        if (!form.isConnected) {
            document.removeEventListener("dammaanad:theme-changed", syncTheme);
            return;
        }
        const radio = form.querySelector(`[name="theme"][value="${event.detail?.theme === "dark" ? "dark" : "light"}"]`);
        if (radio && !radio.checked) radio.checked = true;
    };
    document.addEventListener("dammaanad:theme-changed", syncTheme);
    if (!window.matchMedia("(max-width: 820px)").matches && document.getElementById("sidebarCollapse")) {
        const collapsed = document.body.classList.contains("sidebar-collapsed");
        appearance.append(choiceGroup({
            name: "sidebar",
            legend: localText("Side navigation", "Hagidda dhinaca"),
            value: collapsed ? "collapsed" : "expanded",
            options: [
                { value: "expanded", label: localText("Icons and labels", "Astaamo iyo magacyo"), hint: localText("Easiest to read", "Ugu akhris fudud") },
                { value: "collapsed", label: localText("Icons only", "Astaamo keliya"), hint: localText("More room for content", "Meel badan oo xogta ah") }
            ],
            onChange: (value) => {
                if ((value === "collapsed") !== document.body.classList.contains("sidebar-collapsed")) document.getElementById("sidebarCollapse")?.click();
            }
        }));
    }

    const language = createCard(localText("Language", "Luqadda"), localText("Product names, models, emails and reference numbers are never translated.", "Magacyada alaabta, noocyada, iimaylada iyo lambarrada tixraaca lama turjumo."));
    language.append(choiceGroup({
        name: "language",
        legend: localText("Display language", "Luqadda bandhigga"),
        value: getLanguage(),
        options: [
            { value: "en", label: "English", hint: localText("English", "Ingiriisi") },
            { value: "so", label: "Soomaali", hint: localText("Somali", "Soomaali") }
        ],
        onChange: (value) => {
            applyLanguage(value);
            document.dispatchEvent(new CustomEvent("dammaanad:language-changed"));
        }
    }));
    form.append(appearance, language);

    const account = createCard(localText("Account", "Akoonka"), localText("Your name, sign-in email and contact details are on your profile.", "Magacaaga, iimaylka gelitaanka iyo xogta xiriirka waxay ku jiraan bogga xogtaada."));
    if (user) {
        account.append(detailGrid([
            [localText("Name", "Magac"), user.fullName],
            [localText("Sign-in email", "Iimaylka gelitaanka"), user.email],
            [localText("Role", "Door"), roleLabel(user.role)]
        ]));
    }
    const openProfile = node("a", "button button-secondary", localText("Edit my profile", "Wax ka beddel xogtayda"));
    openProfile.href = "?page=module&module=profile";
    const accountActions = node("div", "module-actions");
    accountActions.append(openProfile);
    account.append(accountActions);

    const security = createCard(localText("Security", "Ammaanka"));
    security.classList.add("settings-security");
    if (user) security.append(passwordSection(user));
    security.append(
        node("p", "notice-banner notice-neutral", localText(
            "Forgot your password? Use \"Forgot password?\" on the sign-in page: we email a link that works once and expires after a short time. Using it signs out every device. Your administrator can also reset it.",
            "Ma ilowday furaha sirta? Isticmaal \"Ma ilowday furaha sirta?\" ee bogga gelitaanka: waxaan iimayl kuugu soo dirnaa xiriiriye hal mar shaqeeya oo waqti yar kadib dhaca. Isticmaalkiisu qalab kasta wuu ka saarayaa. Maamulahaaguna dib ayuu u dejin karaa."
        )),
        sessionCard()
    );
    const grid = node("div", "settings-grid");
    grid.append(form, security, account);
    // Phase 5C: notification preferences (security alerts are always on).
    if (user?.role && !user.passwordChangeRequired) grid.append(notificationPreferencesCard(user));
    content.append(grid);
}
