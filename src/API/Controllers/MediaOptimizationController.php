<?php

declare(strict_types=1);

namespace Blockshift\API\Controllers;

use Blockshift\Cache\CacheManager;
use Blockshift\Media\BlurhashGenerator;
use Blockshift\Media\CdnUrlRewriter;
use Blockshift\Media\ImageTransformer;
use Blockshift\Media\MediaTransformRequest;
use Blockshift\Media\SrcsetGenerator;
use Blockshift\Media\SvgSanitizer;
use Blockshift\Media\VideoMetadataExtractor;
use Blockshift\Settings\SettingsRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for the Native Media Optimization API.
 *
 * Endpoints:
 *   GET  /wp-json/blockshift/v1/media/{id}/transform   — on-demand image transform
 *   GET  /wp-json/blockshift/v1/media/{id}/srcset      — responsive srcset metadata
 *   GET  /wp-json/blockshift/v1/media/{id}/blurhash    — blurhash + LQIP placeholder
 *   GET  /wp-json/blockshift/v1/media/{id}/video       — video metadata
 *   GET  /wp-json/blockshift/v1/media/{id}/svg         — sanitized SVG delivery
 */
final class MediaOptimizationController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly ImageTransformer $imageTransformer,
        private readonly BlurhashGenerator $blurhashGenerator,
        private readonly SrcsetGenerator $srcsetGenerator,
        private readonly VideoMetadataExtractor $videoMetadataExtractor,
        private readonly SvgSanitizer $svgSanitizer,
        private readonly CdnUrlRewriter $cdnUrlRewriter,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        // On-demand image transformation.
        register_rest_route('blockshift/v1', '/media/(?P<id>\d+)/transform', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'transform'],
            'permission_callback' => '__return_true',
            'args'                => $this->transformArgs(),
        ]]);

        // Responsive srcset metadata.
        register_rest_route('blockshift/v1', '/media/(?P<id>\d+)/srcset', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'srcset'],
            'permission_callback' => '__return_true',
            'args'                => ['id' => $this->idArg()],
        ]]);

        // Blurhash + LQIP.
        register_rest_route('blockshift/v1', '/media/(?P<id>\d+)/blurhash', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'blurhash'],
            'permission_callback' => '__return_true',
            'args'                => [
                'id'          => $this->idArg(),
                'component_x' => ['type' => 'integer', 'default' => 4, 'minimum' => 1, 'maximum' => 9],
                'component_y' => ['type' => 'integer', 'default' => 3, 'minimum' => 1, 'maximum' => 9],
            ],
        ]]);

        // Video metadata.
        register_rest_route('blockshift/v1', '/media/(?P<id>\d+)/video', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'video'],
            'permission_callback' => '__return_true',
            'args'                => ['id' => $this->idArg()],
        ]]);

        // Sanitized SVG delivery.
        register_rest_route('blockshift/v1', '/media/(?P<id>\d+)/svg', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'svg'],
            'permission_callback' => '__return_true',
            'args'                => ['id' => $this->idArg()],
        ]]);
    }

    // -------------------------------------------------------------------------
    // Endpoint handlers
    // -------------------------------------------------------------------------

    public function transform(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $attachmentId = (int) $request->get_param('id');
        $attachment   = $this->resolveAttachment($attachmentId);

        if ($attachment instanceof WP_Error) {
            return $attachment;
        }

        $sourcePath     = get_attached_file($attachmentId);
        $transformReq   = MediaTransformRequest::fromParams($attachmentId, $request->get_params());

        if (! is_string($sourcePath) || ! is_readable($sourcePath)) {
            return $this->error('blockshift_media_not_found', 'Attachment file not found on disk.', 404);
        }

        $cacheKey = 'media:transform:' . $attachmentId . ':' . md5(serialize($request->get_params()));
        $cached   = $this->cache->get($cacheKey, 'blockshift_media');

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $result = $this->imageTransformer->transform($transformReq, $sourcePath);

        if ($result['error'] !== null) {
            return $this->error('blockshift_transform_failed', (string) $result['error'], 500);
        }

        // Rewrite URL through CDN if configured.
        if (is_string($result['url'])) {
            $result['url'] = $this->cdnUrlRewriter->rewrite($result['url']);
        }

        // Append srcset if requested.
        if ($transformReq->srcset) {
            $result['srcset'] = $this->srcsetGenerator->generate($attachmentId);
        }

        // Append blurhash if requested.
        if ($transformReq->blurhash) {
            $bhResult        = $this->blurhashGenerator->generate($sourcePath);
            $result['blurhash'] = $bhResult['blurhash'];
            $result['lqip']     = $bhResult['lqip'];
        }

        $this->cache->set($cacheKey, $result, $this->ttl(), 'blockshift_media', ['media:item:' . $attachmentId]);

        return $this->respond($result);
    }

    public function srcset(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $attachmentId = (int) $request->get_param('id');
        $attachment   = $this->resolveAttachment($attachmentId);

        if ($attachment instanceof WP_Error) {
            return $attachment;
        }

        $cacheKey = 'media:srcset:' . $attachmentId;
        $cached   = $this->cache->get($cacheKey, 'blockshift_media');

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $data = [
            'id'     => $attachmentId,
            'srcset' => $this->srcsetGenerator->generate($attachmentId),
            'sizes'  => $this->srcsetGenerator->sizes($attachmentId),
        ];

        // Rewrite CDN URLs.
        $data['srcset'] = array_map(
            fn (array $s): array => array_merge($s, ['url' => $this->cdnUrlRewriter->rewrite((string) $s['url'])]),
            $data['srcset']
        );

        $this->cache->set($cacheKey, $data, $this->ttl(), 'blockshift_media', ['media:item:' . $attachmentId]);

        return $this->respond($data);
    }

    public function blurhash(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $attachmentId = (int) $request->get_param('id');
        $attachment   = $this->resolveAttachment($attachmentId);

        if ($attachment instanceof WP_Error) {
            return $attachment;
        }

        $sourcePath = get_attached_file($attachmentId);

        if (! is_string($sourcePath) || ! is_readable($sourcePath)) {
            return $this->error('blockshift_media_not_found', 'Attachment file not found on disk.', 404);
        }

        $cacheKey = 'media:blurhash:' . $attachmentId;
        $cached   = $this->cache->get($cacheKey, 'blockshift_media');

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $compX  = (int) $request->get_param('component_x');
        $compY  = (int) $request->get_param('component_y');
        $result = $this->blurhashGenerator->generate($sourcePath, $compX, $compY);

        $data = [
            'id'       => $attachmentId,
            'blurhash' => $result['blurhash'],
            'lqip'     => $result['lqip'],
            'error'    => $result['error'],
        ];

        if ($result['error'] === null) {
            $this->cache->set($cacheKey, $data, $this->ttl() * 10, 'blockshift_media', ['media:item:' . $attachmentId]);
        }

        return $this->respond($data);
    }

    public function video(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $attachmentId = (int) $request->get_param('id');
        $attachment   = $this->resolveAttachment($attachmentId);

        if ($attachment instanceof WP_Error) {
            return $attachment;
        }

        $sourcePath = get_attached_file($attachmentId);

        if (! is_string($sourcePath) || ! is_readable($sourcePath)) {
            return $this->error('blockshift_media_not_found', 'Attachment file not found on disk.', 404);
        }

        $cacheKey = 'media:video:' . $attachmentId;
        $cached   = $this->cache->get($cacheKey, 'blockshift_media');

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $meta = $this->videoMetadataExtractor->extract($attachmentId, $sourcePath);

        if ($meta['error'] !== null) {
            return $this->error('blockshift_video_meta_failed', (string) $meta['error'], 422);
        }

        // Rewrite thumbnail URL.
        if (isset($meta['thumbnailUrl']) && is_string($meta['thumbnailUrl'])) {
            $meta['thumbnailUrl'] = $this->cdnUrlRewriter->rewrite($meta['thumbnailUrl']);
        }

        $this->cache->set($cacheKey, $meta, $this->ttl(), 'blockshift_media', ['media:item:' . $attachmentId]);

        return $this->respond($meta);
    }

    public function svg(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $attachmentId = (int) $request->get_param('id');
        $attachment   = $this->resolveAttachment($attachmentId);

        if ($attachment instanceof WP_Error) {
            return $attachment;
        }

        $sourcePath = get_attached_file($attachmentId);

        if (! is_string($sourcePath) || ! is_readable($sourcePath)) {
            return $this->error('blockshift_media_not_found', 'Attachment file not found on disk.', 404);
        }

        $raw = file_get_contents($sourcePath);

        if ($raw === false) {
            return $this->error('blockshift_svg_unreadable', 'Could not read SVG file.', 500);
        }

        $result = $this->svgSanitizer->sanitize($raw);

        if ($result['error'] !== null) {
            return $this->error('blockshift_svg_invalid', (string) $result['error'], 422);
        }

        return $this->respond([
            'id'      => $attachmentId,
            'content' => $result['svg'],
            'url'     => $this->cdnUrlRewriter->rewrite((string) wp_get_attachment_url($attachmentId)),
        ]);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function resolveAttachment(int $id): \WP_Post|WP_Error
    {
        $post = get_post($id);

        if (! $post instanceof \WP_Post || $post->post_type !== 'attachment') {
            return $this->error('blockshift_not_found', 'Attachment not found.', 404);
        }

        return $post;
    }

    /** @return array<string, mixed> */
    private function idArg(): array
    {
        return ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint'];
    }

    /** @return array<string, mixed> */
    private function transformArgs(): array
    {
        return [
            'id'      => $this->idArg(),
            'width'   => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5000],
            'height'  => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5000],
            'format'  => ['type' => 'string', 'enum' => MediaTransformRequest::VALID_FORMATS, 'default' => MediaTransformRequest::FORMAT_ORIG],
            'quality' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 82],
            'crop'    => ['type' => 'string', 'enum' => MediaTransformRequest::VALID_CROPS, 'default' => MediaTransformRequest::CROP_CENTER],
            'blurhash'=> ['type' => 'boolean', 'default' => false],
            'srcset'  => ['type' => 'boolean', 'default' => false],
        ];
    }
}
