import { expect, type Page } from '@playwright/test';
import { Base } from './base';
import { Selectors } from './selectors';
import { Urls } from '../utils/testData';

const S = Selectors.uiSwitch;

/**
 * Develop's own problems that the classic copy keeps on purpose (the copy is frozen):
 * the builder asks for an icon develop never shipped, and Settings refreshes the
 * Google model list on load even with no Google key (400).
 */
const DEVELOP_KNOWN = [ /assets\/images\/address-card-o\.svg/, /ai-form-builder\/refresh-google-models/ ];

/**
 * Page Object for the site-wide UI switch (ADR 0010): the new admin app and the
 * classic copy of develop, admin and frontend together.
 */
export class UiSwitchPage extends Base {
    /** Uncaught page errors and failed plugin requests since the last `resetProblems()`. */
    problems: string[] = [];

    constructor( page: Page ) {
        super( page );

        page.on( 'pageerror', ( error ) => this.problems.push( `JS: ${ error.message }` ) );
        page.on( 'response', ( response ) => {
            const url = response.url();

            if ( response.status() >= 400 && /wp-user-frontend|wpuf-pro|wpuf\/v1/.test( url ) && ! DEVELOP_KNOWN.some( ( known ) => known.test( url ) ) ) {
                this.problems.push( `${ response.status() } ${ url }` );
            }
        } );
    }

    resetProblems(): void {
        this.problems = [];
    }

    /** Open a wp-admin page slug (`wpuf-post-forms`) the way a menu link does. */
    async openAdminPage( slug: string, query = '' ): Promise<void> {
        await this.page.goto( `${ Urls.baseUrl }/wp-admin/admin.php?page=${ slug }${ query }` );
        await this.page.waitForLoadState( 'load' );
    }

    /** The new UI's first-visit intro covers the footer: close it when it shows. */
    async dismissIntro(): Promise<void> {
        const intro = this.page.locator( S.intro );

        if ( await intro.isVisible( { timeout: 3000 } ).catch( () => false ) ) {
            await intro.click();
        }
    }

    /** New UI: the app footer's "Switch to the classic screens". */
    async doSwitchToClassic(): Promise<void> {
        await this.dismissIntro();
        await this.page.locator( S.toClassic ).click();
        await this.page.waitForLoadState( 'load' );
    }

    /** Classic UI: the admin footer's "Try the new design". */
    async doSwitchToNew(): Promise<void> {
        await this.page.locator( S.toNew ).click();
        await this.page.waitForURL( /page=wp-user-frontend/ );
        await expect( this.page.locator( S.app ) ).toBeAttached( { timeout: 30000 } );
    }

    /** A classic screen: its own page (no app redirect), the classic footer, no PHP error. */
    async validateClassicScreen( slug: string ): Promise<void> {
        expect( this.page.url(), `${ slug } redirected to the app` ).toContain( `page=${ slug }` );
        await expect( this.page.locator( S.app ), `${ slug } loaded the new app` ).toHaveCount( 0 );
        await expect( this.page.locator( S.toNew ), `${ slug } has no way back to the new design` ).toHaveCount( 1 );
        expect( await this.page.content(), `${ slug } printed a PHP error` ).not.toMatch( /<b>(Fatal error|Warning|Notice|Deprecated)<\/b>:/ );
    }

    /** No uncaught JS error and no failed plugin request on the pages since the reset. */
    validateNoProblems( where: string ): void {
        expect( this.problems, `problems on ${ where }` ).toEqual( [] );
    }

    /** Untouched save on the classic builder (develop's AJAX save). */
    async doSaveClassicBuilder( listSlug: string, formId: number ): Promise<void> {
        await this.openAdminPage( listSlug, `&action=edit&id=${ formId }` );

        const saved = this.page.waitForResponse( ( response ) =>
            'POST' === response.request().method() && response.url().includes( 'admin-ajax.php' )
            && ( response.request().postData() || '' ).includes( 'wpuf_form_builder_save_form' ) );

        await this.page.locator( S.builderSave ).first().click();
        expect( ( await saved ).ok(), 'the classic builder save failed' ).toBe( true );
    }

    /** Untouched update of a pack on develop's subscription editor (Update > Publish). */
    async doUpdateClassicPack( title: string, packId: number ): Promise<void> {
        await this.openAdminPage( 'wpuf_subscription' );
        await this.page.locator( S.classicPackCard( title ) ).first().click();

        const saved = this.page.waitForResponse( ( response ) =>
            'POST' === response.request().method() && response.url().includes( `wpuf_subscription/${ packId }` ) );

        await this.page.locator( S.classicPackUpdate ).first().click();
        await this.page.locator( S.classicPackPublish ).last().click();
        expect( ( await saved ).ok(), 'the classic pack update failed' ).toBe( true );
    }

