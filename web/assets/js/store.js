/*
 * Phase 6C public shop pages: home, product listing, product details,
 * comparison and wishlist. Cart, checkout, orders, registration and email
 * confirmation are in store-checkout.js. Every visible control does
 * something real; no reviews, ratings, sales counts or achievements are shown
 * because the shop has none to show.
 */
import { ApiError, apiRequest, errorMessage } from "./api.js";
import { getLanguage, t } from "./i18n.js";
import { node } from "./module-ui.js";
import { announce, showToast } from "./ui.js";
import { specificationKeys, specificationLabel } from "./catalog-format.js";
import { productImageSrc } from "./product-media.js";
import {
    variantText,
    L, addToCart, bandLabel, compareIds, conditionText, icon, idList, inWishlist, isCustomer, loadStoreContext, money,
    newIdempotencyKey, productGrid, productHref, productImage, refreshCounters, rememberViewed, RECENT_KEY, sectionHeading,
    skeletonGrid, storeError, storeSettings, storeUser, toggleCompare, toggleWishlist, warrantyText, WISHLIST_KEY, zoneName,
    CART_MAX_QUANTITY, writeList, COMPARE_KEY, whatsappChatUrl, whatsappMessage
} from "./store-core.js";
import { renderCart, renderCheckout, renderOrderPage, renderRegister, renderVerifyEmail } from "./store-checkout.js";

const main = () => document.getElementById("storeMain");
const params = () => new URLSearchParams(window.location.search);

const pageTitles = {
    home: ["Smartphones and laptops with a digital warranty", "Taleefanno iyo laabtoobyo leh dammaanad dijitaal ah"],
    shop: ["Shop", "Dukaanka"],
    product: ["Product", "Alaab"],
    compare: ["Compare products", "Isbarbardhig alaabta"],
    wishlist: ["Wishlist", "Liiska rabitaanka"],
    cart: ["Shopping cart", "Dambiisha"],
    checkout: ["Checkout", "Dhammaystir iibka"],
    order: ["Order", "Dalab"],
    register: ["Create an account", "Isdiiwaangeli"],
    "verify-email": ["Confirm your email", "Xaqiiji iimaylkaaga"]
};

export function setStoreTitle(text) {
    document.title = `${text} | Dammaanad Electronics`;
}

/* ------------------------------------------------------------------ shell */

function renderShellText() {
    const settings = storeSettings();
    const user = storeUser();
    const set = (id, text) => {
        const element = document.getElementById(id);
        if (element) element.textContent = text;
    };
    set("storeDemoText", settings?.demoPayments
        ? L("Demonstration shop: prices are demo prices and every payment is simulated. No real money is taken.", "Dukaan tijaabo ah: qiimayaashu waa tijaabo, lacag-bixin kastana waa jilid. Lacag dhab ah lagama qaado.")
        : L("Online ordering is not available at the moment. You can browse the catalog and visit the store.", "Dalabka online hadda lama heli karo. Waad daalacan kartaa alaabta waadna iman kartaa dukaanka."));
    set("storeSearchLabel", L("Search products", "Raadi alaab"));
    const search = document.getElementById("storeSearchInput");
    if (search) {
        search.placeholder = L("Search phones and laptops…", "Raadi taleefan ama laabtoob…");
        search.value = params().get("q") ?? "";
    }
    document.getElementById("storeSearchButton")?.setAttribute("aria-label", L("Search", "Raadi"));
    document.getElementById("storeMenuToggle")?.setAttribute("aria-label", L("Shop menu", "Liiska dukaanka"));
    document.getElementById("storeNav")?.setAttribute("aria-label", L("Shop", "Dukaanka"));
    const navText = {
        home: ["Home", "Bogga hore"], smartphones: ["Smartphones", "Taleefannada"], laptops: ["Laptops", "Laabtoobyada"],
        offers: ["Offers", "Qiimo-dhimis"], compare: ["Compare", "Isbarbardhig"], verify: ["Verify a warranty", "Hubi dammaanadda"]
    };
    const page = document.body.dataset.page;
    const category = params().get("category");
    for (const anchor of document.querySelectorAll("[data-store-nav]")) {
        const key = anchor.dataset.storeNav;
        anchor.textContent = L(...navText[key]);
        const current = (key === "home" && page === "home") || (key === "compare" && page === "compare")
            || (page === "shop" && ((key === category) || (key === "offers" && params().get("onSale") === "1")));
        if (current) anchor.setAttribute("aria-current", "page");
        else anchor.removeAttribute("aria-current");
    }
    const account = document.getElementById("storeAccountLink");
    const accountText = document.getElementById("storeAccountText");
    if (account && accountText) {
        if (user) {
            account.href = "?page=dashboard";
            accountText.textContent = user.role === "customer" ? L("My account", "Akoonkayga") : L("Workspace", "Goobta shaqada");
            account.setAttribute("aria-label", L(`${user.fullName}: open ${user.role === "customer" ? "my account" : "the workspace"}`, `${user.fullName}: fur ${user.role === "customer" ? "akoonkayga" : "goobta shaqada"}`));
        } else {
            const next = ["cart", "checkout", "wishlist"].includes(page) ? `&next=${page}` : "";
            account.href = `?page=login${next}`;
            accountText.textContent = L("Sign in", "Gal");
            account.removeAttribute("aria-label");
        }
    }
    renderFooter(settings);
    renderWhatsAppFab();
}

/*
 * RC3 footer: the brand column (logo and device picture) is static markup in
 * partials/store.php; this adds the Shop, Help and Contact columns. Contact
 * details come only from the administrator's store settings: nothing is
 * invented, and an empty setting is simply left out.
 */
function renderFooter(settings) {
    const footer = document.getElementById("storeFooterInner");
    if (!footer || !settings) return;
    const so = getLanguage() === "so";
    const contactItems = [];
    const add = (iconName, label, value, href = "", external = false) => {
        if (!value) return;
        const content = href ? Object.assign(node("a", "", value), { href }) : node("span", "", value);
        if (href && external) {
            content.target = "_blank";
            content.rel = "noopener noreferrer";
        }
        contactItems.push(node("li", "", [icon(iconName, "icon icon-small"), node("span", "sr-only", `${label}: `), content]));
    };
    add("map-pin", L("Location", "Goobta"), so ? settings.citySo || settings.cityEn : settings.cityEn);
    add("store", L("Address", "Cinwaanka"), so ? settings.addressSo || settings.addressEn : settings.addressEn);
    add("phone-call", L("Call us", "Na soo wac"), settings.phone, settings.phone ? `tel:${settings.phone.replace(/[^\d+]/g, "")}` : "");
    add("whatsapp", "WhatsApp", settings.whatsapp, whatsappChatUrl(settings.whatsapp, whatsappMessage(getLanguage())) ?? "", true);
    add("mail", L("Email", "Iimayl"), settings.email, settings.email ? `mailto:${settings.email}` : "");
    add("clock", L("Opening hours", "Saacadaha furitaanka"), so ? settings.openingHoursSo || settings.openingHoursEn : settings.openingHoursEn);
    if (!settings.phone && !settings.whatsapp && !settings.email) {
        contactItems.push(node("li", "muted", L("The store has not published its telephone, WhatsApp or email yet.", "Dukaanku weli ma daabicin telefoonkiisa, WhatsApp-kiisa ama iimaylkiisa.")));
    }
    let index = 1;
    const column = (title, children) => {
        const col = node("div", "store-footer-col", [node("h2", "", title), children]);
        col.dataset.footerReveal = "";
        col.dataset.footerColumn = "";
        col.style.setProperty("--reveal-index", String(index++));
        return col;
    };
    const links = (items) => node("ul", "store-footer-links", items.map(([href, label]) => node("li", "", Object.assign(node("a", "", label), { href }))));
    footer.querySelectorAll("[data-footer-column]").forEach((old) => old.remove());
    footer.append(
        column(L("Shop", "Dukaanka"), links([
            ["?page=shop&category=smartphones", L("Smartphones", "Taleefannada")],
            ["?page=shop&category=laptops", L("Laptops", "Laabtoobyada")],
            ["?page=shop&onSale=1", L("Offers", "Qiimo-dhimis")],
            ["?page=compare", L("Compare", "Isbarbardhig")],
            ["?page=wishlist", L("Wishlist", "Liiska rabitaanka")]
        ])),
        column(L("Help", "Caawimaad"), links([
            ["?page=verify", L("Verify a warranty", "Hubi dammaanadda")],
            ["?page=home#delivery", L("Store pickup and delivery", "Dukaanka kasoo qaado iyo gaarsiin")],
            ["?page=home#faq", L("Questions and answers", "Su'aalo iyo jawaabo")],
            ["?page=register", L("Create an account", "Isdiiwaangeli")],
            ["?page=login", L("Sign in", "Gal")]
        ])),
        column(L("Contact", "Nala soo xiriir"), node("ul", "store-footer-contact", contactItems))
    );
    const set = (id, text) => {
        const element = document.getElementById(id);
        if (element) element.textContent = text;
    };
    set("currentYear", String(new Date().getFullYear()));
    set("storeFooterNote", settings.demoPayments ? L("· Demonstration shop: prices are demo prices, payments are simulated.", "· Dukaan tijaabo ah: qiimayaashu waa tijaabo, lacag-bixintu waa jilid.") : "");
    set("storeFooterQrText", L("QR warranty verification", "Hubinta dammaanadda QR"));
    updateMotionToggle();
}

