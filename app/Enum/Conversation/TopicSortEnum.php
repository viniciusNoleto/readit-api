<?php

namespace App\Enum\Conversation;

/**
 * Ordenações da listagem de tópicos (`?sort=`). Valor inválido → padrão (`activity`).
 */
enum TopicSortEnum: string {
    /** Última atividade (tópico criado ou comentário novo) primeiro. */
    case ACTIVITY = 'activity';
    /** Criados mais recentemente primeiro. */
    case RECENT = 'recent';
    /** Mais pessoas diferentes comentando nos últimos 7 dias primeiro; empate: última atividade. */
    case POPULAR = 'popular';
}
