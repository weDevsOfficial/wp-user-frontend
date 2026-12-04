import { Browser, BrowserContext, Page, test, chromium } from "@playwright/test";
import { BasicLoginPage } from '../pages/basicLogin';
import { BasicLogoutPage } from '../pages/basicLogout';
import { SettingsSetupPage } from '../pages/settingsSetup';
import { Users } from '../utils/testData';
import { configureSpecFailFast } from '../utils/specFailFast';
import { wpCli } from '../utils/wpEnvCli';

let browser: Browser;
let context: BrowserContext;
let page: Page;

test.beforeAll(async () => {
    // Activation sets the one-shot `wpuf_activation_redirect` transient, and the first
    // admin page load after that is redirected to the setup wizard, a full-screen page
    // with no admin sidebar. Which navigation gets hijacked depends on plugin activation
    // order, so LS0002 ("Dashboard page reached") intermittently landed on the wizard and
    // waited out its 180s timeout on a sidebar that was never going to render. Consuming
    // the transient here makes the first navigation deterministic. LS0006 still covers the
    // wizard: it opens `admin.php?page=wpuf-setup` directly rather than relying on this
    // redirect.
    try {
        wpCli( 'transient delete wpuf_activation_redirect' );
    } catch {
        // wp-cli is unavailable in some local setups; the redirect is then merely a flake
        // risk, not a hard failure, so the suite still runs.
    }

    // The suite tests the new UI. A site with no stored `admin_ui` runs the classic UI
    // (Ui_Switch::site_ui()), and the first settings save (LS0018) would store the
    // field's default, "classic", for every later spec. Pin it before anything saves.
    try {
        wpCli( 'option patch insert wpuf_general admin_ui new' );
    } catch {
        try {
            wpCli( 'option patch update wpuf_general admin_ui new' );
        } catch {
            // No wp-cli: the activation hook stores "new" on a fresh install.
        }
    }

    // Launch browser
    // HEADED=1 shows the browser (this spec launches its own).
    browser = await chromium.launch({ headless: ! process.env.HEADED });

    // Create a single context
    context = await browser.newContext();

    // Create a single page
    page = await context.newPage();
});

