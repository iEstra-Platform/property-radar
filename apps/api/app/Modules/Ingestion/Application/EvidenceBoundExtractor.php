<?php

namespace App\Modules\Ingestion\Application;

use RuntimeException;
use Throwable;

final class EvidenceBoundExtractor
{
    public function __construct(private readonly AiBudgetService $budget) {}

    /**
     * Extraction providers receive source text as untrusted input and a field allowlist only; tools are intentionally unavailable.
     * Values without verbatim source evidence are discarded, and this service never publishes records.
     *
     * @param  list<string>  $allowedFields
     * @return array{fields:array<string,mixed>,evidence:array<string,string>}
     */
    public function extract(StructuredAiProvider $provider, string $text, array $allowedFields, ?int $candidateId = null): array
    {
        $started = hrtime(true);
        $providerName = $provider->name();
        $model = $provider->model();
        $lock = cache()->lock('ingestion-ai-budget:'.sha1($providerName.':'.$model), 300);
        if (! $lock->get()) {
            throw new RuntimeException('AI budget is currently being checked by another extraction request.');
        }
        try {
            $this->budget->assertAvailable($providerName, $model);
            $result = $provider->extract($text, $allowedFields);
            if ($result['provider'] !== $providerName || $result['model'] !== $model) {
                throw new RuntimeException('AI provider returned an unexpected provider or model identifier.');
            }
            $fields = [];
            $evidence = [];
            foreach ($result['fields'] as $field => $value) {
                $quote = $result['evidence'][$field] ?? null;
                if (! in_array($field, $allowedFields, true) || ! is_string($quote) || $quote === '' || ! str_contains(mb_strtolower($text), mb_strtolower($quote))) {
                    continue;
                }
                $fields[$field] = $value;
                $evidence[$field] = $quote;
            }
            $this->budget->record($result, 'success', $candidateId, (int) ((hrtime(true) - $started) / 1_000_000));

            return ['fields' => $fields, 'evidence' => $evidence];
        } catch (Throwable $exception) {
            if (! str_contains($exception->getMessage(), 'budget')) {
                $this->budget->record(['provider' => $providerName, 'model' => $model, 'input_tokens' => 0, 'output_tokens' => 0, 'estimated_cost_minor' => 0], 'failed', $candidateId, (int) ((hrtime(true) - $started) / 1_000_000));
            }
            throw new RuntimeException('Structured extraction did not complete within configured safety and budget controls.');
        } finally {
            $lock->release();
        }
    }
}
