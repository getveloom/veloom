<?php

declare(strict_types=1);

/**
 * Lightweight stubs for the WordPress runtime functions used by the
 * TypeBlock unit test suite. The real plugin runs inside WordPress, but
 * the unit tests intentionally avoid booting it. Instead, these helpers
 * provide a tiny in-memory replacement for the subset of the API that
 * the unit tests need to exercise.
 */

namespace TypeBlock\Stubs {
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

        /** @var array<string, array<int, callable>> */
        public static array $filters = [];

        /** @var array<string, array<int, mixed>> */
        public static array $postMeta = [];

        /** @var array<int, array<string, mixed>> */
        public static array $remotePosts = [];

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
            self::$filters = [];
            self::$postMeta = [];
            self::$remotePosts = [];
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

    if (! defined('DATE_ATOM')) {
        define('DATE_ATOM', 'Y-m-d\TH:i:sP');
    }

    if (! class_exists('WP_Error')) {
        class_alias(\TypeBlock\Stubs\WP_Error::class, 'WP_Error');
    }

    if (! class_exists('wpdb')) {
        class wpdb
        {
            public string $prefix = 'wp_';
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

            public function set_attribute(string $key, mixed $value): void
            {
                $this->attributes[$key] = $value;
            }

            public function get_attribute(string $key): mixed
            {
                return $this->attributes[$key] ?? null;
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

            public int $post_author;

            public int $post_parent;

            /**
             * @param array<string, mixed> $data
             */
            public function __construct(array $data)
            {
                $this->ID = (int) ($data['ID'] ?? 0);
                $this->post_type = (string) ($data['post_type'] ?? 'post');
                $this->post_name = (string) ($data['post_name'] ?? '');
                $this->post_title = (string) ($data['post_title'] ?? '');
                $this->post_content = (string) ($data['post_content'] ?? '');
                $this->post_excerpt = (string) ($data['post_excerpt'] ?? '');
                $this->post_status = (string) ($data['post_status'] ?? 'publish');
                $this->post_date_gmt = (string) ($data['post_date_gmt'] ?? '2026-01-01 00:00:00');
                $this->post_author = (int) ($data['post_author'] ?? 0);
                $this->post_parent = (int) ($data['post_parent'] ?? 0);
            }
        }
    }

    if (! function_exists('get_option')) {
        function get_option(string $name, mixed $default = false): mixed
        {
            return \TypeBlock\Stubs\WordPressState::$options[$name] ?? $default;
        }
    }

    if (! function_exists('update_option')) {
        function update_option(string $name, mixed $value, bool $autoload = true): bool
        {
            \TypeBlock\Stubs\WordPressState::$options[$name] = $value;

            return true;
        }
    }

    if (! function_exists('delete_option')) {
        function delete_option(string $name): bool
        {
            unset(\TypeBlock\Stubs\WordPressState::$options[$name]);

            return true;
        }
    }

    if (! function_exists('add_action')) {
        function add_action(string $hook, callable $callback, int $priority = 10, int $acceptedArgs = 1): void
        {
            \TypeBlock\Stubs\WordPressState::$actions[] = $hook;
        }
    }

    if (! function_exists('do_action')) {
        function do_action(string $hook, mixed ...$args): void
        {
            \TypeBlock\Stubs\WordPressState::$actions[] = $hook;
        }
    }

    if (! function_exists('apply_filters')) {
        function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
        {
            $callbacks = \TypeBlock\Stubs\WordPressState::$filters[$hook] ?? [];

            foreach ($callbacks as $callback) {
                $value = $callback($value, ...$args);
            }

            return $value;
        }
    }

    if (! function_exists('add_filter')) {
        function add_filter(string $hook, callable $callback, int $priority = 10, int $acceptedArgs = 1): bool
        {
            \TypeBlock\Stubs\WordPressState::$filters[$hook][] = $callback;

            return true;
        }
    }

    if (! function_exists('remove_all_filters')) {
        function remove_all_filters(string $hook, bool $alsoRemovePriorities = true): bool
        {
            unset(\TypeBlock\Stubs\WordPressState::$filters[$hook]);

            return true;
        }
    }

    if (! function_exists('wp_schedule_single_event')) {
        function wp_schedule_single_event(int $timestamp, string $hook, array $args = []): bool
        {
            \TypeBlock\Stubs\WordPressState::$cron[] = $hook;
            \TypeBlock\Stubs\WordPressState::$cronArgs[] = [$hook, $args];

            return true;
        }
    }

    if (! function_exists('wp_next_scheduled')) {
        function wp_next_scheduled(string $hook, array $args = []): int|false
        {
            foreach (\TypeBlock\Stubs\WordPressState::$cronArgs as $entry) {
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
            \TypeBlock\Stubs\WordPressState::$remotePosts[] = [$url, $args];

            $payload = \TypeBlock\Stubs\WordPressState::$remotePosts[$url] ?? [
                'code' => 200,
                'error' => null,
            ];

            if (isset($payload['error']) && $payload['error'] !== null) {
                return new \TypeBlock\Stubs\WP_Error('http_error', (string) $payload['error']);
            }

            return [
                'response' => ['code' => (int) $payload['code']],
                'body' => (string) ($payload['body'] ?? ''),
                'headers' => new \ArrayObject(),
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

    if (! function_exists('is_wp_error')) {
        function is_wp_error(mixed $thing): bool
        {
            return $thing instanceof \TypeBlock\Stubs\WP_Error;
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
            $meta = \TypeBlock\Stubs\WordPressState::$postMeta[$postId] ?? [];

            if ($key === '') {
                return $meta;
            }

            if (! array_key_exists($key, $meta)) {
                return '';
            }

            $value = $meta[$key];

            if ($single) {
                return is_array($value) ? ($value[0] ?? '') : $value;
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

    if (! function_exists('get_bloginfo')) {
        function get_bloginfo(string $key = ''): string
        {
            return $key === 'name' ? 'TypeBlock Demo' : '';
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
            \TypeBlock\Stubs\WordPressState::$transients[$transient] = $value;

            return true;
        }
    }

    if (! function_exists('get_transient')) {
        function get_transient(string $transient): mixed
        {
            return \TypeBlock\Stubs\WordPressState::$transients[$transient] ?? false;
        }
    }

    if (! function_exists('delete_transient')) {
        function delete_transient(string $transient): bool
        {
            unset(\TypeBlock\Stubs\WordPressState::$transients[$transient]);

            return true;
        }
    }

    if (! function_exists('plugin_basename')) {
        function plugin_basename(string $file): string
        {
            return basename($file);
        }
    }

    if (! function_exists('load_plugin_textdomain')) {
        function load_plugin_textdomain(string $domain, string $deprecated = '', string $pluginRelPath = ''): bool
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
            return str_repeat('a', max(1, $length));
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

            return \TypeBlock\Stubs\WordPressState::$posts[$id] ?? null;
        }
    }

    if (! function_exists('wp_get_post_revisions')) {
        function wp_get_post_revisions(int $postId): array
        {
            return \TypeBlock\Stubs\WordPressState::$revisions[$postId] ?? [];
        }
    }

    if (! function_exists('wp_get_post_revision')) {
        function wp_get_post_revision(int $revisionId): ?\WP_Post
        {
            foreach (\TypeBlock\Stubs\WordPressState::$revisions as $list) {
                foreach ($list as $rev) {
                    if ($rev instanceof \WP_Post && (int) $rev->ID === $revisionId) {
                        return $rev;
                    }
                }
            }

            return \TypeBlock\Stubs\WordPressState::$posts[$revisionId] ?? null;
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

            if (array_key_exists($compositeKey, \TypeBlock\Stubs\WordPressState::$objectCache)) {
                $found = true;

                return \TypeBlock\Stubs\WordPressState::$objectCache[$compositeKey];
            }

            $found = false;

            return false;
        }
    }

    if (! function_exists('wp_cache_set')) {
        function wp_cache_set(string|int $key, mixed $data, string $group = '', int $expire = 0): bool
        {
            $compositeKey = $group !== '' ? $group . ':' . $key : (string) $key;
            \TypeBlock\Stubs\WordPressState::$objectCache[$compositeKey] = $data;

            return true;
        }
    }

    if (! function_exists('wp_cache_delete')) {
        function wp_cache_delete(string|int $key, string $group = ''): bool
        {
            $compositeKey = $group !== '' ? $group . ':' . $key : (string) $key;
            unset(\TypeBlock\Stubs\WordPressState::$objectCache[$compositeKey]);

            return true;
        }
    }

    if (! function_exists('wp_cache_flush')) {
        function wp_cache_flush(): bool
        {
            \TypeBlock\Stubs\WordPressState::$objectCache = [];

            return true;
        }
    }

    if (! function_exists('wp_using_ext_object_cache')) {
        function wp_using_ext_object_cache(?bool $using = null): bool
        {
            if ($using !== null) {
                \TypeBlock\Stubs\WordPressState::$usingExtObjectCache = $using;
            }

            return \TypeBlock\Stubs\WordPressState::$usingExtObjectCache;
        }
    }
}
