/**
 * Card: the white box with a border and soft shadow (FlyHR card), and its
 * parts: CardHeader (title + actions over a divider), CardBody, CardFooter.
 *
 * kit.css keeps `.wpuf-card` for the boxes other apps print as a plain
 * class (`<div className="wpuf-card">`), with the same values.
 *
 * @since WPUF_SINCE
 */
import cn from './cn';

const BOX = 'wpuf-card bg-fe-surface border border-fe-border rounded-fe-lg shadow-fe';

export const PADDINGS = {
    none: 'p-0',
    md: 'p-6',
};

/**
 * @param {Object} props
 * @param {*}      [props.title]   Heading of the header.
 * @param {*}      [props.actions] Buttons at the header's end.
 */
export function CardHeader( { title, actions, className = '' } ) {
    return (
        <header className={ cn( 'wpuf-card__head flex items-center justify-between gap-4 pb-4 mb-4 border-b border-b-fe-border', className ) }>
            { title && <h2 className="wpuf-card__title m-0 text-[18px] font-bold leading-[1.3] text-fe-text">{ title }</h2> }
            { actions && <div className="wpuf-card__actions flex gap-2">{ actions }</div> }
        </header>
    );
}

export function CardBody( { children, className = '' } ) {
    return <div className={ cn( 'wpuf-card__body', className ) }>{ children }</div>;
}

export function CardFooter( { children, className = '' } ) {
    return <footer className={ cn( 'wpuf-card__footer flex flex-wrap items-center justify-end gap-2 pt-4 mt-4 border-t border-t-fe-border', className ) }>{ children }</footer>;
}

/**
 * @param {Object} props
 * @param {*}      [props.title]   Header title (renders CardHeader).
 * @param {*}      [props.actions] Header actions.
 * @param {*}      [props.footer]  Footer content (renders CardFooter).
 * @param {string} [props.padding] md | none
 * @param {string} [props.as]      Tag, default section.
 */
export function Card( { title, actions, footer, children, padding = 'md', className = '', as: Tag = 'section', ...rest } ) {
    return (
        <Tag className={ cn( BOX, PADDINGS[ padding ] || PADDINGS.md, className ) } { ...rest }>
            { ( title || actions ) && <CardHeader title={ title } actions={ actions } /> }
            <CardBody>{ children }</CardBody>
            { footer && <CardFooter>{ footer }</CardFooter> }
        </Tag>
    );
}

export default Card;
