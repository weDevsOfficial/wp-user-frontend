import { expect, type Browser, type Page } from '@playwright/test';
import { Urls } from '../utils/testData';
import { wpLoginForm } from '../utils/wpLoginForm';
import { aiWp } from './aiFormBuilder';

/**
 * Save progress (wpuf-pro#2057) and the Image Upload field's own-images
 * picker (wpuf-pro#1990) on the new UI: seeding through WP-CLI, the visitor
 * and admin screens, and checks of what the database holds.
 */
const S = {
    restored: '.wpuf-progress-restored',
    startOver: '.wpuf-progress-restored button.wpuf-progress-start-over',
    field: ( name: string ) => `form.wpuf-form-add [name="${ name }"]`,
    submit: 'form.wpuf-form-add [type=submit]',
    pickerButton: 'a.wpuf-media-library-picker',
    picker: 'dialog.wpuf-image-picker',
    pickerTile: ( title: string ) => `dialog.wpuf-image-picker li button[title="${ title }"]`,
    pickerTiles: 'dialog.wpuf-image-picker li button',
    partialTab: '[data-testid="builder-tab-partial-entries"]',
};

export type ProgressSeed = {
    postForm: number;
    postPage: string;
    regForm: number;
    regPage: string;
    user: string;
    pass: string;
    admin: string;
    adminPass: string;
    images: Record<string, number>;
    firstPost: number;
};

/** The JSON line a `wp eval` printed (wp-env adds status lines around it). */
const json = <T>( out: string ): T => {
    for ( const row of out.split( '\n' ).map( ( line ) => line.replace( /✔.*$/, '' ).trim() ) ) {
        try {
            if ( row ) {
                return JSON.parse( row ) as T;
            }
        } catch {
            // A wp-env status line.
        }
    }

    return null as T;
};

export class FormProgressPage {
    constructor( private page: Page ) {}

