<?php

use App\Models\User;
use App\Repository\Contracts\UserRepositoryInterface;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('creates and finds users through the bound repository', function () {
    $repository = app(UserRepositoryInterface::class);

    $user = $repository->create([
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.test',
        'password' => 'password',
    ]);

    $foundUser = $repository->find($user->getKey());

    expect($user)->toBeInstanceOf(User::class);
    expect($foundUser)->toBeInstanceOf(User::class);
    expect($foundUser?->is($user))->toBeTrue();

    $this->assertModelExists($user);
});

it('returns null when the user does not exist', function () {
    $repository = app(UserRepositoryInterface::class);

    expect($repository->find(999))->toBeNull();
});
