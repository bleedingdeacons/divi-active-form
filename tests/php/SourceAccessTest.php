<?php

declare(strict_types=1);

use Brain\Monkey\Functions;
use DiviActiveForm\Form\FieldDefinition;
use DiviActiveForm\Form\FieldType;
use DiviActiveForm\Form\Options\SourceAccess;
use DiviActiveForm\Rest\FormController;

/** Someone holding only these capabilities, on a page in this state. */
function dafReader(array $caps, string $postStatus = 'draft', array $context = []): void
{
    Functions\when('current_user_can')->alias(static fn (string $cap): bool => in_array($cap, $caps, true));
    Functions\when('get_post_type_object')->alias(static fn (string $type): ?object => match ($type) {
        'tsml_group' => (object) [ 'cap' => (object) [ 'edit_others_posts' => 'edit_others_posts' ] ],
        'member'     => (object) [ 'cap' => (object) [ 'edit_others_posts' => 'edit_others_members' ] ],
        default      => null,
    });
    Functions\when('get_post_status')->justReturn('' === $postStatus ? false : $postStatus);
    foreach ([ 'is_admin', 'wp_doing_ajax', 'wp_is_serving_rest_request', 'is_preview', 'is_customize_preview' ] as $check) {
        Functions\when($check)->justReturn(in_array($check, $context, true));
    }
}

function dafContactField(string $postType = 'tsml_group'): FieldDefinition
{
    return new FieldDefinition('contact', 'Contact', FieldType::Acf, acfPostType: $postType, acfField: 'contact_1_email');
}

const DAF_CONTRIBUTOR = [ 'read', 'edit_posts' ];
const DAF_EDITOR      = [ 'read', 'edit_posts', 'publish_posts', 'edit_others_posts' ];

describe('SourceAccess::allowed', function (): void {
    it('needs the right to edit others\' posts of that very type', function (): void {
        dafReader(DAF_EDITOR);
        expect(SourceAccess::allowed('tsml_group'))->toBeTrue()
            ->and(SourceAccess::allowed('member'))->toBeFalse();

        dafReader(DAF_CONTRIBUTOR);
        expect(SourceAccess::allowed('tsml_group'))->toBeFalse();
    });

    it('refuses a missing or unknown post type', function (): void {
        dafReader(DAF_EDITOR);

        expect(SourceAccess::allowed(''))->toBeFalse()
            ->and(SourceAccess::allowed('nope'))->toBeFalse();
    });
});

describe('SourceAccess::withheld', function (): void {
    it('holds back a field in a contributor\'s own draft', function (): void {
        dafReader(DAF_CONTRIBUTOR);

        expect(SourceAccess::withheld(dafContactField()))->toBeTrue();
    });

    it('holds it back for someone who can only edit pages', function (): void {
        dafReader([ 'read', 'edit_pages' ]);

        expect(SourceAccess::withheld(dafContactField()))->toBeTrue();
    });

    it('holds it back when content is rendered on request, whatever post is current', function (string $check): void {
        dafReader(DAF_CONTRIBUTOR, 'publish', [ $check ]);

        expect(SourceAccess::withheld(dafContactField()))->toBeTrue();
    })->with([ 'is_admin', 'wp_doing_ajax', 'wp_is_serving_rest_request', 'is_preview', 'is_customize_preview' ]);

    it('holds it back where there is no current post', function (): void {
        dafReader(DAF_CONTRIBUTOR, '');

        expect(SourceAccess::withheld(dafContactField()))->toBeTrue();
    });

    it('shows it on a published page, to a contributor and to a visitor', function (): void {
        dafReader(DAF_CONTRIBUTOR, 'publish');
        expect(SourceAccess::withheld(dafContactField()))->toBeFalse();

        dafReader([], 'publish');
        expect(SourceAccess::withheld(dafContactField()))->toBeFalse();
    });

    it('never affects a visitor, an editor or a field that reads no post type', function (): void {
        dafReader([], '');
        expect(SourceAccess::withheld(dafContactField()))->toBeFalse();

        dafReader(DAF_EDITOR);
        expect(SourceAccess::withheld(dafContactField()))->toBeFalse();

        dafReader(DAF_CONTRIBUTOR);
        expect(SourceAccess::withheld(new FieldDefinition('size', 'Size', FieldType::Select, options: 'Small')))->toBeFalse();
    });
});

describe('the builder\'s routes', function (): void {
    it('give a post type\'s fields and values to an editor, not a contributor', function (): void {
        $fields  = new WP_REST_Request([ 'postType' => 'tsml_group' ]);
        $options = new WP_REST_Request([ 'acfPostType' => 'tsml_group', 'acfField' => 'contact_1_email' ]);

        dafReader(DAF_CONTRIBUTOR);
        expect(FormController::canReadFields($fields))->toBeFalse()
            ->and(FormController::canReadOptions($options))->toBeFalse();

        dafReader(DAF_EDITOR);
        expect(FormController::canReadFields($fields))->toBeTrue()
            ->and(FormController::canReadOptions($options))->toBeTrue();
    });

    it('still preview a JSON source for anyone who can write posts, and nobody else', function (): void {
        $options = new WP_REST_Request([ 'source' => '/wp-json/divi-active-form/v1/example-options' ]);

        dafReader(DAF_CONTRIBUTOR);
        expect(FormController::canReadOptions($options))->toBeTrue();

        dafReader([ 'read' ]);
        expect(FormController::canReadOptions($options))->toBeFalse();
    });
});
