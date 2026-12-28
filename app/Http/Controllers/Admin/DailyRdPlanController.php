<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DailyRdPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DailyRdPlanController extends Controller
{
    public function index()
    {
        $plans = DailyRdPlan::orderBy('duration_months')->orderBy('id')->paginate(20);

        return view('admin.daily_rd.plans', compact('plans'));
    }

    public function create()
    {
        return view('admin.daily_rd.plan_form', ['plan' => new DailyRdPlan([
            'minimum_daily_amount' => 50,
            'maximum_daily_amount' => 1000,
            'daily_amount_step' => 50,
        ])]);
    }

    public function store(Request $request)
    {
        $plan = DailyRdPlan::create($this->validatedTerms($request));

        return redirect()->route('admin.daily_rd_plans.edit', $plan)
            ->with('success', 'Draft saved. Review the amounts before publishing.');
    }

    public function edit(DailyRdPlan $plan)
    {
        return view('admin.daily_rd.plan_form', compact('plan'));
    }

    public function update(Request $request, DailyRdPlan $plan)
    {
        $terms = $this->validatedTerms($request);
        $revision = $request->validate(['revision' => 'required|integer|min:1'])['revision'];
        DB::transaction(function () use ($plan, $terms, $revision) {
            $current = DailyRdPlan::lockForUpdate()->findOrFail($plan->id);
            if ($current->revision !== (int) $revision) {
                throw ValidationException::withMessages(['revision' => 'The plan changed. Reload its terms before editing.']);
            }

            $current->fill($terms);

            if ($current->isDirty()) {
                $current->is_active = false;
                $current->revision++;
                $current->save();
            }
        });

        return back()->with('success', 'Plan saved. Review the current options and publish when ready.');
    }

    public function visibility(Request $request, DailyRdPlan $plan)
    {
        $data = $request->validate([
            'is_active' => 'required|boolean',
            'revision' => 'required|integer|min:1',
        ]);

        DB::transaction(function () use ($data, $plan) {
            $current = DailyRdPlan::lockForUpdate()->findOrFail($plan->id);
            if ($current->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'The plan changed. Review its latest options and try again.']);
            }

            $current->update(['is_active' => $data['is_active']]);
        });

        return back()->with('success', $data['is_active'] ? 'Daily RD plan published.' : 'Daily RD plan deactivated.');
    }

    private function validatedTerms(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'duration_months' => 'required|integer|in:22,44,66',
            'minimum_daily_amount' => 'required|integer|min:1|max:100000',
            'maximum_daily_amount' => 'required|integer|gte:minimum_daily_amount|max:100000',
            'daily_amount_step' => 'required|integer|min:1|max:100000',
            'return_percentage' => 'required|numeric|decimal:0,2|min:0|max:1000',
        ]);

        $range = $data['maximum_daily_amount'] - $data['minimum_daily_amount'];
        if ($range % $data['daily_amount_step'] !== 0 || $range / $data['daily_amount_step'] >= 100) {
            throw ValidationException::withMessages([
                'daily_amount_step' => 'Choose a step that reaches the maximum exactly and produces at most 100 options.',
            ]);
        }

        $data['return_basis_points'] = (int) round($data['return_percentage'] * 100);
        unset($data['return_percentage']);

        return $data;
    }
}
