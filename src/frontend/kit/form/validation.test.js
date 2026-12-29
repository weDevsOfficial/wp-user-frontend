import { validateField } from './validation';

jest.mock( '@wordpress/i18n', () => ( {
    __: ( text ) => text,
    sprintf: ( format, ...args ) => {
        let i = 0;
        return format.replace( /%(\d+\$)?s/g, ( m, pos ) => String( pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ] ) );
    },
} ) );

describe( 'numeric range', () => {
    const field = { template: 'numeric_text_field', label: 'Hours per week', min_value_field: '1', max_value_field: '40' };

    it( 'refuses values outside min / max with a visible message', () => {
        expect( validateField( field, '50' ) ).toBe( 'Hours per week must be at most 40.' );
        expect( validateField( field, '0' ) ).toBe( 'Hours per week must be at least 1.' );
    } );

    it( 'accepts values in range, empty optional values and a 0 max (no maximum)', () => {
        expect( validateField( field, '20' ) ).toBe( '' );
        expect( validateField( field, '' ) ).toBe( '' );
        expect( validateField( { ...field, max_value_field: '0' }, '500' ) ).toBe( '' );
    } );
} );

describe( 'content limit', () => {
    const rich = { template: 'post_content', label: 'Body', content_restriction: '10', restriction_to: 'max', restriction_type: 'character' };

    it( 'counts a rich editor\'s text, not its markup, as the counter does', () => {
        expect( validateField( rich, '<p>hello</p>' ) ).toBe( '' );
        expect( validateField( rich, '<p>hello world!</p>' ) ).not.toBe( '' );
    } );

    it( 'counts words between any white space', () => {
        const note = { ...rich, template: 'textarea_field', content_restriction: '3', restriction_type: 'word' };

        expect( validateField( note, ' one  two\nthree ' ) ).toBe( '' );
        expect( validateField( note, 'one\ntwo\nthree\nfour' ) ).not.toBe( '' );
    } );

    it( 'counts a plain field as typed', () => {
        expect( validateField( { ...rich, template: 'text_field' }, '<b>hi</b>xx' ) ).not.toBe( '' );
    } );
} );

describe( 'messages', () => {
    it( 'quotes the label, says "required" for empty and "valid" only for a typed value', () => {
        const email = { template: 'email_address', label: 'E-Mail', required: 'yes' };

        expect( validateField( email, '' ) ).toBe( 'E-Mail is required.' );
        expect( validateField( email, 'nope' ) ).toBe( 'Enter a valid email address in E-Mail.' );
        expect( validateField( { template: 'featured_image', label: 'Set a Thumbnail', required: 'yes' }, [] ) ).toBe( 'Set a Thumbnail is required.' );
    } );
} );

describe( 'url', () => {
    const url = { template: 'website_url', label: 'Site' };

    it( 'refuses text without http(s)://', () => {
        expect( validateField( url, 'notaurl' ) ).toBe( 'Enter a web address starting with http:// or https:// in Site.' );
        expect( validateField( url, 'https://example.com/a' ) ).toBe( '' );
    } );
} );

describe( 'choices', () => {
    const options = [ { value: 'red', label: 'Red' }, { value: 'blue', label: 'Blue' } ];

    it( 'accepts only the field\'s options', () => {
        expect( validateField( { template: 'dropdown_field', label: 'Colour', options }, 'red' ) ).toBe( '' );
        expect( validateField( { template: 'dropdown_field', label: 'Colour', options }, 'green' ) ).toBe( 'Choose one of the options in Colour.' );
        expect( validateField( { template: 'checkbox_field', label: 'Colour', options }, [ 'red', 'pink' ] ) ).not.toBe( '' );
        expect( validateField( { template: 'radio_field', label: 'Colour', options: { red: 'Red' } }, 'red' ) ).toBe( '' );
    } );

    it( 'keeps a stored value whose option was removed (edit)', () => {
        expect( validateField( { template: 'checkbox_field', label: 'Colour', options, value: [ 'red', 'old' ] }, [ 'red', 'old' ] ) ).toBe( '' );
        expect( validateField( { template: 'dropdown_field', label: 'Colour', options, value: 'old' }, 'old' ) ).toBe( '' );
    } );

    it( 'skips a read-only field (it posts nothing)', () => {
        expect( validateField( { template: 'text_field', label: 'Code', required: 'yes', read_only: 'yes' }, '' ) ).toBe( '' );
    } );
} );
