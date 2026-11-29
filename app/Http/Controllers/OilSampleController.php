<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesClientAccess;
use App\Models\ClientAsset;
use App\Models\ClientPlant;
use App\Models\Customer;
use App\Models\OilSample;
use App\Models\OilSamplePoint;
use App\Oil\Parameters;
use App\Oil\ReportRenderer;
use App\Oil\TrendService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Oil readings: entered (draft), sent for review, approved into a report.
 * Values are judged against the limits every time they are saved.
 */
class OilSampleController extends Controller
{
    use ScopesClientAccess;

    /** "Add oil analysis" on a plant or asset: pick the asset and sample point first. */
    public function start(Request $request, Customer $customer, ClientPlant $plant)
    {
        $this->requireOil();
        $site = $this->authorizePlant($request, $customer, $plant);
        $assets = $plant->assets()->with('samplePoints')->get();
        $chosen = $request->filled('asset') ? $assets->firstWhere('id', (int) $request->query('asset')) : null;

        return view('oil.samples.start', compact('customer', 'site', 'plant', 'assets', 'chosen'));
    }

    public function create(Request $request, Customer $customer, OilSamplePoint $point)
    {
        $this->requireOil();
        $asset = $this->authorizePoint($request, $customer, $point);

        return view('oil.samples.form', $this->formData($customer, $asset, $point, new OilSample(['sample_date' => today(), 'status' => 'draft']), []));
    }

    public function store(Request $request, Customer $customer, OilSamplePoint $point)
    {
        $this->requireOil();
        $this->authorizePoint($request, $customer, $point);
        [$details, $values] = $this->validated($request);

        $sample = DB::transaction(function () use ($point, $details, $values, $request) {
            $sample = $point->samples()->create($details + ['source' => 'manual', 'status' => 'draft', 'created_by' => $request->user()->id]);
            $sample->saveValues($values);

            return $sample;
        });

        if ($request->input('then') === 'review') {
            $sample->update(['status' => 'review']);

            return redirect()->route('oil.samples.show', [$customer, $sample])->with('success', 'Reading saved and sent for review.');
        }

        return redirect()->route('oil.samples.show', [$customer, $sample])->with('success', 'Reading saved as a draft.');
    }

    public function show(Request $request, Customer $customer, OilSample $sample, TrendService $trends)
    {
        $this->requireOil();
        $point = $this->authorizeSample($request, $customer, $sample);
        $sample->load(['values', 'creator', 'approver']);
        $previous = $sample->previous();
        $asset = $point->asset;

        return view('oil.samples.show', [
            'customer' => $customer, 'site' => $asset->plant->site, 'plant' => $asset->plant, 'asset' => $asset, 'point' => $point,
            'sample' => $sample, 'previous' => $previous, 'changes' => $trends->compare($sample, $previous),
            'canEdit' => $this->canEdit($request, $sample),
        ]);
    }

    public function edit(Request $request, Customer $customer, OilSample $sample)
    {
        $this->requireOil();
        $point = $this->authorizeSample($request, $customer, $sample);
        abort_unless($this->canEdit($request, $sample), 403, 'Only the person who entered a draft, or a reviewer, can change it. Approved readings must be reopened first.');

        return view('oil.samples.form', $this->formData($customer, $point->asset, $point, $sample, $sample->values->pluck('value', 'parameter')->all()));
    }

    public function update(Request $request, Customer $customer, OilSample $sample)
    {
        $this->requireOil();
        $this->authorizeSample($request, $customer, $sample);
        abort_unless($this->canEdit($request, $sample), 403, 'Only the person who entered a draft, or a reviewer, can change it. Approved readings must be reopened first.');
        [$details, $values] = $this->validated($request);

        DB::transaction(function () use ($sample, $details, $values) {
            $sample->update($details);
            $sample->saveValues($values);
        });
        if ($request->input('then') === 'review' && $sample->status === 'draft') {
            $sample->update(['status' => 'review']);
        }

        return redirect()->route('oil.samples.show', [$customer, $sample])->with('success', 'Reading updated.');
    }

    public function submit(Request $request, Customer $customer, OilSample $sample)
    {
        $this->requireOil();
        $this->authorizeSample($request, $customer, $sample);
        abort_unless($sample->status === 'draft', 422, 'This reading is not a draft.');
        $sample->update(['status' => 'review']);

        return back()->with('success', 'Sent for review.');
    }

