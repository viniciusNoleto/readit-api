<?php

namespace App\Http\Requests\Review;

use App\Http\Requests\BaseRequest;

/**
 * Criação e edição (PUT) de avaliação: nota inteira de 1 a 5 e texto opcional.
 */
class SaveReviewRequest extends BaseRequest {

    /**
     * @return array<string, mixed>
     */
    public function rules(): array {
        return [
            'rating' => 'required|integer|min:1|max:5',
            'body' => 'nullable|string|max:5000',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array {
        return [
            'rating.*' => 'messages.reviews.invalid_rating',
            'body.*' => 'messages.reviews.body_too_long',
        ];
    }
}