    /**
     * Forms, pages, users and images for the specs (idempotent per run id).
     */
    static seed( run: string ): ProgressSeed {
        const php = `
            $run = '${ run }';
            update_option( 'wpuf_general', array_merge( (array) get_option( 'wpuf_general', [] ), [ 'admin_ui' => 'new' ] ) );
            $user = function ( $login, $pass, $role ) { $u = get_user_by( 'login', $login ); $id = $u ? $u->ID : wp_insert_user( [ 'user_login' => $login, 'user_email' => $login . '@example.test', 'user_pass' => $pass, 'role' => $role ] ); return (int) $id; };
            $me = $user( "zzpm$run", "Pm-$run-pass!", 'subscriber' );
            $other = $user( "zzpo$run", "Po-$run-pass!", 'subscriber' );
            $user( "zzpa$run", "Pa-$run-pass!", 'administrator' );
            $field = function ( $form, $order, $settings ) { wp_insert_post( [ 'post_type' => 'wpuf_input', 'post_parent' => $form, 'post_status' => 'publish', 'menu_order' => $order, 'post_content' => maybe_serialize( $settings + [ 'is_meta' => 'yes', 'required' => 'no', 'wpuf_cond' => [ 'condition_status' => 'no' ] ] ) ] ); };
            $post_form = wpuf_create_sample_form( "zz-progress post $run", 'wpuf_forms' );
            $s = get_post_meta( $post_form, 'wpuf_form_settings', true );
            $s = array_merge( (array) $s, [ 'post_status' => 'publish', 'save_progress' => 'true', 'save_progress_days' => '7', 'roles' => [ 'subscriber', 'administrator' ], 'post_permission' => 'role_base' ] );
            update_post_meta( $post_form, 'wpuf_form_settings', $s );
            $field( $post_form, 90, [ 'input_type' => 'image_upload', 'template' => 'image_upload', 'name' => 'zz_photos', 'label' => 'Photos', 'count' => '3', 'max_size' => '2048', 'media_library' => 'yes', 'button_label' => 'Select Image', 'id' => 9901 ] );
            $reg_form = wp_insert_post( [ 'post_type' => 'wpuf_profile', 'post_status' => 'publish', 'post_title' => "zz-progress reg $run" ] );
            update_post_meta( $reg_form, 'wpuf_form_settings', [ 'role' => 'subscriber', 'reg_redirect_to' => 'same', 'registration_success' => 'Registered', 'submit_text' => 'Register', 'wpuf_user_status' => 'approved', 'save_progress' => 'true', 'save_progress_days' => '7' ] );
            $field( $reg_form, 1, [ 'input_type' => 'text', 'template' => 'first_name', 'name' => 'first_name', 'label' => 'First Name', 'id' => 9902 ] );
            $field( $reg_form, 2, [ 'input_type' => 'email', 'template' => 'user_email', 'name' => 'user_email', 'label' => 'Email', 'required' => 'yes', 'id' => 9903 ] );
            $field( $reg_form, 3, [ 'input_type' => 'password', 'template' => 'password', 'name' => 'password', 'label' => 'Password', 'required' => 'yes', 'min_length' => '5', 'repeat_pass' => 'yes', 're_pass_label' => 'Confirm Password', 'id' => 9904 ] );
            $page = function ( $slug, $content ) { $p = get_page_by_path( $slug ); return $p ? $p->ID : wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $slug, 'post_name' => $slug, 'post_content' => $content ] ); };
            $post_page = $page( "zz-progress-post-$run", "[wpuf_form id=\\"$post_form\\"]" );
            $reg_page = $page( "zz-progress-reg-$run", "[wpuf_profile type=\\"registration\\" id=\\"$reg_form\\"]" );
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $img = function ( $author, $parent, $label ) { $up = wp_upload_dir(); $f = $up['path'] . '/' . sanitize_title( $label ) . '.jpg'; $im = imagecreatetruecolor( 200, 150 ); imagefill( $im, 0, 0, imagecolorallocate( $im, 40, 120, 160 ) ); imagejpeg( $im, $f, 80 ); $id = wp_insert_attachment( [ 'post_title' => $label, 'post_mime_type' => 'image/jpeg', 'post_author' => $author ], $f, $parent ); wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $f ) ); return (int) $id; };
            $first = wp_insert_post( [ 'post_title' => "zz-progress first $run", 'post_status' => 'publish', 'post_author' => $me ] );
            $theirs_post = wp_insert_post( [ 'post_title' => "zz-progress theirs $run", 'post_status' => 'publish', 'post_author' => $other ] );
            $images = [ 'mine-on-post' => $img( $me, $first, "Mine on post $run" ), 'mine-loose' => $img( $me, 0, "Mine loose $run" ), 'theirs' => $img( $other, 0, "Theirs $run" ), 'theirs-on-post' => $img( $other, $theirs_post, "Theirs on post $run" ) ];
            echo wp_json_encode( [ 'postForm' => $post_form, 'postPage' => get_permalink( $post_page ), 'regForm' => $reg_form, 'regPage' => get_permalink( $reg_page ), 'user' => "zzpm$run", 'pass' => "Pm-$run-pass!", 'admin' => "zzpa$run", 'adminPass' => "Pa-$run-pass!", 'images' => $images, 'firstPost' => $first ] );
        `;

        return json<ProgressSeed>( aiWp( [ 'eval', php ], true ) );
    }

    /** A PHP expression's JSON result on the site (plugins loaded). */
    static evalJson<T>( php: string ): T {
        return json<T>( aiWp( [ 'eval', `echo wp_json_encode( ${ php } );` ], true ) );
    }

    /** A new browser context, logged in as the user when given. */
    static async open( browser: Browser, login?: { user: string; pass: string } ): Promise<Page> {
        const context = await browser.newContext( { ignoreHTTPSErrors: true, viewport: { width: 1280, height: 900 } } );
        const page = await context.newPage();

        if ( login ) {
            await wpLoginForm( page, Urls.baseUrl, login.user, login.pass );
        }

        return page;
    }

    async goto( url: string ) {
        await this.page.goto( url + ( url.includes( '?' ) ? '&' : '?' ) + 'v=' + Date.now() );
        await expect( this.page.locator( 'form.wpuf-form-add' ) ).toBeVisible( { timeout: 30000 } );
    }

