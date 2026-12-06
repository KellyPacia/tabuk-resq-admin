<?php

use App\Models\User;

test('a responder user keeps the responder role after migrations run', function () {
    $user = User::factory()->create([
        'role' => 'responder',
        'responder_status' => 'approved',
    ]);

    // Re-running the dispatcher-removal migration must not touch responder rows.
    $migration = require database_path('migrations/2026_12_04_000003_remove_dispatcher_role.php');
    $migration->up();

    expect($user->fresh()->role)->toBe('responder');
});

test('the users role column accepts citizen responder and admin', function () {
    foreach (['citizen', 'responder', 'admin'] as $role) {
        $user = User::factory()->create(['role' => $role]);
        expect($user->fresh()->role)->toBe($role);
    }
});
