<?php

declare(strict_types=1);

namespace App\Workshop;

use App\Access\Person;
use App\Access\Role;
use App\Audit\Action;
use App\Audit\Entry;
use App\Files\FileUploads;
use App\Orders\ChangeOrder;
use App\Orders\Order;
use App\Orders\Plan;
use App\Orders\PlanWriter;
use App\Orders\Stage;
use App\Orders\StageWork;
use App\Scheduling\Day;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;

/**
 * Invented orders for the demo.
 *
 * It does not write rows directly. It moves the clock back and does what people would have done on those days,
 * with the same classes as the API. So the history, the versions and the dates are consistent.
 */
final class DemoOrders
{
    private Person $manager;

    private Person $designer;

    private Person $worker;

    private ?Day $today = null;

    private int $minutes = 0;

    public function __construct(
        private readonly Workshop $workshop,
        private readonly PlanWriter $plans,
        private readonly StageWork $work,
        private readonly FileUploads $uploads,
        private readonly ChangeOrder $changeOrder,
        private readonly ClosedDays $closedDays,
    ) {}

    public function fill(): void
    {
        $this->manager = DemoPeople::create(Role::Manager);
        $this->designer = DemoPeople::create(Role::Designer);
        $this->worker = DemoPeople::create(Role::Worker);

        try {
            $this->stocktaking();
            $this->shopCounter();
            $this->facadeSign();
            $this->displayStands();
            $this->receptionDesk();
            $this->menuBoards();
            $this->marketStalls();
            $this->finishedShelves();
            $this->cancelledKiosk();
            $this->at(-1);
            DemoFilled::dispatch($this->day(...));
        } finally {
            Date::setTestNow();
        }
    }

    /** A closed day after most of the orders, so that it is on the board but does not disturb the main scenario. */
    private function stocktaking(): void
    {
        $day = $this->day(12);
        $this->at(-15);
        $this->closedDays->add($this->manager, $day, $day, 'Stocktaking');
    }

    /** On time, two stages in progress. A delay of "Cutting" makes it late: the main demo scenario. */
    private function shopCounter(): void
    {
        $order = $this->create(-6, 'Oak shop counter', 'Juniper Books', due: 5, stages: [
            ['measure', 'Measuring', 'design', 1, []],
            ['drawing', 'Drawing', 'design', 2, ['measure']],
            ['approval', 'Customer approval', 'office', 1, ['drawing']],
            ['cutting', 'Cutting', 'shop', 3, ['approval']],
            ['lettering', 'Sign lettering', 'shop', 3, ['approval']],
            ['painting', 'Painting', 'shop', 2, ['cutting']],
            ['assembly', 'Assembly', 'shop', 1, ['painting', 'lettering']],
            ['delivery', 'Delivery', 'shop', 1, ['assembly']],
        ], contact: 'Ada Quill, +00 555 0101, 4 Orchard Lane', note: 'Regular customer. 10% discount agreed.');

        $this->done($order, 'Measuring', -6, -6);
        $this->startOn($order, 'Drawing', -5);
        $this->upload($order, -4, 'Counter drawing', 'counter.dxf', 1200, 600);
        $this->finishOn($order, 'Drawing', -4);
        $this->uploadVersion($order, -3, 'counter-lower-shelf.dxf', 1200, 550);
        $this->done($order, 'Customer approval', -3, -3);
        $this->startOn($order, 'Cutting', -1);
        $this->startOn($order, 'Sign lettering', -1);
    }

    /** Already late because of a delay. */
    private function facadeSign(): void
    {
        $order = $this->create(-8, 'Facade sign with lights', 'Pear Tree Cafe', due: 2, stages: [
            ['drawing', 'Drawing', 'design', 2, []],
            ['approval', 'Customer approval', 'office', 1, ['drawing']],
            ['frame', 'Welding the frame', 'shop', 2, ['approval']],
            ['letters', 'Cutting letters', 'shop', 2, ['approval']],
            ['wiring', 'Wiring', 'shop', 1, ['frame', 'letters']],
            ['mounting', 'Mounting', 'shop', 1, ['wiring']],
        ], contact: 'Bruno Vale, +00 555 0102, 17 Mill Street', note: null);

        $this->done($order, 'Drawing', -8, -7);
        $this->upload($order, -7, 'Facade drawing', 'facade-sign.dxf', 3200, 700);
        $this->done($order, 'Customer approval', -6, -4);
        $this->startOn($order, 'Welding the frame', -3);
        $this->done($order, 'Cutting letters', -3, -2);
        $this->at(-1);
        $this->work->delay($this->stage($order, 'Welding the frame'), $this->worker, $order->refresh()->version, 3, 'The welding machine is being repaired');
    }

