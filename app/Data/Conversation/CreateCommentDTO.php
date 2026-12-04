<?php

namespace App\Data\Conversation;

use App\Http\Requests\Topic\CreateCommentRequest;
use Spatie\LaravelData\Data;

class CreateCommentDTO extends Data {

    /**
     * @param string|null $parent_id nó respondido: `null` (ou o id do próprio tópico) responde a raiz
     * @param string $body
     */
    public function __construct(
        public ?string $parent_id,
        public string  $body,
    ) {
    }

    /**
     * @param CreateCommentRequest $request
     * @return CreateCommentDTO
     */
    public static function fromRequest(CreateCommentRequest $request): CreateCommentDTO {
        $parent_id = $request->validated('parent_id');

        return new self(
            parent_id: is_string($parent_id) ? strtolower($parent_id) : null,
            body: trim($request->validated('body')),
        );
    }
}
