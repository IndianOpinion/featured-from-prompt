<?php

declare(strict_types=1);

namespace IndianOpinion\FeaturedFromPrompt;

/**
 * Keeps generated images that no person has accepted out of the public
 * media surfaces core serves: the REST media collection and search, a
 * single REST media item, and the attachment page. Core treats an
 * `inherit` attachment of a published post as public, so without this a
 * pending suggestion's title, filename, review state and private path
 * reached anonymous visitors. Accepted suggestions and every other
 * attachment are left as core serves them.
 */
final class MediaVisibility
{
    /** Filter: the capability that may see unreviewed suggestions in core media. */
    public const CAPABILITY_FILTER = 'ffp_unreviewed_media_capability';

    public static function register(): void
    {
        add_filter('rest_attachment_query', [self::class, 'rest_query'], 10, 2);
        add_filter('rest_request_before_callbacks', [self::class, 'rest_single'], 10, 3);
        add_action('template_redirect', [self::class, 'attachment_page'], 1);
    }

    /**
     * Who may see a pending, rejected, superseded or expired suggestion in
     * core media: by default anyone who may use the media library
     * (`upload_files`), as in wp-admin.
     */
    public static function current_user_may_see_unreviewed(): bool
    {
        $cap = apply_filters(self::CAPABILITY_FILTER, 'upload_files');
        return current_user_can(is_string($cap) && $cap !== '' ? $cap : 'upload_files');
    }

    /** True when the current user may see this attachment in core media. */
    public static function visible(int $attachment_id): bool
    {
        if (!Suggestions::is_generated($attachment_id) || Suggestions::state($attachment_id) === 'accepted') {
            return true;
        }
        return self::current_user_may_see_unreviewed();
    }

    /**
     * `rest_attachment_query`: leave unreviewed suggestions out of the
     * collection and search. Only accepted suggestions carry an `accepted`
     * state; other attachments have no state at all.
     *
     * @param mixed $args
     * @param mixed $request
     * @return array<string, mixed>
     */
    public static function rest_query($args, $request = null): array
    {
        $args = is_array($args) ? $args : [];
        if (self::current_user_may_see_unreviewed()) {
            return $args;
        }
        $clause = [
            'relation' => 'OR',
            ['key' => Suggestions::META_STATE, 'compare' => 'NOT EXISTS'],
            ['key' => Suggestions::META_STATE, 'value' => 'accepted', 'compare' => '='],
        ];
        $existing = isset($args['meta_query']) && is_array($args['meta_query']) ? $args['meta_query'] : [];
        $args['meta_query'] = $existing === [] ? [$clause] : ['relation' => 'AND', $existing, $clause];
        return $args;
    }

    /**
     * `rest_request_before_callbacks`: a single media item that is an
     * unreviewed suggestion answers as core does for an unknown ID.
     *
     * @param mixed $response
     * @param mixed $handler
     * @param mixed $request
     * @return mixed
     */
    public static function rest_single($response, $handler = null, $request = null)
    {
        if (!$request instanceof \WP_REST_Request || $response instanceof \WP_Error) {
            return $response;
        }
        if (preg_match('#^/wp/v2/media/(\d+)(?:/|$)#', $request->get_route(), $m) !== 1) {
            return $response;
        }
        if (self::visible((int) $m[1])) {
            return $response;
        }
        return new \WP_Error('rest_post_invalid_id', 'Invalid post ID.', ['status' => 404]);
    }

    /** `template_redirect`: the attachment page of an unreviewed suggestion is a 404. */
    public static function attachment_page(): void
    {
        if (!is_attachment()) {
            return;
        }
        $id = (int) get_queried_object_id();
        if ($id <= 0 || self::visible($id)) {
            return;
        }
        global $wp_query;
        if ($wp_query instanceof \WP_Query) {
            $wp_query->set_404();
        }
        status_header(404);
        nocache_headers();
    }
}