    /** At the beginning, with a delivery day agreed with the customer. */
    private function displayStands(): void
    {
        $order = $this->create(-1, 'Twelve display stands', 'Northlight Gallery', due: 14, stages: [
            ['drawing', 'Drawing', 'design', 3, []],
            ['sample', 'Sample stand', 'shop', 2, ['drawing']],
            ['approval', 'Customer approval', 'office', 1, ['sample']],
            ['cutting', 'Cutting', 'shop', 3, ['approval']],
            ['painting', 'Painting', 'shop', 2, ['cutting']],
            ['delivery', 'Delivery', 'shop', 1, ['painting'], 13],
        ], contact: 'Ivo Lund, +00 555 0103, Gallery Square 2', note: 'The exhibition opens the day after the due date.');

        $this->startOn($order, 'Drawing', -1);
    }

    /** Waits for material. */
    private function receptionDesk(): void
    {
        $order = $this->create(-5, 'Reception desk', 'Harbour Dental Studio', due: 10, stages: [
            ['drawing', 'Drawing', 'design', 2, []],
            ['approval', 'Customer approval', 'office', 1, ['drawing']],
            ['cutting', 'Cutting', 'shop', 2, ['approval']],
            ['edges', 'Edge finishing', 'shop', 1, ['cutting']],
            ['assembly', 'Assembly', 'shop', 1, ['edges']],
            ['delivery', 'Delivery', 'shop', 1, ['assembly']],
        ], contact: 'Mina Osei, +00 555 0104, Harbour Road 9', note: null);

        $this->done($order, 'Drawing', -5, -4);
        $this->done($order, 'Customer approval', -3, -3);
        $this->at(-2);
        $this->work->hold($this->stage($order, 'Cutting'), $this->worker, $order->refresh()->version, $this->day(3), 'The stone panel arrives that day');
    }

    /** Rework: the customer did not accept the first drawing, so the manager added a stage. */
    private function menuBoards(): void
    {
        $stages = [
            ['drawing', 'Drawing', 'design', 1, []],
            ['print', 'Printing', 'shop', 2, ['drawing']],
            ['frame', 'Framing', 'shop', 1, ['print']],
            ['delivery', 'Delivery', 'shop', 1, ['frame']],
        ];
        $order = $this->create(-4, 'Menu boards', 'Copper Kettle Bistro', due: 4, stages: $stages, contact: 'Lea Marsh, +00 555 0105, 30 Bridge Street', note: null);
        $this->done($order, 'Drawing', -4, -3);

        $ids = $order->stages()->pluck('id', 'name');
        $drawing = (string) $ids['Drawing'];
        $print = (string) $ids['Printing'];
        $frame = (string) $ids['Framing'];
        $this->at(-2);
        $this->plans->update($order->id, $order->refresh()->version, $this->plan($order->title, $order->customer, -4, 4, [
            [$drawing, 'Drawing', 'design', 1, []],
            ['redraw', 'Second drawing', 'design', 2, [$drawing]],
            [$print, 'Printing', 'shop', 2, ['redraw']],
            [$frame, 'Framing', 'shop', 1, [$print]],
            [(string) $ids['Delivery'], 'Delivery', 'shop', 1, [$frame]],
        ], $order->customer_contact, $order->internal_note), $this->manager);
        $this->startOn($order, 'Second drawing', -1);
    }

    /** Starts later. */
    private function marketStalls(): void
    {
        $this->create(-2, 'Four market stall frames', 'Riverside Market', due: 16, stages: [
            ['drawing', 'Drawing', 'design', 2, []],
            ['welding', 'Welding', 'shop', 4, ['drawing']],
            ['canvas', 'Sewing canvas', 'shop', 3, ['drawing']],
            ['test', 'Test build', 'shop', 1, ['welding', 'canvas']],
            ['delivery', 'Delivery', 'shop', 1, ['test']],
        ], contact: 'Otto Reed, +00 555 0106, Riverside 1', note: null, start: 3);
    }

    private function finishedShelves(): void
    {
        $order = $this->create(-15, 'Wall shelves', 'Paper Lantern Studio', due: -7, stages: [
            ['drawing', 'Drawing', 'design', 1, []],
            ['cutting', 'Cutting', 'shop', 2, ['drawing']],
            ['painting', 'Painting', 'shop', 2, ['cutting']],
            ['delivery', 'Delivery', 'shop', 1, ['painting']],
        ], contact: 'Remy Holt, +00 555 0107, Station Road 12', note: null);

        $this->done($order, 'Drawing', -15, -15);
        $this->done($order, 'Cutting', -14, -13);
        $this->done($order, 'Painting', -12, -10);
        $this->done($order, 'Delivery', -9, -9);
    }

