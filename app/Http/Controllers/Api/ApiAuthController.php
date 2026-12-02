<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\BaseController;
use App\Models\ApkUpload;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Company;
use App\Models\Tenant;
use App\Models\UserSession;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use ZipArchive;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;


class ApiAuthController extends BaseController
{
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'login_id'   => 'required|string',
            'password'   => 'required',
            'company_id' => 'nullable|string',
            'fcm_token'  => 'nullable|string',
        ]);
        if ($validator->fails()) {
            return $this->sendError('Validation errors', $validator->errors(), 200);
        }

        $credentials = $request->only('login_id', 'password', 'company_id');

        if (filter_var($credentials['login_id'], FILTER_VALIDATE_EMAIL)) {
            $user = User::where('email', $credentials['login_id'])->first();
        } else {
            $user = User::where('mobile', $credentials['login_id'])->first();
        }

        if (!$user) {
            return $this->sendError('Invalid Email or Password.', null, 200);
        }

        $isMasterAdmin = $user->hasRole('master_admin');

        if ($isMasterAdmin && !empty($credentials['company_id'])) {
            return $this->sendError('Master Admin login should not include Company Code.', null, 200);
        }

        if (!$isMasterAdmin) {
            if (empty($credentials['company_id'])) {
                return $this->sendError('Invalid Company Code.', null, 200);
            }
            $company = Company::where('code', $credentials['company_id'])->first();

            if (!$company) {
                return $this->sendError('Invalid Company Code.', null, 200);
            }
            if ($company->status !== 'Active') {
                return $this->sendError('Your company is inactive.', null, 200);
            }
            if ($user->company_id != $company->id) {
                return $this->sendError('User not linked to this company.', null, 200);
            }
        }

        if (!Hash::check($credentials['password'], $user->password)) {
            return $this->sendError('Invalid Email or Password.', null, 200);
        }

        if ($user->is_active == 0) {
            return $this->sendError('Account inactive. Contact support.', null, 200);
        }

        if ($user->roles()->count() === 0) {
            return $this->sendError('No role assigned. Contact admin.', null, 200);
        }

        $user->tokens()->delete();

        $token = $user->createToken('mobile-token')->plainTextToken;

        $user->last_seen = now();
        if ($request->fcm_token) {
            $user->fcm_token = $request->fcm_token;
        }
        $user->save();
        
        $existingMobileSession = UserSession::where('user_id', $user->id)
            ->whereNull('logout_at')
            ->where('platform', 'mobile')
            ->latest()
            ->first();

        if ($existingMobileSession) {
            $existingMobileSession->update([
                'logout_at'        => now(),
                'session_duration' => $existingMobileSession->login_at->diffInSeconds(now()),
            ]);
        }

        UserSession::create([
            'user_id'    => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->header('User-Agent'),
            'platform'   => 'mobile',
            'login_at'   => now(),
        ]);

        $success['token'] = $token;
        $success['user'] =  $user;
        return $this->sendResponse($success, 'User logged in successfully.');
    }

     public function login_new(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'company_code' => 'required|string',
            'company_mobile' => 'required|string',
            'password' => 'required|string',
            'fcm_token' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return $this->mobileLoginError('Validation errors', $validator->errors(), 200);
        }

        $companyCode = $request->company_code;
        $mobile = $request->company_mobile;
        $password = $request->password;
        Log::info('login_new fcm_token received', [
            'company_code' => $companyCode,
            'mobile' => $mobile,
            'has_fcm_token' => $request->filled('fcm_token'),
            'fcm_token_length' => $request->filled('fcm_token') ? strlen($request->fcm_token) : 0,
        ]);

        $authTenancy = app(\App\Services\MobileAuthTenancy::class);
        // Always resolve the company from central, even on a tenant hostname.
        $company = $authTenancy->company($companyCode);
        
        if (!$company) {
            return $this->mobileLoginError('Invalid Company Code.', null, 200);
        }

        if (!$company->is_active) {
            return $this->mobileLoginError('Your company account has been deactivated.', null, 200);
        }

        if ($company->validity_upto && now()->greaterThan($company->validity_upto)) {
            return $this->mobileLoginError('Your company subscription has expired. Please contact administrator.', null, 200);
        }

        // 2️⃣ Get tenant info
        $tenant = $authTenancy->tenant($company);
        
        if (!$tenant) {
            return $this->mobileLoginError('Tenant not found for this company.', null, 200);
        }

        // 3️⃣ Initialize tenant connection
        $authTenancy->initialize($tenant);

        // 4️⃣ Find user in tenant DB
        $user = DB::connection('tenant')->table('users')->where('mobile', $mobile)->first();
       
        if (!$user) {
            return $this->mobileLoginError('Invalid Mobile or Password.', null, 200);
        }

        // 5️⃣ Verify password
        if (!Hash::check($password, $user->password)) {
            return $this->mobileLoginError('Invalid Mobile or Password.', null, 200);
        }

        // 6️⃣ Check if user is active
        if (!$user->is_active) {
            return $this->mobileLoginError('Account inactive. Contact support.', null, 200);
        }

        // 7️⃣ Revoke old tokens and create new one
        $userModel = new \App\Models\User();
        $userModel->setConnection('tenant');
        $user = $userModel->find($user->id);
        $user->tokens()->delete();
        $token = $user->createToken('mobile-token')->plainTextToken;

        // 8️⃣ Update last_seen and fcm_token
        $user->last_seen = now();
        if ($request->fcm_token) {
            $user->fcm_token = $request->fcm_token;
        }
        $user->save();
        Log::info('login_new fcm_token saved', [
            'tenant_db' => $tenant->tenancy_db_name,
            'user_id' => $user->id,
            'has_saved_fcm_token' => !empty($user->fcm_token),
            'saved_fcm_token_length' => !empty($user->fcm_token) ? strlen($user->fcm_token) : 0,
        ]);

        return $this->sendResponse([
            'token' => $token,
            'user' => $user,
            'role' => $user->getRoleNames()->first(),
            'company' => $company
        ], 'User logged in successfully.');
    }

    private function mobileLoginError($message, $errors = null, $code = 200)
    {
        Log::warning('Mobile login rejected', [
            'company_code' => request()->input('company_code'),
            'reason' => $message,
        ]);

        return $this->sendError($message, $errors, $code);
    }

    public function logout(Request $request)
    {
        $user = $request->user();

        if ($user) {
            $user->last_seen = null;
            $user->fcm_token = null;
            $user->save();

            // ✅ Update last active session record
            $session = UserSession::where('user_id', $user->id)
                ->whereNull('logout_at')
                ->where('platform', 'mobile')
                ->latest()
                ->first();

            if ($session) {
                $session->update([
                    'logout_at'        => now(),
                    'session_duration' => $session->login_at->diffInSeconds(now()),
                ]);
            }

            // ✅ Revoke all tokens
            $user->tokens()->delete();
        }
        return $this->sendResponse(null, 'Logged out successfully.');
    }

    /**
     * Get API Authenticated User Profile
     */
    public function profile(Request $request)
    {
        $user = $request->user();
        $success['user'] =  $user;
        return $this->sendResponse($success, 'User detail fetch successfully');
    }

    protected function switchToTenantDB(Request $request)
    {
        $companyCode = $request->header('X-Company-Code'); // tenant company code from header

        if (!$companyCode) {
            return null; // central user
        }

        $authTenancy = app(\App\Services\MobileAuthTenancy::class);
        $company = $authTenancy->company($companyCode);
        abort_unless($company, 404);
        $tenant = $authTenancy->tenant($company);
        abort_unless($tenant, 404);
        $authTenancy->initialize($tenant);

        return $tenant;
    }

    public function getApklist()
    {
        $apks = ApkUpload::latest()->get(['id', 'version_code', 'version_name', 'whats_new', 'file_path', 'created_at']);

        $apks->transform(function ($apk) {
            $apk->file_url = asset('storage/' . $apk->file_path);

            // ✅ Unzip APK to read inside (no permanent extract)
            $zip = new ZipArchive;
            $apkFilePath = storage_path('app/public/' . $apk->file_path);
            $fileList = [];

            if ($zip->open($apkFilePath) === TRUE) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i);
                    $fileList[] = $stat['name'];
                }
                $zip->close();
            }

            // ✅ Optional: limit output for performance
            $apk->files_inside = array_slice($fileList, 0, 20); // just 20 files preview

            return $apk;
        });

        return response()->json([
            'status' => true,
            'message' => 'APK list fetched successfully.',
            'data' => $apks
        ]);
    }

    public function updateToken(Request $request)
    {
        $request->validate([
            'fcm_token' => 'required'
        ]);

        $user = auth()->user(); // user login હોવો જોઈએ

        $user->fcm_token = $request->fcm_token;
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Token updated'
        ]);
    }
}
