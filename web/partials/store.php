<?php
declare(strict_types=1);
// Phase 6C public shop shell. Text is filled in by assets/js/store.js in the
// visitor's language (Somali by default); the markup here is the no-script
// skeleton. Business details (telephone, WhatsApp, address) come only from
// the administrator's store settings and are never written into this file.
?>
<div class="store-shell" id="storeShell">
    <a class="skip-link" href="#storeMain" data-i18n="common.skipToContent">Skip to main content</a>
    <p class="store-demo-banner" id="storeDemoBanner" role="note">
        <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#info"></use></svg>
        <span id="storeDemoText">Dukaan tijaabo ah: qiimayaasha iyo lacag-bixintu waa jilid. / Demonstration shop: prices and payments are simulated.</span>
    </p>
    <header class="store-header" id="storeHeader">
        <div class="store-header-inner">
            <button class="icon-button store-menu-toggle" id="storeMenuToggle" type="button" aria-expanded="false" aria-controls="storeNav" aria-label="Menu">
                <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#menu"></use></svg>
            </button>
            <a class="store-brand" href="?page=home" aria-label="Dammaanad Electronics">
                <img src="assets/images/brand-mark.svg" alt="" width="40" height="40">
                <span class="store-brand-text"><strong>Dammaanad</strong><small>Electronics</small></span>
            </a>
            <form class="store-search" id="storeSearch" role="search" method="get" action="">
                <input type="hidden" name="page" value="shop">
                <label class="sr-only" for="storeSearchInput" id="storeSearchLabel">Raadi alaab</label>
                <input id="storeSearchInput" name="q" type="search" maxlength="100" autocomplete="off" placeholder="Raadi taleefan ama laabtoob…">
                <button class="store-search-button" type="submit" id="storeSearchButton" aria-label="Raadi">
                    <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#search"></use></svg>
                </button>
            </form>
            <div class="store-actions">
                <button class="language-toggle" type="button" aria-label="Switch language">EN</button>
                <button class="icon-button theme-toggle" type="button" aria-label="Switch theme">
                    <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#moon"></use></svg>
                </button>
                <a class="store-icon-link" id="storeWishlistLink" href="?page=wishlist">
                    <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#heart"></use></svg>
                    <span class="store-count" id="storeWishlistCount" aria-hidden="true" hidden>0</span>
                    <span class="sr-only" id="storeWishlistLabel">Liiska rabitaanka</span>
                </a>
                <a class="store-icon-link" id="storeCartLink" href="?page=cart">
                    <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#bag"></use></svg>
                    <span class="store-count" id="storeCartCount" aria-hidden="true" hidden>0</span>
                    <span class="sr-only" id="storeCartLabel">Dambiisha</span>
                </a>
                <a class="store-account-link" id="storeAccountLink" href="?page=login">
                    <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#user"></use></svg>
                    <span id="storeAccountText">Gal</span>
                </a>
            </div>
        </div>
        <nav class="store-nav" id="storeNav" aria-label="Shop">
            <ul class="store-nav-list" id="storeNavList">
                <li><a href="?page=home" data-store-nav="home">Bogga hore</a></li>
                <li><a href="?page=shop&amp;category=smartphones" data-store-nav="smartphones">Taleefannada</a></li>
                <li><a href="?page=shop&amp;category=laptops" data-store-nav="laptops">Laptops</a></li>
                <li><a href="?page=shop&amp;onSale=1" data-store-nav="offers">Dalabyo gaar ah</a></li>
                <li><a href="?page=compare" data-store-nav="compare">Isbarbardhig</a></li>
                <li><a href="?page=verify" data-store-nav="verify">Hubi dammaanad</a></li>
            </ul>
        </nav>
    </header>
    <main id="storeMain" class="store-main" tabindex="-1">
        <div class="store-loading" role="status"><span class="spinner" aria-hidden="true"></span><span>…</span></div>
        <noscript><p class="store-noscript">Dukaanku wuxuu u baahan yahay JavaScript. / The shop needs JavaScript.</p></noscript>
    </main>
    <footer class="store-footer" id="storeFooter">
        <div class="store-footer-inner" id="storeFooterInner"></div>
        <p class="store-footer-legal"><span>&copy; <span id="currentYear"></span> Dammaanad Electronics</span> <span id="storeFooterNote"></span></p>
    </footer>
</div>
