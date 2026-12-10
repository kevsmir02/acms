<?php

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;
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
        return redirect()->intended('/profile');
    }
}
