const dictionaries = {
    en: {
        "common.brandSubtitle": "WARRANTY SYSTEM",
        "common.loading": "Loading your workspace…",
        "common.retry": "Try again",
        "common.emptyTitle": "Nothing to show yet",
        "common.emptyDescription": "When records are available, they will appear here.",
        "common.noResultsTitle": "No matching records",
        "common.noResultsDescription": "Try a different search or check the identifier.",
        "common.requestErrorTitle": "This information is unavailable",
        "common.requestErrorDescription": "The service could not return this information.",
        "common.networkError": "Could not reach the API. Check that Apache and MariaDB are running, then try again.",
        "common.notFoundTitle": "Page not found",
        "common.notFoundDescription": "The page you requested could not be found.",
        "common.status401": "Your session has ended. Sign in again to continue.",
        "common.status403": "Your account does not have permission to complete that action.",
        "common.status404": "The requested resource could not be found.",
        "common.status409": "This request conflicts with the current record state.",
        "common.status422": "Check the highlighted information and try again.",
        "common.status500": "The service could not complete your request. Please try again later.",
        "common.statusOther": "The request could not be completed.",
        "common.dismiss": "Dismiss notification",
        "common.backToDashboard": "Back to dashboard",
        "nav.workspace": "WORKSPACE",
        "nav.dashboard": "Dashboard",
        "nav.customers": "Customers",
        "nav.products": "Products",
        "nav.registration": "Warranty registration",
        "nav.lookup": "Warranty lookup",
        "nav.qr": "QR verification",
        "nav.claims": "Claims",
        "nav.repairs": "Repairs",
        "nav.replacements": "Replacements",
        "nav.reports": "Warranty reports",
        "nav.users": "Users & roles",
        "nav.settings": "Settings",
        "nav.myWarranties": "My warranties",
        "nav.submitClaim": "Submit a claim",
        "nav.claimTracking": "Claim tracking",
        "nav.profile": "My profile",
        "qr.publicLink": "Verify a warranty QR",
        "qr.privacy": "Public verification never shows customer identity or contact details.",
        "qr.staffSignIn": "Staff sign in",
        "nav.needHelp": "Need assistance?",
        "nav.contactAdmin": "Contact your administrator",
        "login.eyebrow": "WARRANTY, MADE SIMPLE",
        "login.heroTitle": "Every product.<br>Protected with care.",
        "login.heroDescription": "One trusted place to register, verify and manage product warranties.",
        "login.trustedTitle": "Protection you can trust",
        "login.trustedDescription": "Digital records. Clear coverage.",
        "login.footer": "Built for confidence, designed for care.",
        "login.welcome": "WELCOME BACK",
        "login.title": "Sign in to your account",
        "login.subtitle": "Enter your details to continue to your workspace.",
        "login.email": "Email address",
        "login.emailPlaceholder": "you@company.com",
        "login.password": "Password",
        "login.passwordPlaceholder": "Enter your password",
        "login.submit": "Sign in",
        "login.security": "Your account is protected by secure session authentication.",
        "login.noRecovery": "Need help? Contact your system administrator.",
        "login.version": "Warranty management system",
        "login.emailRequired": "Enter a valid email address.",
        "login.passwordRequired": "Enter your password.",
        "login.invalid": "Email or password is incorrect.",
        "login.showPassword": "Show password",
        "login.hidePassword": "Hide password",
        "login.signingIn": "Signing in…",
        "auth.signOut": "Sign out",
        "auth.forbiddenTitle": "Access restricted",
        "auth.forbiddenDescription": "Your account does not have permission to open this area.",
        "login.forbiddenTitle": "Access restricted",
        "login.forbiddenDescription": "Your account does not have permission to open this area.",
        "dashboard.eyebrow": "WARRANTY OVERVIEW",
        "dashboard.title": "Dashboard",
        "dashboard.subtitle": "A clear view of your warranty operations.",
        "dashboard.greeting": "Welcome back",
        "dashboard.inclusiveDate": "Today",
        "dashboard.adminTitle": "Administrator dashboard",
        "dashboard.adminSubtitle": "System-wide warranty and account overview.",
        "dashboard.managerTitle": "Manager dashboard",
        "dashboard.managerSubtitle": "Review warranty coverage and service activity.",
        "dashboard.staffTitle": "Staff dashboard",
        "dashboard.staffSubtitle": "Find a warranty and review your recent service work.",
        "dashboard.customerTitle": "Your warranty dashboard",
        "dashboard.customerSubtitle": "Your registered products and service updates, together in one place.",
        "dashboard.customers": "Customers",
        "dashboard.products": "Product catalog",
        "dashboard.activeWarranties": "Active warranties",
        "dashboard.expiredWarranties": "Expired warranties",
        "dashboard.totalWarranties": "Total warranties",
        "dashboard.claimsSubmitted": "Claims submitted",
        "dashboard.claimsInRepair": "Claims in repair",
        "dashboard.productsRegistered": "Registered products",
        "dashboard.catalogItems": "Catalog entries",
        "dashboard.quickVerifyEyebrow": "FIND A REGISTRATION",
        "dashboard.quickVerifyTitle": "Quick warranty lookup",
        "dashboard.quickVerifyDescription": "Search by IMEI, serial number, customer or product.",
        "dashboard.searchType": "Search by",
        "dashboard.searchValue": "Search value",
        "dashboard.imei": "IMEI",
        "dashboard.serialNumber": "Serial number",
        "dashboard.customer": "Customer",
        "dashboard.product": "Product",
        "dashboard.searchPlaceholder": "Enter an IMEI, serial or name",
        "dashboard.search": "Search",
        "dashboard.searching": "Searching…",
        "dashboard.searchRequired": "Enter a value to search.",
        "dashboard.noWarrantyMatch": "No warranty matched that search.",
        "dashboard.yourCoverage": "YOUR COVERAGE",
        "dashboard.myWarranties": "My warranties",
        "dashboard.yourRequests": "YOUR REQUESTS",
        "dashboard.myClaims": "Recent claims",
        "dashboard.workQueue": "WORK QUEUE",
        "dashboard.recentClaims": "Recent claims",
        "dashboard.openClaims": "Open claims",
        "dashboard.shortcuts": "SHORTCUTS",
        "dashboard.commonTasks": "Common tasks",
        "dashboard.registerWarranty": "Register a warranty",
        "dashboard.registerProduct": "Manage product catalog",
        "dashboard.nextPhase": "Open the module",
        "dashboard.latestRecords": "LATEST RECORDS",
        "dashboard.recentWarranties": "Recent warranties",
        "dashboard.viewRecords": "View records",
        "dashboard.managerLimits": "The API does not provide a replacement queue or branch-level metrics. Those figures are not displayed.",
        "dashboard.warrantyRecord": "Warranty",
        "dashboard.productIdentifier": "Product identifier",
        "dashboard.expires": "Expires",
        "dashboard.claimNumber": "Claim",
        "dashboard.submitted": "Submitted",
        "dashboard.unknownProduct": "Product details unavailable",
        "dashboard.unavailable": "This panel could not be loaded.",
        "dashboard.itemCount": "product items",
        "dashboard.searchResults": "Search results",
        "dashboard.pageDate": "Today",
        "dashboard.showingRecords": "Showing",
        "dashboard.ofRecords": "of",
        "status.active": "Active",
        "status.expired": "Expired",
        "status.revoked": "Revoked",
        "status.submitted": "Submitted",
        "status.approved": "Approved",
        "status.rejected": "Rejected",
        "status.in_repair": "In repair",
        "status.resolved": "Resolved",
        "status.closed": "Closed",
        "status.requested": "Requested",
        "status.in_progress": "In progress",
        "status.completed": "Completed",
        "status.cancelled": "Cancelled",
        "status.pending": "Pending",
        "status.finalized": "Finalized",
        "role.administrator": "Administrator",
        "role.manager": "Manager",
        "role.staff": "Staff",
        "role.customer": "Customer"
    },
    so: {
        "common.brandSubtitle": "NIDAAMKA DAMMAANADDA",
        "common.loading": "Goobtaada shaqada waa la furayaa…",
        "common.retry": "Mar kale isku day",
        "common.emptyTitle": "Weli wax xog ah ma jiraan",
        "common.emptyDescription": "Xogta la heli karo halkan ayay ka muuqan doontaa.",
        "common.noResultsTitle": "Xog u dhiganta lama helin",
        "common.noResultsDescription": "Isku day raadis kale ama hubi lambarka.",
        "common.requestErrorTitle": "Xogtan lama heli karo",
        "common.requestErrorDescription": "Adeeggu ma soo celin karin xogtan.",
        "common.networkError": "Lama xiriiri karo API-ga. Hubi in Apache iyo MariaDB shaqaynayaan, dabadeed isku day mar kale.",
        "common.notFoundTitle": "Bogga lama helin",
        "common.notFoundDescription": "Bogga aad codsatay lama helin.",
        "common.status401": "Kulankaagu wuu dhammaaday. Mar kale gal si aad u sii wadato.",
        "common.status403": "Akoonkaagu uma oggola inuu hawshan qabto.",
        "common.status404": "Xogta la codsaday lama helin.",
        "common.status409": "Codsigan wuxuu khilaafsan yahay xaaladda diiwaanka.",
        "common.status422": "Hubi xogta la geliyey oo mar kale isku day.",
        "common.status500": "Adeeggu ma dhammaystiri karin codsigaaga. Mar kale isku day.",
        "common.statusOther": "Codsiga lama dhammaystiri karin.",
        "common.dismiss": "Xir ogeysiiska",
        "common.backToDashboard": "Ku noqo guudmarka",
        "nav.workspace": "GOOBTA SHAQADA",
        "nav.dashboard": "Guudmar",
        "nav.customers": "Macaamiisha",
        "nav.products": "Alaabooyinka",
        "nav.registration": "Diiwaangeli dammaanad",
        "nav.lookup": "Raadi dammaanad",
        "nav.qr": "Hubinta QR",
        "nav.claims": "Codsiyada",
        "nav.repairs": "Dayactirka",
        "nav.replacements": "Beddelka",
        "nav.reports": "Warbixinnada",
        "nav.users": "Isticmaalayaasha iyo doorarka",
        "nav.settings": "Dejinta",
        "nav.myWarranties": "Dammaanadahayga",
        "nav.submitClaim": "Gudbi codsi",
        "nav.claimTracking": "La socodka codsiga",
        "nav.profile": "Xogtayda",
        "qr.publicLink": "Hubi QR-ga dammaanadda",
        "qr.privacy": "Hubinta dadweynuhu ma muujiso aqoonsiga ama xogta xiriirka macmiilka.",
        "qr.staffSignIn": "Shaqaalaha gal",
        "nav.needHelp": "Ma u baahan tahay caawimo?",
        "nav.contactAdmin": "La xiriir maamulahaaga",
        "login.eyebrow": "DAMMAANAD SI FUDUD",
        "login.heroTitle": "Alaab kasta.<br>Si kalsooni leh loo ilaaliyo.",
        "login.heroDescription": "Hal meel oo lagu diiwaangeliyo, lagu hubiyo laguna maamulo dammaanadaha alaabta.",
        "login.trustedTitle": "Ilaalin aad ku kalsoonaan karto",
        "login.trustedDescription": "Diiwaanno dijitaal ah. Daboolis cad.",
        "login.footer": "Kalsooni loo dhisay, daryeelna loogu talagalay.",
        "login.welcome": "SOO DHAWOOW",
        "login.title": "Gal akoonkaaga",
        "login.subtitle": "Geli xogtaada si aad u sii wadato.",
        "login.email": "Cinwaanka iimaylka",
        "login.emailPlaceholder": "adiga@shirkad.com",
        "login.password": "Furaha sirta ah",
        "login.passwordPlaceholder": "Geli furaha sirta ah",
        "login.submit": "Gal",
        "login.security": "Akoonkaaga waxaa ilaaliya kulanka ammaan ah.",
        "login.noRecovery": "Caawimo ma u baahan tahay? La xiriir maamulaha nidaamka.",
        "login.version": "Nidaamka maaraynta dammaanadda",
        "login.emailRequired": "Geli cinwaan iimayl oo sax ah.",
        "login.passwordRequired": "Geli furaha sirta ah.",
        "login.invalid": "Iimaylka ama furaha sirta ah waa khaldan yahay.",
        "login.showPassword": "Muuji furaha sirta ah",
        "login.hidePassword": "Qari furaha sirta ah",
        "login.signingIn": "Waa la galayaa…",
        "auth.signOut": "Ka bax",
        "auth.forbiddenTitle": "Gelitaanka waa xaddidan yahay",
        "auth.forbiddenDescription": "Akoonkaagu ma laha oggolaanshaha boggan.",
        "login.forbiddenTitle": "Gelitaanka waa xaddidan yahay",
        "login.forbiddenDescription": "Akoonkaagu ma laha oggolaanshaha boggan.",
        "dashboard.eyebrow": "GUUDMARKA DAMMAANADDA",
        "dashboard.title": "Guudmar",
        "dashboard.subtitle": "Aragti cad oo ku saabsan hawlaha dammaanadda.",
        "dashboard.greeting": "Soo dhowow",
        "dashboard.inclusiveDate": "Maanta",
        "dashboard.adminTitle": "Guudmarka maamulaha nidaamka",
        "dashboard.adminSubtitle": "Guudmar guud oo dammaanadaha iyo akoonnada ah.",
        "dashboard.managerTitle": "Guudmarka maareeyaha",
        "dashboard.managerSubtitle": "Dib u eeg daboolista dammaanadda iyo hawlaha adeegga.",
        "dashboard.staffTitle": "Guudmarka shaqaalaha",
        "dashboard.staffSubtitle": "Raadi dammaanad oo dib u eeg hawlaha adeegga.",
        "dashboard.customerTitle": "Guudmarka dammaanadahaaga",
        "dashboard.customerSubtitle": "Alaabtaada diiwaangashan iyo cusboonaysiinta adeegga hal meel.",
        "dashboard.customers": "Macaamiisha",
        "dashboard.products": "Alaabooyinka",
        "dashboard.activeWarranties": "Dammaanadaha shaqaynaya",
        "dashboard.expiredWarranties": "Dammaanadaha dhacay",
        "dashboard.totalWarranties": "Wadarta dammaanadaha",
        "dashboard.claimsSubmitted": "Codsiyada la gudbiyey",
        "dashboard.claimsInRepair": "Codsiyada dayactirka ku jira",
        "dashboard.productsRegistered": "Alaab la diiwaangeliyey",
        "dashboard.catalogItems": "Alaabada kaydka",
        "dashboard.quickVerifyEyebrow": "RAADI DIIWAAN",
        "dashboard.quickVerifyTitle": "Raadin degdeg ah",
        "dashboard.quickVerifyDescription": "Ku raadi IMEI, lambarka taxanaha, macmiil ama alaab.",
        "dashboard.searchType": "Ku raadi",
        "dashboard.searchValue": "Xogta raadinta",
        "dashboard.imei": "IMEI",
        "dashboard.serialNumber": "Lambarka taxanaha",
        "dashboard.customer": "Macmiil",
        "dashboard.product": "Alaab",
        "dashboard.searchPlaceholder": "Geli IMEI, lambar taxane ama magac",
        "dashboard.search": "Raadi",
        "dashboard.searching": "Waa la raadinayaa…",
        "dashboard.searchRequired": "Geli xog aad ku raadiso.",
        "dashboard.noWarrantyMatch": "Dammaanad u dhiganta lama helin.",
        "dashboard.yourCoverage": "DABOOLISTAADA",
        "dashboard.myWarranties": "Dammaanadahayga",
        "dashboard.yourRequests": "CODSIYADAADA",
        "dashboard.myClaims": "Codsiyadii u dambeeyay",
        "dashboard.workQueue": "HAWLAHA",
        "dashboard.recentClaims": "Codsiyadii u dambeeyay",
        "dashboard.openClaims": "Fur codsiyada",
        "dashboard.shortcuts": "JIDYO GAAGAABAN",
        "dashboard.commonTasks": "Hawlaha caadiga ah",
        "dashboard.registerWarranty": "Diiwaangeli dammaanad",
        "dashboard.registerProduct": "Maamul kaydka alaabta",
        "dashboard.nextPhase": "Fur qaybta",
        "dashboard.latestRecords": "DIIWAANNADII U DAMBEEYAY",
        "dashboard.recentWarranties": "Dammaanadihii u dambeeyay",
        "dashboard.viewRecords": "Eeg diiwaannada",
        "dashboard.managerLimits": "API-gu ma bixiyo liiska codsiyada beddelka ama cabbirrada laamaha. Xogtaas lama muujinayo.",
        "dashboard.warrantyRecord": "Dammaanad",
        "dashboard.productIdentifier": "Aqoonsiga alaabta",
        "dashboard.expires": "Waxay dhacaysaa",
        "dashboard.claimNumber": "Codsi",
        "dashboard.submitted": "La gudbiyey",
        "dashboard.unknownProduct": "Faahfaahinta alaabta lama hayo",
        "dashboard.unavailable": "Qaybtan lama soo rari karin.",
        "dashboard.itemCount": "alaab",
        "dashboard.searchResults": "Natiijooyinka raadinta",
        "dashboard.pageDate": "Maanta",
        "dashboard.showingRecords": "Waxaa la muujinayaa",
        "dashboard.ofRecords": "ka mid ah",
        "status.active": "Shaqaynaya",
        "status.expired": "Dhacay",
        "status.revoked": "La laalay",
        "status.submitted": "La gudbiyey",
        "status.approved": "La oggolaaday",
        "status.rejected": "La diiday",
        "status.in_repair": "Dayactir ku jira",
        "status.resolved": "La xalliyey",
        "status.closed": "La xiray",
        "status.requested": "La codsaday",
        "status.in_progress": "Socda",
        "status.completed": "Dhammaaday",
        "status.cancelled": "La joojiyey",
        "status.pending": "Sugaya",
        "status.finalized": "La dhammeystiray",
        "role.administrator": "Maamule nidaam",
        "role.manager": "Maareeye",
        "role.staff": "Shaqaale",
        "role.customer": "Macmiil"
    }
};

