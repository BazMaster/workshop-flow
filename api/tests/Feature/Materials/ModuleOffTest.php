<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

test('the browser knows whether the module is on', function () {
    $this->getJson('/api/session')->assertOk()->assertJsonPath('modules.materials', config('workshop.materials'));
});

test('without the module its addresses do not exist, dates ignore its data, and the data stays', function () {
    needsMaterials(false);
    $order = createOrder();
    $stage = stage($order, 'Cutting')->id;
    DB::table('stage_materials')->insert([
        ['stage_id' => $stage, 'name' => 'Hinges', 'expected_on' => '2026-03-20'],
        ['stage_id' => $stage, 'name' => 'Glue', 'expected_on' => null],
    ]);

    $data = $this->getJson("/api/orders/{$order->id}")->assertOk()->json('data');
    expect($data['forecast']['finish'])->toBe('2026-03-10')
        ->and($data['forecastConfirmed'])->toBeTrue()
        ->and($data['stages'][1])->not->toHaveKey('materials');

    foreach ([['GET', 'material-names'], ['POST', "stages/{$stage}/materials"], ['PUT', 'materials/arrived'], ['PUT', 'materials/expected'],
        ['POST', 'materials/expected/preview'], ['PUT', 'materials/1'], ['DELETE', 'materials/1']] as [$method, $path]) {
        $this->json($method, "/api/{$path}")->assertNotFound();
    }

    act($order, 'Drawing', 'start')->assertOk();
    act($order, 'Drawing', 'finish')->assertOk();
    act($order, 'Cutting', 'start')->assertOk();
    expect($this->getJson("/api/orders/{$order->id}/history")->json('data.0.changes'))->toBe([])
        ->and(DB::table('stage_materials')->count())->toBe(2);
});