/*
 * RC3 floating WhatsApp button. It uses the WhatsApp number from the store
 * settings and is hidden when there is none (or it cannot work as an
 * international number), and on pages with their own fixed controls or
 * private details: cart, checkout, order, registration and email confirmation.
 */
const WHATSAPP_FAB_PAGES = new Set(["home", "shop", "product", "compare", "wishlist"]);
let whatsappProduct = null;

export function setWhatsAppProduct(product) {
    whatsappProduct = product ? { name: product.name, slug: product.slug } : null;
    renderWhatsAppFab();
}

function renderWhatsAppFab() {
    const fab = document.getElementById("storeWhatsAppFab");
    if (!fab) return;
    const page = document.body.dataset.page;
    const product = page === "product" ? whatsappProduct : null;
    const url = WHATSAPP_FAB_PAGES.has(page)
        ? whatsappChatUrl(storeSettings()?.whatsapp, whatsappMessage(getLanguage(), product, window.location.origin, window.location.pathname))
        : null;
    if (!url) {
        fab.hidden = true;
        fab.removeAttribute("href");
        return;
    }
    fab.href = url;
    const label = L("Chat with us on WhatsApp (opens WhatsApp)", "Nagala soo xiriir WhatsApp (wuxuu furayaa WhatsApp)");
    fab.setAttribute("aria-label", label);
    const tip = document.getElementById("storeWhatsAppTip");
    if (tip) tip.textContent = L("Chat on WhatsApp", "Nagala soo xiriir WhatsApp");
    const sr = document.getElementById("storeWhatsAppLabel");
    if (sr) sr.textContent = label;
    if (fab.hidden) {
        fab.hidden = false;
        // One gentle entrance and pulse when the button first appears (CSS; none with reduced motion).
        fab.classList.add("is-entering");
        window.setTimeout(() => fab.classList.remove("is-entering"), 4000);
    }
}

/*
 * RC3 footer motion. The footer content is visible by default; only when
 * IntersectionObserver is available and the visitor has not asked for
 * reduced motion does the footer wait to fade in when it first scrolls into
 * view (once). The floating device picture runs only while the footer is on
 * screen, never in print, and can be paused with a button; the choice is kept.
 */
const MOTION_KEY = "dammaanad-motion";
const reducedMotion = () => window.matchMedia?.("(prefers-reduced-motion: reduce)").matches ?? false;
let motionInitialized = false;

function motionPaused() {
    try { return window.localStorage.getItem(MOTION_KEY) === "paused"; } catch { return false; }
}

function updateMotionToggle() {
    const toggle = document.getElementById("storeMotionToggle");
    if (!toggle) return;
    const paused = motionPaused();
    document.documentElement.dataset.motion = paused ? "paused" : "running";
    toggle.hidden = reducedMotion();
    toggle.setAttribute("aria-pressed", String(paused));
    const text = document.getElementById("storeMotionText");
    if (text) text.textContent = paused ? L("Play animation", "Daar dhaqdhaqaaqa") : L("Pause animation", "Jooji dhaqdhaqaaqa");
}

function initializeFooterMotion() {
    if (motionInitialized) return;
    motionInitialized = true;
    const footer = document.getElementById("storeFooter");
    const toggle = document.getElementById("storeMotionToggle");
    toggle?.addEventListener("click", () => {
        try { window.localStorage.setItem(MOTION_KEY, motionPaused() ? "running" : "paused"); } catch { /* storage unavailable */ }
        updateMotionToggle();
    });
    window.matchMedia?.("(prefers-reduced-motion: reduce)").addEventListener?.("change", updateMotionToggle);
    updateMotionToggle();
    if (!footer || !("IntersectionObserver" in window)) {
        footer?.classList.add("is-in-view");
        return;
    }
    if (!reducedMotion()) footer.classList.add("reveal-ready");
    new IntersectionObserver((entries) => {
        for (const entry of entries) {
            footer.classList.toggle("is-in-view", entry.isIntersecting);
            if (entry.isIntersecting) footer.classList.add("is-revealed");
        }
    }, { rootMargin: "0px 0px -8% 0px" }).observe(footer);
}

function initializeShellControls() {
    const toggle = document.getElementById("storeMenuToggle");
    const nav = document.getElementById("storeNav");
    toggle?.addEventListener("click", () => {
        const open = toggle.getAttribute("aria-expanded") !== "true";
        toggle.setAttribute("aria-expanded", String(open));
        nav?.classList.toggle("is-open", open);
    });
    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape" && nav?.classList.contains("is-open")) {
            nav.classList.remove("is-open");
            toggle?.setAttribute("aria-expanded", "false");
            toggle?.focus();
        }
    });
}

/* ------------------------------------------------------------------ home */

