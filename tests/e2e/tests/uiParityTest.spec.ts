import { Browser, BrowserContext, Page, chromium, expect, test } from '@playwright/test';
import { BasicLoginPage } from '../pages/basicLogin';
import { UiParityPage } from '../pages/uiParity';
import { aiWp, AiFormBuilderPage } from '../pages/aiFormBuilder';
import { configureSpecFailFast } from '../utils/specFailFast';
import { Urls, Users } from '../utils/testData';

/**
 * Old vs new for the 4.3.16 / 4.2.21 work that ships inside 5.0.0: every case runs on
 * the classic UI and on the new UI (site-wide switch `wpuf_general[admin_ui]`) and
 * checks what is saved or measured, so both UIs have to give the same result.
 *
 * @TestScenario : [UI parity: classic and new]
 * @Test_UIP0001 : The transactions list shows the Subtotal column with the stored subtotal
 * @Test_UIP0002 : Tools > Uninstall Settings saves the ticked switches and clears them again
 * @Test_UIP0003 : Radio options set to a block list stack on the frontend form (inline = one row)
 * @Test_UIP0004 : Dropdown options with numeric values keep their stored order on the frontend form
 * @Test_UIP0005 : The builder lays out option columns and centres a section title as stored
 * @Test_UIP0006 : The pay page shows "Tax <rate>" with the tax amount (Pro tax)
 * @Test_UIP0007 : A profile save keeps the member's User Directory tags (Pro User Directory)
 * @Test_UIP0008 : The account Security tab starts authenticator setup (2FA)
 */

const UIS: Array<'classic' | 'new'> = [ 'classic', 'new' ];
const UD_MODULE = 'user-directory/userlisting.php';
const SECTION_TITLE = 'Parity Section';

let browser: Browser;
let context: BrowserContext;
let page: Page;
let ui: UiParityPage;
let proActive = false;
const created: { posts: number[]; terms: number[]; tx: number[] } = { posts: [], terms: [], tx: [] };
const restore: Array<[ string, string ]> = [];

