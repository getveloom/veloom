<?php

declare(strict_types=1);

/**
 * Lightweight stubs for the WordPress runtime functions used by the
 * veloom unit test suite. The real plugin runs inside WordPress, but
 * the unit tests intentionally avoid booting it. Instead, these helpers
 * provide a tiny in-memory replacement for the subset of the API that
 * the unit tests need to exercise.
 */

namespace Veloom\Stubs {
    final class WordPressState
    {
        /** @var array<string, mixed> */
        public static array $options = [];

        /** @var array<string, mixed> */
        public static array $transients = [];

        /** @var array<int, string> */
        public static array $cron = [];

        /** @var array<int, array{0:string, 1:array<int, mixed>}> */
        public static array $cronArgs = [];

        /** @var array<int, string> */
        public static array $actions = [];

        /** @var array<string, array<int, array{callback: callable, acceptedArgs: int}>> */
        public static array $actionCallbacks = [];

        /** @var array<string, array<int, callable>> */
        public static array $filters = [];

        /** @var array<string, array<int, mixed>> */
        public static array $postMeta = [];

        /** @var array<int, array<string, mixed>> */
        public static array $remotePosts = [];

        /**
         * Keyed responses for wp_remote_get() calls. Set $remoteGetResponses[$url]
         * to control what a specific URL returns, e.g.:
         *   WordPressState::$remoteGetResponses[$url] = ['code' => 200, 'body' => '{"state":"ready"}'];
         *   WordPressState::$remoteGetResponses[$url] = ['error' => 'connection refused'];
         *
         * @var array<string, array{code?: int, body?: string, error?: string|null}>
         */
        public static array $remoteGetResponses = [];

        /** @var array<int, array{0: string, 1: array<string, mixed>}> */
        public static array $remoteGetLog = [];

        /** @var array<int, \WP_Post> */
        public static array $posts = [];

        /** @var array<int, array<int, \WP_Post>> */
        public static array $revisions = [];

        /** @var array<string, mixed> */
        public static array $objectCache = [];

        public static bool $usingExtObjectCache = false;

        public static function reset(): void
        {
            self::$options = [];
            self::$transients = [];
            self::$cron = [];
            self::$cronArgs = [];
            self::$actions = [];
            self::$actionCallbacks = [];
            self::$filters = [];
            self::$postMeta = [];
            self::$remotePosts = [];
            self::$remoteGetResponses = [];
            self::$remoteGetLog = [];
            self::$posts = [];
            self::$revisions = [];
            self::$objectCache = [];
            self::$usingExtObjectCache = false;
        }
    }

    final class WP_Error
    {
        /**
         * @param array<string, mixed>|string|null $data
         */
        public function __construct(
            private string $code,
            private string $message,
            private array|string|null $data = null
        ) {
        }

        public function get_error_code(): string
        {
            return $this->code;
        }

        public function get_error_message(): string
        {
            return $this->message;
        }

        public function get_error_data(): array|string|null
        {
            return $this->data;
        }
    }
}

namespace {
    if (! defined('ABSPATH')) {
        define('ABSPATH', __DIR__ . '/');
    }

    if (! defined('MINUTE_IN_SECONDS')) {
        define('MINUTE_IN_SECONDS', 60);
    }

    if (! defined('ARRAY_A')) {
        define('ARRAY_A', 'ARRAY_A');
    }

    if (! defined('HOUR_IN_SECONDS')) {
        define('HOUR_IN_SECONDS', 60 * MINUTE_IN_SECONDS);
    }

    if (! defined('DAY_IN_SECONDS')) {
        define('DAY_IN_SECONDS', 24 * HOUR_IN_SECONDS);
    }

    if (! defined('WEEK_IN_SECONDS')) {
        define('WEEK_IN_SECONDS', 7 * DAY_IN_SECONDS);
    }

    if (! defined('DATE_ATOM')) {
        define('DATE_ATOM', 'Y-m-d\TH:i:sP');
    }

    if (! class_exists('WP_Error')) {
        class_alias(\Veloom\Stubs\WP_Error::class, 'WP_Error');
    }

    if (! class_exists('wpdb')) {
        class wpdb
        {
            public string $prefix = 'wp_';
            public string $options = 'wp_options';
            public array $queries = [];

            public function get_charset_collate(): string
            {
                return 'DEFAULT CHARSET=utf8mb4';
            }

            public function insert(string $table, array $data, array $format = []): int
            {
                $this->queries[] = 'insert:' . $table;

                return 1;
            }

            public function prepare(string $query, mixed ...$args): string
            {
                return $query;
            }

            public function get_results(string $query, string $output = 'ARRAY_A'): array
            {
                return [];
            }

            public function get_col(string $query = '', int $column = 0): array
            {
                return [];
            }

            public function get_var(?string $query = null, int $column = 0, int $row = 0): mixed
            {
                return null;
            }

            public function esc_like(string $text): string
            {
                return addcslashes($text, '_%\\');
            }

            public function like_escape(string $text): string
            {
                return $this->esc_like($text);
            }

            public function query(string $query): int
            {
                $this->queries[] = $query;

                return 1;
            }
        }
    }

    if (! function_exists('dbDelta')) {
        function dbDelta(string $sql): void
        {
            global $wpdb;
            $wpdb->queries[] = $sql;
        }
    }

    if (! function_exists('wp_installing')) {
        function wp_installing(): bool
        {
            return false;
        }
    }