async function renderHome(root) {
    setStoreTitle(L(...pageTitles.home));
    const settings = storeSettings();
    if (!settings.storeReady) {
        root.replaceChildren(node("section", "store-section store-narrow", [
            node("h1", "", L("The shop is being prepared", "Dukaanka waa la diyaarinayaa")),
            node("p", "muted", L("The online catalog is not available yet. You can still verify a warranty.", "Liiska alaabta online weli lama heli karo. Weli waad hubin kartaa dammaanad.")),
            Object.assign(node("a", "button button-primary", L("Verify a warranty", "Hubi dammaanadda")), { href: "?page=verify" })
        ]));
        return;
    }
    const hero = node("section", "store-hero");
    const heroText = node("div", "store-hero-text", [
        node("p", "store-eyebrow", L("Boosaaso · New, used and refurbished", "Boosaaso · Cusub, la isticmaalay iyo dib loo habeeyey")),
        node("h1", "", L("Smartphones and laptops, with a warranty you can check any time.", "Taleefanno iyo laabtoobyo, leh dammaanad aad hubin karto goor kasta.")),
        node("p", "store-hero-lead", L("Every device has its condition, price and warranty period stated before you buy. Your warranty starts the day you receive the device and comes with a QR code.", "Qalab kasta xaaladdiisa, qiimihiisa iyo muddada dammaanaddiisa ayaa la sheegaa ka hor intaadan iibsan. Dammaanaddaadu waxay bilaabataa maalinta qalabka laguu dhiibo waxayna la socotaa koodh QR.")),
        node("div", "store-hero-actions", [
            Object.assign(node("a", "button button-primary button-large", [icon("phone"), L("Shop smartphones", "Daawo taleefannada")]), { href: "?page=shop&category=smartphones" }),
            Object.assign(node("a", "button button-ghost button-large", [icon("laptop"), L("Shop laptops", "Daawo laabtoobyada")]), { href: "?page=shop&category=laptops" })
        ])
    ]);
    const heroArt = node("div", "store-hero-art");
    heroArt.setAttribute("aria-hidden", "true");
    heroArt.append(node("div", "store-hero-device store-hero-laptop"), node("div", "store-hero-device store-hero-phone"), node("div", "store-hero-seal", icon("shield-check")));
    hero.append(heroText, heroArt);

    const promises = node("ul", "store-promises");
    const promise = (iconName, title, text) => node("li", "", [icon(iconName), node("div", "", [node("strong", "", title), node("span", "", text)])]);
    const deliveryText = settings.deliveryZones.length
        ? L(`Delivery to ${settings.deliveryZones.length} zone(s); the fee is shown before you order.`, `Gaarsiin ${settings.deliveryZones.length} aag; khidmadda waa lagu tusayaa ka hor dalabka.`)
        : L("Delivery zones have not been set up yet.", "Aagagga gaarsiinta weli lama dejin.");
    promises.append(
        promise("shield-check", L("Digital warranty with QR", "Dammaanad dijitaal ah oo QR leh"), L("Check it online with the code on your card.", "Ku hubi online koodhka kaarkaaga ku yaal.")),
        promise("store", L("Store pickup — Free", "Dukaanka kasoo qaado — Free"), L("Collect your order in Boosaaso at no cost.", "Dalabkaaga Boosaaso kasoo qaado lacag la'aan.")),
        promise("truck", L("Delivery", "Gaarsiin"), deliveryText),
        promise("tag", L("Condition stated clearly", "Xaaladda si cad loo sheegay"), L("New, used and refurbished devices are always labelled.", "Qalabka cusub, la isticmaalay iyo dib loo habeeyey had iyo jeer waa la calaamadeeyaa.")));

    const content = node("div", "store-home-sections");
    content.append(skeletonGrid(4));
    root.replaceChildren(hero, promises, content);
    try {
        const home = (await apiRequest("/catalog/home", { authRequired: false })).data;
        content.replaceChildren();
        const section = (id, title, description, href, cards) => {
            if (!cards.length) return;
            const block = node("section", "store-section");
            block.id = id;
            block.setAttribute("aria-labelledby", `${id}Title`);
            const head = sectionHeading(title, description, href, L("See all", "Dhammaan eeg"));
            head.querySelector("h2").id = `${id}Title`;
            block.append(head, productGrid(cards));
            content.append(block);
        };
        section("featuredPhones", L("Featured smartphones", "Taleefanno la doortay"), "", "?page=shop&category=smartphones", home.featuredSmartphones);
        section("featuredLaptops", L("Featured laptops", "Laabtoobyo la doortay"), "", "?page=shop&category=laptops", home.featuredLaptops);
        section("newArrivals", L("New arrivals", "Kuwa cusub ee yimid"), L("Most recently added to the shop.", "Kuwii ugu dambeeyey ee dukaanka lagu daray."), "?page=shop&sort=newest", home.newArrivals);
        section("offers", L("Offers", "Qiimo-dhimis"), L("Reduced demo prices on selected configurations.", "Qiimayaal tijaabo ah oo la dhimay noocyo la doortay."), "?page=shop&onSale=1", home.offers);
        if (home.brands.length) {
            const brands = node("section", "store-section");
            brands.id = "brands";
            brands.append(sectionHeading(L("Shop by brand", "Ku dooro summadda")));
            const list = node("ul", "store-brand-list");
            for (const brand of home.brands) {
                const anchor = node("a", "store-brand-chip", [node("strong", "", brand.name), node("span", "", L(`${brand.products} product(s)`, `${brand.products} alaab`))]);
                anchor.href = `?page=shop&brand=${encodeURIComponent(brand.slug)}`;
                list.append(node("li", "", anchor));
            }
            brands.append(list);
            content.append(brands);
        }
        renderRecentlyViewed(content);
    } catch (error) {
        storeError(content, error, () => void renderHome(root));
    }
    content.after(warrantySection(), deliverySection(settings), faqSection(settings));
}

function warrantySection() {
    const section = node("section", "store-section store-band");
    section.id = "warranty";
    const form = node("form", "store-verify-form");
    form.action = "";
    form.method = "get";
    const input = Object.assign(document.createElement("input"), { type: "hidden", name: "page", value: "verify" });
    form.append(input, Object.assign(node("button", "button button-primary", [icon("qr"), L("Verify a warranty", "Hubi dammaanadda")]), { type: "submit" }));
    const benefits = node("ul", "store-benefits", [
        node("li", "", [icon("calendar"), node("span", "", L("Coverage starts on the day the device is handed to you, not on the order date.", "Daboolku wuxuu bilaabmaa maalinta qalabka laguu dhiibo, ma aha maalinta dalabka."))]),
        node("li", "", [icon("qr"), node("span", "", L("Each device has one warranty with its own QR code. Anyone can check it without seeing your personal details.", "Qalab kastaa wuxuu leeyahay hal dammaanad oo leh koodh QR u gaar ah. Qof kasta wuu hubin karaa isagoon arkin xogtaada shakhsiga ah."))]),
        node("li", "", [icon("clipboard"), node("span", "", L("Report a fault online and follow the repair or replacement in your account.", "Cillad ka warbixi online oo la soco dayactirka ama beddelka akoonkaaga."))])
    ]);
    section.append(node("div", "store-band-inner", [
        node("div", "", [node("h2", "", L("Your warranty, always with you", "Dammaanaddaada, had iyo jeer kula jirta")), benefits]),
        node("div", "store-band-cta", [node("p", "", L("Have a warranty card? Scan or enter its code.", "Ma haysaa kaar dammaanad? Iska sawir ama geli koodhkiisa.")), form])
    ]));
    return section;
}

