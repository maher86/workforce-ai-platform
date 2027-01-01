<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

class UiLocaleController extends Controller
{
    public function employee(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->employee_only, 403);
        $this->save($request);

        // Fresh signed navigation is handled by EmployeeDeviceAccess for Android.
        return redirect('/employee', 303);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->save($request);

        return back(303);
    }

    private function save(Request $request): void
    {
        $data = $request->validate(['locale' => 'required|in:ar,en']);
        $request->session()->put('ui_locale', $data['locale']);
        Cookie::queue('workforce_locale', $data['locale'], 525600, '/', null, $request->isSecure(), true, false, 'lax');

    }
}
