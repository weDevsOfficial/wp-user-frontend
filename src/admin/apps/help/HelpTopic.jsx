/**
 * One topic: title, body (the shared partial's HTML, kses'd on the server),
 * the docs button and the related articles.
 *
 * @since WPUF_SINCE
 */
import { __ } from '@wordpress/i18n';
import { Button } from '@wpuf/components';
import { ArrowRight, CreditCard, ExternalLink, FilePlus2, FileText, LayoutDashboard, LayoutGrid, LockKeyhole, Puzzle, Receipt, Settings, Sparkles, UserCog, UserPlus, Users, Wand2 } from 'lucide-react';

// Quick actions per topic: the screens the guide talks about, one click away.
// A tile shows only when its route exists on this site (Pro screens, modules).
const QUICK = {
    setup: [
        { icon: Wand2, label: __( 'Run the setup wizard', 'wp-user-frontend' ), path: '/onboarding' },
        { icon: FilePlus2, label: __( 'New post form', 'wp-user-frontend' ), path: '/post-forms/new' },
        { icon: Settings, label: __( 'Settings', 'wp-user-frontend' ), path: '/settings' },
        { icon: Puzzle, label: __( 'Modules', 'wp-user-frontend' ), path: '/modules' },
    ],
    'frontend-posting': [
        { icon: FilePlus2, label: __( 'New post form', 'wp-user-frontend' ), path: '/post-forms/new' },
        { icon: Sparkles, label: __( 'Build with AI', 'wp-user-frontend' ), path: '/post-forms/ai' },
        { icon: FileText, label: __( 'Post forms', 'wp-user-frontend' ), path: '/post-forms' },
        { icon: Settings, label: __( 'Posting settings', 'wp-user-frontend' ), path: '/settings', query: 'tab=wpuf_frontend_posting' },
    ],
    'frontend-dashboard': [
        { icon: LayoutDashboard, label: __( 'Dashboard settings', 'wp-user-frontend' ), path: '/settings', query: 'tab=wpuf_dashboard' },
        { icon: UserCog, label: __( 'My Account settings', 'wp-user-frontend' ), path: '/settings', query: 'tab=wpuf_my_account' },
    ],
    'user-registration': [
        { icon: UserPlus, label: __( 'New registration form', 'wp-user-frontend' ), path: '/registration-forms/new' },
        { icon: Users, label: __( 'Registration forms', 'wp-user-frontend' ), path: '/registration-forms' },
        { icon: Settings, label: __( 'Login & Registration', 'wp-user-frontend' ), path: '/settings', query: 'tab=wpuf_profile' },
    ],
    'login-page': [
        { icon: LockKeyhole, label: __( 'Login settings', 'wp-user-frontend' ), path: '/settings', query: 'tab=wpuf_profile' },
    ],
    'profile-editing': [
        { icon: Users, label: __( 'Registration forms', 'wp-user-frontend' ), path: '/registration-forms' },
        { icon: UserCog, label: __( 'My Account settings', 'wp-user-frontend' ), path: '/settings', query: 'tab=wpuf_my_account' },
    ],
    'subscription-payment': [
        { icon: LayoutGrid, label: __( 'Subscriptions', 'wp-user-frontend' ), path: '/subscriptions' },
        { icon: CreditCard, label: __( 'Payment settings', 'wp-user-frontend' ), path: '/settings', query: 'tab=wpuf_payment' },
        { icon: Receipt, label: __( 'Transactions', 'wp-user-frontend' ), path: '/transactions' },
    ],
    'content-restriction': [
        { icon: LockKeyhole, label: __( 'Content filtering', 'wp-user-frontend' ), path: '/settings', query: 'tab=wpuf_content_restriction' },
        { icon: LayoutGrid, label: __( 'Subscriptions', 'wp-user-frontend' ), path: '/subscriptions' },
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

    return ( QUICK[ id ] || [] ).filter( ( action ) => ! paths.length || paths.includes( action.path ) );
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
                    { quickActions( topic.id ).map( ( { icon: Icon, label, path, query } ) => (
                        <li key={ label } className="m-0">
                            <a
                                href={ `#${ path }${ query ? `?${ query }` : '' }` }
                                className="group flex h-full items-center gap-3 rounded-lg border border-solid border-gray-200 bg-white px-3 py-2.5 text-sm font-medium text-gray-800 no-underline transition-colors hover:border-primary hover:bg-emerald-50 hover:text-gray-900 focus-visible:border-primary"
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
