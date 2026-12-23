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
        "common.networkError": "We could not reach the Dammaanad service. Check your connection and try again.",
        "common.cancel": "Cancel",
        "common.confirm": "Confirm",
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
        "qr.staffSignIn": "Sign in",
        "qr.loading": "Loading warranty verification…",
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
        "dashboard.adminSubtitle": "Manage user access and review warranty records.",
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
        "dashboard.registerWarrantyHint": "Link a registered item to its customer",
        "dashboard.latestRecords": "LATEST RECORDS",
        "dashboard.recentWarranties": "Recent warranties",
        "dashboard.viewRecords": "View records",
        "dashboard.warrantyRecord": "Warranty",
        "dashboard.productIdentifier": "Product identifier",
        "dashboard.expires": "Expires",
        "dashboard.claimNumber": "Claim",
        "dashboard.submitted": "Submitted",
        "dashboard.unknownProduct": "Product details unavailable",
        "dashboard.unavailable": "This panel could not be loaded.",
        "dashboard.itemCount": "registered items",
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
        "status.transferred": "Transferred",
        "role.administrator": "Administrator",
        "role.manager": "Manager",
        "role.staff": "Staff",
        "role.customer": "Customer",
        "status.unknown": "Unknown",
        "dashboard.claimsAwaitingReview": "Claims awaiting review",
        "dashboard.registerProductHint": "Add models and register serial numbers",
        "dashboard.rolesConfigured": "Access roles",
        "dashboard.adminShortcuts": "ADMINISTRATION",
        "dashboard.adminTasks": "Administration tasks",
        "dashboard.manageRoles": "Manage user roles",
        "dashboard.manageRolesHint": "Assign or remove access for an account",
        "dashboard.lookupWarranty": "Look up a warranty",
        "dashboard.lookupWarrantyHint": "Search by IMEI, serial number or customer",
        "dashboard.verifyQr": "Verify a warranty code",
        "dashboard.verifyQrHint": "Confirm warranty status for a customer",
        "dashboard.accessRoles": "ACCESS ROLES",
        "dashboard.roleOverview": "Roles in use",
        "error.CONFLICT": "This record already exists. Check the SKU, email or identifier and try again.",
        "error.DUPLICATE_IDENTIFIER": "This serial number or IMEI is already registered.",
        "error.ALREADY_REVOKED": "This warranty has already been revoked.",
        "error.INVALID_STATE": "This record has changed and the action is no longer available. Refresh the page and try again.",
        "error.APPROVAL_REQUIRED": "A manager must approve this replacement before it can be completed.",
        "error.LAST_ADMINISTRATOR": "At least one active administrator must remain. Assign another administrator first.",
        "error.WARRANTY_OVERLAP": "This product item already has warranty coverage for the selected dates.",
        "error.WARRANTY_NOT_ACTIVE": "Claims can only be submitted for an active warranty.",
        "error.OPEN_CLAIM_EXISTS": "This warranty already has an open claim. Please follow up on the existing claim.",
        "error.CLAIM_NOT_ELIGIBLE": "Repairs and replacements can only be arranged for approved claims.",
        "error.REPAIR_ALREADY_OPEN": "This claim already has a repair in progress.",
        "error.REPLACEMENT_EXISTS": "This claim already has a replacement request.",
        "error.REPLACEMENT_ITEM_UNAVAILABLE": "The selected item is not available. Choose an unused item of the same model.",
        "error.QR_NOT_FOUND": "This warranty code could not be verified. Check the code and try again.",
        "error.CSRF_TOKEN_REQUIRED": "For your security, please sign in again and repeat the action.",
        "error.ACCOUNT_ROLE_REQUIRED": "This account has no role yet. Ask an administrator to assign one before signing in.",
        "error.LOGIN_THROTTLED": "Too many unsuccessful sign-in attempts. Wait a few minutes and try again.",
        "error.RATE_LIMITED": "Too many requests. Wait a little and try again.",
        "error.SESSION_REVOKED": "Your account details changed, so you have been signed out. Please sign in again.",
        "error.MIGRATION_REQUIRED": "This action needs a database update. Ask the system administrator to apply the latest migration.",
        "error.WARRANTY_TRANSFERRED": "This warranty was transferred to a replacement unit. Use the replacement warranty instead.",
        "error.CLAIM_HAS_OPEN_WORK": "Finish or cancel the open repair or replacement before resolving this claim.",
        "error.REAUTHENTICATION_FAILED": "The current password is incorrect.",
        "error.EMAIL_IN_USE": "This email address is already used by another account.",
        "error.CUSTOMER_ALREADY_LINKED": "This customer record is already linked to another account.",
        "error.CANNOT_DEACTIVATE_SELF": "You cannot deactivate your own account.",
        "error.SELF_RESET_NOT_ALLOWED": "Change your own password from your profile.",
        "validation.code.PASSWORD_TOO_SHORT": "Use at least 10 characters.",
        "validation.code.PASSWORD_TOO_LONG": "Use at most 72 characters.",
        "validation.code.PASSWORD_WHITESPACE": "The password cannot start or end with a space.",
        "validation.code.PASSWORD_MATCHES_EMAIL": "The password must not be your email address.",
        "validation.code.PASSWORD_TOO_SIMPLE": "Choose a less predictable password.",
        "validation.code.PASSWORD_UNCHANGED": "Choose a password different from the current one.",
        "validation.code.INVALID_EMAIL": "Enter a valid email address.",
        "validation.code.INVALID_DATE": "Enter a valid date.",
        "validation.code.INVALID_FORMAT": "An IMEI must contain exactly 15 digits.",
        "validation.code.PRODUCT_MISMATCH": "The replacement item must be the same model as the original product.",
        "validation.code.INVALID_RANGE": "The start date must be on or before the end date.",
        "validation.code.AMBIGUOUS_SEARCH": "Search using one criterion at a time.",
        "validation.field.fullName": "Enter the full name (up to 160 characters).",
        "validation.field.phone": "Enter a phone number of up to 32 characters.",
        "validation.field.sku": "Enter the SKU (up to 64 characters).",
        "validation.field.brand": "Enter the brand (up to 100 characters).",
        "validation.field.model": "Enter the model (up to 120 characters).",
        "validation.field.category": "Enter the category (up to 80 characters).",
        "validation.field.description": "Enter a description of the issue.",
        "validation.field.reason": "Enter a reason for this decision.",
        "validation.field.identifier": "Enter a serial number, an IMEI, or both.",
        "validation.field.coverageDurationDays": "Enter a coverage period between 1 and 65,535 days.",
        "validation.field.customerId": "Select a customer.",
        "validation.field.productItemId": "Enter a valid product item number.",
        "validation.field.replacementProductItemId": "Enter a valid replacement item number.",
        "validation.field.roleId": "Select a valid role.",
        "validation.field.decision": "Choose whether to approve or reject.",
        "validation.field.status": "Choose a valid status.",
        "validation.field.opaqueToken": "Enter a valid warranty verification code.",
        "validation.field.body": "Some details could not be accepted. Review the form and try again."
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
        "common.networkError": "Lama gaari karo adeegga Dammaanad. Hubi xiriirkaaga internetka oo mar kale isku day.",
        "common.cancel": "Jooji",
        "common.confirm": "Xaqiiji",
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
        "qr.staffSignIn": "Gal",
        "qr.loading": "Hubinta dammaanadda waa la soo rarayaa…",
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
        "dashboard.adminSubtitle": "Maamul gelitaanka isticmaalayaasha oo dib u eeg diiwaannada dammaanadda.",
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
        "dashboard.registerWarrantyHint": "Ku xir alaab diiwaangashan macmiilkeeda",
        "dashboard.latestRecords": "DIIWAANNADII U DAMBEEYAY",
        "dashboard.recentWarranties": "Dammaanadihii u dambeeyay",
        "dashboard.viewRecords": "Eeg diiwaannada",
        "dashboard.warrantyRecord": "Dammaanad",
        "dashboard.productIdentifier": "Aqoonsiga alaabta",
        "dashboard.expires": "Waxay dhacaysaa",
        "dashboard.claimNumber": "Codsi",
        "dashboard.submitted": "La gudbiyey",
        "dashboard.unknownProduct": "Faahfaahinta alaabta lama hayo",
        "dashboard.unavailable": "Qaybtan lama soo rari karin.",
        "dashboard.itemCount": "alaab la diiwaangeliyey",
        "dashboard.searchResults": "Natiijooyinka raadinta",
        "dashboard.pageDate": "Maanta",
        "dashboard.showingRecords": "Waxaa la muujinayaa",
        "dashboard.ofRecords": "ka mid ah",
        "status.active": "Shaqaynaya",
        "status.expired": "Dhacay",
        "status.revoked": "La buriyey",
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
        "status.transferred": "La wareejiyey",
        "role.administrator": "Maamule nidaam",
        "role.manager": "Maareeye",
        "role.staff": "Shaqaale",
        "role.customer": "Macmiil",
        "status.unknown": "Lama yaqaan",
        "dashboard.claimsAwaitingReview": "Codsiyada sugaya dib-u-eegis",
        "dashboard.registerProductHint": "Ku dar noocyo oo diiwaangeli lambarrada taxanaha",
        "dashboard.rolesConfigured": "Doorarka gelitaanka",
        "dashboard.adminShortcuts": "MAAMULKA",
        "dashboard.adminTasks": "Hawlaha maamulka",
        "dashboard.manageRoles": "Maamul doorarka isticmaalayaasha",
        "dashboard.manageRolesHint": "Sii ama ka qaad gelitaanka akoon",
        "dashboard.lookupWarranty": "Raadi dammaanad",
        "dashboard.lookupWarrantyHint": "Ku raadi IMEI, lambarka taxanaha ama macmiil",
        "dashboard.verifyQr": "Hubi koodhka dammaanadda",
        "dashboard.verifyQrHint": "Xaqiiji xaaladda dammaanadda macmiilka",
        "dashboard.accessRoles": "DOORARKA GELITAANKA",
        "dashboard.roleOverview": "Doorarka la isticmaalo",
        "error.CONFLICT": "Diiwaankan horey ayuu u jiray. Hubi SKU-ga, iimaylka ama aqoonsiga oo mar kale isku day.",
        "error.DUPLICATE_IDENTIFIER": "Lambarkan taxanaha ama IMEI-gan horey ayaa loo diiwaangeliyey.",
        "error.ALREADY_REVOKED": "Dammaanaddan horey ayaa loo buriyey.",
        "error.INVALID_STATE": "Diiwaankan wuu isbeddelay, ficilkanna hadda lama heli karo. Cusboonaysii bogga oo mar kale isku day.",
        "error.APPROVAL_REQUIRED": "Beddelkan waa in maareeye oggolaadaa ka hor intaan la dhammaystirin.",
        "error.LAST_ADMINISTRATOR": "Waa in ugu yaraan hal maamule nidaam oo firfircoon uu jiraa. Marka hore magacow maamule kale.",
        "error.WARRANTY_OVERLAP": "Alaabtan waxay hore u leedahay dammaanad dabooleysa taariikhahan.",
        "error.WARRANTY_NOT_ACTIVE": "Codsi waxaa loo gudbin karaa oo keliya dammaanad shaqaynaysa.",
        "error.OPEN_CLAIM_EXISTS": "Dammaanaddan waxay leedahay codsi furan. Fadlan la soco codsiga jira.",
        "error.CLAIM_NOT_ELIGIBLE": "Dayactirka iyo beddelka waxaa loo diyaarin karaa oo keliya codsiyada la oggolaaday.",
        "error.REPAIR_ALREADY_OPEN": "Codsigan wuxuu leeyahay dayactir socda.",
        "error.REPLACEMENT_EXISTS": "Codsigan wuxuu leeyahay codsi beddel ah.",
        "error.REPLACEMENT_ITEM_UNAVAILABLE": "Alaabta la doortay lama heli karo. Dooro alaab aan la isticmaalin oo isla nooca ah.",
        "error.QR_NOT_FOUND": "Koodhka dammaanaddan lama xaqiijin karin. Hubi koodhka oo mar kale isku day.",
        "error.CSRF_TOKEN_REQUIRED": "Ammaankaaga awgeed, fadlan mar kale gal oo ficilka ku celi.",
        "error.ACCOUNT_ROLE_REQUIRED": "Akoonkan weli door looma qoondeyn. Weydii maamulaha inuu kuu qoondeeyo ka hor intaadan gelin.",
        "error.LOGIN_THROTTLED": "Isku dayo badan oo gelitaan ah ayaa fashilmay. Sug dhowr daqiiqo kadibna isku day.",
        "error.RATE_LIMITED": "Codsiyo badan ayaa la diray. Wax yar sug kadibna isku day.",
        "error.SESSION_REVOKED": "Xogta akoonkaaga ayaa isbeddeshay, sidaas darteed waad ka baxday. Fadlan mar kale gal.",
        "error.MIGRATION_REQUIRED": "Ficilkani wuxuu u baahan yahay cusboonaysiin kaydka xogta. Weydii maamulaha nidaamka.",
        "error.WARRANTY_TRANSFERRED": "Dammaanaddan waxaa loo wareejiyey unugga beddelka. Isticmaal dammaanadda beddelka.",
        "error.CLAIM_HAS_OPEN_WORK": "Dhammee ama jooji dayactirka ama beddelka furan ka hor intaadan xallin codsigan.",
        "error.REAUTHENTICATION_FAILED": "Furaha sirta ee hadda waa khalad.",
        "error.EMAIL_IN_USE": "Iimaylkan waxaa isticmaala akoon kale.",
        "error.CUSTOMER_ALREADY_LINKED": "Diiwaankan macmiilka waxaa lagu xiray akoon kale.",
        "error.CANNOT_DEACTIVATE_SELF": "Ma joojin kartid akoonkaaga.",
        "error.SELF_RESET_NOT_ALLOWED": "Furahaaga sirta ah ka beddel bogga xogtaada.",
        "validation.code.PASSWORD_TOO_SHORT": "Isticmaal ugu yaraan 10 xaraf.",
        "validation.code.PASSWORD_TOO_LONG": "Isticmaal ugu badnaan 72 xaraf.",
        "validation.code.PASSWORD_WHITESPACE": "Furaha sirta ah kuma bilaaban karo kumana dhammaan karo meel bannaan.",
        "validation.code.PASSWORD_MATCHES_EMAIL": "Furaha sirta ahi waa inuusan noqon iimaylkaaga.",
        "validation.code.PASSWORD_TOO_SIMPLE": "Dooro fure sir ah oo aan si fudud loo qiyaasi karin.",
        "validation.code.PASSWORD_UNCHANGED": "Dooro fure sir ah oo ka duwan kan hadda.",
        "validation.code.INVALID_EMAIL": "Geli cinwaan iimayl oo sax ah.",
        "validation.code.INVALID_DATE": "Geli taariikh sax ah.",
        "validation.code.INVALID_FORMAT": "IMEI-gu waa inuu ka koobnaadaa 15 lambar oo keliya.",
        "validation.code.PRODUCT_MISMATCH": "Alaabta beddelka waa inay la mid tahay nooca alaabtii hore.",
        "validation.code.INVALID_RANGE": "Taariikhda bilowgu waa inay ka horreysaa ama la mid tahay taariikhda dhammaadka.",
        "validation.code.AMBIGUOUS_SEARCH": "Hal shuruud oo keliya ku raadi markiiba.",
        "validation.field.fullName": "Geli magaca oo buuxa (ilaa 160 xaraf).",
        "validation.field.phone": "Geli lambar telefoon oo aan ka badnayn 32 xaraf.",
        "validation.field.sku": "Geli SKU-ga (ilaa 64 xaraf).",
        "validation.field.brand": "Geli summadda (ilaa 100 xaraf).",
        "validation.field.model": "Geli nooca (ilaa 120 xaraf).",
        "validation.field.category": "Geli qaybta (ilaa 80 xaraf).",
        "validation.field.description": "Sharax dhibaatada.",
        "validation.field.reason": "Geli sababta go'aankan.",
        "validation.field.identifier": "Geli lambarka taxanaha, IMEI, ama labadaba.",
        "validation.field.coverageDurationDays": "Geli muddo daboolis ah oo u dhexeysa 1 iyo 65,535 maalmood.",
        "validation.field.customerId": "Dooro macmiil.",
        "validation.field.productItemId": "Geli lambar alaab oo sax ah.",
        "validation.field.replacementProductItemId": "Geli lambarka alaabta beddelka oo sax ah.",
        "validation.field.roleId": "Dooro door sax ah.",
        "validation.field.decision": "Dooro inaad oggolaanayso ama diidayso.",
        "validation.field.status": "Dooro xaalad sax ah.",
        "validation.field.opaqueToken": "Geli koodh xaqiijin dammaanad oo sax ah.",
        "validation.field.body": "Xogta qaar lama aqbali karin. Dib u eeg foomka oo mar kale isku day."
    }
};