    private function cancelledKiosk(): void
    {
        $order = $this->create(-10, 'Ticket kiosk', 'Little Comet Theatre', due: 8, stages: [
            ['drawing', 'Drawing', 'design', 3, []],
            ['welding', 'Welding', 'shop', 4, ['drawing']],
            ['delivery', 'Delivery', 'shop', 1, ['welding']],
        ], contact: null, note: null);

        $this->done($order, 'Drawing', -10, -8);
        $this->at(-7);
        $this->changeOrder->run($order->id, $this->manager, $order->refresh()->version, function (Order $order): Entry {
            $order->cancelled_at = now()->toImmutable();
            $order->cancel_reason = 'The theatre moved the opening to next year';

            return new Entry(Action::OrderCancelled, reason: $order->cancel_reason);
        });
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: int, 4: list<string>, 5?: int}>  $stages  key, name, team, days, depends on, "not before"
     */
    private function create(int $createdOn, string $title, string $customer, int $due, array $stages, ?string $contact, ?string $note, ?int $start = null): Order
    {
        $this->at($createdOn);

        return $this->plans->create($this->plan($title, $customer, $start ?? $createdOn, $due, $stages, $contact, $note), $this->manager);
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: int, 4: list<string>, 5?: int}>  $stages
     */
    private function plan(string $title, string $customer, int $start, int $due, array $stages, ?string $contact, ?string $note): Plan
    {
        return Plan::from(new Request([
            'title' => $title,
            'customer' => $customer,
            'customerContact' => $contact,
            'internalNote' => $note,
            'startDate' => $this->day($start)->toString(),
            'dueDate' => $this->day($due)->toString(),
            'stages' => array_map(fn (array $stage) => [
                'key' => $stage[0],
                'name' => $stage[1],
                'team' => $stage[2],
                'durationDays' => $stage[3],
                'dependsOn' => $stage[4],
                'notBefore' => isset($stage[5]) ? $this->day($stage[5])->toString() : null,
            ], $stages),
        ]), $this->workshop);
    }

    private function done(Order $order, string $stage, int $start, int $finish): void
    {
        $this->startOn($order, $stage, $start);
        $this->finishOn($order, $stage, $finish);
    }

    private function startOn(Order $order, string $name, int $day): void
    {
        $this->at($day);
        $stage = $this->stage($order, $name);
        $this->work->start($stage, $this->workerOf($stage->team->value), $order->refresh()->version);
    }

    private function finishOn(Order $order, string $name, int $day): void
    {
        $this->at($day);
        $stage = $this->stage($order, $name);
        $this->work->finish($stage, $this->workerOf($stage->team->value), $order->refresh()->version);
    }

    private function stage(Order $order, string $name): Stage
    {
        return $order->stages()->where('name', $name)->firstOrFail();
    }

    private function workerOf(string $team): Person
    {
        return match ($team) {
            'design' => $this->designer,
            'shop' => $this->worker,
            default => $this->manager,
        };
    }

    private function upload(Order $order, int $day, string $name, string $fileName, int $width, int $height): void
    {
        $this->at($day);
        $this->uploads->add($order->id, $this->designer, $order->refresh()->version, $this->drawing($fileName, $width, $height), $name);
    }

    private function uploadVersion(Order $order, int $day, string $fileName, int $width, int $height): void
    {
        $this->at($day);
        $file = $order->files()->firstOrFail();
        $this->uploads->addVersion($file, $this->designer, $order->refresh()->version, $this->drawing($fileName, $width, $height));
    }

    /** A small but real DXF drawing: one rectangle. */
    private function drawing(string $fileName, int $width, int $height): UploadedFile
    {
        $corners = [[0, 0], [$width, 0], [$width, $height], [0, $height]];
        $lines = ['0', 'SECTION', '2', 'ENTITIES'];

        foreach ($corners as $index => [$x, $y]) {
            [$nextX, $nextY] = $corners[($index + 1) % 4];
            array_push($lines, '0', 'LINE', '8', 'outline', '10', $x, '20', $y, '11', $nextX, '21', $nextY);
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'demo');
        file_put_contents($path, implode("\n", [...$lines, '0', 'ENDSEC', '0', 'EOF', '']));

        return new UploadedFile($path, $fileName, test: true);
    }

    /** Moves the clock to a working day before or after today, a few minutes later each time. */
    private function at(int $workingDays): void
    {
        $this->minutes += 7;
        $moment = Date::createFromFormat('Y-m-d H:i', $this->day($workingDays)->toString().' 09:00', config()->string('workshop.timezone'));
        Date::setTestNow($moment?->addMinutes($this->minutes % 400));
    }

    /** The day that is $offset working days away from today. */
    private function day(int $offset): Day
    {
        $calendar = $this->workshop->calendar();
        $day = $this->today ??= $calendar->openDayFrom($this->workshop->today());
        $step = $offset < 0 ? -1 : 1;

        while ($offset !== 0) {
            $day = $day->plus($step);
            $offset -= $calendar->isOpen($day) ? $step : 0;
        }

        return $day;
    }
}
