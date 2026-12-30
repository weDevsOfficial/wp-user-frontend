/**
 * @jest-environment jsdom
 */
/**
 * useSaveProgress (wpuf-pro#2057): opening a restored form saves nothing; a
 * real change saves (a step change at once, typing after a pause).
 */
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { createElement } from '@wordpress/element';

jest.mock( '../api', () => ( { saveProgress: jest.fn( () => Promise.resolve( {} ) ) } ) );

import { saveProgress } from '../api';
import useSaveProgress, { withProgress } from './progress';

global.IS_REACT_ACT_ENVIRONMENT = true;

const schema = { id: 7, save_progress: { enabled: true, nonce: 'n' } };
const all = [ { name: 'title', template: 'post_title' }, { name: 'pass', template: 'password' } ];

function Probe( { form, startStep } ) {
    useSaveProgress( schema, form, true, startStep );

    return null;
}

const mount = () => {
    const root = createRoot( document.createElement( 'div' ) );

    const render = ( form, startStep = 0 ) => act( () => root.render( createElement( Probe, { form: { all, ...form }, startStep } ) ) );

    render.unmount = () => act( () => root.unmount() );

    return render;
};

beforeEach( () => {
    jest.useFakeTimers();
    saveProgress.mockClear();
} );

test( 'a restored form (values and step) is not saved again', async () => {
    const render = mount();

    await render( { values: { title: 'Saved', pass: 'x' }, step: 0 }, 2 );
    await render( { values: { title: 'Saved', pass: 'x' }, step: 2 }, 2 ); // the body restores the step
    await act( () => jest.advanceTimersByTime( 5000 ) );

    expect( saveProgress ).not.toHaveBeenCalled();
} );

test( 'typing saves after a pause, a step change at once, never the password', async () => {
    const render = mount();

    await render( { values: { title: '' }, step: 0 } );
    await render( { values: { title: 'Hello', pass: 'secret' }, step: 0 } );
    expect( saveProgress ).not.toHaveBeenCalled();
    await act( () => jest.advanceTimersByTime( 3000 ) );
    expect( saveProgress ).toHaveBeenCalledTimes( 1 );
    expect( saveProgress.mock.calls[ 0 ][ 2 ] ).toEqual( { title: 'Hello' } );

    await render( { values: { title: 'Hello', pass: 'secret' }, step: 1 } );
    expect( saveProgress ).toHaveBeenCalledTimes( 2 );
    expect( saveProgress.mock.calls[ 1 ][ 3 ] ).toBe( 1 );

    // Nothing changed since: no more saves.
    await act( () => jest.advanceTimersByTime( 5000 ) );
    expect( saveProgress ).toHaveBeenCalledTimes( 2 );
} );

test( 'a save refused for the limit goes again later, with what is in the form then', async () => {
    const render = mount();

    saveProgress.mockImplementationOnce( () => Promise.reject( { status: 429 } ) );
    await render( { values: { title: '' }, step: 0 } );
    await render( { values: { title: 'Hello' }, step: 0 } );
    await act( async () => jest.advanceTimersByTime( 3000 ) );
    expect( saveProgress ).toHaveBeenCalledTimes( 1 );

    await act( async () => jest.advanceTimersByTime( 18000 ) );
    await render( { values: { title: 'Hello you' }, step: 0 } );
    await act( async () => jest.advanceTimersByTime( 2000 ) );
    expect( saveProgress ).toHaveBeenCalledTimes( 2 );
    expect( saveProgress.mock.calls[ 1 ][ 2 ] ).toEqual( { title: 'Hello you' } );
} );

test( 'three tries in a row at most, and the next change saves again', async () => {
    const render = mount();

    saveProgress.mockImplementation( () => Promise.reject( { status: 429 } ) );
    await render( { values: { title: '' }, step: 0 } );
    await render( { values: { title: 'Hello' }, step: 0 } );

    for ( let i = 0; i < 10; i++ ) {
        await act( async () => jest.advanceTimersByTime( 20000 ) );
    }

    expect( saveProgress ).toHaveBeenCalledTimes( 4 );

    saveProgress.mockImplementation( () => Promise.resolve( {} ) );
    await render( { values: { title: 'Hello you' }, step: 0 } );
    await act( async () => jest.advanceTimersByTime( 3000 ) );
    expect( saveProgress ).toHaveBeenCalledTimes( 5 );
} );

