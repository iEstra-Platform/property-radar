<?php

namespace App\Modules\Ingestion\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use RuntimeException;

final class SourceCollector
{
    private const MAX_BYTES = 2_097_152;

    private const MAX_BATCH = 500;

    private const EXTRACTOR_VERSION = 'structured-1';

    public function collect(int $runId): void
    {
        $run = DB::table('ingestion_runs')->where('id', $runId)->first();
        if (! $run || in_array($run->status, ['completed', 'partial', 'cancelled'], true)) {
            return;
        }
        $source = DB::table('ingestion_sources')->where('id', $run->source_id)->first();
        if (! $source || ! $source->enabled || $source->paused_at || $source->reuse_permission_status !== 'authorized' || ! $source->permission_reviewed_at) {
            DB::table('ingestion_runs')->where('id', $runId)->update(['status' => 'cancelled', 'completed_at' => now(), 'safe_error_message' => 'Source is disabled or its permission review is incomplete.', 'updated_at' => now()]);

            return;
        }
        if ($source->circuit_open_until && now()->lt($source->circuit_open_until)) {
            throw new RuntimeException('Source circuit breaker is open.');
        }

        $lock = cache()->lock('ingestion-source:'.$source->id, 90);
        if (! $lock->get()) {
            throw new RuntimeException('Another collection run holds the source lock.');
        }
        try {
            DB::table('ingestion_runs')->where('id', $runId)->update(['status' => 'running', 'started_at' => now(), 'heartbeat_at' => now(), 'updated_at' => now()]);
            $key = 'ingestion-rate:'.$source->id;
            if (! RateLimiter::attempt($key, (int) $source->rate_limit_requests, fn () => true, (int) $source->rate_limit_window_seconds)) {
                throw new RuntimeException('Source rate limit reached.');
            }
            $body = $this->fetch($source);
            if ($body === null) {
                DB::table('ingestion_runs')->where('id', $runId)->update(['status' => 'completed', 'completed_at' => now(), 'heartbeat_at' => now(), 'updated_at' => now()]);
                $this->markSuccess($source, false);

                return;
            }
            $contentHash = hash('sha256', $body);
            $records = $this->parse($source->adapter_type, $body, json_decode($source->adapter_config, true) ?: []);
            $seen = 0;
            $changed = 0;
            $rejected = 0;
            foreach (array_slice($records, 0, self::MAX_BATCH) as $record) {
                $seen++;
                $payload = json_encode($record, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
                $hash = hash('sha256', $payload);
                $inserted = DB::table('ingestion_raw_records')->insertOrIgnore([
                    'public_id' => strtolower((string) Str::ulid()), 'source_id' => $source->id, 'run_id' => $runId,
                    'source_record_id' => $this->recordId($record, json_decode($source->adapter_config, true) ?: []),
                    'source_url' => $this->recordUrl($record, $source->official_url), 'collected_at' => now(),
                    'source_effective_at' => $this->validDate($record['effective_date'] ?? null), 'content_hash' => $hash,
                    'extractor_version' => self::EXTRACTOR_VERSION, 'payload' => $payload, 'media_type' => $source->adapter_type,
                    'byte_size' => strlen($payload), 'processing_status' => 'captured',
                ]);
                if ($inserted === 0) {
                    continue;
                }
                $raw = DB::table('ingestion_raw_records')->where('source_id', $source->id)->where('content_hash', $hash)->first();
                if (! $raw) {
                    $rejected++;

                    continue;
                }
                if ($this->extract($raw, $record, $source)) {
                    $changed++;
                } else {
                    $rejected++;
                }
            }
            DB::table('ingestion_runs')->where('id', $runId)->update(['status' => $rejected > 0 ? 'partial' : 'completed', 'completed_at' => now(), 'heartbeat_at' => now(), 'records_seen' => $seen, 'records_changed' => $changed, 'records_rejected' => $rejected, 'checkpoint' => json_encode(['content_hash' => $contentHash, 'records_seen' => $seen]), 'updated_at' => now()]);
            $this->markSuccess($source, $changed > 0);
        } finally {
            $lock->release();
        }
    }

    private function fetch(object $source): ?string
    {
        if (! in_array($source->adapter_type, ['rest', 'csv'], true) || $source->access_method === 'manual_upload') {
            throw new RuntimeException('This source adapter requires a configured partner/manual document processor.');
        }
        $url = $source->official_url;
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('Only credential-free HTTPS source URLs are accepted.');
        }
        $this->assertPublicHost($parts['host']);
        $request = Http::timeout(20)->connectTimeout(4)->withOptions(['allow_redirects' => false, 'stream' => true])->accept('*/*');
        if ($source->etag) {
            $request = $request->withHeaders(['If-None-Match' => $source->etag]);
        }
        if ($source->last_modified) {
            $request = $request->withHeaders(['If-Modified-Since' => $source->last_modified]);
        }
        $response = $request->get($url);
        if ($response->status() === 304) {
            return null;
        }
        if ($response->redirect()) {
            throw new RuntimeException('Source redirected; redirects require an explicit reviewed URL update.');
        }
        $response->throw();
        $stream = $response->toPsrResponse()->getBody();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $body = '';
        while (! $stream->eof() && strlen($body) <= self::MAX_BYTES) {
            $body .= $stream->read(65_536);
        }
        if (strlen($body) > self::MAX_BYTES || $body === '') {
            throw new RuntimeException('Source response was empty or exceeded the 2 MiB per-response limit.');
        }
        DB::table('ingestion_sources')->where('id', $source->id)->update(['etag' => $response->header('ETag'), 'last_modified' => $response->header('Last-Modified'), 'updated_at' => now()]);

        return $body;
    }

