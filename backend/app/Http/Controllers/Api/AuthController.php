<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use App\Services\CompanyRegistrar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, CompanyRegistrar $registrar)
    {
        $user = $registrar->register(
            ['name' => $request->input('company_name')],
            $request->only('name', 'email', 'password')
        );

        return response()->json($this->tokenResponse($user), 201);
    }

    public function login(LoginRequest $request)
    {
        $user = User::withoutGlobalScopes()->where('email', strtolower($request->input('email')))->first();

        if (! $user || ! Hash::check($request->input('password'), $user->password)) {
            throw ValidationException::withMessages(['email' => 'El email o la contraseña no son correctos.']);
        }
        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'El usuario está desactivado.']);
        }

        return response()->json($this->tokenResponse($user));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Sesión cerrada.']);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json(['user' => $user, 'company' => $user->company]);
    }

    private function tokenResponse(User $user): array
    {
        return [
            'token' => $user->createToken('spa')->plainTextToken,
            'user' => $user,
            'company' => $user->company()->first(),
        ];
    }
}
