<?php

declare(strict_types=1);

namespace App\Files;

use App\Access\Person;
use App\Audit\Action;
use App\Audit\Change;
use App\Audit\Entry;
use App\Orders\ChangeOrder;
use App\Orders\Order;
use App\Orders\OrderState;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Saves uploaded files. A changed file is a new version; old versions stay.
 */
final readonly class FileUploads
{
    public function __construct(private ChangeOrder $changeOrder) {}

    public function add(int $orderId, Person $person, int $seenVersion, UploadedFile $upload, ?string $name): Order
    {
        $name ??= $this->nameOf($upload);

        return $this->save($orderId, $person, $seenVersion, $upload, function (Order $order, array $version) use ($name): Entry {
            $file = $order->files()->create(['name' => $name]);
            $file->versions()->create(['number' => 1, ...$version]);

            return new Entry(Action::FileAdded, changes: [new Change('file', null, null, $name)]);
        });
    }

    public function addVersion(File $file, Person $person, int $seenVersion, UploadedFile $upload): Order
    {
        return $this->save($file->order_id, $person, $seenVersion, $upload, function (Order $order, array $version) use ($file): Entry {
            // The order is locked, so two uploads cannot take the same number.
            $last = $file->versions()->reorder()->max('number');
            $next = (is_numeric($last) ? (int) $last : 0) + 1;
            $file->versions()->create(['number' => $next, ...$version]);

            return new Entry(Action::FileVersionAdded, changes: [
                new Change('file', null, "{$file->name}, version ".($next - 1), "{$file->name}, version {$next}"),
            ]);
        });
    }

    /**
     * @param  Closure(Order, array<string, string|int>): Entry  $write
     */
    private function save(int $orderId, Person $person, int $seenVersion, UploadedFile $upload, Closure $write): Order
    {
        // The name on disk is random. The name given by the person is only text in the database.
        $path = (string) $upload->storeAs('files', Str::uuid()->toString());

        try {
            return $this->changeOrder->run($orderId, $person, $seenVersion, function (Order $order) use ($write, $upload, $path, $person): Entry {
                if ($order->state() === OrderState::Cancelled) {
                    throw ValidationException::withMessages(['order' => 'The order is cancelled. Restore it first.']);
                }

                return $write($order, [
                    'original_name' => $this->nameOf($upload),
                    'path' => $path,
                    'size' => (int) $upload->getSize(),
                    'uploaded_by' => $person->id,
                ]);
            });
        } catch (Throwable $error) {
            // Nothing in the database points to this file, so it must not stay on the disk.
            Storage::delete($path);

            throw $error;
        }
    }

    /** At most 120 characters, keeping the extension. */
    private function nameOf(UploadedFile $upload): string
    {
        $extension = '.'.$upload->getClientOriginalExtension();
        $name = (string) preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '', $upload->getClientOriginalName());

        return Str::substr(Str::beforeLast($name, $extension), 0, 120 - Str::length($extension)).$extension;
    }
}
