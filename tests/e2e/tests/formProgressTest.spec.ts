import { Browser, chromium, expect, test } from '@playwright/test';
import { faker } from '@faker-js/faker';
import { FormProgressPage, type ProgressSeed } from '../pages/formProgress';

/**
 * New UI: save progress of half-filled forms (wpuf-pro#2057) and the Image
 * Upload field's own-images picker (wpuf-pro#1990). Every case is judged by
 * what the screen shows and what the database holds.
 */
let browser: Browser;
let seed: ProgressSeed;
const run = faker.string.alphanumeric( 6 ).toLowerCase();

test.beforeAll( async () => {
    browser = await chromium.launch( { headless: ! process.env.HEADED } );
    seed = FormProgressPage.seed( run );
} );

test.afterAll( async () => {
    await browser.close();
} );

test.describe( 'Form progress and image picker', () => {
    test.describe.configure( { mode: 'serial' } );

    test( 'IPK0001 : The image picker lists only the user\'s own images and a reused image stays on its first post', { tag: [ '@Lite', '@Test_IPK0001' ] }, async () => {
        const page = await FormProgressPage.open( browser, { user: seed.user, pass: seed.pass } );
        const form = new FormProgressPage( page );

        await form.goto( seed.postPage );
        await form.openPicker();

        const titles = await form.pickerTitles();
        expect( titles.sort() ).toEqual( [ `Mine loose ${ run }`, `Mine on post ${ run }` ] );

        await form.pick( [ `Mine on post ${ run }` ] );
        await page.locator( 'form.wpuf-form-add [name="post_title"]' ).fill( `zz-progress reuse ${ run }` );
        await form.fillContentAndSubmit();

        const state = FormProgressPage.evalJson<{ stored: number[]; parent: number }>(
            `[ 'stored' => array_map( 'intval', (array) get_post_meta( get_posts( [ 'title' => 'zz-progress reuse ${ run }', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids' ] )[0], 'zz_photos', true ) ), 'parent' => (int) get_post( ${ seed.images[ 'mine-on-post' ] } )->post_parent ]`
        );
        expect( state.stored ).toEqual( [ seed.images[ 'mine-on-post' ] ] );
        expect( state.parent, 'the reused image keeps its first post' ).toBe( seed.firstPost );

        await page.context().close();
    } );

    test( 'SPR0001 : A guest\'s half-filled registration comes back without the password, only for that guest, and Start over clears it', { tag: [ '@Pro', '@Test_SPR0001' ] }, async () => {
        test.skip( ! FormProgressPage.evalJson<boolean>( "class_exists( 'WP_User_Frontend_Pro' )" ), 'registration forms need Pro' );

        const page = await FormProgressPage.open( browser );
        const form = new FormProgressPage( page );

        await form.goto( seed.regPage );
        await page.locator( 'form.wpuf-form-add [name="pass1"], form.wpuf-form-add input[type=password]' ).first().fill( 'Secret-Pass-123' );
        await form.typeAndWaitForSave( 'first_name', `Guest ${ run }` );

        await form.reload();
        await form.validateRestored( true );
        expect( await form.valueOf( 'first_name' ) ).toBe( `Guest ${ run }` );
        await expect( page.locator( 'form.wpuf-form-add input[type=password]' ).first() ).toHaveValue( '' );

        const stored = FormProgressPage.evalJson<number>( `(int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->postmeta} WHERE meta_value LIKE '%Secret-Pass-123%'" )` );
        expect( stored, 'the password is never stored' ).toBe( 0 );

        const other = await FormProgressPage.open( browser );
        const otherForm = new FormProgressPage( other );
        await otherForm.goto( seed.regPage );
        await otherForm.validateRestored( false );
        expect( await otherForm.valueOf( 'first_name' ) ).toBe( '' );
        await other.context().close();

        await form.startOver();
        await form.validateRestored( false );
        expect( await form.valueOf( 'first_name' ) ).toBe( '' );

        await page.context().close();
    } );

    test( 'SPR0002 : A logged-in user\'s half-filled post comes back and is gone once the post is sent', { tag: [ '@Lite', '@Test_SPR0002' ] }, async () => {
        const page = await FormProgressPage.open( browser, { user: seed.user, pass: seed.pass } );
        const form = new FormProgressPage( page );

        await form.goto( seed.postPage );
        await form.typeAndWaitForSave( 'post_title', `zz-progress half ${ run }` );
        await form.reload();
        await form.validateRestored( true );
        expect( await form.valueOf( 'post_title' ) ).toBe( `zz-progress half ${ run }` );

        await form.fillContentAndSubmit();
        await form.goto( seed.postPage );
        await form.validateRestored( false );
        expect( await form.valueOf( 'post_title' ) ).toBe( '' );

        await page.context().close();
    } );

    test( 'SPR0003 : The builder\'s Partial entries tab lists a half-filled form and deletes it', { tag: [ '@Lite', '@Test_SPR0003' ] }, async () => {
        const visitor = await FormProgressPage.open( browser, { user: seed.user, pass: seed.pass } );
        const visitorForm = new FormProgressPage( visitor );
        await visitorForm.goto( seed.postPage );
        await visitorForm.typeAndWaitForSave( 'post_title', `zz-progress left ${ run }` );
        await visitor.context().close();

        const page = await FormProgressPage.open( browser, { user: seed.admin, pass: seed.adminPass } );
        const form = new FormProgressPage( page );
        await form.openPartialEntries( seed.postForm );

        const rows = form.partialRows();
        await expect( rows.first() ).toContainText( seed.user );
        await expect( form.visitorTab( 'Users' ) ).toContainText( '1' );

        // Search by a typed value, and a filter that leaves nothing.
        await form.searchPartial( `left ${ run }` );
        await expect( rows ).toHaveCount( 1 );
        await form.visitorTab( 'Guests' ).click();
        await expect( page.getByText( 'No partial entry matches those filters' ) ).toBeVisible();
        await form.visitorTab( 'All' ).click();

        await form.rowAction( rows.first(), 'View values' );
        await expect( rows.nth( 1 ) ).toContainText( `zz-progress left ${ run }` );

        await form.rowAction( rows.first(), 'Delete' );
        await page.locator( '[data-wpuf-dialog] [data-slot="alert-dialog-action"]' ).click();
        await expect( page.getByText( 'No partial entry matches those filters' ) ).toBeVisible( { timeout: 15000 } );

        await page.context().close();
    } );
} );
