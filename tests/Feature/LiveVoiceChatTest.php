<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Account\Models\LearnerProfile;
use App\Modules\Account\Models\User;
use App\Modules\Ai\Contracts\AiClient;
use App\Modules\Ai\Services\GeminiTransport;
use App\Modules\Ai\Services\KeyPool;
use App\Modules\Conversation\Enums\ConversationMode;
use App\Modules\Conversation\Enums\TurnRole;
use App\Modules\Conversation\Events\LearnerMadeMistakes;
use App\Modules\Conversation\Filament\Pages\LiveVoiceChat;
use App\Modules\Conversation\Models\Conversation;
use App\Modules\Conversation\Models\LiveSettings;
use App\Modules\Conversation\Models\TutorVoice;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Fakes\FakeAiClient;
use Tests\TestCase;

final class LiveVoiceChatTest extends TestCase
{
    use RefreshDatabase;

    /** Requests this server sent to Google. */
    private array $sent = [];

    private MockHandler $google;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->google = new MockHandler;
        $stack = HandlerStack::create($this->google);
        $stack->push(Middleware::history($this->sent));
        $this->app->instance(GeminiTransport::class, new GeminiTransport(new KeyPool(['k1'], 30), ['base_url' => 'https://ai.test/v1beta', 'timeout' => 25], $stack));

