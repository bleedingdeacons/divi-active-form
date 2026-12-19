<?php

/**
 * Options for a Dropdown fed from a post type: the values of one field across every
 * published post of that post type.
 *
 * By default each distinct value is one option, used as both value and label, in
 * natural order. With $byPostId each post is one option instead: its ID is the value
 * and its field value the label (several values joined with commas), ordered by label.
 * Posts where the field is empty are skipped. The field can be (see PostTypeFields):
 *
 * - one of the post's own fields (`post_title`, `post_name`, `post_excerpt`,
 *   `post_date` as YYYY-MM-DD, `post_author` as the author's display name);
 * - a taxonomy, `taxonomy:<name>`, where each of a post's terms is its own value;
 * - anything else: read with ACF's get_field() when ACF is active, so formatted values
 *   (a Select's chosen label, a Post Object's title, a Taxonomy field's term names) come
 *   out readable; without ACF, or for a key that is not an ACF field, plain post meta.
 *
 * With $linkedType and $linkedField, only posts that a published post of $linkedType
 * links to are read: those whose ID is in its $linkedField meta. That is how to leave out
 * posts that stay published themselves but are no longer in use, such as a 12 Step
 * Meeting List group whose meetings are all drafts (`tsml_meeting`, `group_id`).
 *
 * Built on the server when the page renders and again on submit, so a submitted value
 * must be one the field currently holds on some post (or, by post ID, the ID of a
 * published post whose field is not empty), and on a post the link filter lets through.
 *
 * @package DiviActiveForm
 */

declare(strict_types=1);

namespace DiviActiveForm\Form\Options;

use DiviActiveForm\Form\PostTypeFields;

if (! defined('ABSPATH')) {
    exit;
}

final class AcfFieldOptions
{
    /** More posts than this are not read; the dropdown would be unusable long before. */
    private const MAX_POSTS = 2000;

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(string $postType, string $fieldName, bool $byPostId = false, string $linkedType = '', string $linkedField = ''): array
    {
        $postType  = sanitize_key($postType);
        $fieldName = trim($fieldName);
        if ('' === $postType || '' === $fieldName || ! post_type_exists($postType)) {
            return [];
        }

        $posts = get_posts(
            [
                'post_type'        => $postType,
                'post_status'      => 'publish',
                'posts_per_page'   => self::MAX_POSTS,
                'fields'           => 'ids',
                'no_found_rows'    => true,
                'suppress_filters' => false,
            ]
        );

        $linked = self::linkedPosts($linkedType, $linkedField);
        $values = [];
        $byPost = [];
        foreach ($posts as $post) {
            $postId = $post instanceof \WP_Post ? $post->ID : ( is_numeric($post) ? (int) $post : 0 );
            if ($postId <= 0 || ( null !== $linked && ! isset($linked[ $postId ]) )) {
                continue;
            }
            if ($byPostId) {
                $label = implode(', ', array_filter(self::values($fieldName, $postId), static fn (string $s): bool => '' !== $s));
                if ('' !== $label) {
                    $byPost[ $postId ] = $label;
                }
                continue;
            }
            foreach (self::values($fieldName, $postId) as $text) {
                if ('' !== $text) {
                    $values[ $text ] = true;
                }
            }
        }

        if ($byPostId) {
            return self::postOptions($byPost);
        }

        $texts = array_map('strval', array_keys($values));
        natcasesort($texts);

        $options = [];
        foreach ($texts as $text) {
            $options[] = [
                'value' => $text,
                'label' => $text,
            ];
        }

        return $options;
    }

