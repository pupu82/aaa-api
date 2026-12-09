<?php

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Line;
use App\Models\Plant;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

test('every protected user route requires authentication', function (string $method, string $uri) {
    $target = User::factory()->create();

    $this->json($method, str_replace('{user}', $target->uuid, $uri))
        ->assertUnauthorized();
})->with([
    ['GET', '/api/v1/user'],
    ['POST', '/api/v1/logout'],
    ['POST', '/api/v1/password'],
    ['GET', '/api/v1/users'],
    ['POST', '/api/v1/users'],
    ['GET', '/api/v1/users/{user}'],
    ['PATCH', '/api/v1/users/{user}'],
    ['POST', '/api/v1/users/{user}/approve'],
    ['POST', '/api/v1/users/{user}/reset-password'],
    ['POST', '/api/v1/users/{user}/reactivate'],
    ['POST', '/api/v1/users/{user}/deactivate'],
    ['DELETE', '/api/v1/users/{user}'],
]);

test('admin routes are forbidden for inspectors and managers', function (string $role, string $method, string $uri) {
    $actor = User::factory()->create(['role' => Role::from($role)]);
    $target = User::factory()->create();

    Sanctum::actingAs($actor);

    $this->json($method, str_replace('{user}', $target->uuid, $uri))
        ->assertForbidden();
})->with(['inspector', 'manager'])->with([
    ['GET', '/api/v1/users'],
    ['POST', '/api/v1/users'],
    ['GET', '/api/v1/users/{user}'],
    ['PATCH', '/api/v1/users/{user}'],
    ['POST', '/api/v1/users/{user}/approve'],
    ['POST', '/api/v1/users/{user}/reset-password'],
    ['POST', '/api/v1/users/{user}/reactivate'],
    ['POST', '/api/v1/users/{user}/deactivate'],
    ['DELETE', '/api/v1/users/{user}'],
]);

test('a user can view their own account but not another account', function () {
    $inspector = User::factory()->create();
    $other = User::factory()->create();
    Sanctum::actingAs($inspector);

    $this->getJson('/api/v1/users/'.$inspector->uuid)->assertOk();
    $this->getJson('/api/v1/users/'.$other->uuid)->assertForbidden();
});

test('an inactive account is rejected on every authenticated route', function () {
    Sanctum::actingAs(User::factory()->inactive()->create());

    $this->getJson('/api/v1/user')
        ->assertForbidden()
        ->assertJson(['message' => 'Your account has been deactivated.']);
});

test('an admin can list users without exposing internal fields', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->count(3)->create();
    Sanctum::actingAs($admin);

    $response = $this->getJson('/api/v1/users')->assertOk();

    expect($response->json('data'))->toHaveCount(4);

    $first = $response->json('data.0');

    expect($first)->toHaveKeys(['id', 'employee_code', 'name', 'role', 'status'])
        ->and($first)->not->toHaveKey('password')
        ->and($first)->not->toHaveKey('uuid')
        ->and($first['id'])->toBeString();
});

test('an admin can filter the user list by status', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->pending()->count(2)->create();
    Sanctum::actingAs($admin);

    $response = $this->getJson('/api/v1/users?status=pending')->assertOk();

    expect($response->json('data'))->toHaveCount(2);
});

test('the user list accepts team, plant, role and search filters', function () {
    $admin = User::factory()->admin()->create();
    $plantA = Plant::factory()->create();
    $plantB = Plant::factory()->create();
    $teamA = Team::factory()->for($plantA)->create();
    $teamB = Team::factory()->for($plantB)->create();

    $matching = User::factory()->inspector()->forTeam($teamA)->create([
        'name' => 'Siti Inspector',
        'employee_code' => 'EMP-2000',
    ]);
    User::factory()->manager()->forTeam($teamB)->create([
        'name' => 'Budi Manager',
        'employee_code' => 'EMP-3000',
    ]);

    Sanctum::actingAs($admin);

    $this->getJson('/api/v1/users?team_id='.$teamA->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $matching->uuid);

    $this->getJson('/api/v1/users?plant_id='.$plantB->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.role', 'manager');

    $this->getJson('/api/v1/users?role[]=inspector&role[]=manager')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $this->getJson('/api/v1/users?search=siti')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $matching->uuid);

    $this->getJson('/api/v1/users?search=emp-3000')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.employee_code', 'EMP-3000');
});

