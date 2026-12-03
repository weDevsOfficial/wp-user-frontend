import { expect, type Page } from '@playwright/test';
import { Base } from './base';
import { Selectors } from './selectors';
import { Urls } from '../utils/testData';

const S = Selectors.udParity;

export type Ui = 'classic' | 'new';

/**
 * Page Object for the User Directory browse features on both UIs: the classic
 * directory (Pro's PHP shortcode) and the new one (free's React app), opened
 * by the same URL with the same parameters and judged by what the page shows.
 */
export class UdParityPage extends Base {
    constructor( page: Page ) {
        super( page );
    }

    /** A directory page (list or profile); checks the UI that drew it is the one asked for. */
    async openDirectory( url: string, ui: Ui ): Promise<void> {
        await this.page.goto( url );
        await this.page.waitForLoadState( 'networkidle' ).catch( () => {} );
        await expect( this.page.locator( S.reactRoot ), `${ ui } UI draws the directory` ).toHaveCount( 'new' === ui ? 1 : 0 );
    }

    /** Open a directory page and wait until every `present` text shows; `absent` must not show. */
    async validateShown( url: string, ui: Ui, present: string[], absent: string[] ): Promise<void> {
        await this.openDirectory( url, ui );

        for ( const text of present ) {
            await expect( this.page.getByText( text ).first(), `"${ text }" shows` ).toBeVisible( { timeout: 30000 } );
        }

        for ( const text of absent ) {
            await expect( this.page.locator( 'body' ), `"${ text }" does not show` ).not.toContainText( text );
        }
    }

    /** The page markup (attributes and boot data too) after `anchor` shows: a hidden value must not be anywhere in it. */
    async readHtml( url: string, ui: Ui, anchor: string ): Promise<string> {
        await this.openDirectory( url, ui );
        await expect( this.page.getByText( anchor ).first() ).toBeVisible( { timeout: 30000 } );

        return this.page.content();
    }

    /** A-Z bar: these letters can be picked, these are disabled. */
    async validateAzLetters( enabled: string[], disabled: string[] ): Promise<void> {
        for ( const letter of enabled ) {
            await expect( this.page.locator( S.azLetter( letter ) ), `letter ${ letter } enabled` ).toBeEnabled();
        }

        for ( const letter of disabled ) {
            await expect( this.page.locator( S.azLetter( letter ) ), `letter ${ letter } disabled` ).toBeDisabled();
        }
    }

    /** The "Filtered by tag" banner for the slug, then its Clear control. */
    async doClearTagBanner( slug: string ): Promise<void> {
        await expect( this.page.locator( S.tagBanner( slug ) ) ).toBeVisible( { timeout: 30000 } );
        await this.page.locator( S.tagClear ).first().click();
        await this.page.waitForLoadState( 'networkidle' ).catch( () => {} );
        await expect( this.page.locator( S.anyTagBanner ) ).toHaveCount( 0, { timeout: 30000 } );
        await expect( this.page ).not.toHaveURL( /wpuf_tag=/ );
    }

    /** Open the facet filter panel and count the visible Copy link controls. */
    async countCopyLink(): Promise<number> {
        await this.page.locator( S.facetToggle ).first().click();
        await this.page.waitForTimeout( 500 );

        return this.page.locator( S.copyLink ).filter( { visible: true } ).count();
    }

    /** The setup page of a directory with Advanced Control open. */
    async openSetup( id: number ): Promise<void> {
        await this.page.goto( `${ Urls.baseUrl }/wp-admin/admin.php?page=wp-user-frontend#/user-directories/${ id }/edit` );
        const section = this.page.locator( S.setup.advanced ).first();
        await expect( section ).toBeVisible( { timeout: 30000 } );

        if ( 'false' === await section.getAttribute( 'aria-expanded' ) ) {
            await section.click();
        }

        await expect( this.page.locator( S.setup.azCheckbox ) ).toBeVisible();
    }

    /** Tick or untick a setup checkbox (by its label) to the wanted state. */
    async setCheckbox( locator: string, on: boolean ): Promise<void> {
        const box = this.page.locator( locator ).first();

        if ( ( 'true' === await box.getAttribute( 'aria-checked' ) ) !== on ) {
            await box.click();
        }

        await expect( box ).toHaveAttribute( 'aria-checked', String( on ) );
    }

    /** Pick values of a plugin-ui multi-select (options by label). */
    async pickMulti( locator: string, labels: string[] ): Promise<void> {
        for ( const label of labels ) {
            await this.page.locator( locator ).first().click();
            await this.page.locator( '[role="option"]', { hasText: label } ).filter( { visible: true } ).first().click();
            await this.page.keyboard.press( 'Escape' );
        }
    }

    /** Save Changes and wait for the directory's REST save. */
    async doSaveSetup(): Promise<void> {
        await Promise.all( [
            this.page.waitForResponse( ( r ) => [ 'POST', 'PUT' ].includes( r.request().method() ) && /user-directories/.test( r.url() ) && r.ok() ),
            this.page.locator( S.setup.save ).last().click(),
        ] );
    }
}
