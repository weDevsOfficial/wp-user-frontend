import { Browser, BrowserContext, Page, chromium, expect, test } from '@playwright/test';
import { BasicLoginPage } from '../pages/basicLogin';
import { UdParityPage, type Ui } from '../pages/udParity';
import { aiWp, AiFormBuilderPage } from '../pages/aiFormBuilder';
import { Selectors } from '../pages/selectors';
import { configureSpecFailFast } from '../utils/specFailFast';
import { Users } from '../utils/testData';

/**
 * The User Directory browse features ported to the new UI, checked on both UIs:
 * classic (Pro's PHP shortcode directory) and new (free's React directory), with
 * the same URL parameters. Every case seeds its own members, forms, tags and
 * directories, and is judged by what the page shows or the markup holds.
 *
 * @TestScenario : [User Directory: classic and new]
 * @Test_UDP0001 : "Only me" phone and address are hidden from another member (card, table, profile, search) and shown to the owner and an admin
 * @Test_UDP0002 : The A-Z index lists only members whose index-by name starts with the letter; letters with nobody are disabled
 * @Test_UDP0003 : Facets from the URL (facets[f], facets[f][]) and the directory's pre-filters narrow the list; a pre-filter cannot be undone from the URL
 * @Test_UDP0004 : ?wpuf_tag filters with a banner and Clear; the profile shows approved tags only, none when the directory hides them or limits them to logged-in viewers
 * @Test_UDP0005 : Show Email / Show Phone off keep the email and phone off list cards and table cells
 * @Test_UDP0006 : The filter's Copy link control shows only when the directory allows it
 * @Test_UDP0007 : New UI setup screen saves the A-Z, linked form (profile and post form), visitor filter, pre-filter, copy link, open panel and member tag settings
 */

const UIS: Ui[] = [ 'classic', 'new' ];
const UD_MODULE = 'user-directory/userlisting.php';
const PASS = 'UdpPass!2026';

let browser: Browser;
let context: BrowserContext;
let page: Page;
let ud: UdParityPage;
let proActive = false;
const created: { users: number[]; posts: number[]; terms: number[]; roles: string[] } = { users: [], posts: [], terms: [], roles: [] };
const restore: Array<[ string, string ]> = [];
const viewers: BrowserContext[] = [];

/** Run PHP and parse the JSON it prints after `UDP_JSON`; `loadPlugins` when it needs WPUF's code. */
function evalJson( php: string, loadPlugins = false ): any { // eslint-disable-line @typescript-eslint/no-explicit-any
    const out = aiWp( [ 'eval', php ], loadPlugins );
    const match = out.match( /UDP_JSON(.*?)(✔|$)/m );

    if ( ! match ) {
        throw new Error( `no JSON in wp eval output: ${ out.slice( -500 ) }` );
    }

    return JSON.parse( match[ 1 ].trim() );
}

/** Keep an option's current value (or its absence) to put back in afterAll. */
function keepOption( name: string ): void {
    restore.push( [ name, String( evalJson( `echo 'UDP_JSON' . wp_json_encode( wp_json_encode( get_option( '${ name }', '__absent__' ) ) );` ) ) ] );
}

const setUi = ( value: Ui ) => aiWp( [ 'option', 'patch', 'update', 'wpuf_general', 'admin_ui', value ] );

/**
 * Seed with plugins loaded. The PHP gets `$role` (a fresh role for this case's
 * members), `$user( login, display, meta, last )`, `$form( type, title, fields )`
 * and `$dir( title, settings )`; it sets `$out`. Everything made is cleaned in afterAll.
 */
