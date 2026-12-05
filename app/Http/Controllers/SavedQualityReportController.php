<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SavedQualityReportController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today'],
        ]);

        if (CarbonImmutable::parse($data['to'])->greaterThan(CarbonImmutable::parse($data['from'])->addDays(365))) {
            throw ValidationException::withMessages(['to' => 'Choose a period of up to 366 days.']);
        }

        DB::table('saved_quality_reports')->upsert([
            ...$data,
            'user_id' => $request->user()->id,
        ], ['user_id', 'name'], ['from', 'to']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Report dates saved.']);

        return to_route('reports.index', ['from' => $data['from'], 'to' => $data['to']]);
    }

    public function destroy(Request $request, int $report): RedirectResponse
    {
        $deleted = DB::table('saved_quality_reports')->where('user_id', $request->user()->id)->where('id', $report)->delete();
        abort_if($deleted === 0, 404);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Saved report removed.']);

        return back();
    }
}
