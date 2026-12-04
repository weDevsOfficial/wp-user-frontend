/**
 * The About tab. Pro sends the directory's About items the viewer may see
 * (profile.about, built by Pro's ProfileAbout): section headings, meta
 * fields, a few posts, comments, files, and the custom message of a
 * restricted field. Free shows develop's placeholder pointing at Pro.
 *
 * @since WPUF_SINCE
 */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import { EmptyState, ServerHtml, icons } from '@wpuf/frontend-kit';

import FileViewer from '../FileViewer';

const { FileText, UserRound } = icons;

function FilesBlock( { item, title } ) {
    const [ viewing, setViewing ] = useState( -1 );

    return (
        <div className="wpuf-ud-about__block">
            { title }
            <ul className="wpuf-ud-files wpuf-ud-files--compact">
                { item.files.map( ( file, index ) => (
                    <li key={ file.id }>
                        <a href={ file.url } target="_blank" rel="noopener noreferrer" onClick={ ( event ) => {
                            if ( event.metaKey || event.ctrlKey || event.shiftKey ) {
                                return;
                            }

                            event.preventDefault();
                            setViewing( index );
                        } }>
                            { file.thumb ? <img src={ file.thumb } alt={ file.name } loading="lazy" decoding="async" /> : (
                                <span className="wpuf-ud-files__tile"><FileText size={ 24 } aria-hidden="true" /><span>{ file.ext.toUpperCase() }</span></span>
                            ) }
                            <span className="wpuf-ud-files__name">{ file.name }</span>
                        </a>
                    </li>
                ) ) }
            </ul>
            <FileViewer files={ item.files } index={ viewing } onIndex={ setViewing } onClose={ () => setViewing( -1 ) } />
        </div>
    );
}

function ItemIcon( { icon } ) {
    if ( ! icon ) {
        return null;
    }

    return 'img' === icon.type
        ? <img className="wpuf-ud-about__icon flex-none size-4 text-[color:var(--wpuf-ud-primary)] object-contain" src={ icon.value } alt="" />
        : <i className={ `${ icon.value } wpuf-ud-about__icon flex-none size-4 text-[color:var(--wpuf-ud-primary)] object-contain` } aria-hidden="true" />;
}

/**
 * A restricted field's {login} link (Pro) returns to the profile on screen.
 *
 * @param {MouseEvent} event Click inside the message.
 */
export function returnHere( event ) {
    const link = event.target.closest?.( 'a.wpuf-ud-login-link' );

    if ( link ) {
        const url = new URL( link.href, window.location.href );

        url.searchParams.set( 'redirect_to', window.location.href );
        link.href = url.toString();
    }
}

