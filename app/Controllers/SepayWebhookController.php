<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\SepayWebhookService;
use Throwable;

class SepayWebhookController extends Controller
{
    public function handle(Request $request): void
    {
        $service = new SepayWebhookService(app()->db());

        if (!$service->verifyAuthorization($request)) {
            Response::json([
                'success' => false,
                'message' => 'Unauthorized',
            ], 401);
        }

        $payload = $request->json();
        if ($payload === []) {
            $payload = $request->all();
        }

        if ($payload === []) {
            Response::json([
                'success' => false,
                'message' => 'Empty webhook payload.',
            ], 400);
        }

        try {
            $result = $service->handle($payload);
        } catch (Throwable $exception) {
            Response::json([
                'success' => false,
                'message' => 'Webhook processing error.',
            ], 500);
        }

        $statusCode = (int) ($result['http_status'] ?? 200);
        $ok = (bool) ($result['ok'] ?? true);

        Response::json([
            'success' => $ok,
            'status' => $result['status'] ?? ($ok ? 'ok' : 'error'),
            'duplicate' => (bool) ($result['duplicate'] ?? false),
        ], $statusCode);
    }
}
