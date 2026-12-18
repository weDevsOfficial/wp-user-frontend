/**
 * User Frontend > Premium without Pro: the admin app route #/premium
 * (Admin\Screens\Premium). The upgrade page: hero, Lite vs Pro comparison,
 * what Pro adds, modules, plans with the Annual / Lifetime switch, refund
 * policy and a closing call to action. Images are the old page's
 * (assets/images/premium), icons its inline SVGs.
 *
 * @since WPUF_SINCE
 */
import { createRoot, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button, PageFooter, PageHeader, PageShell, Tabs, WpufProviders } from '@wpuf/components';

import { registerScreen } from '../../app/client';

const PRICING_URL = 'https://wedevs.com/wp-user-frontend-pro/pricing/?utm_source=wpuf-dashboard&utm_medium=why-upgrade&utm_campaign=free-to-pro';
const MODULES_URL = 'https://wedevs.com/wp-user-frontend-pro/modules/?utm_source=wpuf-dashboard&utm_medium=why-upgrade&utm_campaign=free-to-pro';
const SUPPORT_URL = 'https://wedevs.com/contact/?utm_source=wpuf-dashboard&utm_medium=why-upgrade&utm_campaign=free-to-pro';

const image = ( file ) => ( window.wpufPremium || {} ).imageUrl + '/' + file;

const CHANGES = [
    { icon: 'feat-1.png', title: __( 'Frontend Posting & Content Management', 'wp-user-frontend' ), desc: __( 'Let users submit, edit, and manage posts directly from the frontend without ever accessing wp-admin.', 'wp-user-frontend' ) },
    { icon: 'feat-2.png', title: __( 'Advanced Forms & AI Builders', 'wp-user-frontend' ), desc: __( 'Create powerful forms tailored to your needs using advanced fields, conditional logic, and AI assistance.', 'wp-user-frontend' ) },
    { icon: 'feat-3.png', title: __( 'User Registration, Profiles & Access', 'wp-user-frontend' ), desc: __( 'Design flexible registration flows and rich user profiles that improve onboarding and engagement.', 'wp-user-frontend' ) },
    { icon: 'feat-4.png', title: __( 'Frontend Dashboard', 'wp-user-frontend' ), desc: __( 'Give your users a clean, centralized dashboard where they can manage posts, profiles, and activity.', 'wp-user-frontend' ) },
    { icon: 'feat-5.png', title: __( 'Memberships, Subscriptions & Monetization', 'wp-user-frontend' ), desc: __( 'Monetize your site with flexible pricing, recurring subscriptions, and content restrictions.', 'wp-user-frontend' ) },
    { icon: 'feat-6.png', title: __( 'User Directory & Listings', 'wp-user-frontend' ), desc: __( 'Display users in a structured, searchable directory with modern and customizable layouts.', 'wp-user-frontend' ) },
    { icon: 'feat-7.png', title: __( 'Access Control & Permissions', 'wp-user-frontend' ), desc: __( 'Control who can access, submit, and manage content across your site based on user roles, plans, or custom conditions.', 'wp-user-frontend' ) },
    { icon: 'feat-8.png', title: __( 'Automation, Messaging & Integrations', 'wp-user-frontend' ), desc: __( 'Automate repetitive tasks, connect your tools, and improve communication with built-in messaging and n8n workflow.', 'wp-user-frontend' ) },
    { icon: 'feat-9.png', title: __( 'Reports, Analytics & Insights', 'wp-user-frontend' ), desc: __( 'Track performance, understand user behavior, and make smarter decisions with built-in reports and analytics.', 'wp-user-frontend' ) },
];

