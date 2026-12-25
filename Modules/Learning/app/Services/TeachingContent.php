<?php

namespace Modules\Learning\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class TeachingContent
{
    /** @param array<string,mixed> $content
     * @return array<string,mixed>
     */
    public function validate(array $content): array
    {
        $validated = Validator::make(['content' => $content], [
            'content' => ['required', 'array:format,outcomes,activities,resources,native_resources,cover,settings'],
            'content.format' => ['required', 'in:plain,rich'],
            'content.settings' => ['sometimes', 'array:framework,duration_minutes,competencies,required,prerequisites'],
            'content.settings.framework' => ['sometimes', 'nullable', 'in:test_teach_test,bloom,inquiry,direct,workshop,custom'],
            'content.settings.duration_minutes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:480'],
            'content.settings.required' => ['sometimes', 'boolean'],
            'content.settings.prerequisites' => ['sometimes', 'array', 'list', 'max:20'],
            'content.settings.prerequisites.*' => ['required', 'integer', 'min:1', 'distinct'],
            'content.settings.competencies' => ['sometimes', 'array', 'list', 'max:12'],
            'content.settings.competencies.*' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'content.outcomes' => ['present', 'array', 'list', 'max:20'],
            'content.outcomes.*' => ['required', 'array:level,text'],
            'content.outcomes.*.level' => ['required', 'in:remember,understand,apply,analyse,evaluate,create'],
            'content.outcomes.*.text' => ['required', 'string', 'max:500'],
            'content.activities' => ['present', 'array', 'list', 'max:30'],
            'content.activities.*' => ['required', 'array:stage,minutes,text'],
            'content.activities.*.stage' => ['required', 'in:diagnose,teach,practice,check,demonstrate'],
            'content.activities.*.minutes' => ['required', 'integer', 'min:1', 'max:480'],
            'content.activities.*.text' => ['required', 'string', 'max:1000'],
            'content.resources' => ['present', 'array', 'list', 'max:20'],
            'content.resources.*' => ['required', 'array:kind,title,url'],
            'content.resources.*.kind' => ['required', 'in:document,video,audio,website,worksheet'],
            'content.resources.*.title' => ['required', 'string', 'max:180'],
            'content.resources.*.url' => ['required', 'string', 'max:1500', 'url:http,https'],
            'content.cover' => ['sometimes', 'nullable', 'array:item_id,version_id,asset_id,title'],
            'content.cover.item_id' => ['required_with:content.cover', 'integer', 'min:1'],
            'content.cover.version_id' => ['sometimes', 'integer', 'min:1'],
            'content.cover.asset_id' => ['sometimes', 'integer', 'min:1'],
            'content.cover.title' => ['required_with:content.cover', 'string', 'max:180'],
            'content.native_resources' => ['sometimes', 'array', 'list', 'max:20'],
            'content.native_resources.*' => ['required', 'array:item_id,version_id,asset_id,title,caption,transcript,captions'],
            'content.native_resources.*.item_id' => ['required', 'integer', 'min:1'],
            'content.native_resources.*.version_id' => ['sometimes', 'integer', 'min:1'],
            'content.native_resources.*.asset_id' => ['sometimes', 'integer', 'min:1'],
            'content.native_resources.*.title' => ['required', 'string', 'max:180'],
            'content.native_resources.*.caption' => ['sometimes', 'nullable', 'string', 'max:500'],
            'content.native_resources.*.transcript' => ['sometimes', 'nullable', 'string', 'max:16000'],
            'content.native_resources.*.captions' => ['sometimes', 'array', 'list', 'max:8'],
            'content.native_resources.*.captions.*' => ['required', 'array:locale,vtt'],
            'content.native_resources.*.captions.*.locale' => ['required', 'string', 'max:24'],
            'content.native_resources.*.captions.*.vtt' => ['required', 'string', 'max:16000'],
        ])->validate()['content'];
        if (isset($validated['settings']['duration_minutes'])) {
            $validated['settings']['duration_minutes'] = (int) $validated['settings']['duration_minutes'];
        }
        if (isset($validated['settings']['required'])) {
            $validated['settings']['required'] = (bool) $validated['settings']['required'];
        }
        if (isset($validated['settings']['prerequisites'])) {
            $validated['settings']['prerequisites'] = array_map('intval', $validated['settings']['prerequisites']);
        }
        foreach ($validated['activities'] as &$activity) {
            $activity['minutes'] = (int) $activity['minutes'];
        }
        unset($activity);
        foreach ($validated['resources'] as $resource) {
            $url = $resource['url'];
            $parts = parse_url($url);
            if ($parts === false || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || preg_match('/[\x00-\x20\x7f\\\\]/', rawurldecode($url))) {
                throw ValidationException::withMessages(['content.resources' => __('Enter a valid HTTP or HTTPS link.')]);
            }
        }
        if (strlen(json_encode($validated, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) > 64000) {
            throw ValidationException::withMessages(['content' => __('This release exceeds the content limit.')]);
        }

        return $validated;
    }

    /** @param array<string,mixed> $content */
    public static function duration(array $content): ?int
    {
        if (isset($content['settings']['duration_minutes'])) {
            return (int) $content['settings']['duration_minutes'];
        }
        $minutes = 0;
        foreach ($content['activities'] ?? [] as $activity) {
            $minutes += (int) $activity['minutes'];
        }

        return $minutes > 0 ? $minutes : null;
    }
}
