<?php

namespace App\Enum\Reading;

/**
 * Prateleira de um livro na estante do leitor: um livro fica numa só por vez.
 */
enum ShelfStatusEnum: string {
    case READING = 'reading';
    case WANT_TO_READ = 'want_to_read';
    case READ = 'read';
}
