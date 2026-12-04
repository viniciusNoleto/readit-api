<?php

namespace App\Http\Requests\BookNote;

use App\Http\Requests\BaseRequest;

/**
 * O texto inteiro das anotações do leitor sobre o livro (até 20000 caracteres). Vazio ou só espaços apaga.
 */
class SaveBookNoteRequest extends BaseRequest {

    protected function prepareForValidation(): void {
        $body = $this->input('body');

        if (is_string($body) && trim($body) === '') {
            $this->merge(['body' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array {
        return [
            'body' => 'present|nullable|string|max:20000',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array {
        return [
            'body.*' => 'messages.book_notes.invalid_body',
        ];
    }
}
