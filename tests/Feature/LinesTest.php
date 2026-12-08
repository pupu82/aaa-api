<?php

use App\Models\Line;
use App\Models\Plant;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Sanctum::actingAs(User::factory()->admin()->create());
});

test('an admin can list, create, update and soft delete lines', function () {
    $plant = Plant::factory()->create(['code' => 'UCP', 'name' => 'UCP']);
    $otherPlant = Plant::factory()->create(['code' => 'STT', 'name' => 'STT']);
    Line::factory()->create(['plant_id' => $plant->id, 'code' => 'UCP-9']);

    $this->getJson('/api/v1/lines')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.plant.id', $plant->id);

    $created = $this->postJson('/api/v1/lines', [
        'plant_id' => $plant->id,
        'code' => 'UCP-1',
        'name' => 'UCP-1',
    ])->assertCreated()
        ->assertJsonPath('data.code', 'UCP-1')
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.plant.id', $plant->id);

    $line = Line::query()->where('code', 'UCP-1')->firstOrFail();

    $this->getJson('/api/v1/lines/'.$line->id)
        ->assertOk()
        ->assertJsonPath('data.name', 'UCP-1');

    $this->patchJson('/api/v1/lines/'.$line->id, [
        'plant_id' => $otherPlant->id,
        'name' => 'Renamed Line',
    ])->assertOk()
        ->assertJsonPath('data.plant_id', $otherPlant->id)
        ->assertJsonPath('data.name', 'Renamed Line');

    $this->deleteJson('/api/v1/lines/'.$line->id)->assertNoContent();

    $this->assertSoftDeleted('lines', ['id' => $line->id]);
    expect($created->json('data.code'))->toBe('UCP-1');
});

test('line codes are unique within a plant but can repeat in another plant', function () {
    $plant = Plant::factory()->create();
    $otherPlant = Plant::factory()->create();
    Line::factory()->create(['plant_id' => $plant->id, 'code' => 'UCP-1']);

    $this->postJson('/api/v1/lines', [
        'plant_id' => $plant->id,
        'code' => 'UCP-1',
        'name' => 'Duplicate',
    ])->assertStatus(422)
        ->assertJsonValidationErrors('code');

    $this->postJson('/api/v1/lines', [
        'plant_id' => $otherPlant->id,
        'code' => 'UCP-1',
        'name' => 'UCP-1',
    ])->assertCreated();

    $first = Line::query()->where('plant_id', $plant->id)->firstOrFail();
    $second = Line::query()->where('plant_id', $otherPlant->id)->firstOrFail();

    $this->patchJson('/api/v1/lines/'.$second->id, ['plant_id' => $plant->id, 'code' => $first->code])
        ->assertStatus(422)
        ->assertJsonValidationErrors('code');

    $this->patchJson('/api/v1/lines/'.$second->id, ['plant_id' => $plant->id])
        ->assertStatus(422)
        ->assertJsonValidationErrors('code');
});

test('a deleted line code can be reused in the same plant', function () {
    $plant = Plant::factory()->create();
    $line = Line::factory()->create(['plant_id' => $plant->id, 'code' => 'UCP-1']);

    $this->deleteJson('/api/v1/lines/'.$line->id)->assertNoContent();

    $this->postJson('/api/v1/lines', [
        'plant_id' => $plant->id,
        'code' => 'UCP-1',
        'name' => 'UCP-1 again',
    ])->assertCreated();

    expect(Line::query()->where('code', 'UCP-1')->count())->toBe(1)
        ->and(Line::withTrashed()->where('code', 'UCP-1')->count())->toBe(2);
});

test('line validation requires an existing plant, code and name', function () {
    $this->postJson('/api/v1/lines', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['plant_id', 'code', 'name']);

    $this->postJson('/api/v1/lines', [
        'plant_id' => 9999,
        'code' => 'UCP-1',
        'name' => 'UCP-1',
    ])->assertStatus(422)
        ->assertJsonValidationErrors('plant_id');
});

test('a line cannot be created under a soft-deleted plant', function () {
    $plant = Plant::factory()->create();
    $plant->delete();

    $this->postJson('/api/v1/lines', [
        'plant_id' => $plant->id,
        'code' => 'UCP-1',
        'name' => 'UCP-1',
    ])->assertStatus(422)
        ->assertJsonValidationErrors('plant_id');
});

test('the line list can be filtered by plant, search, code and active flag', function () {
    $ucp = Plant::factory()->create(['code' => 'UCP']);
    $stt = Plant::factory()->create(['code' => 'STT']);
    $other = Plant::factory()->create(['code' => 'ASS']);

    Line::factory()->create(['plant_id' => $ucp->id, 'code' => 'UCP-1', 'name' => 'Upper Line 1', 'is_active' => true]);
    Line::factory()->create(['plant_id' => $ucp->id, 'code' => 'UCP-2', 'name' => 'Upper Line 2', 'is_active' => false]);
    Line::factory()->create(['plant_id' => $stt->id, 'code' => 'STT-1', 'name' => 'Stitching Line 1', 'is_active' => true]);
    Line::factory()->create(['plant_id' => $other->id, 'code' => 'ASS-A1', 'name' => 'Assembly A1', 'is_active' => true]);

    $this->getJson('/api/v1/lines?plant_id='.$ucp->id)
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.code', 'UCP-1')
        ->assertJsonPath('data.1.code', 'UCP-2');

    $this->getJson('/api/v1/lines?plant_id[]='.$ucp->id.'&plant_id[]='.$stt->id)
        ->assertOk()
        ->assertJsonCount(3, 'data');

    $this->getJson('/api/v1/lines?search=assembly')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'ASS-A1');

    $this->getJson('/api/v1/lines?code[]=UCP-1&code[]=STT-1')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.code', 'STT-1')
        ->assertJsonPath('data.1.code', 'UCP-1');

    $this->getJson('/api/v1/lines?is_active=0')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'UCP-2');
});
