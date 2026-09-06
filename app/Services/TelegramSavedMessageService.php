<?php

declare(strict_types=1);

namespace App\Services;

class TelegramSavedMessageService
{
    public function __construct(
        private readonly TelegramService $telegram,
        private readonly TelegramMessageNormalizer $normalizer = new TelegramMessageNormalizer()
    ) {
    }

    public function page(array $account, int $offsetId = 0, int $limit = 30): array
    {
        $response = $this->telegram->getSavedMessagesPage($account, $offsetId, $limit);
        $messages = $this->normalizer->messages($response, $account);
        $messages = array_values(array_filter($messages, static function (array $message): bool {
            return !empty($message['message_text']) || !empty($message['media_type']);
        }));
        $nextOffsetId = $messages !== []
            ? min(array_map(static fn (array $message): int => (int) $message['telegram_message_id'], $messages))
            : null;

        return [
            'messages' => $messages,
            'next_offset_id' => $nextOffsetId,
            'has_more' => count($messages) >= min(100, max(1, $limit)),
        ];
    }

    public function find(array $account, int $messageId): ?array
    {
        if ($messageId <= 0) {
            return null;
        }

        $response = $this->telegram->getSavedMessagesByIds($account, [$messageId]);
        foreach ($this->normalizer->messages($response, $account) as $message) {
            if ((int) ($message['telegram_message_id'] ?? 0) === $messageId) {
                return $message;
            }
        }

        return null;
    }
}
