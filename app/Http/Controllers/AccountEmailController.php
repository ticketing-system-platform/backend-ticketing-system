<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Mail\ResetPasswordMail;
use App\Mail\VerifyEmailMail;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/**
 * Lupa kata sandi dan verifikasi email. Semua tautan email membuka halaman frontend,
 * lalu halaman itu yang memanggil route di sini.
 */
class AccountEmailController extends Controller
{
    private const INVALID_LINK = 'Tautan sudah kedaluwarsa atau tidak berlaku. Minta tautan baru.';

    private const DEMO_PASSWORD = 'Kata sandi akun demo tidak bisa diganti.';

    // POST /api/forgot-password
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        abort_if((bool) Password::getUser($request->validated())?->isDemo(), 403, self::DEMO_PASSWORD);

        Password::sendResetLink($request->validated(), function (User $user, string $token): void {
            Mail::queue(new ResetPasswordMail($user, $token));
        });

        // Jawaban selalu sama, supaya tidak membocorkan email mana yang punya akun
        return response()->json([
            'message' => 'Jika email itu terdaftar, tautan untuk membuat kata sandi baru segera kami kirim. '
                .'Periksa juga folder spam.',
        ]);
    }

    // POST /api/reset-password
    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset($request->validated(), function (User $user, string $password): void {
            abort_if($user->isDemo(), 403, self::DEMO_PASSWORD);

            DB::transaction(function () use ($user, $password): void {
                // Tautan ini hanya bisa didapat dari kotak masuknya, jadi emailnya terbukti benar
                $user->forceFill([
                    'password' => $password,
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();

                // Siapa pun yang masuk memakai kata sandi lama harus masuk ulang
                $user->tokens()->delete();
            });
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['token' => self::INVALID_LINK]);
        }

        return response()->json(['message' => 'Kata sandi berhasil diganti. Silakan masuk dengan kata sandi baru.']);
    }

    // POST /api/email/verify/{id}/{hash}
    public function verify(Request $request, int $id, string $hash): JsonResponse
    {
        $user = $request->hasValidRelativeSignature() ? User::find($id) : null;

        abort_unless(
            $user && hash_equals(sha1($user->getEmailForVerification()), $hash),
            403,
            self::INVALID_LINK,
        );

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return response()->json(['message' => 'Email Anda sudah terverifikasi.']);
    }

    // POST /api/email/verification-notification
    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();
        $verified = $user->hasVerifiedEmail();

        if (! $verified) {
            Mail::queue(new VerifyEmailMail($user));
        }

        return response()->json([
            'message' => $verified
                ? 'Email Anda sudah terverifikasi.'
                : "Email verifikasi segera dikirim ke {$user->email}. Periksa juga folder spam.",
            'email_verified' => $verified,
        ]);
    }
}