// Lite: yes | no | limited. Pro is always yes.
const COMPARE = [
    [ __( 'Frontend posting', 'wp-user-frontend' ), 'yes' ],
    [ __( 'Registration forms', 'wp-user-frontend' ), 'no' ],
    [ __( 'Advanced form fields', 'wp-user-frontend' ), 'no' ],
    [ __( 'Conditional logic', 'wp-user-frontend' ), 'no' ],
    [ __( 'Membership tools', 'wp-user-frontend' ), 'limited' ],
    [ __( 'Content restriction', 'wp-user-frontend' ), 'no' ],
    [ __( 'User directory', 'wp-user-frontend' ), 'limited' ],
    [ __( 'n8n automation', 'wp-user-frontend' ), 'no' ],
    [ __( 'Social logins', 'wp-user-frontend' ), 'no' ],
    [ __( 'Stripe, Razorpay, and more', 'wp-user-frontend' ), 'no' ],
    [ __( 'Coupon management', 'wp-user-frontend' ), 'no' ],
    [ __( 'Premium modules', 'wp-user-frontend' ), 'no' ],
];

const MODULES = [
    [ 'mod-zapier.png', __( 'Zapier Integration', 'wp-user-frontend' ) ],
    [ 'mod-mailchimp.png', __( 'Mailchimp Integration', 'wp-user-frontend' ) ],
    [ 'mod-pmpro.png', __( 'Paid Memberships Pro Integration', 'wp-user-frontend' ) ],
    [ 'mod-seo.png', __( 'SEO Module for User Directory', 'wp-user-frontend' ) ],
    [ 'mod-html-email.png', __( 'HTML Email Templates', 'wp-user-frontend' ) ],
    [ 'mod-sms.png', __( 'SMS Notification', 'wp-user-frontend' ) ],
    [ 'mod-buddypress.png', __( 'BuddyPress Integration', 'wp-user-frontend' ) ],
    [ 'mod-qr.png', __( 'QR Code Generator', 'wp-user-frontend' ) ],
];

const PLANS = [
    {
        name: __( 'Personal', 'wp-user-frontend' ),
        desc: __( 'All-in-One Frontend Solution', 'wp-user-frontend' ),
        annual: '$49',
        lifetime: '$196',
        orig: '$245',
        off: __( '20% OFF', 'wp-user-frontend' ),
        inherits: __( 'Everything in Free', 'wp-user-frontend' ),
        features: [ __( 'License for 1 Site', 'wp-user-frontend' ), __( '2 Premium Modules', 'wp-user-frontend' ), __( 'Ticket Based Support', 'wp-user-frontend' ) ],
    },
    {
        name: __( 'Professional', 'wp-user-frontend' ),
        desc: __( 'Achieve More with WP User Frontend Pro', 'wp-user-frontend' ),
        annual: '$89',
        lifetime: '$334',
        orig: '$445',
        off: __( '25% OFF', 'wp-user-frontend' ),
        featured: true,
        inherits: __( 'Everything in Personal', 'wp-user-frontend' ),
        features: [ __( 'License for 5 Sites', 'wp-user-frontend' ), __( '13 Premium Modules', 'wp-user-frontend' ), __( 'Ticket-Based Support', 'wp-user-frontend' ) ],
    },
    {
        name: __( 'Business', 'wp-user-frontend' ),
        desc: __( 'Ultimate frontend & form solution', 'wp-user-frontend' ),
        annual: '$159',
        lifetime: '$557',
        orig: '$795',
        off: __( '30% OFF', 'wp-user-frontend' ),
        inherits: __( 'Everything in Professional', 'wp-user-frontend' ),
        features: [ __( 'License for 15 Sites', 'wp-user-frontend' ), __( '18 Premium Modules', 'wp-user-frontend' ), __( 'Priority Support', 'wp-user-frontend' ) ],
    },
];

const CARD = 'rounded-lg border border-solid border-gray-200 bg-white shadow-sm';

