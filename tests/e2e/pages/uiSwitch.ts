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

    /** Untouched save of Settings > General on the classic Settings screen. */
    async doSaveClassicSettings(): Promise<void> {
        await this.openAdminPage( 'wpuf-settings' );
        await this.page.locator( S.settingsSave ).first().click();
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
