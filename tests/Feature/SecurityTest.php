<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Role;

test('responses include security headers', function () {
    $response = $this->get(route('home'));

    $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
    $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

test('contact form is rate limited', function () {
    $payload = ['name' => 'Ana', 'email' => 'ana@example.com', 'message' => 'Hola'];

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('contact.store'), $payload)->assertRedirect();
    }

    $this->post(route('contact.store'), $payload)->assertTooManyRequests();
});

test('unknown appearance cookie values are ignored', function () {
    $response = $this->withUnencryptedCookie('appearance', "dark';alert(1);//")
        ->get(route('home'));

    $response->assertOk();
    $response->assertDontSee('alert(1)', false);
});

test('super-admin role permissions cannot be modified', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $user = User::factory()->create();
    $user->assignRole('super-admin');

    $role = Role::findByName('super-admin');
    $before = $role->permissions->count();

    $this->actingAs($user)
        ->put(route('admin.roles.update', $role), ['permissions' => []])
        ->assertRedirect(route('admin.roles'));

    expect($role->fresh()->permissions->count())->toBe($before);
});

test('other roles can still be updated by super-admin', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $user = User::factory()->create();
    $user->assignRole('super-admin');

    $role = Role::findByName('editor');

    $this->actingAs($user)
        ->put(route('admin.roles.update', $role), ['permissions' => ['dashboard.view', 'users.view']])
        ->assertRedirect(route('admin.roles'));

    expect($role->fresh()->permissions->pluck('name')->sort()->values()->all())
        ->toBe(['dashboard.view', 'users.view']);
});
