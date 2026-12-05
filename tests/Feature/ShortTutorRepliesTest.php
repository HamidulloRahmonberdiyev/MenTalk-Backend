<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Account\Models\LearnerProfile;
use App\Modules\Account\Models\User;
use App\Modules\Ai\Contracts\AiClient;
use App\Modules\Ai\Models\AiPrompt;
use App\Modules\Speech\Contracts\SpeechSynthesizer;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PromptSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fakes\FakeAiClient;
use Tests\Fakes\FakeSpeech;
use Tests\TestCase;

final class ShortTutorRepliesTest extends TestCase
{
    use RefreshDatabase;

    private const KEYS = ['tutor.system', 'tutor.flow', 'tutor.live'];

    private function migration(): Migration
    {
        return require database_path('migrations/2026_12_06_000000_keep_tutor_replies_short.php');
    }

    private function body(string $key): string
    {
        return AiPrompt::query()->where('key', $key)->value('body');
    }

    public function test_the_tutor_is_told_to_keep_every_reply_short(): void
    {
        $this->seed(DatabaseSeeder::class);
        $ai = new FakeAiClient(['transcript' => '', 'emotion' => 'happy', 'reply' => 'Hi! Coffee or tea?', 'mistakes' => []]);
        $this->app->instance(AiClient::class, $ai);
        $this->app->instance(SpeechSynthesizer::class, new FakeSpeech);
        $user = User::factory()->create();
        LearnerProfile::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->postJson('/api/v1/conversations', ['scenario_id' => 'cafe'])->assertCreated();

        $system = $ai->requests[0]->system;
        $this->assertStringContainsString('KEEP IT SHORT', $system);
        $this->assertStringContainsString('at most two short sentences', $system);
        $this->assertStringNotContainsString('one to three short sentences', $system);
        $this->assertStringContainsString('at most two short sentences', PromptSeeder::TUTOR_LIVE);
    }

    public function test_migration_swaps_the_seeded_prompts_and_back(): void
    {
        $this->seed(DatabaseSeeder::class);
        $migration = $this->migration();

        $migration->down();
        foreach (self::KEYS as $key) {
            $this->assertStringNotContainsString('at most two short sentences', $this->body($key) ?? '');
        }
        $this->assertStringContainsString('one to three short sentences', $this->body('tutor.system'));

        $migration->up();
        $this->assertSame(PromptSeeder::TUTOR_SYSTEM, $this->body('tutor.system'));
        $this->assertSame(PromptSeeder::TUTOR_FLOW, $this->body('tutor.flow'));
        $this->assertSame(PromptSeeder::TUTOR_LIVE, $this->body('tutor.live'));
    }

    public function test_migration_leaves_the_whole_set_alone_when_an_admin_edited_one(): void
    {
        $this->seed(DatabaseSeeder::class);
        $migration = $this->migration();
        $migration->down();
        $before = collect(self::KEYS)->mapWithKeys(fn (string $key) => [$key => $this->body($key)]);
        AiPrompt::query()->where('key', 'tutor.system')->update(['body' => 'Our own tutor.']);

        $migration->up();

        $this->assertSame('Our own tutor.', $this->body('tutor.system'));
        $this->assertSame($before['tutor.flow'], $this->body('tutor.flow'));
        $this->assertSame($before['tutor.live'], $this->body('tutor.live'));
    }
}
