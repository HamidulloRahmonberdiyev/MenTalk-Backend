<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Conversation\Models\TutorVoice;
use Illuminate\Database\Seeder;

/**
 * The tutor voices learners choose from: ten female and ten male Gemini voices, picked by Google's
 * description of each for a friendly tutor a learner understands easily (warm, clear, upbeat,
 * easy-going), best suited first. Voices described as firm, mature, forward, excitable, gravelly or
 * breathy are left out, and so is the second voice of a description already on the list.
 *
 * Run by hand: `php artisan db:seed --class=TutorVoiceSeeder --force`. Safe to run again: a voice
 * already on the list keeps what admins set for it (name, order, on or off); only the missing ones
 * are added, after the existing ones.
 */
final class TutorVoiceSeeder extends Seeder
{
    /**
     * Gemini voice and its name in the app, per interface language. Russian names agree with "голос".
     *
     * @var list<array{string, array{uz: string, ru: string, en: string}}>
     */
    public const VOICES = [
        // Female
        ['Sulafat', ['uz' => 'Iliq', 'ru' => 'Тёплый', 'en' => 'Warm']],
        ['Vindemiatrix', ['uz' => 'Mayin', 'ru' => 'Нежный', 'en' => 'Gentle']],
        ['Erinome', ['uz' => 'Aniq', 'ru' => 'Чёткий', 'en' => 'Clear']],
        ['Achernar', ['uz' => 'Yumshoq', 'ru' => 'Мягкий', 'en' => 'Soft']],
        ['Aoede', ['uz' => 'Yengil', 'ru' => 'Лёгкий', 'en' => 'Breezy']],
        ['Callirrhoe', ['uz' => 'Xotirjam', 'ru' => 'Спокойный', 'en' => 'Easy-going']],
        ['Laomedeia', ['uz' => 'Quvnoq', 'ru' => 'Весёлый', 'en' => 'Upbeat']],
        ['Zephyr', ['uz' => 'Yorqin', 'ru' => 'Яркий', 'en' => 'Bright']],
        ['Despina', ['uz' => 'Silliq', 'ru' => 'Плавный', 'en' => 'Smooth']],
        ['Leda', ['uz' => 'Navqiron', 'ru' => 'Молодой', 'en' => 'Youthful']],
        // Male
        ['Achird', ['uz' => 'Do‘stona', 'ru' => 'Дружелюбный', 'en' => 'Friendly']],
        ['Iapetus', ['uz' => 'Aniq', 'ru' => 'Чёткий', 'en' => 'Clear']],
        ['Algieba', ['uz' => 'Silliq', 'ru' => 'Плавный', 'en' => 'Smooth']],
        ['Puck', ['uz' => 'Quvnoq', 'ru' => 'Весёлый', 'en' => 'Upbeat']],
        ['Umbriel', ['uz' => 'Xotirjam', 'ru' => 'Спокойный', 'en' => 'Easy-going']],
        ['Sadachbia', ['uz' => 'Jonli', 'ru' => 'Живой', 'en' => 'Lively']],
        ['Zubenelgenubi', ['uz' => 'Erkin', 'ru' => 'Непринуждённый', 'en' => 'Casual']],
        ['Charon', ['uz' => 'Tushunarli', 'ru' => 'Понятный', 'en' => 'Informative']],
        ['Schedar', ['uz' => 'Bir tekis', 'ru' => 'Ровный', 'en' => 'Even']],
        ['Sadaltager', ['uz' => 'Bilimdon', 'ru' => 'Знающий', 'en' => 'Knowledgeable']],
    ];

    public function run(): void
    {
        $sort = (int) TutorVoice::query()->max('sort');

        foreach (self::VOICES as [$voice, $name]) {
            if (TutorVoice::query()->where('voice', $voice)->exists()) {
                continue;
            }

            // The gender follows from the Gemini voice (see TutorVoice::booted).
            TutorVoice::query()->create(['voice' => $voice, 'name' => $name, 'sort' => ++$sort, 'active' => true]);
        }
    }
}
