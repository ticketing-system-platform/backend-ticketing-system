<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Mail\VerifyEmailMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request)
    {
        // Pendaftar baru selalu menjadi customer
        $user = User::create([...$request->validated(), 'role' => 'customer']);

        // Gangguan antrean email tidak boleh membatalkan pendaftaran. Pengguna bisa minta kirim ulang.
        rescue(fn () => Mail::queue(new VerifyEmailMail($user)));

        $token = $user->createToken('auth')->plainTextToken;

        return (new UserResource($user->load('favorites:id')))
            ->additional(['token' => $token])
            ->response()
            ->setStatusCode(201);
    }

    // POST /api/login
    public function login(LoginRequest $request)
    {
        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'Email atau password salah.',
            ]);
        }

        $token = $user->createToken('auth')->plainTextToken;

        return (new UserResource($user->load('favorites:id')))->additional(['token' => $token]);
    }

    // POST /api/logout
    public function logout(Request $request)
    {
        // Hapus token yang sedang dipakai saja (perangkat lain tetap login)
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Berhasil logout.']);
    }

    public function me(Request $request)
    {
        return new UserResource($request->user()->load('favorites:id'));
    }

    public function updateProfile(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();
        $data = $request->validated();

        DB::transaction(function () use ($user, $data) {
            foreach (['name', 'genres', 'reminders_enabled'] as $field) {
                if (array_key_exists($field, $data)) {
                    $user->{$field} = $data[$field];
                }
            }
            if ($user->isDirty()) {
                $user->save();
            }
            if (isset($data['favorites'])) {
                $user->favorites()->sync($data['favorites']);
            }
        });

        return new UserResource($user->load('favorites:id'));
    }
}