function deliverySection(settings) {
    const section = node("section", "store-section");
    section.id = "delivery";
    const zones = node("ul", "store-zone-list");
    for (const zone of settings.deliveryZones) {
        zones.append(node("li", "", [node("span", "", zoneName(zone)), node("strong", "", money(zone.fee)), zone.isDemo ? node("span", "store-badge store-badge-demo", L("Demo fee", "Khidmad tijaabo")) : null]));
    }
    const note = getLanguage() === "so" ? settings.deliveryNoteSo : settings.deliveryNoteEn;
    section.append(sectionHeading(L("Store pickup and delivery", "Dukaanka kasoo qaado iyo gaarsiin")), node("div", "store-info-grid", [
        node("article", "store-info-card", [icon("store"), node("h3", "", L("Store pickup — Free", "Dukaanka kasoo qaado — Free")), node("p", "", L("Choose store pickup at checkout. We tell you when your order is ready; bring the order number.", "Marka aad dalbanayso, dooro Dukaanka kasoo qaado. Waxaan kuu sheegaynaa marka dalabku diyaar yahay; keen lambarka dalabka."))]),
        node("article", "store-info-card", [icon("truck"), node("h3", "", L("Delivery", "Gaarsiin")),
            node("p", "", L("The fee depends on the delivery zone and is always shown before you place the order. Unknown areas are not delivered automatically.", "Khidmaddu waxay ku xiran tahay aagga gaarsiinta, had iyo jeerna waa lagu tusayaa ka hor dalabka. Meelaha aan la aqoon si toos ah looma gaarsiiyo.")),
            settings.deliveryZones.length ? zones : node("p", "muted", L("No delivery zones are available yet; choose store pickup.", "Weli aag gaarsiin ah lama heli karo; dooro Dukaanka kasoo qaado.")),
            note ? node("p", "muted", note) : null]),
        node("article", "store-info-card", [icon("wallet"), node("h3", "", L("Payment", "Lacag-bixin")),
            node("p", "", settings.demoPayments
                ? L("EVC Plus, ZAAD and eDahab are simulated in this demonstration; you can also pay at the store when you collect. We never ask for a PIN, a one-time code or card details.", "EVC Plus, ZAAD iyo eDahab waa jilid tijaabadan; waxaad sidoo kale ku bixin kartaa dukaanka marka aad qaadanayso. Weligeen kuma weydiinno PIN, koodh hal mar ah ama xogta kaarka.")
                : L("Online payment is switched off. Visit the store to buy.", "Lacag-bixinta online waa la damiyey. Booqo dukaanka si aad u iibsato."))]),
        node("article", "store-info-card", [icon("return"), node("h3", "", L("Returns", "Celin")), node("p", "", L(`You can ask to return a device within ${settings.returnWindowDays} days of receiving it. A manager reviews every request and the device is inspected before any refund.`, `Waxaad codsan kartaa inaad celiso qalab ${settings.returnWindowDays} maalmood gudahood laga bilaabo markii aad heshay. Maareeye ayaa eegaya codsi kasta, qalabkana waa la baarayaa ka hor lacag-celin kasta.`))])
    ]));
    return section;
}

function faqSection(settings) {
    const section = node("section", "store-section store-narrow");
    section.id = "faq";
    const items = [
        [L("When does my warranty start?", "Goorma ayay dammaanaddaydu bilaabataa?"), L("On the day the device is handed to you (or delivered), after payment. The end date is shown in your account and on the QR card.", "Maalinta qalabka laguu dhiibo (ama laguu keeno), lacag-bixinta kadib. Taariikhda dhammaadka waxaa lagu muujiyaa akoonkaaga iyo kaarka QR.")],
        [L("How long is the warranty?", "Intee in le'eg ayay dammaanaddu socotaa?"), L("Each product page shows the period for every configuration. Used and refurbished devices usually have a shorter store warranty than new ones.", "Bog kasta oo alaab ah wuxuu muujinayaa muddada nooc kasta. Qalabka la isticmaalay iyo kuwa dib loo habeeyey caadi ahaan waxay leeyihiin dammaanad ka gaaban kuwa cusub.")],
        [L("How long is my order reserved?", "Intee in le'eg ayaa dalabkayga la xijinayaa?"), L(`Unpaid orders are kept for ${settings.reservationHours} hours. After that the devices are released for other customers.`, `Dalabyada aan la bixin waxaa la hayaa ${settings.reservationHours} saacadood. Kadib qalabka waa loo sii daayaa macaamiisha kale.`)],
        [L("Are payments real?", "Lacag-bixintu ma dhab baa?"), L("No. This is a demonstration shop: EVC Plus, ZAAD and eDahab payments are simulated and no money is taken.", "Maya. Kani waa dukaan tijaabo ah: lacag-bixinta EVC Plus, ZAAD iyo eDahab waa jilid, lacagna lagama qaado.")],
        [L("I bought in the store. Can I see my warranty online?", "Dukaanka ayaan ka iibsaday. Ma arki karaa dammaanaddayda online?"), L("Yes. Create an account with the email you gave the store, confirm it, then enter the linking code printed on your receipt.", "Haa. Samee akoon adigoo isticmaalaya iimaylka aad dukaanka siisay, xaqiiji, kadibna geli koodhka isku xidhka ee rasiidkaaga ku qoran.")]
    ];
    section.append(sectionHeading(L("Questions and answers", "Su'aalo iyo jawaabo")));
    for (const [question, answer] of items) {
        section.append(node("details", "store-faq", [node("summary", "", question), node("p", "", answer)]));
    }
    return section;
}

function renderRecentlyViewed(container) {
    const ids = idList(RECENT_KEY).slice(0, 4);
    if (!ids.length) return;
    const block = node("section", "store-section");
    block.append(sectionHeading(L("Recently viewed", "Kuwii aad dhowaan eegtay")), skeletonGrid(ids.length));
    container.append(block);
    void apiRequest(`/catalog/products?ids=${ids.join(",")}&perPage=4`, { authRequired: false })
        .then((response) => {
            const order = new Map(ids.map((id, index) => [id, index]));
            const cards = response.data.slice().sort((a, b) => order.get(a.id) - order.get(b.id));
            if (!cards.length) block.remove();
            else block.lastChild.replaceWith(productGrid(cards));
        })
        .catch(() => block.remove());
}

/* ------------------------------------------------------------------ shop */

const SORTS = ["featured", "newest", "price_asc", "price_desc", "name"];

async function renderShop(root) {
    const query = params();
    const category = query.get("category") ?? "";
    const heading = category === "smartphones" ? L("Smartphones", "Taleefannada") : category === "laptops" ? L("Laptops", "Laabtoobyada")
        : query.get("onSale") === "1" ? L("Offers", "Qiimo-dhimis") : L("All products", "Dhammaan alaabta");
    setStoreTitle(heading);
    const layout = node("div", "store-shop");
    const filters = node("form", "store-filters");
    filters.id = "storeFilters";
    filters.setAttribute("aria-label", L("Filter products", "Shaandhee alaabta"));
    const results = node("section", "store-results");
    results.setAttribute("aria-labelledby", "shopTitle");
    const title = node("h1", "", heading);
    title.id = "shopTitle";
    const summary = node("p", "store-results-summary muted");
    summary.setAttribute("role", "status");
    const sort = document.createElement("select");
    sort.id = "shopSort";
    sort.name = "sort";
    const sortLabels = { featured: ["Featured", "La doortay"], newest: ["Newest", "Kuwa ugu cusub"], price_asc: ["Price: low to high", "Qiimaha: hoos ilaa sare"], price_desc: ["Price: high to low", "Qiimaha: sare ilaa hoos"], name: ["Name", "Magaca"] };
    for (const value of SORTS) sort.append(new Option(L(...sortLabels[value]), value, false, value === (query.get("sort") ?? "featured")));
    const sortLabel = node("label", "store-sort", [node("span", "", L("Sort by", "Kala soocid")), sort]);
    const filterToggle = node("button", "button button-secondary store-filter-toggle", [icon("filter"), L("Filters", "Shaandhayn")]);
    filterToggle.type = "button";
    filterToggle.setAttribute("aria-expanded", "false");
    filterToggle.setAttribute("aria-controls", "storeFilters");
    filterToggle.addEventListener("click", () => {
        const open = filterToggle.getAttribute("aria-expanded") !== "true";
        filterToggle.setAttribute("aria-expanded", String(open));
        filters.classList.toggle("is-open", open);
    });
    const grid = node("div", "store-results-grid");
    const pager = node("nav", "store-pager");
    pager.setAttribute("aria-label", L("Pages", "Bogagga"));
    results.append(node("div", "store-results-head", [node("div", "", [title, summary]), node("div", "store-results-tools", [filterToggle, sortLabel])]), grid, pager);
    layout.append(filters, results);
    root.replaceChildren(layout);

    let facetsDrawn = false;
    const load = async (page = Number(query.get("page") ?? 1) || 1) => {
        const search = currentShopQuery(filters, sort, page);
        window.history.replaceState(null, "", `?page=shop${search.toString() ? `&${search}` : ""}`);
        grid.replaceChildren(skeletonGrid(8));
        summary.textContent = L("Loading products…", "Alaabta waa la rarayaa…");
        try {
            const response = await apiRequest(`/catalog/products?${search}`, { authRequired: false });
            if (!facetsDrawn) {
                drawFilters(filters, response.meta.facets, query, () => void load(1));
                facetsDrawn = true;
            }
            const { total, page: current, pages } = response.meta;
            summary.textContent = total === 0 ? L("No products match these filters.", "Alaab ku habboon shaandhayntan ma jirto.")
                : L(`${total} product(s)`, `${total} alaab`);
            if (!response.data.length) {
                const clear = node("button", "button button-secondary", L("Clear all filters", "Tirtir dhammaan shaandhaynta"));
                clear.type = "button";
                clear.addEventListener("click", () => { window.location.href = category ? `?page=shop&category=${encodeURIComponent(category)}` : "?page=shop"; });
                grid.replaceChildren(node("div", "store-empty", [icon("search", "icon icon-large"), node("h2", "", L("Nothing found", "Waxba lama helin")), node("p", "muted", L("Try fewer filters or a different search.", "Isku day shaandhayn yar ama raadin kale.")), clear]));
            } else {
                grid.replaceChildren(productGrid(response.data));
            }
            drawPager(pager, current, pages, (next) => {
                void load(next).then(() => document.getElementById("shopTitle")?.scrollIntoView({ block: "start" }));
            });
            announce(summary.textContent);
        } catch (error) {
            storeError(grid, error, () => void load(page));
            summary.textContent = "";
        }
    };
    sort.addEventListener("change", () => void load(1));
    filters.addEventListener("submit", (event) => {
        event.preventDefault();
        void load(1);
        filters.classList.remove("is-open");
        filterToggle.setAttribute("aria-expanded", "false");
    });
    await load();
}

