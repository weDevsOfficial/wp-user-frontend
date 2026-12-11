/**
 * @jest-environment jsdom
 */

import { insertIntoField, parseMergeTags } from './MergeTagMenu';

describe( 'parseMergeTags', () => {
    it( 'reads a settings mail body help (<code> tags)', () => {
        const parts = parseMergeTags( 'This sets the body of the emails sent to users before the subscription pack is expired. <br><strong>You may use: </strong><code>{username}</code><code>{sub_pack_name}</code>' );

        expect( parts.intro ).toBe( 'This sets the body of the emails sent to users before the subscription pack is expired.' );
        expect( parts.tags.map( ( item ) => item.tag ) ).toEqual( [ '{username}', '{sub_pack_name}' ] );
    } );

    it( 'keeps a help that says more than the tags', () => {
        expect( parseMergeTags( 'Body. <strong>You may use:</strong> <code>{username}</code> or <a href="#">read more</a>' ) ).toBeNull();
    } );

    it( 'reads the builder notification pills with pattern examples', () => {
        const parts = parseMergeTags( `<h4 class="wpuf-m-0">You may use in to, subject & message:</h4>
            <p><span data-clipboard-text="{post_title}" class="wpuf-pill-green">{post_title}</span>
            <span data-clipboard-text="{sitename}" class="wpuf-pill-green">{sitename}</span>
            <span class="wpuf-pill-green">{custom_meta_key}</span>
            e.g: <span class="wpuf-pill-green">{custom_website_url}</span> for <i>website_url</i> meta field
            <br><span class="wpuf-pill-green">{taxonomy_slug}</span>
            e.g: <span class="wpuf-pill-green">{taxonomy_post_tag}</span> for the terms of the <i>post_tag</i> taxonomy</p>` );

        expect( parts.title ).toBe( 'You may use in to, subject & message:' );
        expect( parts.tags ).toEqual( [
            { tag: '{post_title}', hint: '' },
            { tag: '{sitename}', hint: '' },
            { tag: '{custom_meta_key}', hint: '{custom_website_url} for website_url meta field' },
            { tag: '{taxonomy_slug}', hint: '{taxonomy_post_tag} for the terms of the post_tag taxonomy' },
        ] );
    } );

    it( 'reads plain "You may use:" text', () => {
        const parts = parseMergeTags( 'You may use: {post_author} {post_url} {blogname}' );

        expect( parts.intro ).toBe( '' );
        expect( parts.tags.map( ( item ) => item.tag ) ).toEqual( [ '{post_author}', '{post_url}', '{blogname}' ] );
    } );

    it( 'keeps a sentence that names tags and lists them too', () => {
        const parts = parseMergeTags( 'The body of the email sent to guest users. Keep the <code>{activation_link}</code> placeholder; you can also use {sitename}.' );

        expect( parts.intro ).toContain( 'Keep the <code>{activation_link}</code> placeholder' );
        expect( parts.tags.map( ( item ) => item.tag ) ).toEqual( [ '{activation_link}', '{sitename}' ] );
    } );

    it( 'returns null for help without tags', () => {
        expect( parseMergeTags( 'Just a sentence.' ) ).toBeNull();
        expect( parseMergeTags( '' ) ).toBeNull();
    } );
} );

describe( 'insertIntoField', () => {
    it( 'puts the text at the cursor and fires input', () => {
        const el = document.createElement( 'textarea' );
        document.body.appendChild( el );
        el.value = 'Hello  there';
        el.setSelectionRange( 6, 6 );
        const seen = jest.fn();
        el.addEventListener( 'input', seen );

        insertIntoField( el, '{username}' );

        expect( el.value ).toBe( 'Hello {username} there' );
        expect( el.selectionStart ).toBe( 16 );
        expect( seen ).toHaveBeenCalledTimes( 1 );
    } );
} );
