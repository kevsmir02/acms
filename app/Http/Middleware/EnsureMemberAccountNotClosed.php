<?php

namespace App\Http\Middleware;

use App\Models\Member;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureMemberAccountNotClosed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->member_id !== null) {
            $member = Member::query()
                ->select(['id', 'standing'])
                ->find($user->member_id);

            if ($member !== null && ! $member->standing->allowsSignIn()) {
                Auth::guard('web')->logout();

                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                if ($request->expectsJson()) {
                    abort(403, 'This sign-in account is suspended because the linked membership record is closed.');
                }

                return redirect()
                    ->route('login')
                    ->withErrors([
                        'email' => 'This sign-in account is suspended because the linked membership record is closed.',
                    ]);
            }
        }

        return $next($request);
    }
}
