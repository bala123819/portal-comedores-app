<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/** Sesión con tokens Bearer (Laravel Sanctum), válidos 24 h. */
class AuthController extends Controller
{
    private const TOKEN_TTL_SECONDS = 86400;

    /** POST /auth/login — clave incorrecta responde 422 con el error en `email`. */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ], [
            'email.required' => 'El correo electrónico es obligatorio.',
            'password.required' => 'La contraseña es obligatoria.',
        ]);

        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->is_active) {
            return $this->invalid('email', 'Las credenciales proporcionadas son incorrectas.');
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return $this->ok($this->issueToken($user, $data['device_name'] ?? 'app') + [
            'user' => UserResource::forLogin($user->load('tenant')),
        ]);
    }

    /** POST /auth/logout — revoca el token actual. */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return $this->message('Sesión cerrada exitosamente');
    }

    /** POST /auth/refresh — emite un token nuevo y revoca el actual. */
    public function refresh(Request $request): JsonResponse
    {
        $user = $request->user();
        $current = $user->currentAccessToken();
        $token = $this->issueToken($user, $current->name ?? 'app');
        $current->delete();

        return $this->ok($token, 200, 'Token renovado exitosamente');
    }

    /** GET /auth/me */
    public function me(Request $request): JsonResponse
    {
        return $this->ok(new UserResource($request->user()->load('tenant')));
    }

    /** PUT /auth/profile — datos personales del usuario. */
    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'first_name' => ['sometimes', 'required', 'string', 'max:100'],
            'last_name' => ['sometimes', 'required', 'string', 'max:100'],
            'phone' => ['sometimes', 'nullable', 'regex:/^[\d\s+\-()]{6,20}$/'],
            'avatar_url' => ['sometimes', 'nullable', 'url', 'max:500'],
        ], ['phone.regex' => 'El formato del teléfono no es válido']);

        $user = $request->user();
        $user->fill($data)->save();

        return $this->ok(new UserResource($user->load('tenant')), 200, 'Perfil actualizado exitosamente');
    }

    /** PUT /auth/password — exige la contraseña actual y la confirmación. */
    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'new_password.confirmed' => 'La confirmación de la nueva contraseña no coincide.',
            'new_password.min' => 'La nueva contraseña debe tener al menos 8 caracteres.',
        ]);

        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            return $this->invalid('current_password', 'La contraseña actual es incorrecta.');
        }
        $user->forceFill(['password' => $data['new_password']])->save();

        return $this->message('Contraseña actualizada exitosamente');
    }

    private function issueToken(User $user, string $name): array
    {
        $token = $user->createToken($name, ['*'], now()->addSeconds(self::TOKEN_TTL_SECONDS));

        return [
            'access_token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in' => self::TOKEN_TTL_SECONDS,
        ];
    }
}