    /** Type into a field and wait for the save request (the hook saves a few seconds after typing stops). */
    async typeAndWaitForSave( name: string, value: string ) {
        const saved = this.page.waitForResponse( ( response ) => /\/progress/.test( response.url() ) && 'GET' !== response.request().method() && response.ok(), { timeout: 20000 } );
        await this.page.locator( S.field( name ) ).first().fill( value );
        await saved;
    }

    async valueOf( name: string ) {
        return this.page.locator( S.field( name ) ).first().inputValue();
    }

    async reload() {
        await this.page.reload();
        await expect( this.page.locator( 'form.wpuf-form-add' ) ).toBeVisible( { timeout: 30000 } );
    }

    async validateRestored( shown: boolean ) {
        await expect( this.page.locator( S.restored ) ).toHaveCount( shown ? 1 : 0, { timeout: 15000 } );
    }

    async startOver() {
        await Promise.all( [ this.page.waitForLoadState( 'load' ), this.page.locator( S.startOver ).click() ] );
        await expect( this.page.locator( 'form.wpuf-form-add' ) ).toBeVisible( { timeout: 30000 } );
    }

    async fillContentAndSubmit() {
        const textarea = this.page.locator( S.field( 'post_content' ) );

        if ( await textarea.count() && await textarea.first().isVisible() ) {
            await textarea.first().fill( 'Body text' );
        } else {
            await this.page.locator( 'form.wpuf-form-add [contenteditable="true"]' ).first().click();
            await this.page.keyboard.type( 'Body text' );
        }

        await Promise.all( [ this.page.waitForURL( ( url ) => ! /zz-progress-post/.test( url.toString() ), { timeout: 30000 } ), this.page.locator( S.submit ).last().click() ] );
    }

    async openPicker() {
        await this.page.locator( S.pickerButton ).click();
        await expect( this.page.locator( S.picker ) ).toBeVisible();
        await expect( this.page.locator( S.pickerTiles ).first() ).toBeVisible( { timeout: 15000 } );
    }

    async pickerTitles(): Promise<string[]> {
        return this.page.locator( S.pickerTiles ).evaluateAll( ( buttons ) => buttons.map( ( button ) => button.getAttribute( 'title' ) || '' ) );
    }

    async pick( titles: string[] ) {
        for ( const title of titles ) {
            await this.page.locator( S.pickerTile( title ) ).click();
        }

        await this.page.locator( S.picker ).getByRole( 'button', { name: 'Use selected' } ).click();
        await expect( this.page.locator( S.picker ) ).toBeHidden();
    }

    /** The builder's Partial entries tab of a form (logged-in admin). */
    async openPartialEntries( formId: number ) {
        await this.page.goto( `${ Urls.baseUrl }/wp-admin/admin.php?page=wp-user-frontend&v=${ Date.now() }#/post-forms/${ formId }/edit?tab=partial` );
        await expect( this.page.locator( S.partialTab ) ).toHaveAttribute( 'aria-selected', 'true', { timeout: 30000 } );
        await this.page.keyboard.press( 'Escape' ).catch( () => {} );
    }

    visitorTab( name: 'All' | 'Users' | 'Guests' ) {
        return this.page.getByRole( 'tab', { name: new RegExp( `^${ name }` ) } );
    }

    async searchPartial( text: string ) {
        const loaded = this.page.waitForResponse( ( response ) => /partial-entries/.test( response.url() ) && /search=/.test( response.url() ), { timeout: 15000 } );
        await this.page.getByRole( 'searchbox', { name: 'Search entries' } ).fill( text );
        await loaded;
    }

    /** Pick an item of a row's Actions menu. */
    async rowAction( row: ReturnType<Page['locator']>, item: string ) {
        await row.locator( 'button[aria-label^="Actions"]' ).click();
        await this.page.getByRole( 'menuitem', { name: item } ).click();
    }

    partialRows() {
        return this.page.locator( '.wpuf-page-enter' ).filter( { hasText: 'Partial entries' } ).locator( 'tbody > tr' );
    }
}
