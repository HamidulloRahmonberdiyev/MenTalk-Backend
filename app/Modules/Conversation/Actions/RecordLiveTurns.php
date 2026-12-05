<?php

declare(strict_types=1);

namespace App\Modules\Conversation\Actions;

use App\Modules\Conversation\Enums\TurnRole;
use App\Modules\Conversation\Models\Conversation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Keeps what was said in a Gemini Live call, as the app heard it in Google's transcriptions: hints,
 * the history and the final evaluation then work exactly as for a classic conversation.
 *
 * An exchange is what the learner said and the tutor's answer to it (either may be missing: the opening
 * has no learner line, and a learner can talk over a tutor who never got a word out). The app sends
 * each exchange with its own id, and sends it again until it gets an answer, so a repeated one is
 * recognised by that id and stored once.
 */
final readonly class RecordLiveTurns
{
    /**
     * @param  list<array{client_id: string, learner?: string|null, tutor?: string|null}>  $exchanges  in the order they happened
     * @return int how many exchanges were new
     */
    public function __invoke(Conversation $conversation, array $exchanges): int
    {
        return Cache::lock("live-turns:{$conversation->id}", 10)->block(5, function () use ($conversation, $exchanges): int {
            $stored = 0;

            foreach ($exchanges as $exchange) {
                $stored += $this->store($conversation, $exchange) ? 1 : 0;
            }

            return $stored;
        });
    }

    /** @param  array{client_id: string, learner?: string|null, tutor?: string|null}  $exchange */
    private function store(Conversation $conversation, array $exchange): bool
    {
        $id = $exchange['client_id'];
        $learner = trim((string) ($exchange['learner'] ?? ''));
        $tutor = trim((string) ($exchange['tutor'] ?? ''));

        if (($learner === '' && $tutor === '') || $conversation->turns()->where('client_id', $id)->exists()) {
            return false;
        }

        try {
            DB::transaction(function () use ($conversation, $id, $learner, $tutor): void {
                if ($learner !== '') {
                    // The id goes on the exchange's last line, the one a repeat is checked against.
                    $conversation->turns()->create(['role' => TurnRole::Learner, 'client_id' => $tutor === '' ? $id : null, 'text' => $learner]);
                    $conversation->increment('learner_turns');
                }

                if ($tutor !== '') {
                    $conversation->turns()->create(['role' => TurnRole::Tutor, 'client_id' => $id, 'text' => $tutor]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }
}
