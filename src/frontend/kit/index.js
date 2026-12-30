/**
 * @wpuf/frontend-kit: what the frontend apps share. Published on
 * `window.wpuf.frontend` by the runtime bundle; the apps resolve this
 * module to that global (webpack.wpuf-externals.js FRONTEND_MAP).
 *
 * @since WPUF_SINCE
 */
import * as api from './api';
import * as icons from './icons';
import { Avatar, Badge, Button, IconButton, Notice, Pill, Skeleton, SkeletonFormRows, SkeletonLines, SkeletonRows, Spinner, cx } from './components/primitives';
import { Card, CardBody, CardFooter, CardHeader, DetailList, EmptyState, Pagination, RailItem, StatCard, StateCard } from './components/layout';
import { Input, Tabs, Textarea, buttonClasses, cn, tabsPanelId } from './ui';
import { CancelPlanForm, PlanCard, SubscriptionCard } from './components/plans';
import Field, { FieldLabel, isRequired } from './components/Field';
import ServerHtml, { loadAssets, mountedRoots } from './components/ServerHtml';
import PostsTable from './components/PostsTable';
import ProfileHero from './components/ProfileHero';
import { AvatarPhoto, CoverPhotoActions } from './components/PhotoControls';
import Select, { SelectModeContext } from './ui/Select';
import confirmDialog, { alertDialog, loginDialog } from './ui/dialog';
import FormRenderer from './form/FormRenderer';
import useForm, { flatten } from './form/useForm';
import { isVisible, submitAllowed, visibleNames } from './form/conditions';
import { messages as validationMessages, rowError, validateAll, validateField } from './form/validation';
import { afterSubmit, buildPayload } from './form/payload';
import { hiddenInputs, mergeFormInputs } from './form/formData';
import useSaveProgress, { withProgress } from './form/progress';
import { fieldComponent, registerField, registry } from './fields';
import { CheckboxField, Counter, HiddenField, HtmlField, MultiSelect, MultiSelectField, RadioField, SectionBreakField, SelectField, TextField, TextareaField, optionsOf } from './fields/basic';
import { useOutside, useUid } from './form/hooks';
import { fieldKey, ruleMatches, rulesOf } from './form/conditions';
import RichTextField from './fields/RichText';
import UploadField from './fields/Upload';

/**
 * Mount a React app on every root the server rendered for it.
 *
 * @param {string}   app    'forms' | 'account'
 * @param {Function} render ( root, boot ) => React root (kept, so ServerHtml
 *                          unmounts it when the markup around it goes)
 */
export function mountAll( app, render ) {
    const mount = () => {
        document.querySelectorAll( `[data-wpuf-mount="${ app }"]` ).forEach( ( root ) => {
            if ( root.dataset.mounted ) {
                return;
            }

            root.dataset.mounted = '1';

            const script = root.querySelector( 'script.wpuf-boot' );
            let boot = {};

            try {
                boot = script ? JSON.parse( script.textContent || '{}' ) : {};
            } catch ( e ) {
                boot = {};
            }

            const app = render( root, boot );

            if ( app && app.unmount ) {
                mountedRoots.set( root, app );
            }
        } );
    };

    if ( 'loading' === document.readyState ) {
        document.addEventListener( 'DOMContentLoaded', mount );
    } else {
        mount();
    }

    // Page builders and the account shell add roots later.
    document.addEventListener( 'wpuf:frontend:html', mount );
}

export {
    api,
    icons,
    Avatar,
    Badge,
    Button,
    IconButton,
    buttonClasses,
    Input,
    Textarea,
    Tabs,
    tabsPanelId,
    cn,
    Notice,
    Pill,
    Skeleton,
    SkeletonFormRows,
    SkeletonLines,
    SkeletonRows,
    Spinner,
    cx,
    Card,
    CardHeader,
    CardBody,
    CardFooter,
    DetailList,
    EmptyState,
    Pagination,
    PostsTable,
    ProfileHero,
    AvatarPhoto,
    CoverPhotoActions,
    RailItem,
    StatCard,
    StateCard,
    CancelPlanForm,
    PlanCard,
    SubscriptionCard,
    Field,
    FieldLabel,
    isRequired,
    ServerHtml,
    loadAssets,
    confirmDialog,
    alertDialog,
    loginDialog,
    FormRenderer,
    useForm,
    flatten,
    isVisible,
    submitAllowed,
    visibleNames,
    rowError,
    validateAll,
    validateField,
    validationMessages,
    afterSubmit,
    buildPayload,
    hiddenInputs,
    mergeFormInputs,
    useSaveProgress,
    withProgress,
    fieldComponent,
    registerField,
    registry,
    CheckboxField,
    HiddenField,
    HtmlField,
    MultiSelectField,
    RadioField,
    SectionBreakField,
    SelectField,
    TextField,
    TextareaField,
    RichTextField,
    UploadField,
    optionsOf,
    Counter,
    MultiSelect,
    Select,
    SelectModeContext,
    useOutside,
    useUid,
    fieldKey,
    ruleMatches,
    rulesOf,
};
