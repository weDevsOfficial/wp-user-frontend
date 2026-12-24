import { writeFileSync } from 'fs';
import { Browser, BrowserContext, Page, chromium, expect, test } from '@playwright/test';
import { BasicLoginPage } from '../pages/basicLogin';
import { UiSwitchPage } from '../pages/uiSwitch';
import { WpufApi } from '../pages/api/WpufApi';
import { aiWp } from '../pages/aiFormBuilder';
import { configureSpecFailFast } from '../utils/specFailFast';
import { createAdminAppPassword } from '../utils/wpEnvCli';
import { Users } from '../utils/testData';

/**
 * Settings across the UI switch, every free and Pro section: the new React screen
 * and the classic copy of develop store the same options and read each other's.
 *
 * @TestScenario : [Settings: classic and new]
 * @Test_SSW0001 : A React save of one field in each section changes only that field
 * @Test_SSW0002 : The classic Settings screen shows every value the React screen saved
 * @Test_SSW0003 : An untouched save of every classic section keeps every stored value
 * @Test_SSW0004 : Values saved on the classic screen show on the React screen
 */

type Field = { name: string; type?: string; callback?: string; depends_on?: unknown; show_if?: unknown };
type Pick = { tab: string; sub: string; section: string; key: string; kind: string; value: string };
type Options = Record<string, Record<string, unknown> | false>;

// Fields a check must not touch: secrets, captcha keys and anything that logs users out.
const SKIP_NAME = /key|secret|token|password|recaptcha|turnstile|api|_url$|page$|redirect/i;
const EDITABLE = [ 'text', 'number', 'textarea', 'checkbox' ];

let browser: Browser;
let context: BrowserContext;
let page: Page;
let ui: UiSwitchPage;
let api: WpufApi;
let sections: string[] = [];
// Fields a schema callback renders: they post under other names (AI keys per provider).
const callbackFields: Record<string, string[]> = {};
let original = '';
const picks: Pick[] = [];

/** The JSON a `wp eval` printed (wp-env adds status lines around it). */
function evalJson<T>( php: string ): T {
    const out = aiWp( [ 'eval', php ] );
    const line = out.split( '\n' ).map( ( row ) => row.trim() ).find( ( row ) => row.startsWith( '{' ) || row.startsWith( '[' ) ) || 'null';

    return JSON.parse( line.replace( /✔.*$/, '' ).trim() ) as T;
}

/**
 * Stored values compared by value, not PHP type or key order: a form posts strings,
 * while the installer stores some ids as int (`default_post_form` 31 vs "31"; readers
 * absint() them).
 */
const normalize = ( value: unknown ): unknown => {
    if ( Array.isArray( value ) ) {
        return value.map( normalize );
    }

    if ( value && 'object' === typeof value ) {
        // Key order is not a change (a multicheck posts its boxes in screen order).
        return Object.fromEntries( Object.entries( value ).sort( ( [ a ], [ b ] ) => a.localeCompare( b ) ).map( ( [ key, item ] ) => [ key, normalize( item ) ] ) );
    }

    if ( 'string' === typeof value ) {
        // A browser posts a textarea with CRLF line ends: the same text, as on develop.
        return value.replace( /\r\n/g, '\n' );
    }

    return 'number' === typeof value ? String( value ) : value;
};

/** Every settings section's stored option. */
const storedOptions = (): Options => normalize( evalJson<Options>( `$o = []; foreach ( ${ JSON.stringify( sections ).replace( /"/g, "'" ) } as $s ) { $o[ $s ] = get_option( $s ); } echo wp_json_encode( $o );` ) ) as Options;

/**
 * Every value stored before is still there and the same, except `changed`
 * (section + key); new keys may appear only in the changed section (the first save of
 * a section stores its missing defaults, as develop's screen did).
 */
function expectOnlyChanged( before: Options, after: Options, changed?: { section: string; key: string } ) {
    for ( const section of sections ) {
        const was = before[ section ] || {};
        const now = after[ section ] || {};

        for ( const key of Object.keys( was ) ) {
            if ( changed && changed.section === section && changed.key === key ) {
                continue;
            }

            expect( now[ key ], `${ section }[${ key }] changed` ).toEqual( was[ key ] );
        }

        if ( ! changed || changed.section !== section ) {
            expect( Object.keys( now ).sort(), `${ section } gained keys` ).toEqual( Object.keys( was ).sort() );
        }
    }
}

configureSpecFailFast();