    if (! class_exists('WP_REST_Controller')) {
        abstract class WP_REST_Controller
        {
        }
    }

    if (! class_exists('WP_REST_Request')) {
        final class WP_REST_Request
        {
            /** @var array<string, mixed> */
            private array $params = [];

            private string $body = '';

            /** @var array<string, string> */
            private array $headers = [];

            /** @var array<string, mixed> */
            private array $attributes = [];

            public function __construct(
                private string $method = 'GET',
                private string $route = '/'
            ) {
            }

            public function get_method(): string
            {
                return strtoupper($this->method);
            }

            public function get_route(): string
            {
                return $this->route;
            }

            /**
             * @param array<string, mixed> $params
             */
            public function set_params(array $params): void
            {
                $this->params = $params;
            }

            public function get_params(): array
            {
                return $this->params;
            }

            public function get_param(string $key): mixed
            {
                return $this->params[$key] ?? null;
            }

            public function set_body(string $body): void
            {
                $this->body = $body;
            }

            public function get_body(): string
            {
                return $this->body;
            }

            public function get_json_params(): array
            {
                if ($this->body === '') {
                    return [];
                }

                $decoded = json_decode($this->body, true);

                return is_array($decoded) ? $decoded : [];
            }

            public function set_header(string $key, string $value): void
            {
                $this->headers[strtolower($key)] = $value;
            }

            public function get_header(string $key): string
            {
                return $this->headers[strtolower($key)] ?? '';
            }

            // NOTE: real WP_REST_Request has NO set_attribute()/get_attribute()
            // (singular) — only the plural attributes array below. The stub must
            // mirror reality so tests can't pass against a nonexistent API.

            /**
             * @return array<string, mixed>
             */
            public function get_attributes(): array
            {
                return $this->attributes;
            }

            /**
             * @param array<string, mixed> $attributes
             */
            public function set_attributes(array $attributes): void
            {
                $this->attributes = $attributes;
            }
        }
    }

    if (! class_exists('WP_REST_Response')) {
        final class WP_REST_Response
        {
            /** @var array<string, string> */
            private array $headers = [];

            public function __construct(
                private mixed $data = null,
                private int $status = 200,
                array $headers = []
            ) {
                foreach ($headers as $name => $value) {
                    $this->header((string) $name, (string) $value);
                }
            }

            public function get_data(): mixed
            {
                return $this->data;
            }

            public function set_data(mixed $data): void
            {
                $this->data = $data;
            }

            public function get_status(): int
            {
                return $this->status;
            }

            public function set_status(int $status): void
            {
                $this->status = $status;
            }

            public function header(string $key, string $value, bool $replace = true): void
            {
                if (! $replace && isset($this->headers[$key])) {
                    $this->headers[$key] .= ', ' . $value;

                    return;
                }

                $this->headers[$key] = $value;
            }

            /**
             * @param array<string, string> $headers
             */
            public function set_headers(array $headers): void
            {
                foreach ($headers as $key => $value) {
                    $this->headers[$key] = $value;
                }
            }

            /**
             * @return array<string, string>
             */
            public function get_headers(): array
            {
                return $this->headers;
            }
        }
    }

    if (! class_exists('WP_Post')) {
        final class WP_Post
        {
            public int $ID;

            public string $post_type;

            public string $post_name;

            public string $post_title;

            public string $post_content;

            public string $post_excerpt;

            public string $post_status;

            public string $post_date_gmt;

            public string $post_modified_gmt;

            public int $post_author;

            public int $post_parent;

            /**
             * @param array<string, mixed>|object $data
             */
            public function __construct(array|object $data)
            {
                $data = (array) $data;
                $this->ID = (int) ($data['ID'] ?? 0);
                $this->post_type = (string) ($data['post_type'] ?? 'post');
                $this->post_name = (string) ($data['post_name'] ?? '');
                $this->post_title = (string) ($data['post_title'] ?? '');
                $this->post_content = (string) ($data['post_content'] ?? '');
                $this->post_excerpt = (string) ($data['post_excerpt'] ?? '');
                $this->post_status = (string) ($data['post_status'] ?? 'publish');
                $this->post_date_gmt = (string) ($data['post_date_gmt'] ?? '2026-01-01 00:00:00');
                $this->post_modified_gmt = (string) ($data['post_modified_gmt'] ?? '2026-01-01 00:00:00');
                $this->post_author = (int) ($data['post_author'] ?? 0);
                $this->post_parent = (int) ($data['post_parent'] ?? 0);
            }
        }
    }

    if (! function_exists('get_option')) {
        function get_option(string $name, mixed $default = false): mixed
        {
            return \Veloom\Stubs\WordPressState::$options[$name] ?? $default;
        }
    }

    if (! function_exists('update_option')) {
        function update_option(string $name, mixed $value, bool $autoload = true): bool
        {
            \Veloom\Stubs\WordPressState::$options[$name] = $value;

            return true;
        }
    }

    if (! function_exists('delete_option')) {
        function delete_option(string $name): bool
        {
            unset(\Veloom\Stubs\WordPressState::$options[$name]);

            return true;
        }
    }

    if (! function_exists('add_action')) {
        function add_action(string $hook, callable $callback, int $priority = 10, int $acceptedArgs = 1): void
        {
            \Veloom\Stubs\WordPressState::$actions[] = $hook;
            \Veloom\Stubs\WordPressState::$actionCallbacks[$hook][] = [
                'callback'     => $callback,
                'priority'     => $priority,
                'acceptedArgs' => $acceptedArgs,
            ];
        }
    }

