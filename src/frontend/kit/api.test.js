import apiFetch from '@wordpress/api-fetch';

import { getDirectoryMembers, saveDraft, submitForm, uploadFile } from './api';

jest.mock( '@wordpress/api-fetch', () => jest.fn( () => Promise.resolve( {} ) ) );

/** A fake XMLHttpRequest that answers with the given status and body. */
const fakeXhr = ( status, responseText ) => {
    global.window = global.window || {};
    global.window.FormData = class {
        append() {}
    };
    global.window.XMLHttpRequest = class {
        constructor() {
            this.listeners = {};
            this.status = status;
            this.responseText = responseText;
        }

        open() {}

        setRequestHeader() {}

        addEventListener( name, callback ) {
            this.listeners[ name ] = callback;
        }

        send() {
            this.listeners.load();
        }
    };
};

describe( 'uploadFile', () => {
    test( 'a 413 from the web server says the file is too big', async () => {
        fakeXhr( 413, '<html>413 Request Entity Too Large</html>' );

        await expect( uploadFile( '/uploads', { name: 'big.jpg' } ) ).rejects.toMatchObject( { code: 'too_large', status: 413 } );
    } );

    test( 'a WordPress error keeps its message', async () => {
        fakeXhr( 400, JSON.stringify( { code: 'wpuf_upload', message: 'Not allowed', data: { status: 400 } } ) );

        await expect( uploadFile( '/uploads', { name: 'a.jpg' } ) ).rejects.toMatchObject( { message: 'Not allowed', code: 'wpuf_upload' } );
    } );
} );

describe( 'uploadFile nonce', () => {
    test( 'uses the nonce apiFetch keeps current, and refreshes an expired one once', async () => {
        const sent = [];
        const answers = [
            [ 403, JSON.stringify( { code: 'rest_cookie_invalid_nonce', message: 'Cookie check failed', data: { status: 403 } } ) ],
            [ 200, JSON.stringify( { id: 7 } ) ],
        ];

        fakeXhr( 0, '' );
        global.window.XMLHttpRequest = class {
            constructor() {
                this.listeners = {};
            }

            open() {}

            setRequestHeader( name, value ) {
                sent.push( value );
            }

            addEventListener( name, callback ) {
                this.listeners[ name ] = callback;
            }

            send() {
                [ this.status, this.responseText ] = answers.shift();
                this.listeners.load();
            }
        };
        global.window.wpApiSettings = { nonce: 'page-load' };
        global.window.fetch = jest.fn( () => Promise.resolve( { ok: true, text: () => Promise.resolve( 'fresh' ) } ) );
        apiFetch.nonceMiddleware = { nonce: 'current' };
        apiFetch.nonceEndpoint = '/wp-admin/admin-ajax.php?action=rest-nonce';

        await expect( uploadFile( '/uploads', { name: 'a.jpg' } ) ).resolves.toEqual( { id: 7 } );
        expect( sent ).toEqual( [ 'current', 'fresh' ] );
        expect( apiFetch.nonceMiddleware.nonce ).toBe( 'fresh' );

        delete global.window.wpApiSettings;
        delete apiFetch.nonceMiddleware;
        delete apiFetch.nonceEndpoint;
    } );
} );

describe( 'getDirectoryMembers', () => {
    test( 'sends the A-Z letter, tag and facets as the classic directory does', async () => {
        await getDirectoryMembers( 4, { page: 2, az_letter: 'M', wpuf_tag: 'php', facets: { gender: 'female', skills: [ 'php', 'js' ] } } );

        expect( apiFetch ).toHaveBeenLastCalledWith( expect.objectContaining( {
            path: '/wpuf/v1/user-directories/4/members?page=2&az_letter=M&wpuf_tag=php&facets%5Bgender%5D=female&facets%5Bskills%5D%5B%5D=php&facets%5Bskills%5D%5B%5D=js',
        } ) );
    } );
} );

describe( 'saveDraft', () => {
    test( 'a request that never answers gives up with an error, so the form unlocks', async () => {
        apiFetch.mockImplementationOnce( ( { signal } ) => new Promise( ( resolve, reject ) => {
            signal.addEventListener( 'abort', () => reject( Object.assign( new Error( 'aborted' ), { name: 'AbortError' } ) ) );
        } ) );

        await expect( saveDraft( 3, {}, 10 ) ).rejects.toMatchObject( { code: 'timeout', message: expect.stringContaining( 'draft could not be saved' ) } );
    } );

    test( 'a server error keeps its message', async () => {
        apiFetch.mockImplementationOnce( () => Promise.reject( { code: 'wpuf_draft', message: 'Invalid form.', data: { status: 403 } } ) );

        await expect( saveDraft( 3, {} ) ).rejects.toMatchObject( { code: 'wpuf_draft', message: 'Invalid form.', status: 403 } );
    } );
} );

describe( 'submitForm', () => {
    beforeEach( () => apiFetch.mockClear() );

    test( 'an expired form nonce is renewed from the schema and the submit sent once more', async () => {
        apiFetch
            .mockImplementationOnce( () => Promise.reject( { code: 'wpuf_submit_expired', message: 'expired', data: { status: 403 } } ) )
            .mockImplementationOnce( () => Promise.resolve( { nonces: { submit: 'fresh' } } ) )
            .mockImplementationOnce( () => Promise.resolve( { post_id: 7 } ) );

        await expect( submitForm( 5, { post_title: 'Kept', wpuf_nonce: 'old' } ) ).resolves.toEqual( { post_id: 7 } );
        expect( apiFetch.mock.calls[ 1 ][ 0 ].path ).toBe( '/wpuf/v1/forms/5/schema' );
        expect( apiFetch.mock.calls[ 2 ][ 0 ].data ).toEqual( { post_title: 'Kept', wpuf_nonce: 'fresh' } );
    } );

    test( 'any other error is not retried', async () => {
        apiFetch.mockImplementationOnce( () => Promise.reject( { code: 'wpuf_invalid', message: 'bad', data: { status: 400 } } ) );

        await expect( submitForm( 5, { wpuf_nonce: 'old' } ) ).rejects.toMatchObject( { code: 'wpuf_invalid' } );
        expect( apiFetch ).toHaveBeenCalledTimes( 1 );
    } );
} );
