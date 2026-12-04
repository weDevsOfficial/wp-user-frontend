import { listParams, listUrl, profileUrl, queryFromSearch } from './urls';

const browse = { orderby: 'id', order: 'desc' };
const member = { id: 7, slug: 'jane doe' };

describe( 'user directory urls', () => {
    it( 'keeps only what differs from the directory defaults', () => {
        expect( listParams( { search: '', orderby: 'id', order: 'desc', page: 1 }, browse ) ).toEqual( {} );
        expect( listParams( { search: 'ann', orderby: 'display_name', order: 'asc', page: 3 }, browse ) ).toEqual( { search: 'ann', orderby: 'display_name', order: 'asc', dir_page: '3' } );
    } );

    it( 'builds list urls on the page, its own query kept', () => {
        expect( listUrl( { base: 'https://x.test/team/', pretty: true }, { search: 'a', page: 2 }, browse ) ).toBe( 'https://x.test/team/?search=a&dir_page=2' );
        expect( listUrl( { base: 'https://x.test/?page_id=5', pretty: false }, { page: 1 }, browse ) ).toBe( 'https://x.test/?page_id=5' );
    } );

    it( 'builds pretty and plain profile urls', () => {
        expect( profileUrl( { base: 'https://x.test/team/', pretty: true }, member, { page: 2 }, browse, 'posts' ) ).toBe( 'https://x.test/team/jane%20doe/?dir_page=2&tab=posts' );
        expect( profileUrl( { base: 'https://x.test/?page_id=5', pretty: false }, member, {}, browse ) ).toBe( 'https://x.test/?page_id=5&wpuf_user=7' );
    } );

    it( 'reads the list query back', () => {
        expect( queryFromSearch( '?search=a&dir_page=0&order=asc' ) ).toEqual( { search: 'a', search_by: '', orderby: '', order: 'asc', page: 1, az_letter: '', wpuf_tag: '', facets: {} } );
        expect( listParams( { search: 'eng', search_by: 'wpuf_team' }, browse ) ).toEqual( { search: 'eng', search_by: 'wpuf_team' } );
        expect( listParams( { search: '', search_by: 'wpuf_team' }, browse ) ).toEqual( {} );
    } );

    it( 'keeps the A-Z letter, tag and facets under the classic names', () => {
        const query = { page: 1, az_letter: 'M', wpuf_tag: 'php', facets: { gender: 'female', skills: [ 'php', 'js' ], empty: [] } };
        const url = listUrl( { base: 'https://x.test/team/?facets%5Bold%5D=1&keep=1', pretty: true }, query, browse );

        expect( url ).toBe( 'https://x.test/team/?keep=1&az_letter=M&wpuf_tag=php&facets%5Bgender%5D=female&facets%5Bskills%5D%5B%5D=php&facets%5Bskills%5D%5B%5D=js' );
        expect( queryFromSearch( new URL( url ).search ) ).toEqual( { search: '', search_by: '', orderby: '', order: '', page: 1, az_letter: 'M', wpuf_tag: 'php', facets: { gender: 'female', skills: [ 'php', 'js' ] } } );
    } );

    it( 'carries the filters into a profile url for the way back', () => {
        expect( profileUrl( { base: 'https://x.test/team/', pretty: true }, member, { wpuf_tag: 'php', facets: { g: 'f' } }, browse ) ).toBe( 'https://x.test/team/jane%20doe/?wpuf_tag=php&facets%5Bg%5D=f' );
    } );
} );
