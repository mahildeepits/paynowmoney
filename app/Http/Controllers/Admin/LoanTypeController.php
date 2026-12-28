<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\LoanType;

class LoanTypeController extends Controller
{
    public function index()
    {
        $loanTypes = LoanType::orderBy('id', 'desc')->get();
        // Return view (Assuming an admin.loan_types.index view will be created)
        // return view('admin.loan_types.index', compact('loanTypes'));
        
        // For now, if views aren't built, we can just return a basic response or we assume standard setup.
        // The prompt says "admin vich ik master banega". Let's provide standard resource methods.
        return view('admin.loan_types.index', compact('loanTypes'));
    }

    public function create()
    {
        return view('admin.loan_types.create');
    }

    public function store(Request $request)
    {
        LoanType::create($this->loanTypeAttributes($request));

        return redirect()->route('admin.loan_types.index')->with('success', 'Loan Type created successfully.');
    }

    public function edit(LoanType $loanType)
    {
        return view('admin.loan_types.edit', compact('loanType'));
    }

    public function update(Request $request, LoanType $loanType)
    {
        $loanType->update($this->loanTypeAttributes($request));

        return redirect()->route('admin.loan_types.index')->with('success', 'Loan Type updated successfully.');
    }

    private function loanTypeAttributes(Request $request): array
    {
        $attributes = $request->validate([
            'name' => 'required|string|max:255',
            'level' => 'required|integer|min:1|max:4294967295',
            'loan_amount' => 'required|numeric|min:0',
            'emi_amount' => 'required|numeric|min:0',
            'total_emis' => 'required|integer|min:1',
            'required_team_users' => 'exclude_if:level,1|required|integer|min:0|max:4294967295',
        ]);

        $attributes['required_team_users'] = $attributes['required_team_users'] ?? null;
        $attributes['payable_amount'] = $attributes['emi_amount'] * $attributes['total_emis'];
        $attributes['status'] = $request->has('status') ? 1 : 0;

        return $attributes;
    }

    public function destroy(LoanType $loanType)
    {
        $loanType->delete();
        return redirect()->route('admin.loan_types.index')->with('success', 'Loan Type deleted successfully.');
    }
}
