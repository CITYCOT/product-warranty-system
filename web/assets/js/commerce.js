/*
 * Phase 6E-6I workspace screens: orders and hand-over, the point of sale,
 * returns, sales reports, shop settings and delivery zones, purchase-link
 * reviews, and the customer's orders, devices, addresses and purchase linking.
 *
 * Every rule (who may do what, prices, discounts, warranty activation) is
 * enforced by the API; these screens only offer the actions the server lists
 * in each record's `actions` and show its answers.
 */
import { ApiError, apiDownload, apiRequest, errorMessage } from "./api.js";
import { t } from "./i18n.js";
import {
    appendError, appendSuccess, button, createCard, createField, createPage, detailGrid, fetchData, formGrid, link,
    loadingState, localText as L, node, pagination, queryString, route, setBusy, table
} from "./module-ui.js";
import { buildIcon, confirmDialog, showToast } from "./ui.js";
import { formatDate, formatDateTime, formatNumber, referenceNumber } from "./format.js";
import { formatMoney, inventoryStatusBadge } from "./catalog-format.js";
import { distributionChart } from "./charts.js";
import { customerPicker } from "./pickers.js";
import { printElement } from "./qr-code.js";
import { orderView } from "./store-checkout.js";
import { newIdempotencyKey, orderStatusLabel, paymentMethodLabel, paymentStatusLabel, variantText } from "./store-core.js";
import { productImage } from "./product-media.js";

const ORDER_STATUSES = ["pending", "confirmed", "preparing", "ready_for_pickup", "out_for_delivery", "delivered", "completed", "cancelled", "returned", "refunded"];
const RETURN_STATUS = {
    requested: ["Requested", "La codsaday"], approved: ["Approved: bring the device", "La oggolaaday: keen qalabka"], rejected: ["Rejected", "La diiday"],
    received: ["Received, awaiting inspection", "La helay, baaris ayuu sugayaa"], inspected: ["Inspected", "La baaray"], refunded: ["Refunded (simulated)", "Lacagta waa la celiyey (jilid)"],
    exchanged: ["Exchanged", "La beddelay"], closed: ["Closed", "La xiray"]
};
const params = () => new URLSearchParams(window.location.search);
const money = (value) => formatMoney(value);
const icon = (name) => buildIcon(name);
/** RC4: the product photo (or the drawing for its type) beside a product name. */
const withThumb = (image, name, content, size = "sm") => node("span", "product-table-cell", [productImage({ image, model: name }, size), content]);

function orderStatus(status) {
    return node("span", `store-status store-status-${status}`, orderStatusLabel(status));
}

function returnStatus(status) {
    return node("span", `store-status store-status-${status === "rejected" || status === "closed" ? "cancelled" : status === "refunded" || status === "exchanged" ? "completed" : "pending"}`,
        RETURN_STATUS[status] ? L(...RETURN_STATUS[status]) : status);
}

function demoLabel() {
    return node("span", "commerce-demo-label", [icon("info"), L("Demonstration data: simulated payments", "Xog tijaabo: lacag-bixin jilid ah")]);
}

function saveBlob(blob, filename) {
    const url = URL.createObjectURL(blob);
    const anchor = Object.assign(document.createElement("a"), { href: url, download: filename });
    document.body.append(anchor);
    anchor.click();
    anchor.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/** Select built on createField: an option with value "" becomes its blank entry; without one, no blank entry is offered. */
function selectField(label, name, options, value = "") {
    const blank = options.find(([v]) => v === "");
    const field = createField({ label, name, options: options.filter(([v]) => v !== "").map(([v, text]) => ({ value: v, label: text })), blankLabel: blank?.[1], value });
    if (!blank) field.control.querySelector('option[value=""]')?.remove();
    return field;
}

/* ================================================================== orders (store) */

async function renderOrders(root, id, user) {
    if (id) return renderOrderDetail(root, id, user);
    const content = createPage(root, L("Orders", "Dalabyada"), L("Online orders and in-store sales: payment, preparation, hand-over and refunds.", "Dalabyada online iyo iibka dukaanka: lacag-bixin, diyaarin, dhiibis iyo lacag-celin."));
    const card = createCard("");
    const form = node("form", "commerce-toolbar");
    form.id = "orderFilters";
    const query = params();
    const status = selectField(L("Status", "Xaalad"), "status", [["", L("All", "Dhammaan")], ["open", L("Open (not finished)", "Furan (aan dhammaan)")], ...ORDER_STATUSES.map((s) => [s, orderStatusLabel(s)])], query.get("status") ?? "open");
    const channel = selectField(L("Channel", "Kanaal"), "channel", [["", L("All", "Dhammaan")], ["online", L("Online", "Online")], ["in_store", L("In store", "Dukaanka")]], query.get("channel") ?? "");
    const payment = selectField(L("Payment", "Lacag-bixin"), "paymentStatus", [["", L("All", "Dhammaan")], ["unpaid", paymentStatusLabel("unpaid")], ["paid", paymentStatusLabel("paid")], ["partially_refunded", paymentStatusLabel("partially_refunded")], ["refunded", paymentStatusLabel("refunded")]], query.get("paymentStatus") ?? "");
    const search = createField({ label: L("Search", "Raadi"), name: "q", type: "search", placeholder: L("Order number, name, phone or email", "Lambarka dalabka, magac, telefoon ama iimayl"), value: query.get("q") ?? "", maxLength: 100 });
    form.append(status.wrapper, channel.wrapper, payment.wrapper, search.wrapper);
    let discount = null;
    if (user.role === "manager") {
        discount = Object.assign(document.createElement("input"), { type: "checkbox", name: "discountApproval", checked: query.get("discountApproval") === "pending" });
        form.append(node("label", "store-check", [discount, node("span", "", L("Discounts waiting for me", "Qiimo-dhimis i sugaysa"))]));
    }
    form.append(button(L("Show", "Muuji"), "button button-secondary", "submit"));
    if (user.role !== "administrator") card.append(node("div", "commerce-actions", [link(route("pos"), L("New in-store sale", "Iib dukaan oo cusub"), "button button-primary")]));
    const results = node("div");
    card.append(form, results);
    content.append(card);
    let page = 1;
    const load = async () => {
        results.replaceChildren(loadingState());
        const filters = { status: status.control.value, channel: channel.control.value, paymentStatus: payment.control.value, q: search.control.value.trim(), discountApproval: discount?.checked ? "pending" : "", page, limit: 20 };
        try {
            const response = await apiRequest(`/orders?${queryString(filters)}`);
            results.replaceChildren(table(
                [L("Order", "Dalab"), L("Customer", "Macmiil"), L("Items", "Alaab"), L("Total", "Wadar"), L("Status", "Xaalad"), L("Payment", "Lacag-bixin"), L("Placed", "La sameeyey")],
                response.data.map((order) => [
                    link(route("orders", order.id), order.orderNumber),
                    order.customerName,
                    withThumb(order.image, order.firstItem, node("span", "", `${order.firstItem ?? "—"}${order.units > 1 ? L(` + ${order.units - 1} more`, ` + ${order.units - 1} kale`) : ""}`)),
                    money(order.total),
                    node("span", "", [orderStatus(order.status), order.discountApproval === "pending" ? node("span", "store-badge store-badge-offer", L("Discount approval", "Oggolaansho qiimo-dhimis")) : ""]),
                    `${paymentStatusLabel(order.paymentStatus)} · ${paymentMethodLabel(order.paymentMethod)}`,
                    formatDateTime(order.createdAt)
                ]),
                L("No orders match these filters.", "Dalab u dhigma lama helin.")
            ), pagination(response.meta, (next) => { page = next; void load(); }));
        } catch (error) {
            results.replaceChildren();
            appendError(results, error);
        }
    };
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        page = 1;
        void load();
    });
    await load();
}

