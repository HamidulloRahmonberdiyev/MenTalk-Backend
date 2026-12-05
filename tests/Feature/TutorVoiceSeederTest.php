<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Conversation\Models\TutorVoice;
use App\Modules\Speech\Enums\VoiceGender;
use App\Modules\Speech\Support\GeminiVoices;
use Database\Seeders\TutorVoiceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class TutorVoiceSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_ten_known_female_and_ten_known_male_voices(): void
    {
        $voices = array_column(TutorVoiceSeeder::VOICES, 0);
        $genders = array_map(fn (string $voice) => GeminiVoices::gender($voice), $voices);

        $this->assertCount(20, array_unique($voices));
        $this->assertNotContains(null, $genders);
        $this->assertCount(10, array_filter($genders, fn (?VoiceGender $g) => $g === VoiceGender::Female));
        $this->assertCount(10, array_filter($genders, fn (?VoiceGender $g) => $g === VoiceGender::Male));

        foreach (TutorVoiceSeeder::VOICES as [, $name]) {
            $this->assertSame(['uz', 'ru', 'en'], array_keys($name));
        }
    }

    public function test_it_adds_the_missing_voices_and_keeps_what_admins_set(): void
    {
        // The migration already put six voices on the list; an admin renamed one and switched one off.
        TutorVoice::query()->where('voice', 'Sulafat')->firstOrFail()->update(['name' => ['uz' => 'Bizniki', 'ru' => 'Наш', 'en' => 'Ours']]);
        TutorVoice::query()->where('voice', 'Achernar')->firstOrFail()->update(['active' => false]);

        $this->seed(TutorVoiceSeeder::class);
        $this->seed(TutorVoiceSeeder::class);

        $this->assertSame(20, TutorVoice::query()->count());
        $this->assertSame(10, TutorVoice::query()->where('gender', VoiceGender::Female)->count());
        $this->assertSame(10, TutorVoice::query()->where('gender', VoiceGender::Male)->count());
        $this->assertSame('Bizniki', TutorVoice::query()->where('voice', 'Sulafat')->firstOrFail()->name['uz']);
        $this->assertFalse(TutorVoice::query()->where('voice', 'Achernar')->firstOrFail()->active);
        // New voices come after the ones already listed.
        $this->assertGreaterThan(
            TutorVoice::query()->where('voice', 'Iapetus')->value('sort'),
            TutorVoice::query()->where('voice', 'Erinome')->value('sort'),
        );
    }
}
