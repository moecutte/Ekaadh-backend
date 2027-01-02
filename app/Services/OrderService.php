<?php

namespace App\Services;

use App\Jobs\DeliverPaidOrderTickets;
use App\Models\AbandonedPaymentAttempt;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrganizerProfile;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Services\Payments\EDahabGateway;
use App\Services\Payments\PaymentGatewayInterface;
use App\Support\CheckoutPayments;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public const SWITCH_AFTER_SECONDS = 60;

    public function gateway(): PaymentGatewayInterface
    {
        return app(PaymentGatewayInterface::class);
    }

    public static function allowsForceFail(): bool
    {
        return app()->environment('local') && (bool) config('app.debug');
    }

    /**
     * @param  array<int, array{ticket_type_id: int, quantity: int}>  $items
     */
    public function createCheckout(Event $event, array $buyer, array $items, ?User $user = null): Order
    {
        if ($event->status !== 'published') {
            throw ValidationException::withMessages([
                'event' => ['This event is not available for purchase.'],
            ]);
        }

        if ($event->isExpired()) {
            throw ValidationException::withMessages([
                'event' => [__('ui.event_expired_hint')],
            ]);
        }

        if ($event->is_private) {
            throw ValidationException::withMessages([
                'event' => ['This is a private invitation-only event. Tickets are sent by the organizer.'],
            ]);
        }

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => ['Select at least one ticket.'],
            ]);
        }

        return DB::transaction(function () use ($event, $buyer, $items, $user) {
            $isFreeEvent = $event->isFreeEvent();
            if ($isFreeEvent && ! $event->isPubliclyBookable()) {
                throw ValidationException::withMessages([
                    'event' => ['This free event is not available yet. The organizer must complete platform payment first.'],
                ]);
            }
            $subtotal = 0;
            $lineItems = [];

            foreach ($items as $row) {
                /** @var TicketType|null $type */
                $type = TicketType::query()
                    ->where('event_id', $event->id)
                    ->whereKey($row['ticket_type_id'])
                    ->lockForUpdate()
                    ->first();

                if (! $type) {
                    throw ValidationException::withMessages([
                        'items' => ['This ticket type is no longer available. Refresh the page and try again.'],
                    ]);
                }

                $qty = (int) $row['quantity'];
                if ($qty < 1) {
                    throw ValidationException::withMessages([
                        'items' => ['Quantity must be at least 1.'],
                    ]);
                }

                if ($qty > $type->max_per_order) {
                    throw ValidationException::withMessages([
                        'items' => ["Max {$type->max_per_order} tickets for {$type->name}."],
                    ]);
                }

                if ($qty > $type->remaining()) {
                    throw ValidationException::withMessages([
                        'items' => ["Not enough {$type->name} tickets remaining."],
                    ]);
                }

                $unit = $isFreeEvent ? 0.0 : (float) $type->price;
                $lineSubtotal = round($unit * $qty, 2);
                $subtotal += $lineSubtotal;
                $lineItems[] = [
                    'type' => $type,
                    'quantity' => $qty,
                    'unit_price' => $unit,
                    'subtotal' => $lineSubtotal,
                ];
            }

            $serviceFee = $isFreeEvent ? 0.0 : (float) Setting::getValue('service_fee', 1);
            $total = round($subtotal + $serviceFee, 2);
            $ticketQty = (int) collect($lineItems)->sum('quantity');
            if ($event->platformChargesWaived()) {
                $commission = 0.0;
            } elseif ($isFreeEvent && $event->packageIsPaid()) {
                // Capacity prepaid after admin publish — no per-ticket commission.
                $commission = 0.0;
            } elseif ($isFreeEvent) {
                $feePerTicket = (float) Setting::getValue('free_ticket_organizer_fee', 0.25);
                $commission = round($ticketQty * $feePerTicket, 2);
            } else {
                $commissionRate = $this->commissionRateFor($event);
                $commission = round($subtotal * ($commissionRate / 100), 2);
            }

            $order = Order::query()->create([
                'user_id' => $user?->id,
                'event_id' => $event->id,
                'order_number' => $this->nextOrderNumber(),
                'buyer_name' => $buyer['name'],
                'buyer_email' => $buyer['email'] ?? null,
                'buyer_phone' => $buyer['phone'],
                'subtotal' => $subtotal,
                'service_fee' => $serviceFee,
                'total_amount' => $total,
                'commission_amount' => $commission,
                'status' => $isFreeEvent ? 'paid' : 'pending',
                'payment_method' => $isFreeEvent ? null : ($buyer['payment_method'] ?? null),
            ]);

            foreach ($lineItems as $line) {
                OrderItem::query()->create([
                    'order_id' => $order->id,
                    'ticket_type_id' => $line['type']->id,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'subtotal' => $line['subtotal'],
                ]);
            }

            $order = $order->load(['items.ticketType', 'event', 'payment']);

            if ($isFreeEvent) {
                $this->fulfillPaidOrder($order);
                $paid = $order->fresh()->load(['items.ticketType', 'items.tickets', 'event', 'payment']);
                $this->queueTicketDelivery($paid);
                $this->queueOrganizerSaleNotice($paid);

                return $paid;
            }

            return $order;
        });
    }

    /**
     * @param  bool|null  $switch  Leave a still-pending charge for a new one. Null switches only when the method changed.
     */
    public function pay(Order $order, string $paymentMethod, ?string $phone = null, bool $forceFail = false, ?string $walletPin = null, ?bool $switch = null): Order
    {
        if (! self::allowsForceFail()) {
            $forceFail = false;
        }

        if (! in_array($paymentMethod, CheckoutPayments::methods(), true)) {
            throw ValidationException::withMessages([
                'payment_method' => ['Choose WaafiPay or eDahab.'],
            ]);
        }

        // An earlier abandoned charge may have been approved in the meantime.
        if ($order->status !== 'paid' && ($recovered = $this->recoverAbandoned($order))) {
            return $this->loadedOrder($recovered);
        }

        $prepared = $this->prepareCharge($order, $paymentMethod, $phone);

        /** @var Order $order */
        $order = $prepared['order'];
        if ($order->status === 'paid') {
            return $this->loadedOrder($order);
        }

        $eventTitle = $order->event?->title ?? 'tickets';
        $chargePhone = $phone ?: $order->buyer_phone;
        $reference = $prepared['reference'];
        $card = $paymentMethod === 'waafipay_card';

        $gateway = $this->gatewayFor($paymentMethod);
        if ($prepared['action'] === 'inquire') {
            // The charge in flight belongs to the method that started it.
            $original = $this->chargeMethod($order);
            $originalPhone = $order->payment?->phone_number ?: $order->buyer_phone;
            $wantsSwitch = $switch ?? $original !== $paymentMethod;
            $result = $this->inquireCharge($order, $reference);

            if ($result['status'] === 'success') {
                return $this->applyGatewayResult($order, $original, $originalPhone, $result, $reference);
            }
            if ($result['status'] === 'failed') {
                $failed = $this->applyGatewayResult($order, $original, $originalPhone, $result, $reference);
                if (! $wantsSwitch || $failed->status !== 'failed') {
                    return $failed;
                }
            } elseif ($wantsSwitch && $result['status'] === 'pending' && $this->secondsUntilSwitch($order) === 0) {
                if (! $this->abandonCharge($order, $reference)) {
                    return $this->loadedOrder($order->fresh());
                }
            } else {
                $waiting = $this->loadedOrder($order->fresh());
                if ($result['status'] === 'unknown' && $waiting->payment) {
                    // In memory only, so the caller can explain that the check failed.
                    $waiting->payment->raw_response = array_merge($waiting->payment->raw_response ?? [], [
                        'check_failed' => true,
                        'user_message' => __('ui.payment_check_unavailable'),
                    ]);
                }

                return $waiting;
            }

            $prepared = $this->prepareCharge($order->fresh(), $paymentMethod, $phone);
            $order = $prepared['order'];
            if ($prepared['action'] !== 'initiate') {
                return $this->loadedOrder($order);
            }
            $reference = $prepared['reference'];
        }

        $result = $gateway->initiate(
            (float) $order->total_amount,
            $reference,
            [
                'phone' => $chargePhone,
                'force_fail' => $forceFail,
                'pin' => $walletPin,
                'channel' => $card ? 'card' : 'mwallet',
                'description' => 'Ekaadh: '.$eventTitle.' '.$order->order_number,
                'success_url' => route('payments.waafi.hpp.success'),
                'failure_url' => route('payments.waafi.hpp.failure'),
            ]
        );

        return $this->applyGatewayResult($order, $paymentMethod, $chargePhone, $result, $reference);
    }

    public function hasChargeInFlight(Order $order): bool
    {
        $order->loadMissing('payment');

        return $order->status === 'pending' && $order->payment?->status === 'initiated';
    }

    public function chargeMethod(Order $order): string
    {
        $raw = $order->payment?->raw_response ?? [];
        if (($raw['channel'] ?? '') === 'card') {
            return 'waafipay_card';
        }

        return (string) ($order->payment_method ?: ($order->payment?->provider === 'edahab' ? 'edahab' : 'waafipay'));
    }

    /**
     * Seconds before the customer may leave this pending charge, or null when that is unsafe.
     * Only eDahab invoices qualify: they can be looked up later to catch a late approval.
     */
    public function secondsUntilSwitch(Order $order): ?int
    {
        if (! $this->hasChargeInFlight($order) || $this->chargeMethod($order) !== 'edahab') {
            return null;
        }
        $raw = $order->payment->raw_response ?? [];
        if (empty($raw['invoice_id']) || ! $this->tracksAbandoned()) {
            return null;
        }
        $since = ! empty($raw['pending_since']) ? \Carbon\Carbon::parse($raw['pending_since']) : $order->payment->updated_at;

        return max(0, self::SWITCH_AFTER_SECONDS - (int) $since->diffInSeconds(now(), true));
    }

    private function inquireCharge(Order $order, string $reference): array
    {
        $method = $this->chargeMethod($order);
        $id = $order->payment?->transaction_id;

        return $method === 'waafipay_card'
            ? $this->gateway()->inquireHpp($reference, $id)
            : $this->gatewayFor($method)->inquire($reference, $id);
    }

    private function abandonCharge(Order $order, string $reference): bool
    {
        return DB::transaction(function () use ($order, $reference) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $locked->load(['payment', 'items']);
            if (! $this->hasChargeInFlight($locked) || $this->chargeReference($locked) !== $reference) {
                return false;
            }
            $this->watchCharge($locked);
            $this->releaseReservedStock($locked);
            $raw = $locked->payment->raw_response ?? [];
            $raw['abandoned'] = true;
            $raw['user_message'] = __('ui.payment_switched');
            $locked->payment->update(['status' => 'failed', 'raw_response' => $raw]);
            $locked->update(['status' => 'failed']);

            return true;
        });
    }

    private function watchCharge(Order $order): void
    {
        $raw = $order->payment?->raw_response ?? [];
        if ($this->chargeMethod($order) !== 'edahab' || empty($raw['invoice_id']) || ! $this->tracksAbandoned()) {
            return;
        }
        AbandonedPaymentAttempt::firstOrCreate(['reference' => $this->chargeReference($order)], [
            'order_id' => $order->id,
            'payment_method' => 'edahab',
            'provider_reference' => $raw['invoice_id'],
            'phone_number' => $order->payment->phone_number,
            'amount' => $order->total_amount,
        ]);
    }

    /** @return int number of late approvals found */
    /** Keeps checkout working if the code is live before its migration has run. */
    private function tracksAbandoned(): bool
    {
        return $this->tracksAbandoned ??= \Illuminate\Support\Facades\Schema::hasTable('abandoned_payment_attempts');
    }

    private ?bool $tracksAbandoned = null;

    public function checkAbandonedCharges(): int
    {
        if (! $this->tracksAbandoned()) {
            return 0;
        }
        AbandonedPaymentAttempt::where('status', 'watching')->where('created_at', '<', now()->subDay())->update(['status' => 'closed']);
        $found = 0;
        $attempts = AbandonedPaymentAttempt::with('order')->where('status', 'watching')
            ->orderBy('checked_at')->limit(50)->get();
        foreach ($attempts as $attempt) {
            $found += (int) ($this->checkAbandoned($attempt) !== null);
        }

        return $found;
    }

    /** Charges for the same purchase: this order, plus sibling orders of a private event. */
    private function relatedOrders(Order $order)
    {
        $query = Order::query()->whereKey($order->id);
        if ($order->source === 'organizer_package') {
            $query = Order::query()->where('event_id', $order->event_id)->where('source', 'organizer_package');
        }
        if ($order->source === 'private_event') {
            $query = Order::query()->where('event_id', $order->event_id)
                ->where('user_id', $order->user_id)->where('source', 'private_event');
        }

        return $query;
    }

    public function recoverAbandoned(Order $order): ?Order
    {
        if (! $this->tracksAbandoned()) {
            return null;
        }
        $attempts = AbandonedPaymentAttempt::with('order')->where('status', 'watching')
            ->whereIn('order_id', $this->relatedOrders($order)->select('id'))->get();
        foreach ($attempts as $attempt) {
            if ($paid = $this->checkAbandoned($attempt)) {
                return $paid;
            }
        }

        return null;
    }

    /** @return Order|null the order this late approval settled */
    private function checkAbandoned(AbandonedPaymentAttempt $attempt): ?Order
    {
        $result = $this->gatewayFor($attempt->payment_method)->inquire($attempt->reference, $attempt->provider_reference);
        $attempt->update(['checked_at' => now()]);
        if ($result['status'] === 'failed') {
            AbandonedPaymentAttempt::whereKey($attempt->id)->where('status', 'watching')->update(['status' => 'closed']);
        }
        if ($result['status'] !== 'success') {
            return null;
        }

        return $this->settleLateCharge($attempt, $result);
    }

    private function settleLateCharge(AbandonedPaymentAttempt $attempt, array $result): ?Order
    {
        $outcome = DB::transaction(function () use ($attempt, $result) {
            $orders = $this->relatedOrders($attempt->order)->lockForUpdate()->get();
            $attempt = AbandonedPaymentAttempt::whereKey($attempt->id)->lockForUpdate()->first();
            if ($attempt?->status !== 'watching') {
                return null;
            }
            $order = $orders->firstWhere('id', $attempt->order_id)->load(['payment', 'items', 'event']);
            $others = $orders->where('id', '!=', $order->id);
            $attempt->transaction_id = $result['transaction_id'] ?? null;

            // A private event's first purchase may have moved to a newer order.
            $firstPurchase = $order->source === 'organizer_package' || $order->source === 'private_event'
                && ($order->event?->status === 'draft' || $others->contains(fn ($o) => $o->status === 'paid' && $o->id > $order->id));
            $busy = $this->hasChargeInFlight($order)
                || ($firstPurchase && $others->contains(fn ($o) => $o->status === 'paid' || $this->hasChargeInFlight($o)));
            $usable = ! $busy && in_array($order->status, ['pending', 'failed'], true);
            if ($usable) {
                try {
                    $this->assertAndReserveStock($order);
                } catch (ValidationException) {
                    $usable = false;
                }
            }

            if (! $usable) {
                $attempt->update(['status' => 'duplicate']);

                return ['duplicate', $order];
            }

            $attempt->update(['status' => 'recovered']);
            $previous = $order->payment?->raw_response ?? [];
            $order->payment?->update(['raw_response' => [
                'charge_reference' => $attempt->reference,
                'attempt' => $previous['attempt'] ?? 1,
                'stock_reserved' => ! $this->skipsTicketStock($order),
            ]]);
            $order->update(['status' => 'pending']);
            if ($firstPurchase) {
                Order::whereIn('id', $others->where('status', 'pending')->pluck('id'))->update(['status' => 'failed']);
            }

            return ['recovered', $this->applyGatewayResult($order, $attempt->payment_method, $attempt->phone_number, $result)];
        });

        if (! $outcome) {
            return null;
        }
        [$kind, $order] = $outcome;
        if ($kind === 'recovered') {
            return $order;
        }
        $attempt->refresh();
        \Illuminate\Support\Facades\Log::warning('Late approval of an abandoned payment needs review', $attempt->only(['order_id', 'reference', 'provider_reference', 'transaction_id']));
        try {
            app(PanelNotifier::class)->toAdmins(
                'Possible double payment',
                "Order {$order->order_number}: an earlier eDahab charge of \${$attempt->amount} was approved after the customer moved on. Review it for a refund.",
                'payment_duplicate',
                $order->payment ? route('admin.payments.show', $order->payment) : route('admin.payments.index'),
                ['order_number' => $order->order_number],
            );
        } catch (\Throwable $e) {
            report($e);
        }

        return null;
    }

    public function reconcile(Order $order): Order
    {
        $order->loadMissing('payment');

        if ($order->status === 'paid') {
            return $this->loadedOrder($order);
        }

        if ($order->status !== 'pending' || ! $order->payment || $order->payment->status !== 'initiated') {
            return $this->loadedOrder($order);
        }

        $reference = $this->chargeReference($order);
        $result = $this->inquireCharge($order, $reference);

        if (in_array($result['status'], ['pending', 'unknown'], true)) {
            return $this->loadedOrder($order);
        }

        return $this->applyGatewayResult($order, $this->chargeMethod($order), $order->payment->phone_number ?: $order->buyer_phone, $result, $reference);
    }

    /**
     * @return array{order: Order, action: string, reference: string}
     */
    private function prepareCharge(Order $order, string $paymentMethod, ?string $phone): array
    {
        return DB::transaction(function () use ($order, $paymentMethod, $phone) {
            /** @var Order $order */
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $order->loadMissing(['event', 'payment', 'items']);

            if ($order->status === 'paid') {
                return ['order' => $order, 'action' => 'none', 'reference' => $this->chargeReference($order)];
            }

            if (! in_array($order->status, ['pending', 'failed'], true)) {
                throw ValidationException::withMessages([
                    'order' => ['This order cannot be paid.'],
                ]);
            }

            $existingRef = $this->chargeReference($order);
            $inFlight = $order->status === 'pending'
                && $order->payment
                && $order->payment->status === 'initiated'
                && $existingRef !== '';

            if ($inFlight) {
                return ['order' => $order, 'action' => 'inquire', 'reference' => $existingRef];
            }

            $attempt = (int) (($order->payment?->raw_response ?? [])['attempt'] ?? 0) + 1;
            $reference = $attempt === 1
                ? $order->order_number
                : $order->order_number.'-R'.$attempt;

            $this->assertAndReserveStock($order);

            $raw = [
                'charge_reference' => $reference,
                'attempt' => $attempt,
                    'stock_reserved' => ! $this->skipsTicketStock($order),
                'result' => 'INITIATED',
            ];

            $this->upsertPayment($order, 'initiated', $reference, $phone, $raw, $this->paymentProvider($paymentMethod));

            $order->update([
                'payment_method' => $paymentMethod,
                'payment_reference' => $reference,
                'status' => 'pending',
            ]);

            return [
                'order' => $order->fresh()->load(['event', 'payment', 'items.ticketType']),
                'action' => 'initiate',
                'reference' => $reference,
            ];
        });
    }

    /**
     * Apply a gateway result from an external callback (e.g. WaafiPay HPP).
     *
     * @param  array{status: string, transaction_id: string, message: string, raw?: array}  $result
     */
    public function applyExternalGatewayResult(Order $order, string $paymentMethod, ?string $phone, array $result): Order
    {
        return $this->applyGatewayResult($order, $paymentMethod, $phone, $result);
    }

    /**
     * Hosted card-payment redirect URL, if the customer still needs to open WaafiPay HPP.
     */
    public function cardRedirectUrl(Order $order): ?string
    {
        $order->loadMissing('payment');
        if ($order->status !== 'pending' || $order->payment?->status !== 'initiated') {
            return null;
        }

        $raw = is_array($order->payment->raw_response) ? $order->payment->raw_response : [];
        $url = (string) ($raw['redirect_url'] ?? $raw['hpp_url'] ?? '');

        return $url !== '' ? $url : null;
    }

    /**
     * @param  array{status: string, transaction_id: string, message: string, raw?: array}  $result
     */
    private function applyGatewayResult(Order $order, string $paymentMethod, ?string $phone, array $result, ?string $expectedRef = null): Order
    {
        return DB::transaction(function () use ($order, $paymentMethod, $phone, $result, $expectedRef) {
            /** @var Order $order */
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $order->loadMissing(['event', 'payment', 'items.ticketType', 'items.tickets']);

            // The customer may have moved on while this answer was in transit.
            if ($expectedRef !== null && ($expectedRef !== $this->chargeReference($order) || ! empty($order->payment?->raw_response['abandoned']))) {
                $abandoned = ($result['status'] ?? '') === 'success' && $this->tracksAbandoned()
                    ? AbandonedPaymentAttempt::with('order')->where('reference', $expectedRef)->where('status', 'watching')->first()
                    : null;
                if ($abandoned) {
                    DB::afterCommit(fn () => $this->settleLateCharge($abandoned, $result));
                }

                return $this->loadedOrder($order);
            }

            if ($order->status === 'paid') {
                return $this->loadedOrder($order);
            }

            $status = (string) ($result['status'] ?? 'failed');
            if ($status === 'unknown') {
                $status = 'pending';
            }
            if ($status === 'redirect') {
                $status = 'pending';
            }

            $paymentStatus = match ($status) {
                'success' => 'success',
                'pending' => 'initiated',
                default => 'failed',
            };
            $orderStatus = match ($status) {
                'success' => 'paid',
                'pending' => 'pending',
                default => 'failed',
            };

            $raw = is_array($result['raw'] ?? null) ? $result['raw'] : [];
            $previous = is_array($order->payment?->raw_response) ? $order->payment->raw_response : [];
            $raw = array_merge($previous, $raw);
            $raw['charge_reference'] = $previous['charge_reference'] ?? $this->chargeReference($order);
            $raw['attempt'] = $previous['attempt'] ?? 1;
            $raw['stock_reserved'] = (bool) ($previous['stock_reserved'] ?? false);
            $raw['stock_committed'] = (bool) ($previous['stock_committed'] ?? false);
            if ($status === 'pending') {
                $raw['pending_since'] ??= now()->toIso8601String();
            }
            if (! empty($result['message'])) {
                $raw['user_message'] = (string) $result['message'];
            }

            $this->upsertPayment($order, $paymentStatus, $result['transaction_id'] ?? null, $phone, $raw, $this->paymentProvider($paymentMethod));

            $order->update([
                'payment_method' => $paymentMethod,
                'payment_reference' => $result['transaction_id'] ?? $order->payment_reference,
                'status' => $orderStatus,
            ]);

            $order = $order->fresh()->load(['event', 'payment', 'items.ticketType', 'items.tickets']);

            if ($status === 'success') {
                $this->commitReservedStock($order);

                return $this->completePaidOrder($order->fresh());
            }

            if ($status === 'failed') {
                $this->releaseReservedStock($order);
            }

            return $this->loadedOrder($order->fresh());
        });
    }

    private function completePaidOrder(Order $order): Order
    {
        $order->loadMissing(['items.ticketType', 'items.tickets', 'event']);

        if ($order->source === 'private_event') {
            if ($order->items->flatMap->tickets->isEmpty()) {
                app(PrivateEventService::class)->fulfillCapacityPurchase($order->load('items.ticketType'));
            }
            $paid = $order->fresh()->load(['items.ticketType', 'items.tickets', 'event', 'payment']);
            $this->notifyPrivateEventPaid($paid);

            return $paid;
        }

        if ($order->source === 'organizer_package') {
            app(OrganizerEventPackageService::class)->fulfill($order->load('event'));

            return $order->fresh()->load(['items.ticketType', 'items.tickets', 'event', 'payment']);
        }

        if ($order->items->flatMap->tickets->isEmpty()) {
            $this->fulfillPaidOrder($order->load('items.ticketType'));
            $paid = $order->fresh()->load(['items.ticketType', 'items.tickets', 'event', 'payment']);
            $this->queueTicketDelivery($paid);
            $this->queueOrganizerSaleNotice($paid);

            return $paid;
        }

        return $order->fresh()->load(['items.ticketType', 'items.tickets', 'event', 'payment']);
    }

    public function expireStaleInitiated(Order $order, int $minutes): Order
    {
        $order->loadMissing('payment');
        if ($order->status !== 'pending' || $order->payment?->status !== 'initiated') {
            return $this->loadedOrder($order);
        }

        $cutoff = now()->subMinutes(max(1, $minutes));
        if ($order->payment->updated_at->gt($cutoff)) {
            return $this->loadedOrder($order);
        }

        return DB::transaction(function () use ($order) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $locked->loadMissing(['payment', 'items']);

            if ($locked->status !== 'pending' || $locked->payment?->status !== 'initiated') {
                return $this->loadedOrder($locked);
            }

            $this->watchCharge($locked);
            $this->releaseReservedStock($locked);
            $raw = is_array($locked->payment?->raw_response) ? $locked->payment->raw_response : [];
            $raw['expired_pending'] = true;
            $raw['user_message'] = 'Payment was not confirmed in time. Please try again.';
            $this->upsertPayment(
                $locked,
                'failed',
                $locked->payment?->transaction_id,
                $locked->buyer_phone,
                $raw
            );
            $locked->update(['status' => 'failed']);

            return $this->loadedOrder($locked->fresh());
        });
    }

    private function queueTicketDelivery(Order $order): void
    {
        $orderId = $order->id;
        DB::afterCommit(function () use ($orderId) {
            // Sync so confirmation SMS goes out even when the queue worker is idle
            // (same reliability as invitation SMS).
            DeliverPaidOrderTickets::dispatchSync($orderId);
        });
    }

    private function queueOrganizerSaleNotice(Order $order): void
    {
        $orderId = $order->id;
        DB::afterCommit(function () use ($orderId) {
            $fresh = Order::query()->with(['items', 'event.organizer.user'])->find($orderId);
            if ($fresh) {
                $this->notifyOrganizerTicketSale($fresh);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function paymentProvider(string $paymentMethod): string
    {
        return $paymentMethod === 'edahab' ? 'edahab' : $this->gateway()->name();
    }

    private function gatewayFor(string $paymentMethod): PaymentGatewayInterface
    {
        if ($paymentMethod === 'edahab') {
            return app(EDahabGateway::class);
        }

        return $this->gateway();
    }

    private function upsertPayment(Order $order, string $status, ?string $transactionId, ?string $phone, array $raw, ?string $provider = null): void
    {
        $order->loadMissing('payment');
        $attrs = [
            'transaction_id' => $transactionId,
            'phone_number' => $phone ?: $order->buyer_phone,
            'amount' => $order->total_amount,
            'status' => $status,
            'raw_response' => $raw,
        ];
        if ($provider !== null) {
            $attrs['provider'] = $provider;
        }

        if ($order->payment) {
            $order->payment->update($attrs);

            return;
        }

        Payment::query()->create([
            'order_id' => $order->id,
            'provider' => $provider ?? $this->gateway()->name(),
            ...$attrs,
        ]);
    }

    public function fulfillPaidOrder(Order $order): void
    {
        $committed = (bool) (($order->payment?->raw_response ?? [])['stock_committed'] ?? false);

        foreach ($order->items()->with('ticketType')->get() as $item) {
            $type = TicketType::query()->whereKey($item->ticket_type_id)->lockForUpdate()->firstOrFail();
            if (! $committed) {
                $type->increment('quantity_sold', $item->quantity);
            }

            for ($i = 0; $i < $item->quantity; $i++) {
                Ticket::query()->create([
                    'order_item_id' => $item->id,
                    'event_id' => $order->event_id,
                    'ticket_code' => $this->nextTicketCode(),
                    'holder_name' => $order->buyer_name,
                    'ticket_type_name' => $type->name,
                    'status' => 'valid',
                ]);
            }
        }
    }

    private function assertAndReserveStock(Order $order): void
    {
        if ($this->skipsTicketStock($order)) {
            return;
        }
        $raw = is_array($order->payment?->raw_response) ? $order->payment->raw_response : [];
        if (! empty($raw['stock_reserved']) && empty($raw['stock_committed'])) {
            return;
        }

        foreach ($order->items()->with('ticketType')->get() as $item) {
            $type = TicketType::query()->whereKey($item->ticket_type_id)->lockForUpdate()->firstOrFail();
            if ($item->quantity > $type->remaining()) {
                throw ValidationException::withMessages([
                    'items' => ["Not enough {$type->name} tickets remaining."],
                ]);
            }
        }

        foreach ($order->items as $item) {
            TicketType::query()->whereKey($item->ticket_type_id)->lockForUpdate()->increment('quantity_sold', $item->quantity);
        }
    }

    private function commitReservedStock(Order $order): void
    {
        if ($this->skipsTicketStock($order)) {
            return;
        }
        $order->loadMissing('payment');
        $raw = is_array($order->payment?->raw_response) ? $order->payment->raw_response : [];
        $raw['stock_reserved'] = true;
        $raw['stock_committed'] = true;
        $order->payment?->update(['raw_response' => $raw]);
    }

    private function releaseReservedStock(Order $order): void
    {
        if ($this->skipsTicketStock($order)) {
            return;
        }
        $order->loadMissing(['payment', 'items']);
        $raw = is_array($order->payment?->raw_response) ? $order->payment->raw_response : [];
        if (empty($raw['stock_reserved']) || ! empty($raw['stock_committed'])) {
            return;
        }

        foreach ($order->items as $item) {
            TicketType::query()->whereKey($item->ticket_type_id)->lockForUpdate()->decrement('quantity_sold', $item->quantity);
        }

        $raw['stock_reserved'] = false;
        $order->payment?->update(['raw_response' => $raw]);
    }

    private function skipsTicketStock(Order $order): bool
    {
        return in_array($order->source, ['private_event', 'organizer_package'], true);
    }

    private function chargeReference(Order $order): string
    {
        $raw = is_array($order->payment?->raw_response) ? $order->payment->raw_response : [];
        $stored = trim((string) ($raw['charge_reference'] ?? ''));

        return $stored !== '' ? $stored : (string) $order->order_number;
    }

    private function loadedOrder(Order $order): Order
    {
        return $order->load(['items.ticketType', 'event.ticketTypes', 'payment', 'items.tickets']);
    }

    private function commissionRateFor(Event $event): float
    {
        if (! $event->organizer_id) {
            return 100.0;
        }

        $organizer = OrganizerProfile::query()->with('package')->find($event->organizer_id);

        if (! $organizer) {
            return (float) Setting::getValue('default_commission_rate', 5);
        }

        return $organizer->effectiveCommissionRate();
    }

    private function nextOrderNumber(): string
    {
        do {
            $number = 'EKD-'.now()->format('ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
        } while (Order::query()->where('order_number', $number)->exists());

        return $number;
    }

    private function nextTicketCode(): string
    {
        do {
            $code = 'EKD-'.strtoupper(bin2hex(random_bytes(8)));
        } while (Ticket::query()->where('ticket_code', $code)->exists());

        return $code;
    }

    private function notifyPrivateEventPaid(Order $order): void
    {
        if (! $order->user_id) {
            return;
        }

        $user = User::query()->find($order->user_id);
        if (! $user) {
            return;
        }

        $title = $order->event?->title ?? 'your event';
        app(PushNotificationService::class)->sendToUser(
            $user,
            'Private event paid',
            "{$title} is paid. You can now send invitations from Ekaadh.",
            PushNotificationService::TYPE_PRIVATE_EVENT_PAID,
            [
                'event_id' => (string) $order->event_id,
                'order_number' => (string) $order->order_number,
            ],
            true,
        );
    }

    private function notifyOrganizerTicketSale(Order $order): void
    {
        try {
            if (in_array($order->source, ['invitation', 'private_event', 'organizer_package'], true)) {
                return;
            }

            $order->loadMissing(['items', 'event.organizer.user']);
            $user = $order->event?->organizer?->user;
            if (! $user) {
                return;
            }

            $eventTitle = $order->event?->title ?: 'your event';
            $qty = (int) $order->items->sum('quantity');

            app(PanelNotifier::class)->toUser(
                $user,
                'New ticket sale',
                "{$order->buyer_name} claimed {$qty} ticket(s) for {$eventTitle}.",
                'ticket_sale',
                route('organizer.earnings'),
                [
                    'event_id' => (string) $order->event_id,
                    'order_number' => (string) $order->order_number,
                ],
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
