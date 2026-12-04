<?php

namespace App\Http\Requests\Auth;

use App\Http\Requests\BaseRequest;

class RegisterRequest extends BaseRequest {

    /**
     * @return array<string, mixed>
     */
    public function rules(): array {
        return [
            'name' => 'required|string|max:150',
            'email' => 'required|string|email|max:255',
            'password' => 'required|string|min:8|max:255',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array {
        return [
            '*.required' => 'messages.auth.required_fields',
            '*.string' => 'messages.auth.required_fields',
            'name.max' => 'messages.auth.name_too_long',
            'email.email' => 'messages.auth.invalid_email',
            'email.max' => 'messages.auth.invalid_email',
            'password.min' => 'messages.auth.password_too_short',
            'password.max' => 'messages.auth.password_too_long',
        ];
    }
}
