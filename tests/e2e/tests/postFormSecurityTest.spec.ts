import { Browser, BrowserContext, Page, test, expect, chromium } from '@playwright/test';
import { BasicLoginPage } from '../pages/basicLogin';
import { PostFormPage } from '../pages/postForm';
import { PostFormGapsPage } from '../pages/postFormGaps';
import { Users, Urls } from '../utils/testData';
import { faker } from '@faker-js/faker';
import { configureSpecFailFast } from '../utils/specFailFast';
import { waitForSiteReady } from '../utils/siteReady';
import { wpCliAvailable, seedUserWithRole } from '../utils/wpEnvCli';

let browser: Browser;
let context: BrowserContext;
let page: Page;

test.beforeAll( async () => {
    browser = await chromium.launch();
    context = await browser.newContext();
    page = await context.newPage();

    page.on( 'dialog', async ( dialog ) => {
        await dialog.accept().catch( () => {} );
    } );
} );

test.describe( 'Post-Form-Security', () => {
    configureSpecFailFast();

    /**--------------------- SECURITY / API (§8.10) ---------------------**
     *
     * @TestScenario : [Form-save guards and escaping of admin-entered strings]
     *
     * The builder saves over REST (`POST wpuf/v1/admin/forms/{id}`): WordPress
     * cookie auth needs the REST nonce, and the route's permission check needs a
     * user who may edit the form (Platform\REST\Controllers\FormsController).
     * The admin-ajax save is registered only on a classic-UI site.
     *
     * @Test_PFG0100 : Saving without a nonce is refused
     *
     */

    const formName = `SEC Form ${ faker.string.alphanumeric( 5 ) }`;
    const pageSlug = `sec-form-${ faker.string.alphanumeric( 5 ) }`.toLowerCase();
    const xssPayload = '<script>window.qaXssFired = true;</script>';
    const labelMarker = `QA_LABEL_${ faker.string.alphanumeric( 5 ) }`;
    const subscriberLogin = `secsub${ faker.string.alphanumeric( 6 ) }`.toLowerCase();
    const subscriberPass = faker.internet.password( { length: 14 } );

    let formId: string;
    const saveUrl = () => `${ Urls.baseUrl }/?rest_route=/wpuf/v1/admin/forms/${ formId }`;
    const savePayload = ( title: string ) => ( { form_data: `wpuf_form_id=${ formId }&post_title=${ encodeURIComponent( title ) }` } );

    test( 'PFG0100 : Saving without a nonce is refused', { tag: [ '@Lite', '@Test_PFG0100' ] }, async () => {
        await waitForSiteReady( page, 15000 );
        await new BasicLoginPage( page ).basicLoginAndPluginVisit( Users.adminUsername, Users.adminPassword );

        const postForm = new PostFormPage( page );
        await postForm.createBlankFormPostForm( formName );

        const editor = new PostFormGapsPage( page );
        formId = await editor.getFormId();
        await editor.doAddField( 'Post Title' );
        await editor.doAddField( 'Post Content' );
        await editor.doAddField( 'Text' );
        await editor.doSaveForm();
        await postForm.createPageWithShortcode( `[wpuf_form id="${ formId }"]`, pageSlug );

        // Cookies alone are not a REST login: no nonce, no user, no save.
        const response = await page.request.post( saveUrl(), { form: savePayload( 'hijacked' ) } );

        expect( [ 401, 403 ], 'a nonce-less save must be refused' ).toContain( response.status() );
    } );

    test( 'PFG0104 : Script payloads in label / help / placeholder are escaped', { tag: [ '@Lite', '@Test_PFG0104' ] }, async () => {
        const editor = new PostFormGapsPage( page );
        await editor.openFormEditor( formId );
        await editor.doEditField( 'text_field' );
        await editor.validateLabelUpdatesStage( 'text_field', `${ labelMarker }${ xssPayload }` );
        await editor.validateHelpTextUpdatesStage( 'text_field', `help ${ xssPayload }`, 'help' );
        await editor.doExpandAdvancedOptions();
        await editor.doSetFieldOptionInput( 'Placeholder Text', `hint ${ xssPayload }` );
        await editor.doSaveForm();

        await editor.openFrontendForm( pageSlug );

        // The payload is visible as text, never executed.
        const fired = await page.evaluate( () => ( window as any ).qaXssFired === true );
        expect( fired, 'a field option payload executed on the frontend' ).toBeFalsy();
        // The form always carries WPUF's own inline bootstrap script; only the payload counts.
        expect( await page.locator( '//form[contains(@class,"wpuf-form")]//script[contains(.,"qaXssFired")]' ).count() ).toBe( 0 );
        await editor.validateFrontendText( labelMarker );
    } );

    test( 'PFG0105 : Script payloads in the unauthorized messages are escaped', { tag: [ '@Pro', '@Test_PFG0105' ] }, async () => {
        const editor = new PostFormGapsPage( page );
        await editor.openFormEditor( formId );
        await editor.doOpenSettingsSection( 'General' );
        test.skip( ! await editor.isSettingAvailable( 'view_control_role_enabled' ), 'View Control requires wpuf-pro' );
        test.skip( ! wpCliAvailable(), 'Needs wp-cli to seed a blocked viewer' );

        const marker = `QA_MSG_${ faker.string.alphanumeric( 5 ) }`;
        await editor.doEnableRoleViewControl( 'Editor', `${ marker }${ xssPayload }` );

        const title = `SEC Post ${ faker.string.alphanumeric( 5 ) }`;
        await editor.openFrontendForm( pageSlug );
        await editor.doSubmitFrontendPost( title, faker.lorem.paragraph() );
        const postUrl = page.url().split( '?' )[ 0 ];

        seedUserWithRole( subscriberLogin, `${ subscriberLogin }@example.test`, subscriberPass, 'subscriber' );

        await editor.withUser( subscriberLogin, subscriberPass, async ( subscriberPage ) => {
            await subscriberPage.goto( postUrl );
            await expect( subscriberPage.locator( '//div[contains(@class,"wpuf-restricted-content")]' ).first() ).toContainText( marker );
            expect( await subscriberPage.evaluate( () => ( window as any ).qaXssFired === true ) ).toBeFalsy();
        } );

        await editor.openFormEditor( formId );
        await editor.doDisableViewControl();
    } );
} );
