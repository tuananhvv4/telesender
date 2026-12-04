<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Models\MessageLabel;
use App\Models\MessageTemplate;
use App\Models\SavedMessageSnapshot;
use App\Models\TelegramAccount;
use App\Services\CustomEmojiService;
use App\Services\PresetService;
use App\Services\TelegramSavedMessageService;
use App\Services\TelegramService;

class MessageTemplateController extends Controller
{
    public function __construct(
        private readonly MessageTemplate $templates = new MessageTemplate(),
        private readonly MessageLabel $labels = new MessageLabel(),
        private readonly CustomEmojiService $customEmojiService = new CustomEmojiService()
    ) {
    }

    public function index(Request $request): void
    {
        $userId = (int) auth()->id();
        $searchQuery = trim((string) $request->query('q', ''));
        $perPage = pagination_per_page(15, [10, 15, 20, 30, 50]);
        $result = $this->templates->paginateForUser($userId, (int) $request->query('page', 1), $perPage, $searchQuery);
        $templates = $result['items'];
        $snapshots = (new SavedMessageSnapshot())->forTemplates(
            $userId,
            array_map(static fn (array $template): int => (int) $template['id'], $templates)
        );
        foreach ($templates as &$template) {
            $template['saved_snapshot'] = $snapshots[(int) $template['id']] ?? null;
        }
        unset($template);

        $this->render('templates/index', [
            'title' => 'Message Templates',
            'templates' => $templates,
            'labels' => $this->labels->allByUser($userId, 'name ASC'),
            'templatePresets' => (new PresetService(app()->db()))->templatePresets(),
            'customEmojis' => $this->customEmojiService->pickerLibrary($userId),
            'telegramAccounts' => (new TelegramAccount())->listForUser($userId),
            'templatePreviewBodies' => $this->previewBodies($templates, $userId),
            'pagination' => $result['pagination'],
            'searchQuery' => $searchQuery,
        ]);
    }

