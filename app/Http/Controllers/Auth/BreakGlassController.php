<?php

namespace App\Http\Controllers\Auth;

use App\Auth\BreakGlass;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class BreakGlassController extends Controller
{
    public function show(): View
    {
        return view('auth.break-glass');
    }

    public function attempt(Request $request, BreakGlass $breakGlass): RedirectResponse
    {
        $request->validate([
            'passphrase' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:20'],
        ]);

        $person = $breakGlass->attempt(
            (string) $request->input('passphrase'),
            (string) $request->input('code'),
            $request->ip(),
            $request->userAgent(),
        );

        if ($person === null) {
            return back()->withErrors(['passphrase' => 'Those details didn\'t work. This attempt has been reported to the Owner.']);
        }

        Auth::guard('web')->login($person);
        $request->session()->regenerate();
        $request->session()->put('signed_in_at', now()->getTimestamp());
        $request->session()->put('mfa_verified_at', now()->getTimestamp()); // both factors were just checked

        return redirect()->route('home');
    }
}
