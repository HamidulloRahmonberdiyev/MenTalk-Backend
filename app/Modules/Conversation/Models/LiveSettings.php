<?php

declare(strict_types=1);

namespace App\Modules\Conversation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * How the Gemini Live voice chat runs, set by admins in the panel ("Ovozli chat (Live)"). One row;
 * read on every conversation start, so it is cached until an admin saves it.
 *
 * @property bool $enabled
 * @property string $model
 * @property int $session_minutes
 * @property int $daily_sessions
 * @property string $start_sensitivity "high" | "low"
 * @property string $end_sensitivity "high" | "low"
 * @property int $silence_ms
 */
final class LiveSettings extends Model
{
    public const CACHE_KEY = 'live_settings';

    public const SENSITIVITIES = ['high', 'low'];

    protected $table = 'live_settings';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'session_minutes' => 'integer',
            'daily_sessions' => 'integer',
            'silence_ms' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        self::saved(fn () => Cache::forget(self::CACHE_KEY));
    }

    /** The settings row; a fresh, switched-off one if the table is still empty. */
    public static function current(): self
    {
        $attributes = Cache::rememberForever(
            self::CACHE_KEY,
            fn () => self::query()->find(1)?->getAttributes() ?? [],
        );

        return $attributes === [] ? new self(['enabled' => false]) : (new self)->newFromBuilder($attributes);
    }
}
