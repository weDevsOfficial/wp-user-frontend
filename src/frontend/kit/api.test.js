import { uploadFile } from './api';

jest.mock( '@wordpress/api-fetch', () => () => Promise.resolve( {} ) );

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
