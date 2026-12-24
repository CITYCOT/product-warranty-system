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
    <div id="dashboardRoleContent" class="dashboard-role-content" aria-live="polite"></div>
</div>
