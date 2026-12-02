import { Browser, BrowserContext, Page, chromium, expect, test } from '@playwright/test';
import { BasicLoginPage } from '../pages/basicLogin';
import { UiSwitchPage } from '../pages/uiSwitch';
import { WpufApi } from '../pages/api/WpufApi';
import { aiWp, AiFormBuilderPage } from '../pages/aiFormBuilder';
import { configureSpecFailFast } from '../utils/specFailFast';
import { createAdminAppPassword } from '../utils/wpEnvCli';
import { Urls, Users } from '../utils/testData';

/**
 * Old vs new with the site-wide UI switch (ADR 0010, `wpuf_general[admin_ui]`).
 * The classic UI is a frozen copy of develop, admin and frontend together.
 *
 * @TestScenario : [UI switch: classic and new]
 * @Test_UIS0001 : The new UI footer switches the whole site to the classic screens
 * @Test_UIS0002 : Every switchable screen opens its classic page without errors
 * @Test_UIS0003 : A classic site renders the classic post form on the frontend
 * @Test_UIS0004 : An untouched classic builder save keeps the form's fields
 * @Test_UIS0005 : An untouched classic Settings save keeps the stored settings
 * @Test_UIS0006 : "Try the new design" switches the site back to the new UI
 * @Test_UIS0007 : A new site renders the same post form through React
 */

// Ui_Switch::screens(): menu slug of every screen with a classic version.
const FREE_SCREENS = [ 'wpuf-post-forms', 'wpuf-settings', 'wpuf_tools', 'wpuf_transaction', 'wpuf_subscription', 'wpuf_subscribers' ];
const PRO_SCREENS = [ 'wpuf-profile-forms', 'wpuf_userlisting' ];
const OPTIONS = [ 'wpuf_general', 'wpuf_frontend_posting', 'wpuf_dashboard', 'wpuf_my_account', 'wpuf_profile', 'wpuf_payment', 'wpuf_mails', 'wpuf_privacy' ];

let browser: Browser;
let context: BrowserContext;
let page: Page;
let ui: UiSwitchPage;
let api: WpufApi;
let formId = 0;
let pageId = '';
let pageUrl = '';
let proActive = false;
let modulesBefore = '';
const UD_MODULE = 'user-directory/userlisting.php';

/** The JSON a `wp eval` printed (wp-env adds status lines around it). */
function evalJson( php: string ): unknown {
    const out = aiWp( [ 'eval', php ] );
    const line = out.split( '\n' ).map( ( row ) => row.trim() ).find( ( row ) => row.startsWith( '[' ) || row.startsWith( '{' ) || row.startsWith( '"' ) ) || 'null';

    return JSON.parse( line.replace( /✔.*$/, '' ).trim() );
}

/** The form's fields as stored (wpuf_input children by menu order). */
const storedFields = () => evalJson( `echo wp_json_encode( array_map( fn( $c ) => [ $c->menu_order, maybe_unserialize( $c->post_content ) ], array_values( get_children( [ 'post_parent' => ${ formId }, 'post_type' => 'wpuf_input', 'numberposts' => -1, 'orderby' => 'menu_order', 'order' => 'ASC' ] ) ) ) );` );

/** The stored settings options. */
const storedOptions = () => evalJson( `echo wp_json_encode( array_map( 'get_option', ${ JSON.stringify( OPTIONS ).replace( /"/g, "'" ) } ) );` );

const siteUi = () => evalJson( `echo wp_json_encode( ( (array) get_option( 'wpuf_general', [] ) )['admin_ui'] ?? '' );` );

configureSpecFailFast();

test.beforeAll( async () => {
    browser = await chromium.launch( { headless: ! process.env.HEADED } );
    context = await browser.newContext( { ignoreHTTPSErrors: true, viewport: { width: 1400, height: 900 } } );
    page = await context.newPage();
    ui = new UiSwitchPage( page );
    api = await WpufApi.create( createAdminAppPassword() );

    // The suite runs the new UI (alphaSetupTest pins it); start from there.
    aiWp( [ 'option', 'patch', 'update', 'wpuf_general', 'admin_ui', 'new' ] );
    proActive = new AiFormBuilderPage( page ).proActive();

    // The classic User Directories page exists only while Pro's module is on (an
    // earlier spec may leave it off): turn it on, put the module list back afterwards.
    if ( proActive ) {
        try {
            modulesBefore = aiWp( [ 'option', 'get', 'wpuf_pro_active_modules', '--format=json' ] ).trim();
        } catch {
            modulesBefore = '[]';
        }

        const active: string[] = JSON.parse( modulesBefore || '[]' );
        aiWp( [ 'option', 'update', 'wpuf_pro_active_modules', JSON.stringify( [ ...new Set( [ ...active, UD_MODULE ] ) ] ), '--format=json' ] );
    }

    const created = await api.post( '/admin/forms', { type: 'wpuf_forms', template: 'post_form_template_post' } );
    expect( created.ok(), 'creating the post form failed' ).toBe( true );
    formId = Number( ( await created.json() ).data.id );

    pageId = aiWp( [ 'post', 'create', '--post_type=page', '--post_status=publish', `--post_title=UI Switch ${ formId }`, `--post_content=[wpuf_form id="${ formId }"]`, '--porcelain' ] ).trim().split( '\n' ).pop() || '';
    pageUrl = `${ Urls.baseUrl }/?page_id=${ pageId }`;

    await new BasicLoginPage( page ).basicLogin( Users.adminUsername, Users.adminPassword );
} );

