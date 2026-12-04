<?php

namespace App\Http\Requests\Topic;

use App\Http\Requests\BaseRequest;

/**
 * Tópico novo: título, texto de abertura e, opcionalmente, o livro de que ele trata. A existência do livro
 * é conferida na Action (o livro mora no Postgres e o tópico no Neo4j: não há FK entre os dois).
 */
class CreateTopicRequest extends BaseRequest {

    /**
     * @return array<string, mixed>
     */
    public function rules(): array {
        return [
            'title' => 'required|string|max:200',
            'body' => 'required|string|max:10000',
            'book_id' => 'nullable|integer|min:1',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array {
        return [
            'title.max' => 'messages.topics.title_too_long',
            'body.max' => 'messages.topics.body_too_long',
            'title.*' => 'messages.topics.required_fields',
            'body.*' => 'messages.topics.required_fields',
            'book_id.*' => 'messages.topics.book_not_found',
        ];
    }

    /**
     * Texto só de espaços também é vazio (o DTO apara).
     *
     * @return void
     */
    protected function prepareForValidation(): void {
        foreach (['title', 'body'] as $field) {
            if (is_string($this->input($field)) && trim($this->input($field)) === '') {
                $this->merge([$field => null]);
            }
        }
    }
}