    if (! function_exists('do_action')) {
        function do_action(string $hook, mixed ...$args): void
        {
            \Veloom\Stubs\WordPressState::$actions[] = $hook;
            foreach (\Veloom\Stubs\WordPressState::$actionCallbacks[$hook] ?? [] as $entry) {
                $sliced = array_slice($args, 0, max(1, (int) $entry['acceptedArgs']));
                ($entry['callback'])(...$sliced);
            }
        }
    }

    if (! function_exists('apply_filters')) {
        function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
        {
            $callbacks = \Veloom\Stubs\WordPressState::$filters[$hook] ?? [];

            foreach ($callbacks as $callback) {
                $value = $callback($value, ...$args);
            }

            return $value;
        }
    }

    if (! function_exists('add_filter')) {
        function add_filter(string $hook, callable $callback, int $priority = 10, int $acceptedArgs = 1): bool
        {
            \Veloom\Stubs\WordPressState::$filters[$hook][] = $callback;

            return true;
        }
    }

    if (! function_exists('remove_all_filters')) {
        function remove_all_filters(string $hook, bool $alsoRemovePriorities = true): bool
        {
            unset(\Veloom\Stubs\WordPressState::$filters[$hook]);

            return true;
        }
    }

    if (! function_exists('remove_all_actions')) {
        function remove_all_actions(string $hook, bool $alsoRemovePriorities = true): bool
        {
            unset(\Veloom\Stubs\WordPressState::$actionCallbacks[$hook]);

            return true;
        }
    }

    if (! function_exists('wp_is_post_revision')) {
        function wp_is_post_revision(mixed $post): int|false
        {
            // Test stub: fixtures registered as normal posts are never revisions.
            return false;
        }
    }

    if (! function_exists('wp_is_post_autosave')) {
        function wp_is_post_autosave(mixed $post): int|false
        {
            return false;
        }
    }

    if (! function_exists('wp_schedule_single_event')) {
        function wp_schedule_single_event(int $timestamp, string $hook, array $args = []): bool
        {
            \Veloom\Stubs\WordPressState::$cron[] = $hook;
            \Veloom\Stubs\WordPressState::$cronArgs[] = [$hook, $args];

            return true;
        }
    }

    if (! function_exists('wp_next_scheduled')) {
        function wp_next_scheduled(string $hook, array $args = []): int|false
        {
            foreach (\Veloom\Stubs\WordPressState::$cronArgs as $entry) {
                if ($entry[0] === $hook && $entry[1] === $args) {
                    return time() + 1;
                }
            }

            return false;
        }
    }

    if (! function_exists('wp_remote_post')) {
        function wp_remote_post(string $url, array $args = [])
        {
            \Veloom\Stubs\WordPressState::$remotePosts[] = [$url, $args];

            $payload = \Veloom\Stubs\WordPressState::$remotePosts[$url] ?? [
                'code' => 200,
                'error' => null,
            ];

            if (isset($payload['error']) && $payload['error'] !== null) {
                return new \Veloom\Stubs\WP_Error('http_error', (string) $payload['error']);
            }

            return [
                'response' => ['code' => (int) $payload['code']],
                'body' => (string) ($payload['body'] ?? ''),
                'headers' => new \ArrayObject(),
            ];
        }
    }

    if (! function_exists('wp_remote_get')) {
        /**
         * Stub for wp_remote_get().
         *
         * Returns the response configured in WordPressState::$remoteGetResponses[$url].
         * Falls back to HTTP 200 with an empty body when no response is configured.
         * Returns a WP_Error when $remoteGetResponses[$url]['error'] is set.
         */
        function wp_remote_get(string $url, array $args = []): mixed
        {
            \Veloom\Stubs\WordPressState::$remoteGetLog[] = [$url, $args];

            $payload = \Veloom\Stubs\WordPressState::$remoteGetResponses[$url] ?? [
                'code'  => 200,
                'body'  => '',
                'error' => null,
            ];

            if (isset($payload['error']) && $payload['error'] !== null) {
                return new \Veloom\Stubs\WP_Error('http_request_failed', (string) $payload['error']);
            }

            return [
                'response' => ['code' => (int) ($payload['code'] ?? 200)],
                'body'     => (string) ($payload['body'] ?? ''),
                'headers'  => new \ArrayObject(),
            ];
        }
    }

    if (! function_exists('wp_remote_retrieve_response_code')) {
        function wp_remote_retrieve_response_code(mixed $response): int
        {
            if (is_wp_error($response)) {
                return 0;
            }

            if (is_array($response) && isset($response['response']['code'])) {
                return (int) $response['response']['code'];
            }

            return 0;
        }
    }

    if (! function_exists('wp_remote_retrieve_body')) {
        function wp_remote_retrieve_body(mixed $response): string
        {
            if (is_wp_error($response)) {
                return '';
            }

            if (is_array($response) && isset($response['body'])) {
                return (string) $response['body'];
            }

            return '';
        }
    }

    if (! function_exists('wp_salt')) {
        function wp_salt(string $scheme = 'auth'): string
        {
            return 'veloom-test-salt-' . $scheme;
        }
    }

