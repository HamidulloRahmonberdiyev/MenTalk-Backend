<?php

declare(strict_types=1);

namespace App\Modules\Conversation\Http\Controllers;

use App\Modules\Conversation\Actions\OpenLiveSession;
use App\Modules\Conversation\Actions\StartConversation;
use App\Modules\Conversation\Enums\ConversationMode;
use App\Modules\Conversation\Http\Requests\StartConversationRequest;
use App\Modules\Conversation\Http\Resources\TurnResource;
use App\Shared\Http\Controller;
use Illuminate\Http\JsonResponse;

final class StartConversationController extends Controller
{
    /**
     * `mode` says how the conversation runs. "live": the answer carries `live`, everything the app needs
     * to open the Gemini Live call. "classic" (also when Live is on but could not be set up this time):
     * the app streams the first line as usual.
     */
    public function __invoke(StartConversationRequest $request, StartConversation $start, OpenLiveSession $openLive): JsonResponse
    {
        [$conversation, $turn] = $start(
            $request->user(),
            $request->string('scenario_id')->toString(),
            $request->targetLanguage(),
            $request->boolean('defer_opening'),
            $request->voiceId(),
        );

        $live = $request->wantsLive() ? $openLive($conversation) : null;

        if ($live !== null) {
            $conversation->update(['mode' => ConversationMode::Live]);
        }

        return response()->json([
            'data' => [
                'conversation_id' => $conversation->id,
                'target_language' => $conversation->target_language,
                'mode' => $conversation->mode->value,
            ] + ($live === null ? [] : ['live' => $live]) + ($turn ? (new TurnResource($turn))->resolve() : []),
        ], 201);
    }
}
