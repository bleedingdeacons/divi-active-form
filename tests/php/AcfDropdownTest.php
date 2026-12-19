<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use DiviActiveForm\Form\AcfFields;
use DiviActiveForm\Form\FieldDefinition;
use DiviActiveForm\Form\FieldType;
use DiviActiveForm\Form\Options\AcfFieldOptions;
use DiviActiveForm\Form\Options\FieldOptions;

/** Projects 10–14 and their `region` values, as get_field() would return them. */
function dafRegions(): void
{
    $regions = [ 10 => 'Bristol', 11 => 'Bath', 12 => '', 13 => 'bristol', 14 => 'Bristol' ];
    Functions\when('post_type_exists')->alias(static fn (string $type): bool => 'project' === $type);
    Functions\when('get_posts')->alias(static function (array $args) use ($regions): array {
        $GLOBALS['dafGetPostsArgs'] = $args;

        return array_keys($regions);
    });
    Functions\when('get_field')->alias(static fn (string $name, int $id): mixed => 'region' === $name ? $regions[ $id ] : null);
}

describe('AcfFieldOptions', function (): void {
    it('lists each distinct value of the field across the post type, in natural order, skipping empty ones', function (): void {
        dafRegions();

        expect(AcfFieldOptions::options('project', 'region'))->toBe([
            [ 'value' => 'Bath', 'label' => 'Bath' ],
            [ 'value' => 'Bristol', 'label' => 'Bristol' ],
            [ 'value' => 'bristol', 'label' => 'bristol' ],
        ]);
    });

    it('lists one option per post by ID, labelled with the field, skipping posts where it is empty', function (): void {
        dafRegions();

        expect(AcfFieldOptions::options('project', 'region', true))->toBe([
            [ 'value' => '11', 'label' => 'Bath' ],
            [ 'value' => '10', 'label' => 'Bristol' ],
            [ 'value' => '13', 'label' => 'bristol' ],
            [ 'value' => '14', 'label' => 'Bristol' ],
        ]);
    });

    it('reads published posts of the chosen post type', function (): void {
        dafRegions();
        AcfFieldOptions::options('project', 'region');

        expect($GLOBALS['dafGetPostsArgs'])->toMatchArray([ 'post_type' => 'project', 'post_status' => 'publish', 'fields' => 'ids' ]);
    });

    it('returns nothing without a post type and field, or for an unknown post type', function (): void {
        dafRegions();

        expect(AcfFieldOptions::options('', 'region'))->toBe([])
            ->and(AcfFieldOptions::options('project', ''))->toBe([])
            ->and(AcfFieldOptions::options('nope', 'region'))->toBe([]);
    });

    it('turns formatted ACF values into readable text', function (): void {
        $post             = new WP_Post();
        $post->post_title = 'Harbourside';
        $term             = (object) [ 'name' => 'Events' ];

        expect(AcfFieldOptions::text(' <b>Bath</b> '))->toBe('Bath')
            ->and(AcfFieldOptions::text(12))->toBe('12')
            ->and(AcfFieldOptions::text(true))->toBe('1')
            ->and(AcfFieldOptions::text(false))->toBe('')
            ->and(AcfFieldOptions::text(null))->toBe('')
            ->and(AcfFieldOptions::text([ 'value' => 'b', 'label' => 'Bath' ]))->toBe('Bath')
            ->and(AcfFieldOptions::text($post))->toBe('Harbourside')
            ->and(AcfFieldOptions::text($term))->toBe('Events')
            ->and(AcfFieldOptions::text([ 'Red', '', 'Blue' ]))->toBe('Red, Blue');
    });

    it('serves the ACF Dropdown through FieldOptions, so submissions are checked against the same list', function (): void {
        dafRegions();
        $field = new FieldDefinition('region', 'Region', FieldType::Acf, acfPostType: 'project', acfField: 'region');

        expect(array_column(( new FieldOptions() )->options($field), 'value'))->toBe([ 'Bath', 'Bristol', 'bristol' ]);
    });
});

