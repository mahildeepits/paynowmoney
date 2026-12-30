<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MisReferralSchedule;
use App\Models\ReferralSetting;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReferralSettingController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $settings = ReferralSetting::whereNotIn('type', ['ACTIVATION', 'MIS'])->orderBy('type')->orderBy('level')->get();
        $activationLevels = array_keys(ReferralSetting::DEFAULT_ACTIVATION_RATES);
        $activationRates = ReferralSetting::activationRates();
        $misRates = MisReferralSchedule::ratesFor(today());
        $misSchedules = MisReferralSchedule::where('effective_on', '>', today()->toDateString())
            ->orderBy('effective_on')->get();

        return view('admin.referral-settings.index', compact('settings', 'activationLevels', 'activationRates', 'misRates', 'misSchedules'));
    }

    public function updateActivation(Request $request)
    {
        $levels = array_keys(ReferralSetting::DEFAULT_ACTIVATION_RATES);
        $rates = $request->validate([
            'activation_percentages' => ['required', 'array:' . implode(',', $levels), 'size:' . count($levels)],
            'activation_percentages.*' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999.99'],
        ])['activation_percentages'];

        $settings = [];
        foreach ($levels as $level) {
            $settings[] = ['type' => 'ACTIVATION', 'level' => $level, 'percentage' => $rates[$level]];
        }

        ReferralSetting::upsert($settings, ['type', 'level'], ['percentage']);

        return redirect()->route('admin.referral-settings.index')
            ->with('success', 'Success|Activation income percentages saved.');
    }

    public function updateMis(Request $request)
    {
        $levels = ReferralSetting::MIS_LEVELS;
        $data = $request->validate([
            'mis_effective_on' => ['required', 'date_format:Y-m-d', 'after:today'],
            'mis_percentages' => ['required', 'array:' . implode(',', $levels), 'size:' . count($levels)],
            'mis_percentages.*' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
        ]);

        $rates = [];
        foreach ($levels as $level) {
            $rates[$level] = $data['mis_percentages'][$level];
        }

        MisReferralSchedule::updateOrCreate(['effective_on' => $data['mis_effective_on']], ['percentages' => $rates]);

        return redirect()->to(route('admin.referral-settings.index') . '#mis-referral-settings')
            ->with('success', 'Success|MIS referral percentages scheduled.');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $types = array_diff(ReferralSetting::TYPES, ['ACTIVATION']);
        return view('admin.referral-settings.create', compact('types'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'type' => ['required', Rule::in(ReferralSetting::TYPES)],
            'level' => ['required', 'array'],
            'level.*' => ['required', 'integer', 'min:1'],
            'percentage' => ['required', 'array'],
            'percentage.*' => ['required', 'numeric', 'min:0'],
        ]);

        $type = $request->type;
        $levels = $request->level;
        $percentages = $request->percentage;

        // Check for duplicates in the submitted array
        if (count($levels) !== count(array_unique($levels))) {
            return back()->withInput()->with('error', 'Error|Duplicate levels found in your input.');
        }

        // Check for duplicates in the database
        $existingLevels = ReferralSetting::where('type', $type)->whereIn('level', $levels)->pluck('level')->toArray();
        if (count($existingLevels) > 0) {
            $duplicateList = implode(', ', $existingLevels);
            return back()->withInput()->with('error', "Error|The following levels already exist for type {$type}: {$duplicateList}");
        }

        try {
            foreach ($levels as $index => $level) {
                ReferralSetting::create([
                    'type' => $type,
                    'level' => $level,
                    'percentage' => $percentages[$index],
                ]);
            }
            return redirect()->route('admin.referral-settings.index')->with('success', 'Success|Referral settings saved successfully.');
        } catch (\Throwable $th) {
            return back()->withInput()->with('error', 'Error|' . $th->getMessage());
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        try {
            $setting = ReferralSetting::where('type', '!=', 'MIS')->findOrFail($id);
            $setting->delete();
            return redirect()->route('admin.referral-settings.index')->with('success', 'Success|Referral setting deleted successfully.');
        } catch (\Throwable $th) {
            return back()->with('error', 'Error|' . $th->getMessage());
        }
    }
}
