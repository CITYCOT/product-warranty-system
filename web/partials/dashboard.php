<section class="page-heading dashboard-heading">
    <div>
        <p class="eyebrow" id="dashboardEyebrow" data-i18n="dashboard.eyebrow">WARRANTY OVERVIEW</p>
        <h1 id="dashboardHeading" data-i18n="dashboard.title">Dashboard</h1>
        <p class="muted" id="dashboardWelcome" data-i18n="dashboard.subtitle">A clear view of your warranty operations.</p>
    </div>
    <div class="heading-date">
        <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#calendar"></use></svg>
        <time id="todayDate"></time>
    </div>
</section>

<div id="dashboardNotice" class="notice-banner" role="status" hidden></div>
<div id="dashboardMain" class="dashboard-main">
    <section id="metricsSection" class="metric-grid" aria-label="Summary">
        <article class="metric-card metric-skeleton" aria-hidden="true"><span></span><i></i><b></b></article>
        <article class="metric-card metric-skeleton" aria-hidden="true"><span></span><i></i><b></b></article>
        <article class="metric-card metric-skeleton" aria-hidden="true"><span></span><i></i><b></b></article>
        <article class="metric-card metric-skeleton" aria-hidden="true"><span></span><i></i><b></b></article>
    </section>
    <section id="quickSearchSection" class="surface-card quick-search-card" hidden>
        <div class="section-heading">
            <div>
                <p class="eyebrow" data-i18n="dashboard.quickVerifyEyebrow">FIND A REGISTRATION</p>
                <h2 data-i18n="dashboard.quickVerifyTitle">Quick warranty lookup</h2>
                <p class="muted" data-i18n="dashboard.quickVerifyDescription">Search by IMEI, serial number, customer or product.</p>
            </div>
        </div>
        <form id="warrantySearchForm" class="search-form">
            <label class="sr-only" for="searchType" data-i18n="dashboard.searchType">Search by</label>
            <select id="searchType" name="searchType">
                <option value="imei" data-i18n="dashboard.imei">IMEI</option>
                <option value="serialNumber" data-i18n="dashboard.serialNumber">Serial number</option>
                <option value="customer" data-i18n="dashboard.customer">Customer</option>
                <option value="product" data-i18n="dashboard.product">Product</option>
            </select>
            <label class="sr-only" for="searchValue" data-i18n="dashboard.searchValue">Search value</label>
            <input id="searchValue" name="searchValue" type="search" maxlength="160" required
                   data-i18n-placeholder="dashboard.searchPlaceholder" placeholder="Enter an IMEI, serial or name">
            <button class="button button-primary" id="searchSubmit" type="submit">
                <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#search"></use></svg>
                <span data-i18n="dashboard.search">Search</span>
            </button>
        </form>
        <div id="warrantySearchResults" class="search-results" aria-live="polite"></div>
    </section>

    <section id="customerDashboardSections" class="dashboard-columns" hidden>
        <section class="surface-card data-card" id="my-warranties" aria-labelledby="customerWarrantiesTitle">
            <div class="section-heading">
                <div><p class="eyebrow" data-i18n="dashboard.yourCoverage">YOUR COVERAGE</p><h2 id="customerWarrantiesTitle" data-i18n="dashboard.myWarranties">My warranties</h2></div>
                <span class="count-pill" id="customerWarrantyCount">—</span>
            </div>
            <div id="customerWarranties" class="record-list" aria-live="polite"></div>
        </section>
        <section class="surface-card data-card" id="my-claims" aria-labelledby="customerClaimsTitle">
            <div class="section-heading">
                <div><p class="eyebrow" data-i18n="dashboard.yourRequests">YOUR REQUESTS</p><h2 id="customerClaimsTitle" data-i18n="dashboard.myClaims">Recent claims</h2></div>
                <span class="count-pill" id="customerClaimCount">—</span>
            </div>
            <div id="customerClaims" class="record-list" aria-live="polite"></div>
        </section>
    </section>

    <section id="staffDashboardSections" class="dashboard-columns" hidden>
        <section class="surface-card data-card" aria-labelledby="staffClaimsTitle">
            <div class="section-heading">
                <div><p class="eyebrow" data-i18n="dashboard.workQueue">WORK QUEUE</p><h2 id="staffClaimsTitle" data-i18n="dashboard.recentClaims">Recent claims</h2></div>
                <a class="text-link" href="?page=module&amp;module=claims" data-i18n="dashboard.openClaims">Open claims</a>
            </div>
            <div id="staffClaims" class="record-list" aria-live="polite"></div>
        </section>
        <section class="surface-card data-card" aria-labelledby="staffActionsTitle">
            <div class="section-heading">
                <div><p class="eyebrow" data-i18n="dashboard.shortcuts">SHORTCUTS</p><h2 id="staffActionsTitle" data-i18n="dashboard.commonTasks">Common tasks</h2></div>
            </div>
            <div class="shortcut-list">
                <a class="shortcut-row" href="?page=module&amp;module=warranty-registration">
                    <span class="shortcut-icon"><svg class="icon" aria-hidden="true"><use href="assets/icons.svg#shield"></use></svg></span>
                    <span><strong data-i18n="dashboard.registerWarranty">Register a warranty</strong><small data-i18n="dashboard.registerWarrantyHint">Link a registered item to its customer</small></span>
                    <svg class="icon shortcut-arrow" aria-hidden="true"><use href="assets/icons.svg#arrow-right"></use></svg>
                </a>
                <a class="shortcut-row" href="?page=module&amp;module=products">
                    <span class="shortcut-icon shortcut-blue"><svg class="icon" aria-hidden="true"><use href="assets/icons.svg#box"></use></svg></span>
                    <span><strong data-i18n="dashboard.registerProduct">Register a product</strong><small data-i18n="dashboard.registerProductHint">Add models and register serial numbers</small></span>
                    <svg class="icon shortcut-arrow" aria-hidden="true"><use href="assets/icons.svg#arrow-right"></use></svg>
                </a>
            </div>
        </section>
    </section>

    <section id="adminDashboardSections" class="dashboard-columns" hidden>
        <section class="surface-card data-card" aria-labelledby="adminTasksTitle">
            <div class="section-heading">
                <div><p class="eyebrow" data-i18n="dashboard.adminShortcuts">ADMINISTRATION</p><h2 id="adminTasksTitle" data-i18n="dashboard.adminTasks">Administration tasks</h2></div>
            </div>
            <div class="shortcut-list">
                <a class="shortcut-row" href="?page=module&amp;module=users-and-roles">
                    <span class="shortcut-icon"><svg class="icon" aria-hidden="true"><use href="assets/icons.svg#key"></use></svg></span>
                    <span><strong data-i18n="dashboard.manageRoles">Manage user roles</strong><small data-i18n="dashboard.manageRolesHint">Assign or remove access for an account</small></span>
                    <svg class="icon shortcut-arrow" aria-hidden="true"><use href="assets/icons.svg#arrow-right"></use></svg>
                </a>
                <a class="shortcut-row" href="?page=module&amp;module=warranty-lookup">
                    <span class="shortcut-icon shortcut-blue"><svg class="icon" aria-hidden="true"><use href="assets/icons.svg#search"></use></svg></span>
                    <span><strong data-i18n="dashboard.lookupWarranty">Look up a warranty</strong><small data-i18n="dashboard.lookupWarrantyHint">Search by IMEI, serial number or customer</small></span>
                    <svg class="icon shortcut-arrow" aria-hidden="true"><use href="assets/icons.svg#arrow-right"></use></svg>
                </a>
                <a class="shortcut-row" href="?page=module&amp;module=qr-verification">
                    <span class="shortcut-icon"><svg class="icon" aria-hidden="true"><use href="assets/icons.svg#qr"></use></svg></span>
                    <span><strong data-i18n="dashboard.verifyQr">Verify a warranty code</strong><small data-i18n="dashboard.verifyQrHint">Confirm warranty status for a customer</small></span>
                    <svg class="icon shortcut-arrow" aria-hidden="true"><use href="assets/icons.svg#arrow-right"></use></svg>
                </a>
            </div>
        </section>
        <section class="surface-card data-card" aria-labelledby="adminWarrantiesTitle">
            <div class="section-heading">
                <div><p class="eyebrow" data-i18n="dashboard.latestRecords">LATEST RECORDS</p><h2 id="adminWarrantiesTitle" data-i18n="dashboard.recentWarranties">Recent warranties</h2></div>
                <a class="text-link" href="?page=module&amp;module=warranty-lookup" data-i18n="dashboard.viewRecords">View records</a>
            </div>
            <div id="adminWarranties" class="record-list" aria-live="polite"></div>
        </section>
    </section>

    <section id="operationsSections" class="dashboard-columns" hidden>
        <section class="surface-card data-card" aria-labelledby="recentClaimsTitle">
            <div class="section-heading">
                <div><p class="eyebrow" data-i18n="dashboard.workQueue">WORK QUEUE</p><h2 id="recentClaimsTitle" data-i18n="dashboard.recentClaims">Recent claims</h2></div>
                <a class="text-link" href="?page=module&amp;module=claims" data-i18n="dashboard.openClaims">Open claims</a>
            </div>
            <div id="recentClaims" class="record-list" aria-live="polite"></div>
        </section>
        <section class="surface-card data-card" aria-labelledby="recentWarrantiesTitle">
            <div class="section-heading">
                <div><p class="eyebrow" data-i18n="dashboard.latestRecords">LATEST RECORDS</p><h2 id="recentWarrantiesTitle" data-i18n="dashboard.recentWarranties">Recent warranties</h2></div>
                <a class="text-link" href="?page=module&amp;module=warranty-lookup" data-i18n="dashboard.viewRecords">View records</a>
            </div>
            <div id="recentWarranties" class="record-list" aria-live="polite"></div>
        </section>
    </section>
</div>
