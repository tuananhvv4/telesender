<?php

declare(strict_types=1);

namespace App\Services;

use danog\MadelineProto\API as MadelineProtoApi;
use danog\MadelineProto\Logger as MadelineProtoLogger;
use danog\MadelineProto\ParseMode;
use danog\MadelineProto\RichParseMode;
use danog\MadelineProto\RPCError\RateLimitError;
use danog\MadelineProto\Settings;
use RuntimeException;
use danog\MadelineProto\API;
use danog\MadelineProto\Tools;
use Amp\CancelledException;

class TelegramService
{
    /** @var array<string, object> */
    private array $clients = [];

    /** @var array<string, bool> */
    private array $startedClients = [];

    /** @var array<string, bool> */
    private array $verifiedSavedMessages = [];
    public function startQrLogin(array $account): array
    {
        $api = $this->client($account);
        $authorization = $api->getAuthorization();

        if ($authorization === API::LOGGED_IN) {
            return $this->activeLoginResult($api);
        }
        if ($authorization === API::WAITING_PASSWORD) {
            return [
                'status' => 'password_required',
                'hint' => $api->getHint(),
                'message' => 'Tài khoản yêu cầu mật khẩu 2FA.',
            ];
        }

        $qr = $api->qrLogin();
        if ($qr === null) {
            return [
                'status' => 'qr_pending',
                'expires_at' => null,
                'qr_image' => null,
                'message' => 'Đang tạo mã QR, vui lòng chờ một chút.',
            ];
        }

        return [
            'status' => 'qr_pending',
            'expires_at' => gmdate('c', $qr->expiry),
            'qr_image' => 'data:image/svg+xml;base64,' . base64_encode($qr->getQRSvg(320, 2)),
            'message' => 'Mã QR đã sẵn sàng để quét.',
        ];
    }

    public function pollQrLogin(array $account): array
    {
        $api = $this->client($account);
        $authorization = $api->getAuthorization();

        if ($authorization === API::LOGGED_IN) {
            return $this->activeLoginResult($api);
        }
        if ($authorization === API::WAITING_PASSWORD) {
            return [
                'status' => 'password_required',
                'hint' => $api->getHint(),
                'message' => 'Tài khoản yêu cầu mật khẩu 2FA.',
            ];
        }

        $qr = $api->qrLogin();
        if ($qr !== null) {
            try {
                $qr = $qr->waitForLoginOrQrCodeExpiration(
                    Tools::getTimeoutCancellation(4.0, 'QR poll timeout')
                );
            } catch (CancelledException) {
                $qr = $api->qrLogin();
            }
        }

        $authorization = $api->getAuthorization();
        if ($authorization === API::LOGGED_IN) {
            return $this->activeLoginResult($api);
        }
        if ($authorization === API::WAITING_PASSWORD) {
            return [
                'status' => 'password_required',
                'hint' => $api->getHint(),
                'message' => 'Tài khoản yêu cầu mật khẩu 2FA.',
            ];
        }

        if ($qr === null) {
            return [
                'status' => 'qr_pending',
                'expires_at' => null,
                'qr_image' => null,
                'message' => 'Đang chờ Telegram xác nhận mã QR.',
            ];
        }

        return [
            'status' => 'qr_pending',
            'expires_at' => gmdate('c', $qr->expiry),
            'qr_image' => 'data:image/svg+xml;base64,' . base64_encode($qr->getQRSvg(320, 2)),
            'message' => 'Đang chờ bạn quét mã QR.',
        ];
    }

    public function completeQrPassword(array $account, string $password): array
    {
        $api = $this->client($account);
        $api->complete2FALogin($password);
        return $this->activeLoginResult($api, 'Xác thực 2FA thành công.');
    }

    private function activeLoginResult(object $api, string $message = 'Đăng nhập Telegram thành công.'): array
    {
        return [
            'status' => 'active',
            'message' => $message,
            'profile' => (array) $api->getSelf(),
        ];
    }
    public function startLogin(array $account): array
    {
        $api = $this->client($account);
        $api->phoneLogin($account['phone_number']);

        return [
            'status' => 'code_sent',
            'message' => 'Telegram đã gửi mã OTP tới tài khoản này.',
        ];
    }

    public function completeCode(array $account, string $code): array
    {
        $api = $this->client($account);
        $result = $api->completePhoneLogin($code);

        if (($result['_'] ?? null) === 'account.password') {
            return [
                'status' => 'password_required',
                'message' => 'Tài khoản yêu cầu mật khẩu 2FA.',
            ];
        }

        return [
            'status' => 'active',
            'message' => 'Đăng nhập Telegram thành công.',
            'profile' => $api->getSelf(),
        ];
    }

