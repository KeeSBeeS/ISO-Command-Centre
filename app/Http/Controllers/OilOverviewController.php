<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\OilSample;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/** Oil analysis home: readings waiting for review, and the latest problems, across the clients this person may see. */
class OilOverviewController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Schema::hasTable('oil_samples'), 404, 'Install the v3.5.0 update first.');
        $user = $request->user();
        $visible = Customer::query()->visibleTo($user)->select('id');
        $base = fn () => OilSample::query()
            ->whereHas('point.asset.plant.site', fn ($q) => $q->whereIn('customer_id', $visible))
            ->with(['point.asset.plant.site.customer', 'creator']);

        $filter = (string) $request->query('show', 'review');
        $query = match ($filter) {
            'drafts' => $base()->where('status', 'draft'),
            'problems' => $base()->where('status', 'approved')->whereIn('severity', ['caution', 'critical']),
            'all' => $base(),
            default => $base()->where('status', 'review'),
        };

        return view('oil.index', [
            'samples' => $query->orderByDesc('sample_date')->orderByDesc('id')->paginate(30)->withQueryString(),
            'filter' => $filter,
            'counts' => [
                'review' => $base()->where('status', 'review')->count(),
                'drafts' => $base()->where('status', 'draft')->count(),
                'problems' => $base()->where('status', 'approved')->whereIn('severity', ['caution', 'critical'])->count(),
            ],
        ]);
    }
}
