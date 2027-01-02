<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\City;
use App\Models\Event;
use App\Models\InvitationDesign;
use App\Support\InvitationPreview;
use App\Services\OrderService;
use App\Services\PrivateEventService;
use App\Services\Payments\WaafiPayGateway;
use App\Support\CheckoutPayments;
use App\Support\PaymentMessage;
use App\Support\Phone;
use App\Support\PublicUpload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PrivateEventController extends Controller
{
    public function __construct(private PrivateEventService $privateEvents) {}

    public function index(Request $request): View
    {
        $user = $this->customer();

        $events = Event::query()
            ->with(['ticketTypes', 'invitationDesign'])
            ->where('owner_user_id', $user->id)
            ->where('is_private', true)
            ->latest()
            ->paginate(12);

        return view('private-events.index', compact('events'));
    }

    public function thumbnail(Event $event): \Illuminate\Http\Response
    {
        $this->authorizeOwner($event, $this->customer());
        $jpeg = \App\Support\EventDesignThumbnail::jpeg($event);
        abort_if($jpeg === null, 404);

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=604800']);
    }

    public function create(): View
    {
        $this->customer();

        return view('private-events.create', [
            'unitPrice' => PrivateEventService::unitPrice(),
            'premiumSurcharge' => PrivateEventService::premiumDesignSurcharge(),
            'serviceFee' => PrivateEventService::serviceFee(),
            'maxTickets' => PrivateEventService::maxTickets(),
            'cities' => City::activeNames(),
            'categories' => Category::activeOptionsForPrivate(),
            'standardDesigns' => \App\Support\TicketDesigns::standard(),
            'premiumDesigns' => \App\Support\TicketDesigns::premium(),
            'defaultDesign' => \App\Support\TicketDesigns::defaultId(),
            'allDesigns' => array_values(\App\Support\TicketDesigns::all()),
            'pickerPreviews' => \App\Models\InvitationDesign::query()
                ->active()
                ->with('fields')
                ->ordered()
                ->get()
                ->mapWithKeys(fn ($design) => [$design->id => \App\Support\InvitationPreview::make($design)]),
        ]);
    }

    public function invitationPreview(Request $request): View
    {
        $this->customer();

        $design = InvitationDesign::query()
            ->with('fields')
            ->findOrFail($request->integer('invitation_design_id'));

        abort_unless($design->is_active, 404);

        $fields = $request->input('fields', []);
        if (! is_array($fields)) {
            $fields = [];
        }

        $preview = InvitationPreview::make($design, $fields, [
            'velvet_has_photo' => $request->boolean('velvet_has_photo'),
            'event_date' => $request->input('event_date'),
            'event_time' => $request->input('event_time'),
            'venue' => $request->input('venue'),
            'address' => $request->input('address'),
            'city' => $request->input('city'),
            'guest_name' => $request->input('guest_name', ''),
        ]);

        return view('invitations.preview-frame', $preview + [
            'live' => $request->boolean('live'),
            'showQr' => $request->boolean('show_qr', false),
            'withEnvelope' => $request->boolean('envelope', true),
            'autoOpen' => $request->boolean('auto_open', true),
            'compact' => $request->boolean('compact', false),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->customer();
        $max = PrivateEventService::maxTickets();
        $categoryIds = Category::activePrivateChildIds();

        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:180'],
            'description' => ['required', 'string'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100', Rule::in(City::activeNames())],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.$max],
            'ticket_label' => ['nullable', 'string', 'max:120'],
            'ticket_design' => ['nullable', 'string', Rule::in(\App\Support\TicketDesigns::ids())],
            'invitation_design_id' => ['required', 'integer', 'exists:invitation_designs,id'],
            'invitation_field_values' => ['nullable', 'array'],
            'invitation_field_values.*' => ['nullable', 'string', 'max:500'],
            'event_date' => ['nullable', 'date'],
            'event_time' => ['nullable', 'date_format:H:i'],
            'private_event_category_id' => ['required', 'integer', Rule::in($categoryIds)],
            'cover_image' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'velvet_revision' => ['nullable', 'string', 'size:64'],
            'velvet_has_photo' => ['nullable', 'boolean'],
            'velvet_photo' => ['nullable', 'file', 'mimes:jpg,jpeg', 'max:1024'],
        ]);

        $data['cover_image'] = $this->storeCoverImage($request->file('cover_image'));

        try {
            $result = $this->privateEvents->createWithCheckout($user, $data);
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()
            ->route('private-events.pay', $result['event'])
            ->with('success', 'Private event created. Pay to unlock invitations.');
    }

    public function show(Event $event): View|RedirectResponse
    {
        $user = $this->customer();
        $this->authorizeOwner($event, $user);

        if ($event->status === 'draft') {
            return redirect()->route('private-events.pay', $event);
        }

        $event->load(['ticketTypes', 'invitationDesign']);
        $remaining = $event->ticketTypes->sum(fn ($t) => $t->remaining());
        $sold = $event->ticketTypes->sum('quantity_sold');
        $capacity = $event->ticketTypes->sum('quantity_available');

        return view('private-events.show', compact('event', 'remaining', 'sold', 'capacity'));
    }

    public function payForm(Event $event): View|RedirectResponse
    {
        $user = $this->customer();
        $this->authorizeOwner($event, $user);

        $order = $event->status === 'draft'
            ? $this->privateEvents->ensurePendingOrder($event, $user)
            : $this->privateEvents->pendingOrder($event, $user->id);

        if (! $order) {
            $target = $event->status === 'published'
                ? redirect()->route('private-events.show', $event)
                : redirect()->route('private-events.index');

            return $target->with('error', session('error') ?: 'No pending payment found for this private event.');
        }

        $orders = app(OrderService::class);
        $settled = $orders->recoverAbandoned($order) ?? ($orders->hasChargeInFlight($order) ? $orders->reconcile($order) : $order);
        if ($settled->status === 'paid') {
            return $this->paidRedirect($event);
        }
        if ($settled->status === 'failed') {
            return redirect()->route('private-events.pay', $event)->with('error', PaymentMessage::forOrder($settled));
        }
        $order = $settled;
        $waiting = $orders->hasChargeInFlight($order) ? [
            'method' => $orders->chargeMethod($order) === 'edahab' ? 'eDahab' : 'WaafiPay',
            'switchIn' => $orders->secondsUntilSwitch($order),
            'cardUrl' => $orders->cardRedirectUrl($order),
        ] : null;

        $event->load('ticketTypes');
        $invitePreview = null;
        if ($event->invitation_design_id) {
            $design = InvitationDesign::query()->with('fields')->find($event->invitation_design_id);
            if ($design) {
                $invitePreview = InvitationPreview::make(
                    $design,
                    is_array($event->invitation_field_values) ? $event->invitation_field_values : [],
                    [
                        'event_date' => $event->event_date?->format('Y-m-d'),
                        'saved_velvet' => \App\Support\VelvetGold::stored($event),
                        'event_time' => $event->event_time ? substr((string) $event->event_time, 0, 5) : null,
                        'venue' => $event->venue,
                        'address' => $event->address,
                        'city' => $event->city,
                    ]
                );
            }
        }

        return view('private-events.pay', [
            'event' => $event,
            'order' => $order,
            'invitePreview' => $invitePreview,
            'waiting' => $waiting,
            'allowForceFail' => OrderService::allowsForceFail(),
            'waafiSandbox' => (bool) config('waafipay.sandbox'),
            'waafiTestWallets' => config('waafipay.test_wallets', []),
            'waafiCardCheckout' => (bool) config('waafipay.card_checkout_enabled'),
            'waafiHppEnabled' => (bool) config('waafipay.hpp_enabled'),
            'waafiTestCards' => config('waafipay.test_cards', []),
        ]);
    }

    public function payStatus(Request $request, Event $event, OrderService $orders): \Illuminate\Http\JsonResponse
    {
        $user = $this->customer();
        $this->authorizeOwner($event, $user);
        $order = \App\Models\Order::query()->with('payment')
            ->where('event_id', $event->id)->where('user_id', $user->id)->where('source', 'private_event')
            ->where('order_number', (string) $request->query('order'))->firstOrFail();

        $order = $orders->recoverAbandoned($order) ?? $orders->reconcile($order);

        if ($order->status === 'paid') {
            session()->flash('success', 'Payment successful. Send invitations to your guests.');

            return response()->json(['status' => 'paid', 'redirect' => route('private-events.invitations.index', $event)]);
        }
        if (! $orders->hasChargeInFlight($order)) {
            session()->flash('error', PaymentMessage::forOrder($order));

            return response()->json(['status' => 'failed', 'redirect' => route('private-events.pay', $event)]);
        }

        return response()->json(['status' => 'pending', 'switchIn' => $orders->secondsUntilSwitch($order)]);
    }

    private function paidRedirect(Event $event): RedirectResponse
    {
        return redirect()
            ->route('private-events.invitations.index', $event)
            ->with('success', 'Payment successful. Send invitations to your guests.');
    }

    public function pay(Request $request, Event $event): RedirectResponse
    {
        $user = $this->customer();
        $this->authorizeOwner($event, $user);

        $allowedMethods = CheckoutPayments::rule();
        $data = $request->validate([
            'payment_method' => ['required', 'in:'.$allowedMethods],
            'force_fail' => ['sometimes', 'boolean'],
            'wallet_pin' => ['nullable', 'string', 'max:8'],
            'buyer_phone' => ['nullable', 'string', 'max:30'],
            'switch_payment' => ['sometimes', 'boolean'],
        ]);

        $order = $event->status === 'draft'
            ? $this->privateEvents->ensurePendingOrder($event, $user)
            : $this->privateEvents->pendingOrder($event, $user->id);

        if (! $order && $event->status === 'published' && $request->boolean('switch_payment')) {
            // The earlier payment went through while the customer was choosing another method.
            return $this->paidRedirect($event);
        }

        if (! $order) {
            return redirect()
                ->route($event->status === 'published' ? 'private-events.show' : 'private-events.index', $event->status === 'published' ? $event : [])
                ->with('error', 'No pending payment found for this private event.');
        }

        $isCard = $data['payment_method'] === 'waafipay_card';
        $isEdahab = $data['payment_method'] === 'edahab';
        $walletPin = WaafiPayGateway::sandboxPin($data['wallet_pin'] ?? null);
        if ($pinError = CheckoutPayments::walletPinError($data['payment_method'], $data['wallet_pin'] ?? null)) {
            return back()->withErrors([
                'wallet_pin' => $pinError,
            ]);
        }

        $chargePhone = Phone::normalize($user->phone);
        if ($isEdahab) {
            $chargePhone = Phone::normalize($data['buyer_phone'] ?? $user->phone);
            if ($chargePhone === '') {
                return back()->withErrors([
                    'buyer_phone' => __('ui.edahab_number_required'),
                ]);
            }
        } elseif (config('waafipay.sandbox') && ! $isCard) {
            $chargePhone = Phone::normalize($data['buyer_phone'] ?? '');
            if ($chargePhone === '') {
                return back()->withErrors([
                    'buyer_phone' => __('ui.sandbox_charge_phone_required'),
                ]);
            }
        }

        try {
            $order = $this->privateEvents->payCapacityOrder(
                $order,
                $data['payment_method'],
                $chargePhone,
                OrderService::allowsForceFail() && $request->boolean('force_fail'),
                $walletPin,
                $request->boolean('switch_payment')
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        if ($url = app(OrderService::class)->cardRedirectUrl($order)) {
            return redirect()->away($url);
        }

        if ($order->status === 'paid') {
            return redirect()
                ->route('private-events.invitations.index', $event)
                ->with('success', 'Payment successful. Send invitations to your guests.');
        }

        if ($order->status === 'pending') {
            $back = redirect()->route('private-events.pay', $event);

            return ! empty($order->payment?->raw_response['check_failed'])
                ? $back->with('error', __('ui.payment_check_unavailable'))
                : $back;
        }

        $order->loadMissing('payment');

        return redirect()
            ->route('private-events.pay', $event)
            ->with('error', PaymentMessage::forOrder($order));
    }

    public function addCapacityForm(Event $event): View
    {
        $user = $this->customer();
        $this->authorizeOwner($event, $user);
        abort_unless($event->status === 'published', 404);

        return view('private-events.add-capacity', [
            'event' => $event->load('ticketTypes'),
            'unitPrice' => (float) ($event->ticketTypes->first()?->price ?? PrivateEventService::unitPrice()),
            'serviceFee' => PrivateEventService::serviceFee(),
            'maxTickets' => PrivateEventService::maxTickets(),
        ]);
    }

    public function addCapacity(Request $request, Event $event): RedirectResponse
    {
        $user = $this->customer();
        $this->authorizeOwner($event, $user);
        $max = PrivateEventService::maxTickets();

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:'.$max],
        ]);

        try {
            $result = $this->privateEvents->addCapacityCheckout($event, $user, (int) $data['quantity']);
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        return redirect()
            ->route('private-events.pay', $result['event'])
            ->with('success', 'Pay to add more invitation tickets.');
    }

    private function customer()
    {
        $user = auth()->user();
        abort_unless($user && $user->isCustomer(), 403);

        return $user;
    }

    private function authorizeOwner(Event $event, $user): void
    {
        abort_unless($event->is_private && $event->owner_user_id === $user->id, 403);
    }

    private function storeCoverImage(?UploadedFile $file): ?string
    {
        if (! $file) {
            return null;
        }

        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();

        return PublicUpload::store($file, 'images/events', $filename);
    }
}
