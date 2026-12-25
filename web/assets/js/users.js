import { apiRequest, errorMessage } from "./api.js";
import { formatDate, formatDateTime } from "./format.js";
import { hasTranslation, t } from "./i18n.js";
import {
    appendError,
    appendInlineError,
    appendSuccess,
    avatar,
    button,
    createCard,
    createField,
    detailGrid,
    fetchData,
    formGrid,
    link,
    localText,
    node,
    pagination,
    preserveFilterState,
    queryString,
    route,
    setBusy,
    table,
    loadingState
} from "./module-ui.js";
import { customerPicker } from "./pickers.js";
import { confirmDialog, showToast } from "./ui.js";

/*
 * Administrator user directory (Lab 06 Phase 3): search, account details,
 * account creation with customer linking, role changes, activation and
 * assisted password reset. The server enforces every rule (last active
 * administrator, own account, customer links); the screen explains them.
 * Temporary passwords are shown once and never stored by the browser.
 */

const pageSize = 20;
const roleOrder = ["administrator", "manager", "staff", "customer"];

export function roleLabel(name) {
    if (!name) return localText("No role", "Door la'aan");
    return hasTranslation(`role.${name}`) ? t(`role.${name}`) : String(name);
}

const roleDescriptions = {
    administrator: ["Manages user accounts and roles, sees every record read-only, opens reports and can revoke warranties. Does not register records or decide claims.", "Maamula akoonnada iyo doorarka, wuxuu arkaa diiwaan kasta (akhris keliya), furaa warbixinnada, wuxuuna buri karaa dammaanadaha. Ma diiwaangeliyo diiwaanno mana go'aamiyo codsiyo."],
    manager: ["Oversees operations: registers records, decides claims, manages repairs, approves or rejects replacements, revokes warranties and opens reports.", "Kormeera hawlaha: diiwaangeliya diiwaanno, go'aamiya codsiyada, maamula dayactirka, oggolaada ama diida beddelka, burisa dammaanadaha, furaana warbixinnada."],
    staff: ["Registers customers, products and warranties, submits and reviews claims, handles repairs, requests replacements and completes approved ones.", "Diiwaangeliya macaamiisha, alaabta iyo dammaanadaha, gudbiya oo dib u eega codsiyada, maamula dayactirka, codsada beddel, dhammaystirana kuwa la oggolaaday."],
    customer: ["Sees their own warranties, submits and tracks their own claims, and manages their profile. Must be linked to a customer record.", "Arka dammaanadahiisa, gudbiya oo la socda codsiyadiisa, maamulana xogtiisa. Waa inuu ku xiran yahay diiwaan macmiil."]
};

function roleDescription(name) {
    const text = roleDescriptions[name];
    return text ? localText(...text) : "";
}

function roleBadge(name) {
    return node("span", `role-badge role-${name ?? "none"}`, roleLabel(name));
}

function activeBadge(active) {
    return node("span", `status-badge ${active ? "status-active" : "status-closed"}`, active ? localText("Active", "Firfircoon") : localText("Inactive", "Aan firfircoonayn"));
}

/** Shows a temporary password once, with a copy button and a clear warning. */
function temporaryPasswordNotice(password, name) {
    const box = node("div", "temporary-password");
    box.setAttribute("role", "status");
    box.append(
        node("strong", "", localText(`Temporary password for ${name}`, `Furaha sirta ku meel gaarka ah ee ${name}`)),
        node("p", "verification-code-value", password),
        node("p", "field-help", localText(
            "Give it to the account holder in person. It is shown only once and is not stored here. They must choose a new password when they next sign in.",
            "Si toos ah u sii qofka akoonka leh. Hal mar oo keliya ayaa la muujinayaa mana halkan lagu kaydiyo. Waa inuu doortaa furaha sirta cusub marka xiga ee uu galo."
        ))
    );
    const copy = button(localText("Copy password", "Koobi furaha sirta"));
    copy.addEventListener("click", async () => {
        try {
            await navigator.clipboard.writeText(password);
            showToast(localText("Temporary password copied.", "Furaha sirta ku meel gaarka ah waa la koobiyey."));
        } catch {
            showToast(localText("Copying is not available. Select the password and copy it manually.", "Koobigu ma shaqaynayo. Dooro furaha oo gacanta ku koobi."), "error");
        }
    });
    box.append(copy);
    return box;
}

