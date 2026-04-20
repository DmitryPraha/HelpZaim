<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check() && Auth::user()?->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        if (! $this->adminExists()) {
            return redirect()->route('admin.setup');
        }

        return view('admin.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, (bool) $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => 'Не удалось войти. Проверьте почту и пароль.',
            ]);
        }

        $request->session()->regenerate();

        if (! $request->user()?->isAdmin()) {
            Auth::logout();

            throw ValidationException::withMessages([
                'email' => 'У этой учётной записи нет прав администратора.',
            ]);
        }

        return redirect()->intended(route('admin.dashboard'));
    }

    public function showSetup(): View|RedirectResponse
    {
        if ($this->adminExists()) {
            return redirect()->route('admin.login');
        }

        return view('admin.auth.setup', [
            'ownerEmail' => trim((string) config('security.owner.admin_email', '')),
        ]);
    }

    public function setup(Request $request): RedirectResponse
    {
        if ($this->adminExists()) {
            return redirect()->route('admin.login');
        }

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];

        $validated = $request->validate($rules);
        $ownerEmail = trim((string) config('security.owner.admin_email', ''));

        if ($ownerEmail !== '' && mb_strtolower($validated['email']) !== mb_strtolower($ownerEmail)) {
            throw ValidationException::withMessages([
                'email' => 'Для первого администратора нужно использовать почту владельца из настроек проекта.',
            ]);
        }

        $user = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => User::ROLE_ADMIN,
            'email_verified_at' => now(),
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('admin.dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function adminExists(): bool
    {
        return User::query()->get()->contains(static fn (User $user): bool => $user->isAdmin());
    }
}