test.beforeAll( async () => {
    browser = await chromium.launch( { headless: ! process.env.HEADED } );
    context = await browser.newContext( { ignoreHTTPSErrors: true, viewport: { width: 1400, height: 900 } } );
    page = await context.newPage();
    ui = new UiSwitchPage( page );
    api = await WpufApi.create( createAdminAppPassword() );

    aiWp( [ 'option', 'patch', 'update', 'wpuf_general', 'admin_ui', 'new' ] );

    const response = await api.get( '/settings' );
    expect( response.ok(), 'GET wpuf/v1/settings failed' ).toBe( true );
    const body = await response.json();
    const data = body.data || body;

    sections = Object.keys( data.fields );

    for ( const section of sections ) {
        callbackFields[ section ] = ( data.fields[ section ] as Field[] ).filter( ( field ) => field.callback ).map( ( field ) => field.name );
    }
    original = JSON.stringify( evalJson<Options>( `$o = []; foreach ( ${ JSON.stringify( sections ).replace( /"/g, "'" ) } as $s ) { $o[ $s ] = get_option( $s ); } echo wp_json_encode( $o );` ) );

    // The React screen refuses a Payments save while a gateway without credentials is
    // ticked (PayPal / Stripe on the test site): Bank only for this spec, put back after.
    aiWp( [ 'option', 'patch', 'update', 'wpuf_payment', 'active_gateways', '{"bank":"bank"}', '--format=json' ] );

    // One editable field per section, in the tab / sub-tab the React screen shows it.
    for ( const tab of data.ia as Array<{ id: string; sections: string[] }> ) {
        for ( const section of tab.sections ) {
            const fields = ( data.fields[ section ] || [] ) as Field[];

            // Text-like fields first: they carry a value both screens can show (SSW0004).
            const candidates = fields
                .filter( ( field ) => EDITABLE.includes( field.type || '' ) && ! field.callback && ! SKIP_NAME.test( field.name ) )
                .sort( ( a, b ) => Number( 'checkbox' === a.type ) - Number( 'checkbox' === b.type ) );

            if ( candidates.length ) {
                picks.push( { tab: tab.id, sub: tab.sections.length > 1 ? section : '', section, key: '', kind: '', value: '' } );
                ( picks[ picks.length - 1 ] as Pick & { candidates?: Field[] } ).candidates = candidates;
            }
        }
    }

    await new BasicLoginPage( page ).basicLogin( Users.adminUsername, Users.adminPassword );
} );

test.afterAll( async () => {
    // Put every section back as it was and leave the site on the new UI.
    if ( original ) {
        const saved = JSON.parse( original ) as Options;

        for ( const [ section, value ] of Object.entries( saved ) ) {
            if ( false === value ) {
                aiWp( [ 'option', 'delete', section ] );
            } else {
                aiWp( [ 'option', 'update', section, JSON.stringify( value ), '--format=json' ] );
            }
        }
    }

    aiWp( [ 'option', 'patch', 'update', 'wpuf_general', 'admin_ui', 'new' ] );
    await api?.dispose();
    await browser?.close();
} );