function currentShopQuery(filters, sort, page) {
    const query = params();
    const search = new URLSearchParams();
    const keep = (name, value) => { if (value !== null && value !== undefined && String(value).trim() !== "") search.set(name, String(value).trim()); };
    const formReady = filters.dataset.ready === "true";
    keep("category", query.get("category"));
    keep("q", formReady ? filters.elements.q?.value : query.get("q"));
    if (formReady) {
        const checked = (name) => Array.from(filters.querySelectorAll(`input[name="${name}"]:checked`)).map((input) => input.value).join(",");
        keep("brand", checked("brand"));
        keep("condition", checked("condition"));
        keep("ram", checked("ram"));
        keep("storage", checked("storage"));
        keep("minPrice", filters.elements.minPrice.value);
        keep("maxPrice", filters.elements.maxPrice.value);
        keep("warranty", filters.elements.warranty.value);
        if (filters.elements.inStock.checked) search.set("inStock", "1");
        if (filters.elements.onSale.checked) search.set("onSale", "1");
    } else {
        for (const name of ["brand", "condition", "ram", "storage", "minPrice", "maxPrice", "warranty", "inStock", "onSale"]) keep(name, query.get(name));
    }
    if (sort.value !== "featured") search.set("sort", sort.value);
    if (page > 1) search.set("page", String(page));
    search.set("perPage", "12");
    return search;
}

function drawFilters(form, facets, query, onApply) {
    const selected = (name) => new Set((query.get(name) ?? "").split(",").filter(Boolean));
    const group = (legendText, name, options) => {
        if (!options.length) return null;
        const fieldset = node("fieldset", "store-filter-group");
        fieldset.append(node("legend", "", legendText));
        const chosen = selected(name);
        for (const [value, label] of options) {
            const input = Object.assign(document.createElement("input"), { type: "checkbox", name, value: String(value), checked: chosen.has(String(value)) });
            fieldset.append(node("label", "store-check", [input, node("span", "", label)]));
        }
        return fieldset;
    };
    const searchInput = Object.assign(document.createElement("input"), { type: "search", name: "q", value: query.get("q") ?? "", maxLength: 100 });
    searchInput.id = "filterSearch";
    const min = Object.assign(document.createElement("input"), { type: "number", name: "minPrice", min: "0", step: "1", inputMode: "numeric", value: query.get("minPrice") ?? "" });
    const max = Object.assign(document.createElement("input"), { type: "number", name: "maxPrice", min: "0", step: "1", inputMode: "numeric", value: query.get("maxPrice") ?? "" });
    min.placeholder = facets.priceMin ? String(Math.floor(Number(facets.priceMin))) : "0";
    max.placeholder = facets.priceMax ? String(Math.ceil(Number(facets.priceMax))) : "";
    const warranty = document.createElement("select");
    warranty.name = "warranty";
    warranty.append(new Option(L("Any warranty", "Dammaanad kasta"), ""));
    for (const days of facets.warrantyDays ?? []) warranty.append(new Option(L(`At least ${warrantyText(days)}`, `Ugu yaraan ${warrantyText(days)}`), String(days), false, query.get("warranty") === String(days)));
    const inStock = Object.assign(document.createElement("input"), { type: "checkbox", name: "inStock", checked: query.get("inStock") === "1" });
    const onSale = Object.assign(document.createElement("input"), { type: "checkbox", name: "onSale", checked: query.get("onSale") === "1" });
    const apply = node("button", "button button-primary", L("Show results", "Tus natiijooyinka"));
    apply.type = "submit";
    const clear = node("button", "button button-ghost", L("Clear filters", "Tirtir shaandhaynta"));
    clear.type = "button";
    clear.addEventListener("click", () => {
        form.querySelectorAll("input[type=checkbox]").forEach((input) => { input.checked = false; });
        form.querySelectorAll("input[type=number], input[type=search]").forEach((input) => { input.value = ""; });
        warranty.value = "";
        onApply();
    });
    form.replaceChildren(
        node("h2", "store-filters-title", [icon("filter"), L("Filters", "Shaandhayn")]),
        node("label", "store-field", [node("span", "", L("Search", "Raadi")), searchInput]),
        group(L("Brand", "Summadda"), "brand", facets.brands.map((b) => [b.slug, `${b.name} (${b.products})`])),
        node("fieldset", "store-filter-group", [node("legend", "", L("Price (USD)", "Qiimaha (USD)")), node("div", "store-price-range", [
            node("label", "", [node("span", "", L("From", "Laga bilaabo")), min]), node("label", "", [node("span", "", L("To", "Ilaa")), max])])]),
        group(L("Condition", "Xaaladda"), "condition", facets.conditions.map((c) => [c, conditionText(c)])),
        group("RAM", "ram", facets.ram.map((v) => [v, `${v} GB`])),
        group(L("Storage", "Kaydinta"), "storage", facets.storage.map((v) => [v, v >= 1024 ? `${v / 1024} TB` : `${v} GB`])),
        node("label", "store-field", [node("span", "", L("Warranty", "Dammaanad")), warranty]),
        node("fieldset", "store-filter-group", [node("legend", "", L("Availability", "Helitaanka")),
            node("label", "store-check", [inStock, node("span", "", L("In stock only", "Kuwa la heli karo oo keliya"))]),
            node("label", "store-check", [onSale, node("span", "", L("On offer", "Qiimo-dhimis leh"))])]),
        node("div", "store-filter-actions", [apply, clear])
    );
    form.dataset.ready = "true";
}

function drawPager(pager, current, pages, onPage) {
    pager.replaceChildren();
    if (pages <= 1) return;
    const make = (label, page, disabled, currentPage = false) => {
        const control = node("button", `store-page${currentPage ? " is-current" : ""}`, label);
        control.type = "button";
        control.disabled = disabled;
        if (currentPage) control.setAttribute("aria-current", "page");
        control.addEventListener("click", () => onPage(page));
        return control;
    };
    pager.append(make(L("Previous", "Hore"), current - 1, current <= 1));
    const start = Math.max(1, Math.min(current - 2, pages - 4));
    for (let page = start; page <= Math.min(pages, start + 4); page += 1) {
        const control = make(String(page), page, false, page === current);
        control.setAttribute("aria-label", L(`Page ${page}`, `Bogga ${page}`));
        pager.append(control);
    }
    pager.append(make(L("Next", "Xiga"), current + 1, current >= pages));
}

