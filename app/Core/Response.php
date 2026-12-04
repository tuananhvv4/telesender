<?php

declare(strict_types=1);

namespace App\Core;

class Response
{
    public static function json(array $payload, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function file(string $path, string $contentType, int $maxAge = 604800): never
    {
        if (!is_file($path)) {
            http_response_code(404);
            exit;
        }

        $normalizedMime = strtolower(trim(explode(';', $contentType, 2)[0]));
        if (preg_match('~^[a-z0-9!#$&^_.+-]+/[a-z0-9!#$&^_.+-]+$~', $normalizedMime) !== 1) {
            $normalizedMime = 'application/octet-stream';
        }

        $inlineSafe = preg_match('~^(audio|video)/~', $normalizedMime) === 1
            || in_array($normalizedMime, [
                'image/jpeg',
                'image/png',
                'image/gif',
                'image/webp',
                'image/avif',
                'image/bmp',
                'image/apng',
                'image/x-icon',
                'image/vnd.microsoft.icon',
            ], true);

        header('Content-Type: ' . $normalizedMime);
        header('Content-Length: ' . (string) filesize($path));
        header('Cache-Control: private, max-age=' . max(0, $maxAge) . ', immutable');
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: sandbox');
        if (!$inlineSafe) {
            header('Content-Disposition: attachment');
        }
        readfile($path);
        exit;
    }
}
