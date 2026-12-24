<?php

declare(strict_types=1);

namespace App\Files;

use App\Access\Person;
use App\Orders\Order;
use App\Orders\OrderView;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class FileController
{
    public function __construct(private readonly FileUploads $uploads, private readonly OrderView $view) {}

    public function store(Request $request, Order $order, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('upload', Order::class);
        $upload = $this->checkedUpload($request);
        $name = $request->filled('name') ? $request->string('name')->toString() : null;

        return $this->answer($this->uploads->add($order->id, $person, $request->integer('version'), $upload, $name), $person);
    }

    public function storeVersion(Request $request, File $file, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('upload', Order::class);
        $upload = $this->checkedUpload($request);

        return $this->answer($this->uploads->addVersion($file, $person, $request->integer('version'), $upload), $person);
    }

    /** Everybody who is signed in may download. Always an attachment, so the browser never runs the content. */
    public function download(FileVersion $version): StreamedResponse
    {
        return Storage::download($version->path, $version->original_name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function checkedUpload(Request $request): UploadedFile
    {
        $request->validate([
            'version' => ['required', 'integer', 'between:1,2147483647'],
            'name' => ['nullable', 'string', 'max:120'],
            'file' => ['bail', 'required', new AllowedFile],
        ]);

        /** @var UploadedFile $upload */
        $upload = $request->file('file');

        return $upload;
    }

    private function answer(Order $order, Person $person): JsonResponse
    {
        return new JsonResponse(['data' => $this->view->for($person, $order)], 201);
    }
}
