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
 * @Test_UIS0006 : An untouched classic registration form builder save keeps its fields (Pro)
 * @Test_UIS0007 : An untouched classic subscription pack update keeps every stored pack value
 * @Test_UIS0008 : "Try the new design" switches the site back to the new UI
 * @Test_UIS0009 : A new site renders the same post form through React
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
let regFormId = 0;
let packId = 0;
const packTitle = `UI Switch Pack ${ Date.now() }`;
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

/** A form's fields as stored (wpuf_input children by menu order). */
const storedFields = ( id = formId ) => evalJson( `echo wp_json_encode( array_map( fn( $c ) => [ $c->menu_order, maybe_unserialize( $c->post_content ) ], array_values( get_children( [ 'post_parent' => ${ id }, 'post_type' => 'wpuf_input', 'numberposts' => -1, 'orderby' => 'menu_order', 'order' => 'ASC' ] ) ) ) );` );

/** A pack's title, description, status and meta, compared by value (a form posts strings). */
const storedPack = () => {
    const pack = evalJson( `$p = get_post( ${ packId } ); $m = []; foreach ( get_post_meta( ${ packId } ) as $k => $v ) { if ( '_edit_lock' !== $k && '_edit_last' !== $k ) { $m[ $k ] = maybe_unserialize( $v[0] ); } } echo wp_json_encode( [ 'title' => $p->post_title, 'content' => $p->post_content, 'status' => $p->post_status, 'meta' => $m ] );` );

    return JSON.parse( JSON.stringify( pack ), ( _key, value ) => ( 'number' === typeof value ? String( value ) : value ) );
};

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

    if ( proActive ) {
        const reg = await api.post( '/admin/forms', { type: 'wpuf_profile', template: 'simple_user_signup_template' } );
        expect( reg.ok(), 'creating the registration form failed' ).toBe( true );
        regFormId = Number( ( await reg.json() ).data.id );
    }

    // A pack with the fields develop's editor needs to list it.
    const pack = await api.post( '/wpuf_subscription', { subscription: { post_title: packTitle, post_content: 'Pack for the UI switch check', post_status: 'publish', meta_value: {
        _billing_amount: '5', _expiration_number: '30', _expiration_period: 'day', _post_type_name: { post: '10' },
        _enable_post_expiration: 'off', _recurring_pay: 'no', _trial_status: 'no',
    } } } );
    expect( pack.ok(), 'creating the pack failed' ).toBe( true );
    packId = Number( aiWp( [ 'post', 'list', '--post_type=wpuf_subscription', `--title=${ packTitle }`, '--field=ID' ] ).trim().split( '\n' ).pop() );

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

    if ( regFormId ) {
        await api.deleteForm( regFormId );
    }

    if ( packId ) {
        aiWp( [ 'post', 'delete', String( packId ), '--force' ] );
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

        // develop's form also stores defaults for fields missing so far (custom_css: ''):
        // every stored value stays, new keys may appear (settingsSwitchTest checks each section).
        expect( storedOptions() ).toMatchObject( before as Record<string, unknown> );
    } );

    test( 'UIS0006 : An untouched classic registration form builder save keeps its fields', { tag: [ '@Pro', '@Test_UIS0006' ] }, async () => {
        test.skip( ! proActive, 'Registration forms need WP User Frontend Pro' );
        const before = storedFields( regFormId ) as unknown[];

        ui.resetProblems();
        await ui.doSaveClassicBuilder( 'wpuf-profile-forms', regFormId );

        const after = storedFields( regFormId ) as unknown[];
        expect( after ).toHaveLength( before.length );
        expect( after ).toMatchObject( before );
        ui.validateNoProblems( 'the classic registration form builder' );
    } );

    test( 'UIS0007 : An untouched classic subscription pack update keeps every stored pack value', { tag: [ '@Lite', '@Test_UIS0007' ] }, async () => {
        const before = storedPack();

        ui.resetProblems();
        await ui.doUpdateClassicPack( packTitle, packId );

        // develop's editor writes its own defaults for unset fields: every stored value stays.
        expect( storedPack() ).toMatchObject( before );
        ui.validateNoProblems( 'the classic subscription editor' );
    } );

    test( 'UIS0008 : "Try the new design" switches the site back to the new UI', { tag: [ '@Lite', '@Test_UIS0008' ] }, async () => {
        await ui.openAdminPage( 'wpuf_tools' );
        await ui.doSwitchToNew();

        expect( siteUi() ).toBe( 'new' );
        await ui.openAdminPage( 'wpuf-post-forms' );
        await expect( page ).toHaveURL( /page=wp-user-frontend#\/post-forms/ );
    } );

    test( 'UIS0009 : A new site renders the same post form through React', { tag: [ '@Lite', '@Test_UIS0009' ] }, async () => {
        ui.resetProblems();
        await ui.validateFrontendForm( pageUrl, 'new' );
        ui.validateNoProblems( 'the React post form page' );
    } );
} );