async function loadRoles() {
    const roles = await fetchData("/roles");
    return roles.slice().sort((a, b) => roleOrder.indexOf(a.name) - roleOrder.indexOf(b.name));
}

function rolesPanel(roles) {
    const card = createCard(localText("What each role can do", "Waxa door kastaa samayn karo"));
    const list = node("dl", "role-description-list");
    for (const role of roles) {
        const item = node("div", "role-description");
        const term = node("dt");
        term.append(roleBadge(role.name));
        item.append(term, node("dd", "", roleDescription(role.name)));
        list.append(item);
    }
    card.append(list, node("p", "field-help", localText(
        "Accounts without a role cannot sign in. Role changes, deactivation and password resets sign the person out on their next action.",
        "Akoonnada aan door lahayn ma geli karaan. Beddelka doorka, joojinta iyo dib u dejinta furaha sirta waxay qofka ka saaraan ficilkiisa xiga."
    )));
    return card;
}

/* ------------------------------------------------------------- directory */

async function renderDirectory(content, roles) {
    const panel = createCard(localText("User accounts", "Akoonnada isticmaalayaasha"), localText(
        "Search accounts by name or sign-in email, and filter by role or status.",
        "Ku raadi akoonnada magac ama iimaylka gelitaanka, kuna shaandhee door ama xaalad."
    ));
    const actions = node("div", "module-actions module-actions-top");
    actions.append(link(`${route("users-and-roles")}&new=1`, localText("Create an account", "Abuur akoon"), "button button-primary"));
    const toolbar = preserveFilterState(node("form", "module-toolbar"));
    toolbar.id = "userFilterForm";
    toolbar.setAttribute("role", "search");
    const search = createField({ label: localText("Search", "Raadi"), name: "q", type: "search", placeholder: localText("Name or email", "Magac ama iimayl") });
    const role = createField({
        label: localText("Role", "Door"),
        name: "role",
        options: [...roles.map((entry) => ({ value: entry.name, label: roleLabel(entry.name) })), { value: "none", label: localText("No role", "Door la'aan") }],
        blankLabel: localText("All roles", "Dhammaan doorarka")
    });
    const status = createField({
        label: localText("Status", "Xaalad"),
        name: "status",
        options: [{ value: "active", label: localText("Active", "Firfircoon") }, { value: "inactive", label: localText("Inactive", "Aan firfircoonayn") }],
        blankLabel: localText("All statuses", "Dhammaan xaaladaha")
    });
    toolbar.append(search.wrapper, role.wrapper, status.wrapper, button(localText("Search", "Raadi"), "button button-secondary", "submit"));
    const results = node("div", "table-region");
    panel.append(actions, toolbar, results);
    content.append(panel, rolesPanel(roles));
    let filters = {};
    const load = async (page = 1) => {
        results.replaceChildren(loadingState(localText("Loading accounts…", "Akoonnada waa la rarayaa…")));
        try {
            const response = await apiRequest(`/users?${queryString({ ...filters, page, limit: pageSize })}`);
            results.replaceChildren(
                table(
                    [localText("Person", "Qof"), localText("Role", "Door"), localText("Status", "Xaalad"), localText("Last sign-in", "Gelitaankii ugu dambeeyey"), ""],
                    response.data.map((account) => {
                        const person = node("span", "person-cell");
                        const copy = node("span", "person-cell-copy");
                        copy.append(link(route("users-and-roles", account.id), account.fullName, "person-cell-name"), node("small", "muted", account.email));
                        person.append(avatar(account.fullName), copy);
                        const statusCell = node("span", "badge-stack");
                        statusCell.append(activeBadge(account.isActive));
                        if (account.passwordChangeRequired) statusCell.append(node("span", "status-badge status-pending", localText("Must change password", "Waa inuu beddelaa furaha")));
                        return [person, roleBadge(account.role), statusCell, account.lastSignInAt ? formatDateTime(account.lastSignInAt) : localText("Never", "Weligeed"), link(route("users-and-roles", account.id), localText("Manage", "Maamul"))];
                    }),
                    Object.values(filters).some(Boolean)
                        ? localText("No accounts match these filters.", "Akoon u dhigma shaandhayntan lama helin.")
                        : localText("No accounts yet.", "Weli akoon ma jiro.")
                ),
                pagination(response.meta, (next) => void load(next))
            );
        } catch (error) {
            results.replaceChildren();
            appendError(results, error);
        }
    };
    toolbar.addEventListener("submit", (event) => {
        event.preventDefault();
        filters = { q: search.control.value.trim(), role: role.control.value, status: status.control.value };
        void load(1);
    });
    await load(1);
}