async function renderOrderDetail(root, id, user) {
    const order = await fetchData(`/orders/${encodeURIComponent(id)}`);
    const refresh = () => void renderOrderDetail(root, id, user);
    const content = createPage(root, L(`Order ${order.orderNumber}`, `Dalab ${order.orderNumber}`),
        `${order.channel === "online" ? L("Online order", "Dalab online") : L("In-store sale", "Iib dukaan")} · ${formatDateTime(order.createdAt)}`);
    const summary = createCard("");
    summary.id = "orderSummary";
    summary.append(node("div", "commerce-actions", [orderStatus(order.status), node("span", "store-badge", `${paymentStatusLabel(order.paymentStatus)} · ${paymentMethodLabel(order.paymentMethod)}`),
        order.isDemo ? demoLabel() : ""]),
    detailGrid([
        // The printed summary stands alone, so it carries the number and date itself.
        [L("Order number", "Lambarka dalabka"), node("span", "identifier", order.orderNumber)],
        [L("Date", "Taariikhda"), formatDateTime(order.createdAt)],
        [L("Customer", "Macmiil"), link(route("customers", order.customer.id), order.customer.name)],
        [L("Phone", "Telefoon"), order.customer.phone],
        [L("Email", "Iimayl"), order.customer.email],
        [L("Online account", "Akoon online"), order.customer.hasAccount ? L("Yes", "Haa") : L("No", "Maya")],
        [L("Fulfilment", "Gudbin"), order.fulfilment === "pickup" ? L("Store pickup", "Dukaanka kasoo qaado") : L(`Delivery: ${order.deliveryZoneName}`, `Gaarsiin: ${order.deliveryZoneName}`)],
        ...(order.fulfilment === "delivery" ? [[L("Deliver to", "U geey"), `${order.recipientName} · ${order.recipientPhone} · ${order.addressLine}${order.deliveryDirections ? ` (${order.deliveryDirections})` : ""}`]] : []),
        [L("Items", "Alaab"), money(order.subtotal)],
        [L("Discount", "Qiimo-dhimis"), Number(order.discountTotal) > 0 ? `−${money(order.discountTotal)} (${discountApprovalText(order.discountApproval)})` : "—"],
        [L("Delivery fee", "Khidmadda gaarsiinta"), order.fulfilment === "delivery" ? money(order.deliveryFee) : "Free"], // owner's wording, the same in Somali,
        [L("Total (USD)", "Wadarta (USD)"), node("strong", "", money(order.total))],
        [L("Reserved until", "La xijiyey ilaa"), order.status === "pending" || (order.paymentStatus === "unpaid" && order.reservedUntil) ? formatDateTime(order.reservedUntil) : "—"],
        [L("Handed over", "La dhiibay"), order.handedOverAt ? formatDateTime(order.handedOverAt) : "—"],
        ...(order.cancelReason ? [[L("Cancelled because", "Waa la joojiyey sababtoo ah"), order.cancelReason]] : [])
    ]));
    // RC2: the printed summary is the customer's paper record, so it also lists every device
    // with its warranty reference and dates. Print only: on screen the same facts are in
    // "Items and devices" below. Nothing beyond what the order page already shows staff.
    const printedUnits = order.items.flatMap((item) => item.units.map((unit) => [
        `${item.name}${item.variantLabel ? ` · ${variantText(item.variantLabel)}` : ""}`,
        node("span", "long-identifier", [unit.imei ? `IMEI ${unit.imei}${unit.secondaryImei ? ` / ${unit.secondaryImei}` : ""}` : "", unit.serialNumber ? `${unit.imei ? " · " : ""}S/N ${unit.serialNumber}` : ""].join("") || L("Assigned at hand-over", "Waxaa la qoondeeyaa marka la dhiibo")),
        unit.warrantyId
            ? `${referenceNumber("warranty", unit.warrantyId)} · ${unit.warrantyRevoked ? L("ended (returned)", "dhammaatay (la celiyey)") : L(`until ${formatDate(unit.warrantyExpiresOn)}`, `ilaa ${formatDate(unit.warrantyExpiresOn)}`)}`
            : L(`${item.warrantyDays} days from hand-over`, `${item.warrantyDays} maalmood laga bilaabo dhiibista`),
        unit.returnUntil ? formatDate(unit.returnUntil) : "—"
    ]));
    if (printedUnits.length) {
        summary.append(node("section", "print-only order-print-devices", [
            node("h3", "", L("Devices and warranties", "Qalabka iyo dammaanadda")),
            table([L("Device", "Qalab"), L("IMEI / serial number", "IMEI / lambarka taxanaha"), L("Warranty", "Dammaanad"), L("Return until", "Celin ilaa")], printedUnits, "")
        ]));
    }
    const print = button(L("Print summary", "Daabac soo koobidda"), "button button-secondary");
    print.prepend(icon("printer"));
    print.addEventListener("click", () => printElement(summary));
    summary.append(node("div", "commerce-actions", [print, link(route("orders"), L("Back to orders", "Ku noqo dalabyada"), "button button-ghost")]));

    const items = createCard(L("Items and devices", "Alaabta iyo qalabka"));
    for (const item of order.items) {
        items.append(withThumb(item.image, item.name, node("h3", "", `${item.quantity} × ${item.name}`), "md"), node("p", "muted", `${variantText(item.variantLabel)}${item.color ? ` · ${item.color}` : ""} · ${money(item.unitPrice)}${Number(item.discountPerUnit) > 0 ? L(` (−${money(item.discountPerUnit)} each)`, ` (−${money(item.discountPerUnit)} midkiiba)`) : ""} · ${L(`${item.warrantyDays}-day warranty`, `dammaanad ${item.warrantyDays} maalmood`)}`),
        table([L("Device", "Qalab"), L("Status", "Xaalad"), L("Warranty", "Dammaanad"), L("Return", "Celin")], item.units.map((unit) => [
            node("span", "long-identifier", unit.imei ? `IMEI ${unit.imei}${unit.secondaryImei ? ` / ${unit.secondaryImei}` : ""}` : unit.serialNumber ? `S/N ${unit.serialNumber}` : L("Assigned at hand-over", "Waxaa la qoondeeyaa marka la dhiibo")),
            unitStatusText(unit.status),
            unit.warrantyId ? link(route("warranty-lookup", unit.warrantyId), unit.warrantyRevoked ? L("Ended (returned)", "Dhammaatay (la celiyey)") : L(`Until ${formatDate(unit.warrantyExpiresOn)}`, `Ilaa ${formatDate(unit.warrantyExpiresOn)}`)) : "—",
            unit.return ? link(route("returns", unit.return.id), L(...(RETURN_STATUS[unit.return.status] ?? [unit.return.status, unit.return.status]))) : unit.returnUntil ? L(`Possible until ${formatDate(unit.returnUntil)}`, `Suurtagal ilaa ${formatDate(unit.returnUntil)}`) : "—"
        ]), L("No devices.", "Qalab ma jiro.")));
    }

    const actions = createCard(L("Actions", "Ficillada"), L("Only the steps allowed for this order and your role are shown.", "Waxaa la muujiyaa oo keliya tallaabooyinka loo oggol yahay dalabkan iyo doorkaaga."));
    const output = node("div", "store-form-message");
    output.setAttribute("role", "status");
    const run = async (control, request, success) => {
        output.replaceChildren();
        setBusy(control, true);
        try {
            const response = await request();
            showToast(success(response));
            refresh();
        } catch (error) {
            setBusy(control, false);
            appendError(output, error);
        }
    };
    const a = order.actions;
    if (a.decideDiscount) actions.append(discountDecision(order, run));
    if (a.pay) actions.append(staffPayment(order, run));
    const pending = order.payments.find((p) => p.status === "pending");
    if (pending && ["staff", "manager"].includes(user.role)) {
        const confirm = button(L("Simulate: provider confirms", "Jili: bixiyuhu wuu xaqiijiyey"), "button button-primary");
        const decline = button(L("Simulate: provider declines", "Jili: bixiyuhu wuu diiday"), "button button-ghost");
        confirm.addEventListener("click", () => run(confirm, () => apiRequest(`/demo-payments/${pending.id}/resolve`, { method: "POST", body: { outcome: "success" } }), () => L("Payment confirmed (simulated).", "Lacag-bixinta waa la xaqiijiyey (jilid).")));
        decline.addEventListener("click", () => run(decline, () => apiRequest(`/demo-payments/${pending.id}/resolve`, { method: "POST", body: { outcome: "failure" } }), () => L("Payment marked as failed (simulated).", "Lacag-bixinta waxaa loo calaamadeeyey fashil (jilid).")));
        actions.append(node("div", "store-pending-box", [node("p", "", L(`A simulated ${paymentMethodLabel(pending.method)} payment is pending.`, `Lacag-bixin jilid ah oo ${paymentMethodLabel(pending.method)} ayaa sugaysa.`)), node("div", "commerce-actions", [confirm, decline])]));
    }
    if (a.nextStatuses.length) {
        const row = node("div", "commerce-actions");
        for (const next of a.nextStatuses) {
            const control = button(L(`Mark as: ${orderStatusLabel(next)}`, `U calaamadee: ${orderStatusLabel(next)}`), "button button-secondary");
            control.addEventListener("click", () => run(control, () => apiRequest(`/orders/${order.id}/status`, { method: "POST", body: { status: next } }), () => L(`Status: ${orderStatusLabel(next)}.`, `Xaalad: ${orderStatusLabel(next)}.`)));
            row.append(control);
        }
        actions.append(node("h3", "", L("Progress", "Horumar")), row);
    }
    if (a.handOver) actions.append(handOverForm(order, run));
    if (a.refund) actions.append(refundForm(order, run));
    if (a.issueLinkCode) actions.append(linkCodeBox(order));
    if (a.cancel) {
        const reason = createField({ label: L("Reason for cancelling", "Sababta joojinta"), name: "cancelReason", maxLength: 200 });
        const control = button(L("Cancel order", "Jooji dalabka"), "button button-danger");
        control.addEventListener("click", async () => {
            const confirmed = await confirmDialog({ title: L("Cancel this order?", "Ma joojinaysaa dalabkan?"), message: order.paymentStatus === "paid" ? L("The simulated payment is refunded in full and the devices return to stock.", "Lacag-bixinta jilidda ah si buuxda ayaa loo celinayaa, qalabkuna kaydka ayuu ku noqonayaa.") : L("Reserved devices return to stock.", "Qalabka la xijiyey kaydka ayuu ku noqonayaa."), confirmLabel: L("Cancel order", "Jooji dalabka"), cancelLabel: L("Keep it", "Hay"), danger: true });
            if (!confirmed) return;
            void run(control, () => apiRequest(`/orders/${order.id}/cancel`, { method: "POST", body: reason.control.value.trim() ? { reason: reason.control.value.trim() } : {} }), () => L("Order cancelled.", "Dalabka waa la joojiyey."));
        });
        actions.append(node("h3", "", L("Cancel", "Jooji")), reason.wrapper, control);
    }
    if (!actions.querySelector("button")) actions.append(node("p", "muted", L("Nothing to do on this order right now.", "Hadda waxba lagama qabanayo dalabkan.")));
    actions.append(output);

    const history = createCard(L("History and payments", "Taariikhda iyo lacag-bixinta"));
    history.append(table([L("When", "Goorma"), L("Status", "Xaalad"), L("By", "Qofka"), L("Note", "Qoraal")],
        order.history.map((h) => [formatDateTime(h.at), orderStatusLabel(h.to), h.by ?? (h.byRole ? t(`role.${h.byRole}`) : L("System", "Nidaamka")), h.note ?? ""]), L("No history.", "Taariikh ma jirto.")),
    table([L("Payment", "Lacag-bixin"), L("Amount", "Lacag"), L("Result", "Natiijo"), L("Reference", "Tixraac")],
        [...order.payments.map((p) => [`${paymentMethodLabel(p.method)} (${L("simulated", "jilid")})`, money(p.amount), paymentResultText(p.status), p.reference]),
            ...order.refunds.map((r) => [L("Refund (simulated)", "Lacag-celin (jilid)"), `−${money(r.amount)}`, r.reason, r.reference])],
        L("No payments yet.", "Weli lacag lama bixin.")));
    content.append(node("div", "commerce-grid", [node("div", "", [summary, items]), node("div", "", [actions, history])]));
}

function paymentResultText(status) {
    return ({ succeeded: L("Succeeded", "Wuu guulaystay"), failed: L("Failed", "Wuu fashilmay"), cancelled: L("Cancelled", "La joojiyey"), pending: L("Pending", "Sugaya") })[status] ?? status;
}

function discountApprovalText(value) {
    return ({ not_required: L("no approval needed", "oggolaansho looma baahna"), pending: L("waiting for a manager", "maareeye ayuu sugayaa"), approved: L("approved", "la oggolaaday"), rejected: L("rejected", "la diiday") })[value] ?? value;
}

function unitStatusText(status) {
    return ({ reserved: L("Reserved", "La xijiyey"), sold: L("Handed over", "La dhiibay"), released: L("Released to stock", "Kaydka loo celiyey"), returned: L("Returned", "La soo celiyey") })[status] ?? status;
}

function discountDecision(order, run) {
    const note = createField({ label: L("Note (optional)", "Qoraal (ikhtiyaari)"), name: "discountNote", maxLength: 200 });
    const approve = button(L("Approve discount", "Oggolow qiimo-dhimista"), "button button-primary");
    const reject = button(L("Reject and cancel the sale", "Diid oo jooji iibka"), "button button-danger");
    const body = (decision) => ({ decision, ...(note.control.value.trim() ? { note: note.control.value.trim() } : {}) });
    approve.addEventListener("click", () => run(approve, () => apiRequest(`/orders/${order.id}/discount-decision`, { method: "POST", body: body("approve") }), () => L("Discount approved.", "Qiimo-dhimista waa la oggolaaday.")));
    reject.addEventListener("click", () => run(reject, () => apiRequest(`/orders/${order.id}/discount-decision`, { method: "POST", body: body("reject") }), () => L("Discount rejected; the sale was cancelled.", "Qiimo-dhimista waa la diiday; iibka waa la joojiyey.")));
    return node("div", "store-notice", [node("div", "", [node("strong", "", L(`A discount of ${money(order.discountTotal)} needs your approval.`, `Qiimo-dhimis ${money(order.discountTotal)} ah ayaa u baahan oggolaanshahaaga.`)), note.wrapper, node("div", "commerce-actions", [approve, reject])])]);
}

