<?php

namespace App\Http\Requests\ReadingLog;

use App\Http\Requests\BaseRequest;

/**
 * Nova entrada do diário: livro, dia (data local do leitor, até amanhã em UTC para cobrir os fusos) e
 * páginas e/ou minutos. Pelo menos um dos dois.
 */
class CreateReadingLogRequest extends BaseRequest {

    /**
     * @return array<string, mixed>
     */
    public function rules(): array {
        return [
            'book_id' => 'required|integer|min:1',
            'read_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:' . now()->addDay()->toDateString()],
            'pages' => 'nullable|integer|min:1|max:2000|required_without:minutes',
            'minutes' => 'nullable|integer|min:1|max:1440|required_without:pages',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array {
        return [
            'book_id.*' => 'messages.books.not_found',
            'read_on.*' => 'messages.reading_logs.invalid_day',
            'pages.required_without' => 'messages.reading_logs.amount_required',
            'minutes.required_without' => 'messages.reading_logs.amount_required',
            'pages.*' => 'messages.reading_logs.invalid_pages',
            'minutes.*' => 'messages.reading_logs.invalid_minutes',
        ];
    }
}
