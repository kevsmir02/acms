<?php

namespace App\Http\Controllers;

use App\Actions\Accounts\InspectAccountRecoveryToken;
use App\Actions\Accounts\InvalidAccountRecoveryTokenException;
use App\Actions\Accounts\RedeemAccountRecoveryToken;
use App\Actions\Accounts\RequestAccountRecovery;
use App\Http\Requests\RedeemAccountRecoveryRequest;
use App\Http\Requests\RequestAccountRecoveryRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class AccountRecoveryController
{
    public function create(Request $request): SymfonyResponse
    {
        $status = $request->session()->get('status');

        $response = Inertia::render('auth/account-recovery', [
            'status' => is_string($status) ? $status : null,
        ])->toResponse($request);

        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');

        return $response;
    }

    public function request(
        RequestAccountRecoveryRequest $request,
        RequestAccountRecovery $requestRecovery,
    ): RedirectResponse {
        /** @var array{email: string} $validated */
        $validated = $request->validated();

        $outcome = $requestRecovery->execute($validated['email']);

        return redirect()
            ->route('account.recovery.request')
            ->with('status', $outcome->neutralStatusMessage());
    }

    public function show(
        Request $request,
        string $token,
        InspectAccountRecoveryToken $inspectToken,
    ): SymfonyResponse {
        $inspection = $inspectToken->execute($token);

        $response = Inertia::render('auth/recover-account', [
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
        RedeemAccountRecoveryRequest $request,
        RedeemAccountRecoveryToken $redeemToken,
    ): RedirectResponse {
        /** @var array{token: string, password: string} $validated */
        $validated = $request->validated();

        try {
            $redeemToken->execute($validated['token'], $validated['password']);
        } catch (InvalidAccountRecoveryTokenException $exception) {
            return redirect()
                ->route('account.recovery.show', ['token' => $validated['token']])
                ->withErrors(['token' => $exception->getMessage()]);
        }

        $request->session()->regenerate();
        $request->session()->setPreviousUrl(route('login'));

        return redirect()
            ->route('login')
            ->with('status', 'Your Sign-in password has been reset and prior active sessions have been signed out. Sign in with your new password.');
    }
}
