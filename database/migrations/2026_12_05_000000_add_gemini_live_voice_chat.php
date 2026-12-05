<?php

declare(strict_types=1);

use App\Modules\Ai\Services\PromptStore;
use App\Modules\Conversation\Models\LiveSettings;
use Database\Seeders\PromptSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The voice chat can run on the Gemini Live API: the app talks to Gemini over a WebSocket, audio in and
 * out as it is spoken, and the server only hands out short-lived tokens and stores the transcript.
 * Admins switch it on in the panel; until then every conversation stays on the classic turn-by-turn chat.
 *
 * Deploys run migrations but not seeders, so the settings row and the Live prompts are written here.
 * A prompt an admin already has is never overwritten.
 */
return new class extends Migration
{
    private const PROMPTS = [
        'tutor.live' => PromptSeeder::TUTOR_LIVE,
        'turn.live_opening' => PromptSeeder::TURN_LIVE_OPENING,
        'turn.live_resume' => PromptSeeder::TURN_LIVE_RESUME,
    ];

    public function up(): void
    {
        Schema::create('live_settings', function (Blueprint $t) {
            $t->id();
            $t->boolean('enabled')->default(false);
            // Gemini's Live model code, e.g. "gemini-4-live". Kept here because the names change often.
            $t->string('model', 80)->default('gemini-4-live');
            // How long one token lets a call run before the app asks for a new one.
            $t->unsignedSmallInteger('session_minutes')->default(15);
            // Tokens one learner may get per day (a new call or a reconnect each take one).
            $t->unsignedSmallInteger('daily_sessions')->default(30);
            // Gemini's voice activity detection: how eagerly it decides the learner started and stopped talking.
            $t->string('start_sensitivity', 8)->default('high');
            $t->string('end_sensitivity', 8)->default('low');
            $t->unsignedSmallInteger('silence_ms')->default(800);
            $t->timestamps();
        });

        DB::table('live_settings')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);

        Schema::table('conversations', function (Blueprint $t) {
            // "classic": turn by turn through this server; "live": a Gemini Live call.
            $t->string('mode', 8)->default('classic')->after('voice');
        });

        foreach (self::PROMPTS as $key => $body) {
            DB::table('ai_prompts')->insertOrIgnore(['key' => $key, 'body' => $body, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        Cache::forget(PromptStore::CACHE_KEY);
        Cache::forget(LiveSettings::CACHE_KEY);
    }

    public function down(): void
    {
        DB::table('ai_prompts')->whereIn('key', array_keys(self::PROMPTS))->delete();

        Schema::table('conversations', function (Blueprint $t) {
            $t->dropColumn('mode');
        });

        Schema::dropIfExists('live_settings');

        Cache::forget(PromptStore::CACHE_KEY);
        Cache::forget(LiveSettings::CACHE_KEY);
    }
};