    /**
     * The IDs of the posts that published posts of $linkedType link to, as keys; or null
     * when there is no link filter, which takes both settings. An unknown post type links
     * to nothing: better an empty dropdown than one listing what it was set to leave out.
     *
     * @return array<int, true>|null
     */
    private static function linkedPosts(string $linkedType, string $linkedField): ?array
    {
        $linkedType  = sanitize_key($linkedType);
        $linkedField = trim($linkedField);
        if ('' === $linkedType || '' === $linkedField) {
            return null;
        }
        if (! post_type_exists($linkedType)) {
            return [];
        }

        // Every one of them: a post left unread here would hide the post it links to.
        $linking = get_posts(
            [
                'post_type'        => $linkedType,
                'post_status'      => 'publish',
                'posts_per_page'   => -1,
                'fields'           => 'ids',
                'no_found_rows'    => true,
                'suppress_filters' => false,
            ]
        );
        $ids = [];
        foreach ($linking as $post) {
            $ids[] = $post instanceof \WP_Post ? $post->ID : (int) $post;
        }
        // An ID-only query does not load meta; without this each post costs a query.
        update_meta_cache('post', $ids);

        $linked = [];
        foreach ($ids as $id) {
            // Raw meta: an ID, or for an ACF Relationship a list of them.
            foreach ((array) get_post_meta($id, $linkedField, false) as $value) {
                foreach ((array) $value as $target) {
                    if (is_numeric($target)) {
                        $linked[ (int) $target ] = true;
                    }
                }
            }
        }

        return $linked;
    }

    /**
     * One option per post, ordered by label (then ID, so equal labels keep a fixed order).
     *
     * @param array<int, string> $labels Post ID => label.
     * @return list<array{value: string, label: string}>
     */
    private static function postOptions(array $labels): array
    {
        $ids = array_keys($labels);
        usort(
            $ids,
            static fn (int $a, int $b): int => strnatcasecmp($labels[ $a ], $labels[ $b ]) ?: $a <=> $b
        );

        return array_map(
            static fn (int $id): array => [
                'value' => (string) $id,
                'label' => $labels[ $id ],
            ],
            $ids
        );
    }

    /**
     * One post's value(s) for the field, as text.
     *
     * @return list<string>
     */
    private static function values(string $fieldName, int $postId): array
    {
        if (str_starts_with($fieldName, PostTypeFields::TAXONOMY_PREFIX)) {
            $terms = wp_get_post_terms($postId, substr($fieldName, strlen(PostTypeFields::TAXONOMY_PREFIX)), [ 'fields' => 'names' ]);

            return is_array($terms) ? array_values(array_map(static fn (mixed $term): string => self::text($term), $terms)) : [];
        }

        if (array_key_exists($fieldName, PostTypeFields::CORE)) {
            $post = get_post($postId);
            if (! $post instanceof \WP_Post) {
                return [];
            }

            return [ match ($fieldName) {
                'post_date'   => substr(self::text($post->post_date), 0, 10),
                'post_author' => self::text(get_the_author_meta('display_name', (int) $post->post_author)),
                default       => self::text($post->{$fieldName} ?? ''),
            } ];
        }

        $raw = function_exists('get_field') ? get_field($fieldName, $postId) : get_post_meta($postId, $fieldName, true);

        return [ self::text($raw) ];
    }

    /**
     * A field value as one line of text: scalars as they are; a Select's
     * { value, label } as its label; a post as its title; a term as its name; a list
     * of any of these joined with commas. Anything else is empty.
     */
    public static function text(mixed $raw): string
    {
        if (is_bool($raw)) {
            return $raw ? '1' : '';
        }
        if (is_scalar($raw)) {
            return trim(wp_strip_all_tags((string) $raw));
        }
        if ($raw instanceof \WP_Post) {
            return trim($raw->post_title);
        }
        if (is_object($raw) && isset($raw->name) && is_scalar($raw->name)) {
            return trim((string) $raw->name);
        }
        if (is_array($raw)) {
            if (array_key_exists('label', $raw) && is_scalar($raw['label'])) {
                return trim((string) $raw['label']);
            }
            $parts = array_filter(array_map([ self::class, 'text' ], array_values($raw)), static fn (string $s): bool => '' !== $s);

            return implode(', ', $parts);
        }

        return '';
    }
}
