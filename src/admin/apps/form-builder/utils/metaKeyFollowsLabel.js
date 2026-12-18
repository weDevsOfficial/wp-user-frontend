/**
 * Ids of fields added in this builder session whose meta key still follows
 * the label (#1802, develop's window.wpuf_meta_key_follows_label). Saved and
 * template fields are never in it, so a label edit keeps their key; a key
 * typed by hand takes the field out.
 *
 * @since WPUF_SINCE
 */
export const metaKeyFollowsLabel = new Set();
