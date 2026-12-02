import { existsSync } from 'fs';
import { join } from 'path';
import { Browser, BrowserContext, Page, test, chromium } from '@playwright/test';
import { BasicLoginPage } from '../pages/basicLogin';
import { aiWp, AiFormBuilderPage } from '../pages/aiFormBuilder';
import { AdminScreensPage } from '../pages/adminScreens';
import { configureSpecFailFast } from '../utils/specFailFast';
import { Users, Urls } from '../utils/testData';

/**
 * User Directory (React admin setup + React frontend directory).
 *
 * @TestScenario : [User Directory]
 * @Test_UDV0001 : Admin creates a directory on the setup page; the list shows it with its shortcode
 * @Test_UDV0002 : A page with the directory shortcode lists members and its search answers
 * @Test_UDV0003 : The directory's Used on cell shows the page and opens the pages dialog
 * @Test_UDV0004 : With the module off the screen shows the "turned off" state card (Open Modules, UI switch); back on, the list returns
 * @Test_UDV0005 : Bulk: select all, Move to trash, Restore, Delete Permanently, each with its count toast
 */

const HAS_WP_CLI = !!(process.env.WPUF_E2E_WP_PATH || process.env.WPUF_E2E_WP_ENV_DIR || existsSync(join(process.cwd(), '.wp-env.json')));
const UD_MODULE = 'user-directory/userlisting.php';

let browser: Browser;
let context: BrowserContext;
let page: Page;
let screens: AdminScreensPage;
const title = `E2E Directory ${Date.now()}`;
let directoryId = '';
let pageId = '';
let modulesBefore = '';

test.beforeAll(async () => {
    browser = await chromium.launch({ headless: ! process.env.HEADED });
    context = await browser.newContext({ ignoreHTTPSErrors: true });
    page = await context.newPage();
    screens = new AdminScreensPage(page);
    await new BasicLoginPage(page).basicLogin(Users.adminUsername, Users.adminPassword);

    // With Pro active the directory is Pro's module, and the setup project (LS0022)
    // leaves it off: turn it on for this spec, put the module list back afterwards.
    if (HAS_WP_CLI && new AiFormBuilderPage(page).proActive()) {
        try {
            modulesBefore = aiWp(['option', 'get', 'wpuf_pro_active_modules', '--format=json']).trim();
        } catch {
            modulesBefore = '[]';
        }
        const active: string[] = JSON.parse(modulesBefore || '[]');
        aiWp(['option', 'update', 'wpuf_pro_active_modules', JSON.stringify([...new Set([...active, UD_MODULE])]), '--format=json']);
    }
});

test.afterAll(async () => {
    if (HAS_WP_CLI) {
        [pageId, directoryId].filter(Boolean).forEach((id) => aiWp(['post', 'delete', id, '--force']));
        if (modulesBefore) {
            aiWp(['option', 'update', 'wpuf_pro_active_modules', modulesBefore, '--format=json']);
        }
    }
    await browser.close();
});

test.describe('User Directory', () => {
    // Tests share state (ids, titles): a failure skips the rest instead of a
    // fresh worker re-running the file setup with new values.
    configureSpecFailFast();
    test('UDV0001 : admin creates a directory', { tag: ['@Lite', '@Test_UDV0001'] }, async () => {
        directoryId = await screens.doCreateDirectory(title);

        await screens.openRoute('/user-directories');
        await screens.validateDirectoryRow(title);
    });

    test('UDV0002 : the shortcode page lists members', { tag: ['@Lite', '@Test_UDV0002'] }, async () => {
        test.skip(!HAS_WP_CLI || !directoryId, 'needs WP-CLI and UDV0001');
        pageId = aiWp(['post', 'create', '--post_type=page', '--post_status=publish', `--post_title=${title} page`, `--post_content=[wpuf_user_listing id="${directoryId}"]`, '--porcelain']).trim().split('\n').pop() || '';

        await page.goto(`${Urls.baseUrl}/?page_id=${pageId}`);
        await screens.validateFrontDirectory(1);
        await screens.doSearchFrontDirectory(Users.adminUsername);
        await screens.validateFrontDirectory(1);
    });

    test('UDV0003 : Used on shows the page', { tag: ['@Lite', '@Test_UDV0003'] }, async () => {
        test.skip(!pageId, 'needs UDV0002');

        await screens.openRoute('/user-directories');
        await screens.doOpenUsedOn(title);
        await screens.validateUsedOnDialog(1);
    });

    test('UDV0004 : module off shows the state card', { tag: ['@Pro', '@Test_UDV0004'] }, async () => {
        test.skip(!new AiFormBuilderPage(page).proActive(), 'the module toggle is Pro');

        await screens.openRoute('/modules');
        await screens.doSetModule(UD_MODULE, false);
        try {
            await screens.openRoute('/user-directories');
            await screens.validateStateCard('User Directory is turned off', 'Open Modules');
            await screens.doStateCardAction('Open Modules');
            await screens.validateRoute(/^\/modules/);
        } finally {
            await screens.doSetModule(UD_MODULE, true);
        }

        await screens.openRoute('/user-directories');
        await screens.validateDirectoryRow(title);
    });

    test('UDV0005 : bulk trash, restore and delete', { tag: ['@Lite', '@Test_UDV0005'] }, async () => {
        test.skip(!HAS_WP_CLI, 'needs WP-CLI on the site');
        const prefix = `E2E Bulk ${Date.now()}`;
        const made = [`${prefix} A`, `${prefix} B`].map((name) => aiWp(['eval', `echo wpuf()->platform()->get( \\WeDevs\\Wpuf\\Platform\\Stores\\UserDirectoryStore::class )->create( '${name}', wpuf()->platform()->get( \\WeDevs\\Wpuf\\Platform\\UserDirectory\\DirectoryService::class )->defaults() );`], true).trim().split('\n').pop());
        test.expect(made.every(Boolean)).toBeTruthy();

        await screens.openRoute(`/user-directories?search=${encodeURIComponent(prefix)}`);
        await screens.doBulk('Move to trash', 'Move to Trash', '2 directories moved to the trash.');
        await screens.openRoute(`/user-directories?status=trash&search=${encodeURIComponent(prefix)}`);
        await screens.doBulk('Restore', '', '2 directories restored.');
        await screens.openRoute(`/user-directories?search=${encodeURIComponent(prefix)}`);
        await screens.doBulk('Move to trash', 'Move to Trash', '2 directories moved to the trash.');
        await screens.openRoute(`/user-directories?status=trash&search=${encodeURIComponent(prefix)}`);
        await screens.doBulk('Delete Permanently', 'Delete Permanently', '2 directories deleted.');
        await screens.validateNoDirectoryRows();
    });
});
