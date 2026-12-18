import { captchaHtml, withFieldHtml } from './captchaSlots';

describe( 'server-rendered captcha slots', () => {
    const fields = [
        { name: 'title', template: 'post_title' },
        { name: 'cols', template: 'column_field', inner_fields: { 'column-1': [ { name: 'rs', template: 'really_simple_captcha', server_rendered: true, html: '<img src="old.png">' } ] } },
    ];

    test( 'finds the captcha markup, also inside columns', () => {
        expect( captchaHtml( [ fields[ 0 ], fields[ 1 ], ...fields[ 1 ].inner_fields[ 'column-1' ] ] ) ).toEqual( { rs: '<img src="old.png">' } );
    } );

    test( 'puts fresh markup in place and leaves other fields as they are', () => {
        const next = withFieldHtml( fields, { rs: '<img src="new.png">' } );

        expect( next[ 0 ] ).toBe( fields[ 0 ] );
        expect( next[ 1 ].inner_fields[ 'column-1' ][ 0 ].html ).toBe( '<img src="new.png">' );
        expect( fields[ 1 ].inner_fields[ 'column-1' ][ 0 ].html ).toBe( '<img src="old.png">' );
    } );
} );
