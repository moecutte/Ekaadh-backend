@php($duplicates = \App\Models\AbandonedPaymentAttempt::needingRefund($orderId ?? null))
@if($duplicates->isNotEmpty())
    <div class="mb-4 rounded-2xl bg-red-50 border border-red-100 px-4 py-3 text-sm text-red-700">
        <p class="font-bold mb-2">Possible double payments to review for refund</p>
        <p class="text-xs mb-2">The customer approved an earlier charge after moving on to another payment.</p>
        @foreach($duplicates as $duplicate)
            <div class="flex flex-wrap items-center justify-between gap-3 py-2">
                <div class="text-xs">
                    @if($duplicate->order?->payment)
                        <a class="font-bold underline" href="{{ route('admin.payments.show', $duplicate->order->payment) }}">{{ $duplicate->order->order_number }}</a>
                    @endif
                    · eDahab ${{ number_format((float) $duplicate->amount, 2) }} · {{ $duplicate->phone_number }}
                    · Invoice {{ $duplicate->provider_reference }} · Transaction {{ $duplicate->transaction_id }}
                </div>
                <form method="POST" action="{{ route('admin.payments.duplicates.refunded', $duplicate) }}" onsubmit="return confirm('Mark this charge as resolved? This does not send any money.')">
                    @csrf
                    <button class="px-3 py-1.5 rounded-lg bg-white border border-red-100 text-xs font-bold">Mark resolved</button>
                </form>
            </div>
        @endforeach
    </div>
@endif
