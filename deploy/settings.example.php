<?php
/*
 * Dammaanad Electronics: private settings for the ACADEMIC DEMONSTRATION site
 * (Phase 6K template).
 *
 * Copy this file to config/settings.php inside the PRIVATE folder, next to
 * api/ and cli/ (on the LXI hosting: /workspace/dammaanad/config/settings.php),
 * never into public_html. Replace every CHANGE-ME with the values from the
 * hosting control panel, then run:
 *     /usr/bin/php /workspace/dammaanad/cli/check_config.php --db
 * until it reports READY. Real environment variables, where the hosting sets
 * them, win over these values. Never commit or share the filled-in copy.
 *
 * All settings: api/config/config.php. Deployment steps: DEPLOY-LXI.md.
 */

return [
    // Site --------------------------------------------------------------
    'APP_ENV' => 'production',
    // The site is served from the domain root: /web/ and /api/v1/.
    'APP_BASE_PATH' => '',
    'APP_PUBLIC_URL' => 'https://dammaanad.lxi.be',
    'BUSINESS_TIMEZONE' => 'Africa/Mogadishu',
    'SESSION_COOKIE_SECURE' => 'always',
    // The HSTS header itself is sent by public_html/.htaccess (max-age=300 to
    // start; raise both to 31536000 once every page works over https). This
    // value tells cli/check_config.php that it is on.
    'HSTS_MAX_AGE' => '300',

    // Database (an empty MariaDB database created in the control panel) --
    'DB_HOST' => 'CHANGE-ME',
    'DB_PORT' => '3306',
    'DB_NAME' => 'CHANGE-ME',
    'DB_USER' => 'CHANGE-ME',
    'DB_PASSWORD' => 'CHANGE-ME',

    // Academic demonstration ----------------------------------------------
    // Payments are SIMULATED (EVC Plus, ZAAD, eDahab, pay at store); no money
    // moves and no PIN or card data is ever asked for. Production refuses
    // DEMO_PAYMENTS=on unless ACADEMIC_DEMO_SITE=on labels the whole site as a
    // demonstration. Turn both off before any real trading.
    'ACADEMIC_DEMO_SITE' => 'on',
    'DEMO_PAYMENTS' => 'on',

    // Email -----------------------------------------------------------------
    // Production sends email only through authenticated SMTP with TLS
    // (PHPMailer, included in vendor/). These values were confirmed by LXI
    // support (ticket #640): mail.lxi.be, port 587, STARTTLS, sign-in with the
    // full mailbox address, and the sender must be that same mailbox. Only the
    // mailbox password is missing: set it here on the hosting, never in Git.
    // Sending from the hosting has NOT been tested yet (DEPLOY-LXI.md step 7).
    // Until one test email arrives, customers may be unable to confirm their
    // address and order online; in-store sales still work.
    'MAIL_TRANSPORT' => 'smtp',
    'MAIL_FROM_ADDRESS' => 'noreply@dammaanad.lxi.be',
    'MAIL_FROM_NAME' => 'Dammaanad Electronics',
    'SMTP_HOST' => 'mail.lxi.be',
    'SMTP_PORT' => '587',
    'SMTP_ENCRYPTION' => 'starttls',
    'SMTP_USERNAME' => 'noreply@dammaanad.lxi.be',
    'SMTP_PASSWORD' => 'CHANGE-ME',
    // Seconds to wait for each answer of the mail server, and the hard limit
    // for one whole message (connect, sign in, send), so a slow mail server
    // cannot overrun a scheduled run.
    'SMTP_TIMEOUT' => '10',
    'MAIL_MESSAGE_TIME_LIMIT' => '20',

    // Scheduled task: one dispatcher, cli/cron.php (DEPLOY-LXI.md step 8) ----
    // The hosting stops a task after 50 seconds. The dispatcher starts no new
    // work after CRON_TIME_BUDGET seconds and sends at most OUTBOX_BATCH_LIMIT
    // emails per run. Its lock and state files are kept in CLI_STATE_DIR, a
    // private folder created on first use.
    'CRON_TIME_BUDGET' => '40',
    'OUTBOX_BATCH_LIMIT' => '20',
    'CLI_STATE_DIR' => '/workspace/dammaanad/var',

    // Product photos: written by the API into the public upload folder ------
    'PRODUCT_IMAGE_DIR' => '/workspace/public_html/web/uploads/products',
    'PRODUCT_IMAGE_URL' => '/web/uploads/products',
];
