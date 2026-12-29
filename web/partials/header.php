<header class="topbar" id="topbar">
    <div class="topbar-left">
        <button class="icon-button mobile-menu" id="mobileMenu" type="button" aria-label="Open navigation" data-i18n-aria-label="shell.openNavigation" aria-expanded="false" aria-controls="sidebar">
            <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#menu"></use></svg>
        </button>
        <button class="icon-button sidebar-collapse" id="sidebarCollapse" type="button" aria-controls="sidebar" aria-expanded="true"
                aria-label="Collapse navigation" data-i18n-aria-label="shell.collapseNavigation" title="Collapse navigation" data-i18n-title="shell.collapseNavigation">
            <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#sidebar-toggle"></use></svg>
        </button>
        <a class="brand brand-dark customer-brand" href="?page=dashboard" aria-label="Dammaanad dashboard" data-i18n-aria-label="shell.brandHome">
            <img src="assets/images/brand-mark.svg" alt="" width="38" height="38">
            <span>Dammaanad</span>
        </a>
        <nav class="breadcrumb" aria-label="Breadcrumb" data-i18n-aria-label="shell.breadcrumb">
            <ol>
                <li>
                    <a class="breadcrumb-home" id="breadcrumbHome" href="?page=dashboard" title="Go to my dashboard" data-i18n-title="shell.goToDashboard">
                        <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#home"></use></svg>
                        <span data-i18n="nav.workspace">Workspace</span>
                    </a>
                </li>
                <li class="breadcrumb-separator" aria-hidden="true"><svg class="icon"><use href="assets/icons.svg#chevron-right"></use></svg></li>
                <li><span class="breadcrumb-current" id="currentPageLabel" aria-current="page" data-i18n="nav.dashboard">Dashboard</span></li>
            </ol>
        </nav>
        <a class="icon-button dashboard-shortcut" id="dashboardShortcut" href="?page=dashboard"
           aria-label="Go to my dashboard" data-i18n-aria-label="shell.goToDashboard" title="Go to my dashboard" data-i18n-title="shell.goToDashboard">
            <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#home"></use></svg>
        </a>
    </div>
    <nav id="customerTopNav" class="customer-top-nav" aria-label="Customer navigation" data-i18n-aria-label="shell.customerNavigation"></nav>
    <div class="topbar-actions">
        <div class="notification-menu" id="notificationMenu" hidden>
            <button class="icon-button notification-trigger" id="notificationButton" type="button" aria-expanded="false" aria-controls="notificationPanel"
                    aria-label="Notifications" title="Notifications">
                <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#bell"></use></svg>
                <span class="notification-badge" id="notificationBadge" aria-hidden="true" hidden>0</span>
            </button>
            <div class="notification-panel" id="notificationPanel" role="region" aria-labelledby="notificationPanelTitle" hidden></div>
        </div>
        <a class="icon-button topbar-shop-link" href="?page=home" aria-label="Shop" title="Shop" data-i18n-aria-label="nav.shop" data-i18n-title="nav.shop">
            <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#bag"></use></svg>
        </a>
        <button class="language-toggle" type="button" aria-label="Switch language" title="Switch language">SO</button>
        <button class="icon-button theme-toggle" type="button" aria-label="Switch to dark mode" title="Switch theme">
            <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#moon"></use></svg>
        </button>
        <span class="topbar-divider" aria-hidden="true"></span>
        <div class="account-menu" id="accountMenu">
            <button class="account-trigger" id="accountMenuButton" type="button" aria-expanded="false" aria-controls="accountDropdown">
                <span class="avatar avatar-small" id="headerAvatar" aria-hidden="true">—</span>
                <span class="account-trigger-copy"><strong id="headerName">—</strong><small id="headerRole">—</small></span>
                <svg class="icon account-chevron" aria-hidden="true"><use href="assets/icons.svg#chevron-down"></use></svg>
                <span class="sr-only" data-i18n="shell.accountMenu">Account menu</span>
            </button>
            <div class="account-dropdown" id="accountDropdown" hidden>
                <!-- RC4: avatar, full name and role; the password is changed in Settings > Security. -->
                <div class="account-dropdown-header">
                    <span class="avatar avatar-small" id="accountMenuAvatar" aria-hidden="true">—</span>
                    <span class="account-dropdown-identity">
                        <strong id="accountMenuName">—</strong>
                        <small id="accountMenuRole">—</small>
                    </span>
                </div>
                <ul class="account-dropdown-list">
                    <li><a href="?page=module&amp;module=profile"><svg class="icon" aria-hidden="true"><use href="assets/icons.svg#id-card"></use></svg><span data-i18n="nav.profile">My profile</span></a></li>
                    <li><a href="?page=module&amp;module=settings"><svg class="icon" aria-hidden="true"><use href="assets/icons.svg#settings"></use></svg><span data-i18n="nav.settings">Settings</span></a></li>
                    <li class="account-dropdown-divider" aria-hidden="true"></li>
                    <li><button class="account-signout" id="logoutButton" type="button"><svg class="icon" aria-hidden="true"><use href="assets/icons.svg#logout"></use></svg><span data-i18n="auth.signOut">Sign out</span></button></li>
                </ul>
            </div>
        </div>
    </div>
</header>
