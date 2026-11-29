<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\OilApplication;
use App\Models\OilLimit;
use App\Models\SystemSetting;
use App\Oil\Parameters;
use App\Oil\ReportRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Oil settings: limits per application (with overrides per client),
 * the application list, and the report letterhead and footer.
 */
class OilSettingsController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Schema::hasTable('oil_limits'), 404, 'Install the v3.5.0 update first.');
        $applications = OilApplication::orderBy('sort_order')->orderBy('label')->get();
        $application = (string) $request->query('application', $applications->first()?->code ?? 'gearbox');

        return view('oil.settings.index', [
            'applications' => $applications,
            'application' => $application,
            'limits' => OilLimit::where('application', $application)->with('customer')
                ->orderByRaw('customer_id is not null')->orderBy('category')->orderBy('parameter')->get(),
            'customers' => Customer::orderBy('company_name')->get(['id', 'company_name']),
            // Only a letterhead whose file is still there (a missing file would show as a broken image).
            'letterhead' => ($path = SystemSetting::valueFor(ReportRenderer::LETTERHEAD_KEY)) && Storage::exists($path) ? $path : null,
            'footer' => SystemSetting::valueFor(ReportRenderer::FOOTER_KEY, ''),
        ]);
    }

    public function storeLimit(Request $request)
    {
        $data = $this->validatedLimit($request);
        OilLimit::updateOrCreate(
            ['application' => $data['application'], 'parameter' => $data['parameter'], 'customer_id' => $data['customer_id']],
            $data
        );

        return redirect()->route('oil.settings.index', ['application' => $data['application']])->with('success', 'Limit saved. Readings already approved keep the limits they were judged with.');
    }

    public function updateLimit(Request $request, OilLimit $limit)
    {
        $limit->update($this->validatedLimit($request, $limit));

        return redirect()->route('oil.settings.index', ['application' => $limit->application])->with('success', 'Limit saved. Readings already approved keep the limits they were judged with.');
    }

    public function destroyLimit(OilLimit $limit)
    {
        $limit->delete();

        return redirect()->route('oil.settings.index', ['application' => $limit->application])->with('success', 'Limit removed.');
    }

    public function storeApplication(Request $request)
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:120', Rule::unique('oil_applications', 'label')]]);
        $code = Str::slug($data['label'], '_') ?: 'application';
        for ($base = $code, $i = 2; OilApplication::where('code', $code)->exists(); $i++) {
            $code = $base.'_'.$i;
        }
        OilApplication::create(['code' => mb_substr($code, 0, 40), 'label' => $data['label'], 'sort_order' => 500, 'is_active' => true]);

        return redirect()->route('oil.settings.index', ['application' => $code])->with('success', 'Application added. Now add its limits.');
    }

    public function updateApplication(Request $request, OilApplication $application)
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:120', Rule::unique('oil_applications', 'label')->ignore($application->id)]]);
        $application->update($data + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Application saved.');
    }

    public function saveReport(Request $request)
    {
        $request->validate([
            'letterhead' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:4096'],
            'footer' => ['nullable', 'string', 'max:1000'],
        ], ['letterhead.max' => 'The letterhead image must be under 4 MB.']);

        if ($request->hasFile('letterhead')) {
            $old = SystemSetting::valueFor(ReportRenderer::LETTERHEAD_KEY);
            $path = $request->file('letterhead')->store('oil-settings');
            $this->setting(ReportRenderer::LETTERHEAD_KEY, 'Oil report letterhead', $path);
            if ($old && $old !== $path) {
                Storage::delete($old);
            }
        }
        if ($request->boolean('remove_letterhead')) {
            Storage::delete((string) SystemSetting::valueFor(ReportRenderer::LETTERHEAD_KEY));
            $this->setting(ReportRenderer::LETTERHEAD_KEY, 'Oil report letterhead', null);
        }
        $this->setting(ReportRenderer::FOOTER_KEY, 'Oil report footer', $request->input('footer'));

        return back()->with('success', 'Report settings saved. New and remade reports use them.');
    }

    public function letterhead()
    {
        $path = SystemSetting::valueFor(ReportRenderer::LETTERHEAD_KEY);
        abort_unless($path && Storage::exists($path), 404);

        return Storage::response($path);
    }

    private function setting(string $key, string $label, ?string $value): void
    {
        SystemSetting::updateOrCreate(['key' => $key], [
            'group' => 'Oil reports', 'label' => $label, 'value' => $value, 'type' => 'text', 'is_core' => false, 'sort_order' => 10,
        ]);
    }

    private function validatedLimit(Request $request, ?OilLimit $limit = null): array
    {
        $data = $request->validate([
            'application' => [$limit ? 'nullable' : 'required', Rule::in(OilApplication::pluck('code')->all())],
            'parameter' => [$limit ? 'nullable' : 'required', Rule::in(Parameters::all())],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'direction' => ['required', Rule::in(array_keys(OilLimit::DIRECTIONS))],
            'unit' => ['nullable', 'string', 'max:20'],
            'caution_max' => ['nullable', 'numeric'],
            'critical_max' => ['nullable', 'numeric'],
            'caution_min' => ['nullable', 'numeric'],
            'critical_min' => ['nullable', 'numeric'],
            'band_caution_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'band_critical_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'source' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        if ($limit) {
            unset($data['application'], $data['parameter'], $data['customer_id']);
        } else {
            $data['category'] = Parameters::category($data['parameter']);
            $data['unit'] ??= Parameters::unit($data['parameter']);
        }

        // Keep only the levels that matter for the chosen direction.
        $keep = ['upper' => ['caution_max', 'critical_max'], 'lower' => ['caution_min', 'critical_min'],
            'band' => ['caution_min', 'caution_max', 'critical_min', 'critical_max', 'band_caution_pct', 'band_critical_pct']][$data['direction']];
        foreach (['caution_max', 'critical_max', 'caution_min', 'critical_min', 'band_caution_pct', 'band_critical_pct'] as $field) {
            if (! in_array($field, $keep, true)) {
                $data[$field] = null;
            }
        }

        $check = fn ($a, $b) => $data[$a] !== null && $data[$b] !== null;
        if ($data['direction'] === 'upper' && $check('caution_max', 'critical_max') && $data['critical_max'] < $data['caution_max']) {
            throw ValidationException::withMessages(['critical_max' => 'For "too high is bad", the critical level must be at or above the caution level.']);
        }
        if ($data['direction'] === 'lower' && $check('caution_min', 'critical_min') && $data['critical_min'] > $data['caution_min']) {
            throw ValidationException::withMessages(['critical_min' => 'For "too low is bad", the critical level must be at or below the caution level.']);
        }

        return $data;
    }
}
