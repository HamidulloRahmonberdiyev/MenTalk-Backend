<?php

declare(strict_types=1);

namespace App\Modules\Conversation\Enums;

enum ConversationMode: string
{
    /** Turn by turn through this server: recorded answer in, written and voiced reply out. */
    case Classic = 'classic';
    /** A Gemini Live call the app holds itself; this server only issues its tokens and keeps the transcript. */
    case Live = 'live';
}
