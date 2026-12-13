<?php

namespace App\Http\Controllers;

use App\Actions\Accounts\InspectAccountActivationToken;
use App\Actions\Accounts\InvalidAccountActivationTokenException;
use App\Actions\Accounts\RedeemAccountActivationToken;
use App\Http\Requests\RedeemAccountActivationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class AccountActivationController
{
    public function show(
        Request $request,
        string $token,
        InspectAccountActivationToken $inspectToken,
    ): SymfonyResponse {
        $inspection = $inspectToken->execute($token);

        $response = Inertia::render('auth/activate-account', [
            'tokenValid' => $inspection['valid'],
            'token' => $inspection['valid'] ? trim($token) : null,
            'verifiedEmail' => $inspection['verifiedEmail'],
            'expiresAt' => $inspection['expiresAt'],
            'isSynthetic' => $inspection['isSynthetic'],
            'handlingMode' => $inspection['handlingMode'],
        ])->toResponse($request);

        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');

        return $response;
    }

    public function store(
        RedeemAccountActivationRequest $request,
        RedeemAccountActivationToken $redeemToken,
    ): RedirectResponse {
        /** @var array{token: string, password: string} $validated */
        $validated = $request->validated();

        try {
            $activatedUser = $redeemToken->execute($validated['token'], $validated['password']);
        } catch (InvalidAccountActivationTokenException $exception) {
            return redirect()
                ->route('account.activation.show', ['token' => $validated['token']])
                ->withErrors(['token' => $exception->getMessage()]);
        }

        Auth::login($activatedUser);
        $request->session()->regenerate();

        $homeRoute = $activatedUser->defaultHomeRouteName();
        $statusMessage = $homeRoute === 'member.profile.show'
            ? 'Your Sign-in account has been activated. Please review your profile details below when convenient.'
            : 'Your Sign-in account has been activated.';

        return redirect()
            ->route($homeRoute)
            ->with('status', $statusMessage);
    }
}