    if (! function_exists('wp_schedule_event')) {
        function wp_schedule_event(int $timestamp, string $recurrence, string $hook, array $args = []): bool
        {
            \Veloom\Stubs\WordPressState::$cron[] = $hook;
            \Veloom\Stubs\WordPressState::$cronArgs[] = [$hook, $args];

            return true;
        }
    }

    if (! function_exists('wp_clear_scheduled_hook')) {
        function wp_clear_scheduled_hook(string $hook, array $args = []): int
        {
            $cleared = 0;

            foreach (\Veloom\Stubs\WordPressState::$cronArgs as $index => $entry) {
                if ($entry[0] === $hook && $entry[1] === $args) {
                    unset(\Veloom\Stubs\WordPressState::$cronArgs[$index]);
                    $cleared++;
                }
            }
            \Veloom\Stubs\WordPressState::$cronArgs = array_values(\Veloom\Stubs\WordPressState::$cronArgs);

            \Veloom\Stubs\WordPressState::$cron = array_values(array_filter(
                \Veloom\Stubs\WordPressState::$cron,
                static fn (string $h): bool => $h !== $hook
            ));

            return $cleared;
        }
    }

    if (! function_exists('is_wp_error')) {
        function is_wp_error(mixed $thing): bool
        {
            return $thing instanceof \Veloom\Stubs\WP_Error;
        }
    }

    if (! function_exists('wp_json_encode')) {
        function wp_json_encode(mixed $data, int $options = 0, int $depth = 512): string|false
        {
            return (string) json_encode($data, $options, $depth);
        }
    }

    if (! function_exists('get_post_meta')) {
        function get_post_meta(int $postId, string $key = '', bool $single = false): mixed
        {
            $meta = \Veloom\Stubs\WordPressState::$postMeta[$postId] ?? [];

            if ($key === '') {
                return $meta;
            }

            if (! array_key_exists($key, $meta)) {
                return $single ? '' : [];
            }

            $value = $meta[$key];

            if ($single) {
                // Return the value directly (matching real WP behaviour).
                // The value is already the stored meta value, not a wrapper array.
                return $value;
            }

            return is_array($value) ? $value : [$value];
        }
    }

    if (! function_exists('esc_url_raw')) {
        function esc_url_raw(string $url): string
        {
            return filter_var($url, FILTER_SANITIZE_URL) ?: '';
        }
    }

    if (! function_exists('esc_url')) {
        function esc_url(string $url): string
        {
            return filter_var($url, FILTER_SANITIZE_URL) ?: '';
        }
    }

    if (! function_exists('add_query_arg')) {
        /**
         * Minimal stub: supports add_query_arg(array $args, string $url).
         *
         * @param array<string, scalar> $args
         */
        function add_query_arg(array $args, string $url = ''): string
        {
            $sep = str_contains($url, '?') ? '&' : '?';
            return $url . $sep . http_build_query($args);
        }
    }

    if (! function_exists('get_site_icon_url')) {
        function get_site_icon_url(int $size = 512): string
        {
            return '';
        }
    }

    if (! function_exists('sanitize_text_field')) {
        function sanitize_text_field(string $value): string
        {
            return trim(strip_tags($value));
        }
    }

    if (! function_exists('sanitize_key')) {
        function sanitize_key(string $key): string
        {
            return preg_replace('/[^a-z0-9_\-]/', '', strtolower($key)) ?? '';
        }
    }

    if (! function_exists('sanitize_title')) {
        function sanitize_title(string $title): string
        {
            $title = strtolower(trim($title));
            $title = preg_replace('/[^a-z0-9]+/', '-', $title) ?? '';

            return trim($title, '-');
        }
    }

    if (! function_exists('wp_unslash')) {
        function wp_unslash(string|array $value): string|array
        {
            if (is_array($value)) {
                return array_map('wp_unslash', $value);
            }

            return stripslashes($value);
        }
    }

    if (! function_exists('esc_html')) {
        function esc_html(string $text): string
        {
            return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        }
    }

    if (! function_exists('esc_attr')) {
        function esc_attr(string $text): string
        {
            return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        }
    }

    if (! function_exists('esc_textarea')) {
        function esc_textarea(string $text): string
        {
            return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        }
    }

    if (! function_exists('esc_html__')) {
        function esc_html__(string $text, string $domain = 'default'): string
        {
            return esc_html(__($text, $domain));
        }
    }

    if (! function_exists('esc_attr__')) {
        function esc_attr__(string $text, string $domain = 'default'): string
        {
            return esc_attr(__($text, $domain));
        }
    }

    if (! function_exists('home_url')) {
        function home_url(string $path = '/'): string
        {
            return 'https://example.com' . $path;
        }
    }

    if (! function_exists('get_home_url')) {
        function get_home_url(?int $blogId = null, string $path = '/'): string
        {
            return 'https://example.com' . $path;
        }
    }

    if (! function_exists('get_bloginfo')) {
        function get_bloginfo(string $key = ''): string
        {
            return $key === 'name' ? 'veloom Demo' : '';
        }
    }

    if (! function_exists('current_user_can')) {
        function current_user_can(string $capability, mixed $args = null): bool
        {
            return true;
        }
    }

    if (! function_exists('get_current_user_id')) {
        function get_current_user_id(): int
        {
            return 1;
        }
    }

    if (! function_exists('admin_url')) {
        function admin_url(string $path = ''): string
        {
            return 'https://example.com/wp-admin/' . ltrim($path, '/');
        }
    }