    public function completePassword(array $account, string $password): array
    {
        $api = $this->client($account);
        $api->complete2FALogin($password);

        return [
            'status' => 'active',
            'message' => 'Xác thực 2FA thành công.',
            'profile' => $api->getSelf(),
        ];
    }

    public function sendMessage(
        array $account,
        string $peer,
        string $message,
        string $parseMode = 'HTML',
        ?int $topicId = null
    ): array
    {
        $api = $this->startedClient($account);

        $replyToTopicId = $topicId !== null && $topicId > 1 ? $topicId : null;

        if ($this->requiresRichMessage($message, $parseMode)) {
            $self = (array) $api->getSelf();
            if (!(bool) ($self['bot'] ?? false) && !(bool) ($self['premium'] ?? false)) {
                throw new RuntimeException('Template có bảng Rich Text nhưng Telegram account gửi chưa có Premium.');
            }

            $result = $api->sendRichMessage(
                peer: $peer,
                message: $message,
                parseMode: RichParseMode::HTML,
                replyToMsgId: $replyToTopicId,
                topMsgId: $replyToTopicId
            );

            return [
                'message_id' => $result->id,
                'chat_id' => $result->chatId,
                'rich_message' => true,
            ];
        }

        $result = $api->messages->sendMessage(
            peer: $peer,
            message: $message,
            parse_mode: $this->parseMode($parseMode),
            reply_to: $replyToTopicId !== null ? [
                '_' => 'inputReplyToMessage',
                'reply_to_msg_id' => $replyToTopicId,
                'top_msg_id' => $replyToTopicId,
            ] : null
        );

        return is_array($result) ? $result : ['result' => $result];
    }