    /** Approves the reading: report number, interpretation and the PDF report. */
    public function approve(Request $request, Customer $customer, OilSample $sample, ReportRenderer $renderer)
    {
        $this->requireOil();
        $this->authorizeSample($request, $customer, $sample);
        abort_if($sample->status === 'approved', 422, 'Already approved.');
        $data = $request->validate([
            'interpretation' => ['required', 'string', 'max:10000'],
            'recommendations' => ['nullable', 'string', 'max:10000'],
        ], ['interpretation.required' => 'Write the interpretation before approving: it goes on the report.']);

        DB::transaction(function () use ($sample, $data, $request) {
            $sample->update($data + [
                'status' => 'approved',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'report_no' => $sample->report_no ?: $this->nextReportNumber(),
            ]);
        });

        try {
            $sample->update(['report_path' => $renderer->storePdf($sample->fresh())]);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('oil.samples.show', [$customer, $sample])
                ->with('warning', 'Approved as report '.$sample->report_no.', but the PDF could not be made: '.$e->getMessage().' Use "Make PDF again" below.');
        }

        return redirect()->route('oil.samples.show', [$customer, $sample])->with('success', 'Approved. Report '.$sample->report_no.' is ready.');
    }

    /** Takes an approved reading back to review. The report number is kept. */
    public function reopen(Request $request, Customer $customer, OilSample $sample)
    {
        $this->requireOil();
        $this->authorizeSample($request, $customer, $sample);
        abort_unless($sample->status === 'approved', 422, 'Only approved readings can be reopened.');
        $sample->update(['status' => 'review', 'approved_at' => null, 'approved_by' => null]);

        return back()->with('success', 'Reopened for review. Approve it again to issue the corrected report under the same number.');
    }

    public function regenerate(Request $request, Customer $customer, OilSample $sample, ReportRenderer $renderer)
    {
        $this->requireOil();
        $this->authorizeSample($request, $customer, $sample);
        abort_unless($sample->status === 'approved', 422, 'Only approved readings have a report.');
        $sample->update(['report_path' => $renderer->storePdf($sample)]);

        return back()->with('success', 'Report PDF made again.');
    }

    /** The report: the stored PDF, or the same report in the browser with ?view=html. */
    public function report(Request $request, Customer $customer, OilSample $sample, ReportRenderer $renderer)
    {
        $this->requireOil();
        $this->authorizeSample($request, $customer, $sample);
        $approved = $sample->status === 'approved';

        if ($request->query('view') === 'html' || ! $approved) {
            // Drafts can be previewed by people who can review them, never downloaded as a report.
            abort_unless($approved || $request->user()->hasPermission('oil.review'), 403);

            return response($renderer->html($sample));
        }

        abort_unless($sample->report_path && Storage::exists($sample->report_path), 404, 'The report PDF is missing. Use "Make PDF again".');

        return Storage::download($sample->report_path, $sample->report_no.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function destroy(Request $request, Customer $customer, OilSample $sample)
    {
        $this->requireOil();
        $point = $this->authorizeSample($request, $customer, $sample);
        $sample->delete();

        return redirect()->route('oil.points.show', [$customer, $point])->with('success', 'Reading deleted. It can be restored from the client page.');
    }

    private function canEdit(Request $request, OilSample $sample): bool
    {
        $user = $request->user();
        if ($sample->status === 'approved') {
            return false;
        }

        return $user->hasPermission('oil.review')
            || ($sample->status === 'draft' && (int) $sample->created_by === (int) $user->id && $user->hasPermission('oil.create'));
    }

    private function formData(Customer $customer, ClientAsset $asset, OilSamplePoint $point, OilSample $sample, array $values): array
    {
        $previous = $sample->exists ? $sample->previous() : $point->samples()->with('values')->first();

        return [
            'customer' => $customer, 'site' => $asset->plant->site, 'plant' => $asset->plant, 'asset' => $asset, 'point' => $point,
            'sample' => $sample, 'values' => $values,
            'previousValues' => $previous?->values->pluck('value', 'parameter')->all() ?? [],
            'previous' => $previous,
            'groups' => Parameters::grouped(),
        ];
    }

    /** @return array{0: array, 1: array<string, mixed>} reading details, values */
    private function validated(Request $request): array
    {
        $rules = [
            'sample_date' => ['required', 'date', 'before_or_equal:today'],
            'lab_name' => ['nullable', 'string', 'max:120'],
            'lab_sample_no' => ['nullable', 'string', 'max:120'],
            'machine_hours' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'oil_hours' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'iso_code' => ['nullable', 'regex:/^\d{1,2}\/\d{1,2}(\/\d{1,2})?$/'],
            'values' => ['nullable', 'array'],
        ];
        $names = [];
        foreach (Parameters::all() as $parameter) {
            $rules['values.'.$parameter] = ['nullable', 'numeric', 'min:0', 'max:10000000'];
            $names['values.'.$parameter] = Parameters::label($parameter);
        }

        $data = $request->validate($rules, ['iso_code.regex' => 'The ISO 4406 code looks like 19/17/14.'], $names);
        $values = $data['values'] ?? [];
        unset($data['values']);
        $data['oil_changed'] = $request->boolean('oil_changed');

        return [$data, $values];
    }

    private function nextReportNumber(): string
    {
        $prefix = 'OIL-'.now()->format('Y').'-';
        $last = OilSample::withTrashed()->where('report_no', 'like', $prefix.'%')->orderByDesc('report_no')->value('report_no');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 4, '0', STR_PAD_LEFT);
    }
}