function staffPayment(order, run) {
    const box = node("div", "store-pay-form");
    const method = selectField(L("Method", "Habka"), "payMethod", order.actions.payMethods.map((m) => [m, paymentMethodLabel(m)]), order.paymentMethod);
    const scenario = selectField(L("Simulated result", "Natiijada jilidda"), "payScenario", [["success", L("Succeeds", "Wuu guulaystaa")], ["failure", L("Fails", "Wuu fashilmaa")], ["cancelled", L("Cancelled", "La joojiyey")], ["pending", L("Pending", "Sugaya")]]);
    const control = button(L(`Record payment of ${money(order.total)}`, `Diiwaangeli lacag-bixin ${money(order.total)}`), "button button-primary");
    let key = newIdempotencyKey();
    control.addEventListener("click", () => run(control, async () => {
        const response = await apiRequest(`/orders/${order.id}/payments`, { method: "POST", body: { method: method.control.value, scenario: scenario.control.value, idempotencyKey: key } });
        key = newIdempotencyKey();
        return response;
    }, (response) => L(`Simulated payment: ${paymentResultText(response.data.payment.status)}.`, `Lacag-bixin jilid ah: ${paymentResultText(response.data.payment.status)}.`)));
    box.append(node("h3", "", L("Payment (simulated)", "Lacag-bixin (jilid)")),
        node("p", "store-notice store-notice-demo", L("Demonstration only. Never ask the customer for a PIN, code or card details.", "Tijaabo keliya. Weligaa macmiilka ha weydiin PIN, koodh ama xogta kaarka.")),
        formGrid(method, scenario), control);
    return box;
}

function handOverForm(order, run) {
    const box = node("div", "store-pay-form");
    const reserved = order.items.flatMap((item) => item.units.filter((u) => u.status === "reserved").map((u) => ({ ...u, name: item.name })));
    const checks = reserved.map((unit) => {
        const input = Object.assign(document.createElement("input"), { type: "checkbox", value: String(unit.id), checked: true });
        return [input, node("label", "store-check", [input, node("span", "long-identifier", `${unit.name}: ${unit.imei ? `IMEI ${unit.imei}` : `S/N ${unit.serialNumber ?? unit.id}`}`)])];
    });
    const confirmBox = Object.assign(document.createElement("input"), { type: "checkbox" });
    confirmBox.id = "confirmHandover";
    const control = button(L("Confirm hand-over and activate warranties", "Xaqiiji dhiibista oo hawlgeli dammaanadaha"), "button button-primary");
    control.addEventListener("click", () => {
        const unitIds = checks.filter(([input]) => input.checked).map(([input]) => Number(input.value));
        if (!confirmBox.checked || !unitIds.length) {
            showToast(L("Tick the devices handed over and confirm.", "Calaamadee qalabka la dhiibay oo xaqiiji."), "error");
            return;
        }
        const body = { confirmHandover: true, ...(unitIds.length < reserved.length ? { unitIds } : {}) };
        void run(control, () => apiRequest(`/orders/${order.id}/handover`, { method: "POST", body }), (response) => L(`Handed over. ${response.data.warranties?.length ?? unitIds.length} warranty record(s) active from today.`, `Waa la dhiibay. ${response.data.warranties?.length ?? unitIds.length} dammaanad ayaa ka bilaabmay maanta.`));
    });
    box.append(node("h3", "", L("Hand-over", "Dhiibis")),
        node("p", "muted", L("A warranty starts only when the order is paid and the device is physically in the customer's hands. Untick devices not handed over today.", "Dammaanaddu waxay bilaabataa oo keliya marka dalabka la bixiyo oo qalabku gacanta macmiilka galo. Ka saar calaamadda qalabka aan maanta la dhiibin.")),
        ...checks.map(([, label]) => label), node("label", "store-check", [confirmBox, node("span", "", L("I confirm the customer received these devices.", "Waxaan xaqiijinayaa in macmiilku helay qalabkan."))]), control);
    return box;
}

function refundForm(order, run) {
    const box = node("div", "store-pay-form");
    const amount = createField({ label: L("Amount in USD (empty: everything still paid)", "Lacagta USD (bannaan: dhammaan inta la bixiyey)"), name: "refundAmount", inputMode: "decimal", maxLength: 12 });
    const reason = createField({ label: L("Reason", "Sabab"), name: "refundReason", maxLength: 200, required: true });
    const control = button(L("Refund (simulated)", "Lacag celi (jilid)"), "button button-secondary");
    const key = newIdempotencyKey();
    control.addEventListener("click", async () => {
        if (!reason.control.value.trim()) {
            reason.error.textContent = L("Give a reason.", "Sheeg sababta.");
            reason.control.focus();
            return;
        }
        const confirmed = await confirmDialog({ title: L("Record a refund?", "Ma diiwaangelinaysaa lacag-celin?"), message: L("This is simulated; no money moves. Returned devices are handled on the Returns screen.", "Tani waa jilid; lacag ma dhaqaaqdo. Qalabka la celiyey waxaa lagu maareeyaa shaashadda Celinta."), confirmLabel: L("Refund", "Celi"), cancelLabel: L("Back", "Dib"), danger: true });
        if (!confirmed) return;
        void run(control, () => apiRequest(`/orders/${order.id}/refunds`, { method: "POST", body: { reason: reason.control.value.trim(), idempotencyKey: key, ...(amount.control.value.trim() ? { amount: amount.control.value.trim() } : {}) } }), () => L("Refund recorded (simulated).", "Lacag-celinta waa la diiwaangeliyey (jilid)."));
    });
    box.append(node("h3", "", L("Refund", "Lacag-celin")), formGrid(amount, reason), control);
    return box;
}

function linkCodeBox(order) {
    const box = node("div", "store-pay-form");
    const control = button(L("Create a purchase-link code", "Samee koodh isku-xidhka iibka"), "button button-secondary");
    const output = node("div");
    control.addEventListener("click", async () => {
        setBusy(control, true);
        output.replaceChildren();
        try {
            const response = await apiRequest(`/orders/${order.id}/link-code`, { method: "POST", body: {} });
            const code = node("p", "store-identifier commerce-link-code", response.data.code);
            const printable = node("div", "store-notice store-notice-success", [node("div", "", [
                node("strong", "", L("Give this code to the customer now. It is shown only once.", "Koodhkan hadda sii macmiilka. Hal mar keliya ayaa la muujinayaa.")), code,
                node("p", "muted", L(`Valid for ${response.data.validForDays} days, single use. The customer enters it under "Link a store purchase" after confirming their email.`, `Wuxuu shaqaynayaa ${response.data.validForDays} maalmood, hal mar. Macmiilku wuxuu ku qoraa "Isku xidh iib dukaan" kadib marka uu xaqiijiyo iimaylkiisa.`))])]);
            const print = button(L("Print the code", "Daabac koodhka"), "button button-ghost");
            print.addEventListener("click", () => printElement(printable));
            output.append(printable, print);
            control.hidden = true;
        } catch (error) {
            appendError(output, error);
        } finally {
            setBusy(control, false);
        }
    });
    box.append(node("h3", "", L("Online account", "Akoon online")), node("p", "muted", L("The customer has no online account yet. A code lets them attach this purchase to the account they create; a phone number or receipt alone is never enough.", "Macmiilku weli akoon online ma laha. Koodh ayaa u oggolaanaya inuu iibkan ku xidho akoonka uu sameeyo; lambar telefoon ama rasiid keliya weligood kuma filna.")), control, output);
    return box;
}

/* ================================================================== point of sale */