    public function store(Request $request): void
    {
        $name = trim((string) $request->input('name'));
        $body = (string) $request->input('body');

        if ($name === '' || trim($body) === '') {
            $this->redirectWith('/templates', error: 'Template name và nội dung tin nhắn là bắt buộc.');
        }

        $parseMode = trim((string) $request->input('parse_mode', 'HTML'));

        try {
            $this->customEmojiService->ensureTemplateIsValid($body, $parseMode, (int) auth()->id());
        } catch (\Throwable $exception) {
            $this->redirectWith('/templates', error: $exception->getMessage());
        }

        $this->templates->create([
            'user_id' => (int) auth()->id(),
            'label_id' => $request->input('label_id') ? (int) $request->input('label_id') : null,
            'name' => $name,
            'body' => $body,
            'parse_mode' => $parseMode,
            'mode' => 'text',
            'origin' => 'manual',
            'is_active' => $request->input('is_active') ? 1 : 0,
            'created_at' => gmdate('Y-m-d H:i:s'),
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);

        $this->redirectWith('/templates', success: 'Đã tạo message template.');
    }

    public function update(Request $request): void
    {
        $template = $this->templates->findForUser((int) $request->input('id'), (int) auth()->id());

        if ($template === null) {
            abort404();
        }

        $name = trim((string) $request->input('name'));
        $body = (string) $request->input('body');

        if (($template['mode'] ?? 'text') === 'forward') {
            if ($name === '') {
                $this->redirectWith('/templates', error: 'Template name là bắt buộc.');
            }
            $this->templates->updateById((int) $template['id'], [
                'label_id' => $request->input('label_id') ? (int) $request->input('label_id') : null,
                'name' => $name,
                'is_active' => $request->input('is_active') ? 1 : 0,
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $this->redirectWith('/templates', success: 'Đã cập nhật mẫu forward.');
        }

        if ($name === '' || trim($body) === '') {
            $this->redirectWith('/templates', error: 'Template name và nội dung là bắt buộc.');
        }

        $parseMode = trim((string) $request->input('parse_mode', 'HTML'));

        try {
            $this->customEmojiService->ensureTemplateIsValid($body, $parseMode, (int) auth()->id());
        } catch (\Throwable $exception) {
            $this->redirectWith('/templates', error: $exception->getMessage());
        }

        $this->templates->updateById((int) $template['id'], [
            'label_id' => $request->input('label_id') ? (int) $request->input('label_id') : null,
            'name' => $name,
            'body' => $body,
            'parse_mode' => $parseMode,
            'is_active' => $request->input('is_active') ? 1 : 0,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);

        $this->redirectWith('/templates', success: 'Đã cập nhật message template.');
    }

    public function clone(Request $request): void
    {
        $userId = (int) auth()->id();
        $template = $this->templates->findForUser((int) $request->input('id'), $userId);

        if ($template === null) {
            abort404();
        }

        $clonedName = $this->buildCloneName((string) ($template['name'] ?? ''));
        $isForward = ($template['mode'] ?? 'text') === 'forward';
        $now = gmdate('Y-m-d H:i:s');
        $clonedSnapshot = null;

        $clonedId = app()->db()->transaction(function () use ($userId, $template, $clonedName, $isForward, $now, &$clonedSnapshot): int {
            $newId = $this->templates->create([
                'user_id' => $userId,
                'label_id' => $template['label_id'] !== null ? (int) $template['label_id'] : null,
                'name' => $clonedName,
                'body' => (string) ($template['body'] ?? ''),
                'parse_mode' => (string) ($template['parse_mode'] ?? 'HTML'),
                'mode' => (string) ($template['mode'] ?? 'text'),
                'source_account_id' => $template['source_account_id'] !== null ? (int) $template['source_account_id'] : null,
                'source_message_id' => $template['source_message_id'] !== null ? (int) $template['source_message_id'] : null,
                'source_message_ids_json' => $template['source_message_ids_json'] ?? null,
                'source_preview' => $template['source_preview'] ?? null,
                'source_media_type' => $template['source_media_type'] ?? null,
                'source_message_date' => $template['source_message_date'] ?? null,
                'origin' => 'manual',
                'is_active' => (int) ($template['is_active'] ?? 1),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($isForward) {
                $snapshots = (new SavedMessageSnapshot())->forTemplates($userId, [(int) $template['id']]);
                $sourceSnapshot = $snapshots[(int) $template['id']] ?? null;
                if ($sourceSnapshot !== null) {
                    $snapshotId = (new SavedMessageSnapshot())->create([
                        'user_id' => $userId,
                        'telegram_account_id' => $sourceSnapshot['telegram_account_id'] !== null ? (int) $sourceSnapshot['telegram_account_id'] : null,
                        'template_id' => $newId,
                        'telegram_message_id' => (int) ($sourceSnapshot['telegram_message_id'] ?? 0),
                        'grouped_id' => $sourceSnapshot['grouped_id'] ?? null,
                        'message_text' => $sourceSnapshot['message_text'] ?? null,
                        'entities_json' => $sourceSnapshot['entities_json'] ?? null,
                        'media_type' => $sourceSnapshot['media_type'] ?? null,
                        'media_file_name' => $sourceSnapshot['media_file_name'] ?? null,
                        'media_mime_type' => $sourceSnapshot['media_mime_type'] ?? null,
                        'media_size' => $sourceSnapshot['media_size'] !== null ? (int) $sourceSnapshot['media_size'] : null,
                        'media_source_json' => $sourceSnapshot['media_source_json'] ?? null,
                        'telegram_created_at' => $sourceSnapshot['telegram_created_at'] ?? null,
                        'raw_type' => $sourceSnapshot['raw_type'] ?? null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $clonedSnapshot = array_merge($sourceSnapshot, [
                        'id' => $snapshotId,
                        'template_id' => $newId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            return $newId;
        });

        $this->redirectWith(
            '/templates',
            success: 'Đã nhân bản mẫu tin nhắn.',
            payload: [
                'template' => [
                    'id' => $clonedId,
                    'name' => $clonedName,
                    'label_id' => $template['label_id'] !== null ? (int) $template['label_id'] : null,
                    'body' => (string) ($template['body'] ?? ''),
                    'parse_mode' => (string) ($template['parse_mode'] ?? 'HTML'),
                    'mode' => (string) ($template['mode'] ?? 'text'),
                    'is_active' => (int) ($template['is_active'] ?? 1),
                    'saved_snapshot' => $clonedSnapshot,
                ],
            ]
        );
    }

    private function buildCloneName(string $name): string
    {
        $suffix = ' (Bản sao)';
        $base = trim($name);
        if ($base === '') {
            return 'Mẫu tin nhắn' . $suffix;
        }

        $maxBaseLength = 190 - mb_strlen($suffix);
        if (mb_strlen($base) > $maxBaseLength) {
            $base = rtrim(mb_substr($base, 0, $maxBaseLength));
        }

        return $base . $suffix;
    }

    public function storeForward(Request $request): void
    {
        $userId = (int) auth()->id();
        $account = (new TelegramAccount())->findForUser((int) $request->input('source_account_id'), $userId);
        $name = trim((string) $request->input('name'));

        if ($account === null || (int) ($account['is_deleted'] ?? 0) === 1 || (string) ($account['session_status'] ?? '') !== 'active') {
            $this->redirectWith('/templates', error: 'Hãy chọn Telegram account đã đăng nhập.');
        }
        try {
            $message = (new TelegramSavedMessageService(new TelegramService()))->find(
                $account,
                (int) $request->input('source_message_id')
            );
        } catch (\Throwable $exception) {
            $this->redirectWith('/templates', error: $exception->getMessage());
        }
        if ($message === null) {
            $this->redirectWith('/templates', error: 'Không còn tìm thấy tin nhắn nguồn trong Saved Messages.');
        }

        $preview = trim((string) ($message['message_text'] ?? ''));
        if ($preview === '') {
            $preview = '[' . (string) ($message['media_type'] ?? 'media') . ']';
        }
        if ($name === '') {
            $name = $this->savedMessageDefaultName($message);
        }
        $messageId = (int) $message['telegram_message_id'];
        app()->db()->transaction(function () use ($userId, $account, $request, $name, $preview, $message, $messageId): void {
            $templateId = $this->templates->create([
                'user_id' => $userId,
                'label_id' => $request->input('label_id') ? (int) $request->input('label_id') : null,
                'name' => $name,
                'body' => $preview,
                'parse_mode' => 'TEXT',
                'mode' => 'forward',
                'source_account_id' => (int) $account['id'],
                'source_message_id' => $messageId,
                'source_message_ids_json' => json_encode([$messageId]),
                'source_preview' => mb_substr($preview, 0, 500),
                'source_media_type' => $message['media_type'] ?? null,
                'source_message_date' => $message['telegram_created_at'] ?? null,
                'origin' => 'manual',
                'is_active' => $request->input('is_active') ? 1 : 0,
                'created_at' => gmdate('Y-m-d H:i:s'),
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);
            (new SavedMessageSnapshot())->createFromMessage($userId, (int) $account['id'], $templateId, $message);
        });

        $this->redirectWith('/templates', success: 'Đã tạo mẫu forward từ Saved Messages.');
    }

    private function savedMessageDefaultName(array $message): string
    {
        $text = trim((string) ($message['message_text'] ?? ''));
        if ($text !== '') {
            $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
            return mb_substr($text, 0, 60) . (mb_strlen($text) > 60 ? '...' : '');
        }

        $media = trim((string) ($message['media_type'] ?? ''));
        $labels = [
            'photo' => 'Ảnh', 'video' => 'Video', 'document' => 'Tài liệu',
            'audio' => 'Âm thanh', 'voice' => 'Tin nhắn thoại', 'sticker' => 'Sticker',
        ];
        $timezone = (string) config('app.timezone', 'Asia/Ho_Chi_Minh');
        try {
            $now = (new \DateTimeImmutable('now', new \DateTimeZone($timezone)))->format('d/m/Y H:i');
        } catch (\Throwable) {
            $now = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Ho_Chi_Minh')))->format('d/m/Y H:i');
        }
        return 'Saved Messages · ' . ($labels[$media] ?? 'Nội dung') . ' · ' . $now;
    }

    public function delete(Request $request): void
    {
        $template = $this->templates->findForUser((int) $request->input('id'), (int) auth()->id());

        if ($template === null) {
            abort404();
        }

        $this->templates->deleteById((int) $template['id']);
        $this->redirectWith('/templates', success: 'Đã xóa message template.');
    }

    public function preview(Request $request): void
    {
        $body = (string) $request->input('body', '');
        $parseMode = trim((string) $request->input('parse_mode', 'HTML'));
        $analysis = $this->customEmojiService->analyzeTemplate($body, $parseMode, (int) auth()->id());

        Response::json([
            'ok' => true,
            'issues' => $analysis['issues'],
            'compiled_html' => $analysis['compiled_html'],
            'fallback_preview' => $analysis['fallback_preview'],
            'used_emojis' => $analysis['used_emojis'],
            'requires_html' => $analysis['requires_html'],
            'requires_rich_message' => $analysis['requires_rich_message'],
        ]);
    }

    private function previewBodies(array $templates, int $userId): array
    {
        $previews = [];

        foreach ($templates as $template) {
            $previews[(int) $template['id']] = $this->customEmojiService->replaceTokensWithFallback(
                (string) ($template['body'] ?? ''),
                $userId
            );
        }

        return $previews;
    }
}
