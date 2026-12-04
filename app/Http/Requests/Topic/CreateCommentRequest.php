<?php

namespace App\Http\Requests\Topic;

use App\Http\Requests\BaseRequest;

/**
 * Comentário novo num tópico: `parent_id` é o nó respondido (outro comentário do mesmo tópico); sem ele,
 * ou com o id do próprio tópico, o comentário responde a raiz.
 */
class CreateCommentRequest extends BaseRequest {

    /**
     * @return array<string, mixed>
     */
    public function rules(): array {
        return [
            'parent_id' => 'nullable|string|uuid',
            'body' => 'required|string|max:5000',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array {
        return [
            'parent_id.*' => 'messages.comments.parent_not_found',
            'body.max' => 'messages.comments.body_too_long',
            'body.*' => 'messages.comments.body_required',
        ];
    }

    /**
     * Texto só de espaços também é vazio (o DTO apara).
     *
     * @return void
     */
    protected function prepareForValidation(): void {
        if (is_string($this->input('body')) && trim($this->input('body')) === '') {
            $this->merge(['body' => null]);
        }
    }
}