/* --------------------------------------------------------------- create */

async function renderCreateAccount(content, roles) {
    const card = createCard(localText("Create an account", "Abuur akoon"), localText(
        "The system creates a one-time temporary password. The person must change it at their first sign-in.",
        "Nidaamku wuxuu abuuraa furaha sirta hal mar ah. Qofku waa inuu beddelaa marka ugu horreysa ee uu galo."
    ));
    const params = new URLSearchParams(window.location.search);
    const fullName = createField({ label: localText("Full name", "Magaca oo buuxa"), name: "fullName", required: true, maxLength: 160, autocomplete: "off" });
    const email = createField({ label: localText("Sign-in email", "Iimaylka gelitaanka"), name: "email", type: "email", required: true, maxLength: 254, autocomplete: "off" });
    const role = createField({
        label: localText("Role", "Door"),
        name: "roleId",
        required: true,
        options: roles.map((entry) => ({ value: entry.id, label: roleLabel(entry.name) })),
        blankLabel: localText("Choose a role", "Dooro door")
    });
    const roleHelp = node("p", "field-help");
    role.wrapper.append(roleHelp);
    const picker = customerPicker({
        legend: localText("Customer record to link", "Diiwaanka macmiilka la xirayo"),
        help: localText("Customer accounts must be linked to the customer's record. Records already linked to an account cannot be chosen.", "Akoonnada macaamiishu waa inay ku xirnaadaan diiwaanka macmiilka. Diiwaannada horey ugu xiran akoon lama dooran karo."),
        disableLinked: true,
        onSelect: (customer) => {
            if (customer && !fullName.control.value.trim()) fullName.control.value = customer.fullName;
        }
    });
    picker.element.hidden = true;
    const roleName = () => roles.find((entry) => String(entry.id) === role.control.value)?.name ?? "";
    role.control.addEventListener("change", () => {
        roleHelp.textContent = roleDescription(roleName());
        picker.element.hidden = roleName() !== "customer";
    });
    const form = node("form", "module-form");
    form.id = "userCreateForm";
    const error = node("div", "form-error-slot");
    const result = node("div", "form-result-slot");
    const submit = button(localText("Create account", "Abuur akoonka"), "button button-primary", "submit");
    const back = link(route("users-and-roles"), localText("Back to accounts", "Ku noqo akoonnada"), "button button-secondary");
    const actions = node("div", "module-actions");
    actions.append(submit, back);
    form.append(formGrid(fullName, email, role), picker.element, error, actions);
    card.append(form, result);
    content.append(card, rolesPanel(roles));
    // Opened from a customer record: preselect the customer role and that record.
    const presetCustomer = params.get("customer");
    if (presetCustomer && /^\d+$/.test(presetCustomer)) {
        const customerRole = roles.find((entry) => entry.name === "customer");
        if (customerRole) {
            role.control.value = String(customerRole.id);
            role.control.dispatchEvent(new Event("change"));
        }
        try {
            const customer = await fetchData(`/customers/${presetCustomer}`);
            if (!customer.userId) {
                picker.select(customer);
                if (customer.email && !email.control.value) email.control.value = customer.email;
            }
        } catch {
            // The administrator can still search for the record.
        }
    }
    let submitting = false;
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        if (submitting) return;
        error.replaceChildren();
        result.replaceChildren();
        if (!form.reportValidity()) return;
        const isCustomer = roleName() === "customer";
        if (isCustomer && !picker.validate(localText("Choose the customer record for this account.", "Dooro diiwaanka macmiilka ee akoonkan."))) return;
        submitting = true;
        setBusy(submit, true, localText("Creating…", "Waa la abuurayaa…"));
        try {
            const body = { fullName: fullName.control.value.trim(), email: email.control.value.trim(), roleId: Number(role.control.value) };
            if (isCustomer) body.customerId = Number(picker.value.id);
            const response = await apiRequest("/users", { method: "POST", body });
            form.hidden = true;
            appendSuccess(result, localText(`Account created for ${response.data.fullName}.`, `Akoon ayaa loo abuuray ${response.data.fullName}.`));
            if (response.data.temporaryPassword) result.append(temporaryPasswordNotice(response.data.temporaryPassword, response.data.fullName));
            const next = node("div", "module-actions");
            next.append(link(route("users-and-roles", response.data.id), localText("Open account", "Fur akoonka"), "button button-primary"), link(route("users-and-roles"), localText("Back to accounts", "Ku noqo akoonnada"), "button button-secondary"));
            result.append(next);
        } catch (requestError) {
            appendError(error, requestError);
            setBusy(submit, false);
            submitting = false;
        }
    });
}