test('the user list paginates twenty accounts per page', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->count(20)->create();
    Sanctum::actingAs($admin);

    $response = $this->getJson('/api/v1/users')->assertOk();

    expect($response->json('meta.per_page'))->toBe(20)
        ->and($response->json('meta.total'))->toBe(21)
        ->and($response->json('data'))->toHaveCount(20);
});

test('blank user search terms are ignored', function () {
    $admin = User::factory()->admin()->create(['name' => 'Admin Quality']);
    $siti = User::factory()->inspector()->create(['name' => 'Siti Inspector']);

    Sanctum::actingAs($admin);

    $this->getJson('/api/v1/users?search=')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $this->getJson('/api/v1/users?search[]=&search[]=siti')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $siti->uuid);

    $this->getJson('/api/v1/users?search[]=%20%20&search[]=siti')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $siti->uuid);
});

test('malformed user filters return a validation error keyed on the filter', function () {
    Sanctum::actingAs(User::factory()->admin()->create());

    $this->getJson('/api/v1/users?team_id=not-an-id')
        ->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors('team_id.0');

    $this->getJson('/api/v1/users?status=bogus')
        ->assertStatus(422)
        ->assertJsonValidationErrors('status.0');
});

test('an admin can create an active account with a server-generated temporary password', function () {
    $admin = User::factory()->admin()->create();
    $team = Team::factory()->create();
    Sanctum::actingAs($admin);

    $response = $this->postJson('/api/v1/users', [
        'employee_code' => 'EMP-5000',
        'name' => 'New Manager',
        'role' => 'manager',
        'team_id' => $team->id,
    ])->assertCreated()
        ->assertJsonPath('data.role', 'manager')
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.must_change_password', true)
        ->assertJsonStructure(['data' => ['id', 'employee_code'], 'temporary_password']);

    $temporaryPassword = $response->json('temporary_password');

    $user = User::query()->where('employee_code', 'EMP-5000')->firstOrFail();

    expect($temporaryPassword)->toBeString()->toHaveLength(12)
        ->and(Hash::check($temporaryPassword, $user->password))->toBeTrue()
        ->and($user->role)->toBe(Role::Manager)
        ->and($user->status)->toBe(UserStatus::Active)
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->registered_via->value)->toBe('admin')
        ->and($user->approved_by)->toBe($admin->id)
        ->and($user->team_id)->toBe($team->id);

    // The temporary password is returned once and never again.
    $this->getJson('/api/v1/users/'.$user->uuid)
        ->assertOk()
        ->assertJsonMissingPath('temporary_password');
});

test('an admin account creation stores a lowercase employee code in uppercase', function () {
    Sanctum::actingAs(User::factory()->admin()->create());

    $this->postJson('/api/v1/users', [
        'employee_code' => 'emp-5200',
        'name' => 'Uppercase Manager',
        'role' => 'manager',
    ])->assertCreated()
        ->assertJsonPath('data.employee_code', 'EMP-5200');

    expect(User::query()->where('employee_code', 'EMP-5200')->exists())->toBeTrue();
});

test('an admin cannot reuse an employee code in another case', function () {
    Sanctum::actingAs(User::factory()->admin()->create());
    User::factory()->create(['employee_code' => 'EMP-5300']);

    $this->postJson('/api/v1/users', [
        'employee_code' => 'emp-5300',
        'name' => 'Duplicate Inspector',
        'role' => 'inspector',
    ])->assertStatus(422)->assertJsonValidationErrors('employee_code');

    expect(User::query()->whereRaw('UPPER(employee_code) = ?', ['EMP-5300'])->count())->toBe(1);
});