        $this->user = User::factory()->create();
        LearnerProfile::factory()->create(['user_id' => $this->user->id, 'target_language' => 'ru']);
    }

    private function enableLive(array $settings = []): void
    {
        LiveSettings::query()->findOrFail(1)->update(['enabled' => true] + $settings);
    }

    private function token(string $name = 'auth_tokens/abc'): void
    {
        $this->google->append(new Response(200, ['Content-Type' => 'application/json'], json_encode(['name' => $name])));
    }

    /** @return array<string, mixed> what was asked of Google's token service */
    private function tokenRequest(int $index = 0): array
    {
        return json_decode((string) $this->sent[$index]['request']->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function start(array $body = ['live' => true]): array
    {
        return $this->actingAs($this->user)
            ->postJson('/api/v1/conversations', ['scenario_id' => 'cafe', 'defer_opening' => true] + $body)
            ->assertCreated()
            ->json('data');
    }

    public function test_live_switched_off_keeps_every_conversation_classic(): void
    {
        $data = $this->start();

        $this->assertSame('classic', $data['mode']);
        $this->assertArrayNotHasKey('live', $data);
        $this->assertSame([], $this->sent);
    }

    public function test_an_app_that_can_hold_a_call_gets_a_locked_token_and_its_setup(): void
    {
        $this->enableLive(['model' => 'gemini-4-live', 'silence_ms' => 900]);
        $this->token();
        $voice = TutorVoice::query()->where('voice', 'Achird')->firstOrFail();

        $data = $this->start(['live' => true, 'voice' => $voice->id]);

        $this->assertSame('live', $data['mode']);
        $this->assertSame(ConversationMode::Live, Conversation::query()->findOrFail($data['conversation_id'])->mode);
        $this->assertSame('auth_tokens/abc', $data['live']['token']);
        $this->assertStringContainsString('BidiGenerateContentConstrained', $data['live']['url']);
        $this->assertNotEmpty($data['live']['opening']);

        $setup = $data['live']['setup'];
        $this->assertSame('models/gemini-4-live', $setup['model']);
        $this->assertSame(['AUDIO'], $setup['generationConfig']['responseModalities']);
        $this->assertSame('Achird', $setup['generationConfig']['speechConfig']['voiceConfig']['prebuiltVoiceConfig']['voiceName']);
        $this->assertSame('ru', $setup['generationConfig']['speechConfig']['languageCode']);
        $this->assertSame(900, $setup['realtimeInputConfig']['automaticActivityDetection']['silenceDurationMs']);
        $this->assertStringContainsString('LIVE VOICE CALL', $setup['systemInstruction']['parts'][0]['text']);
        $this->assertStringContainsString('masculine', $setup['systemInstruction']['parts'][0]['text']);

        // Empty settings objects must reach Google (and the app) as JSON objects, not arrays.
        $raw = (string) $this->sent[0]['request']->getBody();
        $this->assertStringContainsString('"inputAudioTranscription":{}', $raw);
        $this->assertStringContainsString('"slidingWindow":{}', $raw);

        $request = $this->tokenRequest();
        $this->assertStringEndsWith('/v1beta/auth_tokens', $this->sent[0]['request']->getUri()->getPath());
        $this->assertSame(1, $request['uses']);
        $this->assertSame($setup['systemInstruction'], $request['bidiGenerateContentSetup']['systemInstruction']);
        $this->assertArrayNotHasKey('sessionResumption', $request['bidiGenerateContentSetup']);
        $this->assertStringContainsString('generationConfig.speechConfig', $request['fieldMask']);
        $this->assertStringContainsString('systemInstruction.parts', $request['fieldMask']);
        $this->assertStringNotContainsString('sessionResumption', $request['fieldMask']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $request['expireTime']);
    }

    public function test_older_apps_stay_classic_even_with_live_switched_on(): void
    {
        $this->enableLive();

        $this->assertSame('classic', $this->start([])['mode']);
        $this->assertSame([], $this->sent);
    }

    public function test_a_refused_token_falls_back_to_the_classic_chat(): void
    {
        $this->enableLive(['model' => 'no-such-model']);
        $this->google->append(new Response(400, [], '{"error":{"message":"bad model"}}'));

        $data = $this->start();

        $this->assertSame('classic', $data['mode']);
        $this->assertArrayNotHasKey('live', $data);
        $this->assertSame(ConversationMode::Classic, Conversation::query()->findOrFail($data['conversation_id'])->mode);
    }

    public function test_used_up_calls_fall_back_to_the_classic_chat(): void
    {
        $this->enableLive(['daily_sessions' => 1]);
        $this->token();

        $this->assertSame('live', $this->start()['mode']);
        $this->assertSame('classic', $this->start()['mode']);
        $this->assertCount(1, $this->sent);
    }

    public function test_reconnecting_a_call_does_not_use_up_the_learners_calls(): void
    {
        $this->enableLive(['daily_sessions' => 1]);
        $this->token();
        $this->token('auth_tokens/second');
        $id = $this->start()['conversation_id'];

        $this->actingAs($this->user)->postJson("/api/v1/conversations/{$id}/live", ['resumable' => true])->assertOk();

        $this->assertSame('classic', $this->start()['mode']);
        $this->assertCount(2, $this->sent);
    }

    public function test_a_resumed_call_gets_a_new_token_and_no_opening(): void
    {
        $this->enableLive();
        $this->token();
        $this->token('auth_tokens/second');
        $id = $this->start()['conversation_id'];

        $live = $this->actingAs($this->user)->postJson("/api/v1/conversations/{$id}/live", ['resumable' => true])->assertOk()->json('data');

        $this->assertSame('auth_tokens/second', $live['token']);
        $this->assertNull($live['opening']);
    }

    public function test_a_call_that_starts_over_is_told_the_conversation_so_far(): void
    {
        $this->enableLive();
        $this->token();
        $this->token();
        $id = $this->start()['conversation_id'];
        $this->actingAs($this->user)->postJson("/api/v1/conversations/{$id}/live/turns", ['turns' => [
            ['client_id' => 'a', 'tutor' => 'Здравствуйте! Что будете пить?'],
            ['client_id' => 'b', 'learner' => 'Я хочу чай', 'tutor' => 'Отлично! С сахаром?'],
        ]])->assertOk();

        $live = $this->actingAs($this->user)->postJson("/api/v1/conversations/{$id}/live", ['resumable' => false])->assertOk()->json('data');

        $system = $live['setup']['systemInstruction']['parts'][0]['text'];
        $this->assertStringContainsString("Learner: Я хочу чай\nYou: Отлично! С сахаром?", $system);
        $this->assertStringContainsString('dropped', $live['opening']);
    }

    public function test_no_live_token_is_a_problem_the_app_answers_by_going_classic(): void
    {
        $this->enableLive();
        $this->token();
        $id = $this->start()['conversation_id'];
        LiveSettings::query()->findOrFail(1)->update(['enabled' => false]);

        $this->actingAs($this->user)->postJson("/api/v1/conversations/{$id}/live")->assertStatus(503)->assertJson(['type' => 'live_unavailable']);
    }

    public function test_the_transcript_is_stored_once_however_often_it_is_sent(): void
    {
        $this->enableLive();
        $this->token();
        $id = $this->start()['conversation_id'];
        $turns = ['turns' => [
            ['client_id' => 'a', 'tutor' => 'Привет! Что будете заказывать?'],
            ['client_id' => 'b', 'learner' => 'Я хочу кофе', 'tutor' => 'С молоком?'],
            ['client_id' => 'c', 'learner' => 'Нет, спасибо'],
        ]];

        $this->actingAs($this->user)->postJson("/api/v1/conversations/{$id}/live/turns", $turns)->assertOk()->assertJson(['data' => ['stored' => 3]]);
        $this->actingAs($this->user)->postJson("/api/v1/conversations/{$id}/live/turns", $turns)->assertOk()->assertJson(['data' => ['stored' => 0]]);

        $conversation = Conversation::query()->findOrFail($id);
        $this->assertSame(2, $conversation->learner_turns);
        $this->assertSame(
            [['tutor', 'Привет! Что будете заказывать?'], ['learner', 'Я хочу кофе'], ['tutor', 'С молоком?'], ['learner', 'Нет, спасибо']],
            $conversation->turns()->orderBy('id')->get()->map(fn ($turn) => [$turn->role->value, $turn->text])->all(),
        );
        $this->assertSame(TurnRole::Learner, $conversation->turns()->where('client_id', 'c')->firstOrFail()->role);
    }

    public function test_someone_elses_conversation_cannot_be_written_to(): void
    {
        $this->enableLive();
        $this->token();
        $id = $this->start()['conversation_id'];

        $this->actingAs(User::factory()->create())
            ->postJson("/api/v1/conversations/{$id}/live/turns", ['turns' => [['client_id' => 'x', 'learner' => 'hi']]])
            ->assertForbidden();
    }

    public function test_finishing_a_live_call_fills_the_mistakes_notebook(): void
    {
        $this->enableLive();
        $this->token();
        $mistake = ['said' => 'Я хочу кофе с молоко', 'correct' => 'Я хочу кофе с молоком', 'note' => 'Instrumental', 'category' => 'case_ending'];
        $this->app->instance(AiClient::class, new FakeAiClient(['speech' => 7, 'vocabulary' => 6, 'grammar' => 5, 'mistakes' => [$mistake], 'newWords' => []]));
        $id = $this->start()['conversation_id'];
        $this->actingAs($this->user)->postJson("/api/v1/conversations/{$id}/live/turns", ['turns' => [
            ['client_id' => 'a', 'learner' => 'Я хочу кофе с молоко', 'tutor' => 'С молоком, отлично!'],
        ]])->assertOk();
        Event::fake([LearnerMadeMistakes::class]);

        $this->actingAs($this->user)->postJson("/api/v1/conversations/{$id}/finish")->assertOk();

        Event::assertDispatched(LearnerMadeMistakes::class, fn (LearnerMadeMistakes $event) => $event->conversationId === $id && $event->mistakes === [$mistake]);
    }

    public function test_admins_switch_live_on_in_the_panel(): void
    {
        Filament::setCurrentPanel('admin');
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true, 'password' => 'a-long-admin-password'])->save();

        $this->actingAs($admin)->get('/admin/live-voice-chat')->assertOk();
        Livewire::actingAs($admin)->test(LiveVoiceChat::class)
            ->fillForm(['enabled' => true, 'model' => 'gemini-4-live', 'daily_sessions' => 50])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(LiveSettings::current()->enabled);
        $this->assertSame(50, LiveSettings::current()->daily_sessions);
    }
}
