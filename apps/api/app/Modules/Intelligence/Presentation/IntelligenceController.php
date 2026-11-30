<?php

namespace App\Modules\Intelligence\Presentation;

use App\Modules\CondoRadar\Application\Discovery;
use App\Modules\Identity\Domain\FeatureEntitlements;
use App\Modules\Intelligence\Application\FinancialCalculator;
use App\Modules\PropertyRadar\Application\DiscoveryQuery;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class IntelligenceController
{
    public function __construct(private FeatureEntitlements $features, private DiscoveryQuery $properties) {}

    public function calculate(Request $request, string $kind, FinancialCalculator $calculator): JsonResponse
    {
        $rules = match ($kind) {
            'mortgage' => ['principal_minor' => ['required', 'integer', 'min:1', 'max:900000000000000'], 'annual_rate_bps' => ['required', 'integer', 'min:0', 'max:6000'], 'term_months' => ['required', 'integer', 'min:1', 'max:600']],
            'equity' => ['price_minor' => ['required', 'integer', 'min:1', 'max:900000000000000'], 'reservation_fee_minor' => ['sometimes', 'integer', 'min:0', 'max:900000000000000'], 'equity_bps' => ['required', 'integer', 'min:0', 'max:10000'], 'equity_months' => ['required', 'integer', 'min:1', 'max:600']],
            'acquisition' => ['price_minor' => ['required', 'integer', 'min:1', 'max:900000000000000'], ...array_fill_keys(['closing_costs_minor', 'renovation_minor', 'furnishing_minor', 'insurance_minor', 'taxes_minor'], ['sometimes', 'integer', 'min:0', 'max:900000000000000'])],
            'rental' => ['price_minor' => ['required', 'integer', 'min:1', 'max:900000000000000'], 'monthly_rent_minor' => ['required', 'integer', 'min:0', 'max:900000000000000'], 'vacancy_bps' => ['sometimes', 'integer', 'min:0', 'max:10000'], 'monthly_costs_minor' => ['sometimes', 'integer', 'min:0', 'max:900000000000000']],
            default => abort(404),
        };
        $values = $request->validate($rules);
        $data = $calculator->calculate($kind, $values);

        return ApiResponse::success(['kind' => $kind, 'currency' => 'PHP', 'data' => $data, 'assumptions' => ['All monetary amounts are integer minor units (centavos). Inputs are user-supplied estimates; actual lender, tax, insurance, association, vacancy and closing terms may differ. No return or appreciation is guaranteed.']]);
    }

    public function history(Request $request, string $id): JsonResponse
    {
        $filters = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:250'], 'cursor' => ['nullable', 'string', 'max:2048']]);
        $from = $filters['from'] ?? now()->subDays(config('intelligence.history_max_days'))->toDateString();
        $to = $filters['to'] ?? now()->toDateString();
        abort_if(now()->parse($from)->diffInDays(now()->parse($to)) > config('intelligence.history_max_days'), 422, 'Choose a shorter history range.');
        $listing = $this->properties->published()->where('l.public_id', $id)->first(['l.id', 'l.asking_price_minor', 'l.published_at', 'l.created_at', 'l.last_checked_at', 'l.source_id']);
        abort_if($listing === null, 404);
        $query = DB::table('listing_price_history as h')->join('property_sources as s', 's.id', '=', $listing->source_id)->join('property_listings as l', 'l.id', '=', 'h.listing_id')->where('h.listing_id', $listing->id);
        $query->where('h.recorded_at', '>=', $from.' 00:00:00+08')->where('h.recorded_at', '<', now()->parse($to)->addDay()->toDateString().' 00:00:00+08');
        $page = $query->select(['h.public_id', 'h.amount_minor', 'h.currency', 'h.reason', 'h.recorded_at', 's.name as source', 'l.original_url as source_reference'])->orderByDesc('h.recorded_at')->orderByDesc('h.id')->cursorPaginate((int) ($filters['per_page'] ?? 50));
        $first = DB::table('listing_price_history')->where('listing_id', $listing->id)->orderBy('recorded_at')->orderBy('id')->first(['amount_minor', 'recorded_at']);
        $latest = DB::table('listing_price_history')->where('listing_id', $listing->id)->orderByDesc('recorded_at')->orderByDesc('id')->first(['amount_minor', 'recorded_at']);
        $original = $first?->amount_minor;
        $current = $listing->asking_price_minor;
        $delta = $original !== null && $current !== null ? (int) $current - (int) $original : null;

        $firstSeen = $listing->published_at ?? $listing->created_at;
        $lastSeen = $listing->last_checked_at ?? $latest?->recorded_at;

        return ApiResponse::success(['history' => $page->items(), 'pagination' => ['next_cursor' => $page->nextCursor()?->encode(), 'previous_cursor' => $page->previousCursor()?->encode(), 'per_page' => $page->perPage()], 'summary' => ['original_observed_asking_price_minor' => $original, 'latest_observed_asking_price_minor' => $current, 'price_change_minor' => $delta, 'price_change_bps' => $original > 0 && $delta !== null ? intdiv($delta * 10000, (int) $original) : null, 'first_seen_at' => $firstSeen, 'last_seen_at' => $lastSeen, 'days_observed' => $firstSeen && $lastSeen ? (int) now()->parse($firstSeen)->diffInDays(now()->parse($lastSeen)) : 0, 'price_type' => 'asking price; not a completed transaction price']]);
    }

    public function comparables(Request $request): JsonResponse
    {
        $input = $request->validate(['listing' => ['required', 'ulid'], 'per_page' => ['sometimes', 'integer', 'min:3', 'max:50']]);
        $subject = $this->properties->published()->where('l.public_id', $input['listing'])->first(['l.id', 'l.asking_price_minor', 'l.published_at', 'p.id as property_id', 'p.property_type_id', 'p.floor_area', 'p.lot_area', 'loc.city_id']);
        abort_if($subject === null, 404);
        $q = $this->properties->published()->where('p.property_type_id', $subject->property_type_id)->where('loc.city_id', $subject->city_id)->whereNotNull('l.asking_price_minor')->where('l.id', '<>', $subject->id)->where('l.published_at', '>=', now()->subDays(365))->whereNull('p.archived_at');
        $q->whereRaw('p.id <> ?', [$subject->property_id]);
        if ($subject->floor_area) {
            $q->whereBetween('p.floor_area', [$subject->floor_area * 0.7, $subject->floor_area * 1.3]);
        }
        if ($subject->lot_area) {
            $q->whereBetween('p.lot_area', [$subject->lot_area * 0.7, $subject->lot_area * 1.3]);
        }
        $rows = $q->select(['l.public_id', 'l.title', 'l.asking_price_minor', 'l.published_at', 'p.floor_area', 'p.lot_area', 'p.bedrooms', 't.name as property_type'])->orderByDesc('l.published_at')->limit((int) ($input['per_page'] ?? 20))->get();
        $prices = $rows->pluck('asking_price_minor')->map(fn ($v) => (int) $v)->sort()->values();
        $sample = $prices->count();
        $median = $sample ? intdiv($prices[intdiv($sample - 1, 2)] + $prices[intdiv($sample, 2)] + 1, 2) : null;
        $pricePerSqm = $rows->filter(fn ($row) => $row->floor_area !== null && (float) $row->floor_area > 0)->map(fn ($row) => (int) round((int) $row->asking_price_minor / (float) $row->floor_area))->sort()->values();
        $medianPricePerSqm = $pricePerSqm->count() ? intdiv($pricePerSqm[intdiv($pricePerSqm->count() - 1, 2)] + $pricePerSqm[intdiv($pricePerSqm->count(), 2)] + 1, 2) : null;
        $confidence = $sample >= 10 ? 'high' : ($sample >= 5 ? 'medium' : ($sample >= 3 ? 'low' : 'insufficient'));

        return ApiResponse::success(['method' => 'same city and property type; comparable area within 30%; published in the last 365 days', 'estimate_type' => 'asking-price comparison; not a certified valuation', 'sample_size' => $sample, 'median_asking_price_minor' => $sample >= 3 ? $median : null, 'median_price_per_sqm_minor' => $sample >= 3 ? $medianPricePerSqm : null, 'asking_price_range_minor' => $sample >= 3 ? ['min' => $prices->first(), 'max' => $prices->last()] : null, 'confidence' => $confidence, 'comparables' => $rows]);
    }

    public function market(Request $request): JsonResponse
    {
        $filters = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'], 'city' => ['required', 'ulid'], 'type' => ['required', 'ulid'], 'transaction' => ['required', Rule::in(['sale', 'rent'])], 'resolution' => ['sometimes', Rule::in(['day'])]]);
        abort_if(now()->parse($filters['from'])->diffInDays(now()->parse($filters['to'])) > config('intelligence.market_max_days'), 422, 'Choose a shorter market date range.');
        $cacheKey = 'intelligence:market:'.hash('sha256', json_encode($filters));
        $rows = Cache::remember($cacheKey, config('intelligence.market_cache_seconds'), function () use ($filters) {
            return DB::table('intelligence_market_daily as m')->join('geography_cities as c', 'c.id', '=', 'm.city_id')->join('property_types as t', 't.id', '=', 'm.property_type_id')
                ->where('c.public_id', $filters['city'])->where('t.public_id', $filters['type'])->whereBetween('m.observed_on', [$filters['from'], $filters['to']])->where('m.transaction_type', $filters['transaction'])
                ->orderBy('m.observed_on')->limit(1100)->get(['m.observed_on as period', 'm.listing_count', 'm.new_listing_count', 'm.price_reduction_count', 'm.median_asking_price_minor', 'm.median_price_per_sqm_minor']);
        });

        return ApiResponse::success(['data' => $rows, 'source' => 'precomputed daily asking-price snapshots', 'notice' => 'This daily series is bounded to one city and property type. Asking prices describe active offers, not completed sales. Missing data is not zero.']);
    }

    public function score(Request $request): JsonResponse
    {
        $input = $request->validate(['listing' => ['required', 'ulid'], 'profile' => ['required', Rule::in(array_keys(config('intelligence.profiles')))]]);
        $row = $this->properties->published()->where('l.public_id', $input['listing'])->first(['l.id', 'l.asking_price_minor', 'l.last_checked_at', 'l.published_at', 'p.floor_area', 'p.lot_area', 'p.bedrooms', 'p.bathrooms', 'loc.coordinate_confidence']);
        abort_if($row === null, 404);
        $weights = config('intelligence.profiles.'.$input['profile']);
        $components = [];
        $missing = [];
        $evidence = [];
        $completeness = (int) round((count(array_filter([$row->asking_price_minor, $row->floor_area, $row->lot_area, $row->bedrooms, $row->bathrooms], fn ($v) => $v !== null)) / 5) * 100);
        $components['completeness'] = $completeness;
        $evidence['completeness'] = ['known_fields' => 5 - count(array_filter([$row->asking_price_minor, $row->floor_area, $row->lot_area, $row->bedrooms, $row->bathrooms], fn ($v) => $v === null)), 'total_fields' => 5];
        $fresh = $row->last_checked_at ? max(0, 100 - (int) now()->parse($row->last_checked_at)->diffInDays(now())) : null;
        if ($fresh === null) {
            $missing[] = 'Listing verification recency is unknown.';
        } else {
            $components['confidence'] = $fresh;
            $evidence['confidence'] = ['days_since_check' => now()->parse($row->last_checked_at)->diffInDays(now())];
        }
        if (in_array('price', $weights, true) || isset($weights['price'])) {
            $missing[] = 'A sufficient comparable sample is not configured for price competitiveness.';
        }
        if (isset($weights['payment'])) {
            $missing[] = 'Verified financing terms are not available in the property listing record.';
        }
        if (isset($weights['rental'])) {
            $missing[] = 'Verified rental history is not available.';
        }
        $weightTotal = array_sum(array_intersect_key($weights, $components));
        $score = $weightTotal ? (int) round(array_sum(array_map(fn ($key) => $components[$key] * $weights[$key], array_keys($components))) / $weightTotal) : null;

        return ApiResponse::success(['profile' => $input['profile'], 'score' => $score, 'components' => $components, 'weights' => $weights, 'evidence' => $evidence, 'missing_information' => $missing, 'confidence' => $score === null ? 'insufficient' : ($weightTotal >= 70 ? 'medium' : 'low'), 'calculation_version' => config('intelligence.score_version'), 'risk_notice' => 'Unknown risks are not scored as low risk. Paid placement does not affect this score.']);
    }

    public function assistant(Request $request): JsonResponse
    {
        $input = $request->validate(['query' => ['required', 'string', 'min:5', 'max:500']]);
        $user = $request->user();
        $this->features->consume($user, 'ai.allowance');
        $text = mb_strtolower($input['query']);
        $filters = [];
        $isCondo = (bool) preg_match('/\b(condo|minium|condominium)\b/u', $text);
        if ($isCondo) {
            $filters['category'] = 'residential';
        }
        if (preg_match('/\bforeclos(?:ed|ure)\b/u', $text)) {
            $filters['foreclosed'] = true;
        }
        if (preg_match('/\bfor rent|rental\b/u', $text)) {
            $filters['transaction'] = 'rent';
        } elseif (preg_match('/\bfor sale|sale\b/u', $text)) {
            $filters['transaction'] = 'sale';
        }
        if (preg_match('/(?:below|under|less than)\s*(?:php\s*)?([0-9,.]+)\s*(million|m|thousand|k)?/u', $text, $m)) {
            $filters['max_price'] = $this->parseMoney((string) $m[1], $m[2] ?? '');
        }
        if (preg_match('/(?:lot area|lot)(?:\s+of)?\s*(?:at least|minimum|min\.?|over)?\s*([0-9,.]+)\s*(?:sqm|square meters?)?/u', $text, $m)) {
            $filters['min_lot'] = (float) str_replace(',', '', $m[1]);
        }
        if (preg_match('/(?:monthly equity|equity)\s*(?:below|under|less than)\s*(?:php\s*)?([0-9,.]+)\s*(k|thousand)?/u', $text, $m)) {
            $filters['max_monthly_equity_minor'] = $this->parseMoney((string) $m[1], $m[2] ?? '');
        }
        if (preg_match('/\bin\s+([a-z][a-z .-]{1,60})/u', $text, $m)) {
            $city = trim(preg_split('/\b(?:with|below|under|and)\b/u', $m[1])[0]);
            $found = DB::table('geography_cities')->whereRaw('lower(name)=?', [$city])->value('public_id');
            if (! $found) {
                $matches = DB::table('geography_cities')->whereRaw('lower(name) like ?', [$city.'%'])->limit(2)->pluck('public_id');
                if ($matches->count() === 1) {
                    $found = $matches[0];
                }
            }
            if (! $found) {
                throw ValidationException::withMessages(['query' => 'The location could not be matched to an official city record.']);
            }
            $filters['location'] = $found;
        }
        $allowed = ['category', 'foreclosed', 'transaction', 'max_price', 'min_lot', 'max_monthly_equity_minor', 'location'];
        $filters = array_intersect_key($filters, array_flip($allowed));
        if ($isCondo) {
            $condoFilters = ['per_page' => 12];
            if (isset($filters['max_price'])) {
                $condoFilters['max_price'] = $filters['max_price'];
            }
            if (isset($filters['max_monthly_equity_minor'])) {
                $condoFilters['max_monthly_equity'] = $filters['max_monthly_equity_minor'];
            }
            if (isset($filters['location'])) {
                $condoFilters['city'] = $filters['location'];
            }
            $response = app(Discovery::class)->index(Request::create('/api/v1/condos', 'GET', $condoFilters));
        } else {
            $catalogFilters = array_intersect_key($filters, array_flip(['transaction', 'foreclosed', 'max_price', 'min_lot', 'location']));
            $catalogFilters['per_page'] = 12;
            $feedRequest = Request::create('/api/v1/properties', 'GET', $catalogFilters);
            $parsed = $this->properties->filters($feedRequest);
            $page = $this->properties->lightweight($this->properties->filtered($parsed))->orderByDesc('l.published_at')->orderByDesc('l.id')->cursorPaginate(12);
            $response = ApiResponse::page($page, fn ($row) => ApiResponse::publicIdentifier($row));
        }

        return ApiResponse::success(['interpreted_filters' => $filters, 'results' => $response->getData(true), 'message' => 'Results include published records only. No listing or investment claim is generated without a matching source-backed record.']);
    }

    public function savedSearches(Request $request): JsonResponse
    {
        $rows = DB::table('intelligence_saved_searches')->where('user_id', $request->user()->id)->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get(['public_id', 'name', 'application', 'filters', 'alert_frequency', 'active', 'created_at'])->map(function ($row) {
            $row->id = $row->public_id;
            unset($row->public_id);
            $row->filters = json_decode($row->filters, true) ?: [];

            return $row;
        });

        return ApiResponse::success(['data' => $rows]);
    }

    public function deleteSavedSearch(Request $request, string $id): JsonResponse
    {
        $deleted = DB::table('intelligence_saved_searches')->where('public_id', $id)->where('user_id', $request->user()->id)->delete();
        abort_unless($deleted === 1, 404);

        return ApiResponse::success(['message' => 'Saved search removed.']);
    }

    public function saveSearch(Request $request): JsonResponse
    {
        $user = $request->user();
        $input = $request->validate(['name' => ['required', 'string', 'max:120'], 'application' => ['required', Rule::in(['property', 'condo'])], 'filters' => ['required', 'array'], 'filters.q' => ['sometimes', 'string', 'max:120'], 'filters.transaction' => ['sometimes', Rule::in(['sale', 'rent', 'auction'])], 'filters.category' => ['sometimes', Rule::in(['residential', 'land', 'commercial'])], 'filters.location' => ['sometimes', 'ulid'], 'filters.type' => ['sometimes', 'ulid'], 'filters.min_price' => ['sometimes', 'integer', 'min:0', 'max:900000000000000'], 'filters.max_price' => ['sometimes', 'integer', 'min:0', 'max:900000000000000'], 'filters.min_lot' => ['sometimes', 'numeric', 'min:0', 'max:999999999999'], 'filters.max_floor' => ['sometimes', 'numeric', 'min:0', 'max:999999999999'], 'filters.max_monthly_equity' => ['sometimes', 'integer', 'min:0', 'max:900000000000000'], 'alert_frequency' => ['required', Rule::in(['immediate', 'daily', 'weekly', 'off'])]]);
        abort_if(($input['application'] === 'property' && isset($input['filters']['max_monthly_equity'])) || ($input['application'] === 'condo' && array_intersect(array_keys($input['filters']), ['transaction', 'category', 'min_lot', 'max_floor']) !== []), 422, 'A saved filter is not supported by the selected application.');
        $safeFilters = array_intersect_key($input['filters'], array_flip(['q', 'transaction', 'category', 'location', 'type', 'min_price', 'max_price', 'min_lot', 'max_floor', 'max_monthly_equity']));
        $limit = (int) (collect($this->features->forUser($user))->firstWhere('key', 'saved_searches.limit')['value'] ?? 0);
        $interval = $this->features->minimumInterval($user, 'alerts.minimum_interval_minutes');
        $minutes = match ($input['alert_frequency']) {
            'immediate' => 0,'daily' => 1440,'weekly' => 10080,default => PHP_INT_MAX
        };
        abort_if($input['alert_frequency'] !== 'off' && $minutes < $interval, 403, 'Your entitlement requires a longer alert interval.');
        $id = DB::transaction(function () use ($user, $input, $limit, $safeFilters) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $count = DB::table('intelligence_saved_searches')->where('user_id', $user->id)->count();
            abort_if($count >= $limit, 403, 'Saved search entitlement limit reached.');

            return DB::table('intelligence_saved_searches')->insertGetId(['public_id' => strtolower((string) Str::ulid()), 'user_id' => $user->id, 'name' => $input['name'], 'application' => $input['application'], 'filters' => json_encode($safeFilters, JSON_THROW_ON_ERROR), 'alert_frequency' => $input['alert_frequency'], 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        });

        return ApiResponse::success(['id' => DB::table('intelligence_saved_searches')->where('id', $id)->value('public_id')], 201);
    }

    private function parseMoney(string $amount, string $unit): int
    {
        $digits = str_replace(',', '', trim($amount));
        $factor = in_array(mb_strtolower($unit), ['million', 'm'], true) ? 1_000_000 : (in_array(mb_strtolower($unit), ['thousand', 'k'], true) ? 1_000 : 1);
        if (! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/', $digits)) {
            return 0;
        }
        [$whole,$fraction] = array_pad(explode('.', $digits, 2), 2, '');
        $whole = (int) $whole;
        if ($whole > intdiv(900_000_000_000_000, $factor * 100)) {
            throw ValidationException::withMessages(['query' => 'The requested amount is outside the supported range.']);
        }

        return ($whole * 100 + (int) str_pad($fraction, 2, '0')) * $factor;
    }
}
