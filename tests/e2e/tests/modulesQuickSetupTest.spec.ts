import { existsSync } from 'fs';
import { join } from 'path';
import { Browser, BrowserContext, Page, test, chromium } from '@playwright/test';
import { BasicLoginPage } from '../pages/basicLogin';
import { aiWp, AiFormBuilderPage } from '../pages/aiFormBuilder';
import { AdminScreensPage } from '../pages/adminScreens';
import { configureSpecFailFast } from '../utils/specFailFast';
import { Users } from '../utils/testData';

/**
 * Modules screen quick setup (Pro): API-key integrations open their
 * settings section in a dialog, the other modules link to their screen, a
 * module that is off has no Settings, and the mail modules' old pages and
 * routes forward to Email marketing settings (or Modules while off).
 *
 * @TestScenario : [Modules quick setup]
 * @Test_MQS0001 : Dialog modules: SMS, the four mail modules (on their own card) and User Analytics (ipstack key only) open a titled dialog with Save / Cancel
 * @Test_MQS0002 : Link modules: Social Login, Stripe, SEO, Email Templates, Reports, User Directory link to their screen; modules without settings show none
 * @Test_MQS0003 : Saving from a dialog stores the value and shows "Settings saved."
 * @Test_MQS0004 : A module turned off loses its Settings control and its settings section; turned on, both come back
 * @Test_MQS0005 : Mailchimp's old page and #/integrations route open Email marketing settings with the stored lists (none once disconnected); while off they open Modules
 */

const HAS_WP_CLI = !!(process.env.WPUF_E2E_WP_PATH || process.env.WPUF_E2E_WP_ENV_DIR || existsSync(join(process.cwd(), '.wp-env.json')));

const DIALOG_MODULES: Array<[string, string, string]> = [
    // [module, dialog title, mail card selected or '']
    ['sms-notification/wpuf-sms.php', 'SMS Notification', ''],
    ['mailchimp/wpuf-mailchimp.php', 'Mailchimp', 'mailchimp'],
    ['getresponse/getresponse.php', 'GetResponse', 'getresponse'],
    ['convertkit/convertkit.php', 'Kit (Formerly ConvertKit)', 'convertkit'],
    ['campaign-monitor/campaign-monitor.php', 'Campaign Monitor', 'campaign_monitor'],
];
const ANALYTICS = 'user-analytics/wpuf-user-analytics.php';
const LINK_MODULES: Array<[string, string]> = [
    ['social-login/wpuf-social-login.php', '#/settings?tab=wpuf_social_api'],
    ['stripe/wpuf-stripe.php', '#/settings?tab=wpuf_payment'],
    ['seo/wpuf-seo.php', '#/settings?tab=wpuf_seo_settings'],
    ['email-templates/email-templates.php', '#/settings?tab=wpuf_mails'],
    ['report/wpuf-report.php', '#/reports'],
    ['user-directory/userlisting.php', '#/user-directories'],
];
const NO_SETTINGS = ['zapier/zapier.php', 'comments/comments.php', 'qr-code-field/wpuf-qr-code.php'];
const MODULES = [...DIALOG_MODULES.map(([id]) => id), ANALYTICS, ...LINK_MODULES.map(([id]) => id), ...NO_SETTINGS];

let browser: Browser;
let context: BrowserContext;
let page: Page;
let screens: AdminScreensPage;
let activeBefore = '[]';
const optionsBefore: Record<string, string> = {};

/** An option as JSON, '' when it does not exist. */
function readOption(name: string): string {
    try {
        return aiWp(['option', 'get', name, '--format=json']).trim();
    } catch {
        return '';
    }
}

function restoreOption(name: string): void {
    if (optionsBefore[name]) {
        aiWp(['option', 'update', name, optionsBefore[name], '--format=json']);
    } else {
        aiWp(['option', 'delete', name]);
    }
}

test.beforeAll(async () => {
    browser = await chromium.launch({ headless: ! process.env.HEADED });
    context = await browser.newContext({ ignoreHTTPSErrors: true });
    page = await context.newPage();
    screens = new AdminScreensPage(page);
    await new BasicLoginPage(page).basicLogin(Users.adminUsername, Users.adminPassword);

    if (HAS_WP_CLI) {
        activeBefore = readOption('wpuf_pro_active_modules') || '[]';
        ['wpuf_general', 'wpuf_mailchimp_api_key', 'wpuf_mc_lists'].forEach((name) => {
            optionsBefore[name] = readOption(name);
        });
        const active: string[] = JSON.parse(activeBefore);
        aiWp(['option', 'update', 'wpuf_pro_active_modules', JSON.stringify([...new Set([...active, ...MODULES])]), '--format=json']);
    }
});