/* The old page's inline icons. */
const ArrowIcon = () => (
    <svg className="size-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fillRule="evenodd" d="M5.22 14.78a.75.75 0 0 0 1.06 0l7.22-7.22v5.69a.75.75 0 0 0 1.5 0v-7.5a.75.75 0 0 0-.75-.75h-7.5a.75.75 0 0 0 0 1.5h5.69l-7.22 7.22a.75.75 0 0 0 0 1.06Z" clipRule="evenodd" /></svg>
);

const CrownIcon = () => (
    <svg className="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M16.9098 7.55819C16.9121 7.59959 16.9091 7.64172 16.8987 7.68357L15.9735 12.5211C15.9268 12.7081 15.7597 12.8396 15.5676 12.8406L10.0162 12.8688H10.0141H4.46262C4.2695 12.8688 4.10121 12.7368 4.05456 12.5488L3.12933 7.69724C3.11867 7.65426 3.11559 7.61095 3.11828 7.56848C2.76036 7.45536 2.5 7.11938 2.5 6.72344C2.5 6.23491 2.89617 5.8375 3.38318 5.8375C3.87019 5.8375 4.26636 6.23491 4.26636 6.72344C4.26636 6.99856 4.14069 7.24471 3.94393 7.40733L5.10232 8.57811C5.39508 8.87404 5.80135 9.04369 6.21697 9.04369C6.70841 9.04369 7.17697 8.80958 7.47204 8.41735L9.37578 5.887C9.21585 5.72669 9.11682 5.50517 9.11682 5.26094C9.11682 4.77241 9.51299 4.375 10 4.375C10.487 4.375 10.8832 4.77241 10.8832 5.26094C10.8832 5.49786 10.7894 5.71291 10.6378 5.87204L10.6395 5.87401L12.5294 8.41133C12.8244 8.80733 13.2946 9.04375 13.7875 9.04375C14.2069 9.04375 14.6013 8.87989 14.8979 8.58233L16.0636 7.41301C15.8627 7.25044 15.7336 7.00193 15.7336 6.72344C15.7336 6.23491 16.1298 5.8375 16.6168 5.8375C17.1038 5.8375 17.5 6.23491 17.5 6.72344C17.5 7.10881 17.253 7.43657 16.9098 7.55819ZM15.8832 14.1906C15.8832 13.9576 15.6949 13.7688 15.4626 13.7688H4.58413C4.35187 13.7688 4.16357 13.9576 4.16357 14.1906V15.2031C4.16357 15.4361 4.35187 15.625 4.58413 15.625H15.4626C15.6949 15.625 15.8832 15.4361 15.8832 15.2031V14.1906Z" /></svg>
);

const YesMark = () => (
    <span className="inline-flex size-6 items-center justify-center rounded-full bg-emerald-50 text-primary">
        <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" aria-label={ __( 'Yes', 'wp-user-frontend' ) }><path strokeLinecap="round" strokeLinejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
    </span>
);

const NoMark = () => (
    <span className="inline-flex size-6 items-center justify-center rounded-full bg-gray-100 text-gray-400">
        <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-label={ __( 'No', 'wp-user-frontend' ) }><path strokeLinecap="round" strokeLinejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" /></svg>
    </span>
);

const CheckCircle = () => (
    <svg className="size-5 shrink-0 text-primary" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fillRule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clipRule="evenodd" /></svg>
);