/* ------------------------------------------------------------------ product */

async function renderProduct(root) {
    const slug = params().get("slug") ?? "";
    if (!/^[a-z0-9]+(-[a-z0-9]+)*$/.test(slug)) {
        notFound(root);
        return;
    }
    root.replaceChildren(skeletonGrid(1));
    let product;
    try {
        product = (await apiRequest(`/catalog/products/${encodeURIComponent(slug)}`, { authRequired: false })).data;
    } catch (error) {
        if (error instanceof ApiError && error.status === 404) notFound(root);
        else storeError(root, error, () => void renderProduct(root));
        return;
    }
    rememberViewed(product.id);
    setStoreTitle(product.name);
    setWhatsAppProduct(product);
    const so = getLanguage() === "so";
    const variants = product.variants;
    let variant = variants.find((v) => v.stockBand !== "out_of_stock") ?? variants[0] ?? null;
    let color = null;
    let quantity = 1;

    const crumbs = node("nav", "store-crumbs");
    crumbs.setAttribute("aria-label", L("Breadcrumb", "Jidka"));
    const categoryHref = `?page=shop&category=${encodeURIComponent(product.category.slug)}`;
    crumbs.append(node("ol", "", [
        node("li", "", Object.assign(node("a", "", L("Home", "Bogga hore")), { href: "?page=home" })),
        // The shop's own names for its two categories (the same as the menu); other categories use the catalog's names.
        node("li", "", Object.assign(node("a", "", ({ smartphones: L("Smartphones", "Taleefannada"), laptops: L("Laptops", "Laabtoobyada") })[product.category.slug]
            ?? (so ? product.category.nameSo : product.category.nameEn)), { href: categoryHref })),
        node("li", "", Object.assign(node("span", "", product.name), { ariaCurrent: "page" }))
    ]));

    const gallery = buildGallery(product);
    const info = node("div", "store-product-info");
    const title = node("h1", "", product.name);
    const brandLine = node("p", "store-product-brand", [product.brand, product.releaseYear ? ` · ${product.releaseYear}` : ""]);
    const priceBox = node("div", "store-price-box");
    priceBox.setAttribute("aria-live", "polite");
    const variantGroup = node("fieldset", "store-option-group");
    const colorGroup = node("fieldset", "store-option-group");
    const stockLine = node("p", "store-stock");
    const warrantyLine = node("p", "store-product-warranty");
    const quantityInput = Object.assign(document.createElement("input"), { type: "number", min: "1", max: String(CART_MAX_QUANTITY), value: "1", inputMode: "numeric" });
    quantityInput.id = "productQuantity";
    const minus = Object.assign(node("button", "store-qty-button", icon("minus")), { type: "button" });
    const plus = Object.assign(node("button", "store-qty-button", icon("plus")), { type: "button" });
    minus.setAttribute("aria-label", L("One fewer", "Mid ka yaree"));
    plus.setAttribute("aria-label", L("One more", "Mid ku dar"));
    const quantityBox = node("div", "store-qty", [node("label", "sr-only", L("Quantity", "Tirada")), minus, quantityInput, plus]);
    quantityBox.firstChild.htmlFor = quantityInput.id;
    const addButton = Object.assign(node("button", "button button-primary button-large", [icon("bag"), L("Add to cart", "Ku dar dambiisha")]), { type: "button" });
    const buyButton = Object.assign(node("button", "button button-accent button-large", L("Buy now", "Hadda iibso")), { type: "button" });
    const wishButton = Object.assign(node("button", "button button-ghost", [icon("heart"), L("Wishlist", "Liiska rabitaanka")]), { type: "button" });
    const compareButton = Object.assign(node("button", "button button-ghost", [icon("scale"), L("Compare", "Isbarbardhig")]), { type: "button" });
    const actionRow = node("div", "store-buy-row", [quantityBox, addButton, buyButton]);
    const secondaryRow = node("div", "store-secondary-row", [wishButton, compareButton]);
    if (product.whatsappUrl) {
        const whatsapp = node("a", "button button-ghost", [icon("message"), L("Ask on WhatsApp", "Ku weydii WhatsApp")]);
        whatsapp.href = product.whatsappUrl;
        whatsapp.target = "_blank";
        whatsapp.rel = "noopener noreferrer";
        secondaryRow.append(whatsapp);
    }
    const ordersOff = !storeSettings().ordersReady || !storeSettings().demoPayments;

    const syncWish = () => wishButton.setAttribute("aria-pressed", String(inWishlist(product.id)));
    const syncCompare = () => compareButton.setAttribute("aria-pressed", String(compareIds().includes(product.id)));
    syncWish();
    syncCompare();
    wishButton.addEventListener("click", async () => {
        try { await toggleWishlist(product.id); } catch (error) { showToast(errorMessage(error, t), "error"); }
        syncWish();
    });
    compareButton.addEventListener("click", () => { toggleCompare(product.id); syncCompare(); });

    const colorsAvailable = () => (variant?.colors ?? []).filter((c) => c.name);
    const drawVariants = () => {
        variantGroup.replaceChildren(node("legend", "", L("Choose a configuration", "Dooro nooca")));
        const list = node("div", "store-option-list");
        variants.forEach((v, index) => {
            const id = `variant-${v.id}`;
            const input = Object.assign(document.createElement("input"), { type: "radio", name: "variant", id, value: String(v.id), checked: v.id === variant?.id });
            const label = node("label", `store-option${v.stockBand === "out_of_stock" ? " is-unavailable" : ""}`, [
                node("span", "store-option-title", variantText(v.label, { withCondition: false }) || conditionText(v.condition)),
                node("span", "store-option-price", money(v.price)),
                node("span", "store-option-meta", [conditionText(v.condition), " · ", bandLabel(v.stockBand)])
            ]);
            label.htmlFor = id;
            input.addEventListener("change", () => {
                variant = variants[index];
                color = null;
                drawColors();
                drawPrice();
            });
            list.append(input, label);
        });
        variantGroup.append(list);
    };
    const drawColors = () => {
        const colors = colorsAvailable();
        colorGroup.hidden = colors.length === 0;
        colorGroup.replaceChildren(node("legend", "", L("Colour", "Midabka")));
        const list = node("div", "store-option-list store-color-list");
        if (!color) color = colors.find((c) => c.stockBand !== "out_of_stock")?.name ?? null;
        colors.forEach((c, index) => {
            const id = `color-${index}`;
            const input = Object.assign(document.createElement("input"), { type: "radio", name: "color", id, value: c.name, checked: c.name === color, disabled: c.stockBand === "out_of_stock" });
            const label = node("label", `store-option store-color${c.stockBand === "out_of_stock" ? " is-unavailable" : ""}`, [node("span", "", c.name), node("small", "", bandLabel(c.stockBand))]);
            label.htmlFor = id;
            input.addEventListener("change", () => { color = c.name; drawPrice(); });
            list.append(input, label);
        });
        colorGroup.append(list);
    };
    const currentBand = () => {
        if (!variant) return "out_of_stock";
        const colors = colorsAvailable();
        return colors.length ? (colors.find((c) => c.name === color)?.stockBand ?? "out_of_stock") : variant.stockBand;
    };
    const drawPrice = () => {
        priceBox.replaceChildren();
        if (!variant) {
            priceBox.append(node("p", "muted", L("This product has no configuration for sale.", "Alaabtan ma laha nooc la iibinayo.")));
        } else {
            priceBox.append(node("p", "store-price-now", money(variant.price)));
            if (variant.discountPercent > 0) {
                priceBox.append(node("p", "store-price-detail", [node("s", "", money(variant.listPrice)), " ", node("span", "store-badge store-badge-offer", L(`Save ${variant.discountPercent}%`, `Kaydi ${variant.discountPercent}%`))]));
            }
            priceBox.append(node("p", "store-price-note muted", L("Demo price in USD. No VAT is added.", "Qiimo tijaabo ah oo USD ah. Canshuur kuma darsana.")));
        }
        const band = currentBand();
        stockLine.className = `store-stock store-stock-${band}`;
        stockLine.replaceChildren(icon(band === "out_of_stock" ? "x-circle" : "check", "icon icon-small"), bandLabel(band));
        const days = variant?.warrantyDays ?? product.warrantyDays;
        warrantyLine.replaceChildren(icon("shield-check", "icon icon-small"), days
            ? L(`${warrantyText(days)} store warranty from the day you receive it`, `${warrantyText(days)} dammaanad dukaan oo ka bilaabata maalinta aad hesho`)
            : L("No warranty period configured: this product cannot be ordered online.", "Muddo dammaanad lama dejin: alaabtan online lagama dalban karo."));
        const blocked = ordersOff || !variant || band === "out_of_stock" || !days;
        addButton.disabled = blocked;
        buyButton.disabled = blocked;
        quantityInput.disabled = blocked;
    };
    quantityInput.addEventListener("change", () => {
        quantity = Math.min(CART_MAX_QUANTITY, Math.max(1, Number.parseInt(quantityInput.value, 10) || 1));
        quantityInput.value = String(quantity);
    });
    minus.addEventListener("click", () => { quantityInput.value = String(Math.max(1, quantity - 1)); quantityInput.dispatchEvent(new Event("change")); });
    plus.addEventListener("click", () => { quantityInput.value = String(Math.min(CART_MAX_QUANTITY, quantity + 1)); quantityInput.dispatchEvent(new Event("change")); });
    addButton.addEventListener("click", async () => {
        addButton.disabled = true;
        try {
            await addToCart(variant.id, color ?? "", quantity, variant.price);
            showToast(L(`${product.name} was added to your cart.`, `${product.name} waa lagu daray dambiishaada.`));
        } catch (error) {
            showToast(errorMessage(error, t), "error");
        } finally {
            addButton.disabled = false;
        }
    });
    buyButton.addEventListener("click", () => {
        try {
            window.sessionStorage.setItem("dammaanad-buy-now", JSON.stringify({ variantId: variant.id, color: color ?? "", quantity, key: newIdempotencyKey() }));
        } catch {
            // Without session storage Buy Now falls back to the cart.
        }
        window.location.href = isCustomer() ? "?page=checkout&mode=buy-now" : "?page=login&next=checkout&mode=buy-now";
    });

    drawVariants();
    drawColors();
    drawPrice();
    if (ordersOff) actionRow.after(node("p", "store-notice", L("Online ordering is switched off. Visit the store to buy this product.", "Dalabka online waa la damiyey. Booqo dukaanka si aad u iibsato alaabtan.")));

    info.append(brandLine, title, priceBox, variantGroup, colorGroup, stockLine, warrantyLine, actionRow, secondaryRow);
    const specs = node("section", "store-section store-specs");
    specs.setAttribute("aria-labelledby", "specsTitle");
    const specTitle = node("h2", "", L("Specifications", "Faahfaahinta farsamada"));
    specTitle.id = "specsTitle";
    const table = node("table", "store-spec-table");
    table.append(node("caption", "sr-only", L(`Specifications of ${product.name}`, `Faahfaahinta ${product.name}`)));
    const body = node("tbody");
    for (const key of specificationKeys) {
        const value = product.specifications?.[key];
        if (value) body.append(node("tr", "", [node("th", "", specificationLabel(key)), node("td", "", value)]));
    }
    if (!body.childNodes.length) body.append(node("tr", "", node("td", "muted", L("Specifications have not been published yet.", "Faahfaahinta weli lama daabicin."))));
    table.append(body);
    const description = so ? product.descriptionSo || product.descriptionEn : product.descriptionEn;
    const warrantyTerms = so ? product.warrantySummarySo : product.warrantySummaryEn;
    specs.append(specTitle, description ? node("p", "store-description", description) : "", table,
        node("p", "muted store-spec-source", L("Specifications from the manufacturer. Some details vary by market.", "Faahfaahinta waxaa laga soo qaatay soo-saaraha. Qaar waxay ku kala duwan yihiin suuqyada.")),
        warrantyTerms ? node("div", "store-terms", [node("h3", "", L("Warranty terms", "Shuruudaha dammaanadda")), node("p", "", warrantyTerms)]) : "",
        node("div", "store-terms", [node("h3", "", L("About the condition", "Ku saabsan xaaladda")), node("ul", "", [
            node("li", "", L("New: unused device in its original condition.", "Cusub: qalab aan la isticmaalin oo xaaladdiisii asalka ahayd ku jira.")),
            node("li", "", L("Refurbished: checked and restored by the store; may show light signs of use.", "Dib loo habeeyey: dukaanku wuu hubiyey oo dib u habeeyey; waxaa laga yaabaa inuu leeyahay calaamado isticmaal fudud.")),
            node("li", "", L("Used: previously owned and tested; visible wear is possible.", "La isticmaalay: qof kale ayaa lahaa waana la tijaabiyey; duug muuqda ayaa suurtagal ah."))
        ])]));
    const top = node("div", "store-product", [gallery, info]);
    root.replaceChildren(crumbs, top, specs);
    if (product.related?.length) {
        const related = node("section", "store-section");
        related.append(sectionHeading(L("Related products", "Alaab la xiriirta")), productGrid(product.related));
        root.append(related);
    }
}

