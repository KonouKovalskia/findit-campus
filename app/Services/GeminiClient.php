<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class GeminiClient
{
    public static function enabled(): bool
    {
        return filled(config('findit.ai.gemini.api_key'));
    }

    public function generate(array $parts, array $schema, string $system, ?int $timeout = null): ?array
    {
        $contents = [];
        foreach ($parts as $part) {
            $contents[] = isset($part['image'])
                ? ['inlineData' => ['mimeType' => $part['mime'] ?? 'image/jpeg', 'data' => $part['image']]]
                : ['text' => $part['text']];
        }

        $model = config('findit.ai.gemini.model');
        $response = Http::withHeaders(['x-goog-api-key' => config('findit.ai.gemini.api_key')])
            ->timeout($timeout ?? config('findit.ai.timeout'))
            ->post(config('findit.ai.gemini.url')."/$model:generateContent", [
                'systemInstruction' => ['parts' => [['text' => $system]]],
                'contents' => [['role' => 'user', 'parts' => $contents]],
                'generationConfig' => [
                    'temperature' => 0.2,
                    'responseMimeType' => 'application/json',
                    'responseJsonSchema' => $schema,
                ],
            ])
            ->throw()
            ->json();

        $text = '';
        foreach ($response['candidates'][0]['content']['parts'] ?? [] as $part) {
            if (isset($part['text']) && empty($part['thought'])) {
                $text .= $part['text'];
            }
        }

        return self::decode($text);
    }

    public static function decode(string $text): ?array
    {
        $text = trim($text);
        if (preg_match('/\{.*\}/s', $text, $found)) {
            $text = $found[0];
        }

        $data = json_decode($text, true);

        return is_array($data) ? $data : null;
    }
}
