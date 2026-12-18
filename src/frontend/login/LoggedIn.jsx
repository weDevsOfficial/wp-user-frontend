/**
 * The logged-in view of `[wpuf-login]` and `[wpuf-registration]`: the
 * user's avatar, a greeting, and buttons to the account page and to log out
 * (the classic `logged-in.php` shows the same facts).
 *
 * Data: Renderer::logged_in_card() (`user`, `account_url`, `logout_url`).
 *
 * @since WPUF_SINCE
 */
import { __, sprintf } from '@wordpress/i18n';
import { Avatar, Button, icons } from '@wpuf/frontend-kit';

const { LogOut, UserRound } = icons;

export default function LoggedIn( { data } ) {
    const user = data.user || {};

    return (
        <div className="wpuf-loggedin-card flex flex-col items-center gap-3 max-w-[420px] mx-auto py-8 px-6 border border-fe-border rounded-fe-lg bg-white shadow-fe text-center">
            <Avatar url={ user.avatar?.url } initials={ user.avatar?.initials } alt={ user.display_name } size={ 72 } />
            <div className="flex flex-col gap-1">
                { /* translators: %s: display name */ }
                <h3 className="m-0 text-[20px] font-semibold leading-[1.3] text-fe-text">{ sprintf( __( 'Hello, %s', 'wp-user-frontend' ), user.display_name ) }</h3>
                { /* translators: %s: user name */ }
                <p className="m-0 text-[14px] text-fe-muted">{ sprintf( __( 'You are logged in as @%s.', 'wp-user-frontend' ), user.login ) }</p>
            </div>
            <div className="flex flex-wrap justify-center gap-2 mt-2">
                { data.account_url && (
                    <Button href={ data.account_url }>
                        <UserRound size={ 16 } aria-hidden="true" />
                        { __( 'My account', 'wp-user-frontend' ) }
                    </Button>
                ) }
                <Button variant="secondary" href={ data.logout_url }>
                    <LogOut size={ 16 } aria-hidden="true" />
                    { __( 'Log out', 'wp-user-frontend' ) }
                </Button>
            </div>
        </div>
    );
}
