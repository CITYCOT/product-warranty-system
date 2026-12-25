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
                <!-- RC3 brand: shield mark in the theme colour (icons.svg#brand-mark); below 480 px only the mark shows. -->
                <svg class="store-brand-mark" aria-hidden="true" focusable="false"><use href="assets/icons.svg#brand-mark"></use></svg>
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
                <li><a href="?page=shop&amp;category=laptops" data-store-nav="laptops">Laabtoobyada</a></li>
                <li><a href="?page=shop&amp;onSale=1" data-store-nav="offers">Qiimo-dhimis</a></li>
                <li><a href="?page=compare" data-store-nav="compare">Isbarbardhig</a></li>
                <li><a href="?page=verify" data-store-nav="verify">Hubi dammaanadda</a></li>
            </ul>
        </nav>
    </header>
    <main id="storeMain" class="store-main" tabindex="-1">
        <div class="store-loading" role="status"><span class="spinner" aria-hidden="true"></span><span>…</span></div>
        <noscript><p class="store-noscript">Dukaanku wuxuu u baahan yahay JavaScript. / The shop needs JavaScript.</p></noscript>
    </main>
    <!-- RC3 footer. The brand column is static markup, so the logo stays visible without
         JavaScript; store.js adds the Shop, Help and Contact columns from the store settings.
         The device picture is decorative (alt="" inside an aria-hidden wrapper). -->
    <footer class="store-footer" id="storeFooter">
        <div class="store-footer-inner" id="storeFooterInner">
            <div class="store-footer-brand" data-footer-reveal>
                <a class="store-footer-logo" href="?page=home" aria-label="Dammaanad Electronics">
                    <svg class="store-footer-mark" aria-hidden="true" focusable="false"><use href="assets/icons.svg#brand-mark"></use></svg>
                    <span class="store-footer-wordmark"><strong>Dammaanad</strong><small>Electronics</small></span>
                </a>
                <div class="store-footer-art" aria-hidden="true">
                    <div class="store-footer-art-float">
                        <img class="store-footer-devices" src="assets/images/footer-devices-748.webp"
                             srcset="assets/images/footer-devices-480.webp 480w, assets/images/footer-devices-748.webp 748w"
                             sizes="(max-width: 600px) 92vw, 460px" width="748" height="420" alt="" loading="lazy" decoding="async">
                        <svg class="store-footer-arc" viewBox="0 0 748 420" preserveAspectRatio="none" focusable="false"><path d="M273.5 37.2A387.5 387.5 0 0 1 692 255"/></svg>
                    </div>
                </div>
            </div>
        </div>
        <div class="store-footer-bottom">
            <p class="store-footer-legal"><span>&copy; <span id="currentYear"></span> Dammaanad Electronics</span> <span id="storeFooterNote"></span></p>
            <div class="store-footer-extras">
                <button class="store-motion-toggle" id="storeMotionToggle" type="button" aria-pressed="false" hidden>
                    <svg class="icon icon-small" aria-hidden="true"><use href="assets/icons.svg#stop"></use></svg>
                    <span id="storeMotionText">Jooji dhaqdhaqaaqa</span>
                </button>
                <a class="store-footer-qr" id="storeFooterQr" href="?page=verify">
                    <svg class="icon" aria-hidden="true"><use href="assets/icons.svg#shield-check"></use></svg>
                    <span id="storeFooterQrText">Hubinta dammaanadda QR</span>
                </a>
            </div>
        </div>
    </footer>
    <!-- RC3 floating WhatsApp button: hidden until store.js finds a valid number in the store
         settings (never written here); not shown on cart, checkout, order or account pages. -->
    <a class="store-wa-fab" id="storeWhatsAppFab" href="#" target="_blank" rel="noopener noreferrer" hidden>
        <svg class="store-wa-icon" aria-hidden="true" focusable="false"><use href="assets/icons.svg#whatsapp"></use></svg>
        <span class="store-wa-tip" id="storeWhatsAppTip" aria-hidden="true">WhatsApp</span>
        <span class="sr-only" id="storeWhatsAppLabel">Nagala soo xiriir WhatsApp</span>
    </a>
</div>