describe('AcfFieldOptions on post fields and taxonomies', function (): void {
    beforeEach(function (): void {
        Functions\when('post_type_exists')->justReturn(true);
        Functions\when('get_posts')->justReturn([ 20, 21, 22 ]);
    });

    it('reads the post\'s own fields, with dates as YYYY-MM-DD and authors by name', function (): void {
        $posts = [
            20 => [ 'post_title' => 'Bath Tuesday', 'post_date' => '2026-11-03 19:30:00', 'post_author' => 1 ],
            21 => [ 'post_title' => 'Bristol Friday', 'post_date' => '2026-11-03 10:00:00', 'post_author' => 2 ],
            22 => [ 'post_title' => '', 'post_date' => '2026-12-01 09:00:00', 'post_author' => 2 ],
        ];
        Functions\when('get_post')->alias(static function (int $id) use ($posts): WP_Post {
            $post = new WP_Post();
            foreach ($posts[ $id ] as $key => $value) {
                $post->{$key} = $value;
            }

            return $post;
        });
        Functions\when('get_the_author_meta')->alias(static fn (string $field, int $id): string => [ 1 => 'Ann', 2 => 'Bob' ][ $id ]);

        expect(array_column(AcfFieldOptions::options('tsml_group', 'post_title'), 'value'))->toBe([ 'Bath Tuesday', 'Bristol Friday' ])
            ->and(array_column(AcfFieldOptions::options('tsml_group', 'post_date'), 'value'))->toBe([ '2026-11-03', '2026-12-01' ])
            ->and(array_column(AcfFieldOptions::options('tsml_group', 'post_author'), 'value'))->toBe([ 'Ann', 'Bob' ]);
    });

    it('lists each term of a taxonomy once, across every post', function (): void {
        Functions\when('wp_get_post_terms')->alias(static fn (int $id, string $taxonomy): array => 'category' === $taxonomy
            ? [ 20 => [ 'News', 'Events' ], 21 => [ 'News' ], 22 => [] ][ $id ]
            : []);

        expect(array_column(AcfFieldOptions::options('post', 'taxonomy:category'), 'value'))->toBe([ 'Events', 'News' ]);
    });
});

describe('ACF Dropdown rendering', function (): void {
    it('renders a select with the options, and flags an empty one', function (): void {
        $field = new FieldDefinition('region', 'Region', FieldType::Acf, placeholder: 'Choose a region', acfPostType: 'project', acfField: 'region');

        expect(DiviActiveForm\Render\FieldRenderer::render($field, [ [ 'value' => 'Bath', 'label' => 'Bath' ] ], 'r'))
            ->toContain('<select class="daf-field__input daf-field__select" id="r" name="region"')
            ->toContain('<option value="">Choose a region</option><option value="Bath">Bath</option>')
            ->not->toContain('type="acf"')
            ->and(DiviActiveForm\Render\FieldRenderer::render($field, [], 'r'))->toContain('data-daf-empty=');
    });
});

describe('ACF Dropdown settings', function (): void {
    it('reads the post type and field from a Form Field', function (): void {
        $attrs = [ 'fieldItem' => [
            'innerContent' => [ 'desktop' => [ 'value' => 'Region' ] ],
            'advanced'     => [
                'type'        => [ 'desktop' => [ 'value' => 'acf' ] ],
                'acfPostType' => [ 'desktop' => [ 'value' => 'Project' ] ],
                'acfField'    => [ 'desktop' => [ 'value' => ' daf_region ' ] ],
            ],
        ] ];
        $field = FieldDefinition::fromAttrs($attrs);

        expect($field->type)->toBe(FieldType::Acf)
            ->and($field->type->hasChoices())->toBeTrue()
            ->and($field->acfPostType)->toBe('project')
            ->and($field->acfField)->toBe('daf_region')
            ->and(FieldDefinition::fromArray($field->toArray()))->toEqual($field);
    });
});

describe('AcfFields', function (): void {
    it('lists every ACF field name once, labelled with its group', function (): void {
        Functions\when('acf_get_field_groups')->justReturn([ [ 'title' => 'Projects' ], [ 'title' => 'Other' ] ]);
        Functions\when('acf_get_fields')->alias(static fn (array $group): array => 'Projects' === $group['title']
            ? [ [ 'name' => 'region', 'label' => 'Region' ], [ 'name' => 'code', 'label' => '' ] ]
            : [ [ 'name' => 'region', 'label' => 'Duplicate' ] ]);

        expect(AcfFields::options())->toBe([
            [ 'value' => 'code', 'label' => 'code (code) · Projects' ],
            [ 'value' => 'region', 'label' => 'Region (region) · Projects' ],
        ]);
    });

    it('is empty when ACF has no field groups', function (): void {
        Functions\when('acf_get_field_groups')->justReturn(null);

        expect(AcfFields::options())->toBe([]);
    });
});

