<?php

declare(strict_types=1);

namespace App\Modules\Ai\Services;

use App\Modules\Ai\Exceptions\AiOverloaded;
use App\Modules\Ai\Exceptions\AiRateLimited;
use App\Modules\Ai\Exceptions\AiRejected;
use App\Modules\Ai\Exceptions\AiUnavailable;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * Ephemeral tokens for Gemini Live API calls the app opens itself (client-to-server): the API key never
 * leaves this server, and a token is good for one call only.
 *
 * The call's setup is locked into the token: whatever the app sends for those fields is replaced by
 * Google with what this server decided (model, voice, prompt, voice detection). Only fields that are
 * not locked, like the session resumption handle the app gets back from Google, come from the app.
 */
final readonly class GeminiLiveTokens
{
    /** Never locked: the app sends its own resumption handle on every reconnect. */
    private const CLIENT_FIELDS = ['sessionResumption', 'historyConfig'];

    public function __construct(private GeminiTransport $transport) {}

    /**
     * @param  array<string, mixed>  $setup  a `BidiGenerateContentSetup`
     * @return string the token, for the app's `access_token`
     *
     * @throws AiRejected|AiUnavailable|AiOverloaded|AiRateLimited
     */
    public function create(array $setup, DateTimeInterface $expiresAt, DateTimeInterface $startBy): string
    {
        $locked = array_diff_key($setup, array_flip(self::CLIENT_FIELDS));

        $token = $this->transport->createAuthToken([
            'uses' => 1,
            'expireTime' => $this->time($expiresAt),
            'newSessionExpireTime' => $this->time($startBy),
            'bidiGenerateContentSetup' => $locked,
            'fieldMask' => self::fieldMask($locked),
        ]);

        return is_string($token['name'] ?? null) && $token['name'] !== ''
            ? $token['name']
            : throw new AiRejected('Token without a name');
    }

    /**
     * The fields the token locks, as the official SDKs name them: the setup's top-level fields, and one
     * level down for the ones that are objects ("generationConfig.speechConfig").
     *
     * @param  array<string, mixed>  $setup
     */
    public static function fieldMask(array $setup): string
    {
        $paths = [];

        foreach ($setup as $field => $value) {
            if (is_array($value) && $value !== [] && ! array_is_list($value)) {
                foreach (array_keys($value) as $inner) {
                    $paths[] = "{$field}.{$inner}";
                }
            } else {
                $paths[] = $field;
            }
        }

        return implode(',', $paths);
    }

    /** RFC 3339 in UTC, whatever the time zone of `$time`. */
    private function time(DateTimeInterface $time): string
    {
        return (new DateTimeImmutable('@'.$time->getTimestamp()))->format('Y-m-d\TH:i:s\Z');
    }
}