    /** Untouched save of Settings > General on the classic Settings screen. */
    async doSaveClassicSettings(): Promise<void> {
        await this.openAdminPage( 'wpuf-settings' );
        await this.page.locator( S.settingsSave ).first().click();
        await this.page.waitForLoadState( 'load' );
        await expect( this.page.locator( S.settingsSaved ) ).toBeVisible();
    }

    /** React Settings at a tab / sub-tab, with a full load (a hash change keeps the old tab). */
    async openReactSettings( tab: string, sub = '' ): Promise<void> {
        await this.page.goto( `${ Urls.baseUrl }/wp-admin/index.php` );
        await this.page.goto( `${ Urls.baseUrl }/wp-admin/admin.php?page=wp-user-frontend#/settings?tab=${ tab }${ sub ? `&sub=${ sub }` : '' }` );
        await this.dismissIntro();
        await expect( this.page.locator( '[data-setting]:visible' ).first() ).toBeVisible( { timeout: 30000 } );
    }

    /** Whether a React setting row is on screen (dependent rows hide until their parent is set). */
    async isReactSettingShown( key: string ): Promise<boolean> {
        return this.page.locator( S.settingRow( key ) ).first().isVisible();
    }

    /**
     * Change one React setting and return the value it should store: a text marker,
     * 7 for a number, or the flipped on / off of a checkbox.
     */
    async doEditReactSetting( key: string, kind: string, marker: string ): Promise<string> {
        if ( 'checkbox' === kind ) {
            const box = this.page.locator( S.settingCheck( key ) ).first();
            const wasOn = 'true' === await box.getAttribute( 'aria-checked' );
            await box.click();

            return wasOn ? 'off' : 'on';
        }

        const value = 'number' === kind ? '7' : marker;
        await this.page.locator( S.settingText( key ) ).first().fill( value );

        return value;
    }

    /** Save the React Settings screen (REST POST wpuf/v1/settings). */
    async doSaveReactSettings(): Promise<void> {
        const saved = this.page.waitForResponse( ( response ) =>
            'POST' === response.request().method() && /wpuf\/v1\/settings/.test( decodeURIComponent( response.url() ) ) );

        await this.page.locator( S.reactSettingsSave ).first().click();
        expect( ( await saved ).ok(), 'the React settings save failed' ).toBe( true );
    }

    /** The value a React text setting shows. */
    async readReactSetting( key: string ): Promise<string> {
        return this.page.locator( S.settingText( key ) ).first().inputValue();
    }

    /** Classic Settings, one section's tab open. */
    async openClassicSection( section: string ): Promise<void> {
        if ( ! this.page.url().includes( 'page=wpuf-settings' ) ) {
            await this.openAdminPage( 'wpuf-settings' );
        }

        await this.page.locator( S.classicTab( section ) ).click();
        await expect( this.page.locator( `#${ section }` ) ).toBeVisible();
    }

    /** What the classic form holds for a setting: the text, or on / off for a checkbox. */
    async readClassicSetting( section: string, key: string, kind: string ): Promise<string> {
        if ( 'checkbox' === kind ) {
            return ( await this.page.locator( S.classicCheck( section, key ) ).isChecked() ) ? 'on' : 'off';
        }

        return this.page.locator( S.classicText( section, key ) ).inputValue();
    }

    /** Whether a classic text setting is on screen (develop hides dependent fields). */
    async isClassicSettingShown( section: string, key: string ): Promise<boolean> {
        return this.page.locator( S.classicText( section, key ) ).isVisible();
    }

    /** Submit one classic section form (untouched unless a field was filled first). */
    async doSubmitClassicSection( section: string ): Promise<void> {
        await this.openClassicSection( section );
        await this.page.locator( S.classicSubmit( section ) ).click();
        await this.page.waitForLoadState( 'load' );
        await expect( this.page.locator( S.settingsSaved ) ).toBeVisible();
    }

    /** Change a classic text setting and save its section. */
    async doEditClassicText( section: string, key: string, value: string ): Promise<void> {
        await this.openClassicSection( section );
        await this.page.locator( S.classicText( section, key ) ).fill( value );
        await this.page.locator( S.classicSubmit( section ) ).click();
        await this.page.waitForLoadState( 'load' );
        await expect( this.page.locator( S.settingsSaved ) ).toBeVisible();
    }

    /** The post form on a page: classic form or React mount, with its title and body inputs. */
    async validateFrontendForm( pageUrl: string, ui: 'classic' | 'new' ): Promise<void> {
        await this.page.goto( pageUrl );

        if ( 'classic' === ui ) {
            await expect( this.page.locator( S.classicForm ) ).toBeVisible();
            await expect( this.page.locator( S.reactMount ) ).toHaveCount( 0 );
        } else {
            // The React form keeps the classic classes (wpuf-form-add) for theme CSS:
            // the mount root is what tells the two renders apart.
            await expect( this.page.locator( S.reactMount ) ).toHaveCount( 1 );
        }

        await expect( this.page.locator( S.frontendNames ) ).toHaveCount( 2, { timeout: 30000 } );
    }
}