test('a password chosen by the admin is ignored when creating an account', function () {
    Sanctum::actingAs(User::factory()->admin()->create());

    $response = $this->postJson('/api/v1/users', [
        'employee_code' => 'EMP-5100',
        'name' => 'Chosen Password',
        'password' => 'chosen-by-admin',
        'role' => 'inspector',
    ])->assertCreated();

    $user = User::query()->where('employee_code', 'EMP-5100')->firstOrFail();

    expect(Hash::check('chosen-by-admin', $user->password))->toBeFalse()
        ->and(Hash::check($response->json('temporary_password'), $user->password))->toBeTrue();
});

test('an admin can approve a pending account and assign a team', function () {
    $admin = User::factory()->admin()->create();
    $team = Team::factory()->create();
    $pending = User::factory()->pending()->create(['employee_code' => 'EMP-6000']);
    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/users/'.$pending->uuid.'/approve', [
        'team_id' => $team->id,
    ])->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.team.id', $team->id);

    $pending->refresh();

    expect($pending->status)->toBe(UserStatus::Active)
        ->and($pending->team_id)->toBe($team->id)
        ->and($pending->approved_by)->toBe($admin->id)
        ->and($pending->approved_at)->not->toBeNull();
});

test('an account that is not pending cannot be approved again', function () {
    $admin = User::factory()->admin()->create();
    $active = User::factory()->create();
    $team = Team::factory()->create();
    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/users/'.$active->uuid.'/approve', [
        'team_id' => $team->id,
    ])->assertStatus(422)->assertJsonValidationErrors('user');
});

test('an admin cannot deactivate or delete their own account', function () {
    $admin = User::factory()->admin()->create();
    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/users/'.$admin->uuid.'/deactivate')->assertForbidden();
    $this->deleteJson('/api/v1/users/'.$admin->uuid)->assertForbidden();
});

test('the last active admin cannot be deactivated or deleted', function () {
    $first = User::factory()->admin()->create();
    $second = User::factory()->admin()->create();
    Sanctum::actingAs($first);

    $this->postJson('/api/v1/users/'.$second->uuid.'/deactivate')->assertOk();
    $this->postJson('/api/v1/users/'.$first->uuid.'/deactivate')->assertForbidden();
    $this->deleteJson('/api/v1/users/'.$first->uuid)->assertForbidden();
});

test('an admin can deactivate another account and its tokens are revoked', function () {
    $admin = User::factory()->admin()->create();
    $victim = User::factory()->create();
    $victim->createToken('api');
    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/users/'.$victim->uuid.'/deactivate')
        ->assertOk()
        ->assertJsonPath('data.status', 'inactive');

    expect($victim->refresh()->status)->toBe(UserStatus::Inactive)
        ->and($victim->tokens()->count())->toBe(0);
});

test('an admin can soft delete another account', function () {
    $admin = User::factory()->admin()->create();
    $victim = User::factory()->create();
    Sanctum::actingAs($admin);

    $this->deleteJson('/api/v1/users/'.$victim->uuid)->assertNoContent();

    $this->assertSoftDeleted('users', ['id' => $victim->id]);
});

test('an admin resets another account with a temporary password shown once', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create(['employee_code' => 'EMP-7000']);
    $target->createToken('api');
    $target->createToken('api');
    Sanctum::actingAs($admin);

    $response = $this->postJson('/api/v1/users/'.$target->uuid.'/reset-password')
        ->assertOk()
        ->assertJsonPath('data.id', $target->uuid)
        ->assertJsonPath('data.must_change_password', true)
        ->assertJsonStructure(['data' => ['id', 'employee_code'], 'temporary_password']);

    $temporaryPassword = $response->json('temporary_password');

    $target->refresh();

    expect($temporaryPassword)->toBeString()->toHaveLength(12)
        ->and(Hash::check($temporaryPassword, $target->password))->toBeTrue()
        ->and(Hash::check('password', $target->password))->toBeFalse()
        ->and($target->must_change_password)->toBeTrue()
        ->and($target->tokens()->count())->toBe(0);

    $this->getJson('/api/v1/users/'.$target->uuid)
        ->assertOk()
        ->assertJsonMissingPath('temporary_password');
});