async function renderPos(root, user) {
    const content = createPage(root, L("Point of sale", "Goobta iibka"), L("Sell devices in the store: choose the customer, scan or type each IMEI or serial number, then record the payment and hand-over on the order.", "Ku iibi qalabka dukaanka: dooro macmiilka, akhri ama qor IMEI ama lambarka taxanaha ee mid kasta, kadib ku diiwaangeli lacag-bixinta iyo dhiibista dalabka."));
    const sale = { customer: null, units: [] };
    let limitPercent = 5;
    const customerCard = createCard(L("1. Customer", "1. Macmiil"));
    const picker = customerPicker({ legend: L("Choose the customer", "Dooro macmiilka"), onSelect: (customer) => { sale.customer = customer; } });
    customerCard.append(picker.element, node("p", "muted", [L("New customer? ", "Macmiil cusub? "), link(`${route("customers")}&new=1`, L("Register them first", "Marka hore diiwaangeli"))]));
    const unitCard = createCard(L("2. Devices", "2. Qalab"));
    const lookup = node("form", "commerce-toolbar");
    const term = createField({ label: L("IMEI or serial number", "IMEI ama lambarka taxanaha"), name: "posQuery", type: "search", maxLength: 64, autocomplete: "off", placeholder: L("At least 4 characters", "Ugu yaraan 4 xaraf") });
    lookup.append(term.wrapper, button(L("Find", "Raadi"), "button button-secondary", "submit"));
    const found = node("div");
    const basket = node("div");
    unitCard.append(lookup, found, node("h3", "", L("In this sale", "Iibkan")), basket);
    const submitCard = createCard(L("3. Confirm", "3. Xaqiiji"));
    const note = createField({ label: L("Note (optional)", "Qoraal (ikhtiyaari)"), name: "posNote", maxLength: 200 });
    const totals = node("div");
    const output = node("div");
    const submit = button(L("Create the sale", "Samee iibka"), "button button-primary");
    submitCard.append(totals, note.wrapper, submit, output,
        node("p", "muted", user.role === "staff"
            ? L(`Discounts above ${limitPercent}% of the price wait for a manager's approval before payment.`, `Qiimo-dhimista ka badan ${limitPercent}% qiimaha waxay sugaysaa oggolaanshaha maareeye ka hor lacag-bixinta.`)
            : L("As a manager, your discounts are approved with the sale.", "Maareeye ahaan, qiimo-dhimistaadu waxay la oggolaanaysaa iibka.")));
    let key = newIdempotencyKey();

    const drawBasket = () => {
        if (!sale.units.length) {
            basket.replaceChildren(node("p", "muted", L("No devices added yet.", "Weli qalab lama darin.")));
        } else {
            basket.replaceChildren(table([L("Device", "Qalab"), L("Price", "Qiime"), L("Discount (USD)", "Qiimo-dhimis (USD)"), ""], sale.units.map((unit, index) => {
                const discount = Object.assign(document.createElement("input"), { type: "text", inputMode: "decimal", value: unit.discount, className: "form-control", maxLength: 10 });
                discount.setAttribute("aria-label", L(`Discount for ${unit.name}`, `Qiimo-dhimis ${unit.name}`));
                discount.addEventListener("change", () => { unit.discount = discount.value.trim(); drawTotals(); });
                const remove = button(L("Remove", "Ka saar"), "button button-ghost button-small");
                remove.addEventListener("click", () => { sale.units.splice(index, 1); drawBasket(); });
                return [withThumb(unit.image, unit.name, node("span", "", [node("strong", "", unit.name), node("small", "muted long-identifier", ` ${variantText(unit.variantLabel)} · ${unit.imei ? `IMEI ${unit.imei}` : `S/N ${unit.serialNumber}`}`)])),
                    money(unit.price), node("span", "", [discount, node("small", "muted", L(` up to ${money(unit.staffDiscountLimit)} without approval`, ` ilaa ${money(unit.staffDiscountLimit)} oggolaansho la'aan`))]), remove];
            }), ""));
        }
        drawTotals();
    };
    const drawTotals = () => {
        const cents = (value) => Math.round((Number.parseFloat(value || "0") || 0) * 100);
        const subtotal = sale.units.reduce((sum, u) => sum + cents(u.price), 0);
        const discount = sale.units.reduce((sum, u) => sum + cents(u.discount), 0);
        const needsApproval = user.role === "staff" && sale.units.some((u) => cents(u.discount) > cents(u.staffDiscountLimit));
        totals.replaceChildren(detailGrid([
            [L("Devices", "Qalab"), formatNumber(sale.units.length)],
            [L("Price", "Qiime"), money((subtotal / 100).toFixed(2))],
            [L("Discount", "Qiimo-dhimis"), discount ? `−${money((discount / 100).toFixed(2))}` : "—"],
            [L("Total (the store recalculates)", "Wadarta (dukaanku dib ayuu u xisaabinayaa)"), node("strong", "", money((Math.max(0, subtotal - discount) / 100).toFixed(2)))]
        ]), needsApproval ? node("p", "store-notice", L("A manager must approve this discount before the sale can be paid.", "Maareeye waa inuu oggolaadaa qiimo-dhimistan ka hor inta aan iibka la bixin.")) : "");
    };
    lookup.addEventListener("submit", async (event) => {
        event.preventDefault();
        found.replaceChildren();
        const q = term.control.value.trim();
        if (q.length < 4) {
            term.error.textContent = L("Type at least 4 characters.", "Qor ugu yaraan 4 xaraf.");
            return;
        }
        term.error.textContent = "";
        found.append(loadingState(L("Searching…", "Waa la raadinayaa…")));
        try {
            const response = await apiRequest(`/pos/units?${queryString({ q })}`);
            limitPercent = response.meta?.staffDiscountLimitPercent ?? limitPercent;
            found.replaceChildren(table([L("Device", "Qalab"), L("Status", "Xaalad"), L("Price", "Qiime"), ""], response.data.map((unit) => {
                const added = sale.units.some((u) => u.productItemId === unit.productItemId);
                const add = button(added ? L("Added", "La daray") : L("Add", "Ku dar"), "button button-secondary button-small");
                add.disabled = !unit.sellable || added;
                add.addEventListener("click", () => {
                    sale.units.push({ ...unit, discount: "" });
                    add.disabled = true;
                    add.textContent = L("Added", "La daray");
                    drawBasket();
                });
                return [withThumb(unit.image, unit.name, node("span", "", [node("strong", "", unit.name), node("small", "muted long-identifier", ` ${variantText(unit.variantLabel)}${unit.color ? ` · ${unit.color}` : ""} · ${unit.imei ? `IMEI ${unit.imei}` : `S/N ${unit.serialNumber}`}`)])),
                    unit.sellable ? L("In stock", "Kaydka ku jira") : L(`Not for sale (${unit.stockStatus})`, `Lama iibin karo (${unit.stockStatus})`), money(unit.price), add];
            }), L("No unit matches.", "Qalab u dhigma lama helin.")));
        } catch (error) {
            found.replaceChildren();
            appendError(found, error);
        }
    });
    submit.addEventListener("click", async () => {
        output.replaceChildren();
        if (!picker.validate(L("Choose the customer.", "Dooro macmiilka."))) return;
        if (!sale.units.length) {
            appendError(output, new ApiError(422, "ITEMS_REQUIRED", L("Add at least one device.", "Ku dar ugu yaraan hal qalab.")));
            return;
        }
        setBusy(submit, true, L("Creating…", "Waa la samaynayaa…"));
        try {
            const response = await apiRequest("/pos/sales", { method: "POST", body: {
                customerId: picker.value.id, idempotencyKey: key,
                items: sale.units.map((u) => ({ productItemId: u.productItemId, ...(u.discount && Number.parseFloat(u.discount) > 0 ? { discount: u.discount } : {}) })),
                ...(note.control.value.trim() ? { note: note.control.value.trim() } : {})
            } });
            key = newIdempotencyKey();
            showToast(L(`Sale ${response.data.orderNumber} created. Record the payment and hand-over next.`, `Iibka ${response.data.orderNumber} waa la sameeyey. Xigta diiwaangeli lacag-bixinta iyo dhiibista.`));
            window.location.href = route("orders", response.data.id);
        } catch (error) {
            setBusy(submit, false);
            appendError(output, error);
        }
    });
    drawBasket();
    content.append(node("div", "pos-layout", [node("div", "", [customerCard, unitCard]), submitCard]));
}

/* ================================================================== returns */

async function renderReturns(root, id, user) {
    if (id) return renderReturnDetail(root, id, user);
    const content = createPage(root, L("Returns", "Celinta"), L(`Requests made within the return window. Returned devices are inspected and never go back on sale automatically.`, `Codsiyada lagu sameeyey muddada celinta. Qalabka la celiyey waa la baaraa, weligoodna si toos ah dib loogu iibin maayo.`));
    const card = createCard("");
    const form = node("form", "commerce-toolbar");
    const status = selectField(L("Status", "Xaalad"), "status", [["open", L("Open", "Furan")], ["", L("All", "Dhammaan")], ...Object.entries(RETURN_STATUS).map(([value, text]) => [value, L(...text)])], params().get("status") ?? "open");
    form.append(status.wrapper, button(L("Show", "Muuji"), "button button-secondary", "submit"));
    const results = node("div");
    card.append(form, results);
    content.append(card);
    let page = 1;
    const load = async () => {
        results.replaceChildren(loadingState());
        try {
            const response = await apiRequest(`/returns?${queryString({ status: status.control.value, page, limit: 20 })}`);
            results.replaceChildren(table([L("Return", "Celin"), L("Order", "Dalab"), L("Customer", "Macmiil"), L("Device", "Qalab"), L("Wants", "Wuxuu rabaa"), L("Status", "Xaalad"), L("Requested", "La codsaday")],
                response.data.map((r) => [link(route("returns", r.id), `R-${String(r.id).padStart(5, "0")}`), r.orderNumber, r.customerName, `${r.product} · ${variantText(r.variantLabel)}`,
                    r.preferredResolution === "exchange" ? L("Exchange", "Beddel") : L("Refund", "Lacag-celin"), returnStatus(r.status), formatDateTime(r.createdAt)]),
                L("No return requests.", "Codsi celin ma jiro.")), pagination(response.meta, (next) => { page = next; void load(); }));
        } catch (error) {
            results.replaceChildren();
            appendError(results, error);
        }
    };
    form.addEventListener("submit", (event) => { event.preventDefault(); page = 1; void load(); });
    await load();
}

async function renderReturnDetail(root, id, user) {
    const r = await fetchData(`/returns/${encodeURIComponent(id)}`);
    const refresh = () => void renderReturnDetail(root, id, user);
    const content = createPage(root, L(`Return R-${String(r.id).padStart(5, "0")}`, `Celin R-${String(r.id).padStart(5, "0")}`), `${r.product} · ${variantText(r.variantLabel)}`);
    const info = createCard("");
    info.append(node("div", "commerce-actions", [returnStatus(r.status)]), detailGrid([
        [L("Order", "Dalab"), user.role === "customer" ? link(route("my-orders", r.orderId), r.orderNumber) : link(route("orders", r.orderId), r.orderNumber)],
        [L("Customer", "Macmiil"), r.customerName],
        [L("Device", "Qalab"), node("span", "long-identifier", r.imei ? `IMEI ${r.imei}` : r.serialNumber ? `S/N ${r.serialNumber}` : "—")],
        [L("Price paid", "Qiimaha la bixiyey"), money(r.pricePaid)],
        [L("Handed over", "La dhiibay"), r.handoverDate ? formatDate(r.handoverDate) : "—"],
        [L("Return window ends", "Muddada celintu way dhammaanaysaa"), r.returnUntil ? formatDate(r.returnUntil) : "—"],
        [L("Reason", "Sabab"), r.reason],
        [L("Customer prefers", "Macmiilku wuxuu door bidayaa"), r.preferredResolution === "exchange" ? L("Exchange for the same model", "Isla nooca ku beddel") : L("Refund", "Lacag-celin")],
        [L("Decision", "Go'aan"), r.decidedAt ? `${formatDateTime(r.decidedAt)}${r.decidedBy ? ` · ${r.decidedBy}` : ""}${r.decisionNote ? ` · ${r.decisionNote}` : ""}` : "—"],
        [L("Received", "La helay"), r.receivedAt ? formatDateTime(r.receivedAt) : "—"],
        [L("Inspection", "Baaris"), r.inspectionResult ? `${inspectionText(r.inspectionResult)}${r.inspectionNote ? ` · ${r.inspectionNote}` : ""}` : "—"],
        [L("Warranty", "Dammaanad"), r.warrantyRevoked ? L("Ended when the device came back", "Waxay dhammaatay markii qalabku soo noqday") : L("Unchanged", "Isma beddelin")],
        [L("Refund", "Lacag-celin"), r.refund ? `${money(r.refund.amount)} · ${r.refund.reference} (${L("simulated", "jilid")})` : "—"]
    ]));
    const actions = createCard(L("Next step", "Tallaabada xigta"));
    const output = node("div");
    const run = async (control, path, body, message) => {
        output.replaceChildren();
        setBusy(control, true);
        try {
            await apiRequest(`/returns/${r.id}/${path}`, { method: "POST", body });
            showToast(message);
            refresh();
        } catch (error) {
            setBusy(control, false);
            appendError(output, error);
        }
    };
    const a = r.actions ?? {};
    if (a.decide) {
        const note = createField({ label: L("Note to the customer", "Qoraal macmiilka loogu talagalay"), name: "returnNote", maxLength: 255 });
        const approve = button(L("Approve: ask for the device", "Oggolow: codso qalabka"), "button button-primary");
        const reject = button(L("Reject", "Diid"), "button button-danger");
        const body = (decision) => ({ decision, ...(note.control.value.trim() ? { note: note.control.value.trim() } : {}) });
        approve.addEventListener("click", () => run(approve, "decision", body("approve"), L("Return approved.", "Celinta waa la oggolaaday.")));
        reject.addEventListener("click", () => run(reject, "decision", body("reject"), L("Return rejected.", "Celinta waa la diiday.")));
        actions.append(note.wrapper, node("div", "commerce-actions", [approve, reject]));
    }
    if (a.receive) {
        const control = button(L("Device received at the store", "Qalabka dukaanka ayaa lagu helay"), "button button-primary");
        control.addEventListener("click", async () => {
            const confirmed = await confirmDialog({ title: L("Receive the device?", "Ma heshay qalabka?"), message: L("Its warranty ends now and the device waits for inspection. It does not go back on sale.", "Dammaanaddiisu hadda way dhammaanaysaa, qalabkuna baaris ayuu sugayaa. Dib looma iibinayo."), confirmLabel: L("Received", "La helay"), cancelLabel: L("Back", "Dib") });
            if (confirmed) void run(control, "receive", {}, L("Device received.", "Qalabka waa la helay."));
        });
        actions.append(control);
    }
    if (a.inspect) {
        const result = selectField(L("Inspection result", "Natiijada baarista"), "inspectionResult", [["resellable", inspectionText("resellable")], ["damaged", inspectionText("damaged")], ["faulty", inspectionText("faulty")]]);
        const note = createField({ label: L("Inspection notes", "Qoraalka baarista"), name: "inspectionNote", maxLength: 255 });
        const control = button(L("Record inspection", "Diiwaangeli baarista"), "button button-primary");
        control.addEventListener("click", () => run(control, "inspect", { result: result.control.value, ...(note.control.value.trim() ? { note: note.control.value.trim() } : {}) }, L("Inspection recorded.", "Baarista waa la diiwaangeliyey.")));
        actions.append(formGrid(result, note), node("p", "muted", L("Even a resellable device stays out of stock until someone moves it back on the Inventory screen.", "Xitaa qalab dib loo iibin karo kaydka kuma soo noqonayo ilaa qof ka celiyo shaashadda Kaydka bakhaarka.")), control);
    }
    if (a.refund) {
        const control = button(L(`Refund ${money(r.pricePaid)} (simulated)`, `Celi ${money(r.pricePaid)} (jilid)`), "button button-primary");
        const key = newIdempotencyKey();
        control.addEventListener("click", () => run(control, "refund", { idempotencyKey: key }, L("Refund recorded (simulated).", "Lacag-celinta waa la diiwaangeliyey (jilid).")));
        actions.append(control);
    }
    if (a.exchange) actions.append(exchangeForm(r, run));
    if (!actions.querySelector("button")) actions.append(node("p", "muted", user.role === "customer" ? L("The store will contact you about the next step.", "Dukaanku wuu kula soo xiriiri doonaa tallaabada xigta.") : L("No action is open for your role.", "Doorkaaga ficil u furan ma jiro.")));
    actions.append(output);
    content.append(node("div", "commerce-grid", [info, actions]));
}