/** The JSON a `wp eval` printed (wp-env adds status lines around it). */
/** Run PHP and parse its JSON; `loadPlugins` when it needs WPUF's code (its taxonomies, helpers). */
function evalJson( php: string, loadPlugins = false ): unknown {
    const out = aiWp( [ 'eval', php ], loadPlugins );
    const line = out.split( '\n' ).map( ( row ) => row.trim() ).find( ( row ) => /^[\[{"0-9tfn]/.test( row ) ) || 'null';

    return JSON.parse( line.replace( /✔.*$/, '' ).trim() );
}

/** Keep an option's current value (or its absence) to put back in afterAll. */
function keepOption( name: string ): void {
    restore.push( [ name, String( evalJson( `echo wp_json_encode( wp_json_encode( get_option( '${ name }', '__absent__' ) ) );` ) ) ] );
}

const setUi = ( value: 'classic' | 'new' ) => aiWp( [ 'option', 'patch', 'update', 'wpuf_general', 'admin_ui', value ] );

/** A post form with the given fields (wpuf_input children) and a page that shows it. */
function makeForm( type: 'wpuf_forms' | 'wpuf_profile', title: string, fields: unknown[], settings: Record<string, unknown>, shortcode: ( id: number ) => string ): { formId: number; url: string } {
    const php = `$id = wp_insert_post( [ 'post_type' => '${ type }', 'post_title' => ${ JSON.stringify( title ) }, 'post_status' => 'publish' ] );
        foreach ( json_decode( ${ JSON.stringify( JSON.stringify( fields ) ) }, true ) as $i => $f ) { wp_insert_post( [ 'post_type' => 'wpuf_input', 'post_parent' => $id, 'post_status' => 'publish', 'menu_order' => $i, 'post_content' => maybe_serialize( $f ) ] ); }
        update_post_meta( $id, 'wpuf_form_settings', json_decode( ${ JSON.stringify( JSON.stringify( settings ) ) }, true ) );
        update_post_meta( $id, 'wpuf_form_version', get_option( 'wpuf_version' ) ); // plugins are skipped here, so no WPUF_VERSION
        echo $id;`;
    const formId = Number( evalJson( php ) );
    const pageId = Number( evalJson( `echo wp_insert_post( [ 'post_type' => 'page', 'post_title' => ${ JSON.stringify( title + ' page' ) }, 'post_status' => 'publish', 'post_content' => ${ JSON.stringify( shortcode( formId ) ) } ] );` ) );
    created.posts.push( formId, pageId );

    return { formId, url: `${ Urls.baseUrl }/?page_id=${ pageId }` };
}

const base = { required: 'no', help: '', css: '', placeholder: '', default: '', size: 40, width: 'large', wpuf_cond: { condition_status: 'no' } };

configureSpecFailFast();

test.beforeAll( async () => {
    browser = await chromium.launch( { headless: ! process.env.HEADED } );
    context = await browser.newContext( { ignoreHTTPSErrors: true, viewport: { width: 1400, height: 900 } } );
    page = await context.newPage();
    ui = new UiParityPage( page );
    proActive = new AiFormBuilderPage( page ).proActive();

    for ( const name of [ 'wpuf_general', 'wpuf_uninstall', 'wpuf_payment', 'wpuf_payment_tax', 'wpuf_2fa', 'wpuf_pro_active_modules' ] ) {
        keepOption( name );
    }

    await new BasicLoginPage( page ).basicLogin( Users.adminUsername, Users.adminPassword );
} );

test.afterAll( async () => {
    for ( const [ name, json ] of restore ) {
        aiWp( [ 'eval', `$v = json_decode( ${ JSON.stringify( json ) }, true ); if ( '__absent__' === $v ) { delete_option( '${ name }' ); } else { update_option( '${ name }', $v ); }` ] );
    }

    for ( const id of created.posts ) {
        aiWp( [ 'post', 'delete', String( id ), '--force' ] );
    }

    if ( created.terms.length ) {
        aiWp( [ 'eval', `foreach ( ${ JSON.stringify( created.terms ).replace( /^\[/, '[' ) } as $t ) { wp_delete_term( $t, 'wpuf_user_tag' ); } delete_user_meta( get_user_by( 'login', ${ JSON.stringify( Users.adminUsername ) } )->ID, 'wpuf_user_tags_visibility' );` ], true );
    }

    if ( created.tx.length ) {
        aiWp( [ 'eval', `global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}wpuf_transaction WHERE id IN (${ created.tx.join( ',' ) })" );` ] );
    }

    aiWp( [ 'eval', `global $wpdb; $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key LIKE '_wpuf_2fa%'", get_user_by( 'login', ${ JSON.stringify( Users.adminUsername ) } )->ID ) );` ] );

    await browser?.close();
} );

test.describe( 'UI parity: classic and new', () => {
    test( 'UIP0001 : The transactions list shows the Subtotal column with the stored subtotal', { tag: [ '@Lite', '@Test_UIP0001' ] }, async () => {
        const id = Number( evalJson( `global $wpdb; $wpdb->insert( $wpdb->prefix . 'wpuf_transaction', [ 'user_id' => get_user_by( 'login', ${ JSON.stringify( Users.adminUsername ) } )->ID, 'status' => 'completed', 'subtotal' => '123.45', 'discount' => '0', 'tax' => '0', 'cost' => '123.45', 'payment_type' => 'bank', 'transaction_id' => 'UIP-1', 'created' => current_time( 'mysql' ) ] ); echo $wpdb->insert_id;` ) );
        created.tx.push( id );

        for ( const mode of UIS ) {
            setUi( mode );
            await test.step( mode, () => ui.validateSubtotalColumn( '123.45' ) );
        }
    } );

    test( 'UIP0002 : Tools > Uninstall Settings saves the ticked switches and clears them again', { tag: [ '@Lite', '@Test_UIP0002' ] }, async () => {
        const stored = () => evalJson( `echo wp_json_encode( (array) get_option( 'wpuf_uninstall', [] ) );` );

        for ( const mode of UIS ) {
            setUi( mode );
            await test.step( `${ mode }: tick`, async () => {
                await ui.doSaveUninstall( [ 'settings', 'pages' ] );
                expect( stored() ).toEqual( { delete_settings: 'on', delete_pages: 'on' } );
            } );
            await test.step( `${ mode }: clear`, async () => {
                await ui.doSaveUninstall( [] );
                expect( stored() ).toEqual( [] );
            } );
        }
    } );

    test( 'UIP0003 : Radio options set to a block list stack on the frontend form', { tag: [ '@Lite', '@Test_UIP0003' ] }, async () => {
        const radio = ( name: string, label: string, inline: string ) => ( { ...base, input_type: 'radio', template: 'radio_field', label, name, is_meta: 'yes', inline, options: { a: 'A', b: 'B', c: 'C' }, selected: '' } );
        const { url } = makeForm( 'wpuf_forms', 'UIP choices', [
            { ...base, input_type: 'text', template: 'post_title', label: 'Title', name: 'post_title', is_meta: 'no' },
            radio( 'uip_block', 'Block list', 'no' ),
            radio( 'uip_inline', 'Inline list', 'yes' ),
        ], { post_type: 'post', post_status: 'pending', submit_text: 'Submit' }, ( id ) => `[wpuf_form id="${ id }"]` );

        for ( const mode of UIS ) {
            setUi( mode );
            await test.step( mode, async () => {
                await ui.openUrl( url );
                expect( await ui.readChoiceGrid( 'Block list' ) ).toEqual( { count: 3, columns: 1, rows: 3 } );
                expect( await ui.readChoiceGrid( 'Inline list' ) ).toEqual( { count: 3, columns: 3, rows: 1 } );
            } );
        }
    } );

    test( 'UIP0004 : Dropdown options with numeric values keep their stored order', { tag: [ '@Lite', '@Test_UIP0004' ] }, async () => {
        // A JSON object with numeric keys is re-sorted by key in JavaScript: the order must survive.
        const { url, formId } = makeForm( 'wpuf_forms', 'UIP order', [
            { ...base, input_type: 'text', template: 'post_title', label: 'Title', name: 'post_title', is_meta: 'no' },
            { ...base, input_type: 'select', template: 'dropdown_field', label: 'Year', name: 'uip_year', is_meta: 'yes', first: '- Select -', options: { 2026: '2026', 2025: '2025', 2024: '2024', 10: 'Ten' }, selected: '' },
        ], { post_type: 'post', post_status: 'pending', submit_text: 'Submit' }, ( id ) => `[wpuf_form id="${ id }"]` );
        // A JS object literal puts integer keys in ascending order itself, so store the options from PHP.
        evalJson( `foreach ( get_posts( [ 'post_type' => 'wpuf_input', 'post_parent' => ${ formId }, 'post_status' => 'any', 'numberposts' => -1 ] ) as $p ) { $f = maybe_unserialize( $p->post_content ); if ( 'uip_year' === $f['name'] ) { $f['options'] = [ '2026' => '2026', '2025' => '2025', '2024' => '2024', '10' => 'Ten' ]; wp_update_post( [ 'ID' => $p->ID, 'post_content' => maybe_serialize( $f ) ] ); } } echo 1;` );

        for ( const mode of UIS ) {
            setUi( mode );
            await test.step( mode, async () => {
                await ui.openUrl( url );
                expect( await ui.readDropdownOrder( 'Year' ) ).toEqual( [ '2026', '2025', '2024', 'Ten' ] );
            } );
        }
    } );

    test( 'UIP0005 : The builder lays out option columns and centres a section title as stored', { tag: [ '@Lite', '@Test_UIP0005' ] }, async () => {
        const { formId } = makeForm( 'wpuf_forms', 'UIP builder', [
            { ...base, input_type: 'text', template: 'post_title', label: 'Title', name: 'post_title', is_meta: 'no' },
            { ...base, input_type: 'radio', template: 'radio_field', label: 'Columns radio', name: 'uip_cols', is_meta: 'yes', inline: 'no', columns: '3', options: { a: 'A', b: 'B', c: 'C', d: 'D', e: 'E' }, selected: '' },
            { ...base, input_type: 'section_break', template: 'section_break', label: SECTION_TITLE, name: 'uip_section', is_meta: 'no', description: '', title_alignment: 'center' },
        ], { post_type: 'post', post_status: 'pending', submit_text: 'Submit' }, ( id ) => `[wpuf_form id="${ id }"]` );

        for ( const mode of UIS ) {
            setUi( mode );
            await test.step( mode, async () => {
                const layout = await ui.readBuilderLayout( formId, 'Columns radio', SECTION_TITLE );
                expect( layout.grid ).toEqual( { count: 5, columns: 3, rows: 2 } );
                expect( layout.align ).toBe( 'center' );
            } );
        }
    } );

    test( 'UIP0006 : The pay page shows the tax rate and the tax amount', { tag: [ '@Pro', '@Test_UIP0006' ] }, async () => {
        test.skip( ! proActive, 'Tax is WP User Frontend Pro' );

        const packId = Number( evalJson( `$id = wp_insert_post( [ 'post_type' => 'wpuf_subscription', 'post_title' => 'UIP tax pack', 'post_status' => 'publish' ] );
            foreach ( [ '_billing_amount' => '20', '_expiration_number' => '30', '_expiration_period' => 'day', '_recurring_pay' => 'no', '_trial_status' => 'no', '_post_type_name' => [ 'post' => '5' ] ] as $k => $v ) { update_post_meta( $id, $k, $v ); }
            echo $id;` ) );
        created.posts.push( packId );
        aiWp( [ 'option', 'update', 'wpuf_payment_tax', JSON.stringify( { enable_tax: 'on', fallback_tax_rate: '10' } ), '--format=json' ] );
        aiWp( [ 'eval', `$p = (array) get_option( 'wpuf_payment', [] ); $p['active_gateways'] = [ 'bank' => 'bank' ]; update_option( 'wpuf_payment', $p );` ] );
        const payUrl = String( evalJson( `echo wp_json_encode( add_query_arg( [ 'action' => 'wpuf_pay', 'type' => 'pack', 'pack_id' => ${ packId } ], get_permalink( ( (array) get_option( 'wpuf_payment', [] ) )['payment_page'] ?? 0 ) ) );` ) );

        for ( const mode of UIS ) {
            setUi( mode );
            await test.step( mode, () => ui.validateTaxRow( payUrl, '10%', '2.00' ) );
        }
    } );

    test( 'UIP0007 : A profile save keeps the member\'s User Directory tags', { tag: [ '@Pro', '@Test_UIP0007' ] }, async () => {
        test.skip( ! proActive, 'Member tags are WP User Frontend Pro (User Directory)' );

        const active: string[] = JSON.parse( aiWp( [ 'option', 'get', 'wpuf_pro_active_modules', '--format=json' ] ).trim() || '[]' );
        aiWp( [ 'option', 'update', 'wpuf_pro_active_modules', JSON.stringify( [ ...new Set( [ ...active, UD_MODULE ] ) ] ), '--format=json' ] );

        const ids = evalJson( `$g = wp_insert_term( 'UIP Skills ' . wp_rand(), 'wpuf_user_tag' ); $t = wp_insert_term( 'UIP PHP ' . wp_rand(), 'wpuf_user_tag', [ 'parent' => $g['term_id'] ] ); echo wp_json_encode( [ $g['term_id'], $t['term_id'] ] );`, true ) as number[];
        created.terms.push( ids[ 1 ], ids[ 0 ] );
        const { url } = makeForm( 'wpuf_profile', 'UIP tags', [
            { ...base, required: 'yes', input_type: 'email', template: 'user_email', label: 'Email', name: 'user_email', is_meta: 'no' },
            { ...base, input_type: 'user_tags_field', template: 'user_tags_field', label: 'Skills', name: 'uip_skills', is_meta: 'no', tag_group: ids[ 0 ], max_pick: 3, tag_visibility: 'everyone' },
        ], { role: 'subscriber', submit_text: 'Register', update_text: 'Update', update_message: 'Saved', profile_redirect_to: 'same' }, ( id ) => `[wpuf_profile type="profile" id="${ id }"]` );
        const userTags = () => evalJson( `echo wp_json_encode( wp_get_object_terms( get_user_by( 'login', ${ JSON.stringify( Users.adminUsername ) } )->ID, 'wpuf_user_tag', [ 'fields' => 'ids' ] ) );`, true ) as number[];

        for ( const mode of UIS ) {
            setUi( mode );
            aiWp( [ 'eval', `wp_set_object_terms( get_user_by( 'login', ${ JSON.stringify( Users.adminUsername ) } )->ID, [ ${ ids[ 1 ] } ], 'wpuf_user_tag' );` ], true );
            await test.step( mode, async () => {
                await ui.doSaveProfileUnchanged( url );
                expect( userTags() ).toEqual( [ ids[ 1 ] ] );
            } );
        }
    } );

    test( 'UIP0008 : The account Security tab starts authenticator setup', { tag: [ '@Lite', '@Test_UIP0008' ] }, async () => {
        aiWp( [ 'option', 'update', 'wpuf_2fa', JSON.stringify( { enable_2fa: 'on', active_2fa_methods: { totp: 'totp' } } ), '--format=json' ] );
        const accountUrl = String( evalJson( `echo wp_json_encode( get_permalink( ( (array) get_option( 'wpuf_my_account', [] ) )['account_page'] ?? 0 ) );` ) );

        for ( const mode of UIS ) {
            setUi( mode );
            await test.step( mode, () => ui.doStartTwoFactorSetup( accountUrl ) );
        }
    } );
} );
