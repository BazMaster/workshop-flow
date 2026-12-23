<?php

declare(strict_types=1);

use App\Files\FileVersion;
use Illuminate\Support\Facades\Storage;

test('a new version keeps the old one', function () {
    $order = createOrder();
    $this->actingAs(designer());

    $this->post("/api/orders/{$order->id}/files", ['version' => 1, 'name' => 'Drawing', 'file' => upload('a.dxf', "0\nSECTION\nold\n")])->assertCreated();
    $file = $order->files()->firstOrFail();
    $data = $this->post("/api/files/{$file->id}/versions", ['version' => 2, 'file' => upload('b.dxf', "0\nSECTION\nnew\n")])
        ->assertCreated()->json('data.files.0');

    expect($data['name'])->toBe('Drawing')
        ->and(array_column($data['versions'], 'originalName', 'number'))->toBe([2 => 'b.dxf', 1 => 'a.dxf'])
        ->and($data['versions'][0]['uploadedBy'])->toBe('Designer');

    $this->actingAs(worker());
    [$new, $old] = $data['versions'];
    expect($this->get("/api/file-versions/{$old['id']}/download")->streamedContent())->toContain('old');
    $answer = $this->get("/api/file-versions/{$new['id']}/download")->assertDownload('b.dxf');
    expect($answer->streamedContent())->toContain('new')
        ->and($answer->headers->get('Content-Type'))->toBe('application/octet-stream')
        ->and($answer->headers->get('X-Content-Type-Options'))->toBe('nosniff');

    expect($this->getJson("/api/orders/{$order->id}/history")->json('data.0.changes.0'))
        ->toMatchArray(['from' => 'Drawing, version 1', 'to' => 'Drawing, version 2']);
});

test('dangerous or wrong files are refused', function (Closure $file) {
    $order = createOrder();

    $this->post("/api/orders/{$order->id}/files", ['version' => 1, 'file' => $file()], ['Accept' => 'application/json'])
        ->assertJsonValidationErrors('file');
    expect(FileVersion::query()->count())->toBe(0)->and(Storage::allFiles())->toBe([]);
})->with([
    'a script' => [fn () => upload('run.php', '<?php echo 1;')],
    'SVG' => [fn () => upload('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')],
    'a page named as a picture' => [fn () => upload('a.png', '<html><script>alert(1)</script></html>')],
    'a page named as a drawing' => [fn () => upload('a.dxf', '<!DOCTYPE html><html><script>alert(1)</script></html>')],
    'too big' => [fn () => upload('a.pdf', '%PDF-1.4'.str_repeat(' ', 10 * 1024 * 1024))],
    'no extension' => [fn () => upload('drawing', 'text')],
    'not a file' => [fn () => 'text'],
]);

test('allowed pictures and documents', function (Closure $file) {
    $order = createOrder();

    $this->post("/api/orders/{$order->id}/files", ['version' => 1, 'file' => $file()])->assertCreated();
})->with([
    'png' => [fn () => picture('a.png')],
    'jpg in capitals' => [fn () => upload('A.JPG', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00")],
    'pdf' => [fn () => upload('a.pdf', "%PDF-1.4\n%%EOF")],
]);

test('a conflict or a cancelled order leaves no file on the disk', function () {
    $order = createOrder();
    act($order, 'Drawing', 'start')->assertOk();
    $upload = fn (int $version) => $this->post("/api/orders/{$order->id}/files", ['version' => $version, 'file' => picture('a.png')], ['Accept' => 'application/json']);

    $upload(1)->assertConflict();
    $this->postJson("/api/orders/{$order->id}/cancel", ['version' => 2, 'reason' => 'x'])->assertOk();
    $upload(3)->assertUnprocessable();

    expect(Storage::allFiles())->toBe([]);
});

test('a strange file name cannot leave the folder', function () {
    $order = createOrder();

    $data = $this->post("/api/orders/{$order->id}/files", ['version' => 1, 'file' => picture('../../etc/'.str_repeat('é', 200).'.png')])->assertCreated()->json('data.files.0');

    expect(mb_strlen($data['name']))->toBeLessThanOrEqual(120)
        ->and($data['name'])->toEndWith('.png')->not->toContain('/')
        ->and(FileVersion::query()->firstOrFail()->path)->toMatch('#^files/[0-9a-f-]{36}$#');
    $this->get("/api/file-versions/{$data['versions'][0]['id']}/download")->assertOk();
});
