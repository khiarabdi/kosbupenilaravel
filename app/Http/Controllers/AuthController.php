<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $key = Str::lower($request->input('email')) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan login. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        if (Auth::attempt(
            $credentials,
            $request->boolean('remember')
        )) {
            RateLimiter::clear($key);

            $request->session()->regenerate();

            return redirect()->intended(route('dashboard'));
        }

        RateLimiter::hit($key, 60);

        return back()
            ->withErrors([
                'email' => 'Email atau password salah.',
            ])
            ->onlyInput('email');
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20'],
            'nik' => ['nullable', 'digits:16', 'unique:users,nik'],
            'address' => ['nullable', 'string', 'max:1000'],
            'password' => ['required', 'confirmed', 'min:8'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'nik' => $validated['nik'] ?? null,
            'address' => $validated['address'] ?? null,
            'password' => Hash::make($validated['password']),
            'role' => 'tenant',
        ]);

        Auth::login($user);

        $request->session()->regenerate();

        return redirect()->route('dashboard')
            ->with('success', 'Registrasi berhasil. Selamat datang!');
    }

    // Dashboard berdasarkan role pengguna
    public function dashboard()
    {
        $user = Auth::user();

        if ($user->isAdmin()) {
            $totalRooms = DB::table('rooms')->count();

            $totalTenants = DB::table('users')
                ->where('role', 'tenant')
                ->count();

            $totalBookings = DB::table('bookings')->count();

            $totalPayments = DB::table('payments')->count();

            $totalPaymentAmount = DB::table('payments')
                ->where('status', 'approved')
                ->sum('amount');

            $pendingPayments = DB::table('payments')
                ->where('status', 'pending')
                ->count();

            $recentBookings = DB::table('bookings')
                ->join('users', 'bookings.user_id', '=', 'users.id')
                ->join('rooms', 'bookings.room_id', '=', 'rooms.id')
                ->select(
                    'bookings.booking_code',
                    'bookings.check_in',
                    'bookings.total_price',
                    'bookings.status',
                    'bookings.created_at',
                    'users.name as tenant_name',
                    'rooms.name as room_name'
                )
                ->orderByDesc('bookings.created_at')
                ->limit(5)
                ->get();

            return view('dashboard.admin', compact(
                'totalRooms',
                'totalTenants',
                'totalBookings',
                'totalPayments',
                'totalPaymentAmount',
                'pendingPayments',
                'recentBookings'
            ));
        }

        return view('dashboard.tenant');
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('success', 'Anda berhasil logout.');
    }
}