function buildGallery(product) {
    const wrapper = node("div", "store-gallery");
    const images = product.images ?? [];
    const stage = node("div", "store-gallery-stage");
    const mainImage = document.createElement("img");
    mainImage.decoding = "async";
    const zoom = node("button", "store-zoom-button", [icon("zoom"), node("span", "sr-only", L("Enlarge the picture", "Weynee sawirka"))]);
    zoom.type = "button";
    const credit = node("p", "store-image-credit muted");
    const so = getLanguage() === "so";
    const show = (index) => {
        const image = images[index];
        if (!image) {
            mainImage.src = productImageSrc({ category: product.category?.slug, sku: product.sku, model: product.model });
            mainImage.alt = L(`No photo yet: ${product.name}`, `Sawir weli ma jiro: ${product.name}`);
            stage.classList.add("is-placeholder");
            zoom.hidden = true;
            credit.textContent = L("Photo not yet available. This drawing is a placeholder, not the product.", "Sawir weli lama hayo. Sawirkan waa meel-haye, ma aha alaabta.");
            return;
        }
        mainImage.src = image.url;
        mainImage.width = image.width;
        mainImage.height = image.height;
        mainImage.alt = (so ? image.altSo : image.altEn) || product.name;
        credit.textContent = image.credit ? L(`Photo: ${image.credit}`, `Sawir: ${image.credit}`) : "";
        thumbs.querySelectorAll("button").forEach((b, i) => b.setAttribute("aria-pressed", String(i === index)));
    };
    const thumbs = node("div", "store-thumbs");
    images.forEach((image, index) => {
        const thumb = node("button", "store-thumb");
        thumb.type = "button";
        thumb.setAttribute("aria-label", L(`Show picture ${index + 1} of ${images.length}`, `Tus sawirka ${index + 1} ee ${images.length}`));
        const img = Object.assign(document.createElement("img"), { src: image.thumbUrl, alt: "", loading: "lazy" });
        thumb.append(img);
        thumb.addEventListener("click", () => show(index));
        thumbs.append(thumb);
    });
    const dialog = document.createElement("dialog");
    dialog.className = "store-zoom-dialog";
    const big = document.createElement("img");
    const close = node("button", "icon-button store-zoom-close", [icon("close"), node("span", "sr-only", L("Close", "Xir"))]);
    close.type = "button";
    close.addEventListener("click", () => dialog.close());
    dialog.addEventListener("click", (event) => { if (event.target === dialog) dialog.close(); });
    dialog.append(close, big);
    zoom.addEventListener("click", () => {
        big.src = mainImage.src;
        big.alt = mainImage.alt;
        if (typeof dialog.showModal === "function") dialog.showModal();
        else window.open(mainImage.src, "_blank", "noopener");
    });
    stage.append(mainImage, zoom);
    wrapper.append(stage, images.length > 1 ? thumbs : "", credit, dialog);
    show(0);
    return wrapper;
}

