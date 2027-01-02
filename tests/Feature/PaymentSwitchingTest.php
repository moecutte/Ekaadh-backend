<?php

namespace Tests\Feature;

use App\Models\AbandonedPaymentAttempt;
use App\Models\Event;
use App\Models\Order;
use App\Models\TicketType;
use App\Models\User;
use App\Services\OrderService;
use App\Services\Payments\PaymentGatewayInterface;
use App\Services\Payments\WaafiPayGateway;
use App\Services\PrivateEventService;
use App\Support\PaymentMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentSwitchingTest extends TestCase
{
    use RefreshDatabase;

    private string $invoice = 'Pending';
    private $waafi;
    private Event $event;
    private Order $order;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['edahab.ready' => true, 'edahab.api_key' => 'k', 'edahab.api_secret' => 's', 'edahab.agent_code' => '1', 'waafipay.sandbox' => false]);
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'Issueinvoice')) {
                return Http::response(['InvoiceStatus' => 'Pending', 'invoiceId' => 'INV1', 'StatusCode' => 0]);
            }
            if (str_contains($request->url(), 'CheckInvoiceStatus')) {
                return Http::response(['InvoiceStatus' => $this->invoice, 'invoiceId' => 'INV1', 'TransactionId' => 'TX1', 'StatusCode' => 0]);
            }

            return Http::response(['errorCode' => 'E10011', 'responseCode' => '5001', 'responseMsg' => 'Invalid service']);
        });
        $this->waafi = new class implements PaymentGatewayInterface
        {
            public int $charges = 0;
            public int $checks = 0;
            public string $result = 'success';

            public function name(): string
            {
                return 'waafipay';
            }

            public function initiate(float $amount, string $reference, array $options = []): array
            {
                $this->charges++;

                return ['status' => $this->result, 'transaction_id' => 'W1', 'message' => 'Done', 'raw' => []];
            }

            public function inquire(string $reference, ?string $transactionId = null): array
            {
                $this->checks++;

                return ['status' => 'failed', 'transaction_id' => 'x', 'message' => 'No', 'raw' => []];
            }
        };
        $this->app->instance(PaymentGatewayInterface::class, $this->waafi);

        $this->user = User::factory()->create(['role' => User::ROLE_CUSTOMER, 'phone' => '+252633333333']);
        $this->event = Event::query()->forceCreate([
            'owner_user_id' => $this->user->id, 'title' => 'Party', 'slug' => 'party', 'venue' => 'Hall', 'city' => 'Hargeisa',
            'event_date' => now()->addDays(10)->toDateString(), 'event_time' => '18:00:00', 'status' => 'draft', 'is_private' => true,
        ]);
        TicketType::query()->create(['event_id' => $this->event->id, 'name' => 'Invite', 'price' => 1, 'quantity_available' => 5, 'quantity_sold' => 0, 'max_per_order' => 5]);
        $this->order = app(PrivateEventService::class)->ensurePendingOrder($this->event, $this->user);
        $this->order = $this->orders()->pay($this->order, 'edahab', '+252652345678');
        $this->assertSame('pending', $this->order->status);
    }

    private function orders(): OrderService
    {
        return app(OrderService::class);
    }

    private function switchToWaafi(): Order
    {
        return $this->orders()->pay($this->order->fresh(), 'waafipay', '+252633333333');
    }

    public function test_paid_invoice_is_honoured_without_a_new_charge(): void
    {
        $this->invoice = 'Paid';
        $order = $this->switchToWaafi();

        $this->assertSame('paid', $order->status);
        $this->assertSame('edahab', $order->payment_method);
        $this->assertSame(0, $this->waafi->charges + $this->waafi->checks);
    }

    public function test_declined_invoice_starts_the_new_payment(): void
    {
        $this->invoice = 'Unpaid';
        $order = $this->switchToWaafi();

        $this->assertSame('paid', $order->status);
        $this->assertSame('waafipay', $order->payment_method);
        $this->assertSame(0, $this->waafi->checks);
    }

    public function test_pending_invoice_can_be_left_only_after_waiting(): void
    {
        $this->assertSame('edahab', $this->switchToWaafi()->payment_method);
        $this->assertSame(0, $this->waafi->charges);

        $this->travel(61)->seconds();
        $this->assertSame('paid', $this->switchToWaafi()->status);
        $this->assertSame(1, $this->waafi->charges);

        $this->invoice = 'Paid';
        $this->artisan('payments:reconcile')->assertSuccessful();
        $attempt = AbandonedPaymentAttempt::sole();
        $this->assertSame('duplicate', $attempt->status);
        $this->assertSame('waafipay', $this->order->fresh()->payment_method);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $this->actingAs($admin)->get(route('admin.payments.index'))->assertOk()->assertSee('Possible double payments');
        $this->get(route('admin.payments.show', $this->order->fresh()->payment))->assertOk()->assertSee('INV1');
        $this->post(route('admin.payments.duplicates.refunded', $attempt))->assertRedirect();
        $this->assertSame('resolved', $attempt->fresh()->status);
    }

    public function test_late_approval_is_recovered_when_nothing_else_was_paid(): void
    {
        $this->waafi->result = 'failed';
        $this->travel(61)->seconds();
        $this->assertSame('failed', $this->switchToWaafi()->status);

        $this->invoice = 'Paid';
        $this->actingAs($this->user)->get(route('private-events.pay', $this->event))
            ->assertRedirect(route('private-events.invitations.index', $this->event));
        $this->assertSame('edahab', $this->order->fresh()->payment_method);
        $this->assertSame('published', $this->event->fresh()->status);
        $this->assertSame(0, Order::where('status', 'pending')->count());
    }

    public function test_failed_status_check_keeps_the_payment_open(): void
    {
        $this->travel(61)->seconds();
        $this->invoice = '';
        $this->actingAs($this->user)->post(route('private-events.pay.store', $this->event), ['payment_method' => 'waafipay', 'switch_payment' => 1])
            ->assertSessionHas('error', __('ui.payment_check_unavailable'));
        $this->assertSame('pending', $this->order->fresh()->status);
        $this->assertSame(0, $this->waafi->charges);
    }

    public function test_pay_page_waits_polls_and_switches(): void
    {
        $this->actingAs($this->user)->get(route('private-events.pay', $this->event))->assertOk()
            ->assertSee('waiting for your eDahab payment')->assertSee('Use another payment method');
        $status = route('private-events.pay.status', [$this->event, 'order' => $this->order->order_number]);
        $this->getJson($status)->assertJsonPath('status', 'pending');

        $this->travel(61)->seconds();
        $this->post(route('private-events.pay.store', $this->event), ['payment_method' => 'waafipay'])
            ->assertRedirect(route('private-events.pay', $this->event));
        $this->assertSame(0, $this->waafi->charges);
        $this->post(route('private-events.pay.store', $this->event), ['payment_method' => 'waafipay', 'switch_payment' => 1])
            ->assertRedirect(route('private-events.invitations.index', $this->event));
        $this->getJson($status)->assertJsonPath('status', 'paid');
    }

    public function test_waafi_lookup_errors_are_not_declines(): void
    {
        config(['waafipay.merchant_uid' => 'm', 'waafipay.api_user_id' => 'u', 'waafipay.api_key' => 'k']);
        $this->assertSame('unknown', app(WaafiPayGateway::class)->inquire('REF')['status']);
        $this->assertNotSame(__('ui.payment_failed_auth'), PaymentMessage::fromProvider('RCS_ERROR', 'E10011'));
        $this->assertSame(__('ui.payment_failed_auth'), PaymentMessage::fromProvider('RCS_ERROR', '1001'));
    }
}
