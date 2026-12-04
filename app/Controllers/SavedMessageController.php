<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Models\TelegramAccount;
use App\Services\TelegramSavedMessageService;
use App\Services\TelegramService;

class SavedMessageController extends Controller
{
    public function index(Request $request): void
    {
        $account = (new TelegramAccount())->findForUser(
            (int) $request->query('account_id'),
            (int) auth()->id()
        );

        if ($account === null) {
            $this->jsonError('Telegram account không hợp lệ.', 404);
        }
        if ((string) ($account['session_status'] ?? '') !== 'active') {
            $this->jsonError('Telegram account chưa đăng nhập hoàn tất.', 422);
        }

        Session::close();

        try {
            $page = (new TelegramSavedMessageService(new TelegramService()))->page(
                $account,
                max(0, (int) $request->query('offset_id', 0)),
                max(1, min(50, (int) $request->query('limit', 30)))
            );
            $this->jsonSuccess('Đã tải Saved Messages.', $page);
        } catch (\Throwable $exception) {
            $this->jsonError($exception->getMessage());
        }
    }
}