const NoteArrow = () => (
    <svg className="h-[26px] w-9 shrink-0" viewBox="0 0 54 39" fill="#00a81c" aria-hidden="true"><path d="M26.4666 22.6055C18.879 23.1442 11.374 24.261 4.02379 27.2122C4.67537 27.3062 5.11439 27.3704 5.56507 27.446C5.80541 27.4848 6.05716 27.5119 6.27968 27.6062C6.72918 27.781 7.18393 28.0111 7.05462 28.6054C6.91194 29.2414 6.40936 29.0649 5.97729 29.003C4.66024 28.8104 3.35211 28.59 2.0331 28.4275C1.43014 28.349 0.809891 28.3722 -0.000120122 28.3423C0.654556 27.4951 1.12158 26.7793 1.70497 26.1545C3.04028 24.7136 4.4292 23.3207 5.80173 21.9071C5.95216 21.7485 6.11347 21.5322 6.30218 21.4931C6.55982 21.4302 6.91273 21.4285 7.11272 21.5692C7.25216 21.6599 7.31692 22.079 7.22676 22.2645C7.05563 22.631 6.7967 22.9845 6.50474 23.2739C5.32772 24.4361 4.1182 25.5802 3.15976 26.4908C5.18494 25.6695 7.44927 24.5803 9.81872 23.8081C15.0401 22.0969 20.4554 21.4054 25.9155 21.004C26.4802 20.9629 26.712 20.8611 26.8547 20.2251C29.169 9.56919 36.2996 2.33457 47.2874 0.174615C49.0136 -0.16803 50.738 -0.0516141 52.2602 0.93445C52.7227 1.23597 53.0197 1.79081 53.3595 2.25982C53.4392 2.36963 53.3815 2.57329 53.3907 2.97455C51.749 0.808799 49.6882 0.737742 47.5977 1.28523C40.4657 3.14975 34.6767 6.86971 31.1828 13.6084C29.9978 15.8941 29.1115 18.2755 28.6683 20.8757C30.2263 20.9617 31.738 21.0252 33.2502 21.1348C36.9786 21.4036 40.6263 22.0679 44.1181 23.4328C46.9474 24.547 49.541 26.0375 51.3462 28.5774C52.2277 29.8176 52.9282 31.1683 52.7733 32.7502C52.5313 35.2004 50.9279 36.5936 48.8368 37.5009C46.3257 38.5953 43.6561 38.9418 40.9595 38.5366C35.7997 37.7627 31.6722 35.2747 28.8579 30.8179C27.4413 28.5712 26.7368 26.0625 26.582 23.4161C26.568 23.1972 26.5631 22.9735 26.5491 22.7545C26.5558 22.7336 26.5233 22.7156 26.4714 22.6147L26.4666 22.6055ZM28.5055 22.5776C28.4646 24.8548 28.9863 26.9065 29.9334 28.8495C32.959 35.0363 40.7012 38.3388 47.3254 36.2425C48.2884 35.9386 49.2447 35.4409 50.0451 34.832C51.3898 33.8156 51.6555 32.4377 51.0149 30.8764C50.3146 29.1428 49.0363 27.8979 47.5322 26.8794C45.0076 25.1735 42.1755 24.2116 39.2134 23.5834C35.7125 22.8437 32.1663 22.5796 28.4985 22.5754L28.5055 22.5776Z" /></svg>
);

const UpgradeButton = ( { href = PRICING_URL, children, ...props } ) => (
    <Button size="lg" href={ href } target="_blank" rel="noopener noreferrer" { ...props }>
        { children }
        <ArrowIcon />
    </Button>
);