    public function forwardSavedMessages(
        array $account,
        string $peer,
        array $messageIds,
        ?int $topicId = null
    ): array {
        $api = $this->startedClient($account);
        $messageIds = array_values(array_unique(array_filter(
            array_map('intval', $messageIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($messageIds === []) {
            throw new RuntimeException('Mẫu forward không còn message nguồn hợp lệ.');
        }

        $sortedIds = $messageIds;
        sort($sortedIds);
        $cacheKey = $this->getSessionFile($account) . ':' . implode(',', $sortedIds);

        if (empty($this->verifiedSavedMessages[$cacheKey])) {
            $source = $api->messages->getMessages(
                id: array_map(static fn (int $id): array => ['_' => 'inputMessageID', 'id' => $id], $messageIds)
            );
            $availableIds = [];
            foreach ((array) ($source['messages'] ?? []) as $message) {
                if (is_array($message) && ($message['_'] ?? '') !== 'messageEmpty' && isset($message['id'])) {
                    $availableIds[] = (int) $message['id'];
                }
            }

            sort($availableIds);
            if ($availableIds !== $sortedIds) {
                throw new RuntimeException('Tin nhắn nguồn trong Saved Messages đã bị xóa hoặc không còn truy cập được.');
            }

            $this->verifiedSavedMessages[$cacheKey] = true;
        }

        $topMessageId = $topicId !== null && $topicId > 1 ? $topicId : null;
        try {
            $result = $api->messages->forwardMessages(
                from_peer: 'me',
                id: $messageIds,
                random_id: array_map(
                    static fn (): int => random_int(1, PHP_INT_MAX),
                    $messageIds
                ),
                to_peer: $peer,
                top_msg_id: $topMessageId,
                drop_author: false
            );
        } catch (\Throwable $exception) {
            if (str_contains(strtoupper($exception->getMessage()), 'MESSAGE_ID_INVALID')) {
                unset($this->verifiedSavedMessages[$cacheKey]);
            }
            throw $exception;
        }

        return is_array($result) ? $result : ['result' => $result];
    }

    public function getSavedMessagesPage(array $account, int $offsetId = 0, int $limit = 30): array
    {
        return $this->getHistoryPage($account, 'me', $offsetId, $limit);
    }

    public function getSavedMessagesByIds(array $account, array $messageIds): array
    {
        $api = $this->startedClient($account);
        $messageIds = array_values(array_unique(array_filter(array_map('intval', $messageIds))));
        $result = $api->messages->getMessages(
            id: array_map(static fn (int $id): array => ['_' => 'inputMessageID', 'id' => $id], $messageIds)
        );

        return $this->decorateInboxMessages($api, is_array($result) ? $result : []);
    }

    public function inspectPostingPermission(array $account, string $peer, ?int $topicId = null): array
    {
        $api = $this->startedClient($account);

        try {
            $info = $api->getInfo($peer);
        } catch (\Throwable $exception) {
            return $this->permissionFromException($exception);
        }

        $type = (string) ($info['type'] ?? 'unknown');
        $chat = is_array($info['Chat'] ?? null) ? $info['Chat'] : [];
        $permission = $this->permissionFromChat($chat, $type);
        $permission['telegram_type'] = $type;
        $permission['username'] = $this->normalizeUsername($chat['username'] ?? null);
        $permission['member_count'] = isset($chat['participants_count']) ? (int) $chat['participants_count'] : null;

        if (!$permission['can_post'] || $topicId === null || $topicId <= 1 || !(bool) ($chat['forum'] ?? false)) {
            return $permission;
        }

        try {
            $topics = $api->messages->getForumTopics(
                peer: $peer,
                offset_date: 0,
                offset_id: 0,
                offset_topic: 0,
                limit: 100
            );
            foreach ((array) ($topics['topics'] ?? []) as $topic) {
                if (!is_array($topic) || (int) ($topic['id'] ?? 0) !== $topicId) {
                    continue;
                }
                if ((bool) ($topic['hidden'] ?? false)) {
                    return array_merge($permission, [
                        'can_post' => false,
                        'status' => 'topic_hidden',
                        'reason' => 'Topic này đang bị ẩn trên Telegram.',
                    ]);
                }
                $adminRights = is_array($chat['admin_rights'] ?? null) ? $chat['admin_rights'] : [];
                $canManageTopics = (bool) ($chat['creator'] ?? false) || (bool) ($adminRights['manage_topics'] ?? false);
                if ((bool) ($topic['closed'] ?? false) && !$canManageTopics) {
                    return array_merge($permission, [
                        'can_post' => false,
                        'status' => 'topic_closed',
                        'reason' => 'Topic này đang đóng và account không có quyền gửi.',
                    ]);
                }

                return $permission;
            }

            return array_merge($permission, [
                'status' => 'unknown',
                'reason' => 'Chưa tìm thấy topic trong trang dữ liệu hiện tại; sẽ xác nhận lại khi gửi.',
            ]);
        } catch (\Throwable) {
            // A transient topic-list failure must not overwrite a known group-level permission.
            return array_merge($permission, [
                'status' => 'unknown',
                'reason' => 'Chưa kiểm tra lại được quyền của topic; sẽ thử lại trước lúc gửi.',
            ]);
        }
    }

    public function getForumTopics(array $account, string $peer): array
    {
        $api = $this->startedClient($account);

        $result = $api->messages->getForumTopics(
            peer: $peer,
            offset_date: 0,
            offset_id: 0,
            offset_topic: 0,
            limit: 100
        );

        $topics = [];
        foreach ((array) ($result['topics'] ?? []) as $topic) {
            $internalId = isset($topic['id']) ? (int) $topic['id'] : null;
            if ($internalId === 1) {
                continue;
            }

            $topicId = $internalId;

            if ($topicId === null) {
                continue;
            }

            $topics[] = [
                'id' => $topicId,
                'internal_id' => $internalId,
                'top_message' => isset($topic['top_message']) ? (int) $topic['top_message'] : null,
                'title' => (string) ($topic['title'] ?? ('Topic #' . $topicId)),
            ];
        }

        return $topics;
    }

    public function getAvailableGroups(array $account): array
    {
        $api = $this->startedClient($account);

        $dialogs = $api->getFullDialogs();
        $groups = [];

        foreach (array_keys($dialogs) as $dialogId) {
            $dialogId = (int) $dialogId;

            if ($dialogId === 0) {
                continue;
            }

            try {
                $info = $api->getInfo($dialogId);
            } catch (\Throwable) {
                continue;
            }

            $type = (string) ($info['type'] ?? '');
            $chat = is_array($info['Chat'] ?? null) ? $info['Chat'] : [];

            if (!in_array($type, [MadelineProtoApi::PEER_TYPE_GROUP, MadelineProtoApi::PEER_TYPE_SUPERGROUP, MadelineProtoApi::PEER_TYPE_CHANNEL], true)) {
                continue;
            }

            if ($chat === []) {
                continue;
            }

            if ((bool) ($chat['left'] ?? false) || (bool) ($chat['deactivated'] ?? false) || (bool) ($chat['monoforum'] ?? false)) {
                continue;
            }

            $permission = $this->permissionFromChat($chat, $type);

            $title = trim((string) ($chat['title'] ?? ''));
            $username = $this->normalizeUsername($chat['username'] ?? null);
            $inviteLink = null;

            if ($username === null) {
                $extraAccess = $this->resolveDialogAccessInfo($api, $dialogId);
                $username = $extraAccess['username'];
                $inviteLink = $extraAccess['invite_link'];
            }

            if ($title === '') {
                $title = ($type === MadelineProtoApi::PEER_TYPE_SUPERGROUP ? 'Supergroup' : 'Group') . ' #' . $dialogId;
            }

            $groups[] = [
                'title' => $title,
                'peer_identifier' => (string) $dialogId,
                'type' => $type,
                'is_forum' => (bool) ($chat['forum'] ?? false),
                'username' => $username,
                'public_link' => $username !== null ? 'https://t.me/' . $username : null,
                'invite_link' => $inviteLink,
                'participants_count' => isset($chat['participants_count']) ? (int) $chat['participants_count'] : null,
                'can_post' => (bool) $permission['can_post'],
                'permission_status' => (string) $permission['status'],
                'permission_reason' => $permission['reason'],
                'restricted_until' => $permission['restricted_until'],
            ];
        }

        usort($groups, static function (array $left, array $right): int {
            $leftTitle = mb_strtolower((string) ($left['title'] ?? ''));
            $rightTitle = mb_strtolower((string) ($right['title'] ?? ''));
            $byTitle = $leftTitle <=> $rightTitle;

            if ($byTitle !== 0) {
                return $byTitle;
            }

            return strcmp((string) ($left['peer_identifier'] ?? ''), (string) ($right['peer_identifier'] ?? ''));
        });

        return $groups;
    }

    public function getDialogsPage(array $account, int $limit = 100): array
    {
        $api = $this->startedClient($account);

        $result = $api->messages->getDialogs(
            exclude_pinned: false,
            folder_id: 0,
            offset_date: 0,
            offset_id: 0,
            offset_peer: ['_' => 'inputPeerEmpty'],
            limit: max(1, min(100, $limit)),
            hash: [],
            floodWaitLimit: max(0, (int) config('inbox.flood_wait_limit_seconds', 3)),
            queueId: 'inbox_dialogs_' . (int) $account['id']
        );

        foreach ($result['dialogs'] ?? [] as $index => $dialog) {
            if (!is_array($dialog)) {
                continue;
            }

            $peer = $dialog['peer'] ?? $dialog['peer_id'] ?? null;
            $peerIdentifier = $this->inboxPeerIdentifier($peer);
            if ($peer !== null) {
                try {
                    $resolved = trim((string) $api->getId($peer));
                    if ($resolved !== '' && $resolved !== '0') {
                        $peerIdentifier = $resolved;
                    }
                } catch (\Throwable) {
                }
            }
            $result['dialogs'][$index]['_peer_identifier'] = $peerIdentifier;
        }

        return $this->decorateInboxMessages($api, $result);
    }

    public function getHistoryPage(array $account, string $peer, int $offsetId = 0, int $limit = 40): array
    {
        $api = $this->startedClient($account);

        $result = $api->messages->getHistory(
            peer: $peer,
            offset_id: max(0, $offsetId),
            offset_date: 0,
            add_offset: 0,
            limit: max(1, min(100, $limit)),
            max_id: 0,
            min_id: 0,
            hash: [],
            floodWaitLimit: max(0, (int) config('inbox.flood_wait_limit_seconds', 3)),
            queueId: 'inbox_history_' . (int) $account['id']
        );

        return $this->decorateInboxMessages($api, $result);
    }

    public function getInboxForumTopics(array $account, string $peer, int $limit = 100): array
    {
        $api = $this->startedClient($account);

        $result = $api->messages->getForumTopics(
            peer: $peer,
            offset_date: 0,
            offset_id: 0,
            offset_topic: 0,
            limit: max(1, min(100, $limit)),
            floodWaitLimit: max(0, (int) config('inbox.flood_wait_limit_seconds', 3)),
            queueId: 'inbox_topics_' . (int) $account['id']
        );

        $topics = [];
        foreach ((array) ($result['topics'] ?? []) as $topic) {
            if (!is_array($topic) || ($topic['_'] ?? '') === 'forumTopicDeleted' || !isset($topic['id'])) {
                continue;
            }
            $topicId = (int) $topic['id'];
            if ($topicId <= 0) {
                continue;
            }
            $topics[] = [
                'topic_id' => $topicId,
                'title' => trim((string) ($topic['title'] ?? '')) ?: ($topicId === 1 ? 'Chung' : 'Topic #' . $topicId),
                'icon_color' => isset($topic['icon_color']) ? (int) $topic['icon_color'] : null,
                'icon_emoji_id' => isset($topic['icon_emoji_id']) ? (string) $topic['icon_emoji_id'] : null,
                'top_message_id' => isset($topic['top_message']) ? (int) $topic['top_message'] : null,
                'unread_count' => max(0, (int) ($topic['unread_count'] ?? 0)),
            ];
        }

        return $topics;
    }

    public function getTopicHistoryPage(
        array $account,
        string $peer,
        int $topicId,
        int $offsetId = 0,
        int $limit = 40
    ): array {
        $api = $this->startedClient($account);

        $result = $api->messages->getReplies(
            peer: $peer,
            msg_id: $topicId,
            offset_id: max(0, $offsetId),
            offset_date: 0,
            add_offset: 0,
            limit: max(1, min(100, $limit)),
            max_id: 0,
            min_id: 0,
            hash: [],
            floodWaitLimit: max(0, (int) config('inbox.flood_wait_limit_seconds', 3)),
            queueId: 'inbox_topic_history_' . (int) $account['id'] . '_' . $topicId
        );

        return $this->decorateInboxMessages($api, $result);
    }

    public function downloadInboxMedia(
        array $account,
        string $fileId,
        int $size,
        string $fileName,
        string $mimeType
    ): void
    {
        $api = $this->startedClient($account);
        $api->downloadToBrowser($fileId, null, $size, $fileName, $mimeType);
    }

    public function resolveInboxPeerIdentities(array $account, array $peerIdentifiers): array
    {
        $api = $this->startedClient($account);
        $limit = max(1, (int) config('inbox.identity_lookup_limit', 120));
        $identities = [];

        foreach (array_slice(array_values(array_unique($peerIdentifiers)), 0, $limit) as $peerIdentifier) {
            $peerIdentifier = trim((string) $peerIdentifier);
            if ($peerIdentifier === '') {
                continue;
            }

            try {
                $info = $api->getInfo($peerIdentifier);
            } catch (RateLimitError) {
                break;
            } catch (\Throwable) {
                continue;
            }
            if (!is_array($info)) {
                continue;
            }

            $type = (string) ($info['type'] ?? '');
            $user = is_array($info['User'] ?? null) ? $info['User'] : [];
            $chat = is_array($info['Chat'] ?? null) ? $info['Chat'] : [];
            $username = $this->normalizeUsername($user['username'] ?? $chat['username'] ?? null);
            $title = '';
            if (in_array($type, [MadelineProtoApi::PEER_TYPE_USER, MadelineProtoApi::PEER_TYPE_BOT], true)) {
                $title = trim((string) ($user['first_name'] ?? '') . ' ' . (string) ($user['last_name'] ?? ''));
            } else {
                $title = trim((string) ($chat['title'] ?? ''));
            }
            if ($title === '' && $username !== null) {
                $title = '@' . $username;
            }
            if ($title === '') {
                continue;
            }

            $identities[$peerIdentifier] = [
                'title' => $title,
                'username' => $username,
                'is_bot' => $type === MadelineProtoApi::PEER_TYPE_BOT ? 1 : 0,
                'peer_type' => match ($type) {
                    MadelineProtoApi::PEER_TYPE_USER, MadelineProtoApi::PEER_TYPE_BOT => 'private',
                    MadelineProtoApi::PEER_TYPE_GROUP => 'group',
                    MadelineProtoApi::PEER_TYPE_SUPERGROUP => 'supergroup',
                    MadelineProtoApi::PEER_TYPE_CHANNEL => 'channel',
                    default => null,
                },
            ];
        }

        return $identities;
    }

    public function downloadCustomEmojiPreview(array $account, string $emojiIdentifier, string $targetPath): array
    {
        $api = $this->startedClient($account);

        $result = $api->messages->getCustomEmojiDocuments(
            document_id: [(int) $emojiIdentifier]
        );
        $documents = is_array($result['documents'] ?? null) ? $result['documents'] : $result;
        $document = is_array($documents[0] ?? null) ? $documents[0] : null;

        if ($document === null || ($document['_'] ?? null) !== 'document') {
            throw new RuntimeException('Telegram không trả về document cho custom emoji này.');
        }

        $downloadSource = $document;
        $expectedMime = (string) ($document['mime_type'] ?? 'application/octet-stream');
        $thumb = $this->largestDocumentThumb((array) ($document['thumbs'] ?? []));

        if ($thumb !== null && !empty($thumb['type'])) {
            $downloadSource = $api->getDownloadInfo($document);
            $downloadSource['InputFileLocation']['thumb_size'] = (string) $thumb['type'];
            $downloadSource['size'] = $this->thumbSize($thumb);
            $downloadSource['ext'] = '.webp';
            $downloadSource['mime'] = 'image/webp';
            $expectedMime = 'image/webp';
        }

        if ($thumb === null && !str_starts_with($expectedMime, 'image/')) {
            throw new RuntimeException('Custom emoji động này không có thumbnail tĩnh để hiển thị.');
        }

        $api->downloadToFile($downloadSource, $targetPath);

        if (!is_file($targetPath) || filesize($targetPath) === 0) {
            throw new RuntimeException('Không tải được asset custom emoji từ Telegram.');
        }

        $detectedMime = function_exists('finfo_open')
            ? (string) (new \finfo(FILEINFO_MIME_TYPE))->file($targetPath)
            : '';

        return [
            'path' => $targetPath,
            'mime' => $detectedMime !== '' ? $detectedMime : $expectedMime,
        ];
    }

    public function getInstalledCustomEmojiPacks(array $account): array
    {
        $api = $this->startedClient($account);
        $result = $api->messages->getEmojiStickers(hash: []);
        $packs = [];

        foreach ((array) ($result['sets'] ?? []) as $set) {
            if (!is_array($set)) {
                continue;
            }
            $shortName = trim((string) ($set['short_name'] ?? ''));
            if ($shortName === '') {
                continue;
            }
            $packs[] = [
                'id' => (string) ($set['id'] ?? ''),
                'title' => trim((string) ($set['title'] ?? '')) ?: $shortName,
                'short_name' => $shortName,
                'count' => max(0, (int) ($set['count'] ?? 0)),
            ];
        }

        return $packs;
    }

    public function getCustomEmojiPackItems(array $account, string $packInput): array
    {
        $shortName = $this->extractEmojiPackShortName($packInput);
        $api = $this->startedClient($account);
        $result = $api->messages->getStickerSet(
            stickerset: ['_' => 'inputStickerSetShortName', 'short_name' => $shortName],
            hash: 0
        );

        $set = is_array($result['set'] ?? null) ? $result['set'] : [];
        $setTitle = trim((string) ($set['title'] ?? '')) ?: $shortName;
        $setShortName = trim((string) ($set['short_name'] ?? '')) ?: $shortName;
        $items = [];
        $seen = [];

        foreach ((array) ($result['documents'] ?? []) as $index => $document) {
            if (!is_array($document) || ($document['_'] ?? '') !== 'document' || empty($document['id'])) {
                continue;
            }

            $emojiId = (string) $document['id'];
            if (isset($seen[$emojiId])) {
                continue;
            }
            $seen[$emojiId] = true;

            $alt = '';
            foreach ((array) ($document['attributes'] ?? []) as $attribute) {
                if (is_array($attribute) && ($attribute['_'] ?? '') === 'documentAttributeCustomEmoji') {
                    $alt = trim((string) ($attribute['alt'] ?? ''));
                    break;
                }
            }
            if ($alt === '') {
                $alt = '✨';
            }

            $items[] = [
                'emoji_identifier' => $emojiId,
                'fallback_emoji' => $alt,
                'suggested_name' => $setShortName . ' ' . ($index + 1),
            ];
        }

        return [
            'set' => [
                'title' => $setTitle,
                'short_name' => $setShortName,
            ],
            'items' => $items,
        ];
    }

    public function scanSavedMessagesCustomEmojis(array $account, int $limit = 50): array
    {
        $api = $this->startedClient($account);
        $result = $api->messages->getHistory(
            peer: 'me',
            offset_id: 0,
            offset_date: 0,
            add_offset: 0,
            limit: max(1, min(100, $limit)),
            max_id: 0,
            min_id: 0,
            hash: []
        );

        $items = [];
        $seen = [];
        $counter = 0;

        foreach ((array) ($result['messages'] ?? []) as $message) {
            if (!is_array($message)) {
                continue;
            }

            $text = (string) ($message['message'] ?? '');
            foreach ((array) ($message['entities'] ?? []) as $entity) {
                if (!is_array($entity) || ($entity['_'] ?? '') !== 'messageEntityCustomEmoji') {
                    continue;
                }

                $docId = trim((string) ($entity['document_id'] ?? ''));
                if ($docId === '' || isset($seen[$docId])) {
                    continue;
                }
                $seen[$docId] = true;
                $counter++;

                $offset = max(0, (int) ($entity['offset'] ?? 0));
                $length = max(1, (int) ($entity['length'] ?? 1));
                $fallback = trim($this->sliceUtf16Substring($text, $offset, $length));
                if ($fallback === '') {
                    $fallback = '✨';
                }

                $items[] = [
                    'emoji_identifier' => $docId,
                    'fallback_emoji' => $fallback,
                    'suggested_name' => 'Saved Emoji ' . $counter,
                ];
            }
        }

        return $items;
    }

    private function extractEmojiPackShortName(string $input): string
    {
        $value = trim($input);
        if ($value === '') {
            throw new RuntimeException('Hãy nhập link bộ emoji (t.me/addemoji/...) hoặc tên ngắn của bộ.');
        }

        if (preg_match('~(?:https?://)?(?:t|telegram)\.me/addemoji/([a-zA-Z0-9_]{3,64})~i', $value, $matches) === 1) {
            return $matches[1];
        }

        $value = ltrim($value, '@');
        if (preg_match('/^[a-zA-Z0-9_]{3,64}$/', $value) === 1) {
            return $value;
        }

        throw new RuntimeException('Link hoặc tên bộ emoji không hợp lệ. Ví dụ: https://t.me/addemoji/TenBoEmoji');
    }

    private function sliceUtf16Substring(string $text, int $offset, int $length): string
    {
        if ($text === '' || $length <= 0) {
            return '';
        }

        $utf16 = mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');
        $slice = substr($utf16, $offset * 2, $length * 2);
        if ($slice === '' || $slice === false) {
            return '';
        }

        return (string) mb_convert_encoding($slice, 'UTF-8', 'UTF-16LE');
    }

    private function resolveDialogAccessInfo(object $api, int $dialogId): array
    {
        try {
            $chat = $api->getPwrChat($dialogId, false);
        } catch (\Throwable) {
            return [
                'username' => null,
                'invite_link' => null,
            ];
        }

        return [
            'username' => $this->normalizeUsername($chat['username'] ?? null),
            'invite_link' => $this->normalizeInviteLink($chat['invite'] ?? null),
        ];
    }

    private function largestDocumentThumb(array $thumbs): ?array
    {
        $available = array_values(array_filter(
            $thumbs,
            static fn (mixed $thumb): bool => is_array($thumb)
                && in_array((string) ($thumb['_'] ?? ''), ['photoSize', 'photoSizeProgressive'], true)
        ));

        if ($available === []) {
            return null;
        }

        usort($available, fn (array $left, array $right): int => $this->thumbSize($right) <=> $this->thumbSize($left));

        return $available[0];
    }

    private function thumbSize(array $thumb): int
    {
        if (isset($thumb['size'])) {
            return max(0, (int) $thumb['size']);
        }

        $sizes = (array) ($thumb['sizes'] ?? []);

        return $sizes !== [] ? max(0, (int) end($sizes)) : 0;
    }

    public function getSessionFile(array $account): string
    {
        return storage_path('telegram/' . $account['session_name'] . '.madeline');
    }

    private function startedClient(array $account): object
    {
        $sessionFile = $this->getSessionFile($account);
        $api = $this->client($account);

        if (empty($this->startedClients[$sessionFile])) {
            try {
                $api->start();
                $this->startedClients[$sessionFile] = true;
            } catch (\Throwable $exception) {
                unset($this->clients[$sessionFile], $this->startedClients[$sessionFile]);
                throw $exception;
            }
        }

        return $api;
    }

    private function client(array $account): object
    {
        $this->bootstrapMadeline();

        $apiId = config('services.telegram.api_id');
        $apiHash = config('services.telegram.api_hash');

        if (empty($apiId) || empty($apiHash)) {
            throw new RuntimeException('Thiếu TELEGRAM_API_ID hoặc TELEGRAM_API_HASH trong file .env.');
        }

        $sessionFile = $this->getSessionFile($account);
        if (isset($this->clients[$sessionFile])) {
            return $this->clients[$sessionFile];
        }

        $logDir = storage_path('logs');
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }

        $settings = new Settings();
        $settings->getAppInfo()
            ->setApiId((int) $apiId)
            ->setApiHash((string) $apiHash);
        $settings->getLogger()
            ->setType(MadelineProtoLogger::FILE_LOGGER)
            ->setExtra($logDir . DIRECTORY_SEPARATOR . 'madelineproto.log')
            ->setLevel((bool) config('app.debug', false) ? MadelineProtoLogger::VERBOSE : MadelineProtoLogger::NOTICE)
            ->setMaxSize(25 * 1024 * 1024);
        $settings->getFiles()->setSandboxDownloads(true);

        return $this->clients[$sessionFile] = new MadelineProtoApi($sessionFile, $settings);
    }

    private function bootstrapMadeline(): void
    {
        $autoload = base_path('vendor/autoload.php');

        if (is_file($autoload)) {
            require_once $autoload;
        }

        if (!class_exists(MadelineProtoApi::class)) {
            throw new RuntimeException('Chưa cài dependency Telegram. Hãy chạy `composer install` trước.');
        }
    }

    private function parseMode(string $parseMode): ParseMode
    {
        return match (strtoupper($parseMode)) {
            'HTML' => ParseMode::HTML,
            'MARKDOWN' => ParseMode::MARKDOWN,
            default => ParseMode::TEXT,
        };
    }

    private function requiresRichMessage(string $message, string $parseMode): bool
    {
        return strtoupper(trim($parseMode)) === 'HTML'
            && preg_match('/<\s*table(?:\s|>)/i', $message) === 1;
    }

    private function normalizeUsername(mixed $value): ?string
    {
        $username = ltrim(trim((string) $value), '@');
        return $username !== '' ? $username : null;
    }

    private function normalizeInviteLink(mixed $value): ?string
    {
        $link = trim((string) $value);
        return $link !== '' ? $link : null;
    }

    private function permissionFromChat(array $chat, string $type): array
    {
        if ((bool) ($chat['left'] ?? false)) {
            return $this->permissionResult(false, 'account_left', 'Account đã rời khỏi cuộc trò chuyện này.');
        }
        if ((bool) ($chat['deactivated'] ?? false)) {
            return $this->permissionResult(false, 'unavailable', 'Nhóm hoặc kênh này đã ngừng hoạt động.');
        }

        $creator = (bool) ($chat['creator'] ?? false);
        $adminRights = is_array($chat['admin_rights'] ?? null) ? $chat['admin_rights'] : [];
        $bannedRights = is_array($chat['banned_rights'] ?? null) ? $chat['banned_rights'] : [];
        $defaultBannedRights = is_array($chat['default_banned_rights'] ?? null) ? $chat['default_banned_rights'] : [];

        if ((bool) ($bannedRights['send_messages'] ?? false)) {
            $until = (int) ($bannedRights['until_date'] ?? 0);
            return $this->permissionResult(
                false,
                $until > time() ? 'temporarily_restricted' : 'permission_denied',
                $until > time() ? 'Telegram đang giới hạn quyền gửi của account tới thời điểm đã ghi nhận.' : 'Account không có quyền gửi tin nhắn.',
                $until > time() ? gmdate('Y-m-d H:i:s', $until) : null
            );
        }

        if ((bool) ($chat['broadcast'] ?? false) || $type === MadelineProtoApi::PEER_TYPE_CHANNEL) {
            $canPost = $creator || (bool) ($adminRights['post_messages'] ?? false);
            return $this->permissionResult(
                $canPost,
                $canPost ? 'allowed' : 'permission_denied',
                $canPost ? null : 'Account cần quyền đăng bài của quản trị viên trên kênh.'
            );
        }

        $isAdmin = $creator || $adminRights !== [];
        if ((bool) ($defaultBannedRights['send_messages'] ?? false) && !$isAdmin) {
            return $this->permissionResult(false, 'permission_denied', 'Nhóm đang chặn thành viên thường gửi tin nhắn.');
        }

        return $this->permissionResult(true, 'allowed', null);
    }

    private function permissionFromException(\Throwable $exception): array
    {
        $message = strtoupper($exception->getMessage());
        if (str_contains($message, 'TOPIC_CLOSED')) {
            return $this->permissionResult(false, 'topic_closed', 'Topic này đang đóng trên Telegram.');
        }
        if (str_contains($message, 'CHAT_WRITE_FORBIDDEN') || str_contains($message, 'USER_BANNED_IN_CHANNEL')) {
            return $this->permissionResult(false, 'permission_denied', 'Telegram từ chối quyền đăng của account vào đích này.');
        }
        if (str_contains($message, 'CHANNEL_PRIVATE') || str_contains($message, 'PEER_ID_INVALID')) {
            return $this->permissionResult(false, 'unavailable', 'Không còn truy cập được nhóm, kênh hoặc topic này.');
        }

        return $this->permissionResult(false, 'unknown', 'Chưa kiểm tra được quyền đăng: ' . $exception->getMessage());
    }

    private function permissionResult(bool $canPost, string $status, ?string $reason, ?string $restrictedUntil = null): array
    {
        return [
            'can_post' => $canPost,
            'status' => $status,
            'reason' => $reason,
            'restricted_until' => $restrictedUntil,
            'telegram_type' => null,
            'username' => null,
            'member_count' => null,
        ];
    }

    private function decorateInboxMessages(object $api, array $result): array
    {
        foreach ($result['messages'] ?? [] as $index => $message) {
            if (!is_array($message)) {
                continue;
            }

            if (isset($message['peer_id'])) {
                try {
                    $result['messages'][$index]['_peer_identifier'] = (string) $api->getId($message['peer_id']);
                } catch (\Throwable) {
                    $result['messages'][$index]['_peer_identifier'] = '';
                }
            }

            if (!isset($message['media']) || !is_array($message['media'])) {
                continue;
            }

            try {
                $result['messages'][$index]['_media_bot_api'] = $api->MTProtoToBotAPI($message['media']);
            } catch (\Throwable) {
                $result['messages'][$index]['_media_bot_api'] = [];
            }
        }

        return $result;
    }

    private function inboxPeerIdentifier(mixed $peer): string
    {
        if (is_int($peer) || is_string($peer)) {
            $identifier = trim((string) $peer);
            return $identifier !== '0' ? $identifier : '';
        }
        if (!is_array($peer)) {
            return '';
        }

        $constructor = strtolower((string) ($peer['_'] ?? ''));
        if (str_contains($constructor, 'user')) {
            return (string) ($peer['user_id'] ?? $peer['id'] ?? '');
        }
        if (str_contains($constructor, 'channel')) {
            $id = $peer['channel_id'] ?? $peer['id'] ?? null;
            return $id !== null ? '-100' . ltrim((string) $id, '-') : '';
        }
        if (str_contains($constructor, 'chat')) {
            $id = $peer['chat_id'] ?? $peer['id'] ?? null;
            return $id !== null ? '-' . ltrim((string) $id, '-') : '';
        }

        return '';
    }
}