function inspectionText(result) {
    return ({ resellable: L("Like new: can be resold after review", "Sida cusub: dib ayaa loo iibin karaa kadib dib-u-eegis"), damaged: L("Damaged", "Waxyeello qaba"), faulty: L("Faulty", "Cillad leh") })[result] ?? result;
}

function exchangeForm(r, run) {
    const box = node("div", "store-pay-form");
    const term = createField({ label: L("IMEI or serial of the replacement unit", "IMEI ama taxanaha qalabka beddelka"), name: "exchangeQuery", type: "search", maxLength: 64, help: L(`Same configuration: ${variantText(r.variantLabel)}`, `Isla qaabka: ${variantText(r.variantLabel)}`) });
    const find = button(L("Find", "Raadi"), "button button-secondary");
    const list = node("div");
    find.addEventListener("click", async () => {
        list.replaceChildren(loadingState());
        try {
            const response = await apiRequest(`/pos/units?${queryString({ q: term.control.value.trim() })}`);
            list.replaceChildren(table([L("Unit", "Qalab"), ""], response.data.filter((u) => u.sellable).map((unit) => {
                const choose = button(L("Exchange for this unit", "Ku beddel qalabkan"), "button button-primary button-small");
                choose.addEventListener("click", () => run(choose, "exchange", { productItemId: unit.productItemId }, L("Exchanged; the new device's warranty starts today.", "Waa la beddelay; dammaanadda qalabka cusub maanta ayay bilaabanaysaa.")));
                return [node("span", "long-identifier", `${unit.name} · ${variantText(unit.variantLabel)} · ${unit.imei ? `IMEI ${unit.imei}` : `S/N ${unit.serialNumber}`}`), choose];
            }), L("No sellable unit matches.", "Qalab la iibin karo oo u dhigma lama helin.")));
        } catch (error) {
            list.replaceChildren();
            appendError(list, error);
        }
    });
    box.append(node("h3", "", L("Exchange", "Beddel")), term.wrapper, find, list);
    return box;
}

/* ================================================================== sales reports */

async function renderSalesReports(root) {
    const content = createPage(root, L("Sales reports", "Warbixinnada iibka"), L("Online and in-store sales. Revenue counts a device only after it is paid and handed over; refunds are subtracted once.", "Iibka online iyo dukaanka. Dakhligu wuxuu tiriyaa qalab oo keliya kadib marka la bixiyo oo la dhiibo; lacag-celinta hal mar ayaa laga jaraa."));
    const form = node("form", "commerce-toolbar");
    const query = params();
    const from = createField({ label: L("From", "Laga bilaabo"), name: "from", type: "date", value: query.get("from") ?? "" });
    const to = createField({ label: L("To", "Ilaa"), name: "to", type: "date", value: query.get("to") ?? "" });
    const csv = button(L("Download CSV", "Soo deji CSV"), "button button-secondary");
    const print = button(L("Print", "Daabac"), "button button-secondary");
    form.append(from.wrapper, to.wrapper, button(L("Show", "Muuji"), "button button-primary", "submit"), csv, print);
    const report = node("div");
    report.id = "salesReport";
    const filters = createCard("");
    filters.append(form);
    content.append(filters, report);
    const load = async () => {
        report.replaceChildren(loadingState());
        try {
            const data = await fetchData(`/reports/sales?${queryString({ from: from.control.value, to: to.control.value })}`);
            from.control.value = data.from;
            to.control.value = data.to;
            drawSalesReport(report, data);
        } catch (error) {
            report.replaceChildren();
            appendError(report, error);
        }
    };
    form.addEventListener("submit", (event) => { event.preventDefault(); void load(); });
    csv.addEventListener("click", async () => {
        setBusy(csv, true);
        try {
            const { blob, filename } = await apiDownload(`/reports/sales/export?${queryString({ from: from.control.value, to: to.control.value })}`);
            saveBlob(blob, filename);
            showToast(L("Report downloaded.", "Warbixinta waa la soo dejiyey."));
        } catch (error) {
            showToast(errorMessage(error, t), "error");
        } finally {
            setBusy(csv, false);
        }
    });
    print.addEventListener("click", () => printElement(report));
    await load();
}

function drawSalesReport(container, data) {
    const s = data.summary;
    const kpi = (label, value, hint = "") => node("div", "commerce-kpi", [node("span", "", label), node("strong", "", value), hint ? node("small", "muted", hint) : null]);
    const channelName = (c) => (c === "online" ? L("Online", "Online") : L("In store", "Dukaanka"));
    const header = node("div", "commerce-actions", [node("p", "", L(`${formatDate(data.from)} to ${formatDate(data.to)} · USD`, `${formatDate(data.from)} ilaa ${formatDate(data.to)} · USD`)), data.demonstrationData ? demoLabel() : ""]);
    const kpis = node("div", "commerce-kpis", [
        kpi(L("Net revenue", "Dakhliga saafiga ah"), money(s.netRevenue), L("devices + delivery − refunds", "qalab + gaarsiin − lacag-celin")),
        kpi(L("Device revenue", "Dakhliga qalabka"), money(s.grossRevenue)),
        kpi(L("Units sold", "Qalabka la iibiyey"), formatNumber(s.unitsSold)),
        kpi(L("Delivery fees", "Khidmadaha gaarsiinta"), money(s.deliveryFees)),
        kpi(L("Catalog discounts", "Qiimo-dhimista kaydka"), money(s.catalogDiscounts)),
        kpi(L("Staff discounts", "Qiimo-dhimista shaqaalaha"), money(s.staffDiscounts)),
        kpi(L("Refunds", "Lacag-celin"), money(s.refunds), L(`${formatNumber(s.refundCount)} refund(s)`, `${formatNumber(s.refundCount)} lacag-celin`)),
        kpi(L("Orders placed online / in store", "Dalabyada online / dukaanka"), `${formatNumber(s.ordersPlacedOnline)} / ${formatNumber(s.ordersPlacedInStore)}`),
        kpi(L("Cancelled orders", "Dalabyada la joojiyey"), formatNumber(s.ordersCancelled)),
        kpi(L("Unpaid open orders (not counted)", "Dalabyo furan oo aan la bixin (lama tirin)"), formatNumber(s.openUnpaidOrdersExcluded)),
        kpi(L("Warranties registered", "Dammaanadaha la diiwaangeliyey"), formatNumber(s.warrantiesRegistered)),
        kpi(L("Expiring within 30 days", "Dhacaya 30 maalmood gudahood"), formatNumber(s.warrantiesExpiringWithin30Days)),
        kpi(L("Claims opened", "Codsiyada la furay"), formatNumber(s.claimsOpened)),
        kpi(L("Repairs completed", "Dayactirka la dhammeeyey"), formatNumber(s.repairsCompleted)),
        kpi(L("Replacements completed", "Beddelka la dhammeeyey"), formatNumber(s.replacementsCompleted)),
        kpi(L("Customers (with online account)", "Macaamiil (akoon online leh)"), `${formatNumber(s.customers)} (${formatNumber(s.customersWithOnlineAccount)})`, L(`${formatNumber(s.newSelfRegistrations)} new sign-ups`, `${formatNumber(s.newSelfRegistrations)} isdiiwaangelin cusub`))
    ]);
    const charts = node("div", "commerce-grid");
    const chartCard = (title, entries) => {
        const card = createCard(title);
        card.append(distributionChart(entries, { emptyText: L("No sales in this period.", "Iib kama dhicin muddadan.") }));
        return card;
    };
    charts.append(
        chartCard(L("Units by channel", "Qalabka kanaal kasta"), data.byChannel.map((r) => ({ label: `${channelName(r.channel)} · ${money(r.revenue)}`, value: r.units }))),
        chartCard(L("Units by brand", "Qalabka summad kasta"), data.byBrand.map((r) => ({ label: `${r.brand} · ${money(r.revenue)}`, value: r.units }))),
        chartCard(L("Units by category", "Qalabka qayb kasta"), data.byCategory.map((r) => ({ label: `${({ Laptops: L("Laptops", "Laabtoobyo"), Smartphones: L("Smartphones", "Taleefannada") })[r.category] ?? r.category} · ${money(r.revenue)}`, value: r.units }))),
        chartCard(L("Best sellers (units)", "Kuwa ugu iibka badan (qalab)"), data.bestSellers.map((r) => ({ label: `${r.product} · ${money(r.revenue)}`, value: r.units })))
    );
    const daily = createCard(L("Day by day", "Maalin maalin"));
    const maxRevenue = Math.max(1, ...data.daily.map((d) => Number(d.revenue)));
    const list = node("ul", "commerce-bar-list");
    list.setAttribute("aria-hidden", "true");
    for (const day of data.daily.filter((d) => d.units > 0 || Number(d.refunds) > 0)) {
        const bar = node("span");
        bar.style.width = `${Math.max(2, (Number(day.revenue) / maxRevenue) * 100)}%`;
        list.append(node("li", "", [node("span", "", formatDate(day.date)), node("div", "commerce-bar", [bar]), node("span", "", money(day.revenue))]));
    }
    daily.append(list.childElementCount ? list : node("p", "muted", L("No sales in this period.", "Iib kama dhicin muddadan.")),
        node("details", "store-details", [node("summary", "", L("Show the table", "Muuji shaxda")), table([L("Date", "Taariikh"), L("Units", "Qalab"), L("Revenue", "Dakhli"), L("Refunds", "Lacag-celin")],
            data.daily.map((d) => [formatDate(d.date), formatNumber(d.units), money(d.revenue), money(d.refunds)]), "")]));
    const stock = createCard(L("Stock", "Kaydka"));
    stock.append(table([L("Status", "Xaalad"), L("Units", "Qalab")], Object.entries(data.stock.byStatus ?? {}).map(([key, value]) => [inventoryStatusBadge(key), formatNumber(value)]), ""),
        node("h3", "", L("Low stock", "Kayd yar")),
        table([L("Product", "Alaab"), L("Configuration", "Qaab"), L("Available", "La heli karo"), L("Alert at", "Digniin marka")], data.stock.lowStock.map((r) => [r.product, variantText(r.variant), formatNumber(r.available), formatNumber(r.threshold)]), L("Nothing is low.", "Waxba ma yara.")));
    container.replaceChildren(header, kpis, charts, daily, stock);
}

