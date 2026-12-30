<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\TransactionsService;

class TransactionsController extends Controller
{
    public function withdrawlCreate(Request $request){
        $withdrawals = app(\App\Services\WithdrawalService::class);
        $rates = $withdrawals->rates();
        
        if($request->isMethod('post')){
            return (new TransactionsService)->addTransaction($request);
        }
        return view('wallet.withdrawl',compact('rates', 'withdrawals'));
    }

    public function setTransactionPin(Request $request){
        if($request->isMethod('post')){
            return (new TransactionsService)->setTransactionPin($request);
        }
        return view('wallet.set-pin');
    }
}