/* -------------------------------------------------------------- details */

async function renderAccount(content, id, roles, currentUser) {
    const card = createCard("");
    content.append(card);
    let account;
    try {
        account = await fetchData(`/users/${encodeURIComponent(id)}`);
    } catch (error) {
        appendError(card, error);
        card.append(link(route("users-and-roles"), localText("Back to accounts", "Ku noqo akoonnada"), "button button-secondary"));
        return;
    }
    const self = String(account.id) === String(currentUser.id);
    const reload = () => {
        content.replaceChildren();
        void renderAccount(content, id, roles, currentUser);
    };
    let customerName = null;
    if (account.customerId) {
        try {
            customerName = (await fetchData(`/customers/${account.customerId}`)).fullName;
        } catch {
            customerName = null;
        }
    }
    const header = node("div", "record-header record-header-split");
    const copy = node("div");
    copy.append(node("h2", "module-card-title", account.fullName), node("p", "muted record-header-meta", account.email));
    const headerStart = node("div", "record-header");
    headerStart.append(avatar(account.fullName, "avatar-initials avatar-large"), copy);
    const badges = node("span", "badge-stack");
    badges.append(roleBadge(account.role), activeBadge(account.isActive));
    header.append(headerStart, badges);
    card.append(header, detailGrid([
        [localText("Role", "Door"), roleLabel(account.role)],
        [localText("Status", "Xaalad"), account.isActive ? localText("Active", "Firfircoon") : localText("Inactive — cannot sign in", "Aan firfircoonayn — ma geli karo")],
        [localText("Linked customer record", "Diiwaanka macmiilka ee ku xiran"), account.customerId
            ? link(route("customers", account.customerId), customerName ?? localText("Open customer record", "Fur diiwaanka macmiilka"))
            : localText("None", "Ma jiro")],
        [localText("Password", "Furaha sirta"), account.passwordChangeRequired ? localText("Must be changed at next sign-in", "Waa in la beddelaa gelitaanka xiga") : localText("Set by the account holder", "Qofka akoonka leh ayaa dejiyey")],
        [localText("Last sign-in", "Gelitaankii ugu dambeeyey"), account.lastSignInAt ? formatDateTime(account.lastSignInAt) : localText("Never", "Weligeed")],
        [localText("Created", "La abuuray"), formatDate(account.createdAt)]
    ]));
    if (self) card.append(node("p", "notice-banner notice-neutral", localText(
        "This is your own account. Change your name, email or password from My profile. You cannot deactivate or reset your own account here.",
        "Kani waa akoonkaaga. Magacaaga, iimaylka ama furaha sirta ka beddel Xogtayda. Halkan kuma joojin kartid kumana dib u dejin kartid akoonkaaga."
    )));
    const back = node("div", "module-actions");
    back.append(link(route("users-and-roles"), localText("Back to accounts", "Ku noqo akoonnada"), "button button-secondary"));
    card.append(back);

    const grid = node("div", "role-management-grid");
    content.append(grid);

    // Account details
    const detailsCard = createCard(localText("Account details", "Faahfaahinta akoonka"));
    const name = createField({ label: localText("Full name", "Magaca oo buuxa"), name: "fullName", required: true, maxLength: 160, value: account.fullName });
    const email = createField({ label: localText("Sign-in email", "Iimaylka gelitaanka"), name: "email", type: "email", required: true, maxLength: 254, value: account.email });
    const detailsForm = node("form", "module-form");
    detailsForm.id = "userDetailsForm";
    const detailsError = node("div", "form-error-slot");
    const save = button(localText("Save details", "Kaydi faahfaahinta"), "button button-primary", "submit");
    detailsForm.append(formGrid(name, email), detailsError, save);
    detailsForm.addEventListener("submit", async (event) => {
        event.preventDefault();
        detailsError.replaceChildren();
        if (!detailsForm.reportValidity()) return;
        const body = {};
        if (name.control.value.trim() !== account.fullName) body.fullName = name.control.value.trim();
        if (email.control.value.trim().toLowerCase() !== account.email.toLowerCase()) body.email = email.control.value.trim();
        if (!Object.keys(body).length) {
            showToast(localText("Nothing has changed.", "Waxba isma beddelin."), "info");
            return;
        }
        setBusy(save, true);
        try {
            await apiRequest(`/users/${account.id}`, { method: "PATCH", body });
            showToast(localText("Account details saved.", "Faahfaahinta akoonka waa la kaydiyey."));
            reload();
        } catch (requestError) {
            appendError(detailsError, requestError);
            setBusy(save, false);
        }
    });
    detailsCard.append(detailsForm);
    if (self) detailsForm.querySelectorAll("input, button").forEach((control) => { control.disabled = true; });
    grid.append(detailsCard);

    // Role
    const roleCard = createCard(localText("Role and access", "Doorka iyo gelitaanka"));
    const roleField = createField({
        label: localText("Role", "Door"),
        name: "roleId",
        required: true,
        options: roles.map((entry) => ({ value: entry.id, label: roleLabel(entry.name) })),
        blankLabel: localText("Choose a role", "Dooro door")
    });
    roleField.control.value = account.roleId ? String(account.roleId) : "";
    const roleHelp = node("p", "field-help", roleDescription(account.role));
    roleField.wrapper.append(roleHelp);
    // Choosing the customer role for an unlinked account asks for its customer
    // record here; the API sets the role and the link together.
    const roleCustomerPicker = account.customerId ? null : customerPicker({
        legend: localText("Customer record for this account", "Diiwaanka macmiilka ee akoonkan"),
        help: localText("A customer account must belong to one customer record.", "Akoon macmiil waa inuu ka tirsanaadaa hal diiwaan macmiil."),
        disableLinked: true,
        autoLoad: false
    });
    if (roleCustomerPicker) roleCustomerPicker.element.hidden = true;
    const roleNameOf = (value) => roles.find((entry) => String(entry.id) === value)?.name;
    roleField.control.addEventListener("change", () => {
        const chosen = roleNameOf(roleField.control.value);
        roleHelp.textContent = roleDescription(chosen);
        if (roleCustomerPicker) {
            roleCustomerPicker.element.hidden = chosen !== "customer";
            if (chosen === "customer") roleCustomerPicker.reload();
        }
    });
    const roleError = node("div", "form-error-slot");
    const assign = button(localText("Save role", "Kaydi doorka"), "button button-primary");
    const revoke = button(localText("Remove role", "Ka qaad doorka"), "button button-danger");
    revoke.hidden = !account.role;
    const roleActions = node("div", "module-actions");
    roleActions.append(assign, revoke);
    roleCard.append(roleField.wrapper);
    if (roleCustomerPicker) roleCard.append(roleCustomerPicker.element);
    if (account.customerId && account.role === "customer") {
        roleCard.append(node("p", "field-help", localText(
            "This account is linked to a customer record, so it can only have the customer role. To give it a staff role, remove the role first and then the link.",
            "Akoonkan wuxuu ku xiran yahay diiwaan macmiil, sidaas darteed doorka macmiilka oo keliya ayuu yeelan karaa. Si aad u siiso door shaqaale, marka hore ka qaad doorka, kadibna xiriirka."
        )));
    }
    roleCard.append(roleError, roleActions);
    assign.addEventListener("click", async () => {
        roleError.replaceChildren();
        const target = roles.find((entry) => String(entry.id) === roleField.control.value);
        if (!target) {
            roleField.control.reportValidity();
            return;
        }
        if (target.name === account.role) {
            showToast(localText("The account already has this role.", "Akoonku horey ayuu u lahaa doorkan."), "info");
            return;
        }
        if (target.name === "customer" && !account.customerId && !roleCustomerPicker?.validate(localText("Choose the customer record this account belongs to.", "Dooro diiwaanka macmiilka ee akoonkan uu ka tirsan yahay."))) {
            return;
        }
        if (target.name !== "customer" && account.customerId) {
            appendInlineError(roleError, localText(
                "This account is linked to a customer record. Remove the customer role, then the link, before giving it this role.",
                "Akoonkan wuxuu ku xiran yahay diiwaan macmiil. Ka qaad doorka macmiilka, kadibna xiriirka, ka hor intaadan siin doorkan."
            ));
            return;
        }
        const confirmed = await confirmDialog({
            title: self ? localText("Change your own role?", "Ma beddelaysaa doorkaaga?") : localText("Change this role?", "Ma beddelaysaa doorkan?"),
            message: localText(
                `${account.fullName} will become “${roleLabel(target.name)}”. ${self ? "You may lose access to this screen." : "They will be signed out on their next action."}`,
                `${account.fullName} wuxuu noqonayaa “${roleLabel(target.name)}”. ${self ? "Waxaa laga yaabaa inaad waydo gelitaanka shaashaddan." : "Waa laga saarayaa ficilkiisa xiga."}`
            ),
            confirmLabel: localText("Change role", "Beddel doorka"),
            danger: self || account.role === "administrator"
        });
        if (!confirmed) return;
        setBusy(assign, true);
        try {
            const body = { roleId: Number(target.id) };
            if (target.name === "customer" && !account.customerId) body.customerId = Number(roleCustomerPicker.value.id);
            await apiRequest(`/users/${account.id}/role`, { method: "PUT", body });
            showToast(localText("Role updated.", "Doorka waa la cusboonaysiiyey."));
            if (self) window.location.replace("?page=dashboard");
            else reload();
        } catch (requestError) {
            appendError(roleError, requestError);
            setBusy(assign, false);
        }
    });
    revoke.addEventListener("click", async () => {
        roleError.replaceChildren();
        const confirmed = await confirmDialog({
            title: localText("Remove this role?", "Ma ka qaadaysaa doorkan?"),
            message: localText(
                `${account.fullName} keeps the account but cannot sign in until a new role is given.`,
                `${account.fullName} wuxuu haynayaa akoonka laakiin ma geli karo ilaa door cusub la siiyo.`
            ),
            confirmLabel: localText("Remove role", "Ka qaad doorka"),
            danger: true
        });
        if (!confirmed) return;
        setBusy(revoke, true);
        try {
            await apiRequest(`/users/${account.id}/role`, { method: "DELETE" });
            showToast(localText("Role removed.", "Doorka waa la qaaday."));
            if (self) window.location.replace("?page=login");
            else reload();
        } catch (requestError) {
            appendError(roleError, requestError);
            setBusy(revoke, false);
        }
    });
    grid.append(roleCard);

    // Activation and password reset
    const securityCard = createCard(localText("Sign-in and security", "Gelitaanka iyo ammaanka"));
    const toggle = button(account.isActive ? localText("Deactivate account", "Jooji akoonka") : localText("Activate account", "Hawlgeli akoonka"), account.isActive ? "button button-danger" : "button button-primary");
    const reset = button(localText("Reset password", "Dib u deji furaha sirta"), "button button-secondary");
    const securityResult = node("div", "form-result-slot");
    const securityActions = node("div", "module-actions");
    securityActions.append(toggle, reset);
    securityCard.append(node("p", "muted", localText(
        "Deactivated accounts cannot sign in. A password reset creates a temporary password and ends the person's current sessions.",
        "Akoonnada la joojiyey ma geli karaan. Dib u dejinta furaha sirta waxay abuurtaa fure ku meel gaar ah, waxayna joojisaa fadhiyada qofka."
    )), securityActions, securityResult);
    if (self) {
        toggle.disabled = true;
        reset.disabled = true;
        securityCard.append(node("p", "field-help", localText("Not available for your own account.", "Looma heli karo akoonkaaga.")));
    }
    toggle.addEventListener("click", async () => {
        securityResult.replaceChildren();
        const activate = !account.isActive;
        const confirmed = await confirmDialog({
            title: activate ? localText("Activate this account?", "Ma hawlgelinaysaa akoonkan?") : localText("Deactivate this account?", "Ma joojinaysaa akoonkan?"),
            message: activate
                ? localText(`${account.fullName} will be able to sign in again.`, `${account.fullName} mar kale ayuu geli karaa.`)
                : localText(`${account.fullName} will be signed out and cannot sign in until the account is activated again.`, `${account.fullName} waa laga saarayaa mana geli karo ilaa akoonka dib loo hawlgeliyo.`),
            confirmLabel: activate ? localText("Activate", "Hawlgeli") : localText("Deactivate", "Jooji"),
            danger: !activate
        });
        if (!confirmed) return;
        setBusy(toggle, true);
        try {
            await apiRequest(`/users/${account.id}`, { method: "PATCH", body: { isActive: activate } });
            showToast(activate ? localText("Account activated.", "Akoonka waa la hawlgeliyey.") : localText("Account deactivated.", "Akoonka waa la joojiyey."));
            reload();
        } catch (requestError) {
            appendError(securityResult, requestError);
            setBusy(toggle, false);
        }
    });
    reset.addEventListener("click", async () => {
        securityResult.replaceChildren();
        const confirmed = await confirmDialog({
            title: localText("Reset this password?", "Ma dib u dejinaysaa furahan sirta?"),
            message: localText(
                `${account.fullName}'s current password stops working immediately. You will see a temporary password once and must give it to them in person.`,
                `Furaha sirta hadda ee ${account.fullName} isla markiiba wuu joogsanayaa. Waxaad arki doontaa fure ku meel gaar ah hal mar, waana inaad si toos ah u siisaa.`
            ),
            confirmLabel: localText("Reset password", "Dib u deji furaha"),
            danger: true
        });
        if (!confirmed) return;
        setBusy(reset, true);
        try {
            const response = await apiRequest(`/users/${account.id}/password-reset`, { method: "POST", body: {} });
            setBusy(reset, false);
            reset.disabled = true;
            securityResult.append(temporaryPasswordNotice(response.data.temporaryPassword, account.fullName));
        } catch (requestError) {
            appendError(securityResult, requestError);
            setBusy(reset, false);
        }
    });
    grid.append(securityCard);

    // Customer link
    const linkCard = createCard(localText("Customer record link", "Xiriirka diiwaanka macmiilka"), localText(
        "A customer account sees the warranties and claims of its linked customer record. The record's contact email may differ from the sign-in email.",
        "Akoonka macmiilku wuxuu arkaa dammaanadaha iyo codsiyada diiwaanka macmiilka ee ku xiran. Iimaylka xiriirka diiwaanku wuu ka duwanaan karaa iimaylka gelitaanka."
    ));
    const linkResult = node("div", "form-result-slot");
    const linkedText = node("p", "", localText(`Linked to ${customerName ?? "a customer record"}.`, `Waxay ku xiran tahay ${customerName ?? "diiwaan macmiil"}.`));
    if (account.customerId && account.role === "customer") {
        // A customer account always keeps one record; it can be switched to another unlinked record.
        const picker = customerPicker({ legend: localText("Switch to another customer record", "U beddel diiwaan macmiil kale"), disableLinked: true, autoLoad: false });
        const details = node("details", "inline-disclosure");
        details.append(node("summary", "", localText("Change linked record", "Beddel diiwaanka ku xiran")));
        const save = button(localText("Link this record instead", "Ku xir diiwaankan beddelkiisa"), "button button-primary");
        details.addEventListener("toggle", () => { if (details.open) picker.reload(); });
        save.addEventListener("click", async () => {
            linkResult.replaceChildren();
            if (!picker.validate(localText("Choose a customer record.", "Dooro diiwaan macmiil."))) return;
            const confirmed = await confirmDialog({
                title: localText("Change the linked record?", "Ma beddelaysaa diiwaanka ku xiran?"),
                message: localText(
                    `${account.fullName} will see the warranties and claims of ${picker.value.fullName} instead of ${customerName ?? "the current record"}.`,
                    `${account.fullName} wuxuu arki doonaa dammaanadaha iyo codsiyada ${picker.value.fullName} halkii uu ka arki lahaa ${customerName ?? "diiwaanka hadda"}.`
                ),
                confirmLabel: localText("Change link", "Beddel xiriirka")
            });
            if (!confirmed) return;
            setBusy(save, true);
            try {
                await apiRequest(`/users/${account.id}`, { method: "PATCH", body: { customerId: Number(picker.value.id) } });
                showToast(localText("Customer record linked.", "Diiwaanka macmiilka waa la xiray."));
                reload();
            } catch (requestError) {
                appendError(linkResult, requestError);
                setBusy(save, false);
            }
        });
        details.append(picker.element, save);
        linkCard.append(linkedText, details, linkResult);
    } else if (account.customerId) {
        // Roleless (or legacy staff) account still linked to a record: allow removing the link.
        const unlink = button(localText("Remove link", "Ka saar xiriirka"), "button button-danger");
        if (account.role) {
            linkCard.append(node("p", "notice-banner", localText(
                "Needs review: this account has a staff role but is still linked to a customer record. Remove the link.",
                "Dib u eegis ayuu u baahan yahay: akoonkan wuxuu leeyahay door shaqaale laakiin weli wuxuu ku xiran yahay diiwaan macmiil. Ka saar xiriirka."
            )));
        }
        unlink.addEventListener("click", async () => {
            linkResult.replaceChildren();
            const confirmed = await confirmDialog({
                title: localText("Remove the customer link?", "Ma ka saaraysaa xiriirka macmiilka?"),
                message: localText("The customer record is kept; only the link to this account is removed.", "Diiwaanka macmiilka waa la hayaa; xiriirka akoonkan oo keliya ayaa la saarayaa."),
                confirmLabel: localText("Remove link", "Ka saar xiriirka"),
                danger: true
            });
            if (!confirmed) return;
            setBusy(unlink, true);
            try {
                await apiRequest(`/users/${account.id}`, { method: "PATCH", body: { customerId: null } });
                showToast(localText("Customer link removed.", "Xiriirka macmiilka waa la saaray."));
                reload();
            } catch (requestError) {
                appendError(linkResult, requestError);
                setBusy(unlink, false);
            }
        });
        linkCard.append(linkedText, unlink, linkResult);
    } else if (!account.role) {
        linkCard.append(node("p", "muted", localText(
            "To make this a customer account, choose the customer role above and pick its customer record there.",
            "Si aad uga dhigto akoon macmiil, kor ka dooro doorka macmiilka oo halkaas ka dooro diiwaankiisa macmiilka."
        )));
    } else {
        linkCard.append(node("p", "muted", localText("Only customer accounts are linked to customer records.", "Akoonnada macaamiisha oo keliya ayaa lagu xiraa diiwaannada macaamiisha.")));
    }
    grid.append(linkCard);
}

export async function renderUsersModule(content, id, currentUser) {
    let roles;
    try {
        roles = await loadRoles();
    } catch (error) {
        appendError(content, error);
        return;
    }
    const params = new URLSearchParams(window.location.search);
    if (id) await renderAccount(content, id, roles, currentUser);
    else if (params.get("new") === "1") await renderCreateAccount(content, roles);
    else await renderDirectory(content, roles);
}

export { errorMessage };
