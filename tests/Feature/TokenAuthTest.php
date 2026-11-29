<?php

use App\Models\User;

it('rejects requests without a token and with an invalid token', function () {
    $this->getJson('/api/me')->assertUnauthorized();
    $this->getJson('/api/me', ['Authorization' => 'Bearer token-invalido'])->assertUnauthorized();
});

it('returns the user for a valid bearer token and revokes it on logout', function () {
    User::factory()->create(['email' => 't@example.com', 'password' => 'segredo123', 'role' => 'buyer']);
    $token = $this->postJson('/api/login', ['email' => 't@example.com', 'password' => 'segredo123'])->json('token');

    $this->getJson('/api/me', ['Authorization' => "Bearer $token"])->assertOk()->assertJsonPath('email', 't@example.com');
    $this->postJson('/api/logout', [], ['Authorization' => "Bearer $token"])->assertOk();

    $this->assertDatabaseCount('personal_access_tokens', 0);
});

it('forbids buyers and sellers from the master admin area', function () {
    foreach (['buyer', 'seller'] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]), 'sanctum')
            ->getJson('/api/admin/overview')->assertForbidden();
    }
});

it('requires login to list or create orders', function () {
    $this->getJson('/api/orders')->assertUnauthorized();
    $this->postJson('/api/orders', [])->assertUnauthorized();
});
