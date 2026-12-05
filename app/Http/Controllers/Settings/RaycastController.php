<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Signs the Raycast extension in with a token (routes/api.php). There's one
 * at a time: making a new one signs the old one out.
 */
class RaycastController extends Controller
{
    public const TOKEN_NAME = 'Raycast';

    public function edit(Request $request): Response
    {
        $user = $this->user($request);
        $token = $user->tokens()->where('name', self::TOKEN_NAME)->latest('id')->first();

        return Inertia::render('settings/raycast', [
            'token' => $token === null ? null : [
                'created_on' => $token->created_at?->setTimezone($user->timezone)->toDateString(),
                'last_used_on' => $token->last_used_at?->setTimezone($user->timezone)->toDateString(),
            ],
            // Shown once, straight after it's made. Only a hash is stored.
            'new_token' => $request->session()->get('raycast_token'),
            'server' => rtrim((string) config('app.url'), '/'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        $user->tokens()->where('name', self::TOKEN_NAME)->delete();
        $token = $user->createToken(self::TOKEN_NAME);

        return to_route('raycast.edit')->with('raycast_token', $token->plainTextToken);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->user($request)->tokens()->where('name', self::TOKEN_NAME)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Raycast is signed out.']);

        return to_route('raycast.edit');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
