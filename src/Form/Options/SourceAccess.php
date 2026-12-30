<?php

/**
 * Who may list a post type's stored values through a Dropdown.
 *
 * A Dropdown fed from a post type shows a field's value from every published post, and
 * the field can be one the site never shows, such as a group contact's email address.
 * On a published page that is the page's own choice. Before that, it takes someone who
 * may edit other people's posts of that type, because anyone who can write a draft can
 * put a form in it and name any field.
 *
 * Filter: `divi_active_form/can_read_source`.
 *
 * @package DiviActiveForm
 */

declare(strict_types=1);

namespace DiviActiveForm\Form\Options;

use DiviActiveForm\Form\FieldDefinition;
use DiviActiveForm\Form\FieldType;

if (! defined('ABSPATH')) {
    exit;
}

final class SourceAccess
{
    /**
     * Whether the current user may list the values stored on this post type.
     */
    public static function allowed(string $postType): bool
    {
        $postType = sanitize_key($postType);
        $type     = '' !== $postType ? get_post_type_object($postType) : null;
        $needs    = $type->cap->edit_others_posts ?? null;
        $allowed  = is_string($needs) && current_user_can($needs);

        /**
         * Filters whether the current user may list a post type's stored values while
         * building a form.
         *
         * @param bool   $allowed  True for someone who may edit others' posts of the type.
         * @param string $postType
         */
        return true === apply_filters('divi_active_form/can_read_source', $allowed, $postType);
    }

    /**
     * Whether a field must be left out of the form being rendered: it reads a post type,
     * the reader could have written the form themselves, they may not list that post
     * type's values, and this is not a published page.
     *
     * Visitors are never affected: they cannot write a form.
     */
    public static function withheld(FieldDefinition $field): bool
    {
        return FieldType::Acf === $field->type
            && ( current_user_can('edit_posts') || current_user_can('edit_pages') )
            && ! self::allowed($field->acfPostType)
            && ! self::onPublishedPage();
    }

    /**
     * Whether this is the front end showing a published post, rather than a preview, the
     * admin, or a REST or AJAX request rendering content somebody sent.
     */
    private static function onPublishedPage(): bool
    {
        if (is_admin() || wp_doing_ajax() || wp_is_serving_rest_request() || is_preview() || is_customize_preview()) {
            return false;
        }
        // Divi's own preview renders the content posted to it.
        if (function_exists('is_et_pb_preview') && is_et_pb_preview()) {
            return false;
        }

        return 'publish' === get_post_status();
    }
}
