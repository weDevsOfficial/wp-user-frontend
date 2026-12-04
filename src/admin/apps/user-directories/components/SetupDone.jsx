/**
 * "Directory created" screen: develop's wizard success step (confetti,
 * congrats, the Gutenberg blocks pitch on Pro, back to the list) plus the
 * new directory's shortcode, with a short confetti burst on top.
 *
 * @since WPUF_SINCE
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, newPageUrl } from '@wpuf/components';
import { ArrowRight, ArrowUpRight, FilePlus2, PartyPopper, Pencil } from 'lucide-react';

import Confetti from '../../onboarding/Confetti';
import ShortcodeCopy from '../../forms-list/components/ShortcodeCopy';
import { copyText } from '../../tools/api';
import { goTo } from '../boot';

/**
 * @param {Object}   props
 * @param {number}   props.id      The new directory.
 * @param {Object}   props.images  Options images { icon, blocks }.
 * @param {string}   props.docsUrl Docs link.
 * @param {string}   props.title   Directory title (the new page's title).
 * @param {Function} props.onEdit  Back to the setup page of this directory.
 */
export default function SetupDone( { id, title, images = {}, docsUrl, onEdit } ) {
    const heading = useRef( null );
    const [ copied, setCopied ] = useState( '' );
    const onCopy = ( shortcode, key ) => copyText( shortcode ).then( () => {
        setCopied( key );
        setTimeout( () => setCopied( '' ), 1500 );
    } );

    // Screen readers and keyboards land on the news, not on the old Save button.
    useEffect( () => heading.current?.focus(), [] );

    return (
        <div className="mx-auto flex max-w-[730px] flex-col items-center px-4 py-10 text-center">
            <Confetti icon={ images.icon } />
            { /* The AI builder's party popper chip (SVG, plugin green) in place of develop's PNG. */ }
            <span className="flex size-20 items-center justify-center rounded-full bg-emerald-50 text-primary ring-8 ring-emerald-50/60" role="img" aria-label={ __( 'Celebration', 'wp-user-frontend' ) }>
                <PartyPopper size={ 40 } strokeWidth={ 1.75 } aria-hidden="true" />
            </span>
            <h2 ref={ heading } tabIndex={ -1 } className="m-0 mt-9 text-[32px] font-normal leading-[44px] text-gray-900 outline-none">
                { __( "Congrats! You've successfully setup a new Directory", 'wp-user-frontend' ) }
            </h2>

            <div className="mt-8 flex w-full flex-col items-center gap-2">
                <p className="m-0 text-sm text-gray-500">{ __( 'Put this shortcode on a page to show the directory.', 'wp-user-frontend' ) }</p>
                <ShortcodeCopy shortcode={ `[wpuf_user_listing id="${ id }"]` } copiedKey="done" currentCopiedKey={ copied } onCopy={ onCopy } />
                <Button size="lg" className="mt-2" href={ newPageUrl( title, `[wpuf_user_listing id="${ id }"]` ) } target="_blank" rel="noopener noreferrer">
                    <FilePlus2 size={ 16 } aria-hidden="true" />
                    { __( 'Add to a new page', 'wp-user-frontend' ) }
                </Button>
            </div>

            { images.blocks && (
                <>
                    <h3 className="m-0 mt-10 text-2xl font-normal leading-9 text-gray-900">{ __( 'Take full control with Gutenberg!', 'wp-user-frontend' ) }</h3>
                    <p className="m-0 mt-4 text-sm text-gray-500">
                        { __( 'Customize your User Directory and Profile with ease using our highly flexible Gutenberg blocks. Unlock advanced layouts, dynamic filters, and role-based visibility all directly in the block editor!', 'wp-user-frontend' ) }
                    </p>
                    <Button size="lg" className="mt-8" href={ docsUrl } target="_blank" rel="noopener noreferrer">
                        { __( 'Learn More', 'wp-user-frontend' ) }
                        <ArrowUpRight size={ 16 } aria-hidden="true" />
                    </Button>
                    <img src={ images.blocks } alt={ __( 'Gutenberg Block Example', 'wp-user-frontend' ) } className="mt-10 h-auto max-w-full rounded" />
                </>
            ) }

            <div className="mt-10 flex w-full flex-col gap-3 sm:flex-row">
                <Button variant="secondary" size="lg" className="flex-1" onClick={ onEdit }>
                    <Pencil size={ 16 } aria-hidden="true" />
                    { __( 'Edit this Directory', 'wp-user-frontend' ) }
                </Button>
                <Button variant="secondary" size="lg" className="flex-1" onClick={ () => goTo( '/user-directories' ) }>
                    { __( 'Go to Directory List Page', 'wp-user-frontend' ) }
                    <ArrowRight size={ 16 } className="text-emerald-600" aria-hidden="true" />
                </Button>
            </div>
        </div>
    );
}
