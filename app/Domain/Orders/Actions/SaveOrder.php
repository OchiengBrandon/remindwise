<?php

declare(strict_types=1);

namespace App\Domain\Orders\Actions;

use App\Domain\Orders\Events\OrderStageChanged;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Support\OrderStages;
use App\Domain\Records\Support\NumberGenerator;
use App\Models\User;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Creates / edits orders and moves them between stages, stamping ready and collected times. */
final readonly class SaveOrder
{
    public function __construct(private NumberGenerator $numbers, private Clock $clock) {}

    /** @param array<string, mixed> $data */
    public function handle(array $data, ?Order $order = null): Order
    {
        return DB::transaction(function () use ($data, $order): Order {
            if (! $order instanceof Order) {
                $user = Auth::guard('web')->user();
                $order = new Order([
                    'number' => $this->numbers->next('order', Settings::get('orders.number_format')->string(), Settings::get('orders.number_prefix')->string()),
                    'stage' => OrderStages::keys('open')[0] ?? OrderStages::all()[0]['key'],
                    'currency' => Settings::get('localisation.currency')->string(),
                    'created_by' => $user instanceof User ? $user->id : null,
                    'stage_changed_at' => $this->clock->now(),
                ]);
            }
            $order->fill($data)->save();

            return $order;
        });
    }

    public function move(Order $order, string $stageKey): Order
    {
        if ($order->stage === $stageKey) {
            return $order;
        }

        return DB::transaction(function () use ($order, $stageKey): Order {
            $stage = OrderStages::stageOf($stageKey);
            $now = $this->clock->now();
            $order->stage = $stageKey;
            $order->stage_changed_at = $now;
            if ($stage === 'ready') {
                $order->ready_at = $now;
            }
            if ($stage === 'collected') {
                $order->collected_at = $now;
            }
            $order->save();
            event(new OrderStageChanged($order, (string) $stage));

            return $order;
        });
    }
}