function Item( { item } ) {
    const title = item.label ? <h3 className="wpuf-ud-about__heading flex items-center gap-2 mt-0 mx-0 mb-2 text-[color:var(--wpuf-ud-text)] text-[15px] font-semibold"><ItemIcon icon={ item.icon } />{ item.label }</h3> : null;

    switch ( item.type ) {
        case 'section':
            return <h2 className="wpuf-ud-about__section flex items-center gap-2 mt-4 mx-0 mb-0 pb-2 border-b border-b-[color:var(--wpuf-ud-line)] text-[color:var(--wpuf-ud-text)] text-[18px] font-semibold first:mt-0"><ItemIcon icon={ item.icon } />{ item.label }</h2>;

        case 'meta':
            return (
                <div className="wpuf-ud-about__field grid grid-cols-[minmax(140px,220px)_1fr] gap-y-1 gap-x-6 text-[14px] leading-[1.6] [@media(max-width:600px)]:grid-cols-[1fr]">
                    <span className="wpuf-ud-about__label inline-flex items-baseline gap-2 text-[color:var(--wpuf-ud-faint)] font-medium"><ItemIcon icon={ item.icon } />{ item.label }</span>
                    { /* Server-built: kses'd and linked (ProfileAbout). */ }
                    <ServerHtml html={ item.html } as="span" className="wpuf-ud-about__value min-w-0 text-[color:var(--wpuf-ud-text)] wrap-anywhere [&_a]:text-[color:var(--wpuf-ud-primary)]" />
                </div>
            );

        case 'message':
            return (
                // The server can not know this page's address on a REST load: send the log in link back here.
                // eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions
                <div className="wpuf-ud-about__field grid grid-cols-[minmax(140px,220px)_1fr] gap-y-1 gap-x-6 text-[14px] leading-[1.6] [@media(max-width:600px)]:grid-cols-[1fr]" onClick={ returnHere }>
                    { item.label && <span className="wpuf-ud-about__label inline-flex items-baseline gap-2 text-[color:var(--wpuf-ud-faint)] font-medium">{ item.label }</span> }
                    <ServerHtml html={ item.html } as="span" className="wpuf-ud-about__value wpuf-ud-about__value--message min-w-0 text-[color:var(--wpuf-ud-muted)] italic wrap-anywhere [&_a]:text-[color:var(--wpuf-ud-primary)]" />
                </div>
            );

        case 'posts':
            return (
                <div className="wpuf-ud-about__block">
                    { title }
                    <ul className="wpuf-ud-about__list flex flex-col m-0 p-0 border border-[color:var(--wpuf-ud-line)] rounded-[8px] list-none">
                        { item.posts.map( ( post ) => (
                            <li key={ post.id } className="flex flex-col gap-0.5 m-0 py-2.5 px-3.5 text-[14px] [li+&]:border-t [li+&]:border-t-[color:var(--wpuf-ud-line)] [&_a]:text-[color:var(--wpuf-ud-text)] [&_a]:font-medium [&_a]:no-underline [&_a:hover]:text-[color:var(--wpuf-ud-primary)] [&_span]:text-[color:var(--wpuf-ud-faint)] [&_span]:text-[13px]"><a href={ post.url }>{ post.title }</a><span>{ post.date }</span></li>
                        ) ) }
                    </ul>
                </div>
            );

        case 'comments':
            return (
                <div className="wpuf-ud-about__block">
                    { title }
                    <ul className="wpuf-ud-about__list flex flex-col m-0 p-0 border border-[color:var(--wpuf-ud-line)] rounded-[8px] list-none">
                        { item.comments.map( ( comment ) => (
                            <li key={ comment.id } className="flex flex-col gap-0.5 m-0 py-2.5 px-3.5 text-[14px] [li+&]:border-t [li+&]:border-t-[color:var(--wpuf-ud-line)] [&_a]:text-[color:var(--wpuf-ud-text)] [&_a]:font-medium [&_a]:no-underline [&_a:hover]:text-[color:var(--wpuf-ud-primary)] [&_span]:text-[color:var(--wpuf-ud-faint)] [&_span]:text-[13px]"><a href={ comment.url }>{ comment.post }</a><span>{ comment.text }</span></li>
                        ) ) }
                    </ul>
                </div>
            );

        case 'files':
            return <FilesBlock item={ item } title={ title } />;

        default:
            return null;
    }
}

/**
 * @param {Object} props
 * @param {Object} props.profile Profile data.
 */
export default function AboutTab( { profile } ) {
    /**
     * Filters the About tab's content before the default rendering.
     *
     * @param {*}      content null to render profile.about (or free's placeholder).
     * @param {Object} profile Profile data.
     */
    const content = applyFilters( 'wpuf.userDirectory.about', null, profile );

    if ( content ) {
        return content;
    }

    const about = profile.about;

    if ( ! about ) {
        return (
            <EmptyState
                icon={ UserRound }
                title={ __( 'About Tab', 'wp-user-frontend' ) }
                description={ __( 'Display custom profile fields, social links, and more information about users.', 'wp-user-frontend' ) }
            />
        );
    }

    return (
        <section className="wpuf-ud-about">
            { /* Hook output (wpuf_user_profile_before_content): its scripts run. */ }
            { about.before && <ServerHtml html={ about.before } scripts /> }
            { about.items.length ? (
                about.items.map( ( item, index ) => <Item key={ `${ item.type }-${ index }` } item={ item } /> )
            ) : (
                <EmptyState icon={ UserRound } title={ __( 'No information available', 'wp-user-frontend' ) } description={ __( "This user hasn't added any information yet.", 'wp-user-frontend' ) } />
            ) }
            { about.after && <ServerHtml html={ about.after } scripts /> }
        </section>
    );
}