    if (! function_exists('rest_url')) {
        function rest_url(string $path = ''): string
        {
            return 'https://example.com/wp-json/' . ltrim($path, '/');
        }
    }

    if (! function_exists('get_permalink')) {
        function get_permalink(mixed $post = 0): string
        {
            return 'https://example.com/?p=' . (is_object($post) ? (int) $post->ID : (int) $post);
        }
    }

    if (! function_exists('get_the_title')) {
        function get_the_title(mixed $post = 0): string
        {
            return is_object($post) ? (string) ($post->post_title ?? '') : '';
        }
    }

    if (! function_exists('wp_strip_all_tags')) {
        function wp_strip_all_tags(string $html): string
        {
            return trim(strip_tags($html));
        }
    }

    if (! function_exists('wp_trim_words')) {
        function wp_trim_words(string $text, int $numWords = 55, string $more = '&hellip;'): string
        {
            $words = preg_split('/\s+/', trim($text));
            $words = is_array($words) ? $words : [];

            if (count($words) <= $numWords) {
                return implode(' ', $words);
            }

            return implode(' ', array_slice($words, 0, $numWords)) . $more;
        }
    }

    if (! function_exists('get_post_thumbnail_id')) {
        function get_post_thumbnail_id(int $postId): int
        {
            return 0;
        }
    }

    if (! function_exists('wp_get_attachment_image_url')) {
        function wp_get_attachment_image_url(int $attachmentId, string $size = 'thumbnail'): string|false
        {
            return '';
        }
    }

    if (! function_exists('wp_parse_args')) {
        function wp_parse_args(array $args, array $defaults): array
        {
            return array_merge($defaults, $args);
        }
    }

    if (! function_exists('checked')) {
        function checked(mixed $checked, mixed $current = true, bool $display = true): string
        {
            $result = (string) $checked === (string) $current ? ' checked="checked"' : '';
            if (! $display) {
                return $result;
            }
            echo $result;

            return '';
        }
    }

    if (! function_exists('selected')) {
        function selected(mixed $selected, mixed $current = true, bool $display = true): string
        {
            $result = (string) $selected === (string) $current ? ' selected="selected"' : '';
            if (! $display) {
                return $result;
            }
            echo $result;

            return '';
        }
    }

    if (! function_exists('submit_button')) {
        function submit_button(string $text = 'Save Changes', string $type = 'primary', string $name = 'submit', bool $wrap = true): void
        {
        }
    }

    if (! function_exists('wp_nonce_field')) {
        function wp_nonce_field(string $action): void
        {
        }
    }

    if (! function_exists('check_admin_referer')) {
        function check_admin_referer(string $action): void
        {
        }
    }

    if (! function_exists('wp_safe_redirect')) {
        function wp_safe_redirect(string $location): void
        {
        }
    }

    if (! function_exists('wp_die')) {
        function wp_die(string $message = ''): void
        {
        }
    }

    if (! function_exists('set_transient')) {
        function set_transient(string $transient, mixed $value, int $expiration = 0): bool
        {
            \Veloom\Stubs\WordPressState::$transients[$transient] = $value;

            return true;
        }
    }

    if (! function_exists('get_transient')) {
        function get_transient(string $transient): mixed
        {
            return \Veloom\Stubs\WordPressState::$transients[$transient] ?? false;
        }
    }

    if (! function_exists('delete_transient')) {
        function delete_transient(string $transient): bool
        {
            unset(\Veloom\Stubs\WordPressState::$transients[$transient]);

            return true;
        }
    }

    if (! function_exists('plugin_basename')) {
        function plugin_basename(string $file): string
        {
            return basename($file);
        }
    }

    if (! function_exists('plugin_dir_path')) {
        function plugin_dir_path(string $file): string
        {
            return rtrim(dirname($file), '/\\') . '/';
        }
    }

    if (! function_exists('plugin_dir_url')) {
        function plugin_dir_url(string $file): string
        {
            return 'http://example.test/wp-content/plugins/' . basename(dirname($file)) . '/';
        }
    }

    if (! function_exists('register_activation_hook')) {
        function register_activation_hook(string $file, callable $callback): void
        {
            // No-op in the test/smoke environment.
        }
    }

    if (! function_exists('register_deactivation_hook')) {
        function register_deactivation_hook(string $file, callable $callback): void
        {
            // No-op in the test/smoke environment.
        }
    }

    if (! function_exists('get_theme_root')) {
        function get_theme_root(string $stylesheetOrTemplate = ''): string
        {
            return sys_get_temp_dir() . '/themes';
        }
    }

    if (! function_exists('get_stylesheet')) {
        function get_stylesheet(): string
        {
            return 'veloom-test-theme';
        }
    }

    if (! function_exists('load_plugin_textdomain')) {
        // Real WP signature allows `false` for the deprecated arg.
        function load_plugin_textdomain(string $domain, string|false $deprecated = false, string|false $pluginRelPath = false): bool
        {
            return true;
        }
    }

    if (! function_exists('__')) {
        function __(string $text, string $domain = 'default'): string
        {
            return $text;
        }
    }

    if (! function_exists('_e')) {
        function _e(string $text, string $domain = 'default'): void
        {
            echo $text;
        }
    }

    if (! function_exists('register_setting')) {
        function register_setting(string $optionGroup, string $optionName, array $args = []): void
        {
        }
    }

