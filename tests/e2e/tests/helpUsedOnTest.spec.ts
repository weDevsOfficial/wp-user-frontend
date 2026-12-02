import { existsSync } from 'fs';
import { join } from 'path';
import { Browser, BrowserContext, Page, test, chromium } from '@playwright/test';
import { BasicLoginPage } from '../pages/basicLogin';
import { aiWp, AiFormBuilderPage } from '../pages/aiFormBuilder';
import { AdminScreensPage } from '../pages/adminScreens';
import { configureSpecFailFast } from '../utils/specFailFast';
import { Users } from '../utils/testData';

/**
 * Help quick actions and the lists' "Used on" cell.
 *
 * @TestScenario : [Help and Used on]
 * @Test_HUO0001 : Each Help topic shows its quick actions; a quick action opens its screen
 * @Test_HUO0002 : A form on one page opens the "Pages showing" dialog (View and Edit with icons, Add to a new page)
 * @Test_HUO0003 : A form on no page offers "Add to a page" with its shortcode
 */

const HAS_WP_CLI = !!(process.env.WPUF_E2E_WP_PATH || process.env.WPUF_E2E_WP_ENV_DIR || existsSync(join(process.cwd(), '.wp-env.json')));

// Tiles every site has (Pro-only screens such as Coupons are left out of the check).
const TOPICS: Array<[string, string[]]> = [
    ['setup', ['Run the setup wizard', 'New post form', 'Registration forms', 'Login & Registration settings', 'Subscriptions', 'Posting settings', 'All settings', 'Modules']],
    ['frontend-posting', ['New post form', 'Build with AI', 'Post forms', 'Posting settings', 'Create a page']],
    ['frontend-dashboard', ['Dashboard settings', 'My Account settings', 'Create a page', 'Pages']],
    ['user-registration', ['Registration forms', 'Login & Registration settings', 'Create a page']],
    ['login-page', ['Login & Registration settings', 'My Account settings', 'Pages', 'Create a page']],
    ['profile-editing', ['Registration forms', 'My Account settings', 'Create a page']],
    ['subscription-payment', ['Subscriptions', 'Payment settings', 'Tax settings', 'Transactions']],
    ['content-restriction', ['Pages', 'Content filtering', 'Subscriptions']],
];

let browser: Browser;
let context: BrowserContext;
let page: Page;
let screens: AdminScreensPage;
const stamp = Date.now();
const onPage = `E2E Used On ${stamp}`;
const onNoPage = `E2E Not Used ${stamp}`;
const created: string[] = [];

/** Create a post and return its id. */
function createPost(args: string[]): string {
    const id = aiWp(['post', 'create', ...args, '--porcelain']).trim().split('\n').pop() || '';
    created.push(id);
    return id;
}

test.beforeAll(async () => {
    browser = await chromium.launch({ headless: ! process.env.HEADED });
    context = await browser.newContext({ ignoreHTTPSErrors: true });
    page = await context.newPage();
    screens = new AdminScreensPage(page);
    await new BasicLoginPage(page).basicLogin(Users.adminUsername, Users.adminPassword);
});

test.afterAll(async () => {
    if (HAS_WP_CLI && created.length) {
        aiWp(['post', 'delete', ...created, '--force']);
    }
    await browser.close();
});

test.describe('Help and Used on', () => {
    // Tests share state (ids, titles): a failure skips the rest instead of a
    // fresh worker re-running the file setup with new values.
    configureSpecFailFast();
    test('HUO0001 : Help topics carry quick actions that open their screen', { tag: ['@Lite', '@Test_HUO0001'] }, async () => {
        await screens.openRoute('/help?topic=setup');

        for (const [topic, labels] of TOPICS) {
            await screens.doOpenHelpTopic(topic);
            await screens.validateHelpQuickActions(labels);
        }

        // A tile shows only when its route exists: /registration-forms/new is Pro's.
        if (new AiFormBuilderPage(page).proActive()) {
            await screens.doOpenHelpTopic('user-registration');
            await screens.validateHelpQuickActions(['New registration form']);
        }

        await screens.doOpenHelpTopic('subscription-payment');
        await screens.doHelpQuickAction('Transactions');
        await screens.validateRoute(/^\/transactions/);
    });

    test('HUO0002 : one page opens the Used on dialog', { tag: ['@Lite', '@Test_HUO0002'] }, async () => {
        test.skip(!HAS_WP_CLI, 'needs WP-CLI on the site');
        const form = createPost(['--post_type=wpuf_forms', '--post_status=publish', `--post_title=${onPage}`]);
        createPost(['--post_type=page', '--post_status=publish', `--post_title=${onPage} page`, `--post_content=[wpuf_form id="${form}"]`]);

        await screens.openRoute('/post-forms');
        await screens.doOpenUsedOn(onPage);
        await screens.validateUsedOnDialog(1);
    });

    test('HUO0003 : no page offers Add to a page', { tag: ['@Lite', '@Test_HUO0003'] }, async () => {
        test.skip(!HAS_WP_CLI, 'needs WP-CLI on the site');
        const form = createPost(['--post_type=wpuf_forms', '--post_status=publish', `--post_title=${onNoPage}`]);

        await screens.openRoute('/post-forms');
        await screens.validateAddToPage(onNoPage, `[wpuf_form id=${form}]`);
    });
});
