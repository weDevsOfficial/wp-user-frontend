/**
 * One topic: title, body (the shared partial's HTML, kses'd on the server),
 * the docs button and the related articles.
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import { Button } from '@wpuf/components';
import { ArrowRight, CreditCard, ExternalLink, FilePlus, FilePlus2, FileText, Files, LayoutDashboard, LayoutGrid, LockKeyhole, Percent, Puzzle, Receipt, Settings, Sparkles, Ticket, UserCog, UserPlus, Users, Wand2 } from 'lucide-react';

// Quick actions per topic: every screen and setting the guide talks about, one
// click away. `path` is an app route (shown only when it exists on this site),
// `href` a WordPress admin screen (Pages, a new page).
const PAGES = { icon: Files, label: __( 'Pages', 'wp-user-frontend' ), href: 'edit.php?post_type=page' };
const NEW_PAGE = { icon: FilePlus, label: __( 'Create a page', 'wp-user-frontend' ), href: 'post-new.php?post_type=page' };
const LOGIN_SETTINGS = { icon: LockKeyhole, label: __( 'Login & Registration settings', 'wp-user-frontend' ), path: '/settings', query: 'tab=wpuf_profile' };
const MY_ACCOUNT = { icon: UserCog, label: __( 'My Account settings', 'wp-user-frontend' ), path: '/settings', query: 'tab=wpuf_my_account' };
const REG_FORMS = { icon: Users, label: __( 'Registration forms', 'wp-user-frontend' ), path: '/registration-forms' };
const SUBSCRIPTIONS = { icon: LayoutGrid, label: __( 'Subscriptions', 'wp-user-frontend' ), path: '/subscriptions' };
const PAYMENT = { icon: CreditCard, label: __( 'Payment settings', 'wp-user-frontend' ), path: '/settings', query: 'tab=wpuf_payment' };
const POSTING = { icon: Settings, label: __( 'Posting settings', 'wp-user-frontend' ), path: '/settings', query: 'tab=wpuf_frontend_posting' };
const NEW_POST_FORM = { icon: FilePlus2, label: __( 'New post form', 'wp-user-frontend' ), path: '/post-forms/new' };

const QUICK = {
    setup: [
        { icon: Wand2, label: __( 'Run the setup wizard', 'wp-user-frontend' ), path: '/onboarding' },
        NEW_POST_FORM,
        REG_FORMS,
        LOGIN_SETTINGS,
        SUBSCRIPTIONS,
        POSTING,
        { icon: Settings, label: __( 'All settings', 'wp-user-frontend' ), path: '/settings' },
        { icon: Puzzle, label: __( 'Modules', 'wp-user-frontend' ), path: '/modules' },
    ],
    'frontend-posting': [
        NEW_POST_FORM,
        { icon: Sparkles, label: __( 'Build with AI', 'wp-user-frontend' ), path: '/post-forms/ai' },
        { icon: FileText, label: __( 'Post forms', 'wp-user-frontend' ), path: '/post-forms' },
        POSTING,
        NEW_PAGE,
    ],
    'frontend-dashboard': [
        { icon: LayoutDashboard, label: __( 'Dashboard settings', 'wp-user-frontend' ), path: '/settings', query: 'tab=wpuf_dashboard' },
        MY_ACCOUNT,
        NEW_PAGE,
        PAGES,
    ],
    'user-registration': [
        { icon: UserPlus, label: __( 'New registration form', 'wp-user-frontend' ), path: '/registration-forms/new' },
        REG_FORMS,
        LOGIN_SETTINGS,
        NEW_PAGE,
    ],
    'login-page': [
        LOGIN_SETTINGS,
        MY_ACCOUNT,
        PAGES,
        NEW_PAGE,
    ],
    'profile-editing': [
        REG_FORMS,
        MY_ACCOUNT,
        NEW_PAGE,
    ],
    'subscription-payment': [
        SUBSCRIPTIONS,
        PAYMENT,
        { icon: Percent, label: __( 'Tax settings', 'wp-user-frontend' ), path: '/settings', query: 'tab=wpuf_payment_tax' },
        { icon: Receipt, label: __( 'Transactions', 'wp-user-frontend' ), path: '/transactions' },
        { icon: Ticket, label: __( 'Coupons', 'wp-user-frontend' ), path: '/coupons' },
    ],
    'content-restriction': [
        PAGES,
        { icon: LockKeyhole, label: __( 'Content filtering', 'wp-user-frontend' ), path: '/settings', query: 'tab=wpuf_content_restriction' },
        SUBSCRIPTIONS,
    ],
};

/**
 * The topic's quick actions that this site has a screen for.
 *
 * @param {string} id Topic id.
 *
 * @return {Object[]} Tiles.
 */