let currentLanguage = "en";

export function t(key) {
    return dictionaries[currentLanguage]?.[key] ?? dictionaries.en[key] ?? key;
}

export function getLanguage() {
    return currentLanguage;
}

function storedPreference(key) {
    try {
        return window.localStorage.getItem(key);
    } catch {
        return null;
    }
}

function savePreference(key, value) {
    try {
        window.localStorage.setItem(key, value);
    } catch {
        return;
    }
}

export function applyLanguage(language) {
    currentLanguage = language === "so" ? "so" : "en";
    document.documentElement.lang = currentLanguage;
    document.querySelectorAll("[data-i18n]").forEach((element) => {
        const key = element.dataset.i18n;
        if (key && dictionaries[currentLanguage][key]) {
            element.textContent = t(key);
        }
    });
    document.querySelectorAll("[data-i18n-html]").forEach((element) => {
        const key = element.dataset.i18nHtml;
        const value = key ? dictionaries[currentLanguage][key] : null;
        if (value) {
            const pieces = value.split("<br>");
            element.replaceChildren(...pieces.flatMap((piece, index) => {
                const text = document.createTextNode(piece);
                return index < pieces.length - 1
                    ? [text, document.createElement("br")]
                    : [text];
            }));
        }
    });
    document.querySelectorAll("[data-i18n-placeholder]").forEach((element) => {
        const key = element.dataset.i18nPlaceholder;
        if (key && dictionaries[currentLanguage][key]) {
            element.setAttribute("placeholder", t(key));
        }
    });
    document.querySelectorAll(".language-toggle").forEach((button) => {
        button.textContent = currentLanguage === "en" ? "SO" : "EN";
        button.setAttribute("aria-label", currentLanguage === "en" ? "Switch to Somali" : "Switch to English");
    });
    updatePasswordToggleLabel();
    savePreference("dammaanad-language", currentLanguage);
}

export function updatePasswordToggleLabel() {
    const button = document.getElementById("passwordToggle");
    const input = document.getElementById("password");
    if (button && input) {
        button.setAttribute(
            "aria-label",
            input.type === "password" ? t("login.showPassword") : t("login.hidePassword")
        );
    }
}

export function initializePreferences() {
    const storedLanguage = storedPreference("dammaanad-language");
    const storedTheme = storedPreference("dammaanad-theme");
    applyLanguage(storedLanguage === "so" ? "so" : "en");
    applyTheme(storedTheme === "dark" ? "dark" : "light");
}

export function applyTheme(theme) {
    const value = theme === "dark" ? "dark" : "light";
    document.documentElement.dataset.theme = value;
    document.querySelectorAll(".theme-toggle").forEach((button) => {
        const icon = button.querySelector("use");
        if (icon) {
            icon.setAttribute("href", `assets/icons.svg#${value === "dark" ? "sun" : "moon"}`);
        }
        button.setAttribute("aria-label", value === "dark" ? "Switch to light mode" : "Switch to dark mode");
        button.setAttribute("aria-pressed", String(value === "dark"));
    });
    savePreference("dammaanad-theme", value);
}
