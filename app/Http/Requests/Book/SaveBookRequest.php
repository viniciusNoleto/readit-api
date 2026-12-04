<?php

namespace App\Http\Requests\Book;

use App\Http\Requests\BaseRequest;

/**
 * Criação e edição (PUT, substitui tudo) de livro.
 */
class SaveBookRequest extends BaseRequest {

    /**
     * ISBN-10 ou ISBN-13, com ou sem hífens/espaços entre os dígitos (o DTO guarda só os dígitos).
     */
    public const ISBN_PATTERN = '/^(?:(?:[0-9][- ]?){9}[0-9Xx]|(?:[0-9][- ]?){12}[0-9])$/';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array {
        return [
            'title' => 'required|string|max:255',
            'author' => 'required|string|max:255',
            'isbn' => ['nullable', 'string', 'regex:' . self::ISBN_PATTERN],
            'description' => 'nullable|string|max:5000',
            'published_year' => 'nullable|integer|min:1|max:2100',
            'cover_url' => 'nullable|string|url:http,https|max:2048',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array {
        return [
            'title.max' => 'messages.books.title_too_long',
            'author.max' => 'messages.books.author_too_long',
            'title.*' => 'messages.books.required_fields',
            'author.*' => 'messages.books.required_fields',
            'isbn.*' => 'messages.books.invalid_isbn',
            'description.*' => 'messages.books.description_too_long',
            'published_year.*' => 'messages.books.invalid_year',
            'cover_url.*' => 'messages.books.invalid_cover_url',
        ];
    }

    /**
     * Título ou autor só de espaços também é vazio (o DTO apara).
     *
     * @return void
     */
    protected function prepareForValidation(): void {
        foreach (['title', 'author'] as $field) {
            if (is_string($this->input($field)) && trim($this->input($field)) === '') {
                $this->merge([$field => null]);
            }
        }
    }
}