test.describe('Login and Setup', () => {
    // Configure fail-fast behavior for this spec file
    configureSpecFailFast();
    
    /**----------------------------------LOGIN----------------------------------**
     *
     * @Test_Scenarios : [LOGIN & SETUP] 
     * @Test_LS0001 : Admin is logging into Admin-Dashboard
     * @Test_LS0002 : Admin is checking Dashboard page reached
     * @Test_LS0003 : Admin is checking Plugin Status - Lite Activation
     * @Test_LS0004 : Admin is checking Plugin Status - Pro Activation
     * @Test_LS0005 : Admin is activating license - Pro
     * @Test_LS0006 : Admin is Completing WPUF setup
     * @Test_LS0007 : Admin is setting Permalink
     * @Test_LS0008 : Admin is visiting WPUF Post Form List
     * @Test_LS0009 : Admin is visiting WPUF Registration Form List
     * @Test_LS0010 : Admin is validating WPUF Pages
     * @Test_LS0011 : Admin is validating WPUF Pages from frontend
     * @Test_LS0012 : Admin is validating account page tabs from frontend
     * @Test_LS0013 : Admin is changing WPUF Settings
     * @Test_LS0014 : Admin is allowing anyone to register
     * @Test_LS0015 : Admin is creating a New User
     * @Test_LS0016 : Admin is adding post categories
     * @Test_LS0017 : Admin is adding post tags
     * @Test_LS0018 : Admin is adding credentils for Google Map
     * @Test_LS0019 : Admin is adding credentils for ReCaptcha
     * @Test_LS0020 : Admin is adding credentils for Cloudflare Turnstile
     * @Test_LS0021 : Admin is turning on modules
     * @test_LS0022 : Admin is turning off modules
     * @test_LS0023 : Admin is enabling stripe module
     * @test_LS0024 : Admin is enabling payment gateway bank
     * @test_LS0025 : Admin is enabling payment gateway stripe
     * @test_LS0026 : Admin is enabling payment gateway paypal
     * @test_LS0027 : Admin is activating dokan lite
     * @test_LS0028 : Admin is logging out successfully
     * @Test_LS0032 : Admin validates permalink setting persisted
     * @Test_LS0033 : Admin validates anyone-can-register setting persisted
     * @Test_LS0034 : Admin validates payment gateways persisted
     * @Test_LS0035 : Admin validates AI provider selection persisted
     * @Test_LS0036 : Admin validates WPUF general settings persist (round-trip)
     */
    if (process.env.CI !== 'true') {
        test('RS0001 : Admin is resetting Site', { tag: ['@Basic'] }, async () => {
            const BasicLogin = new BasicLoginPage(page);
            const SettingsSetup = new SettingsSetupPage(page);

            await BasicLogin.basicLogin(Users.adminUsername, Users.adminPassword);
            await SettingsSetup.resetWordpressSite();
            const BasicLogout = new BasicLogoutPage(page);
            await BasicLogout.logOut();

        });
    }

    test('LS0001 : Admin is logging into Admin-Dashboard', { tag: ['@Basic'] }, async () => {
        const BasicLogin = new BasicLoginPage(page);
        await BasicLogin.basicLogin(Users.adminUsername, Users.adminPassword);
    });

    test('LS0002 : Admin is checking Dashboard page reached', { tag: ['@Basic'] }, async () => {
        const BasicLogin = new BasicLoginPage(page);
        await BasicLogin.validateBasicLogin();
    });

    test('LS0003 : Admin is checking Plugin Status - Lite Activation', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.pluginStatusCheckLite();
    });

    test('LS0004 : Admin is checking Plugin Status - Pro Activation', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.pluginStatusCheckPro();
    });

    test('LS0005 : Admin is activating license - Pro', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.licenseActivateWPUFPro();
    });

    test('LS0006 : Admin is Completing WPUF setup', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.wpufSetup();
    });

    test('LS0007 : Admin is setting Permalink', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.setPermalink();
    });

    test('LS0008 : Admin is visiting WPUF Post Form List', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.postFormListVisit();
    });

    test('LS0009 : Admin is visiting WPUF Registration Form List', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.regFormListVisit();
    });

    test('LS0010 : Admin is validating WPUF Pages', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.validateWPUFpages();
    });

    test('LS0011 : Admin is validating WPUF Pages from frontend', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.validateWPUFpagesFE();
    });

    test('LS0012 : Admin is validating account page tabs from frontend', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.validateAccountPageTabs();
    });

    test('LS0013 : Admin is changing WPUF Settings', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.changeSettingsSetLoginPageDefault();
    });

    test('LS0014 : Admin is allowing anyone to register', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.allowRegistration();
    });

    test('LS0015 : Admin is creating a New User', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.createNewUser(
            Users.userName,
            Users.userEmail,
            Users.userFirstName,
            Users.userLastName,
            Users.userPassword
        );
    });

    test('LS0016 : Admin is adding post categories', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.createPostCategories();
    });

    test('LS0017 : Admin is adding post tags', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.createPostTags();
    });

    test('LS0018 : Admin is adding credentils for Google Map', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        const googleMapAPIKey = process.env.GOOGLE_MAP_API_KEY;
        await SettingsSetup.addGoogleMapAPIKey(googleMapAPIKey?.toString() || '');
    });

    test('LS0019 : Admin is adding credentils for ReCaptcha', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        const reCaptchaSiteKey = process.env.RECAPTCHA_SITE_KEY;
        const reCaptchaSecretKey = process.env.RECAPTCHA_SECRET_KEY;
        await SettingsSetup.addReCaptchaKeys(reCaptchaSiteKey?.toString() || '', reCaptchaSecretKey?.toString() || '');
    });

    test('LS0020 : Admin is adding credentils for Cloudflare Turnstile', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        const cloudflareTurnstileSiteKey = process.env.CLOUDFLARE_TURNSTILE_SITE_KEY;
        const cloudflareTurnstileSecretKey = process.env.CLOUDFLARE_TURNSTILE_SECRET_KEY;
        await SettingsSetup.addCloudflareTurnstileKeys(cloudflareTurnstileSiteKey?.toString() || '', cloudflareTurnstileSecretKey?.toString() || '');
    });

    test('LS0021 : Admin is turning on modules', { tag: ['@Basic'] }, async () => {
        const moduleName: string[] = [
            'campaign-monitor/campaign-monitor.php',
            'social-login/wpuf-social-login.php',
            'social-login/wpuf-social-login.php',
            'comments/comments.php',
            'mailpoet/wpuf-mailpoet.php',
            'pmpro/wpuf-pmpro.php',
            'sms-notification/wpuf-sms.php',
            'email-templates/email-templates.php',
            'getresponse/getresponse.php',
            'zapier/zapier.php',
            'convertkit/convertkit.php',
            'private-message/private-message.php',
            'user-analytics/wpuf-user-analytics.php',
            'mailchimp/wpuf-mailchimp.php',
            'mailchimp/wpuf-mailchimp.php',
            'report/wpuf-report.php',
            'report/wpuf-report.php', 
            'seo/wpuf-seo.php',
            'user-directory/userlisting.php',
            'stripe/wpuf-stripe.php',
        ];
        const SettingsSetup = new SettingsSetupPage(page);

        await SettingsSetup.enableModules(moduleName);
    });

    test('LS0022 : Admin is turning off modules', { tag: ['@Basic'] }, async () => {
        const moduleName: string[] = [
            'campaign-monitor/campaign-monitor.php',
            'social-login/wpuf-social-login.php',
            'social-login/wpuf-social-login.php',
            'comments/comments.php',
            'mailpoet/wpuf-mailpoet.php',
            'pmpro/wpuf-pmpro.php',
            'sms-notification/wpuf-sms.php',
            'email-templates/email-templates.php',
            'getresponse/getresponse.php',
            'zapier/zapier.php',
            'convertkit/convertkit.php',
            'private-message/private-message.php',
            'user-analytics/wpuf-user-analytics.php',
            'mailchimp/wpuf-mailchimp.php',
            'mailchimp/wpuf-mailchimp.php',
            'report/wpuf-report.php',
            'report/wpuf-report.php', 
            'seo/wpuf-seo.php',
            'user-directory/userlisting.php',
            'stripe/wpuf-stripe.php',
        ];
        const SettingsSetup = new SettingsSetupPage(page);

        await SettingsSetup.disableModules(moduleName);
    });

    test('LS0023 : Admin is enabling stripe module', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.enableStripeModule('stripe/wpuf-stripe.php');
    });

    test('LS0024 : Admin is enabling payment gateway bank', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.enablePaymentGatewayBank();
    });

    test('LS0025 : Admin is enabling payment gateway stripe', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.enablePaymentGatewayStripe();
    });

    test('LS0026 : Admin is enabling payment gateway paypal', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.enablePaymentGatewayPaypal();
    });

    test('LS0027 : Admin is enabling Google AI', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.enableGoogleAI();
    });

    test('LS0028 : Admin is enabling OpenAI', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.enableOpenAI();
    });

    // Was skipped outright; the Anthropic provider exists in the AI tab and saves
    // exactly like Google/OpenAI above, so it is covered the same way.
    test('LS0029 : Admin is enabling Anthropic AI', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.enableAnthropicAI();
    });

    test('LS0030 : Admin is activating dokan lite', { tag: ['@Basic'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.dokanLiteStatusCheck();
    });

    /**----------- SETTINGS PERSISTENCE VERIFICATION -----------**
     * Reload each surface configured above and assert the setting actually
     * persisted server-side (setup steps only fill+save; these prove it stuck).
     * Run before logout so the shared page is still authenticated.
     */

    test('LS0032 : Admin validates permalink setting persisted', { tag: ['@Basic', '@Test_LS0032'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.validatePermalinkPersistence();
    });

    test('LS0033 : Admin validates anyone-can-register setting persisted', { tag: ['@Basic', '@Test_LS0033'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.validateAllowRegistrationPersistence();
    });

    test('LS0034 : Admin validates payment gateways persisted', { tag: ['@Basic', '@Test_LS0034'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.validatePaymentGatewayPersistence();
    });

    test('LS0035 : Admin validates AI provider selection persisted', { tag: ['@Basic', '@Test_LS0035'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        // LS0029 enabled Anthropic last, so it is the persisted active provider.
        await SettingsSetup.validateAIProviderPersistence('anthropic');
    });

    test('LS0036 : Admin validates WPUF general settings persist (round-trip)', { tag: ['@Basic', '@Test_LS0036'] }, async () => {
        const SettingsSetup = new SettingsSetupPage(page);
        await SettingsSetup.validateGeneralSettingsPersistenceRoundTrip();
    });

    test('LS0031 : Admin is logging out successfully', { tag: ['@Basic'] }, async () => {
        const BasicLogout = new BasicLogoutPage(page);
        await BasicLogout.logOut();
    });
});

test.afterAll(async () => {
    // Close the browser
    await browser.close();
});