    if (! function_exists('register_rest_route')) {
        function register_rest_route(string $namespace, string $route, array $args = [], bool $override = false): bool
        {
            return true;
        }
    }

    if (! function_exists('rest_get_server')) {
        function rest_get_server(): object
        {
            return new class {
                /** @return array<string, mixed> */
                public function get_routes(): array
                {
                    return [];
                }
            };
        }
    }

    if (! function_exists('wp_hash_password')) {
        function wp_hash_password(string $password): string
        {
            return password_hash($password, PASSWORD_DEFAULT);
        }
    }

    if (! function_exists('wp_check_password')) {
        function wp_check_password(string $password, string $hash): bool
        {
            return password_verify($password, $hash);
        }
    }

    if (! function_exists('wp_generate_uuid4')) {
        function wp_generate_uuid4(): string
        {
            return '00000000-0000-4000-8000-000000000000';
        }
    }

    if (! function_exists('wp_generate_password')) {
        function wp_generate_password(int $length = 12, bool $specialChars = true, bool $extraSpecialChars = false): string
        {
            return bin2hex(random_bytes(max(1, (int) ceil($length / 2))));
        }
    }

    if (! function_exists('current_time')) {
        function current_time(string $type, bool $gmt = false): string|int
        {
            if ($type === 'mysql') {
                return gmdate('Y-m-d H:i:s');
            }

            return time();
        }
    }

    if (! function_exists('add_settings_section')) {
        function add_settings_section(string $id, string $title, callable $callback, string $page): void
        {
        }
    }

    if (! function_exists('add_settings_field')) {
        function add_settings_field(string $id, string $title, callable $callback, string $page, string $section, array $args = []): void
        {
        }
    }

    if (! function_exists('settings_fields')) {
        function settings_fields(string $optionGroup): void
        {
        }
    }

    if (! function_exists('do_settings_sections')) {
        function do_settings_sections(string $page): void
        {
        }
    }

    if (! function_exists('add_options_page')) {
        function add_options_page(string $pageTitle, string $menuTitle, string $capability, string $menuSlug, callable $callback): void
        {
        }
    }

    if (! function_exists('add_menu_page')) {
        function add_menu_page(string $pageTitle, string $menuTitle, string $capability, string $menuSlug, $callback = '', string $icon = '', $position = null): string
        {
            return 'toplevel_page_' . $menuSlug;
        }
    }

    if (! function_exists('add_submenu_page')) {
        function add_submenu_page(string $parentSlug, string $pageTitle, string $menuTitle, string $capability, string $menuSlug, $callback = '', $position = null): string
        {
            return $parentSlug . '_page_' . $menuSlug;
        }
    }

    if (! function_exists('get_registered_nav_menus')) {
        function get_registered_nav_menus(): array
        {
            return [];
        }
    }

    if (! function_exists('get_post_types')) {
        function get_post_types(array $args = [], string $output = 'names'): array
        {
            return [];
        }
    }

    if (! function_exists('get_post_type_object')) {
        function get_post_type_object(string $postType): ?object
        {
            return (object) [
                'label'        => ucfirst($postType),
                'hierarchical' => false,
                'public'       => true,
                'labels'       => (object) ['singular_name' => ucfirst($postType)],
            ];
        }
    }

    if (! function_exists('get_all_post_type_supports')) {
        function get_all_post_type_supports(string $postType): array
        {
            return ['title' => true, 'editor' => true, 'thumbnail' => true];
        }
    }

    if (! function_exists('get_rest_url')) {
        function get_rest_url(?int $blogId = null, string $path = '/'): string
        {
            return 'https://example.com/wp-json/' . ltrim($path, '/');
        }
    }

    if (! function_exists('get_taxonomies')) {
        function get_taxonomies(array $args = [], string $output = 'names'): array
        {
            return [];
        }
    }

    if (! function_exists('get_post')) {
        function get_post(mixed $post = null): ?\WP_Post
        {
            if ($post instanceof \WP_Post) {
                return $post;
            }

            $id = (int) $post;

            // Check the object cache first (matches wp_cache_set($id, $post, 'posts') pattern)
            $cached = wp_cache_get($id, 'posts');
            if ($cached instanceof \WP_Post) {
                return $cached;
            }

            return \Veloom\Stubs\WordPressState::$posts[$id] ?? null;
        }
    }

    if (! function_exists('wp_get_post_revisions')) {
        function wp_get_post_revisions(int $postId): array
        {
            return \Veloom\Stubs\WordPressState::$revisions[$postId] ?? [];
        }
    }

    if (! function_exists('wp_get_post_revision')) {
        function wp_get_post_revision(int $revisionId): ?\WP_Post
        {
            foreach (\Veloom\Stubs\WordPressState::$revisions as $list) {
                foreach ($list as $rev) {
                    if ($rev instanceof \WP_Post && (int) $rev->ID === $revisionId) {
                        return $rev;
                    }
                }
            }

            return \Veloom\Stubs\WordPressState::$posts[$revisionId] ?? null;
        }
    }

    if (! function_exists('get_post_datetime')) {
        function get_post_datetime(mixed $post = null, string $field = 'date'): ?\DateTimeImmutable
        {
            return new \DateTimeImmutable('2026-01-01T00:00:00+00:00');
        }
    }

