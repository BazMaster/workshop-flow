<?php

declare(strict_types=1);

namespace App\Materials;

use App\Access\Person;
use App\Access\Role;
use App\Orders\Order;
use App\Orders\Stage;
use App\Scheduling\Day;
use App\Workshop\DemoFilled;
use App\Workshop\DemoPeople;

/**
 * Invented deliveries for the invented orders of the demo. Like the orders, they are made with the classes of the API.
 */
final readonly class DemoMaterials
{
    public function __construct(private MaterialWork $work) {}

    public function handle(DemoFilled $demo): void
    {
        $day = $demo->day;

        // One delivery for two orders. A later date makes the counter late.
        $this->need('Oak shop counter', 'Assembly', ['Soft-close hinges', '8', 'pcs'], $day(2));
        $this->need('Reception desk', 'Assembly', ['Soft-close hinges', '12', 'pcs'], $day(2));

        $this->need('Oak shop counter', 'Painting', ['Oak oil', '2.5', 'l'], arrived: true);
        $this->need('Facade sign with lights', 'Wiring', ['LED modules', '40', 'pcs'], arrived: true);
        // It should have been here yesterday.
        $this->need('Reception desk', 'Edge finishing', ['Edge banding 22 mm', '30', 'm'], $day(-1));
        // It holds the stage: the drawing is ready earlier.
        $this->need('Four market stall frames', 'Sewing canvas', ['Striped canvas', '18', 'm'], $day(7));
        // Nobody knows the date, so the forecast of this order is not confirmed.
        $this->need('Four market stall frames', 'Welding', ['Steel tube 40 x 40 mm', '36', 'm']);
    }

    /**
     * @param  array{0: string, 1: string, 2: string}  $item  name, quantity, unit
     */
    private function need(string $title, string $stageName, array $item, ?Day $on = null, bool $arrived = false): void
    {
        $manager = Person::query()->where('email', DemoPeople::email(Role::Manager))->firstOrFail();
        $worker = Person::query()->where('email', DemoPeople::email(Role::Worker))->firstOrFail();
        $order = Order::query()->where('title', $title)->firstOrFail();
        $stage = Stage::query()->where('order_id', $order->id)->where('name', $stageName)->firstOrFail();

        $order = $this->work->add($stage, $manager, $order->version, [['name' => $item[0], 'quantity' => $item[1], 'unit' => $item[2]]]);
        $id = StageMaterial::query()->where('stage_id', $stage->id)->latest('id')->firstOrFail()->id;
        $selected = [new MaterialsOfOrder($order->id, $order->version, [$id])];

        if ($on !== null) {
            $this->work->expect($selected, $manager, $on);
        }

        if ($arrived) {
            $this->work->arrive($selected, $worker, true);
        }
    }
}