function Premium() {
    const [ period, setPeriod ] = useState( 'annual' );
    const lifetime = 'lifetime' === period;

    return (
        <PageShell>
            <PageHeader utm="wpuf-dashboard" supportUrl={ SUPPORT_URL } />

            <div className="space-y-6 pt-6 pb-10">
                { /* Hero. */ }
                <section className="relative overflow-hidden rounded-lg bg-[#00231a] px-6 py-10 shadow-sm md:px-10 md:py-14">
                    <span aria-hidden="true" className="pointer-events-none absolute top-1/2 right-1.5 hidden size-[375px] -translate-y-1/2 bg-contain bg-center bg-no-repeat md:block" style={ { backgroundImage: `url(${ image( 'hero-glow.png' ) })` } } />
                    <div className="relative z-[2] flex flex-col gap-8 md:flex-row md:items-center md:justify-between">
                        <div className="max-w-[580px]">
                            <h1 className="m-0 p-0 text-[30px] font-bold leading-[1.3] text-white">{ __( "What You're Missing in the Free Version", 'wp-user-frontend' ) }</h1>
                            <p className="m-0 mt-4 mb-8 text-base leading-7 text-emerald-50/80">{ __( 'Let users submit posts, register, and manage their profiles from the frontend. Create forms, directories, and membership systems without touching wp-admin. Control who can access what, enable social logins, and run everything with less effort.', 'wp-user-frontend' ) }</p>
                            <UpgradeButton>{ __( 'Upgrade to Pro', 'wp-user-frontend' ) }</UpgradeButton>
                        </div>
                        <div className="relative flex shrink-0 flex-col items-center md:mr-10">
                            <img src={ image( 'hero-crown.png' ) } alt={ __( 'WP User Frontend Pro', 'wp-user-frontend' ) } className="block h-auto w-[200px] max-w-full" />
                            <span className="mt-3 inline-flex rounded-full bg-primary px-4 py-1 text-sm font-semibold text-white">{ __( 'Up to 30% Off', 'wp-user-frontend' ) }</span>
                        </div>
                    </div>
                </section>

                { /* Feature comparison. */ }
                <section className={ `${ CARD } grid gap-8 p-6 lg:grid-cols-[2fr_3fr] lg:p-8` }>
                    <div>
                        <h2 className="m-0 text-2xl font-bold leading-8 text-gray-900">{ __( 'Powerful Features Available Only in WP User Frontend Pro', 'wp-user-frontend' ) }</h2>
                        <p className="m-0 mt-3 text-sm leading-6 text-gray-500">{ __( 'You’ve started with Lite. Now unlock AI-powered form building, automated n8n workflows, advanced registration, searchable user directories, and full membership control.', 'wp-user-frontend' ) }</p>
                    </div>
                    <div className="overflow-hidden rounded-lg border border-solid border-gray-200">
                        <div className="flex items-center justify-between bg-gray-50 px-4 py-3 text-sm font-semibold text-gray-900">
                            <span>{ __( 'Feature', 'wp-user-frontend' ) }</span>
                            <span className="flex">
                                <span className="w-20 text-center">{ __( 'Lite', 'wp-user-frontend' ) }</span>
                                <span className="flex w-20 items-center justify-center gap-1 text-primary">
                                    { __( 'Pro', 'wp-user-frontend' ) }
                                    <span className="text-amber-500"><CrownIcon /></span>
                                </span>
                            </span>
                        </div>
                        <ul className="m-0 list-none p-0">
                            { COMPARE.map( ( [ label, lite ] ) => (
                                <li key={ label } className="m-0 flex items-center justify-between border-0 border-t border-solid border-gray-200 px-4 py-2.5 text-sm text-gray-700">
                                    <span>{ label }</span>
                                    <span className="flex">
                                        <span className="flex w-20 justify-center">
                                            { 'yes' === lite && <YesMark /> }
                                            { 'no' === lite && <NoMark /> }
                                            { 'limited' === lite && <span className="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700">{ __( 'Limited', 'wp-user-frontend' ) }</span> }
                                        </span>
                                        <span className="flex w-20 justify-center"><YesMark /></span>
                                    </span>
                                </li>
                            ) ) }
                        </ul>
                    </div>
                </section>

                { /* What changes. */ }
                <section className={ `${ CARD } p-6 lg:p-8` }>
                    <div className="mx-auto max-w-2xl text-center">
                        <h2 className="m-0 text-2xl font-bold leading-8 text-gray-900">{ __( 'What Changes After You Upgrade to Pro?', 'wp-user-frontend' ) }</h2>
                        <p className="m-0 mt-2 text-sm text-gray-500">{ __( 'Everything you need to build, manage, and grow your WordPress site from the frontend.', 'wp-user-frontend' ) }</p>
                    </div>
                    <ul className="m-0 mt-8 grid list-none grid-cols-1 gap-4 p-0 md:grid-cols-2 xl:grid-cols-3">
                        { CHANGES.map( ( card ) => (
                            <li key={ card.icon } className="m-0 flex gap-4 rounded-lg border border-solid border-gray-200 p-5">
                                <img src={ image( 'icons/' + card.icon ) } alt="" className="size-12 shrink-0 object-contain" />
                                <div>
                                    <h3 className="m-0 text-base font-semibold text-gray-900">{ card.title }</h3>
                                    <p className="m-0 mt-1.5 text-sm leading-6 text-gray-500">{ card.desc }</p>
                                </div>
                            </li>
                        ) ) }
                    </ul>
                </section>

                { /* Modules and integrations. */ }
                <section className={ `${ CARD } grid gap-8 p-6 lg:grid-cols-[2fr_3fr] lg:p-8` }>
                    <div className="flex flex-col items-start">
                        <h2 className="m-0 text-2xl font-bold leading-8 text-gray-900">{ __( 'Modules and Integrations You Can Unlock with Pro', 'wp-user-frontend' ) }</h2>
                        <p className="m-0 mt-3 mb-6 text-sm leading-6 text-gray-500">{ __( 'Extend your site with powerful modules designed for specific use cases. Turn features on when you need them and build exactly what your platform requires.', 'wp-user-frontend' ) }</p>
                        <UpgradeButton href={ MODULES_URL }>{ __( 'Explore All Premium Modules', 'wp-user-frontend' ) }</UpgradeButton>
                    </div>
                    <ul className="m-0 grid list-none grid-cols-2 gap-4 p-0 sm:grid-cols-4">
                        { MODULES.map( ( [ file, label ] ) => (
                            <li key={ file } className="m-0 flex flex-col items-center gap-3 rounded-lg border border-solid border-gray-200 p-4 text-center">
                                <img src={ image( file ) } alt={ label } className="size-14 object-contain" />
                                <span className="text-sm font-medium text-gray-700">{ label }</span>
                            </li>
                        ) ) }
                    </ul>
                </section>

                { /* Pricing and refund. */ }
                <section className={ `${ CARD } p-6 lg:p-8` }>
                    <div className="flex flex-col items-center text-center">
                        <h2 className="m-0 text-2xl font-bold leading-8 text-gray-900">{ __( 'One Tool for All Your Frontend Needs', 'wp-user-frontend' ) }</h2>
                        <p className="m-0 mt-2 text-sm text-gray-500">{ __( 'Create AI-powered forms, user profiles, directories and membership', 'wp-user-frontend' ) }</p>
                        <div className="mt-6 flex items-center gap-3">
                            <Tabs
                                variant="pill"
                                label={ __( 'Billing period', 'wp-user-frontend' ) }
                                value={ period }
                                onChange={ setPeriod }
                                tabs={ [
                                    { id: 'annual', label: __( 'Annual', 'wp-user-frontend' ) },
                                    { id: 'lifetime', label: __( 'Lifetime', 'wp-user-frontend' ) },
                                ] }
                            />
                            <span className="flex items-end gap-1 text-sm font-semibold text-[#00a81c]">
                                <NoteArrow />
                                { __( 'Up to 30% Off', 'wp-user-frontend' ) }
                            </span>
                        </div>
                    </div>

                    <div className="mt-8 grid grid-cols-1 gap-4 lg:grid-cols-3">
                        { PLANS.map( ( plan ) => (
                            <div key={ plan.name } className={ `flex flex-col rounded-lg border border-solid p-6 ${ plan.featured ? 'border-primary ring-1 ring-primary' : 'border-gray-200' }` }>
                                <p className="m-0 text-lg font-semibold text-gray-900">{ plan.name }</p>
                                <p className="m-0 mt-1 text-sm text-gray-500">{ plan.desc }</p>
                                { lifetime && (
                                    <div className="mt-4 flex items-center gap-2">
                                        <span className="text-sm text-gray-400 line-through">{ plan.orig }</span>
                                        <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-primary">{ plan.off }</span>
                                    </div>
                                ) }
                                <div className={ `${ lifetime ? 'mt-1' : 'mt-4' } flex items-baseline gap-0.5` }>
                                    <strong className="text-4xl font-bold text-gray-900">{ lifetime ? plan.lifetime : plan.annual }</strong>
                                    { ! lifetime && <span className="text-sm text-gray-500">{ __( '/y', 'wp-user-frontend' ) }</span> }
                                </div>
                                <UpgradeButton variant={ plan.featured ? 'primary' : 'secondary' } className="mt-6 w-full justify-between">{ __( 'Buy Now', 'wp-user-frontend' ) }</UpgradeButton>
                                <p className="m-0 mt-6 text-sm font-semibold text-gray-900">{ plan.inherits }</p>
                                <ul className="m-0 mt-3 list-none space-y-2 p-0">
                                    { plan.features.map( ( feature ) => (
                                        <li key={ feature } className="m-0 flex items-center gap-2 text-sm text-gray-700"><CheckCircle />{ feature }</li>
                                    ) ) }
                                </ul>
                            </div>
                        ) ) }
                    </div>

                    <div className="mt-6 flex flex-col gap-6 rounded-lg bg-gray-50 p-6 md:flex-row md:items-center md:justify-between">
                        <div>
                            <h3 className="m-0 text-lg font-semibold text-gray-900">{ __( 'Our Fair Refund Policy', 'wp-user-frontend' ) }</h3>
                            <p className="m-0 mt-2 max-w-2xl text-sm leading-6 text-gray-500">{ __( 'We guarantee 100% satisfaction with our help & support service. However, if our plugin still doesn’t meet your needs, we\'ll happily provide full refund within 14 days of your purchase.', 'wp-user-frontend' ) }</p>
                            <div className="mt-4 flex flex-wrap items-center gap-3">
                                <span className="text-sm font-medium text-gray-700">{ __( 'Payment Options:', 'wp-user-frontend' ) }</span>
                                <img src={ image( 'payment-logos.png' ) } alt={ __( 'Accepted payment methods', 'wp-user-frontend' ) } className="h-6 w-auto max-w-full" />
                            </div>
                        </div>
                        <img src={ image( 'refund-badge.png' ) } alt={ __( '14 days money back guarantee', 'wp-user-frontend' ) } className="size-28 shrink-0 object-contain" />
                    </div>
                </section>

                { /* Closing call to action. */ }
                <section className="relative flex flex-col gap-6 overflow-hidden rounded-lg bg-[#00231a] p-6 shadow-sm md:flex-row md:items-center md:justify-between lg:px-10 lg:py-10">
                    <img src={ image( 'hero-crown.png' ) } alt="" className="pointer-events-none absolute right-0 bottom-0 w-[230px] translate-x-[73px] translate-y-[99px] opacity-30" />
                    <div className="relative max-w-2xl">
                        <h2 className="m-0 text-2xl font-bold leading-8 text-white">{ __( 'Replace Multiple Plugins with One Powerful Frontend Solution', 'wp-user-frontend' ) }</h2>
                        <p className="m-0 mt-2 text-sm leading-6 text-emerald-50/80">{ __( 'Build forms, manage users, create directories, run subscriptions, and monetize your site. Everything you need, all in one place.', 'wp-user-frontend' ) }</p>
                    </div>
                    <UpgradeButton className="relative shrink-0">{ __( 'Upgrade to Pro', 'wp-user-frontend' ) }</UpgradeButton>
                </section>
            </div>
            <PageFooter />
        </PageShell>
    );
}

registerScreen( 'premium', [ 'wpuf-premium-root' ], ( element ) => {
    const root = createRoot( element );

    root.render(
        <WpufProviders host>
            <Premium />
        </WpufProviders>
    );

    return () => root.unmount();
} );
