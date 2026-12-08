<?php

use App\Enums\RegistrationSource;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Line;
use App\Models\PartType;
use App\Models\Plant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;

test('the seeder creates the initial plants, lines, part types and configured admin', function () {
    config(['aaa.admin_seed.password' => 'temporary-secret']);

    $this->seed(DatabaseSeeder::class);

    expect(Plant::count())->toBe(16)
        ->and(Plant::where('code', 'BCP')->exists())->toBeTrue()
        ->and(Plant::where('code', 'WAREHOUSE-G')->exists())->toBeTrue()
        ->and(Plant::where('code', 'STF')->exists())->toBeFalse()
        ->and(Line::count())->toBe(88)
        ->and(Line::where('code', 'UCP-4')->exists())->toBeTrue()
        ->and(Line::where('code', 'STT-5')->exists())->toBeTrue()
        ->and(Line::where('code', 'STF-A1')->exists())->toBeTrue()
        ->and(Line::where('code', 'STF-G5')->exists())->toBeTrue()
        ->and(Line::where('code', 'ASS-A1')->exists())->toBeTrue()
        ->and(Line::where('code', 'ASS-G5')->exists())->toBeTrue()
        ->and(Line::query()->where('code', 'UCP-1')->firstOrFail()->plant->code)->toBe('UCP')
        ->and(Line::query()->where('code', 'STT-5')->firstOrFail()->plant->code)->toBe('PLANT-A')
        ->and(Line::query()->where('code', 'IP-C')->firstOrFail()->plant->code)->toBe('PLANT-C')
        ->and(Line::query()->where('code', 'STF-G5')->firstOrFail()->plant->code)->toBe('PLANT-G')
        ->and(Line::query()->where('code', 'ASS-A1')->firstOrFail()->plant->code)->toBe('PLANT-A')
        ->and(PartType::count())->toBe(4)
        ->and(PartType::query()->orderBy('id')->pluck('name')->all())
        ->toBe(['Upper', 'Bottom', 'Bottom Stockfit', 'Sepatu']);

    $admin = User::query()
        ->where('employee_code', config('aaa.admin_seed.employee_code'))
        ->firstOrFail();

    expect($admin->role)->toBe(Role::Admin)
        ->and($admin->status)->toBe(UserStatus::Active)
        ->and($admin->registered_via)->toBe(RegistrationSource::Admin)
        ->and($admin->must_change_password)->toBeTrue()
        ->and(Hash::check('temporary-secret', $admin->password))->toBeTrue();
});

test('the seeder normalizes a lowercase configured admin code', function () {
    config([
        'aaa.admin_seed.password' => 'temporary-secret',
        'aaa.admin_seed.employee_code' => 'admin123',
    ]);

    $this->seed(DatabaseSeeder::class);

    $admin = User::query()->where('employee_code', 'ADMIN123')->firstOrFail();

    expect($admin->employee_code)->toBe('ADMIN123');
});

test('the seeder skips the admin account when no password is configured', function () {
    config(['aaa.admin_seed.password' => null]);

    $this->seed(DatabaseSeeder::class);

    expect(User::query()->where('role', Role::Admin->value)->exists())->toBeFalse();
});

test('seeding twice does not duplicate rows', function () {
    config(['aaa.admin_seed.password' => 'temporary-secret']);

    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Plant::count())->toBe(16)
        ->and(Line::count())->toBe(88)
        ->and(PartType::count())->toBe(4)
        ->and(User::query()->count())->toBe(1);
});
