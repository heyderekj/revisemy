<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Optional email sign-in. Asking for a link never says whether an account
 * exists. Opening one asks for a click first, because mail scanners follow
 * links and would spend it.
 */
class AccountController extends Controller
{
    public function __construct(protected AccountService $accounts) {}

    public function create(Request $request): View|RedirectResponse
    {
        if (Auth::guard('account')->check()) {
            return redirect()->route('reviews.index');
        }

        return view('account.sign-in', [
            'hasWorkspace' => $this->browserUser() !== null,
            'sent' => $request->session()->get('sign_in_sent'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:254'],
        ], [
            'email.required' => 'Enter your email address.',
            'email.email' => 'That doesn’t look like an email address.',
        ]);

        $this->accounts->sendLink($data['email'], $this->browserUser()?->workspace);

        return redirect()->route('account.sign-in')->with('sign_in_sent', $this->accounts->normalizeEmail($data['email']));
    }

    public function open(string $token): View
    {
        $link = $this->accounts->findLink($token);

        return view('account.open', [
            'token' => $token,
            'email' => $link?->email,
        ]);
    }

    public function enter(Request $request, string $token): RedirectResponse
    {
        $used = $this->accounts->useLink($token);

        if (! $used) {
            return redirect()->route('account.sign-in')->withErrors([
                'email' => 'That link was used or has expired. Ask for a new one.',
            ]);
        }

        $user = $this->accounts->userFor($used['account'], $used['workspace']);

        Auth::guard('account')->login($used['account'], remember: true);
        Auth::guard('web')->login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->route('reviews.index');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('account')->logout();
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('account.sign-in');
    }

    protected function browserUser(): ?User
    {
        $user = Auth::guard('web')->user();

        return $user instanceof User && $user->workspace ? $user : null;
    }
}
