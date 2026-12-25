<?php

namespace Modules\Learning\Services;

use Illuminate\Validation\ValidationException;

final readonly class LearningCaptionTracks
{
    public function __construct(private CurriculumAuthority $authority) {}

    /**
     * Accepts a bounded plain WebVTT subset: optional numeric cue IDs, timed text, no styles or cue settings.
     *
     * @param  list<array{locale:string,vtt:string}>  $tracks
     * @return list<array{locale:string,vtt:string}>
     */
    public function validate(array $tracks): array
    {
        if (count($tracks) > 8) {
            $this->invalid();
        }
        $result = [];
        $seen = [];
        foreach ($tracks as $track) {
            $locale = $this->authority->locale($track['locale']);
            if (isset($seen[$locale])) {
                $this->invalid();
            }
            $seen[$locale] = true;
            $raw = str_replace(["\r\n", "\r"], "\n", $track['vtt']);
            if (strlen($raw) > 16000 || ! str_starts_with($raw, "WEBVTT\n\n")) {
                $this->invalid();
            }
            $blocks = preg_split('/\n{2,}/', trim(substr($raw, 8)));
            if ($blocks === false || count($blocks) > 200) {
                $this->invalid();
            }
            $normalized = [];
            $prior = -1;
            foreach ($blocks as $block) {
                $lines = explode("\n", $block);
                if (ctype_digit($lines[0])) {
                    array_shift($lines);
                }
                $timing = array_shift($lines);
                if ($timing === null || ! preg_match('/^((?:[0-9]{2}:)?[0-9]{2}:[0-9]{2}\.[0-9]{3}) --> ((?:[0-9]{2}:)?[0-9]{2}:[0-9]{2}\.[0-9]{3})$/D', $timing, $matches)) {
                    $this->invalid();
                }
                $start = $this->milliseconds($matches[1]);
                $end = $this->milliseconds($matches[2]);
                $text = trim(implode("\n", $lines));
                if ($start < $prior || $end <= $start || $text === '' || strlen($text) > 1500 || preg_match('/[<>\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u', $text) !== 0) {
                    $this->invalid();
                }
                $prior = $start;
                $normalized[] = $this->timestamp($start).' --> '.$this->timestamp($end)."\n".$text;
            }
            $vtt = "WEBVTT\n\n".implode("\n\n", $normalized)."\n";
            if (strlen($vtt) > 16000) {
                $this->invalid();
            }
            $result[] = ['locale' => $locale, 'vtt' => $vtt];
        }

        return $result;
    }

    private function milliseconds(string $stamp): int
    {
        $parts = explode(':', $stamp);
        $seconds = array_pop($parts);
        $minutes = (int) array_pop($parts);
        $hours = (int) ($parts[0] ?? 0);
        $time = explode('.', (string) $seconds);
        if ($minutes >= 60 || (int) $time[0] >= 60) {
            $this->invalid();
        }

        return (($hours * 60 + $minutes) * 60 + (int) $time[0]) * 1000 + (int) $time[1];
    }

    private function timestamp(int $ms): string
    {
        return sprintf('%02d:%02d:%02d.%03d', intdiv($ms, 3600000), intdiv($ms, 60000) % 60, intdiv($ms, 1000) % 60, $ms % 1000);
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['content.native_resources' => __('Use valid, non-duplicate timed WebVTT captions with plain text.')]);
    }
}
