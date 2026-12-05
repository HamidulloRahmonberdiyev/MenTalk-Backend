<?php

declare(strict_types=1);

namespace App\Modules\Conversation\Actions;

use App\Modules\Ai\Services\GeminiLiveTokens;
use App\Modules\Ai\Services\PromptRenderer;
use App\Modules\Conversation\Enums\ConversationMode;
use App\Modules\Conversation\Enums\TurnRole;
use App\Modules\Conversation\Models\Conversation;
use App\Modules\Conversation\Models\LiveSettings;
use App\Modules\Conversation\Models\Turn;
use App\Modules\Conversation\Services\PromptBuilder;
use App\Modules\Conversation\Services\TutorPersona;
use App\Shared\Http\Middleware\DailyQuota;
use Throwable;

/**
 * Lets the app open (or reopen) a Gemini Live call for a conversation: a one-call token with the whole
 * setup locked into it, and the same setup for the app to send, plus what the app should say for the
 * learner so the tutor speaks first.
 *
 * - A new call gets the opening line (`turn.live_opening`).
 * - A call the app resumes with Google's resumption handle (`$resumable`) needs nothing more: Google
 *   still has the conversation.
 * - A call that could not be resumed starts over with the conversation so far in the tutor's
 *   instructions, and picks it up where it stopped (`turn.live_resume`).
 */
final readonly class OpenLiveSession
{
    /** Calls a learner may start a day (the admins' `daily_sessions`). */
    public const QUOTA = 'live_sessions';

    /**
     * New tokens for a call already under way (its connection dropped, or its token ran out), counted
     * per conversation and day instead of against the learner's calls: a long call needs a few.
     */
    public const RECONNECT_QUOTA = 'live_reconnects';

    private const RECONNECTS_PER_CALL = 20;

    /** How much of the conversation a call that could not be resumed is told about. */
    private const HISTORY_TURNS = 24;

    public function __construct(
        private GeminiLiveTokens $tokens,
        private PromptBuilder $prompts,
        private PromptRenderer $renderer,
        private TutorPersona $persona,
    ) {}

    /**
     * Null when Live is switched off, today's calls are used up, or Gemini would not issue a token: the
     * conversation then goes on the classic way.
     *
     * @return array{token: string, url: string, expires_at: string, setup: array<string, mixed>, opening: string|null}|null
     */
    public function __invoke(Conversation $conversation, bool $resumable = false): ?array
    {
        $settings = LiveSettings::current();

        if (! $settings->enabled || ! $this->allowed($conversation, $settings)) {
            return null;
        }

        try {
            $conversation->loadMissing(['scenario', 'user.profile']);
            $language = $this->persona->language($conversation);
            $continues = ! $resumable && $conversation->turns()->exists();

            $system = $this->prompts->liveSystem($conversation, $language);
            if ($continues) {
                $system .= "\n\n".$this->soFar($conversation);
            }

            $setup = $this->setup($conversation, $settings, $system);
            $now = now();
            $expiresAt = $now->copy()->addMinutes(max(1, $settings->session_minutes));
            $token = $this->tokens->create($setup, $expiresAt, $now->copy()->addMinute());

            return [
                'token' => $token,
                'url' => (string) config('ai.live_url'),
                'expires_at' => $expiresAt->toIso8601ZuluString(),
                'setup' => $setup,
                'opening' => $resumable ? null : $this->renderer->render($continues ? 'turn.live_resume' : 'turn.live_opening', $language),
            ];
        } catch (Throwable $e) {
            // Never a dead end: the app falls back to the classic chat.
            report($e);

            return null;
        }
    }

    /** A conversation already on a call is reconnecting; any other is starting one. */
    private function allowed(Conversation $conversation, LiveSettings $settings): bool
    {
        return $conversation->mode === ConversationMode::Live
            ? DailyQuota::consume(self::RECONNECT_QUOTA, (string) $conversation->id, self::RECONNECTS_PER_CALL)
            : DailyQuota::consume(self::QUOTA, (string) $conversation->user_id, $settings->daily_sessions);
    }

    /**
     * A `BidiGenerateContentSetup`. Empty objects stay objects (`{}` in JSON): Google rejects `[]` there.
     *
     * @return array<string, mixed>
     */
    private function setup(Conversation $conversation, LiveSettings $settings, string $system): array
    {
        return [
            'model' => 'models/'.$settings->model,
            'generationConfig' => [
                'responseModalities' => ['AUDIO'],
                'speechConfig' => [
                    // The voice the learner picked: every line of this conversation, and every call of it, sounds the same.
                    'voiceConfig' => ['prebuiltVoiceConfig' => ['voiceName' => $this->persona->voice($conversation)]],
                    'languageCode' => $conversation->target_language,
                ],
            ],
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'realtimeInputConfig' => [
                'automaticActivityDetection' => [
                    'startOfSpeechSensitivity' => 'START_SENSITIVITY_'.strtoupper($settings->start_sensitivity),
                    'endOfSpeechSensitivity' => 'END_SENSITIVITY_'.strtoupper($settings->end_sensitivity),
                    'silenceDurationMs' => $settings->silence_ms,
                ],
                // The learner can talk over the tutor, who stops at once (barge-in).
                'activityHandling' => 'START_OF_ACTIVITY_INTERRUPTS',
            ],
            // What both said, as text: subtitles in the app, and the transcript this server keeps.
            'inputAudioTranscription' => (object) [],
            'outputAudioTranscription' => (object) [],
            // Audio fills the context fast (~25 tokens a second); without this a call ends after 15 minutes.
            'contextWindowCompression' => ['slidingWindow' => (object) []],
        ];
    }

    /** The conversation so far, for a call that starts over after Google could not resume it. */
    private function soFar(Conversation $conversation): string
    {
        $lines = $conversation->turns()
            ->latest('id')->limit(self::HISTORY_TURNS)->get(['id', 'role', 'text'])
            ->reverse()
            ->map(fn (Turn $turn) => ($turn->role === TurnRole::Tutor ? 'You' : 'Learner').': '.$turn->text)
            ->implode("\n");

        return "THE CONVERSATION SO FAR (the call was reconnected: continue it, do not start over)\n{$lines}";
    }
}