    private function assertPublicHost(string $host): void
    {
        $host = trim($host, '[]');
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $addresses = [$host];
        } else {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            $addresses = [];
            foreach (is_array($records) ? $records : [] as $record) {
                foreach (['ip', 'ipv6'] as $field) {
                    if (isset($record[$field]) && is_string($record[$field])) {
                        $addresses[] = $record[$field];
                    }
                }
            }
            $addresses = array_values(array_unique($addresses));
        }
        if ($addresses === []) {
            throw new RuntimeException('Source hostname did not resolve to a public address.');
        }
        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('Private or reserved network addresses are blocked for source requests.');
            }
        }
    }

    /** @param array<string,mixed> $config
     * @return list<array<string,mixed>>
     */
    private function parse(string $adapter, string $body, array $config): array
    {
        if ($adapter === 'csv') {
            $stream = fopen('php://temp/maxmemory:2097152', 'w+b');
            if ($stream === false) {
                throw new RuntimeException('CSV parser could not allocate a bounded stream.');
            }
            fwrite($stream, $body);
            rewind($stream);
            $headers = fgetcsv($stream, self::MAX_BYTES, ',', '"', '');
            if (! is_array($headers) || count($headers) > 100) {
                fclose($stream);
                throw new RuntimeException('CSV requires a bounded header row.');
            }
            $headers = array_map(static fn ($header) => trim((string) $header), $headers);
            if (in_array('', $headers, true)) {
                fclose($stream);
                throw new RuntimeException('CSV column names must not be empty.');
            }
            $rows = [];
            while (count($rows) < self::MAX_BATCH && ($values = fgetcsv($stream, self::MAX_BYTES, ',', '"', '')) !== false) {
                if (count($values) === count($headers)) {
                    $rows[] = array_combine($headers, $values);
                }
            }
            fclose($stream);

            return $rows;
        }
        $decoded = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        $path = (string) ($config['records_path'] ?? 'data');
        foreach (explode('.', $path) as $segment) {
            $decoded = is_array($decoded) ? ($decoded[$segment] ?? null) : null;
        }
        if (! is_array($decoded)) {
            throw new RuntimeException('REST response did not match its configured records path.');
        }

        return array_slice(array_values(array_filter($decoded, 'is_array')), 0, self::MAX_BATCH);
    }

    /** @param array<string,mixed> $record */
    private function extract(object $raw, array $record, object $source): bool
    {
        $config = json_decode($source->adapter_config, true) ?: [];
        $domain = $config['domain'] ?? null;
        $type = $config['candidate_type'] ?? null;
        $fieldMap = $config['field_map'] ?? [];
        if (! in_array($domain, ['property', 'condo'], true) || ! is_string($type) || ! is_array($fieldMap) || $fieldMap === []) {
            return false;
        }
        $normalized = [];
        $evidence = [];
        foreach ($fieldMap as $field => $path) {
            $value = $this->valueAt($record, (string) $path);
            if ($value === null || $value === '') {
                continue;
            }
            $normalized[$field] = $value;
            $evidence[$field] = is_scalar($value) ? (string) $value : json_encode($value, JSON_THROW_ON_ERROR);
        }
        foreach (($config['required_fields'] ?? []) as $required) {
            if (! array_key_exists($required, $normalized)) {
                return false;
            }
        }
        if ($normalized === []) {
            return false;
        }
        $candidateId = DB::table('ingestion_candidates')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()), 'raw_record_id' => $raw->id, 'domain' => $domain, 'candidate_type' => $type,
            'normalized_payload' => json_encode($normalized, JSON_THROW_ON_ERROR), 'extraction_confidence' => 1.0,
            'extractor_version' => self::EXTRACTOR_VERSION, 'status' => 'pending_review', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($evidence as $field => $text) {
            DB::table('ingestion_field_provenance')->insert(['candidate_id' => $candidateId, 'field_path' => $field, 'evidence_text' => mb_substr($text, 0, 1200), 'evidence_url' => $raw->source_url, 'source_effective_at' => $raw->source_effective_at, 'confidence' => 1.0, 'extractor_version' => self::EXTRACTOR_VERSION]);
        }

        // Match conservatively within the same source and domain. Every match is
        // queued for a human decision; this pipeline never merges records.
        $prior = DB::table('ingestion_candidates as c')
            ->join('ingestion_raw_records as r', 'r.id', '=', 'c.raw_record_id')
            ->where('c.domain', $domain)->where('c.candidate_type', $type)
            ->where('c.id', '<>', $candidateId)
            ->orderByDesc('c.id')->limit(100)
            ->get(['c.id', 'c.normalized_payload', 'r.source_id', 'r.source_record_id']);
        $currentPayload = json_decode(json_encode($normalized, JSON_THROW_ON_ERROR), true, 32, JSON_THROW_ON_ERROR);
        foreach ($prior as $possible) {
            $oldPayload = json_decode($possible->normalized_payload, true) ?: [];
            $sameSourceId = $raw->source_id === $possible->source_id && $raw->source_record_id && $possible->source_record_id === $raw->source_record_id;
            $samePayload = $oldPayload === $currentPayload;
            $stage = $sameSourceId ? 'source_id' : ($samePayload ? 'exact' : null);
            $similarity = $samePayload ? 1.0 : null;
            if ($stage === null) {
                $left = mb_strtolower(trim((string) ($currentPayload['name'] ?? $currentPayload['address'] ?? '')));
                $right = mb_strtolower(trim((string) ($oldPayload['name'] ?? $oldPayload['address'] ?? '')));
                if ($left !== '' && $left === $right) {
                    $stage = 'location_project';
                    $similarity = 0.9;
                }
            }
            if ($stage !== null) {
                $leftId = min($candidateId, (int) $possible->id);
                $rightId = max($candidateId, (int) $possible->id);
                DB::table('ingestion_duplicate_candidates')->insertOrIgnore([
                    'public_id' => strtolower((string) Str::ulid()), 'left_candidate_id' => $leftId,
                    'right_candidate_id' => $rightId, 'matching_stage' => $stage,
                    'similarity' => $similarity, 'status' => 'open', 'created_at' => now(),
                ]);
            }
            if ($sameSourceId) {
                foreach ($currentPayload as $field => $value) {
                    if (array_key_exists($field, $oldPayload) && $oldPayload[$field] !== $value) {
                        DB::table('ingestion_conflicts')->insertOrIgnore([
                            'public_id' => strtolower((string) Str::ulid()), 'candidate_id' => $candidateId,
                            'field_path' => mb_substr((string) $field, 0, 180), 'current_value' => json_encode($oldPayload[$field], JSON_THROW_ON_ERROR),
                            'proposed_value' => json_encode($value, JSON_THROW_ON_ERROR), 'status' => 'open',
                            'reason' => 'The source changed a previously observed field; review both values.', 'created_at' => now(),
                        ]);
                    }
                }
            }
        }

        return true;
    }

    /** @param array<string,mixed> $record */
    private function valueAt(array $record, string $path): mixed
    {
        foreach (explode('.', $path) as $segment) {
            $record = is_array($record) ? ($record[$segment] ?? null) : null;
        }

        return $record;
    }

    /** @param array<string,mixed> $record
     * @param  array<string,mixed>  $config
     */
    private function recordId(array $record, array $config): ?string
    {
        $path = $config['record_id_path'] ?? 'id';
        $value = $this->valueAt($record, (string) $path);

        return is_scalar($value) ? mb_substr((string) $value, 0, 240) : null;
    }

    /** @param array<string,mixed> $record */
    private function recordUrl(array $record, string $fallback): string
    {
        $url = $record['source_url'] ?? $record['url'] ?? $fallback;
        $parts = parse_url((string) $url);

        return ($parts['scheme'] ?? '') === 'https' && ! empty($parts['host']) ? (string) $url : $fallback;
    }

    private function validDate(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year) ? $value : null;
    }

    private function markSuccess(object $source, bool $changed): void
    {
        DB::table('ingestion_sources')->where('id', $source->id)->update(['health_status' => 'healthy', 'last_successful_run_at' => now(), 'last_content_change_at' => $changed ? now() : $source->last_content_change_at, 'consecutive_failures' => 0, 'circuit_open_until' => null, 'next_run_at' => now()->addMinutes($source->collection_frequency_minutes), 'updated_at' => now()]);
    }
}