/* ================================================================== shop settings and zones */

const SETTING_LABELS = {
    store_name: ["Shop name", "Magaca dukaanka"], store_city_en: ["City (English)", "Magaalada (Ingiriis)"], store_city_so: ["City (Somali)", "Magaalada (Soomaali)"],
    store_phone: ["Phone", "Telefoon"], store_whatsapp: ["WhatsApp number", "Lambarka WhatsApp"], store_email: ["Email", "Iimayl"],
    store_address_en: ["Address (English)", "Cinwaanka (Ingiriis)"], store_address_so: ["Address (Somali)", "Cinwaanka (Soomaali)"],
    opening_hours_en: ["Opening hours (English)", "Saacadaha furitaanka (Ingiriis)"], opening_hours_so: ["Opening hours (Somali)", "Saacadaha furitaanka (Soomaali)"],
    warranty_terms_en: ["Warranty terms (English)", "Shuruudaha dammaanadda (Ingiriis)"], warranty_terms_so: ["Warranty terms (Somali)", "Shuruudaha dammaanadda (Soomaali)"],
    delivery_note_en: ["Delivery note (English)", "Qoraalka gaarsiinta (Ingiriis)"], delivery_note_so: ["Delivery note (Somali)", "Qoraalka gaarsiinta (Soomaali)"]
};

async function renderStoreSettings(root, user) {
    const admin = user.role === "administrator";
    const content = createPage(root, L("Shop settings", "Dejinta dukaanka"), L("Contact details shown in the shop and the delivery zones with their fees. Empty fields are not shown to visitors.", "Xogta xiriirka ee dukaanka lagu muujiyo iyo aagagga gaarsiinta iyo khidmadahooda. Meelaha bannaan booqdayaasha looma muujiyo."));
    if (admin) {
        const response = await apiRequest("/admin/store-settings");
        const card = createCard(L("Shop details", "Faahfaahinta dukaanka"), response.meta?.demoPayments ? L("Simulated payments are switched on (demonstration site).", "Lacag-bixinta jilidda ah waa shidan tahay (goob tijaabo ah).") : L("Simulated payments are off.", "Lacag-bixinta jilidda ah waa dansan tahay."));
        const form = node("form");
        form.id = "storeSettingsForm";
        const fields = response.data.map((setting) => {
            const long = setting.maxLength > 255;
            const field = createField({ label: L(...(SETTING_LABELS[setting.key] ?? [setting.key, setting.key])), name: setting.key, value: setting.value ?? "", maxLength: setting.maxLength, type: long ? "textarea" : setting.key.includes("email") ? "email" : setting.key.includes("phone") || setting.key.includes("whatsapp") ? "tel" : "text", rows: long ? 3 : undefined, help: !setting.value ? L("Not set: hidden in the shop", "Lama dejin: dukaanka laguma muujiyo") : setting.isDefault ? L("Built-in default text, shown in the shop", "Qoraalka caadiga ah, dukaanka waa lagu muujiyaa") : "" });
            return [setting, field];
        });
        const output = node("div");
        const save = button(L("Save shop details", "Kaydi faahfaahinta dukaanka"), "button button-primary", "submit");
        form.append(formGrid(...fields.map(([, field]) => field)), node("p", "muted", L("Use real business details only when the shop is ready to publish them; leave them empty in the demonstration.", "Isticmaal xogta ganacsiga dhabta ah oo keliya marka dukaanku diyaar u yahay inuu daabaco; ka tag bannaan tijaabada.")), save, output);
        form.addEventListener("submit", async (event) => {
            event.preventDefault();
            output.replaceChildren();
            const changes = {};
            for (const [setting, field] of fields) {
                const value = field.control.value.trim();
                if (value !== (setting.value ?? "")) changes[setting.key] = value === "" ? null : value;
            }
            if (!Object.keys(changes).length) {
                appendSuccess(output, L("Nothing changed.", "Waxba isma beddelin."));
                return;
            }
            setBusy(save, true);
            try {
                await apiRequest("/admin/store-settings", { method: "PUT", body: { settings: changes } });
                showToast(L("Shop details saved.", "Faahfaahinta dukaanka waa la kaydiyey."));
                void renderStoreSettings(root, user);
            } catch (error) {
                setBusy(save, false);
                appendError(output, error);
            }
        });
        card.append(form);
        content.append(card);
    }
    content.append(await zonesCard(admin, () => void renderStoreSettings(root, user)));
}

async function zonesCard(admin, refresh) {
    const zones = await fetchData("/admin/delivery-zones");
    const card = createCard(L("Delivery zones", "Aagagga gaarsiinta"), L("Store pickup — Free, always. Delivery is offered only to active zones; a fee marked as a demo value is labelled in the shop.", "Dukaanka kasoo qaado — Free, had iyo jeer. Gaarsiinta waxaa la bixiyaa oo keliya aagagga firfircoon; khidmad tijaabo ah waa lagu calaamadeeyaa dukaanka."));
    const editor = (zone = null) => {
        const form = node("form", "store-pay-form");
        const nameEn = createField({ label: L("Name (English)", "Magaca (Ingiriis)"), name: "nameEn", value: zone?.nameEn ?? "", maxLength: 120, required: true });
        const nameSo = createField({ label: L("Name (Somali)", "Magaca (Soomaali)"), name: "nameSo", value: zone?.nameSo ?? "", maxLength: 120, required: true });
        const fee = createField({ label: L("Fee (USD)", "Khidmad (USD)"), name: "fee", value: zone?.fee ?? "", inputMode: "decimal", maxLength: 8, required: true });
        const sort = createField({ label: L("Order in the list", "Kala horreynta liiska"), name: "sortOrder", type: "number", min: 0, max: 1000, value: zone?.sortOrder ?? 0 });
        const active = Object.assign(document.createElement("input"), { type: "checkbox", name: "isActive", checked: zone?.isActive ?? true });
        const demo = Object.assign(document.createElement("input"), { type: "checkbox", name: "isDemo", checked: zone?.isDemo ?? true });
        const output = node("div");
        const save = button(zone ? L("Save zone", "Kaydi aagga") : L("Add zone", "Ku dar aag"), "button button-primary", "submit");
        form.append(formGrid(nameEn, nameSo, fee, sort), node("label", "store-check", [active, node("span", "", L("Active (offered at checkout)", "Firfircoon (waxaa la soo bandhigaa dhammaystirka)"))]),
            node("label", "store-check", [demo, node("span", "", L("Demonstration fee (labelled in the shop)", "Khidmad tijaabo (dukaanka lagu calaamadeeyo)"))]), save, output);
        form.addEventListener("submit", async (event) => {
            event.preventDefault();
            output.replaceChildren();
            setBusy(save, true);
            const body = { nameEn: nameEn.control.value.trim(), nameSo: nameSo.control.value.trim(), fee: fee.control.value.trim(), sortOrder: Number(sort.control.value) || 0, isActive: active.checked, isDemo: demo.checked };
            try {
                await apiRequest(zone ? `/admin/delivery-zones/${zone.id}` : "/admin/delivery-zones", { method: zone ? "PATCH" : "POST", body });
                showToast(zone ? L("Zone saved.", "Aagga waa la kaydiyey.") : L("Zone added.", "Aagga waa lagu daray."));
                refresh();
            } catch (error) {
                setBusy(save, false);
                appendError(output, error);
            }
        });
        return form;
    };
    card.append(table([L("Zone", "Aag"), L("Fee", "Khidmad"), L("Status", "Xaalad"), L("Orders", "Dalabyo"), ...(admin ? [""] : [])], zones.map((zone) => {
        const row = [`${zone.nameEn} / ${zone.nameSo}`, `${money(zone.fee)}${zone.isDemo ? L(" (demo)", " (tijaabo)") : ""}`, zone.isActive ? L("Active", "Firfircoon") : L("Hidden", "Qarsoon"), formatNumber(zone.orders)];
        if (admin) {
            const edit = button(L("Edit", "Wax ka beddel"), "button button-ghost button-small");
            edit.addEventListener("click", () => {
                const holder = node("div", "", [node("h3", "", L(`Edit ${zone.nameEn}`, `Wax ka beddel ${zone.nameEn}`)), editor(zone)]);
                card.querySelector(".zone-editor")?.replaceChildren(holder);
                holder.querySelector("input")?.focus();
            });
            row.push(edit);
        }
        return row;
    }), L("No delivery zones yet: only store pickup is offered.", "Weli aag gaarsiin ah ma jiro: Dukaanka kasoo qaado oo keliya ayaa la bixiyaa.")));
    if (admin) card.append(node("div", "zone-editor", [node("h3", "", L("Add a zone", "Ku dar aag")), editor()]));
    return card;
}