test('a reset password replaces the old one and forces a change after login', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create(['employee_code' => 'EMP-7100']);
    Sanctum::actingAs($admin);

    $temporaryPassword = $this->postJson('/api/v1/users/'.$target->uuid.'/reset-password')
        ->assertOk()
        ->json('temporary_password');

    $this->app['auth']->forgetGuards();

    $this->postJson('/api/v1/login', [
        'employee_code' => 'EMP-7100',
        'password' => 'password',
    ])->assertUnauthorized();

    $this->postJson('/api/v1/login', [
        'employee_code' => 'EMP-7100',
        'password' => $temporaryPassword,
    ])
        ->assertOk()
        ->assertJsonPath('user.must_change_password', true);
});

test('an admin cannot reset their own password through the admin route', function () {
    $admin = User::factory()->admin()->create();
    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/users/'.$admin->uuid.'/reset-password')
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    expect(Hash::check('password', $admin->refresh()->password))->toBeTrue();
});

test('an admin can reset another admin even when only two admins exist', function () {
    $actor = User::factory()->admin()->create();
    $target = User::factory()->admin()->create();
    Sanctum::actingAs($actor);

    $this->postJson('/api/v1/users/'.$target->uuid.'/reset-password')
        ->assertOk()
        ->assertJsonPath('data.id', $target->uuid);

    expect($target->refresh()->must_change_password)->toBeTrue();
});

test('a soft-deleted account cannot be reset', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create();
    $target->delete();
    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/users/'.$target->uuid.'/reset-password')
        ->assertNotFound()
        ->assertJsonPath('code', 'not_found');
});

test('an admin can rename another account and move it to another team', function () {
    $admin = User::factory()->admin()->create();
    $team = Team::factory()->create();
    $target = User::factory()->create(['name' => 'Old Name']);
    Sanctum::actingAs($admin);

    $this->patchJson('/api/v1/users/'.$target->uuid, [
        'name' => 'New Name',
        'team_id' => $team->id,
    ])->assertOk()
        ->assertJsonPath('data.name', 'New Name')
        ->assertJsonPath('data.team.id', $team->id);

    $target->refresh();

    expect($target->name)->toBe('New Name')
        ->and($target->team_id)->toBe($team->id);
});

test('the user resource exposes the assigned line', function () {
    $admin = User::factory()->admin()->create();
    $team = Team::factory()->create();
    $line = Line::factory()->create([
        'plant_id' => $team->plant_id,
        'code' => 'STT-1',
    ]);
    $target = User::factory()->forTeam($team)->forLine($line)->create();
    Sanctum::actingAs($admin);

    $this->getJson('/api/v1/users/'.$target->uuid)
        ->assertOk()
        ->assertJsonPath('data.line.id', $line->id)
        ->assertJsonPath('data.line.code', 'STT-1')
        ->assertJsonPath('data.line.name', $line->name);
});

test('moving an account to another team clears its line', function () {
    $admin = User::factory()->admin()->create();
    $plant = Plant::factory()->create();
    $team = Team::factory()->for($plant)->create();
    $line = Line::factory()->for($plant)->create();
    $otherTeam = Team::factory()->create();
    $target = User::factory()->forTeam($team)->forLine($line)->create();
    Sanctum::actingAs($admin);

    $this->patchJson('/api/v1/users/'.$target->uuid, ['team_id' => $otherTeam->id])
        ->assertOk()
        ->assertJsonPath('data.team.id', $otherTeam->id)
        ->assertJsonPath('data.line', null);

    expect($target->refresh()->line_id)->toBeNull();
});