describe('Option Value', function (): void {
    it('keeps Post ID through the signed schema and treats anything else as Field Value', function (): void {
        $field = FieldDefinition::fromArray([ 'name' => 'project', 'label' => 'Project', 'type' => 'acf', 'acfPostType' => 'project', 'acfField' => 'post_title', 'acfValue' => 'id' ]);

        expect($field->valuesArePostIds())->toBeTrue()
            ->and(FieldDefinition::fromArray($field->toArray())->acfValue)->toBe('id')
            ->and(FieldDefinition::fromArray([ 'name' => 'r', 'acfValue' => 'slug' ])->acfValue)->toBe('field')
            ->and(FieldDefinition::fromArray([ 'name' => 'r' ])->valuesArePostIds())->toBeFalse();
    });
});

describe('Only If Linked From', function (): void {
    beforeEach(function (): void {
        // Groups 1-5 are all published. Meetings 50-53 are the published ones; 1 and 3
        // are linked by ID, 4 by an ACF Relationship's list, and nothing links to 2 or 5.
        $meta = [ 50 => [ '1' ], 51 => [ '3' ], 52 => [ [ '4', '3' ] ], 53 => [ '', 'none' ] ];
        $GLOBALS['dafQueries'] = [];
        Functions\when('post_type_exists')->alias(static fn (string $type): bool => in_array($type, [ 'tsml_group', 'tsml_meeting' ], true));
        Functions\when('get_posts')->alias(static function (array $args) use ($meta): array {
            $GLOBALS['dafQueries'][] = $args;

            return 'tsml_meeting' === $args['post_type'] ? array_keys($meta) : [ 1, 2, 3, 4, 5 ];
        });
        Functions\when('get_field')->alias(static fn (string $name, int $id): string => 'Group ' . $id);
        Functions\when('update_meta_cache')->justReturn([]);
        Functions\when('get_post_meta')->alias(static fn (int $id, string $key, bool $single): array => 'group_id' === $key ? $meta[ $id ] : []);
    });

    it('lists only the posts a published post of that type links to', function (): void {
        expect(array_column(AcfFieldOptions::options('tsml_group', 'name', true, 'tsml_meeting', 'group_id'), 'value'))->toBe([ '1', '3', '4' ])
            ->and(array_column(AcfFieldOptions::options('tsml_group', 'name', false, 'tsml_meeting', 'group_id'), 'value'))->toBe([ 'Group 1', 'Group 3', 'Group 4' ]);
    });

    it('reads every published linking post, so none is cut off and hides the post it links to', function (): void {
        AcfFieldOptions::options('tsml_group', 'name', true, 'tsml_meeting', 'group_id');

        expect(array_column($GLOBALS['dafQueries'], null, 'post_type')['tsml_meeting'])
            ->toMatchArray([ 'post_status' => 'publish', 'posts_per_page' => -1 ]);
    });

    it('leaves nothing out until both settings are set', function (): void {
        expect(AcfFieldOptions::options('tsml_group', 'name', true))->toHaveCount(5)
            ->and(AcfFieldOptions::options('tsml_group', 'name', true, 'tsml_meeting', ''))->toHaveCount(5)
            ->and(AcfFieldOptions::options('tsml_group', 'name', true, '', 'group_id'))->toHaveCount(5);
    });

    it('lists nothing when the linking post type does not exist', function (): void {
        expect(AcfFieldOptions::options('tsml_group', 'name', true, 'nope', 'group_id'))->toBe([]);
    });

    it('is read from the Form Field, survives the signed schema, and keeps its own cached list', function (): void {
        $setting = static fn (string $value): array => [ 'desktop' => [ 'value' => $value ] ];
        $field   = FieldDefinition::fromAttrs([ 'fieldItem' => [
            'innerContent' => $setting('Group'),
            'advanced'     => array_map($setting, [
                'type'        => 'select',
                'optionsFrom' => 'acf',
                'acfPostType' => 'tsml_group',
                'acfField'    => 'name',
                'acfValue'    => 'id',
                'linkedType'  => ' tsml_meeting ',
                'linkedField' => ' group_id ',
            ]),
        ] ]);
        $signed  = FieldDefinition::fromArray($field->toArray());
        $all     = new FieldDefinition('all', 'All', FieldType::Acf, acfPostType: 'tsml_group', acfField: 'name', acfValue: 'id');
        $source  = new FieldOptions();

        expect($signed)->toEqual($field)
            ->and($field->linkedType)->toBe('tsml_meeting')
            ->and($field->linkedField)->toBe('group_id')
            ->and($source->options($all))->toHaveCount(5)
            ->and($source->options($signed))->toHaveCount(3);
    });
});
