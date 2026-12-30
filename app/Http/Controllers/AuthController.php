<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\TrocarSenhaRequest;
use App\Http\Resources\UsuarioResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::comEmail($request->validated('email'))->first();
        $senha = $request->validated('password');

        if (! $user) {
            // Leva o mesmo tempo que conferir uma senha: responder antes revelaria quais e-mails têm conta.
            Hash::make($senha);
        }

        if (! $user || ! Hash::check($senha, $user->password)) {
            return response()->json(['message' => 'Credenciais incorretas.'], 401);
        }

        $user->apagarTokensVencidos();

        return response()->json([
            'token' => $user->createToken('app')->plainTextToken,
            'user' => new UsuarioResource($user),
        ]);
    }

    public function me(Request $request): UsuarioResource
    {
        return new UsuarioResource($request->user());
    }

    /** Troca a senha e encerra as outras sessões; a atual continua. */
    public function trocarSenha(TrocarSenhaRequest $request): Response
    {
        $user = $request->user();

        DB::transaction(function () use ($user, $request) {
            $user->update(['password' => $request->validated('password')]);
            $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();
        });

        return response()->noContent();
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }
}