test.afterAll( async () => {
    // Later specs expect the new UI, whatever happened here.
    aiWp( [ 'option', 'patch', 'update', 'wpuf_general', 'admin_ui', 'new' ] );

    if ( modulesBefore ) {
        aiWp( [ 'option', 'update', 'wpuf_pro_active_modules', modulesBefore, '--format=json' ] );
    }

    if ( pageId ) {
        aiWp( [ 'post', 'delete', pageId, '--force' ] );
    }

    if ( formId ) {
        await api.deleteForm( formId );
    }

    await api?.dispose();
    await browser?.close();
} );

test.describe( 'UI switch: classic and new', () => {
    test( 'UIS0001 : The new UI footer switches the whole site to the classic screens', { tag: [ '@Lite', '@Test_UIS0001' ] }, async () => {
        await ui.openAdminPage( 'wpuf-post-forms' );
        await ui.doSwitchToClassic();

        expect( siteUi() ).toBe( 'classic' );
        await ui.validateClassicScreen( 'wpuf-post-forms' );
    } );

    test( 'UIS0002 : Every switchable screen opens its classic page without errors', { tag: [ '@Lite', '@Test_UIS0002' ] }, async () => {
        for ( const slug of [ ...FREE_SCREENS, ...( proActive ? PRO_SCREENS : [] ) ] ) {
            ui.resetProblems();
            await ui.openAdminPage( slug );
            await ui.validateClassicScreen( slug );
            ui.validateNoProblems( slug );
        }
    } );

    test( 'UIS0003 : A classic site renders the classic post form on the frontend', { tag: [ '@Lite', '@Test_UIS0003' ] }, async () => {
        ui.resetProblems();
        await ui.validateFrontendForm( pageUrl, 'classic' );
        ui.validateNoProblems( 'the classic post form page' );
    } );

    test( 'UIS0004 : An untouched classic builder save keeps the form fields', { tag: [ '@Lite', '@Test_UIS0004' ] }, async () => {
        const before = storedFields();

        ui.resetProblems();
        await ui.doSaveClassicBuilder( 'wpuf-post-forms', formId );

        // Develop's builder writes its own defaults on save (field_icon, show_icon,
        // id ... and the form settings), as on develop: no field may be lost or
        // reordered and every stored value has to come back the same.
        const after = storedFields() as unknown[];
        expect( after ).toHaveLength( ( before as unknown[] ).length );
        expect( after ).toMatchObject( before as unknown[] );
        ui.validateNoProblems( 'the classic builder' );
    } );

    test( 'UIS0005 : An untouched classic Settings save keeps the stored settings', { tag: [ '@Lite', '@Test_UIS0005' ] }, async () => {
        const before = storedOptions();

        await ui.doSaveClassicSettings();

        expect( storedOptions() ).toEqual( before );
    } );

    test( 'UIS0006 : "Try the new design" switches the site back to the new UI', { tag: [ '@Lite', '@Test_UIS0006' ] }, async () => {
        await ui.openAdminPage( 'wpuf_tools' );
        await ui.doSwitchToNew();

        expect( siteUi() ).toBe( 'new' );
        await ui.openAdminPage( 'wpuf-post-forms' );
        await expect( page ).toHaveURL( /page=wp-user-frontend#\/post-forms/ );
    } );

    test( 'UIS0007 : A new site renders the same post form through React', { tag: [ '@Lite', '@Test_UIS0007' ] }, async () => {
        ui.resetProblems();
        await ui.validateFrontendForm( pageUrl, 'new' );
        ui.validateNoProblems( 'the React post form page' );
    } );
} );
