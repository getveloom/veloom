<?php

declare(strict_types=1);

namespace Blockshift\Helpers;

use WP_Error;
use WP_REST_Response;

final class ApiResponse
{
    /**
     * @param array<string, mixed> $data
     */
    public static function success(array $data, int $status = 200): WP_REST_Response
    {
        return new WP_REST_Response($data, $status);
    }

    /**
     * @param array<string, mixed> $extra
     */
    public static function error(string $code, string $message, int $status = 400, array $extra = []): WP_Error
    {
        return new WP_Error(
            $code,
            $message,
            array_merge(
                [
                'status' => $status,
                'success' => false,
                'error' => [
                    'code' => $code,
                    'message' => $message,
                ],
                ],
                $extra
            )
        );
    }
}