    if (! function_exists('get_post_modified_time')) {
        function get_post_modified_time(string $format = 'U', bool $gmt = false, mixed $post = null, bool $translate = false): string
        {
            return '2026-01-01T00:00:00+00:00';
        }
    }

    if (! function_exists('get_user_by')) {
        function get_user_by(string $field, mixed $value): ?object
        {
            return (object) [
                'ID' => (int) $value,
                'user_login' => 'testuser',
                'display_name' => 'Test User',
                'user_email' => 'test@example.com',
                'user_nicename' => 'testuser',
                'user_url' => '',
                'description' => '',
            ];
        }
    }

    if (! function_exists('wp_cache_get')) {
        function wp_cache_get(string|int $key, string $group = '', bool $force = false, ?bool &$found = null): mixed
        {
            $compositeKey = $group !== '' ? $group . ':' . $key : (string) $key;

            if (array_key_exists($compositeKey, \Veloom\Stubs\WordPressState::$objectCache)) {
                $found = true;

                return \Veloom\Stubs\WordPressState::$objectCache[$compositeKey];
            }

            $found = false;

            return false;
        }
    }

    if (! function_exists('wp_cache_set')) {
        function wp_cache_set(string|int $key, mixed $data, string $group = '', int $expire = 0): bool
        {
            $compositeKey = $group !== '' ? $group . ':' . $key : (string) $key;
            \Veloom\Stubs\WordPressState::$objectCache[$compositeKey] = $data;

            return true;
        }
    }

    if (! function_exists('wp_cache_delete')) {
        function wp_cache_delete(string|int $key, string $group = ''): bool
        {
            $compositeKey = $group !== '' ? $group . ':' . $key : (string) $key;
            unset(\Veloom\Stubs\WordPressState::$objectCache[$compositeKey]);

            return true;
        }
    }

    if (! function_exists('wp_cache_add')) {
        function wp_cache_add(string|int $key, mixed $data, string $group = '', int $expire = 0): bool
        {
            $compositeKey = $group !== '' ? $group . ':' . $key : (string) $key;

            if (array_key_exists($compositeKey, \Veloom\Stubs\WordPressState::$objectCache)) {
                return false;
            }

            \Veloom\Stubs\WordPressState::$objectCache[$compositeKey] = $data;

            return true;
        }
    }

    if (! function_exists('wp_cache_incr')) {
        function wp_cache_incr(string|int $key, int $offset = 1, string $group = ''): int|false
        {
            $compositeKey = $group !== '' ? $group . ':' . $key : (string) $key;

            if (! array_key_exists($compositeKey, \Veloom\Stubs\WordPressState::$objectCache)) {
                \Veloom\Stubs\WordPressState::$objectCache[$compositeKey] = $offset;

                return $offset;
            }

            $current = (int) \Veloom\Stubs\WordPressState::$objectCache[$compositeKey];
            \Veloom\Stubs\WordPressState::$objectCache[$compositeKey] = $current + $offset;

            return $current + $offset;
        }
    }

    if (! function_exists('wp_cache_flush')) {
        function wp_cache_flush(): bool
        {
            \Veloom\Stubs\WordPressState::$objectCache = [];

            return true;
        }
    }

    if (! function_exists('get_post_type')) {
        function get_post_type(mixed $post = null): string|false
        {
            if ($post instanceof \WP_Post) {
                return $post->post_type;
            }
            $id = (int) $post;
            $stored = \Veloom\Stubs\WordPressState::$posts[$id] ?? null;

            return $stored instanceof \WP_Post ? $stored->post_type : 'post';
        }
    }

    if (! function_exists('get_object_taxonomies')) {
        function get_object_taxonomies(string|array $object, string $output = 'names'): array
        {
            return [];
        }
    }

    if (! function_exists('get_the_terms')) {
        function get_the_terms(int $postId, string $taxonomy): array|false
        {
            return false;
        }
    }

    if (! function_exists('get_term')) {
        function get_term(int $termId, string $taxonomy = ''): mixed
        {
            return null;
        }
    }

    if (! function_exists('trailingslashit')) {
        function trailingslashit(string $value): string
        {
            return rtrim($value, '/\\') . '/';
        }
    }

    if (! function_exists('wp_get_attachment_metadata')) {
        function wp_get_attachment_metadata(int $attachmentId, bool $unfiltered = false): mixed
        {
            return \Veloom\Stubs\WordPressState::$options['__attachment_meta'][$attachmentId] ?? false;
        }
    }

    if (! function_exists('wp_get_attachment_url')) {
        function wp_get_attachment_url(int $attachmentId): string|false
        {
            return \Veloom\Stubs\WordPressState::$options['__attachment_url'][$attachmentId] ?? false;
        }
    }

    if (! function_exists('wp_upload_dir')) {
        function wp_upload_dir(): array
        {
            return ['baseurl' => 'https://example.com/wp-content/uploads'];
        }
    }

    if (! function_exists('wp_calculate_image_sizes')) {
        function wp_calculate_image_sizes(array $size, ?string $imageSrc = null, ?array $imageMeta = null, int $attachmentId = 0): string|false
        {
            return '(max-width: ' . ((int) ($size[0] ?? 0)) . 'px) 100vw, ' . ((int) ($size[0] ?? 0)) . 'px';
        }
    }

    if (! function_exists('is_multisite')) {
        function is_multisite(): bool
        {
            return ! empty($GLOBALS['__veloom_is_multisite']);
        }
    }

