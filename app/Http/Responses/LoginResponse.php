<?php

namespace App\Http\Responses;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): Response
    {
        return $this->redirectResponse($request);
    }

    private function redirectResponse(mixed $request): RedirectResponse
    {
        $user = $request instanceof Request ? $request->user() : null;
        $target = $user instanceof User
            ? route($user->defaultHomeRouteName())
            : route('member.profile.show');

        return redirect()->intended($target);
    }
}
