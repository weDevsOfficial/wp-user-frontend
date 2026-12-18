import { expect, type Page } from '@playwright/test';
import { Base } from './base';
import { Selectors } from './selectors';
import { Urls } from '../utils/testData';

const S = Selectors.uiParity;

/** Option positions of one choice field: how many distinct columns and rows they sit in. */
export type ChoiceGrid = { count: number; columns: number; rows: number };

/**
 * Page Object for the old vs new checks of the 4.3.16 / 4.2.21 work: the same
 * screen or form on the classic UI and on the new UI, judged by what is saved or
 * measured, not by text.
 */
export class UiParityPage extends Base {
    constructor( page: Page ) {
        super( page );
    }

    /** A wp-admin page slug, as a menu link opens it (the new UI redirects into its app). */
    async openAdminPage( slug: string, query = '' ): Promise<void> {
        await this.page.goto( `${ Urls.baseUrl }/wp-admin/admin.php?page=${ slug }${ query }` );
        await this.page.waitForLoadState( 'load' );
    }

    /** Any site URL, waiting for the network to settle (React forms mount after load). */
    async openUrl( url: string ): Promise<void> {
        await this.page.goto( url );
        await this.page.waitForLoadState( 'networkidle' ).catch( () => {} );
    }

    /** Transactions list: a Subtotal column and the seeded row's subtotal in it. */
    async validateSubtotalColumn( amount: string ): Promise<void> {
        await this.openAdminPage( 'wpuf_transaction' );
        await expect( this.page.locator( S.subtotalHeader ).first() ).toBeVisible( { timeout: 30000 } );
        await expect( this.page.locator( 'td', { hasText: amount } ).first() ).toBeVisible();
    }

    /** Tools > Uninstall Settings: tick exactly `on`, untick the rest, save. */
    async doSaveUninstall( on: Array<keyof typeof S.uninstallLabel> ): Promise<void> {
        await this.openAdminPage( 'wpuf_tools' );

        for ( const [ key, label ] of Object.entries( S.uninstallLabel ) ) {
            const box = this.page.getByLabel( label ).first();
            await expect( box ).toBeVisible( { timeout: 30000 } );

            if ( ( await box.isChecked() ) !== on.includes( key as keyof typeof S.uninstallLabel ) ) {
                await box.click();
            }
        }

        // Classic posts to options.php (a reload), the new UI saves over REST.
        await Promise.all( [
            this.page.waitForResponse( ( r ) => 'POST' === r.request().method() && /options\.php|wpuf\/v1\/admin\/tools/.test( r.url() ) ),
            this.page.locator( S.uninstallSave ).last().click(),
        ] );
        await this.page.waitForLoadState( 'load' );
    }

    /** Pay page order summary: "Tax <rate>" and the tax amount. */
    async validateTaxRow( payUrl: string, rate: string, amount: string ): Promise<void> {
        await this.openUrl( payUrl );
        const row = this.page.locator( S.taxRow ).first();
        await expect( row ).toBeVisible( { timeout: 30000 } );
        await expect( row ).toContainText( `Tax ${ rate }` );
        await expect( this.page.locator( S.taxValue ).first() ).toContainText( amount );
    }

    /** Where a choice field's options sit on a frontend form (by the field's label). */
    async readChoiceGrid( label: string ): Promise<ChoiceGrid> {
        const row = this.page.locator( S.fieldRow( label ) ).first();
        await expect( row ).toBeVisible( { timeout: 30000 } );

        return row.evaluate( ( li ) => {
            const inputs = Array.from( li.querySelectorAll<HTMLInputElement>( 'input[type="radio"], input[type="checkbox"]' ) ).filter( ( i ) => i.getClientRects().length );
            const spots = inputs.map( ( i ) => i.getBoundingClientRect() ).map( ( r ) => [ Math.round( r.left ), Math.round( r.top ) ] );

            return { count: inputs.length, columns: new Set( spots.map( ( s ) => s[ 0 ] ) ).size, rows: new Set( spots.map( ( s ) => s[ 1 ] ) ).size };
        } );
    }

