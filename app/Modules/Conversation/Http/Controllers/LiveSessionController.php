<?php

declare(strict_types=1);

namespace App\Modules\Conversation\Http\Controllers;

use App\Modules\Conversation\Actions\OpenLiveSession;
use App\Modules\Conversation\Models\Conversation;
use App\Shared\Http\Controller;
use App\Shared\Http\Problem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A new token for a Live call already under way, when its connection dropped or its token ran out.
 * `resumable`: the app holds Google's resumption handle, so the call goes on where it was. A 503 means
 * Live is not available now; the app carries on with the classic chat in the same conversation.
 */
final class LiveSessionController extends Controller
{
    public function __invoke(Request $request, Conversation $conversation, OpenLiveSession $open): JsonResponse
    {
        Gate::authorize('update', $conversation);
        $request->validate(['resumable' => ['sometimes', 'boolean']]);

        $session = $open($conversation, $request->boolean('resumable'));

        return $session === null
            ? Problem::make(503, 'live_unavailable')
            : response()->json(['data' => $session]);
    }
}
