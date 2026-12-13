<?php

declare(strict_types=1);

namespace IndianOpinion\FeaturedFromPrompt\Tests\Unit;

use IndianOpinion\FeaturedFromPrompt\MediaVisibility;
use IndianOpinion\FeaturedFromPrompt\Reason;
use IndianOpinion\FeaturedFromPrompt\Suggestions;
use IndianOpinion\FeaturedFromPrompt\Tests\TestCase;
use WP;

/**
 * Issue #22: an unreviewed suggestion on a published post must not reach
 * anonymous visitors or subscribers through core media, while a user of the
 * media library still sees it and accepted suggestions stay public.
 */
final class MediaVisibilityTest extends TestCase
{
    private const SUBSCRIBER = 21;

    protected function setUp(): void
    {
        parent::setUp();
        WP::add_user(self::SUBSCRIBER, ['read'], 'subscriber@example.org');
    }

    private function pending(): int
    {
        $record = $this->generate($this->post());
        $this->assertSame(Reason::SUGGESTION_READY, $record->reason);
        $id = $record->attachment_id();
        $this->assertSame('pending', Suggestions::state($id));
        return $id;
    }

    /** @return array<string, mixed> */
    private function collection_args(): array
    {
        return apply_filters('rest_attachment_query', ['post_type' => 'attachment'], new \WP_REST_Request('GET', '/wp/v2/media'));
    }

    private function single(int $id): mixed
    {
        return apply_filters('rest_request_before_callbacks', null, [], new \WP_REST_Request('GET', '/wp/v2/media/' . $id));
    }

    public function test_collection_and_search_leave_out_unreviewed_suggestions_for_visitors(): void
    {
        foreach ([0, self::SUBSCRIBER] as $user) {
            WP::$current_user = $user;
            $args = $this->collection_args();
            $this->assertSame([[
                'relation' => 'OR',
                ['key' => Suggestions::META_STATE, 'compare' => 'NOT EXISTS'],
                ['key' => Suggestions::META_STATE, 'value' => 'accepted', 'compare' => '='],
            ]], $args['meta_query']);
        }

        // An existing meta query is kept and combined.
        WP::$current_user = 0;
        $args = apply_filters('rest_attachment_query', ['meta_query' => [['key' => 'x']]], null);
        $this->assertSame('AND', $args['meta_query']['relation']);
        $this->assertSame([['key' => 'x']], $args['meta_query'][0]);

        // A media library user gets core's query unchanged.
        WP::$current_user = self::EDITOR;
        $this->assertArrayNotHasKey('meta_query', $this->collection_args());
    }

    public function test_a_single_unreviewed_item_answers_as_an_unknown_id(): void
    {
        $id = $this->pending();
        $plain = $this->image_attachment($this->post());

        foreach ([0, self::SUBSCRIBER] as $user) {
            WP::$current_user = $user;
            $response = $this->single($id);
            $this->assertInstanceOf(\WP_Error::class, $response);
            $this->assertSame('rest_post_invalid_id', $response->get_error_code());
            $this->assertSame(['status' => 404], $response->get_error_data());
            $this->assertNull($this->single($plain), 'other attachments are left to core');
        }
        // A sub-route of the item is covered too.
        WP::$current_user = 0;
        $sub = apply_filters('rest_request_before_callbacks', null, [], new \WP_REST_Request('POST', '/wp/v2/media/' . $id . '/edit'));
        $this->assertInstanceOf(\WP_Error::class, $sub);

        WP::$current_user = self::EDITOR;
        $this->assertNull($this->single($id));

        // Once accepted, the suggestion is public as before.
        $this->assertTrue(Suggestions::accept($id, self::EDITOR)->ok);
        WP::$current_user = 0;
        $this->assertNull($this->single($id));
        $this->assertTrue(MediaVisibility::visible($id));
    }

    public function test_rejected_suggestions_stay_hidden_and_other_routes_are_untouched(): void
    {
        $id = $this->pending();
        Suggestions::reject($id, self::EDITOR, 'off topic');
        $this->assertSame('rejected', Suggestions::state($id));
        WP::$current_user = 0;
        $this->assertFalse(MediaVisibility::visible($id));
        $other = apply_filters('rest_request_before_callbacks', null, [], new \WP_REST_Request('GET', '/wp/v2/posts/' . $id));
        $this->assertNull($other);
    }

    public function test_the_attachment_page_of_an_unreviewed_suggestion_is_a_404(): void
    {
        global $wp_query;
        $id = $this->pending();
        WP::$context['attachment'] = true;
        WP::$context['queried'] = $id;

        $wp_query = new \WP_Query();
        WP::$current_user = 0;
        do_action('template_redirect');
        $this->assertTrue($wp_query->is_404);
        $this->assertSame(404, WP::$context['status'] ?? null);
        $this->assertTrue(WP::$context['nocache'] ?? false);

        $wp_query = new \WP_Query();
        unset(WP::$context['status']);
        WP::$current_user = self::EDITOR;
        do_action('template_redirect');
        $this->assertFalse($wp_query->is_404);
        $this->assertArrayNotHasKey('status', WP::$context);
        $wp_query = null;
    }

    public function test_the_capability_can_be_changed(): void
    {
        $id = $this->pending();
        add_filter(MediaVisibility::CAPABILITY_FILTER, static fn () => 'manage_options');
        WP::add_user(30, ['upload_files'], 'author@example.org');
        WP::$current_user = 30;
        $this->assertFalse(MediaVisibility::visible($id));
        WP::$current_user = self::EDITOR;
        $this->assertTrue(MediaVisibility::visible($id));
    }
}
