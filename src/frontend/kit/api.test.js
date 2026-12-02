import apiFetch from '@wordpress/api-fetch';

import { getDirectoryMembers, uploadFile } from './api';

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

describe( 'getDirectoryMembers', () => {
    test( 'sends the A-Z letter, tag and facets as the classic directory does', async () => {
        await getDirectoryMembers( 4, { page: 2, az_letter: 'M', wpuf_tag: 'php', facets: { gender: 'female', skills: [ 'php', 'js' ] } } );

        expect( apiFetch ).toHaveBeenLastCalledWith( expect.objectContaining( {
            path: '/wpuf/v1/user-directories/4/members?page=2&az_letter=M&wpuf_tag=php&facets%5Bgender%5D=female&facets%5Bskills%5D%5B%5D=php&facets%5Bskills%5D%5B%5D=js',
        } ) );
    } );
} );
