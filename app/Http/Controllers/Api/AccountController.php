<?php

namespace App\Http\Controllers\Api;

use App\Models\KycDoc;
use App\Models\UserProfile;
use Illuminate\Http\Request;
use App\Models\UserBankDetail;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Hash;
use App\Http\Requests\ApiUpdateProfileRequest;
use App\Http\Requests\ApiUpdateKycRequest;
use App\Http\Requests\ApiUpdateBankRequest;
use App\Http\Requests\ApiChangePasswordRequest;

class AccountController extends Controller
{
    /**
     * Get unified account overview (Profile, KYC, Bank)
     */
    public function accountOverview(Request $request)
    {
        $user = auth()->user();
        
        $profile = UserProfile::where('user_id', $user->id)->first();
        $kyc = \App\Models\UserKyc::where('user_id', $user->id)->first();
        $bank = UserBankDetail::where('user_id', $user->id)->first();

        return response()->json([
            'status' => true,
            'message' => 'Account overview fetched successfully',
            'data' => [
                'user' => $user,
                'profile' => $profile,
                'kyc' => $kyc,
                'bank_details' => $bank
            ]
        ], 200);
    }

    /**
     * Update Profile
     */
    public function updateProfile(ApiUpdateProfileRequest $request)
    {
        $user = auth()->user();
        
        $userProfile = UserProfile::firstOrNew(['user_id' => $user->id]);
        $userProfile->father_name = $request->father_name;
        $userProfile->dob = $request->dob;
        $userProfile->gender = $request->gender;
        $userProfile->address = $request->address;
        $userProfile->pin_code = $request->pin_code;
        $userProfile->city = $request->city;
        $userProfile->state = $request->state;
        $userProfile->country = $request->country;
        $userProfile->nominee_name = $request->nominee_name;
        $userProfile->nominee_relation = $request->nominee_relation;
        $userProfile->save();

        if ($request->has('email')) $user->email = $request->email;
        if ($request->has('father_name')) $user->father_name = $request->father_name;
        if ($request->has('gender')) $user->gender = $request->gender;
        if ($request->has('dob')) $user->dob = $request->dob;
        if ($request->has('mobile')) $user->mobile = $request->mobile;
        $user->save();

        return response()->json([
            'status' => true,
            'message' => 'Profile updated successfully!',
            'data' => [
                'user' => $user,
                'profile' => $userProfile
            ]
        ], 200);
    }

    /**
     * Update Profile Image
     */
    public function updateProfileImage(Request $request)
    {
        $request->validate([
            'profile_image' => 'required|image'
        ]);

        $user = auth()->user();
        
        if ($request->hasFile('profile_image')) {
            $image = $request->file('profile_image');
            $fileName = 'IMG_PROFILE_' . rand(11111, 99999) . '.' . $image->getClientOriginalExtension();
            $destinationPath = 'profile_images/';
    
            if ($user->profile_image && Storage::exists($destinationPath . $user->profile_image)) {
                Storage::delete($destinationPath . $user->profile_image);
            }
    
            $path = $image->storeAs($destinationPath, $fileName, 'public');
            $user->profile_image = $fileName;
            $user->save();
        }

        return response()->json([
            'status' => true,
            'message' => 'Profile image updated successfully!',
            'data' => [
                'profile_image_url' => $user->profile_image_url
            ]
        ], 200);
    }

