<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * All report amounts are integer minor units, grouped by currency.
 */
final class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    /** Dashboard summary: outstanding, overdue and paid this month. */
    public function summary(): JsonResponse
    {
        return response()->json(['data' => $this->reports->summary(), 'as_of' => CarbonImmutable::today()->toDateString()]);
    }

    /**
     * Aged receivables.
     *
     * Open balances by days past due: current (not yet due), 0-30, 31-60, 61-90, 90+.
     */
    public function agedReceivables(Request $request): JsonResponse
    {
        $request->validate(['as_of' => ['nullable', 'date_format:Y-m-d']]);
        $asOf = $request->filled('as_of') ? CarbonImmutable::parse($request->string('as_of')->toString()) : CarbonImmutable::today();

        return response()->json(['data' => $this->reports->agedReceivables($asOf), 'as_of' => $asOf->toDateString()]);
    }

    /** Revenue (payments received) by month for a year. */
    public function revenue(Request $request): JsonResponse
    {
        $request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']]);
        $year = $request->integer('year', CarbonImmutable::today()->year);

        return response()->json(['data' => $this->reports->revenueByMonth($year), 'year' => $year]);
    }
}
