<?php

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(LazilyRefreshDatabase::class);

it('creates a user from a public registration request', function () {
    $response = $this->postJson(route('users.store'), [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.test',
        'password' => 'correct-horse-battery',
    ]);

    $response
        ->assertCreated()
        ->assertJsonPath('name', 'Ada Lovelace')
        ->assertJsonMissingPath('password')
        ->assertJsonMissingPath('remember_token');

    $user = User::query()->where('email', 'ada@example.test')->firstOrFail();

    $this->assertModelExists($user);
    expect(Hash::check('correct-horse-battery', $user->password))->toBeTrue();
});

it('rejects invalid public registration data', function () {
    $this->postJson(route('users.store'), [])
        ->assertUnprocessable()
        ->assertInvalid(['name', 'email', 'password']);

    $this->assertDatabaseCount('users', 0);
});
