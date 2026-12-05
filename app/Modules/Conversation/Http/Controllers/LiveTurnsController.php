<?php

declare(strict_types=1);

namespace App\Modules\Conversation\Http\Controllers;

use App\Modules\Conversation\Actions\RecordLiveTurns;
use App\Modules\Conversation\Http\Requests\LiveTurnsRequest;
use App\Modules\Conversation\Models\Conversation;
use App\Shared\Http\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Stores what was said in a Live call (see {@see RecordLiveTurns}). */
final class LiveTurnsController extends Controller
{
    public function __invoke(LiveTurnsRequest $request, Conversation $conversation, RecordLiveTurns $record): JsonResponse
    {
        Gate::authorize('update', $conversation);

        return response()->json(['data' => ['stored' => $record($conversation, $request->exchanges())]]);
    }
}
