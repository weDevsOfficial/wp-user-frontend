/**
 * Whether the canvas finished its first render: a field row that mounts after
 * that was just added (click, drop, duplicate) and enters with the app's
 * page-change fade; the rows of the first render do not.
 *
 * @since WPUF_SINCE
 */
let ready = false;

export const fieldsReady = () => ready;

/**
 * @param {boolean} value Ready.
 */
export const setFieldsReady = ( value ) => {
    ready = value;
};