    /** The option labels of a dropdown field, in the order the form lists them. */
    async readDropdownOrder( label: string ): Promise<string[]> {
        await expect( this.page.locator( S.fieldRow( label ) ).first() ).toBeVisible( { timeout: 30000 } );
        const texts = await this.page.locator( S.fieldSelectOptions( label ) ).allInnerTexts();

        return texts.map( ( t ) => t.trim() ).filter( ( t ) => t && ! /Select/.test( t ) );
    }

    /** Submit a profile form as it is (nothing changed) and wait for the save request. */
    async doSaveProfileUnchanged( url: string ): Promise<void> {
        await this.openUrl( url );
        const submit = this.page.locator( S.profileUpdate ).last();
        await expect( submit ).toBeVisible( { timeout: 30000 } );

        // Classic posts to admin-ajax, the React form to the REST route.
        await Promise.all( [
            this.page.waitForResponse( ( r ) => 'POST' === r.request().method() && /admin-ajax\.php|wpuf\/v1\//.test( r.url() ) ),
            submit.click(),
        ] );
    }

    /** Account Security tab: "Set up" asks the server for a secret and shows the code input. */
    async doStartTwoFactorSetup( accountUrl: string ): Promise<void> {
        await this.openUrl( `${ accountUrl }${ accountUrl.includes( '?' ) ? '&' : '?' }section=security` );
        await expect( this.page.locator( S.twoFaStart ).first() ).toBeVisible( { timeout: 30000 } );

        const [ response ] = await Promise.all( [
            this.page.waitForResponse( ( r ) => 'POST' === r.request().method() && r.url().includes( 'admin-ajax.php' ) ),
            this.page.locator( S.twoFaStart ).first().click(),
        ] );
        const body = await response.json();

        expect( body.success, 'the setup request failed' ).toBe( true );
        expect( String( body.data?.secret || '' ), 'no secret came back' ).toMatch( /^[A-Z2-7]{16,}$/ );
        await expect( this.page.locator( S.twoFaCode ).first() ).toBeVisible();
    }

    /** Builder stage: the option grid of a choice field and a section heading's alignment. */
    async readBuilderLayout( formId: number, choiceLabel: string, sectionTitle: string ): Promise<{ grid: ChoiceGrid; align: string }> {
        await this.openAdminPage( 'wpuf-post-forms', `&action=edit&id=${ formId }` );
        await expect( this.page.getByText( sectionTitle ).first() ).toBeAttached( { timeout: 30000 } );

        return this.page.evaluate( ( [ label, title ] ) => {
            const rows = Array.from( document.querySelectorAll( 'li, [data-field-id], .wpuf-field-preview, [class*=field-wrap]' ) ).filter( ( li ) => {
                const l = li.querySelector( 'label, .wpuf-label' );

                return l && l.textContent?.trim().replace( /\s*\*$/, '' ) === label;
            } );
            // The smallest wrapper around the label is the field itself.
            const field = rows.sort( ( a, b ) => a.querySelectorAll( '*' ).length - b.querySelectorAll( '*' ).length )[ 0 ];
            const inputs = field ? Array.from( field.querySelectorAll<HTMLInputElement>( 'input[type="radio"], input[type="checkbox"]' ) ).filter( ( i ) => i.getClientRects().length ) : [];
            const spots = inputs.map( ( i ) => i.getBoundingClientRect() ).map( ( r ) => [ Math.round( r.left ), Math.round( r.top ) ] );
            const heading = Array.from( document.querySelectorAll( 'h1, h2, h3, h4, .wpuf-section-title' ) ).find( ( h ) => h.textContent?.trim() === title );

            return {
                grid: { count: inputs.length, columns: new Set( spots.map( ( s ) => s[ 0 ] ) ).size, rows: new Set( spots.map( ( s ) => s[ 1 ] ) ).size },
                align: heading ? getComputedStyle( heading ).textAlign : 'none',
            };
        }, [ choiceLabel, sectionTitle ] );
    }
}
