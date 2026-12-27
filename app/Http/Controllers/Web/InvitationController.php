<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\EventInvitation;
use App\Models\Ticket;
use App\Services\InvitationService;
use App\Services\TicketQrService;
use App\Support\InvitationDateFields;
use App\Support\TicketDesigns;
use App\Support\VelvetGold;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class InvitationController extends Controller
{
    public function __construct(
        private TicketQrService $qr,
        private InvitationService $invitations,
    ) {}

    public function show(string $token): Response
    {
        $invitation = EventInvitation::query()
            ->with([
                'event.invitationDesign.fields',
                'ticketType',
                'tickets' => fn ($q) => $q->orderBy('id'),
            ])
            ->where('token', $token)
            ->firstOrFail();

        if ($invitation->isActive()) {
            $this->invitations->markOpened($invitation);
        }

        $event = $invitation->event;

        $tickets = $invitation->tickets->map(function (Ticket $ticket) {
            $ticket->qr_image = $this->qr->imageUrl($ticket->ticket_code);
            $ticket->ticket_url = $this->qr->publicUrl($ticket->ticket_code);

            return $ticket;
        });

        $design = TicketDesigns::resolveForEvent($event);
        if ($invitation->isActive()) {
            $design['velvet'] = VelvetGold::stored($event);
            if ($layout = $design['velvet']['layout'] ?? null) {
                $design['header_from'] = $layout['background'];
                $design['header_to'] = $layout['accent'];
                $design['badge'] = $layout['heading'];
            }
        }
        $design['field_values'] = InvitationDateFields::applyToValues(
            $design['fields'] ?? [],
            $event?->invitation_field_values ?? ($design['field_values'] ?? []),
            $event?->event_date,
            $event?->event_time,
        );

        return response()->view('invitations.show', [
            'invitation' => $invitation->fresh(['tickets']),
            'tickets' => $tickets,
            'event' => $event,
            'design' => $design,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function guestTicket(string $token, string $code): array
    {
        $invitation = EventInvitation::where('token', $token)->where('status', 'active')->firstOrFail();
        $ticket = $invitation->tickets()
            ->where('event_id', $invitation->event_id)
            ->where('ticket_code', $code)
            ->where('status', 'valid')
            ->whereHas('orderItem.order', fn ($order) => $order->whereKey($invitation->order_id)->where('status', 'paid'))
            ->firstOrFail();
        $event = $invitation->event;
        $velvet = VelvetGold::stored($event);
        abort_unless($velvet && $event->status === 'published', 404);
        $qrDataUri = $this->qr->pngDataUri($ticket->ticket_code, 480);

        return compact('event', 'ticket', 'velvet', 'token', 'qrDataUri');
    }

    public function ticket(string $token, string $code): Response
    {
        return response()->view('tickets.velvet', $this->guestTicket($token, $code))
            ->header('Cache-Control', 'private, no-store');
    }

    public function pdf(string $token, string $code): Response
    {
        $data = $this->guestTicket($token, $code);
        $pdf = isset($data['velvet']['layout']['studio'])
            ? \App\Support\StudioRenderer::ticketPdf($data['ticket'], $data['velvet'], $data['qrDataUri'])
            : Pdf::loadView('tickets.velvet-pdf', $data)->setPaper([0, 0, 420, 816], 'portrait');

        return $pdf->download('Ekaadh-'.$data['ticket']->ticket_code.'.pdf')
            ->header('Cache-Control', 'private, no-store');
    }
}
