<?php

namespace App\Modules\Reporting\Presentation;

use App\Modules\Reporting\Application\ReportingQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ReportingController
{
    public function __construct(private ReportingQuery $query) {}

    public function overview(Request $request): JsonResponse
    {
        return $this->query->overview($request);
    }

    public function transactions(Request $request): JsonResponse
    {
        return $this->query->transactions($request);
    }

    public function transaction(string $id): JsonResponse
    {
        return $this->query->transaction($id);
    }
}