export function hasTranslation(key) {
    return Object.hasOwn(dictionaries.en, key);
}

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
        button.setAttribute("aria-label", currentLanguage === "en" ? "Switch to Somali" : "U beddel Ingiriisi");
        button.title = button.getAttribute("aria-label");
    });
    updatePasswordToggleLabel();
    applyTheme(document.documentElement.dataset.theme, { persist: false });
    savePreference("dammaanad-language", currentLanguage);
}

export function updatePasswordToggleLabel() {
    const button = document.getElementById("passwordToggle");
    const input = document.getElementById("password");
    if (button && input) {
        const hidden = input.type === "password";
        button.setAttribute("aria-label", hidden ? t("login.showPassword") : t("login.hidePassword"));
        button.title = hidden ? t("login.showPassword") : t("login.hidePassword");
        button.querySelector("use")?.setAttribute("href", `assets/icons.svg#${hidden ? "eye" : "eye-off"}`);
    }
}

export function initializePreferences() {
    const storedLanguage = storedPreference("dammaanad-language");
    const storedTheme = storedPreference("dammaanad-theme");
    applyLanguage(storedLanguage === "so" ? "so" : "en");
    let prefersDark = false;
    try {
        prefersDark = window.matchMedia("(prefers-color-scheme: dark)").matches;
    } catch {
        prefersDark = false;
    }
    const theme = storedTheme === "dark" || storedTheme === "light"
        ? storedTheme
        : (prefersDark ? "dark" : "light");
    applyTheme(theme, { persist: storedTheme === "dark" || storedTheme === "light" });
}

export function applyTheme(theme, options = {}) {
    const value = theme === "dark" ? "dark" : "light";
    document.documentElement.dataset.theme = value;
    document.querySelectorAll(".theme-toggle").forEach((button) => {
        const icon = button.querySelector("use");
        if (icon) {
            icon.setAttribute("href", `assets/icons.svg#${value === "dark" ? "sun" : "moon"}`);
        }
        const so = currentLanguage === "so";
        const label = value === "dark"
            ? (so ? "U beddel muuqaalka iftiinka" : "Switch to light mode")
            : (so ? "U beddel muuqaalka madow" : "Switch to dark mode");
        button.setAttribute("aria-label", label);
        button.title = label;
        button.setAttribute("aria-pressed", String(value === "dark"));
    });
    if (options.persist !== false) savePreference("dammaanad-theme", value);
}
