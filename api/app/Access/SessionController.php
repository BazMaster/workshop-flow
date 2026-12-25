<?php

declare(strict_types=1);

namespace App\Access;

use App\Scheduling\Day;
use App\Workshop\ClosedDays;
use App\Workshop\DemoPeople;
use App\Workshop\Workshop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SessionController
{
    public function __construct(private readonly Workshop $workshop, private readonly ClosedDays $closedDays) {}

    public function show(Request $request): JsonResponse
    {
        $person = $request->user();

        return new JsonResponse([
            'user' => $person === null ? null : [
                'id' => $person->id,
                'name' => $person->name,
                'role' => $person->role->value,
            ],
            'demoMode' => $this->workshop->isDemo(),
            'workshop' => [
                'name' => $this->workshop->name(),
                'timeZone' => config('workshop.timezone'),
                'today' => $this->workshop->today()->toString(),
                'holidays' => array_map(fn (Day $day) => $day->toString(), $this->closedDays->all()),
            ],
            // Parts of the program that can be turned off. The pages hide what is off.
            'modules' => ['materials' => config()->boolean('workshop.materials')],
            'realtime' => $person === null ? null : ['key' => config('broadcasting.connections.reverb.key')],
            'upload' => [
                'maxBytes' => config('workshop.files.max_bytes'),
                'extensions' => array_keys(config()->array('workshop.files.types')),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        // The same message for a wrong email and a wrong password, so it does not tell who works here.
        if (! Auth::attempt($credentials)) {
            throw ValidationException::withMessages(['email' => 'The email or the password is wrong.']);
        }

        return $this->signedIn($request);
    }

    public function storeDemo(Request $request): JsonResponse
    {
        abort_unless($this->workshop->isDemo(), 404);

        $request->validate(['role' => ['required', Rule::enum(Role::class)]]);
        $role = Role::from($request->string('role')->toString());

        Auth::login(Person::query()->where('email', DemoPeople::email($role))->firstOrFail());

        return $this->signedIn($request);
    }

    public function destroy(Request $request): Response
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    private function signedIn(Request $request): JsonResponse
    {
        // A new session id, so that an id known before the sign-in is useless.
        $request->session()->regenerate();

        return $this->show($request);
    }
}