function seed( php: string ): any { // eslint-disable-line @typescript-eslint/no-explicit-any
    const result = evalJson( `$ids = [ 'users' => [], 'posts' => [] ]; $r = wp_rand( 1000, 9999 );
        $role = 'udp_' . $r; add_role( $role, $role, [ 'read' => true ] );
        $user = function ( $login, $display, $meta = [], $last = '' ) use ( &$ids, $role, $r ) {
            $id = wp_insert_user( [ 'user_login' => $login . $r, 'user_pass' => '${ PASS }', 'user_email' => $login . $r . '@example.test', 'display_name' => $display . ' ' . $r, 'last_name' => $last, 'role' => 'subscriber' ] );
            ( new WP_User( $id ) )->add_role( $role );
            foreach ( $meta as $k => $v ) { update_user_meta( $id, $k, $v ); }
            $ids['users'][] = $id;
            return [ 'id' => $id, 'login' => $login . $r, 'name' => $display . ' ' . $r, 'email' => $login . $r . '@example.test' ];
        };
        $form = function ( $type, $title, $fields ) use ( &$ids ) {
            $id = wp_insert_post( [ 'post_type' => $type, 'post_title' => $title, 'post_status' => 'publish' ] );
            foreach ( $fields as $i => $f ) { $ids['posts'][] = wp_insert_post( [ 'post_type' => 'wpuf_input', 'post_parent' => $id, 'post_status' => 'publish', 'menu_order' => $i, 'post_content' => maybe_serialize( $f + [ 'is_meta' => 'yes', 'required' => 'no', 'wpuf_cond' => [ 'condition_status' => 'no' ] ] ) ] ); }
            update_post_meta( $id, 'wpuf_form_settings', 'wpuf_profile' === $type ? [ 'role' => 'subscriber' ] : [ 'post_type' => 'post', 'post_status' => 'publish' ] );
            $ids['posts'][] = $id;
            return $id;
        };
        $dir = function ( $title, $settings ) use ( &$ids, $role ) {
            $defaults = wpuf()->platform()->get( \\WeDevs\\Wpuf\\Platform\\UserDirectory\\DirectoryService::class )->defaults();
            $id = wpuf()->platform()->get( \\WeDevs\\Wpuf\\Platform\\Stores\\UserDirectoryStore::class )->create( $title, array_merge( $defaults, [ 'roles' => [ $role ] ], $settings ) );
            $page = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => '[wpuf_user_listing id="' . $id . '"]' ] );
            array_push( $ids['posts'], (int) $id, $page );
            return [ 'id' => (int) $id, 'url' => get_permalink( $page ) ];
        };
        $out = [];
        ${ php }
        echo 'UDP_JSON' . wp_json_encode( [ 'out' => $out, 'ids' => $ids, 'role' => $role, 'r' => $r ] );`, true );

    created.users.push( ...result.ids.users );
    created.posts.push( ...result.ids.posts );
    created.roles.push( result.role );

    return { ...result.out, r: String( result.r ) };
}

/** A directory URL with query parameters (pretty permalinks: the page URL has no query). */
const withQuery = ( url: string, query: string ) => `${ url }${ url.includes( '?' ) ? '&' : '?' }${ query }`;

/** A browser logged in as a seeded member. */
async function viewerAs( login: string ): Promise<UdParityPage> {
    const ctx = await browser.newContext( { ignoreHTTPSErrors: true, viewport: { width: 1400, height: 900 } } );
    viewers.push( ctx );
    const p = await ctx.newPage();
    await new BasicLoginPage( p ).basicLogin( login, PASS );

    return new UdParityPage( p );
}

/** A logged-out browser. */
async function guest(): Promise<UdParityPage> {
    const ctx = await browser.newContext( { ignoreHTTPSErrors: true, viewport: { width: 1400, height: 900 } } );
    viewers.push( ctx );

    return new UdParityPage( await ctx.newPage() );
}

configureSpecFailFast();

test.beforeAll( async () => {
    browser = await chromium.launch( { headless: ! process.env.HEADED } );
    context = await browser.newContext( { ignoreHTTPSErrors: true, viewport: { width: 1400, height: 900 } } );
    page = await context.newPage();
    ud = new UdParityPage( page );
    proActive = new AiFormBuilderPage( page ).proActive();

    if ( proActive ) {
        for ( const name of [ 'wpuf_general', 'wpuf_pro_active_modules' ] ) {
            keepOption( name );
        }

        const active: string[] = JSON.parse( aiWp( [ 'option', 'get', 'wpuf_pro_active_modules', '--format=json' ] ).trim() || '[]' );
        aiWp( [ 'option', 'update', 'wpuf_pro_active_modules', JSON.stringify( [ ...new Set( [ ...active, UD_MODULE ] ) ] ), '--format=json' ] );
    }

    await new BasicLoginPage( page ).basicLogin( Users.adminUsername, Users.adminPassword );
} );