test( 'changes refused while the visitor types on do not use up the tries of the last one', async () => {
    const render = mount();

    saveProgress.mockImplementation( () => Promise.reject( { status: 429 } ) );
    await render( { values: { title: '' }, step: 0 } );

    for ( let i = 1; i <= 5; i++ ) {
        await render( { values: { title: 'change ' + i }, step: 0 } );
        await act( async () => jest.advanceTimersByTime( 3500 ) );
    }

    expect( saveProgress ).toHaveBeenCalledTimes( 5 );

    saveProgress.mockImplementation( () => Promise.resolve( {} ) );
    await act( async () => jest.advanceTimersByTime( 20000 ) );
    expect( saveProgress ).toHaveBeenCalledTimes( 6 );
    expect( saveProgress.mock.calls[ 5 ][ 2 ] ).toEqual( { title: 'change 5' } );
} );

test( 'an older save refused late does not send the newer one again', async () => {
    const render = mount();
    let refuse;

    saveProgress.mockImplementationOnce( () => new Promise( ( resolve, reject ) => {
        refuse = reject;
    } ) );
    await render( { values: { title: '' }, step: 0 } );
    await render( { values: { title: 'one' }, step: 0 } );
    await act( async () => jest.advanceTimersByTime( 3000 ) );
    await render( { values: { title: 'two' }, step: 0 } );
    await act( async () => jest.advanceTimersByTime( 3000 ) );
    await act( async () => refuse( { status: 429 } ) );
    await act( async () => jest.advanceTimersByTime( 60000 ) );
    expect( saveProgress ).toHaveBeenCalledTimes( 2 );
} );

test( 'a refusal that arrives after the form is gone sends nothing', async () => {
    const render = mount();
    let refuse;

    saveProgress.mockImplementationOnce( () => new Promise( ( resolve, reject ) => {
        refuse = reject;
    } ) );
    await render( { values: { title: '' }, step: 0 } );
    await render( { values: { title: 'Hello' }, step: 0 } );
    await act( async () => jest.advanceTimersByTime( 3000 ) );
    await render.unmount();
    await act( async () => refuse( { status: 429 } ) );
    await act( async () => jest.advanceTimersByTime( 60000 ) );
    expect( saveProgress ).toHaveBeenCalledTimes( 1 );
} );

test( 'any other refusal is not sent again', async () => {
    const render = mount();

    saveProgress.mockImplementationOnce( () => Promise.reject( { status: 403 } ) );
    await render( { values: { title: '' }, step: 0 } );
    await render( { values: { title: 'Hello' }, step: 0 } );
    await act( async () => jest.advanceTimersByTime( 60000 ) );
    expect( saveProgress ).toHaveBeenCalledTimes( 1 );
} );

test( 'restored uploads come back as the field value, only the files the server returned', () => {
    const schema2 = { fields: [
        { name: 'photos', template: 'image_upload' },
        { name: 'cover', template: 'featured_image' },
        { name: 'title', template: 'post_title' },
    ] };
    const out = withProgress( schema2, {
        values: { photos: [ 5, 9 ], cover: [ 7 ], title: 'Hi' },
        attachments: { photos: [ { id: 5, url: 'a' } ], cover: [ { id: 7, url: 'c' } ] },
        step: 0,
    } );

    expect( out.fields[ 0 ].value ).toEqual( [ '5' ] ); // 9 was not returned (not the visitor's)
    expect( out.fields[ 0 ].restored_attachments ).toHaveLength( 1 );
    expect( out.fields[ 1 ].value ).toBe( '7' );
    expect( out.fields[ 2 ].value ).toBe( 'Hi' );
} );

test( 'a repeat field gets its entries back, a field in a column its value', () => {
    const inner = [ { name: 'phone', template: 'phone_field' } ];
    const rows = [ { phone: { code: 'us', number: '2015550123' } } ];
    const out = withProgress( { fields: [
        { name: 'rows', template: 'repeat_field', inner_fields: inner },
        { template: 'column_field', inner_fields: { 'column-1': [ { name: 'city', template: 'text_field' }, { name: 'more', template: 'repeat_field', inner_fields: inner } ] } },
    ] }, { values: { rows, city: 'Dhaka', more: rows } } );

    expect( out.fields[ 0 ] ).toEqual( { name: 'rows', template: 'repeat_field', inner_fields: inner, value: rows } );
    expect( out.fields[ 1 ].inner_fields[ 'column-1' ].map( ( field ) => field.value ) ).toEqual( [ 'Dhaka', rows ] );
} );
