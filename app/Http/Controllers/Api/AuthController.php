<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Traits\ApiResponse;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    use ApiResponse;

    /**
     * Register a new applicant account pending approval.
     */
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'string', Password::min(6)],
            'no_hp' => ['required', 'string', 'regex:/^(?:08\d{8,11}|628\d{7,10})$/'],
        ], [
            'no_hp.required' => 'Nomor HP / WhatsApp wajib diisi.',
            'no_hp.string' => 'Nomor HP / WhatsApp harus berupa teks angka.',
            'no_hp.regex' => 'Nomor HP / WhatsApp harus terdiri dari 10–13 digit dan diawali 08 atau 628.',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'applicant',
            'status_akun' => 'pending',
            'is_active' => false,
            'no_hp' => $validated['no_hp'] ?? null,
        ]);

        return $this->successResponse([
            'user' => $user,
        ], 'Pendaftaran berhasil! Berkas Anda sedang ditinjau oleh pihak Diskominfo. Akun Anda akan diaktifkan setelah pendaftaran DITERIMA.', 201);
    }

    /**
     * Authenticate user and issue Sanctum token.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (! $user) {
            return $this->errorResponse('Email tidak terdaftar.', 401);
        }

        if (! Hash::check($validated['password'], $user->password)) {
            return $this->errorResponse('Password yang Anda masukkan salah.', 401);
        }

        $user->restoreExpiredAccountDuringGracePeriod();

        if ($user->isIntern() && ! in_array($user->role, User::INTERNAL_ROLES, true) && $user->isExpired()) {
            $user->forceFill(['status_akun' => 'expired', 'is_active' => false])->save();
            $user->applications()
                ->where('final_status', 'accepted')
                ->update(['internship_status' => 'completed']);
            $user->tokens()->delete();
            $gracePeriodUntil = $user->gracePeriodEnd();
            $message = $gracePeriodUntil
                ? 'Masa aktif akun Anda telah berakhir pada '.$gracePeriodUntil->format('d-m-Y').'. Silakan hubungi admin Diskominfo jika memerlukan akses kembali.'
                : 'Akun Intern tidak memiliki aplikasi magang aktif yang tertaut. Silakan hubungi admin Diskominfo.';

            return response()->json([
                'success' => false,
                'code' => 'ACCOUNT_EXPIRED',
                'message' => $message,
            ], 403);
        }

        if ($user->role === 'applicant') {
            if ($user->status_akun === 'pending') {
                return $this->errorResponse('Mohon maaf, permohonan magang Anda masih dalam proses verifikasi oleh Diskominfo.', 403);
            }

            if ($user->status_akun === 'rejected') {
                return $this->errorResponse('Mohon maaf, permohonan magang Anda belum dapat diterima.', 403);
            }

            if ($user->status_akun !== 'approved') {
                return $this->errorResponse('Akun Anda belum disetujui untuk login.', 403);
            }
        }

        if (! $user->is_active) {
            return $this->errorResponse('Akun Anda sedang dinonaktifkan. Silakan hubungi admin Diskominfo.', 403);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        $user->load(['division', 'activeApplication.division']);

        return $this->successResponse([
            'user' => $user,
            'token' => $token,
        ], 'Login berhasil');
    }

    /**
     * Send a password reset link without revealing whether the email is registered.
     */
    public function sendPasswordResetLink(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $status = PasswordBroker::sendResetLink($validated);

        if (! in_array($status, [
            PasswordBroker::ResetLinkSent,
            PasswordBroker::InvalidUser,
            PasswordBroker::ResetThrottled,
        ], true)) {
            return $this->errorResponse('Instruksi reset password tidak dapat dikirim. Silakan coba lagi.', 500);
        }

        return $this->successResponse(
            null,
            'Jika email terdaftar, instruksi reset password akan dikirim ke email tersebut.'
        );
    }

    /**
     * Reset a user's password using a valid email reset token.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', Password::min(8), 'confirmed'],
        ]);

        $status = PasswordBroker::reset($validated, function (User $user, string $password): void {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();

            $user->tokens()->delete();

            event(new PasswordReset($user));
        });

        if ($status !== PasswordBroker::PasswordReset) {
            return $this->errorResponse('Tautan reset password tidak valid atau sudah kedaluwarsa.', 422);
        }

        return $this->successResponse(null, 'Password berhasil diperbarui. Silakan masuk dengan password baru.');
    }

    /**
     * Change the authenticated user's password.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', Password::min(8), 'confirmed'],
        ]);

        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            return $this->errorResponse('Password saat ini tidak sesuai.', 422);
        }

        $user->password = Hash::make($validated['new_password']);
        $user->save();

        return $this->successResponse(null, 'Password berhasil diperbarui.');
    }

    /**
     * Update the authenticated user's profile and optional profile photo.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'profile_photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'current_password' => ['nullable', 'required_with:new_password', 'string'],
            'new_password' => ['nullable', 'string', Password::min(8), 'confirmed'],
        ]);

        if ($request->filled('new_password') && ! Hash::check($validated['current_password'], $user->password)) {
            return $this->errorResponse('Password saat ini tidak sesuai.', 422);
        }

        $newPhotoPath = $request->file('profile_photo')?->store('avatars', 'public');
        $oldPhotoPath = $user->profile_photo_path;

        $user->name = $validated['name'];
        $user->email = $validated['email'];
        if ($newPhotoPath) {
            $user->profile_photo_path = $newPhotoPath;
        }
        if ($request->filled('new_password')) {
            $user->password = Hash::make($validated['new_password']);
        }
        $user->save();

        if ($newPhotoPath && $oldPhotoPath) {
            Storage::disk('public')->delete($oldPhotoPath);
        }

        $user->load(['division:id,name,code', 'activeApplication.division']);

        return $this->successResponse(
            ['user' => $user],
            $request->filled('new_password')
                ? 'Profil berhasil diperbarui.'
                : ($newPhotoPath ? 'Profil dan foto berhasil diperbarui.' : 'Profil berhasil diperbarui.')
        );
    }

    /**
     * Revoke current access token.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return $this->successResponse(null, 'Logout berhasil');
    }

    /**
     * Get authenticated user profile.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load([
            'division:id,name,code',
            'activeApplication.division',
            'evaluations',
            'certificates',
        ]);

        return $this->successResponse($user, 'Data pengguna berhasil diambil');
    }
}