test.afterAll( async () => {
    for ( const ctx of viewers ) {
        await ctx.close().catch( () => {} );
    }

    for ( const [ name, json ] of restore ) {
        aiWp( [ 'eval', `$v = json_decode( ${ JSON.stringify( json ) }, true ); if ( '__absent__' === $v ) { delete_option( '${ name }' ); } else { update_option( '${ name }', $v ); }` ] );
    }

    if ( created.users.length || created.posts.length || created.roles.length ) {
        aiWp( [ 'eval', `require_once ABSPATH . 'wp-admin/includes/user.php';
            foreach ( ${ JSON.stringify( created.users ) } as $u ) { wp_delete_user( $u ); }
            foreach ( ${ JSON.stringify( created.posts ) } as $p ) { wp_delete_post( $p, true ); }
            foreach ( ${ JSON.stringify( created.roles ) } as $role ) { remove_role( $role ); }` ] );
    }

    if ( created.terms.length ) {
        aiWp( [ 'eval', `foreach ( ${ JSON.stringify( created.terms ) } as $t ) { wp_delete_term( $t, 'wpuf_user_tag' ); }` ], true );
    }

    await browser?.close();
} );

test.describe( 'User Directory: classic and new', () => {
    test.beforeEach( () => {
        test.skip( ! proActive, 'The classic directory and these features are WP User Frontend Pro (User Directory)' );
    } );

    test( 'UDP0001 : "Only me" fields stay hidden from other members', { tag: [ '@Pro', '@Test_UDP0001' ] }, async () => {
        const s = seed( `
            $priv = [ 'input_type' => 'text', 'template' => 'text_field', 'user_controls_visibility' => 'yes' ];
            $form( 'wpuf_profile', 'UDP privacy ' . $r, [ $priv + [ 'label' => 'Phone', 'name' => 'wpuf_profile_phone' ], $priv + [ 'label' => 'Address', 'name' => 'address' ] ] );
            $out['owner']  = $user( 'udpowner', 'Udp Owner', [ 'wpuf_profile_phone' => '55501' . $r . '1', 'address' => 'Hidden Lane ' . $r, 'wpuf_field_visibility_wpuf_profile_phone' => 'only_me', 'wpuf_field_visibility_address' => 'only_me' ] );
            $out['member'] = $user( 'udpmember', 'Udp Member', [ 'wpuf_profile_phone' => '55501' . $r . '2', 'address' => 'Open Road ' . $r ] );
            // Profile layout-2: the classic Navigator profile (layout-1) prints no phone at all.
            $out['cards']  = $dir( 'UDP privacy cards ' . $r, [ 'directory_layout' => 'layout-3', 'profile_layout' => 'layout-2', 'show_phone' => true, 'show_email' => true ] );
            $out['table']  = $dir( 'UDP privacy table ' . $r, [ 'directory_layout' => 'layout-1', 'columns' => [ 'display_name' ], 'about_tabs_content' => [ [ 'type' => 'meta_field', 'meta_key' => 'wpuf_profile_phone', 'label' => 'Phone', 'show_in_listing' => true, 'search_by_meta' => true ] ] ] );
        ` );
        const ownerPhone = `55501${ s.r }1`;
        const memberPhone = `55501${ s.r }2`;
        const ownerAddress = `Hidden Lane ${ s.r }`;
        const profile = withQuery( s.cards.url, `username=${ s.owner.login }` );
        const search = withQuery( s.table.url, `search=55501${ s.r }&search_by=wpuf_profile_phone` );
        const member = await viewerAs( s.member.login );
        const owner = await viewerAs( s.owner.login );

        for ( const ui of UIS ) {
            setUi( ui );
            await test.step( `${ ui }: another member does not get the hidden values`, async () => {
                for ( const url of [ s.cards.url, s.table.url ] ) {
                    const html = await member.readHtml( url, ui, s.owner.name );
                    expect( html, 'the owner\'s hidden phone' ).not.toContain( ownerPhone );
                    expect( html, 'the member\'s public phone' ).toContain( memberPhone );
                }

                const html = await member.readHtml( profile, ui, s.owner.name );
                expect( html, 'hidden phone on the profile' ).not.toContain( ownerPhone );
                expect( html, 'hidden address on the profile' ).not.toContain( ownerAddress );
            } );
            await test.step( `${ ui }: a search by the hidden field does not find the owner`, () => member.validateShown( search, ui, [ s.member.name ], [ s.owner.name ] ) );

            for ( const [ who, viewer ] of [ [ 'owner', owner ], [ 'admin', ud ] ] as const ) {
                await test.step( `${ ui }: the ${ who } sees them`, async () => {
                    expect( await viewer.readHtml( s.cards.url, ui, s.owner.name ), 'phone on the card' ).toContain( ownerPhone );
                    expect( await viewer.readHtml( s.table.url, ui, s.owner.name ), 'phone in the table' ).toContain( ownerPhone );
                    const html = await viewer.readHtml( profile, ui, s.owner.name );
                    expect( html, 'phone on the profile' ).toContain( ownerPhone );
                    expect( html, 'address on the profile' ).toContain( ownerAddress );
                } );
            }
        }
    } );

    test( 'UDP0002 : The A-Z index lists members by the chosen name field', { tag: [ '@Pro', '@Test_UDP0002' ] }, async () => {
        // Indexed by last name: "Alpha" (last name Quill) is a Q, "Quentin" (last name Zed) a Z.
        const s = seed( `
            $out['alpha']   = $user( 'udpalpha', 'Alpha', [], 'Quill' );
            $out['beta']    = $user( 'udpbeta', 'Beta', [], 'Quarry' );
            $out['quentin'] = $user( 'udpquentin', 'Quentin', [], 'Zed' );
            $out['dir']     = $dir( 'UDP az ' . $r, [ 'directory_layout' => 'layout-3', 'az_index' => true, 'az_index_by' => 'last_name' ] );
        ` );

        for ( const ui of UIS ) {
            setUi( ui );
            await test.step( `${ ui }: ?az_letter=Q`, async () => {
                await ud.validateShown( withQuery( s.dir.url, 'az_letter=Q' ), ui, [ s.alpha.name, s.beta.name ], [ s.quentin.name ] );
                await ud.validateAzLetters( [ 'Q', 'Z' ], [ 'A', 'B' ] );
            } );
            await test.step( `${ ui }: ?az_letter=Z`, () => ud.validateShown( withQuery( s.dir.url, 'az_letter=Z' ), ui, [ s.quentin.name ], [ s.alpha.name, s.beta.name ] ) );
        }
    } );

    test( 'UDP0003 : Facets and pre-filters narrow the list', { tag: [ '@Pro', '@Test_UDP0003' ] }, async () => {
        const s = seed( `
            $f = $form( 'wpuf_profile', 'UDP facets ' . $r, [
                [ 'input_type' => 'select', 'template' => 'dropdown_field', 'label' => 'Color', 'name' => 'udp_color', 'options' => [ 'red' => 'Red', 'blue' => 'Blue' ] ],
                [ 'input_type' => 'multiselect', 'template' => 'multiple_select', 'label' => 'Skill', 'name' => 'udp_skill', 'options' => [ 'php' => 'PHP', 'js' => 'JS', 'go' => 'Go' ] ],
                [ 'input_type' => 'select', 'template' => 'dropdown_field', 'label' => 'Dept', 'name' => 'udp_dept', 'options' => [ 'eng' => 'Eng', 'sales' => 'Sales' ] ],
            ] );
            $out['red']   = $user( 'udpred', 'Udp Red', [ 'udp_color' => 'red', 'udp_skill' => 'php', 'udp_dept' => 'eng' ] );
            $out['blue']  = $user( 'udpblue', 'Udp Blue', [ 'udp_color' => 'blue', 'udp_skill' => 'js | go', 'udp_dept' => 'eng' ] );
            $out['sales'] = $user( 'udpsales', 'Udp Sales', [ 'udp_color' => 'red', 'udp_skill' => 'php', 'udp_dept' => 'sales' ] );
            $out['dir']   = $dir( 'UDP facets ' . $r, [ 'directory_layout' => 'layout-3', 'linked_form_id' => $f, 'filter_fields' => [ 'udp_color', 'udp_skill' ], 'pre_filters' => [ [ 'field' => 'udp_dept', 'value' => 'eng' ] ] ] );
        ` );

        for ( const ui of UIS ) {
            setUi( ui );
            await test.step( `${ ui }: the pre-filter alone`, () => ud.validateShown( s.dir.url, ui, [ s.red.name, s.blue.name ], [ s.sales.name ] ) );
            await test.step( `${ ui }: facets[udp_color]=red`, () => ud.validateShown( withQuery( s.dir.url, 'facets[udp_color]=red' ), ui, [ s.red.name ], [ s.blue.name, s.sales.name ] ) );
            await test.step( `${ ui }: facets[udp_skill][]=js&facets[udp_skill][]=go`, () => ud.validateShown( withQuery( s.dir.url, 'facets[udp_skill][]=js&facets[udp_skill][]=go' ), ui, [ s.blue.name ], [ s.red.name, s.sales.name ] ) );
            // udp_dept is no visitor filter: the URL cannot swap the pre-filter.
            await test.step( `${ ui }: facets[udp_dept]=sales is ignored`, () => ud.validateShown( withQuery( s.dir.url, 'facets[udp_dept]=sales' ), ui, [ s.red.name, s.blue.name ], [ s.sales.name ] ) );
        }
    } );

    test( 'UDP0004 : Member tags filter the list and show on the profile', { tag: [ '@Pro', '@Test_UDP0004' ] }, async () => {
        const s = seed( `
            $g = wp_insert_term( 'UDP Group ' . $r, 'wpuf_user_tag' );
            $ok = wp_insert_term( 'UDP Approved ' . $r, 'wpuf_user_tag', [ 'parent' => $g['term_id'] ] );
            $wait = wp_insert_term( 'UDP Pending ' . $r, 'wpuf_user_tag', [ 'parent' => $g['term_id'] ] );
            update_term_meta( $wait['term_id'], 'wpuf_tag_status', 'pending' );
            $out['terms']   = [ $wait['term_id'], $ok['term_id'], $g['term_id'] ];
            $out['slug']    = get_term( $ok['term_id'] )->slug;
            $out['tagged']  = $user( 'udptagged', 'Udp Tagged' );
            $out['plain']   = $user( 'udpplain', 'Udp Plain' );
            wp_set_object_terms( $out['tagged']['id'], [ (int) $ok['term_id'], (int) $wait['term_id'] ], 'wpuf_user_tag' );
            $out['shown']   = $dir( 'UDP tags ' . $r, [ 'directory_layout' => 'layout-3', 'show_member_tags' => true, 'tag_visibility_override' => 'everyone' ] );
            $out['hidden']  = $dir( 'UDP tags off ' . $r, [ 'directory_layout' => 'layout-3', 'show_member_tags' => false ] );
            $out['members'] = $dir( 'UDP tags members ' . $r, [ 'directory_layout' => 'layout-3', 'show_member_tags' => true, 'tag_visibility_override' => 'logged_in' ] );
        ` );
        created.terms.push( ...s.terms );
        const approved = `UDP Approved ${ s.r }`;
        const pending = `UDP Pending ${ s.r }`;
        const profileOn = ( dir: { url: string } ) => withQuery( dir.url, `username=${ s.tagged.login }` );
        const visitor = await guest();

        for ( const ui of UIS ) {
            setUi( ui );
            await test.step( `${ ui }: ?wpuf_tag filters, the banner clears it`, async () => {
                await ud.validateShown( withQuery( s.shown.url, `wpuf_tag=${ s.slug }` ), ui, [ s.tagged.name ], [ s.plain.name ] );
                await ud.doClearTagBanner( s.slug );
                await ud.validateShown( ud.page.url(), ui, [ s.tagged.name, s.plain.name ], [] );
            } );
            await test.step( `${ ui }: the profile shows the approved tag, not the pending one`, () => ud.validateShown( profileOn( s.shown ), ui, [ s.tagged.name, approved ], [ pending ] ) );
            await test.step( `${ ui }: show_member_tags off hides them`, () => ud.validateShown( profileOn( s.hidden ), ui, [ s.tagged.name ], [ approved ] ) );
            await test.step( `${ ui }: logged-in only: hidden from a guest, shown to a member`, async () => {
                await visitor.validateShown( profileOn( s.members ), ui, [ s.tagged.name ], [ approved ] );
                await ud.validateShown( profileOn( s.members ), ui, [ s.tagged.name, approved ], [] );
            } );
        }
    } );

    test( 'UDP0005 : Show Email and Show Phone off keep them off the list', { tag: [ '@Pro', '@Test_UDP0005' ] }, async () => {
        const s = seed( `
            $out['user']  = $user( 'udpcontact', 'Udp Contact', [ 'wpuf_profile_phone' => '55502' . $r ] );
            $phone = [ [ 'type' => 'meta_field', 'meta_key' => 'wpuf_profile_phone', 'label' => 'Phone', 'show_in_listing' => true ] ];
            $out['on']    = $dir( 'UDP contact on ' . $r, [ 'directory_layout' => 'layout-3', 'show_email' => true, 'show_phone' => true ] );
            $out['off']   = $dir( 'UDP contact off ' . $r, [ 'directory_layout' => 'layout-3', 'show_email' => false, 'show_phone' => false ] );
            $out['table'] = $dir( 'UDP contact table ' . $r, [ 'directory_layout' => 'layout-1', 'columns' => [ 'display_name', 'user_email' ], 'about_tabs_content' => $phone, 'show_email' => false, 'show_phone' => false ] );
        ` );
        const phone = `55502${ s.r }`;

        for ( const ui of UIS ) {
            setUi( ui );
            await test.step( `${ ui }: on, the card shows both`, async () => {
                const html = await ud.readHtml( s.on.url, ui, s.user.name );
                expect( html ).toContain( s.user.email );
                expect( html ).toContain( phone );
            } );

            for ( const dir of [ s.off, s.table ] ) {
                await test.step( `${ ui }: off, ${ dir === s.off ? 'the card' : 'the table' } shows neither`, async () => {
                    const html = await ud.readHtml( dir.url, ui, s.user.name );
                    expect( html, 'email' ).not.toContain( s.user.email );
                    expect( html, 'phone' ).not.toContain( phone );
                } );
            }
        }
    } );

    test( 'UDP0006 : Copy link shows only when the directory allows it', { tag: [ '@Pro', '@Test_UDP0006' ] }, async () => {
        const s = seed( `
            $f = $form( 'wpuf_profile', 'UDP copy ' . $r, [ [ 'input_type' => 'select', 'template' => 'dropdown_field', 'label' => 'Color', 'name' => 'udp_color', 'options' => [ 'red' => 'Red', 'blue' => 'Blue' ] ] ] );
            $out['user'] = $user( 'udpcopy', 'Udp Copy', [ 'udp_color' => 'red' ] );
            $out['on']   = $dir( 'UDP copy on ' . $r, [ 'directory_layout' => 'layout-3', 'linked_form_id' => $f, 'filter_fields' => [ 'udp_color' ], 'show_copy_link' => true ] );
            $out['off']  = $dir( 'UDP copy off ' . $r, [ 'directory_layout' => 'layout-3', 'linked_form_id' => $f, 'filter_fields' => [ 'udp_color' ], 'show_copy_link' => false ] );
        ` );

        for ( const ui of UIS ) {
            setUi( ui );

            for ( const [ dir, count ] of [ [ s.on, 1 ], [ s.off, 0 ] ] as const ) {
                await test.step( `${ ui }: show_copy_link ${ count ? 'on' : 'off' }`, async () => {
                    await ud.validateShown( dir.url, ui, [ s.user.name ], [] );
                    expect( await ud.countCopyLink() ).toBe( count );
                } );
            }
        }
    } );

    test( 'UDP0007 : The new setup screen saves the directory features', { tag: [ '@Pro', '@Test_UDP0007' ] }, async () => {
        const T = Selectors.udParity.setup;
        const s = seed( `
            $out['profile'] = $form( 'wpuf_profile', 'UDP setup reg ' . $r, [
                [ 'input_type' => 'select', 'template' => 'dropdown_field', 'label' => 'Color', 'name' => 'udp_color', 'options' => [ 'red' => 'Red', 'blue' => 'Blue' ] ],
                [ 'input_type' => 'select', 'template' => 'dropdown_field', 'label' => 'Dept', 'name' => 'udp_dept', 'options' => [ 'eng' => 'Eng', 'sales' => 'Sales' ] ],
            ] );
            $out['post'] = $form( 'wpuf_forms', 'UDP setup post ' . $r, [ [ 'input_type' => 'select', 'template' => 'dropdown_field', 'label' => 'Topic', 'name' => 'udp_topic', 'options' => [ 'news' => 'News', 'tips' => 'Tips' ] ] ] );
            $out['dir'] = $dir( 'UDP setup ' . $r, [] );
        ` );
        const stored = () => evalJson( `echo 'UDP_JSON' . get_post( ${ s.dir.id } )->post_content;` );
        setUi( 'new' );

        await test.step( 'profile form: A-Z, filters, pre-filter, copy link, open panel, tag visibility', async () => {
            await ud.openSetup( s.dir.id );
            await ud.setCheckbox( T.azCheckbox, true );
            await ud.selectOptionWithValue( T.azBy, 'last_name' );
            await ud.selectOptionWithValue( T.linkedForm, String( s.profile ) );
            await ud.pickMulti( T.visitorFilters, [ 'Color' ] );
            await ud.page.locator( T.addPreFilter ).click();
            await ud.selectOptionWithValue( T.preFilterField, 'udp_dept' );
            await ud.selectOptionWithValue( T.preFilterValue, 'eng' );
            await ud.setCheckbox( T.checkbox( 'Show copy-link button' ), false );
            await ud.setCheckbox( T.checkbox( 'Open the filter panel by default' ), true );
            await ud.setCheckbox( T.checkbox( 'Show member tags on profiles' ), true );
            await ud.selectOptionWithValue( T.tagVisibility, 'logged_in' );
            await ud.doSaveSetup();

            expect( stored() ).toMatchObject( {
                az_index: true,
                az_index_by: 'last_name',
                linked_form_id: s.profile,
                filter_fields: [ 'udp_color' ],
                pre_filters: [ { field: 'udp_dept', value: 'eng' } ],
                show_copy_link: false,
                filters_expanded: true,
                show_member_tags: true,
                tag_visibility_override: 'logged_in',
            } );
        } );

        await test.step( 'post form linked, member tags off', async () => {
            await ud.openSetup( s.dir.id );
            await ud.selectOptionWithValue( T.linkedForm, String( s.post ) );
            await ud.pickMulti( T.visitorFilters, [ 'Topic' ] );
            await ud.setCheckbox( T.checkbox( 'Show member tags on profiles' ), false );
            await ud.doSaveSetup();

            expect( stored() ).toMatchObject( {
                az_index: true,
                linked_form_id: s.post,
                filter_fields: [ 'udp_topic' ],
                pre_filters: [],
                show_member_tags: false,
            } );
        } );
    } );
} );