const quickActions = ( id ) => {
    const paths = ( window.wpuf?.app?.routes?.() || [] ).map( ( route ) => route.path );

    return ( QUICK[ id ] || [] ).filter( ( action ) => action.href || ! paths.length || paths.includes( action.path ) );
};

/**
 * @param {Object} props
 * @param {Object} props.topic { id, title, body, button: { label, url }, articles: [{ title, url }] }.
 */
export default function HelpTopic( { topic } ) {
    return (
        <article className="rounded-[10px] border border-solid border-gray-200 bg-white p-6 shadow-sm" data-topic={ topic.id } aria-labelledby={ `wpuf-help-${ topic.id }` }>
            <h2 id={ `wpuf-help-${ topic.id }` } className="m-0 mb-3 text-base font-semibold text-gray-900">{ topic.title }</h2>

            { quickActions( topic.id ).length > 0 && (
                // Spacing inline: the help sheet only has the classes its sources used before.
                <div style={ { paddingBottom: '20px' } }>
                <ul className="m-0 grid list-none grid-cols-2 gap-3 p-0 sm:grid-cols-4" aria-label={ __( 'Quick actions', 'wp-user-frontend' ) }>
                    { quickActions( topic.id ).map( ( { icon: Icon, label, path, query, href } ) => (
                        <li key={ label } className="m-0">
                            <a
                                href={ href || `#${ path }${ query ? `?${ query }` : '' }` }
                                className="group box-border flex h-full items-center gap-3 rounded-lg border border-solid border-gray-200 bg-white px-3 py-2.5 text-sm font-medium text-gray-800 no-underline transition-colors hover:border-primary hover:bg-emerald-50 hover:text-gray-900 focus-visible:border-primary"
                            >
                                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-emerald-50 text-primary group-hover:bg-white">
                                    <Icon size={ 16 } aria-hidden="true" />
                                </span>
                                <span className="min-w-0 flex-1">{ label }</span>
                                <ArrowRight size={ 14 } aria-hidden="true" className="shrink-0 text-gray-300 group-hover:text-primary" />
                            </a>
                        </li>
                    ) ) }
                </ul>
                </div>
            ) }

            { /* Plugin's own translated text from views/help/<id>.php, through wp_kses_post. */ }
            <div className="wpuf-help-body text-sm leading-6 text-gray-700" dangerouslySetInnerHTML={ { __html: topic.body } } />

            { topic.button?.url && (
                <div className="mt-6">
                    <Button onClick={ () => window.open( topic.button.url, '_blank', 'noopener' ) }>
                        { topic.button.label }
                        <ExternalLink size={ 16 } aria-hidden="true" />
                    </Button>
                </div>
            ) }

            { topic.articles?.length > 0 && (
                <div className="mt-8 border-0 border-t border-solid border-gray-200 pt-6">
                    <h3 className="m-0 mb-3 text-sm font-semibold uppercase tracking-wide text-gray-500">{ __( 'Related Articles:', 'wp-user-frontend' ) }</h3>
                    <ul className="m-0 grid list-none gap-2 p-0 sm:grid-cols-2">
                        { topic.articles.map( ( article ) => (
                            <li key={ article.url } className="m-0">
                                <a href={ article.url } target="_blank" rel="noopener noreferrer" className="group flex items-center gap-2 rounded-md px-2 py-1.5 text-sm text-gray-700 hover:bg-gray-50 hover:text-primary">
                                    <FileText size={ 16 } aria-hidden="true" className="shrink-0 text-gray-400 group-hover:text-primary" />
                                    { article.title }
                                </a>
                            </li>
                        ) ) }
                    </ul>
                </div>
            ) }
        </article>
    );
}
