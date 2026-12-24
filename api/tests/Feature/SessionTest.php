<?php

declare(strict_types=1);

use App\Access\Person;
use App\Access\Role;
use App\Workshop\DemoPeople;

test('a guest gets public settings but no WebSocket key', function () {
    $this->getJson('/api/session')->assertOk()
        ->assertJson(['user' => null, 'demoMode' => false, 'realtime' => null, 'workshop' => ['today' => '2026-03-02']]);
});

test('sign-in and sign-out', function () {
    $person = worker();

    $this->postJson('/api/session', ['email' => $person->email, 'password' => 'correct horse battery'])
        ->assertOk()
        ->assertJson(['user' => ['name' => 'Worker', 'role' => 'worker'], 'realtime' => ['key' => 'test-key']]);
    $this->assertAuthenticatedAs($person);

    $this->deleteJson('/api/session')->assertNoContent();
    $this->assertGuest();
});

test('a wrong password and an unknown email look the same', function () {
    $wrong = $this->postJson('/api/session', ['email' => worker()->email, 'password' => 'wrong'])->assertUnprocessable();
    $unknown = $this->postJson('/api/session', ['email' => 'nobody@example.test', 'password' => 'wrong'])->assertUnprocessable();

    expect($wrong->json())->toBe($unknown->json());
    $this->assertGuest();
});

test('guessing passwords is limited', function () {
    foreach (range(1, 10) as $attempt) {
        $this->postJson('/api/session', ['email' => 'a@example.test', 'password' => 'wrong'])->assertUnprocessable();
    }

    $this->postJson('/api/session', ['email' => 'a@example.test', 'password' => 'wrong'])->assertTooManyRequests();
});

test('demo sign-in does not exist outside demo mode', function () {
    DemoPeople::create(Role::Manager);

    $this->postJson('/api/demo-session', ['role' => 'manager'])->assertNotFound();
    $this->assertGuest();
});

test('demo sign-in in demo mode', function (Role $role) {
    config(['workshop.demo' => true]);
    DemoPeople::create($role);

    $this->postJson('/api/demo-session', ['role' => $role->value])->assertOk()->assertJsonPath('user.role', $role->value);
})->with(Role::cases());

test('demo sign-in never opens the account of a real person', function () {
    config(['workshop.demo' => true]);
    manager();

    $this->postJson('/api/demo-session', ['role' => 'manager'])->assertNotFound();
    $this->postJson('/api/demo-session', ['role' => 'owner'])->assertUnprocessable();
    $this->assertGuest();
});

test('"today" follows the time zone of the workshop', function () {
    config(['workshop.timezone' => 'Pacific/Auckland']);
    $this->travelTo('2026-03-02 20:00:00');

    $this->getJson('/api/session')->assertJsonPath('workshop.today', '2026-03-03');
});

test('adding a person', function () {
    $this->artisan('person:add', ['name' => 'Ana', 'email' => 'ana@example.test', 'role' => 'designer'])
        ->expectsQuestion('Password (10 characters or more)', 'long enough password')
        ->assertSuccessful();

    expect(Person::query()->where('email', 'ana@example.test')->firstOrFail()->role)->toBe(Role::Designer);

    $this->artisan('person:add', ['name' => 'Bob', 'email' => 'bob@example.test', 'role' => 'designer'])
        ->expectsQuestion('Password (10 characters or more)', 'short')
        ->assertFailed();
});

test('visitors of the demo do not use up the attempts of each other', function () {
    config(['workshop.demo' => true]);
    DemoPeople::create(Role::Worker);

    foreach (range(1, 15) as $visitor) {
        $this->postJson('/api/demo-session', ['role' => 'worker'])->assertOk();
    }
});

test('a sign-in with lists instead of texts is refused', function () {
    $this->postJson('/api/session', ['email' => [], 'password' => []])->assertUnprocessable();
});
