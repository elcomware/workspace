<?php

namespace App\Contracts\Media;

/** Browser-playable original formats. Active documents and arbitrary HTML are never inline. */
final class PlayableMedia
{
    public const array TYPES = ['video/mp4' => 'video', 'video/webm' => 'video', 'audio/mpeg' => 'audio', 'audio/ogg' => 'audio', 'audio/wav' => 'audio', 'audio/x-wav' => 'audio'];

    public static function kind(string $mime): ?string
    {
        return self::TYPES[strtolower($mime)] ?? null;
    }
}