    if (! function_exists('get_current_blog_id')) {
        function get_current_blog_id(): int
        {
            return (int) ($GLOBALS['__veloom_current_blog_id'] ?? 1);
        }
    }

    if (! function_exists('wp_using_ext_object_cache')) {
        function wp_using_ext_object_cache(?bool $using = null): bool
        {
            if ($using !== null) {
                \Veloom\Stubs\WordPressState::$usingExtObjectCache = $using;
            }

            return \Veloom\Stubs\WordPressState::$usingExtObjectCache;
        }
    }

    if (! class_exists('WP_Query')) {
        class WP_Query
        {
            /** @var array<int, \WP_Post> */
            public array $posts = [];

            public int $found_posts = 0;

            public int $max_num_pages = 0;

            public int $post_count = 0;

            /** @var array<string, mixed> */
            private array $queryVars = [];

            /**
             * @param array<string, mixed> $args
             */
            public function __construct(array $args = [])
            {
                $this->queryVars = $args;
            }

            public function have_posts(): bool
            {
                return false;
            }

            /**
             * @return array<int, \WP_Post>
             */
            public function get_posts(): array
            {
                return [];
            }
        }
    }

    if (! function_exists('is_email')) {
        function is_email(string $email): string|false
        {
            return filter_var($email, FILTER_VALIDATE_EMAIL) ?: false;
        }
    }

    if (! function_exists('user_can')) {
        function user_can(int $userId, string $capability): bool
        {
            // approverId > 0 triggers role check; return false to simulate insufficient permissions
            // unless the capability is explicitly granted (tests use approverId=0 to bypass).
            return $userId === 0;
        }
    }

    if (! function_exists('get_userdata')) {
        function get_userdata(int $userId): object|false
        {
            if ($userId <= 0) {
                return false;
            }

            return (object) [
                'ID'           => $userId,
                'user_login'   => 'user' . $userId,
                'display_name' => 'User ' . $userId,
                'user_email'   => 'user' . $userId . '@example.com',
                'roles'        => [],
                'caps'         => [],
                'allcaps'      => [],
            ];
        }
    }

    if (! function_exists('update_post_meta')) {
        function update_post_meta(int $postId, string $metaKey, mixed $metaValue, mixed $prevValue = ''): int|bool
        {
            \Veloom\Stubs\WordPressState::$postMeta[$postId][$metaKey] = $metaValue;
            return true;
        }
    }

    if (! function_exists('delete_post_meta')) {
        function delete_post_meta(int $postId, string $metaKey, mixed $metaValue = ''): bool
        {
            unset(\Veloom\Stubs\WordPressState::$postMeta[$postId][$metaKey]);
            return true;
        }
    }

    if (! function_exists('wp_update_post')) {
        function wp_update_post(array|object $postarr = [], bool $returnWpError = false): int|\WP_Error
        {
            $id = (int) (is_array($postarr) ? ($postarr['ID'] ?? 0) : ($postarr->ID ?? 0));
            if ($id > 0 && isset(\Veloom\Stubs\WordPressState::$posts[$id])) {
                // Update status if provided
                if (is_array($postarr) && isset($postarr['post_status'])) {
                    \Veloom\Stubs\WordPressState::$posts[$id]->post_status = $postarr['post_status'];
                }
            }
            return $id;
        }
    }    if (! function_exists('wp_mail')) {
        function wp_mail(string|array $to, string $subject, string $message, string|array $headers = '', string|array $attachments = ''): bool
        {
            return true;
        }
    }
    if (! function_exists('get_posts')) {
        function get_posts(array $args = []): array
        {
            // Real WP get_posts() accepts a string OR an array of post types.
            $postTypes = (array) ($args['post_type'] ?? 'post');
            $fields   = (string) ($args['fields'] ?? '');
            $number   = (int) ($args['numberposts'] ?? ($args['posts_per_page'] ?? -1));
            $exclude  = array_map('intval', (array) ($args['post__not_in'] ?? []));

            $matching = array_values(array_filter(
                \Veloom\Stubs\WordPressState::$posts,
                fn ($p) => $p instanceof \WP_Post
                    && in_array($p->post_type, $postTypes, true)
                    && ! in_array((int) $p->ID, $exclude, true)
            ));

            if ($number > 0) {
                $matching = array_slice($matching, 0, $number);
            }

            if ($fields === 'ids') {
                return array_map(fn ($p) => $p->ID, $matching);
            }

            return $matching;
        }
    }


    if (! function_exists('wp_parse_url')) {
        /**
         * Stub for wp_parse_url() — wraps PHP's parse_url() for test environments.
         *
         * @param string $url       The URL to parse.
         * @param int    $component Optional specific component to retrieve.
         * @return mixed
         */
        function wp_parse_url(string $url, int $component = -1): mixed
        {
            return parse_url($url, $component);
        }
    }

    if (! function_exists('wp_strip_all_tags')) {
        /**
         * Stub for wp_strip_all_tags() — wraps strip_tags() for test environments.
         *
         * @param string $text         String to strip tags from.
         * @param bool   $removeBreaks Optional. Whether to remove line breaks.
         * @return string
         */
        function wp_strip_all_tags(string $text, bool $removeBreaks = false): string
        {
            $text = strip_tags($text);
            if ($removeBreaks) {
                $text = (string) preg_replace('/[\r\n\t ]+/', ' ', $text);
            }
            return trim($text);
        }
    }
}
