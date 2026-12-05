<?php

declare(strict_types=1);

namespace App\Modules\Conversation\Filament\Pages;

use App\Modules\Conversation\Models\LiveSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Switches the voice chat between the classic turn-by-turn chat and Gemini Live, and tunes Live.
 * Changes apply to conversations started after saving; calls under way keep their setup.
 *
 * @property-read Schema $form
 */
final class LiveVoiceChat extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMicrophone;

    protected static ?string $navigationLabel = 'Ovozli chat (Live)';

    protected static ?string $title = 'Ovozli chat: Gemini Live';

    protected static string|\UnitEnum|null $navigationGroup = 'Kontent';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'live-voice-chat';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill($this->settings()->attributesToArray());
    }

    public function form(Schema $schema): Schema
    {
        $sensitivity = ['high' => 'Yuqori', 'low' => 'Past'];

        return $schema->statePath('data')->components([
            Section::make('Holat')
                ->description('O\'chiq bo\'lsa, hamma suhbatlar klassik usulda ishlaydi (yozib olish → server → ovoz). Yoqilsa, yangi ilova versiyasidagi suhbatlar Gemini Live orqali jonli qo\'ng\'iroqdek ishlaydi; Live ulana olmasa, suhbat o\'zi klassik usulga o\'tadi.')
                ->schema([
                    Toggle::make('enabled')
                        ->label('Gemini Live yoqilgan'),
                    TextInput::make('model')
                        ->label('Live modeli')
                        ->helperText('Google hujjatidagi model kodi, masalan gemini-4-live. Noto\'g\'ri kod bo\'lsa, suhbatlar klassik usulda davom etadi va xato logga yoziladi.')
                        ->required()
                        ->maxLength(80)
                        ->regex('/^[a-z0-9.\-]+$/'),
                ]),

            Section::make('Cheklovlar')
                ->columns(2)
                ->schema([
                    TextInput::make('session_minutes')
                        ->label('Bitta token muddati (daqiqa)')
                        ->helperText('Shu vaqtdan keyin ilova yangi token so\'raydi, suhbat uzilmaydi.')
                        ->numeric()->integer()->minValue(5)->maxValue(120)->required(),
                    TextInput::make('daily_sessions')
                        ->label('Kunlik tokenlar (bitta o\'quvchiga)')
                        ->helperText('Har yangi suhbat va har qayta ulanish bitta token oladi. Tugasa, suhbat klassik usulda davom etadi.')
                        ->numeric()->integer()->minValue(1)->maxValue(1000)->required(),
                ]),

            Section::make('Nutqni aniqlash (VAD)')
                ->description('Gemini o\'quvchi gapira boshlagani va tugatganini qanchalik tez aniqlashi. O\'rganuvchilar o\'ylab gapiradi, shuning uchun tugashni sezish odatda "Past".')
                ->columns(3)
                ->schema([
                    Select::make('start_sensitivity')
                        ->label('Gap boshlanishini sezish')
                        ->options($sensitivity)->required(),
                    Select::make('end_sensitivity')
                        ->label('Gap tugashini sezish')
                        ->options($sensitivity)->required(),
                    TextInput::make('silence_ms')
                        ->label('Jimlik (ms)')
                        ->helperText('Shuncha jim tursa, gap tugadi deb hisoblanadi.')
                        ->numeric()->integer()->minValue(200)->maxValue(3000)->required(),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Saqlash')->submit('save')->keyBindings(['mod+s']),
                    ])->key('form-actions'),
                ]),
        ]);
    }

    public function save(): void
    {
        $this->settings()->update($this->form->getState());

        Notification::make()->success()->title('Saqlandi')->send();
    }

    private function settings(): LiveSettings
    {
        return LiveSettings::query()->firstOrCreate(['id' => 1]);
    }
}