/* ================================================================== purchase-link reviews */

async function renderLinkReviews(root, user) {
    const content = createPage(root, L("Purchase links", "Isku-xidhka iibka"), L("Requests to attach in-store purchases to an online account that need a person to check them (for example, the contact details do not match).", "Codsiyada lagu xidhayo iibka dukaanka akoon online oo u baahan qof hubiya (tusaale, xogta xiriirku isma waafaqsana)."));
    const card = createCard("");
    const status = selectField(L("Status", "Xaalad"), "status", [["pending", L("Waiting", "Sugaya")], ["approved", L("Approved", "La oggolaaday")], ["rejected", L("Rejected", "La diiday")]], params().get("status") ?? "pending");
    const list = node("div");
    status.control.addEventListener("change", () => void load());
    card.append(node("div", "commerce-toolbar", [status.wrapper]), list);
    content.append(card);
    const load = async () => {
        list.replaceChildren(loadingState());
        try {
            const reviews = await fetchData(`/account-link-reviews?${queryString({ status: status.control.value })}`);
            if (!reviews.length) {
                list.replaceChildren(node("p", "muted", L("No requests here.", "Codsi halkan ma jiro.")));
                return;
            }
            list.replaceChildren(...reviews.map((review) => {
                const box = node("article", "device-card");
                box.append(node("h3", "", L(`Request ${review.id}`, `Codsi ${review.id}`)), node("p", "muted", `${formatDateTime(review.createdAt)} · ${review.orderNumber ?? ""} · ${review.reason}`),
                    detailGrid([
                        [L("Online account", "Akoon online"), `${review.account.name} · ${review.account.email}`],
                        [L("Store customer", "Macmiilka dukaanka"), `${review.storeCustomer.name} · ${[review.storeCustomer.phone, review.storeCustomer.email].filter(Boolean).join(" · ")}`],
                        [L("Store record already linked to another account", "Diiwaanka dukaanka horey ugu xiran akoon kale"), review.storeCustomer.linkedToAnotherAccount ? L("Yes: do not approve", "Haa: ha oggolaan") : L("No", "Maya")],
                        ...(review.decidedBy ? [[L("Decided by", "Go'aamiyey"), `${review.decidedBy}${review.decisionNote ? ` · ${review.decisionNote}` : ""}`]] : [])
                    ]));
                if (user.role === "manager" && review.status === "pending") {
                    const note = createField({ label: L("Note (what you checked)", "Qoraal (waxa aad hubisay)"), name: `reviewNote${review.id}`, maxLength: 255 });
                    const output = node("div");
                    const decide = (decision, control) => async () => {
                        setBusy(control, true);
                        try {
                            await apiRequest(`/account-link-reviews/${review.id}/decision`, { method: "POST", body: { decision, ...(note.control.value.trim() ? { note: note.control.value.trim() } : {}) } });
                            showToast(decision === "approve" ? L("Linked.", "Waa la isku xidhay.") : L("Rejected.", "Waa la diiday."));
                            void load();
                        } catch (error) {
                            setBusy(control, false);
                            appendError(output, error);
                        }
                    };
                    const approve = button(L("Approve the link", "Oggolow isku-xidhka"), "button button-primary");
                    const reject = button(L("Reject", "Diid"), "button button-danger");
                    approve.addEventListener("click", decide("approve", approve));
                    reject.addEventListener("click", decide("reject", reject));
                    approve.disabled = review.storeCustomer.linkedToAnotherAccount;
                    box.append(note.wrapper, node("div", "commerce-actions", [approve, reject]), output);
                }
                return box;
            }));
        } catch (error) {
            list.replaceChildren();
            appendError(list, error);
        }
    };
    await load();
}

/* ================================================================== customer screens */

async function renderMyOrders(root, id) {
    if (id) {
        const order = await fetchData(`/orders/${encodeURIComponent(id)}`);
        root.replaceChildren(node("p", "", link(route("my-orders"), L("← All my orders", "← Dhammaan dalabyadayda"))), orderView(order, () => void renderMyOrders(root, id)));
        return;
    }
    const content = createPage(root, L("My orders", "Dalabyadayda"), L("Online orders and purchases made in the store.", "Dalabyada online iyo iibka dukaanka."));
    const card = createCard("");
    const results = node("div");
    card.append(node("div", "commerce-actions", [link("?page=shop", L("Go to the shop", "Tag dukaanka"), "button button-primary")]), results);
    const returns = createCard(L("My returns", "Celintayda"));
    const returnList = node("div");
    returns.append(returnList);
    content.append(card, returns);
    let page = 1;
    const load = async () => {
        results.replaceChildren(loadingState());
        try {
            const response = await apiRequest(`/orders?${queryString({ page, limit: 10 })}`);
            results.replaceChildren(table([L("Order", "Dalab"), L("Items", "Alaab"), L("Total", "Wadar"), L("Status", "Xaalad"), L("Placed", "La sameeyey")],
                response.data.map((order) => [link(route("my-orders", order.id), order.orderNumber), withThumb(order.image, order.firstItem, node("span", "", `${order.firstItem ?? "—"}${order.units > 1 ? L(` + ${order.units - 1} more`, ` + ${order.units - 1} kale`) : ""}`)), money(order.total), orderStatus(order.status), formatDate(order.createdAt)]),
                L("You have no orders yet.", "Weli dalab ma lihid.")), pagination(response.meta, (next) => { page = next; void load(); }));
        } catch (error) {
            results.replaceChildren();
            appendError(results, error);
        }
    };
    await load();
    try {
        const response = await apiRequest("/returns?limit=20");
        returnList.replaceChildren(table([L("Return", "Celin"), L("Device", "Qalab"), L("Status", "Xaalad"), L("Requested", "La codsaday")],
            response.data.map((r) => [link(route("returns", r.id), `R-${String(r.id).padStart(5, "0")}`), r.product, returnStatus(r.status), formatDate(r.createdAt)]),
            L("No returns. Within 7 days of hand-over you can request one from the order page.", "Celin ma jirto. 7 maalmood gudahood laga bilaabo dhiibista waxaad ka codsan kartaa bogga dalabka.")));
    } catch (error) {
        appendError(returnList, error);
    }
}

const DEVICE_STATUS = {
    active: ["Covered", "Daboolan", "shield-check"], expiring: ["Ending soon", "Dhowaan dhammaanaysa", "clock"], expired: ["Expired", "Dhacday", "alert"],
    upcoming: ["Starts later", "Waxay bilaabanaysaa mar dambe", "calendar"], revoked: ["Ended (device returned)", "Dhammaatay (qalabka la celiyey)", "x-circle"],
    transferred: ["Moved to a replacement", "Loo wareejiyey beddel", "arrows"]
};

async function renderMyDevices(root) {
    const response = await apiRequest("/me/devices");
    const content = createPage(root, L("My devices", "Qalabkayga"), L("Every device you bought from us, with its warranty and the days left.", "Qalab kasta oo aad naga iibsatay, dammaanaddiisa iyo maalmaha haray."));
    if (!response.data.length) {
        content.append(createCard(L("No devices yet", "Weli qalab ma jiro"), L("Devices appear here after they are handed over to you. Bought in the store before you had an account? Use \"Link a store purchase\".", "Qalabku halkan ayuu ka soo muuqdaa kadib marka laguu dhiibo. Dukaanka ma ka iibsatay ka hor intaadan akoon lahayn? Isticmaal \"Isku xidh iib dukaan\".")));
        content.lastElementChild.append(link(route("link-purchase"), L("Link a store purchase", "Isku xidh iib dukaan"), "button button-secondary"));
        return;
    }
    const grid = node("div", "device-grid");
    for (const device of response.data) {
        const [en, so, iconName] = DEVICE_STATUS[device.status] ?? [device.status, device.status, "info"];
        const card = node("article", "device-card");
        const statusLine = node("p", `device-status device-status-${device.status}`, [buildIcon(iconName), L(en, so)]);
        const percent = Math.max(0, Math.min(100, device.percentRemaining));
        const fill = node("div", `warranty-progress-fill${device.status === "expiring" ? " is-expiring" : ["expired", "revoked", "transferred"].includes(device.status) ? " is-ended" : ""}`);
        fill.style.width = `${percent}%`;
        const track = node("div", "warranty-progress-track", [fill]);
        track.setAttribute("role", "progressbar");
        track.setAttribute("aria-valuemin", "0");
        track.setAttribute("aria-valuemax", String(device.totalDays));
        track.setAttribute("aria-valuenow", String(device.remainingDays));
        track.setAttribute("aria-valuetext", L(`${device.remainingDays} of ${device.totalDays} days left`, `${device.remainingDays} ka mid ah ${device.totalDays} maalmood ayaa haray`));
        track.setAttribute("aria-label", L(`Warranty time left for ${device.name}`, `Waqtiga dammaanadda ee haray ${device.name}`));
        const remaining = device.status === "upcoming"
            ? L(`Starts ${formatDate(device.coverageStart)}`, `Waxay bilaabanaysaa ${formatDate(device.coverageStart)}`)
            : ["active", "expiring"].includes(device.status) ? L(`${formatNumber(device.remainingDays)} days left of ${formatNumber(device.totalDays)}`, `Maalmaha haray: ${formatNumber(device.remainingDays)} ka mid ah ${formatNumber(device.totalDays)}`) : L("No days left", "Maalin ma harin");
        const actions = node("div", "commerce-actions", [link(route("my-warranties", device.warrantyId), L("Warranty and QR code", "Dammaanadda iyo koodhka QR"), "button button-secondary button-small")]);
        if (device.canClaim) actions.append(link(`${route("submit-claim")}&new=1&warranty=${device.warrantyId}`, L("Report a problem", "Soo sheeg dhibaato"), "button button-ghost button-small"));
        else if (device.openClaims) actions.append(link(`${route("claim-tracking")}&warranty=${device.warrantyId}`, L("Follow my claim", "La soco codsigayga"), "button button-ghost button-small"));
        card.append(node("div", "device-card-head", [productImage({ image: device.image, model: device.name }, "md"), node("h3", "", device.name)]), node("p", "muted", [device.color ?? "", device.receiptReference ? ` · ${L("Receipt", "Rasiid")} ${device.receiptReference}` : ""]), statusLine,
            node("div", "warranty-progress", [track, node("small", "", remaining)]),
            detailGrid([
                [L("Bought", "La iibsaday"), device.purchaseDate ? formatDate(device.purchaseDate) : "—"],
                [L("Handed over", "La dhiibay"), device.handoverDate ? formatDate(device.handoverDate) : "—"],
                [L("Covered from", "Daboolan laga bilaabo"), formatDate(device.coverageStart)],
                [L("Covered until", "Daboolan ilaa"), formatDate(device.expiresOn)],
                ...(device.pricePaid ? [[L("Price paid", "Qiimaha la bixiyey"), money(device.pricePaid)]] : [])
            ]),
            device.replacesWarrantyId ? node("p", "muted", L("This device replaced an earlier one; its warranty continues here.", "Qalabkan wuxuu beddelay mid hore; dammaanaddiisu halkan ayay ka sii socotaa.")) : "",
            device.replacedByWarrantyId ? node("p", "muted", [L("Replaced by another device: ", "Waxaa beddelay qalab kale: "), link(route("my-warranties", device.replacedByWarrantyId), L("see its warranty", "eeg dammaanaddiisa"))]) : "",
            actions);
        grid.append(card);
    }
    content.append(grid, node("p", "muted", L(`Dates use the Africa/Mogadishu calendar. "Ending soon" means ${response.meta?.expiringWithinDays ?? 30} days or fewer.`, `Taariikhaha waxay raacaan jadwalka Africa/Mogadishu. "Dhowaan dhammaanaysa" waxay ka dhigan tahay ${response.meta?.expiringWithinDays ?? 30} maalmood ama ka yar.`)));
}