    /**
     * Update KYC Documents
     */
    public function updateKycDocuments(ApiUpdateKycRequest $request)
    {
        $user = auth()->user();
        $kyc = \App\Models\UserKyc::firstOrNew(['user_id' => $user->id]);
        
        // Handle Aadhar Update if sent and not approved
        if ($request->has('aadhar_no') && $kyc->aadhar_status != 1) {
            $kyc->aadhar_no = $request->aadhar_no;
            $kyc->aadhar_status = 0; // Set to pending
            $kyc->aadhar_reject_reason = null;
            
            if ($request->hasFile('aadhar_front')) {
                $file = $request->file('aadhar_front');
                $filename = "AADHAR_F_" . time() . '_' . rand(1111, 9999) . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('images/kyc_docs/'), $filename);
                $kyc->aadhar_front = $filename;
            }
            if ($request->hasFile('aadhar_back')) {
                $file = $request->file('aadhar_back');
                $filename = "AADHAR_B_" . time() . '_' . rand(1111, 9999) . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('images/kyc_docs/'), $filename);
                $kyc->aadhar_back = $filename;
            }
        }

        // Handle PAN Update if sent and not approved
        if ($request->has('pan_no') && $kyc->pan_status != 1) {
            $kyc->pan_no = $request->pan_no;
            $kyc->pan_status = 0; // Set to pending
            $kyc->pan_reject_reason = null;
            
            if ($request->hasFile('pan_front')) {
                $file = $request->file('pan_front');
                $filename = "PAN_F_" . time() . '_' . rand(1111, 9999) . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('images/kyc_docs/'), $filename);
                $kyc->pan_front = $filename;
            }
            if ($request->hasFile('pan_back')) {
                $file = $request->file('pan_back');
                $filename = "PAN_B_" . time() . '_' . rand(1111, 9999) . '.' . $file->getClientOriginalExtension();
                $file->move(public_path('images/kyc_docs/'), $filename);
                $kyc->pan_back = $filename;
            }
        }

        $kyc->save();

        return response()->json([
            'status' => true,
            'message' => 'KYC details updated successfully!',
            'data' => $kyc
        ], 200);
    }

    /**
     * Save Bank Details
     */
    public function saveBankDetails(ApiUpdateBankRequest $request)
    {
        $user = auth()->user();
        $userBankDetailModel = UserBankDetail::firstOrNew(['user_id' => $user->id]);
        
        if ($userBankDetailModel->exists) {
            return response()->json([
                'status' => false,
                'message' => "You can't edit bank details once updated!",
                'data' => null
            ], 403);
        }
        
        $userBankDetailModel->fill($request->all());
        $userBankDetailModel->save();
        
        return response()->json([
            'status' => true,
            'message' => 'Bank details updated successfully!',
            'data' => $userBankDetailModel
        ], 200);
    }

    /**
     * Update Password
     */
    public function updatePassword(ApiChangePasswordRequest $request)
    {
        if ($request->new_password != $request->conf_password) {
            return response()->json([
                'status' => false,
                'message' => 'Validation errors',
                'data' => [
                    'conf_password' => ['Password do not match!']
                ]
            ], 422);
        }

        $user = auth()->user();
        
        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'status' => false,
                'message' => 'Validation errors',
                'data' => [
                    'current_password' => ['Incorrect current password!']
                ]
            ], 422);
        }

        $user->password = Hash::make($request->new_password);
        $user->save();
        
        return response()->json([
            'status' => true,
            'message' => 'Password updated successfully!',
            'data' => null
        ], 200);
    }

    /**
     * Request Withdrawal
     */
    public function requestWithdrawal(Request $request)
    {
        return (new \App\Services\TransactionsService)->addTransaction($request);
    }

    public function withdrawalQuote(Request $request, \App\Services\WithdrawalService $withdrawals)
    {
        $data = $request->validate([
            'amount' => 'required|integer|min:' . \App\Services\WithdrawalService::MINIMUM
                . '|max:' . \App\Services\WithdrawalService::MAXIMUM,
            'method' => 'sometimes|required|in:bank,upi',
        ]);

        return response()->json([
            'status' => true,
            'data' => $withdrawals->quote($request->user(), (int) $data['amount'], $data['method'] ?? 'bank'),
        ]);
    }

    public function setWithdrawalPin(Request $request, \App\Services\TransactionsService $transactions)
    {
        return $transactions->setTransactionPin($request);
    }

    public function saveWithdrawalBank(Request $request, \App\Services\WithdrawalService $withdrawals)
    {
        $data = $request->validate([
            'bank_name' => 'required|string|max:100',
            'account_holder_name' => 'required|string|max:100',
            'account_number' => 'required|digits_between:6,34',
            'ifsc_code' => ['required', 'regex:/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/'],
        ]);
        $data['ifsc_code'] = strtoupper($data['ifsc_code']);
        \DB::transaction(function () use ($request, $withdrawals, $data) {
            $user = \App\Models\User::lockForUpdate()->findOrFail($request->user()->id);
            if ($withdrawals->bank($user)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'account_number' => 'A bank account is already saved.',
                ]);
            }
            $user->bank_details()->updateOrCreate(['user_id' => $user->id], $data);
        });

        return response()->json(['status' => true, 'message' => 'Bank account saved']);
    }

    public function saveWithdrawalUpi(Request $request)
    {
        $data = $request->validate([
            'upi_id' => ['required', 'string', 'max:255', 'regex:/\A[A-Za-z0-9._-]+@[A-Za-z0-9][A-Za-z0-9.-]*\z/'],
        ]);

        \DB::transaction(function () use ($request, $data) {
            $user = \App\Models\User::lockForUpdate()->findOrFail($request->user()->id);
            if ($user->withdrawal_upi_id !== null) {
                throw \Illuminate\Validation\ValidationException::withMessages(['upi_id' => 'A UPI ID is already saved.']);
            }
            $user->withdrawal_upi_id = $data['upi_id'];
            $user->save();
        });

        return response()->json(['status' => true, 'message' => 'UPI ID saved']);
    }
}
