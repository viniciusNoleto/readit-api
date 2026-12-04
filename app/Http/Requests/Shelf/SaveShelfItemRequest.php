<?php

namespace App\Http\Requests\Shelf;

use App\Enum\Reading\ShelfStatusEnum;
use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;

/**
 * Põe o livro numa prateleira da estante: `reading`, `want_to_read` ou `read` (tira das outras).
 */
class SaveShelfItemRequest extends BaseRequest {

    /**
     * @return array<string, mixed>
     */
    public function rules(): array {
        return [
            'status' => ['required', Rule::enum(ShelfStatusEnum::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array {
        return [
            'status.*' => 'messages.shelves.invalid_status',
        ];
    }
}
