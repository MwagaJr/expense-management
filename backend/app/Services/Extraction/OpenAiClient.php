<?php

namespace App\Services\Extraction;

use App\Exceptions\ProcessingException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Minimal client for the OpenAI Responses API with strict structured output. Request and
 * response bodies may contain personal data and are deliberately never logged.
 */
class OpenAiClient
{
    /** @return array{data: array, model: string, id: ?string, input_tokens: ?int, output_tokens: ?int} */
    public function structured(string $instructions, string $input, string $schemaName, array $schema): array
    {
        if (blank(config('services.openai.key'))) {
            throw new ProcessingException('openai_not_configured', 'AI extraction is not configured: set OPENAI_API_KEY on the server.');
        }

        try {
            $response = Http::baseUrl(config('services.openai.base_url'))
                ->withToken(config('services.openai.key'))
                ->connectTimeout(10)
                ->timeout(config('services.openai.timeout'))
                ->acceptJson()
                ->post('/responses', [
                    'model' => config('services.openai.model'),
                    'instructions' => $instructions,
                    'input' => $input,
                    'reasoning' => ['effort' => config('services.openai.reasoning_effort')],
                    'max_output_tokens' => config('services.openai.max_output_tokens'),
                    'store' => false, // ask OpenAI not to retain the response
                    'text' => ['format' => [
                        'type' => 'json_schema',
                        'name' => $schemaName,
                        'strict' => true,
                        'schema' => $schema,
                    ]],
                ]);
        } catch (ConnectionException) {
            throw new ProcessingException('openai_unreachable', 'The AI service could not be reached.', retryable: true);
        }

        $this->assertSuccessful($response);

        return [
            'data' => $this->parse($response),
            'model' => (string) $response->json('model', config('services.openai.model')),
            'id' => $response->json('id'),
            'input_tokens' => $response->json('usage.input_tokens'),
            'output_tokens' => $response->json('usage.output_tokens'),
        ];
    }

    private function assertSuccessful(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        throw match (true) {
            in_array($response->status(), [401, 403], true) => new ProcessingException('openai_auth', 'The AI service rejected the configured API key.'),
            $response->status() === 429 && $response->json('error.code') === 'insufficient_quota' => new ProcessingException('openai_quota', 'The AI service account is out of quota.'),
            $response->status() === 429 => new ProcessingException('openai_rate_limited', 'The AI service is rate limiting requests.', retryable: true),
            $response->serverError() || $response->status() === 408 => new ProcessingException('openai_unavailable', 'The AI service is temporarily unavailable.', retryable: true),
            default => new ProcessingException('openai_bad_request', 'The AI service rejected the request (HTTP '.$response->status().').'),
        };
    }

    private function parse(Response $response): array
    {
        if ($response->json('status') === 'incomplete') {
            throw new ProcessingException('openai_incomplete', 'The AI response was cut off before it finished.', retryable: true);
        }

        foreach ($response->json('output') ?? [] as $item) {
            foreach ($item['content'] ?? [] as $part) {
                if (($part['type'] ?? null) === 'refusal') {
                    throw new ProcessingException('openai_refusal', 'The AI service declined to process this document.');
                }
                if (($part['type'] ?? null) === 'output_text') {
                    $data = json_decode($part['text'] ?? '', true);
                    if (is_array($data)) {
                        return $data;
                    }
                }
            }
        }

        throw new ProcessingException('openai_invalid_json', 'The AI service returned an invalid response.', retryable: true);
    }
}
