<?php

namespace Laracord\Http\Controllers;

use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

use function React\Async\await;

class LoginController extends Controller
{
    /**
     * Redirect the user to Discord.
     */
    public function create(Request $request): RedirectResponse
    {
        if (! config('discord.client_secret')) {
            throw new Exception('You must provide a Discord client secret to log in.');
        }

        $request->session()->put('login.state', $state = Str::random(40));

        return redirect()->away('https://discord.com/oauth2/authorize?'.http_build_query([
            'client_id' => $this->discord()->application->id,
            'response_type' => 'code',
            'scope' => 'identify',
            'prompt' => 'none',
            'redirect_uri' => route('login.callback'),
            'state' => $state,
        ]));
    }

    /**
     * Log the user in.
     */
    public function store(Request $request, string $redirect): RedirectResponse
    {
        $state = $request->session()->pull('login.state');
        $code = $request->query('code');

        abort_unless($state && $state === $request->query('state') && is_string($code), 403);

        $session = await($this->discord()->sessions->exchangeAuthorizationCode($code, route('login.callback')));

        $user = await($session->getCurrentUser());

        Auth::login($this->bot()->getUserModel()::updateOrCreate(
            ['discord_id' => $user->id],
            ['username' => $user->username],
        ));

        return redirect()->intended($redirect);
    }

    /**
     * Log the user out.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