function notFound(root) {
    setStoreTitle(L("Not found", "Lama helin"));
    root.replaceChildren(node("section", "store-section store-narrow store-empty", [
        icon("search", "icon icon-large"),
        node("h1", "", L("This product is not available", "Alaabtan lama heli karo")),
        node("p", "muted", L("It may have been removed from the shop.", "Waxaa laga yaabaa in laga saaray dukaanka.")),
        Object.assign(node("a", "button button-primary", L("Browse the shop", "Daalaco dukaanka")), { href: "?page=shop" })
    ]));
}

/* ------------------------------------------------------------------ compare */

async function renderCompare(root) {
    setStoreTitle(L(...pageTitles.compare));
    const ids = compareIds();
    const title = node("h1", "", L("Compare products", "Isbarbardhig alaabta"));
    if (!ids.length) {
        root.replaceChildren(node("section", "store-section store-narrow store-empty", [title, icon("scale", "icon icon-large"),
            node("p", "muted", L("Use the compare button on up to four products to see them side by side.", "Isticmaal badhanka isbarbardhigga ilaa afar alaabood si aad dhinac dhinac ugu aragto.")),
            Object.assign(node("a", "button button-primary", L("Browse the shop", "Daalaco dukaanka")), { href: "?page=shop" })]));
        return;
    }
    root.replaceChildren(title, skeletonGrid(ids.length));
    try {
        const cards = (await apiRequest(`/catalog/products?ids=${ids.join(",")}&perPage=4`, { authRequired: false })).data;
        const details = await Promise.all(cards.map((card) => apiRequest(`/catalog/products/${encodeURIComponent(card.slug)}`, { authRequired: false }).then((r) => r.data).catch(() => null)));
        const known = new Set(cards.map((card) => card.id));
        writeList(COMPARE_KEY, ids.filter((id) => known.has(id)));
        const products = cards.map((card, index) => ({ card, detail: details[index] }));
        const scroll = node("div", "store-compare-scroll");
        scroll.tabIndex = 0;
        scroll.setAttribute("role", "region");
        scroll.setAttribute("aria-label", L("Comparison table", "Shaxda isbarbardhigga"));
        const table = node("table", "store-compare-table");
        table.append(node("caption", "sr-only", L("Products side by side", "Alaabta dhinac dhinac")));
        const head = node("tr", "", node("td", ""));
        for (const { card } of products) {
            const remove = Object.assign(node("button", "button button-ghost button-small", [icon("close", "icon icon-small"), L("Remove", "Ka saar")]), { type: "button" });
            remove.addEventListener("click", () => { toggleCompare(card.id); void renderCompare(root); });
            head.append(node("th", "", [productImage(card.image, card.name, "store-compare-image", card), Object.assign(node("a", "store-card-title", card.name), { href: productHref(card.slug) }), remove]));
        }
        const body = node("tbody");
        const row = (label, values) => body.append(node("tr", "", [node("th", "", label), ...values.map((value) => node("td", "", value ?? "—"))]));
        row(L("Price from", "Qiimaha laga bilaabo"), products.map(({ card }) => (card.priceFrom ? money(card.priceFrom) : "—")));
        row(L("Conditions", "Xaaladaha"), products.map(({ card }) => (card.conditions ?? []).map(conditionText).join(", ")));
        row(L("Longest warranty", "Dammaanadda ugu dheer"), products.map(({ card }) => (card.warrantyDays ? warrantyText(card.warrantyDays) : "—")));
        row(L("Availability", "Helitaanka"), products.map(({ card }) => bandLabel(card.stockBand)));
        row(L("Release year", "Sanadka soo saarka"), products.map(({ card }) => card.releaseYear));
        for (const key of specificationKeys) {
            const values = products.map(({ detail }) => detail?.specifications?.[key] ?? null);
            if (values.some(Boolean)) row(specificationLabel(key), values);
        }
        table.append(node("thead", "", head), body);
        scroll.append(table);
        root.replaceChildren(title, scroll);
    } catch (error) {
        storeError(root, error, () => void renderCompare(root));
    }
}

/* ------------------------------------------------------------------ wishlist */

async function renderWishlist(root) {
    setStoreTitle(L(...pageTitles.wishlist));
    const title = node("h1", "", L("Wishlist", "Liiska rabitaanka"));
    root.replaceChildren(title, skeletonGrid(4));
    try {
        let ids;
        if (isCustomer()) ids = (await apiRequest("/me/wishlist")).data.filter((item) => item.available).map((item) => item.productId);
        else ids = idList(WISHLIST_KEY);
        if (!ids.length) {
            root.replaceChildren(node("section", "store-section store-narrow store-empty", [title, icon("heart", "icon icon-large"),
                node("p", "muted", L("Save products with the heart button to find them again later.", "Ku kaydi alaabta badhanka wadnaha si aad mar dambe u hesho.")),
                Object.assign(node("a", "button button-primary", L("Browse the shop", "Daalaco dukaanka")), { href: "?page=shop" })]));
            return;
        }
        const cards = [];
        for (let i = 0; i < ids.length; i += 48) {
            const chunk = ids.slice(i, i + 48);
            const response = await apiRequest(`/catalog/products?ids=${chunk.join(",")}&perPage=48`, { authRequired: false });
            cards.push(...response.data);
        }
        if (!isCustomer()) {
            const known = new Set(cards.map((card) => card.id));
            writeList(WISHLIST_KEY, ids.filter((id) => known.has(id)));
            await refreshCounters();
        }
        const note = isCustomer() ? null : node("p", "muted", L("Your wishlist is kept in this browser. Sign in to keep it in your account.", "Liiskaagu wuxuu ku kaydsan yahay browser-kan. Gal si uu akoonkaaga ugu kaydsanaado."));
        root.replaceChildren(title, note ?? "", productGrid(cards, { onChange: () => void renderWishlist(root) }));
    } catch (error) {
        storeError(root, error, () => void renderWishlist(root));
    }
}

/* ------------------------------------------------------------------ entry */

const renderers = {
    home: renderHome, shop: renderShop, product: renderProduct, compare: renderCompare, wishlist: renderWishlist,
    cart: renderCart, checkout: renderCheckout, order: renderOrderPage, register: renderRegister, "verify-email": renderVerifyEmail
};

export async function renderStorePage(page) {
    const root = main();
    if (!root) return;
    initializeShellControls();
    try {
        await loadStoreContext();
    } catch (error) {
        storeError(root, error, () => window.location.reload());
        return;
    }
    renderShellText();
    initializeFooterMotion();
    await renderers[page]?.(root);
    document.documentElement.dataset.storeReady = "true";
}

export async function rerenderStorePage() {
    const page = document.body.dataset.page;
    renderShellText();
    await renderers[page]?.(main());
}
