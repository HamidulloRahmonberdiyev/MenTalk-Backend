<?php

declare(strict_types=1);

namespace App\Modules\Conversation\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class LiveTurnsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // The exchanges of a Live call not stored yet, oldest first; the app sends them in small batches.
            'turns' => ['required', 'array', 'min:1', 'max:20'],
            'turns.*.client_id' => ['required', 'string', 'max:40', 'distinct'],
            'turns.*.learner' => ['nullable', 'string', 'max:4000'],
            'turns.*.tutor' => ['nullable', 'string', 'max:4000'],
        ];
    }

    /** @return list<array{client_id: string, learner?: string|null, tutor?: string|null}> */
    public function exchanges(): array
    {
        return array_values($this->validated('turns'));
    }
}
