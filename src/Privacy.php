<?php

declare(strict_types=1);

namespace IndianOpinion\FeaturedFromPrompt;

/**
 * Personal data exporter and eraser for the user IDs the plugin stores.
 */
final class Privacy
{
    /** Request rows erased per eraser page. */
    public const PAGE = 100;

    /** Keys that hold prompt text, in a request record, a suggestion record or a history entry. */
    private const PROMPT_KEYS = ['prompt', 'negative_prompt', 'revised_prompt', 'prompt_sent'];

    public static function register(): void
    {
        add_filter('wp_privacy_personal_data_exporters', [self::class, 'exporters']);
        add_filter('wp_privacy_personal_data_erasers', [self::class, 'erasers']);
    }

    /**
     * @param array<string, mixed> $exporters
     * @return array<string, mixed>
     */
    public static function exporters(array $exporters): array
    {
        $exporters['featured-from-prompt'] = ['exporter_friendly_name' => 'Featured from prompt', 'callback' => [self::class, 'export']];
        return $exporters;
    }

    /**
     * @param array<string, mixed> $erasers
     * @return array<string, mixed>
     */
    public static function erasers(array $erasers): array
    {
        $erasers['featured-from-prompt'] = ['eraser_friendly_name' => 'Featured from prompt', 'callback' => [self::class, 'erase']];
        return $erasers;
    }

    /** @return array{data: list<array<string, mixed>>, done: bool} */
    public static function export(string $email, int $page = 1): array
    {
        $user = get_user_by('email', $email);
        if (!$user instanceof \WP_User) {
            return ['data' => [], 'done' => true];
        }
        $data = [];
        foreach (Plugin::storage()->requests_by_user((int) $user->ID, 500) as $row) {
            $data[] = [
                'group_id' => 'ffp-requests',
                'group_label' => 'Featured image requests',
                'item_id' => 'ffp-request-' . $row['id'],
                'data' => [
                    ['name' => 'Request', 'value' => (string) $row['id']],
                    ['name' => 'Post', 'value' => (string) $row['post_id']],
                    ['name' => 'Outcome', 'value' => $row['state'] . ' ' . $row['reason']],
                    ['name' => 'Time', 'value' => gmdate('c', (int) $row['created_at'])],
                    ...self::prompt_items([
                        'prompt' => $row['prompt'] ?? '',
                        'negative_prompt' => $row['negative_prompt'] ?? '',
                        'prompt_sent' => is_array($row['record'] ?? null) ? ($row['record']['prompt_sent'] ?? '') : '',
                        'revised_prompt' => is_array($row['record'] ?? null) ? ($row['record']['revised_prompt'] ?? '') : '',
                    ]),
                ],
            ];
        }
        foreach (self::attachments_of((int) $user->ID) as $id) {
            $record = Suggestions::record($id);
            $data[] = [
                'group_id' => 'ffp-suggestions',
                'group_label' => 'Generated image suggestions',
                'item_id' => 'ffp-suggestion-' . $id,
                'data' => [
                    ['name' => 'Attachment', 'value' => (string) $id],
                    ['name' => 'State', 'value' => Suggestions::state($id)],
                    ...((int) ($record['user_id'] ?? 0) === (int) $user->ID ? self::prompt_items($record) : []),
                ],
            ];
        }
        return ['data' => $data, 'done' => true];
    }

    /** @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool} */
    public static function erase(string $email, int $page = 1): array
    {
        $user = get_user_by('email', $email);
        if (!$user instanceof \WP_User) {
            return ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
        }
        $uid = (int) $user->ID;
        $storage = Plugin::storage();
        // The prompt text goes with the user link. A request still queued
        // then ends as prompt_empty instead of running with the text.
        $rows = $storage->requests_by_user($uid, self::PAGE);
        $changed = false;
        foreach ($rows as $row) {
            $storage->update_request((string) $row['id'], [
                'user_id' => 0,
                'prompt' => '',
                'negative_prompt' => '',
                'record' => self::scrub(is_array($row['record'] ?? null) ? $row['record'] : []),
            ]);
            $changed = true;
        }
        if (count($rows) >= self::PAGE) {
            return ['items_removed' => $changed, 'items_retained' => false, 'messages' => [], 'done' => false];
        }
        $changed = $storage->anonymise_user($uid) > 0 || $changed;
        foreach (self::attachments_of($uid) as $id) {
            $record = Suggestions::record($id);
            if ((int) ($record['user_id'] ?? 0) === $uid) {
                $record = self::scrub($record);
                $record['user_id'] = 0;
                update_post_meta($id, Suggestions::META_RECORD, $record);
                $changed = true;
            }
            $history = get_post_meta($id, Suggestions::META_HISTORY, true);
            if (is_array($history)) {
                foreach ($history as $i => $entry) {
                    if (is_array($entry) && (int) ($entry['user'] ?? 0) === $uid) {
                        $history[$i] = self::scrub($entry);
                        $history[$i]['user'] = 0;
                        $changed = true;
                    }
                }
                update_post_meta($id, Suggestions::META_HISTORY, $history);
            }
        }
        return ['items_removed' => $changed, 'items_retained' => false, 'messages' => [], 'done' => true];
    }

    /**
     * Export items for the prompt texts that are not empty.
     *
     * @param array<string, mixed> $source
     * @return list<array{name: string, value: string}>
     */
    private static function prompt_items(array $source): array
    {
        $names = ['prompt' => 'Prompt', 'negative_prompt' => 'Negative prompt', 'prompt_sent' => 'Prompt as sent to the provider', 'revised_prompt' => 'Prompt as revised by the provider'];
        $out = [];
        foreach ($names as $key => $name) {
            $value = $source[$key] ?? '';
            if (is_scalar($value) && (string) $value !== '') {
                $out[] = ['name' => $name, 'value' => (string) $value];
            }
        }
        return $out;
    }

    /**
     * @param array<mixed> $data
     * @return array<mixed>
     */
    private static function scrub(array $data): array
    {
        foreach (self::PROMPT_KEYS as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = '';
            }
        }
        return $data;
    }

    /** @return list<int> */
    private static function attachments_of(int $user_id): array
    {
        $ids = get_posts([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'meta_key' => Suggestions::META_GENERATED,
            'meta_value' => '1',
            'fields' => 'ids',
            'numberposts' => -1,
            'suppress_filters' => true,
        ]);
        $out = [];
        foreach (is_array($ids) ? $ids : [] as $id) {
            $id = (int) $id;
            $record = Suggestions::record($id);
            $history = get_post_meta($id, Suggestions::META_HISTORY, true);
            $in_history = false;
            foreach (is_array($history) ? $history : [] as $entry) {
                if (is_array($entry) && (int) ($entry['user'] ?? 0) === $user_id) {
                    $in_history = true;
                }
            }
            if ((int) ($record['user_id'] ?? 0) === $user_id || $in_history) {
                $out[] = $id;
            }
        }
        return $out;
    }
}
