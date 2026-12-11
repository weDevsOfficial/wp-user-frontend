/**
 * The member's profile hero, shared by the account page and the
 * `[wpuf_dashboard]` page: the cover band (the member's cover photo or the
 * theme band), the avatar over its edge, the name with @username and meta
 * pills, the actions on the right. Pages add their own pieces through the
 * slots (the account's photo controls, the dashboard's bio).
 *
 * @since WPUF_SINCE
 */
import { Avatar, cx } from './primitives';

/**
 * @param {Object} props
 * @param {Object} props.person         Profile (Account_Service::profile()): display_name, username, avatar, cover.
 * @param {*}      [props.avatar]       Avatar element (default: the kit Avatar).
 * @param {*}      [props.coverActions] Element over the cover (change / remove cover).
 * @param {*}      [props.meta]         Pills after the name.
 * @param {*}      [props.actions]      Right-hand actions.
 * @param {*}      [props.children]     Under the name row.
 * @param {string} [props.as]           Name heading tag.
 * @param {string} [props.className]
 */
export default function ProfileHero( { person, avatar, coverActions, meta, actions, children, as: Heading = 'h1', className = '' } ) {
    return (
        <section className={ cx( 'wpuf-profile-section wpuf-profile-header group/hero relative p-0 text-start bg-fe-surface', className ) }>
            <div className={ cx( 'wpuf-profile-cover h-[140px] @min-[760px]:h-[160px] overflow-hidden bg-(image:--wpuf-fe-cover)', person.cover?.url && 'has-image' ) } aria-hidden="true">
                { person.cover?.url && <img src={ person.cover.url } alt="" className="block w-full h-full max-w-none m-0 object-cover" /> }
            </div>
            { coverActions }
            { /* A wide column (the nearest app root is the container) gets more room. */ }
            <div className="wpuf-profile-header__main flex flex-wrap items-start gap-x-4 gap-y-3 pt-0 px-5 pb-5 @min-[760px]:px-8 @min-[760px]:pb-6">
                { avatar || <Avatar url={ person.avatar?.url } initials={ person.avatar?.initials } alt={ person.display_name } size={ 96 } className="wpuf-profile-avatar" /> }
                <div className="wpuf-profile-header__text flex-1 min-w-[200px] pt-3">
                    <div className="wpuf-profile-header__name-row flex flex-wrap items-center gap-x-4 gap-y-2">
                        <Heading className="wpuf-profile-name m-0 text-[20px] font-semibold leading-[1.3] text-fe-text">{ person.display_name }</Heading>
                        { /* A handle reads left to right in an RTL page too. */ }
                        { person.username && <span className="wpuf-profile-username m-0 text-fe-muted text-[length:var(--wpuf-fe-size)]" dir="ltr">@{ person.username }</span> }
                        { meta }
                    </div>
                    { children }
                </div>
                { actions && <div className="wpuf-profile-header__actions flex flex-wrap items-center gap-2 pt-3">{ actions }</div> }
            </div>
        </section>
    );
}
