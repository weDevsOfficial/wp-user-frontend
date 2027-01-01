import { rowError, validateField } from './validation';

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

describe( 'required fields inside a Repeat Field', () => {
    const name = { template: 'text_field', name: 'name', label: 'Name', required: 'yes' };
    const pick = { template: 'dropdown_field', name: 'pick', label: 'Pick', required: 'yes', options: [ { value: 'a', label: 'A' } ] };
    const note = { template: 'text_field', name: 'note', label: 'Note', required: 'no' };
    const field = { template: 'repeat_field', name: 'rows', label: 'Rows', inner_fields: [ name, pick, note ] };

    it( 'are checked in every entry, the first one too when nothing was typed', () => {
        expect( validateField( field, '' ) ).toBe( 'Name is required.' );
        expect( validateField( field, [ { name: 'x', pick: 'a' }, { name: ' ', pick: 'a' } ] ) ).toBe( 'Name is required.' );
        expect( validateField( field, [ { name: 'x', pick: '-1' } ] ) ).toBe( 'Pick is required.' );
        expect( validateField( field, [ { name: 'x', pick: 'a' }, { name: '0', pick: 'a' } ] ) ).toBe( '' );
    } );

    it( 'a phone with only its country chosen is empty', () => {
        const phone = { template: 'phone_field', name: 'phone', label: 'Phone', required: 'yes' };

        expect( rowError( phone, { code: 'bd', number: '' } ) ).toBe( 'Phone is required.' );
        expect( rowError( phone, { code: 'bd', number: '1700000000' } ) ).toBe( '' );
        expect( rowError( phone, '+8801700000000' ) ).toBe( '' );
    } );

    it( 'not when a condition may hide them, nor what an entry does not store', () => {
        expect( rowError( { ...name, wpuf_cond: { condition_status: 'yes' } }, '' ) ).toBe( '' );
        expect( rowError( { ...name, template: 'image_upload' }, '' ) ).toBe( '' );
        expect( rowError( note, '' ) ).toBe( '' );
    } );

    it( 'an old one without inner fields has none', () => {
        expect( validateField( { ...field, inner_fields: [] }, '' ) ).toBe( '' );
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
