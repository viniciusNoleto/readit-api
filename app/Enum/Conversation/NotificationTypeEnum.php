<?php

namespace App\Enum\Conversation;

/**
 * Por que o usuário foi notificado de um comentário novo. Os valores estão também no `CHECK` da tabela
 * `notifications` (migration): enum novo pede migration nova.
 */
enum NotificationTypeEnum: string {
    /** Responderam direto ao seu tópico (o comentário é filho da raiz). */
    case TOPIC_REPLY = 'topic_reply';
    /** Responderam ao seu comentário (o comentário novo é filho dele). */
    case COMMENT_REPLY = 'comment_reply';
    /** Comentaram no mesmo nível de um comentário seu (mesmo pai). */
    case SIBLING_COMMENT = 'sibling_comment';
}
