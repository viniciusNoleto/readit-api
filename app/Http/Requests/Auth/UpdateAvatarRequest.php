<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\BaseRequest;

class UpdateAvatarRequest extends BaseRequest {

    /**
     * Uma imagem de até 5 MB (o app já manda um JPEG quadrado de 512px; o limite é para quem chama a API direto).
     *
     * @return array<string, mixed>
     */
    public function rules(): array {
        return [
            'avatar' => 'required|file|image|mimes:jpeg,png,webp|max:5120|dimensions:max_width=4096,max_height=4096',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array {
        return [
            'avatar.required' => 'messages.auth.avatar_required',
            'avatar.file' => 'messages.auth.avatar_required',
            'avatar.image' => 'messages.auth.avatar_invalid',
            'avatar.mimes' => 'messages.auth.avatar_invalid',
            'avatar.dimensions' => 'messages.auth.avatar_invalid',
            'avatar.max' => 'messages.auth.avatar_too_large',
        ];
    }
}
