<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MisPlan;
use App\Models\MisReferralSchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MisPlanController extends Controller
{
    public function index()
    {
        $plans = MisPlan::orderBy('deposit_amount')->orderBy('id')->paginate(20);

        return view('admin.mis_plans.index', compact('plans'));
    }

    public function create()
    {
        return view('admin.mis_plans.form', [
            'plan' => new MisPlan(['monthly_rate' => '1.25', 'is_active' => false]),
            'misRates' => MisReferralSchedule::ratesFor(today()),
        ]);
    }

    public function store(Request $request)
    {
        MisPlan::create($this->validatedTerms($request));

        return redirect()->route('admin.mis_plans.index')->with('success', 'Success|MIS plan created.');
    }

    public function edit(MisPlan $misPlan)
    {
        return view('admin.mis_plans.form', ['plan' => $misPlan, 'misRates' => MisReferralSchedule::ratesFor(today())]);
    }

    public function update(Request $request, MisPlan $misPlan)
    {
        $terms = $this->validatedTerms($request);
        DB::transaction(function () use ($misPlan, $terms) {
            $current = MisPlan::lockForUpdate()->findOrFail($misPlan->id);
            $current->fill($terms);
            if ($current->isDirty()) {
                $current->revision++;
                $current->save();
            }
        }, 3);

        return redirect()->route('admin.mis_plans.index')->with('success', 'Success|MIS plan updated.');
    }

    private function validatedTerms(Request $request): array
    {
        $terms = $request->validate([
            'name' => 'required|string|max:120',
            'deposit_amount' => 'required|integer|min:1|max:4294967295',
            'monthly_rate' => 'required|numeric|decimal:0,6|gt:0|max:100',
            'duration_months' => 'required|integer|min:1|max:65535',
            'is_active' => 'required|boolean',
        ]);

        if ((new MisPlan($terms))->monthlyIncome() < 1) {
            throw ValidationException::withMessages(['monthly_rate' => 'The monthly income must be at least ₹1.']);
        }

        return $terms;
    }
}