async function renderMyAddresses(root) {
    const [addresses, settings] = await Promise.all([fetchData("/me/addresses"), fetchData("/store/settings").catch(() => ({ deliveryZones: [] }))]);
    const zones = settings.deliveryZones ?? [];
    const refresh = () => void renderMyAddresses(root);
    const content = createPage(root, L("My addresses", "Cinwaannadayda"), L("Saved delivery addresses for checkout.", "Cinwaannada gaarsiinta ee la kaydiyey ee dhammaystirka."));
    const list = createCard(L("Saved addresses", "Cinwaannada la kaydiyey"));
    const editorHolder = createCard(L("Add an address", "Ku dar cinwaan"));
    const zoneLabel = (id) => zones.find((z) => z.id === id)?.[document.documentElement.lang === "so" ? "nameSo" : "nameEn"] ?? "—";
    const editor = (address = null) => {
        const form = node("form");
        form.id = "addressForm";
        const label = createField({ label: L("Label (e.g. Home)", "Calaamad (tusaale Guriga)"), name: "label", value: address?.label ?? "", maxLength: 60 });
        const recipient = createField({ label: L("Recipient name", "Magaca qaataha"), name: "recipientName", value: address?.recipientName ?? "", maxLength: 160, required: true, autocomplete: "name" });
        const phone = createField({ label: L("Phone", "Telefoon"), name: "phone", type: "tel", value: address?.phone ?? "", maxLength: 32, required: true, autocomplete: "tel" });
        const line = createField({ label: L("Address", "Cinwaan"), name: "addressLine", value: address?.addressLine ?? "", maxLength: 255, required: true, autocomplete: "street-address" });
        const directions = createField({ label: L("Directions (optional)", "Tilmaamo (ikhtiyaari)"), name: "directions", value: address?.directions ?? "", maxLength: 255 });
        const zone = createField({ label: L("Delivery zone", "Aagga gaarsiinta"), name: "deliveryZoneId", blankLabel: L("Not chosen", "Lama dooran"), options: zones.map((z) => ({ value: String(z.id), label: document.documentElement.lang === "so" ? z.nameSo : z.nameEn })), value: address?.deliveryZoneId ? String(address.deliveryZoneId) : "" });
        const isDefault = Object.assign(document.createElement("input"), { type: "checkbox", name: "isDefault", checked: address?.isDefault ?? addresses.length === 0 });
        const output = node("div");
        const save = button(address ? L("Save address", "Kaydi cinwaanka") : L("Add address", "Ku dar cinwaanka"), "button button-primary", "submit");
        form.append(formGrid(label, recipient, phone, line, directions, zone), node("label", "store-check", [isDefault, node("span", "", L("Use by default at checkout", "Si caadi ah u isticmaal dhammaystirka"))]), save, output);
        form.addEventListener("submit", async (event) => {
            event.preventDefault();
            output.replaceChildren();
            setBusy(save, true);
            const body = { recipientName: recipient.control.value.trim(), phone: phone.control.value.trim(), addressLine: line.control.value.trim(), isDefault: isDefault.checked,
                label: label.control.value.trim() || null, directions: directions.control.value.trim() || null, deliveryZoneId: zone.control.value ? Number(zone.control.value) : null };
            try {
                await apiRequest(address ? `/me/addresses/${address.id}` : "/me/addresses", { method: address ? "PATCH" : "POST", body });
                showToast(L("Address saved.", "Cinwaanka waa la kaydiyey."));
                refresh();
            } catch (error) {
                setBusy(save, false);
                appendError(output, error);
            }
        });
        return form;
    };
    list.append(table([L("Address", "Cinwaan"), L("Recipient", "Qaataha"), L("Zone", "Aag"), ""], addresses.map((address) => {
        const edit = button(L("Edit", "Wax ka beddel"), "button button-ghost button-small");
        edit.addEventListener("click", () => {
            editorHolder.replaceChildren(node("h2", "module-card-title", L("Edit address", "Wax ka beddel cinwaanka")), editor(address));
            editorHolder.querySelector("input")?.focus();
        });
        const remove = button(L("Delete", "Tirtir"), "button button-ghost button-small");
        remove.addEventListener("click", async () => {
            const confirmed = await confirmDialog({ title: L("Delete this address?", "Ma tirtiraysaa cinwaankan?"), message: address.addressLine, confirmLabel: L("Delete", "Tirtir"), cancelLabel: L("Keep", "Hay"), danger: true });
            if (!confirmed) return;
            try {
                await apiRequest(`/me/addresses/${address.id}`, { method: "DELETE" });
                refresh();
            } catch (error) {
                showToast(errorMessage(error, t), "error");
            }
        });
        return [node("span", "", [address.label ? node("strong", "", `${address.label}: `) : "", address.addressLine, address.isDefault ? node("span", "store-badge", L("Default", "Caadi")) : ""]),
            `${address.recipientName} · ${address.phone}`, zoneLabel(address.deliveryZoneId), node("span", "commerce-actions", [edit, remove])];
    }), L("No saved addresses.", "Cinwaan la kaydiyey ma jiro.")));
    editorHolder.append(editor());
    content.append(list, editorHolder);
}

async function renderLinkPurchase(root, user) {
    const content = createPage(root, L("Link a store purchase", "Isku xidh iib dukaan"), L("Bought a device in the store before you had an account? Enter the code the store gave you to see it here with its warranty.", "Qalab ma ka iibsatay dukaanka ka hor intaadan akoon lahayn? Geli koodhka dukaanku ku siiyey si aad halkan ugu aragto iyo dammaanaddiisa."));
    const card = createCard(L("Your code", "Koodhkaaga"), L("Ask the store for a code if you do not have one. A phone number or receipt number alone is never enough to link a purchase; this protects your devices.", "Dukaanka ka codso koodh haddii aadan haysan. Lambar telefoon ama lambarka rasiidka keliya weligood kuma filna in iib la isku xidho; tani waxay ilaalinaysaa qalabkaaga."));
    const form = node("form");
    form.id = "linkPurchaseForm";
    const code = createField({ label: L("Code (16 letters and numbers)", "Koodh (16 xaraf iyo lambar)"), name: "code", maxLength: 24, autocomplete: "off", placeholder: "XXXX-XXXX-XXXX-XXXX", required: true });
    code.control.classList.add("store-identifier");
    const output = node("div");
    output.setAttribute("aria-live", "polite");
    const submit = button(L("Link the purchase", "Isku xidh iibka"), "button button-primary", "submit");
    form.append(code.wrapper, submit, output);
    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        output.replaceChildren();
        const value = code.control.value.trim().toUpperCase();
        if (value.replace(/[^A-Z0-9]/g, "").length !== 16) {
            code.error.textContent = L("Enter all 16 characters.", "Geli dhammaan 16-ka xaraf.");
            code.control.focus();
            return;
        }
        code.error.textContent = "";
        setBusy(submit, true);
        try {
            const response = await apiRequest("/me/purchase-links", { method: "POST", body: { code: value } });
            code.control.value = "";
            const result = response.data.result;
            if (result === "linked") {
                appendSuccess(output, L("Done. The purchase and its warranties are now in your account.", "Waa la dhammeeyey. Iibka iyo dammaanadihiisa hadda waxay ku jiraan akoonkaaga."));
                output.append(node("div", "commerce-actions", [link(route("my-devices"), L("See my devices", "Eeg qalabkayga"), "button button-primary"), link(route("my-orders", response.data.orderId), L("See the order", "Eeg dalabka"), "button button-secondary")]));
            } else if (result === "review") {
                appendSuccess(output, L("Thank you. The details on the purchase do not exactly match your account, so a manager will check and link it. You will get a notification.", "Mahadsanid. Xogta iibku si sax ah uma waafaqsana akoonkaaga, sidaa darteed maareeye ayaa hubin doona oo isku xidhi doona. Ogeysiis ayaad heli doontaa."));
            } else {
                appendSuccess(output, L("This purchase is already in your account.", "Iibkan horey ayuu ugu jiray akoonkaaga."));
            }
        } catch (error) {
            appendError(output, error);
            if (error instanceof ApiError && error.code === "EMAIL_NOT_VERIFIED") {
                const resend = button(L("Send a new confirmation email", "Ii soo dir iimayl xaqiijin cusub"), "button button-secondary");
                resend.addEventListener("click", async () => {
                    setBusy(resend, true);
                    try {
                        await apiRequest("/me/email-verification", { method: "POST", body: {} });
                        showToast(L(`We sent a new link to ${user.email}.`, `Waxaan xiriiriye cusub u dirnay ${user.email}.`));
                    } catch (resendError) {
                        showToast(errorMessage(resendError, t), "error");
                    } finally {
                        setBusy(resend, false);
                    }
                });
                output.append(resend);
            }
        } finally {
            setBusy(submit, false);
        }
    });
    card.append(form);
    content.append(card);
}

/* ================================================================== dispatch */

export async function renderCommerceModule(root, module, id, user) {
    if (module === "orders") return renderOrders(root, id, user);
    if (module === "pos") return renderPos(root, user);
    if (module === "returns") return renderReturns(root, id, user);
    if (module === "sales-reports") return renderSalesReports(root, user);
    if (module === "store-settings") return renderStoreSettings(root, user);
    if (module === "link-reviews") return renderLinkReviews(root, user);
    if (module === "my-orders") return renderMyOrders(root, id, user);
    if (module === "my-devices") return renderMyDevices(root, user);
    if (module === "my-addresses") return renderMyAddresses(root, user);
    if (module === "link-purchase") return renderLinkPurchase(root, user);
    return undefined;
}