test.afterAll(async () => {
    if (HAS_WP_CLI) {
        aiWp(['option', 'update', 'wpuf_pro_active_modules', activeBefore, '--format=json']);
        Object.keys(optionsBefore).forEach(restoreOption);
    }
    await browser.close();
});

test.describe('Modules quick setup', () => {
    // Tests share state (ids, titles): a failure skips the rest instead of a
    // fresh worker re-running the file setup with new values.
    configureSpecFailFast();
    test.beforeEach(async () => {
        test.skip(!HAS_WP_CLI, 'needs WP-CLI on the site');
        test.skip(!new AiFormBuilderPage(page).proActive(), 'Pro modules');
    });

    test('MQS0001 : API-key integrations open their settings in a dialog', { tag: ['@Pro', '@Test_MQS0001'] }, async () => {
        await screens.openRoute('/modules');

        for (const [id, title, card] of DIALOG_MODULES) {
            await screens.validateModuleSettingsControl(id, 'dialog');
            await screens.doOpenModuleSettings(id);
            await screens.validateDialogTitle(title);
            if (card) {
                await screens.validateDialogMailCardSelected(card);
            }
            await screens.doCloseDialog();
        }

        await screens.doOpenModuleSettings(ANALYTICS);
        await screens.validateDialogTitle('User Analytics');
        await screens.validateDialogInputCount(1);
        await screens.doCloseDialog();
    });

    test('MQS0002 : other modules link to their screen', { tag: ['@Pro', '@Test_MQS0002'] }, async () => {
        await screens.openRoute('/modules');

        for (const [id, href] of LINK_MODULES) {
            await screens.validateModuleSettingsControl(id, 'link', href);
        }
        for (const id of NO_SETTINGS) {
            await screens.validateModuleSettingsControl(id, 'none');
        }
    });

    test('MQS0003 : a dialog saves like the Settings screen', { tag: ['@Pro', '@Test_MQS0003'] }, async () => {
        const key = `e2e-ipstack-${Date.now()}`;

        await screens.openRoute('/modules');
        await screens.doOpenModuleSettings(ANALYTICS);
        await screens.doSaveDialogValue(key);
        test.expect((await screens.readSettings('wpuf_general')).ipstack_key).toBe(key);
    });

    test('MQS0004 : a module that is off has no Settings and no section', { tag: ['@Pro', '@Test_MQS0004'] }, async () => {
        const sms = 'sms-notification/wpuf-sms.php';

        await screens.openRoute('/modules');
        await screens.doSetModule(sms, false);
        await screens.openRoute('/modules');
        await screens.validateModuleSettingsControl(sms, 'none');
        test.expect(await screens.settingsSections()).not.toContain('wpuf_sms');

        await screens.doSetModule(sms, true);
        await screens.openRoute('/modules');
        await screens.validateModuleSettingsControl(sms, 'dialog');
        test.expect(await screens.settingsSections()).toContain('wpuf_sms');
    });

    test('MQS0005 : Mailchimp old links open its lists in Settings, or Modules while off', { tag: ['@Pro', '@Test_MQS0005'] }, async () => {
        const mailchimp = 'mailchimp/wpuf-mailchimp.php';

        aiWp(['option', 'update', 'wpuf_mailchimp_api_key', 'e2e-mock-key-us21']);
        aiWp(['option', 'update', 'wpuf_mc_lists', JSON.stringify([
            { id: 'list0001', name: 'Newsletter', web_id: '100001', members: 12840 },
            { id: 'list0002', name: 'Product updates', web_id: '100002', members: 87 },
        ]), '--format=json']);

        await screens.openAdminPage('wpuf_mailchimp');
        await screens.validateRoute(/^\/settings\?tab=integrations&sub=wpuf_mail_integrations/);
        await screens.doOpenMailCard('mailchimp');
        await screens.validateMailListRows(2, 'Newsletter');

        // Disconnected (as Settings > Disconnect does): no lists table.
        aiWp(['option', 'delete', 'wpuf_mailchimp_api_key']);
        aiWp(['option', 'delete', 'wpuf_mc_lists']);
        await screens.openRoute('/settings?tab=integrations&sub=wpuf_mail_integrations');
        await screens.doOpenMailCard('mailchimp');
        await screens.validateNoMailLists();

        await screens.openRoute('/integrations/mailchimp');
        await screens.validateRoute(/^\/settings\?tab=integrations&sub=wpuf_mail_integrations/);

        await screens.doSetModule(mailchimp, false);
        await screens.openAdminPage('wpuf_mailchimp');
        await screens.validateRoute(/^\/modules/);
        await screens.openRoute('/integrations/mailchimp');
        await screens.validateRoute(/^\/modules/);
        await screens.openRoute('/settings?tab=integrations&sub=wpuf_mail_integrations');
        await screens.validateMailCards(['campaign_monitor', 'convertkit', 'getresponse']);

        await screens.doSetModule(mailchimp, true);
    });
});
