<?php

namespace App\Http\Controllers\AdminAuth;

use App\Http\Controllers\Controller;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AdminLoginController extends Controller
{
    public function showLoginForm(): View
    {
        $profile = SchoolProfile::first();

        return view('admin.login', compact('profile'));
    }

    public function login(Request $request): RedirectResponse
    {
        $request->validate([
            'email'    => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $loginInput = trim((string) $request->input('email'));
        $password   = (string) $request->input('password');
        $remember   = $request->boolean('remember');

        $userModel = new User();
        $table     = $userModel->getTable();

        $user = User::query()
            ->where(function ($query) use ($loginInput, $table) {
                $query->where('email', $loginInput);

                if (Schema::hasColumn($table, 'username')) {
                    $query->orWhere('username', $loginInput);
                }

                if (Schema::hasColumn($table, 'nip')) {
                    $query->orWhere('nip', $loginInput);
                }
            })
            ->first();

        if (! $user) {
            return back()
                ->withInput($request->only('email', 'remember'))
                ->with('error', 'Akun tidak ditemukan.');
        }

        $storedPassword = (string) $user->password;
        $isBcryptOrArgon = str_starts_with($storedPassword, '$2y$')
            || str_starts_with($storedPassword, '$2a$')
            || str_starts_with($storedPassword, '$2b$')
            || str_starts_with($storedPassword, '$argon2');

        $passwordMatches = false;

        if ($isBcryptOrArgon) {
            $passwordMatches = Hash::check($password, $storedPassword);
        } else {
            // Fallback jika password di DB belum di-hash (plain text), lalu otomatis di-hash ulang
            if ($storedPassword !== '' && hash_equals($storedPassword, $password)) {
                $passwordMatches = true;
                $user->forceFill(['password' => Hash::make($password)])->save();
            }
        }

        if (! $passwordMatches) {
            return back()
                ->withInput($request->only('email', 'remember'))
                ->with('error', 'Email atau password salah.');
        }

        Auth::login($user, $remember);
        $request->session()->regenerate();

        if (strtolower((string) ($user->role ?? '')) === 'student') {
            $student = Student::where('user_id', $user->id)->first();
            $nis = $student?->nis ?: '0000';

            return redirect()
                ->route('student.dashboard', ['nis' => $nis])
                ->with('status', 'Login berhasil, ' . $user->name . '.');
        }

        return redirect()
            ->intended('/admin')
            ->with('status', 'Login berhasil.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }
}