test.describe( 'Settings: classic and new', () => {
    test( 'SSW0001 : A React save of one field in each section changes only that field', { tag: [ '@Lite', '@Test_SSW0001' ] }, async () => {
        test.setTimeout( 600000 );

        for ( const pick of picks as Array<Pick & { candidates: Field[] }> ) {
            await ui.openReactSettings( pick.tab, pick.sub );

            // The first candidate the screen shows (dependent rows hide until their parent is set).
            for ( const field of pick.candidates ) {
                if ( await ui.isReactSettingShown( field.name ) ) {
                    pick.key = field.name;
                    pick.kind = field.type || 'text';
                    break;
                }
            }

            if ( ! pick.key ) {
                console.log( `SSW0001: ${ pick.section } shows no editable field, skipped` );
                continue;
            }

            const before = storedOptions();
            pick.value = await ui.doEditReactSetting( pick.key, pick.kind, `e2e-${ pick.key }-react` );
            await ui.doSaveReactSettings();

            const after = storedOptions();
            expect( String( ( after[ pick.section ] || {} )[ pick.key ] ), `${ pick.section }[${ pick.key }] not stored` ).toBe( pick.value );
            expectOnlyChanged( before, after, { section: pick.section, key: pick.key } );
            console.log( `SSW0001: ${ pick.section }[${ pick.key }] (${ pick.kind }) = ${ pick.value }` );
        }

        const edited = picks.filter( ( pick ) => pick.key );
        writeFileSync( test.info().outputPath( 'edited-settings.json' ), JSON.stringify( edited.map( ( { section, key, kind, value } ) => ( { section, key, kind, value } ) ), null, 2 ) );
        expect( edited.length, 'too few sections had a field to edit' ).toBeGreaterThan( 5 );
    } );

    test( 'SSW0002 : The classic Settings screen shows every value the React screen saved', { tag: [ '@Lite', '@Test_SSW0002' ] }, async () => {
        aiWp( [ 'option', 'patch', 'update', 'wpuf_general', 'admin_ui', 'classic' ] );
        await ui.openAdminPage( 'wpuf-settings' );

        for ( const pick of picks.filter( ( item ) => item.key ) ) {
            if ( ! await page.locator( `#${ pick.section }-tab` ).count() ) {
                console.log( `SSW0002: ${ pick.section } is new-UI only, skipped` );
                continue;
            }

            await ui.openClassicSection( pick.section );
            expect( await ui.readClassicSetting( pick.section, pick.key, pick.kind ), `classic ${ pick.section }[${ pick.key }]` ).toBe( pick.value );
        }
    } );

    test( 'SSW0003 : An untouched save of every classic section keeps every stored value', { tag: [ '@Lite', '@Test_SSW0003' ] }, async () => {
        test.setTimeout( 600000 );
        await ui.openAdminPage( 'wpuf-settings' );

        for ( const section of sections ) {
            if ( ! await page.locator( `#${ section }-tab` ).count() ) {
                continue;
            }

            const before = storedOptions();
            await ui.openClassicSection( section );

            // develop's multicheck posts only the boxes it shows: a gateway of a Pro module
            // that is off (Stripe) is not offered and leaves the list on save, as on develop.
            const offered = await page.locator( `#${ section } input[type="checkbox"]` ).evaluateAll( ( inputs, prefix ) => {
                const map: Record<string, string[]> = {};

                for ( const input of inputs as HTMLInputElement[] ) {
                    const match = input.name.match( new RegExp( `^${ prefix }\\[([^\\]]+)\\]\\[([^\\]]+)\\]$` ) );

                    if ( match ) {
                        ( map[ match[ 1 ] ] = map[ match[ 1 ] ] || [] ).push( match[ 2 ] );
                    }
                }

                return map;
            }, section );

            for ( const [ key, boxes ] of Object.entries( offered ) ) {
                const stored = ( before[ section ] || {} )[ key ];

                if ( stored && 'object' === typeof stored && ! Array.isArray( stored ) ) {
                    const hidden = Object.keys( stored ).filter( ( item ) => ! boxes.includes( item ) );

                    if ( hidden.length ) {
                        console.log( `SSW0003: ${ section }[${ key }] keeps ${ hidden.join( ', ' ) } only while the classic form offers it (develop behaviour)` );
                        hidden.forEach( ( item ) => delete ( stored as Record<string, unknown> )[ item ] );
                    }
                }
            }

            // develop's JS disables some inputs (the AI model list without an API key) and
            // callback fields post under other names: those keys leave on save, as on develop.
            const posted = await page.locator( `#${ section } form [name^="${ section }["]:not([disabled])` ).evaluateAll( ( inputs, prefix ) =>
                [ ...new Set( ( inputs as HTMLInputElement[] ).map( ( input ) => input.name.slice( prefix.length + 1 ).split( ']' )[ 0 ] ) ) ], section );

            for ( const key of Object.keys( before[ section ] || {} ) ) {
                if ( ! posted.includes( key ) ) {
                    const disabled = await page.locator( `#${ section } form [name^="${ section }[${ key }]"][disabled]` ).count();
                    const why = disabled ? 'its input is disabled' : ( callbackFields[ section ] || [] ).includes( key ) ? 'a callback renders it' : '';

                    if ( why ) {
                        console.log( `SSW0003: ${ section }[${ key }] is not posted by the classic form (${ why }), develop behaviour` );
                        delete ( before[ section ] as Record<string, unknown> )[ key ];
                    }
                }
            }

            await ui.doSubmitClassicSection( section );
            // develop's form posts every field: a section saved before keeps each value.
            const after = storedOptions();
            const changed = Object.keys( before[ section ] || {} ).filter( ( key ) => JSON.stringify( ( after[ section ] || {} )[ key ] ) !== JSON.stringify( ( before[ section ] || {} )[ key ] ) );

            const detail = changed.map( ( key ) => `${ key }: ${ JSON.stringify( ( before[ section ] || {} )[ key ] ) } -> ${ JSON.stringify( ( after[ section ] || {} )[ key ] ) }` ).join( '; ' );
            expect( changed, `untouched classic save of ${ section } changed ${ detail }` ).toEqual( [] );
            expectOnlyChanged( before, after, { section, key: '' } );
        }
    } );

    test( 'SSW0004 : Values saved on the classic screen show on the React screen', { tag: [ '@Lite', '@Test_SSW0004' ] }, async () => {
        test.setTimeout( 600000 );
        const texts = picks.filter( ( pick ) => pick.key && 'checkbox' !== pick.kind );

        await ui.openAdminPage( 'wpuf-settings' );

        for ( const pick of texts ) {
            if ( ! await page.locator( `#${ pick.section }-tab` ).count() ) {
                continue;
            }

            // develop's form hides dependent fields until their parent is on.
            await ui.openClassicSection( pick.section );

            if ( ! await ui.isClassicSettingShown( pick.section, pick.key ) ) {
                continue;
            }

            pick.value = 'number' === pick.kind ? '9' : `e2e-${ pick.key }-classic`;
            await ui.doEditClassicText( pick.section, pick.key, pick.value );
        }

        aiWp( [ 'option', 'patch', 'update', 'wpuf_general', 'admin_ui', 'new' ] );

        const fromClassic = texts.filter( ( pick ) => pick.value.endsWith( '-classic' ) || '9' === pick.value );
        expect( fromClassic.length, 'too few text settings went through the classic screen' ).toBeGreaterThanOrEqual( 4 );

        for ( const pick of fromClassic ) {
            await ui.openReactSettings( pick.tab, pick.sub );
            expect( await ui.readReactSetting( pick.key ), `React ${ pick.section }[${ pick.key }]` ).toBe( pick.value );
        }
    } );
} );
