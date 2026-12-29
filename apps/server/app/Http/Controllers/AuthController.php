<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\SessionService;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private SessionService $sessions) {}

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        return response()->json($this->sessions->login($data['email'], $data['password'], $data['device_name']));
    }

    public function refresh(Request $request): JsonResponse
    {
        $data = $request->validate(['refresh_token' => ['required', 'string', 'max:255']]);

        return response()->json($this->sessions->refresh($data['refresh_token']));
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => SessionService::profile($this->actor($request))]);
    }

    public function password(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['required', 'different:current_password', ...UserService::passwordRules()],
        ]);

        $this->sessions->changePassword($this->actor($request), $data['current_password'], $data['password']);

        return response()->json(null, 204);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->sessions->logout($this->actor($request));

        return response()->json(null, 204);
    }
}
