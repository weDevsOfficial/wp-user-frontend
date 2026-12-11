<?php
/**
 * Form and field stores
 *
 * @package WP_User_Frontend
 * @since WPUF_SINCE
 */

namespace WeDevs\Wpuf\Platform\Providers;

use WeDevs\Wpuf\Platform\Onboarding\Pages;
use WeDevs\Wpuf\Platform\Onboarding\Plugin_Installer;
use WeDevs\Wpuf\Platform\Onboarding\State;
use WeDevs\Wpuf\Platform\Onboarding\Wizard;
use WeDevs\Wpuf\Platform\ServiceProvider;
use WeDevs\Wpuf\Platform\Stores\FieldStore;
use WeDevs\Wpuf\Platform\Stores\FormStore;
use WeDevs\Wpuf\Platform\Stores\SettingsStore;
use WeDevs\Wpuf\Platform\Stores\SubmissionStore;
use WeDevs\Wpuf\Platform\Stores\SubscriberStore;
use WeDevs\Wpuf\Platform\Stores\SubscriptionStore;
use WeDevs\Wpuf\Platform\Stores\TransactionStore;
use WeDevs\Wpuf\Platform\Stores\MemberContentStore;
use WeDevs\Wpuf\Platform\Stores\PostStore;
use WeDevs\Wpuf\Platform\Stores\PartialEntryStore;
use WeDevs\Wpuf\Platform\Stores\UserDirectoryStore;
use WeDevs\Wpuf\Platform\Stores\UserPackStore;
use WeDevs\Wpuf\Platform\Stores\UserStore;
use WeDevs\Wpuf\Platform\Tools\ToolsService;
use WeDevs\Wpuf\Platform\Transactions\TransactionService;
use WeDevs\Wpuf\Platform\UserDirectory\DirectoryService;
use WeDevs\Wpuf\Platform\UserDirectory\MemberService;

/**
 * Registers the stores every form, subscription and settings writer goes through.
 *
 * @since WPUF_SINCE
 */
class StoreServiceProvider extends ServiceProvider {

    /**
     * Register services (once: Stores may register them before the boot).
     *
     * @since WPUF_SINCE
     *
     * @return void
     */
    public function register() {
        if ( $this->container->has( FormStore::class ) ) {
            return;
        }

        $this->share_tagged(
            FieldStore::class,
            function () {
                return new FieldStore();
            }
        );

        $this->share_tagged(
            FormStore::class,
            function ( $container ) {
                return new FormStore( $container->get( FieldStore::class ) );
            }
        );

        $this->share_tagged(
            SubscriptionStore::class,
            function () {
                return new SubscriptionStore();
            }
        );

        $this->share_tagged(
            SettingsStore::class,
            function () {
                return new SettingsStore();
            }
        );

        // Subscribers table, user packs, submission meta, user meta, site posts and half-filled forms.
        foreach ( [ SubscriberStore::class, UserPackStore::class, SubmissionStore::class, UserStore::class, UserDirectoryStore::class, MemberContentStore::class, PostStore::class, PartialEntryStore::class ] as $store ) {
            $this->share_tagged(
                $store,
                function () use ( $store ) {
                    return new $store();
                }
            );
        }

        // A new form nobody saved (auto draft) takes its fields along when WordPress deletes it.
        add_action( 'deleted_post', [ FormStore::class, 'auto_draft_deleted' ], 10, 2 );

        // The directories' cached member counts follow every user and role change.
        foreach ( [ 'user_register', 'deleted_user', 'set_user_role', 'add_user_role', 'remove_user_role' ] as $hook ) {
            add_action( $hook, [ UserStore::class, 'counts_changed' ] );
        }

        // User Directories (new UI): schema, defaults and writes over the directory and user stores.
        $this->share_tagged(
            DirectoryService::class,
            function ( $container ) {
                return new DirectoryService( $container->get( UserDirectoryStore::class ), $container->get( UserStore::class ) );
            }
        );

        // User Directories (frontend): members, profiles and profile tabs of published directories.
        $this->share_tagged(
            MemberService::class,
            function ( $container ) {
                return new MemberService( $container->get( DirectoryService::class ), $container->get( UserDirectoryStore::class ), $container->get( UserStore::class ), $container->get( MemberContentStore::class ) );
            }
        );

        // Domain services over the stores and develop's tables (Tools, Transactions, onboarding).
        $this->share_tagged(
            ToolsService::class,
            function ( $container ) {
                return new ToolsService(
                    $container->get( FormStore::class ),
                    $container->get( SubscriptionStore::class ),
                    $container->get( TransactionStore::class ),
                    $container->get( SettingsStore::class )
                );
            }
        );

        $this->share_tagged(
            TransactionStore::class,
            function () {
                return new TransactionStore();
            }
        );

        $this->share_tagged(
            TransactionService::class,
            function ( $container ) {
                return new TransactionService( $container->get( TransactionStore::class ) );
            }
        );

        // The setup wizard (Admin\Onboarding page, Screens\Onboarding, REST, Tools).
        $this->share_tagged(
            Pages::class,
            function () {
                return new Pages();
            }
        );

        $this->share_tagged(
            Plugin_Installer::class,
            function ( $container ) {
                return new Plugin_Installer( $container->get( State::class ) );
            }
        );

        $this->share_tagged(
            Wizard::class,
            function ( $container ) {
                return new Wizard(
                    $container->get( State::class ),
                    $container->get( Pages::class ),
                    $container->get( Plugin_Installer::class )
                );
            }
        );
    }
}