test('a user can rename their own account but cannot move themselves to another team', function () {
    $inspector = User::factory()->inspector()->create();
    $team = Team::factory()->create();
    Sanctum::actingAs($inspector);

    $this->patchJson('/api/v1/users/'.$inspector->uuid, ['name' => 'Renamed'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed');

    $this->patchJson('/api/v1/users/'.$inspector->uuid, ['team_id' => $team->id])
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');

    expect($inspector->refresh()->team_id)->not->toBe($team->id);
});

test('a user update cannot change identity or authorization fields', function (array $payload, string $field) {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create();
    Sanctum::actingAs($admin);

    $this->patchJson('/api/v1/users/'.$target->uuid, $payload)
        ->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors($field);
})->with([
    'employee code' => [['employee_code' => 'EMP-9999'], 'employee_code'],
    'role' => [['role' => 'manager'], 'role'],
    'status' => [['status' => 'inactive'], 'status'],
    'password' => [['password' => 'secret'], 'password'],
]);

test('a soft-deleted account cannot be updated', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create();
    $target->delete();
    Sanctum::actingAs($admin);

    $this->patchJson('/api/v1/users/'.$target->uuid, ['name' => 'Ghost'])
        ->assertNotFound()
        ->assertJsonPath('code', 'not_found');
});

test('an admin can reactivate an inactive account that still has a team', function () {
    $admin = User::factory()->admin()->create();
    $team = Team::factory()->create();
    $target = User::factory()->inactive()->forTeam($team)->create(['approved_by' => $admin->id]);
    $target->createToken('api');
    $originalApprover = $target->approved_by;
    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/users/'.$target->uuid.'/reactivate')
        ->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.team.id', $team->id);

    $target->refresh();

    expect($target->status)->toBe(UserStatus::Active)
        ->and($target->team_id)->toBe($team->id)
        ->and($target->approved_by)->toBe($originalApprover)
        ->and($target->tokens()->count())->toBe(0);
});

test('an inactive account without a team needs a team to be reactivated', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->inactive()->create(['team_id' => null]);
    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/users/'.$target->uuid.'/reactivate')
        ->assertStatus(422)
        ->assertJsonValidationErrors('team_id');

    expect($target->refresh()->status)->toBe(UserStatus::Inactive);
});

test('an inactive account without a team can be reactivated with a new team', function () {
    $admin = User::factory()->admin()->create();
    $team = Team::factory()->create();
    $target = User::factory()->inactive()->create(['team_id' => null]);
    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/users/'.$target->uuid.'/reactivate', ['team_id' => $team->id])
        ->assertOk()
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.team.id', $team->id);

    expect($target->refresh()->team_id)->toBe($team->id);
});

test('only an inactive account can be reactivated', function (UserStatus $status) {
    $admin = User::factory()->admin()->create();
    $team = Team::factory()->create();
    $target = User::factory()->forTeam($team)->create(['status' => $status]);
    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/users/'.$target->uuid.'/reactivate')
        ->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors('user');
})->with([
    'active' => [UserStatus::Active],
    'pending' => [UserStatus::Pending],
]);

test('an admin cannot reactivate their own account', function () {
    $admin = User::factory()->admin()->create();
    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/users/'.$admin->uuid.'/reactivate')
        ->assertForbidden()
        ->assertJsonPath('code', 'forbidden');
});

test('a reactivated account can sign in again', function () {
    $admin = User::factory()->admin()->create();
    $team = Team::factory()->create();
    $target = User::factory()->inactive()->forTeam($team)->create(['employee_code' => 'EMP-8100']);
    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/users/'.$target->uuid.'/reactivate')->assertOk();

    $this->app['auth']->forgetGuards();

    $this->postJson('/api/v1/login', [
        'employee_code' => 'EMP-8100',
        'password' => 'password',
    ])->assertOk()
        ->assertJsonPath('user.id', $target->uuid)
        ->assertJsonStructure(['token']);
});
