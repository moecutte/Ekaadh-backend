<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\InvitationDesign;
use App\Models\User;
use App\Services\InvitationService;
use App\Services\Payments\MockGateway;
use App\Services\Payments\PaymentGatewayInterface;
use App\Services\PrivateEventService;
use App\Services\TicketDeliveryService;
use App\Support\VelvetGold;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VelvetCheckoutTest extends TestCase
{
    private User $host;

    private InvitationDesign $design;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'database.default' => 'velvet_test',
            'database.connections.velvet_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array', 'session.driver' => 'array',
            'services.payment.gateway' => 'mock',
        ]);
        Storage::fake('local');
        foreach ([
            'settings' => 'key,value',
            'categories' => 'parent_id integer,name,slug,is_active integer,sort_order,requires_couple_names',
            'cities' => 'name,is_active,sort_order',
            'invitation_designs' => 'name,slug,is_active integer,private_event_category_id integer,tier,render_mode,blade_key,audience,sort_order,ticket_price',
            'invitation_design_fields' => 'invitation_design_id integer,field_key,label,field_type,sort_order,is_required',
            'events' => 'organizer_id,owner_user_id integer,title,slug,description,category,venue,address,city,event_date,event_time,cover_image,is_featured,is_private,ticket_design,invitation_design_id integer,invitation_field_values,private_event_category_id integer,couple_name_1,couple_name_2,status',
            'ticket_types' => 'event_id integer,name,description,price,quantity_available,quantity_sold,max_per_order',
            'orders' => 'user_id integer,event_id integer,order_number,buyer_name,buyer_email,buyer_phone,subtotal,service_fee,total_amount,commission_amount,status,payment_method,payment_reference,source',
            'order_items' => 'order_id integer,ticket_type_id integer,quantity,unit_price,subtotal',
            'payments' => 'order_id integer,transaction_id,phone_number,amount,status,raw_response,provider',
            'users' => 'name,phone',
            'tickets' => 'order_item_id integer,invitation_id integer,event_id integer,ticket_code,holder_name,ticket_type_name,status,checked_in_at',
            'event_invitations' => 'event_id integer,order_id integer,ticket_type_id integer,guest_name,guest_phone,quantity,token,status,sms_status,whatsapp_status,delivery_channel,opened_at,revoked_at',
        ] as $table => $columns) {
            DB::statement("CREATE TABLE $table (id INTEGER PRIMARY KEY, $columns, created_at, updated_at)");
        }
        DB::table('categories')->insert(['id' => 1, 'slug' => 'private', 'is_active' => 1]);
        DB::table('categories')->insert(['id' => 2, 'slug' => 'aroos', 'name' => 'Aroos', 'parent_id' => 1, 'is_active' => 1, 'requires_couple_names' => 1]);
        DB::table('invitation_designs')->insert([
            'name' => 'Demo', 'slug' => 'demo', 'is_active' => 1, 'private_event_category_id' => 2,
            'tier' => 'standard', 'render_mode' => 'blade', 'blade_key' => 'velvet_gold',
            'audience' => 'private_invitation', 'ticket_price' => 1,
        ]);
        foreach (['couple_name_1', 'couple_name_2', 'venue'] as $key) {
            DB::table('invitation_design_fields')->insert([
                'field_key' => $key, 'field_type' => 'text', 'label' => $key, 'is_required' => 1, 'invitation_design_id' => 1,
            ]);
        }
        $this->design = InvitationDesign::with('fields')->firstOrFail();
        $this->host = (new User)->forceFill(['id' => 22, 'role' => 'customer', 'status' => 'active', 'name' => 'Demo', 'phone' => '000001']);
        $this->actingAs($this->host);
        $this->withoutVite();
    }

    public function test_studio_drafts_publish_checkout_and_version_isolation(): void
    {
        foreach (['is_default','card_bg','header_from','header_to'] as $column) {
            DB::statement("ALTER TABLE invitation_designs ADD COLUMN $column");
        }
        DB::statement('ALTER TABLE invitation_design_fields ADD COLUMN maps_to_couple');
        $url='/admin/invitation-designs/studio';
        $this->postJson($url,[])->assertForbidden();
        $admin=(new User)->forceFill(['id'=>9,'role'=>'admin','status'=>'active']);
        $this->actingAs($admin);
        $layer=fn($kind,$y)=>[
            'id'=>(string)\Illuminate\Support\Str::uuid(),'kind'=>$kind,'x'=>50,'y'=>$y,
            'w'=>$kind==='qr'?300:900,'h'=>$kind==='qr'?300:165,'color'=>'#ffffff',
            'size'=>40,'min'=>14,'font'=>'Serif','align'=>'center','style'=>'italic',
            'fit'=>'cover','shape'=>'rectangle','opacity'=>100,'editable'=>true,
            'hidden'=>false,'required'=>true,'locked'=>false,'wrap'=>true,
        ];
        $plain=[$layer('couple',300),$layer('guest',500),$layer('venue',700)];
        $photo=[...$plain,$layer('photo',40)];
        $doc=['name'=>'Demo Studio','audience'=>'private_invitation','tier'=>'standard','category'=>2,
            'width'=>1080,'height'=>1512,'mode'=>'optional','paper'=>'#113344',
            'pages'=>['plain'=>$plain,'photo'=>$photo,'plainTicket'=>[...$plain,$layer('qr',1000)],'photoTicket'=>[...$photo,$layer('qr',1000)]]];
        $item=$this->postJson($url,['action'=>'save','doc'=>$doc])->assertOk()->json();
        $this->assertDatabaseCount('invitation_designs',1);
        $publish=['id'=>$item['id'],'revision'=>$item['revision'],'action'=>'publish','reviewed'=>true];
        $bad=$doc;
        $bad['pages']['plainTicket'][3]['y']=300;
        $this->postJson($url,$publish+['doc'=>$bad])->assertUnprocessable();
        $bad=$doc;
        $bad['pages']['plain'][]=$layer('qr',1000);
        $this->postJson($url,$publish+['doc'=>$bad])->assertUnprocessable();
        $v1=$this->postJson($url,$publish+['doc'=>$doc])->assertOk()->json();
        $this->postJson($url,$publish+['doc'=>$doc])->assertConflict();
        $design=InvitationDesign::where('blade_key','studio')->firstOrFail();
        $this->assertSame('studio-'.$item['id'].'-v1',$design->slug);
        $this->actingAs($this->host,'sanctum');
        foreach ([false,true] as $photo) {
            $data=$this->payload($photo);
            $data['invitation_design_id']=$design->id;
            $data['ticket_design']=$design->slug;
            $data['velvet_revision']=$design->toCatalogArray()['velvet_revision'];
            $html=view('invitations.preview-frame',\App\Support\InvitationPreview::make($design,$data['invitation_field_values'],['velvet_has_photo'=>$photo]))->render();
            $this->assertSame($photo,str_contains($html,VelvetGold::SLOT));
            if ($photo) $data['velvet_photo']=base64_encode(UploadedFile::fake()->image('test.jpg',180,160)->get());
            $id=$this->postJson('/api/v1/private-events',$data)->assertCreated()->json('event.id');
            $event=Event::findOrFail($id);
            $snapshot=VelvetGold::stored($event);
            $this->assertSame($photo?'photo':'plain',$snapshot['layout']['variant']);
            $this->getJson('/api/v1/private-events/'.$id)->assertOk()->assertJsonPath('data.velvet_preview',fn($html)=>str_contains($html,'<article data-studio'));
        }
        $this->actingAs($admin,'web');
        $publish['revision']=$v1['revision'];
        $doc['paper']='#000000';
        $this->postJson($url,$publish+['doc'=>$doc])->assertOk()->assertJsonPath('version',2);
        $this->assertFalse($design->fresh()->is_active);
        $this->assertSame('#113344',VelvetGold::stored($event)['layout']['studio']['paper']);

        // The customer's old release still owns the view, share image and entry PDF.
        $event->update(['status'=>'published']);
        $orderId=DB::table('orders')->insertGetId(['event_id'=>$event->id,'status'=>'paid']);
        $itemId=DB::table('order_items')->insertGetId(['order_id'=>$orderId]);
        $inviteId=DB::table('event_invitations')->insertGetId([
            'event_id'=>$event->id,'order_id'=>$orderId,'status'=>'active',
        ]);
        $ticketId=DB::table('tickets')->insertGetId([
            'event_id'=>$event->id,'order_item_id'=>$itemId,'invitation_id'=>$inviteId,
            'status'=>'valid','ticket_code'=>'EKD-DEMO-06','holder_name'=>'Demo Guest',
        ]);
        $ticket=\App\Models\Ticket::with(['event','orderItem.order'])->findOrFail($ticketId);
        $links=(new \App\Http\Resources\TicketResource($ticket))->resolve(request())['studio_files'];
        $this->get($links['view'])->assertOk()->assertSee('data-theme=',false)
            ->assertSee('data-part="guest"',false)->assertSee('data-part="qr"',false)
            ->assertSee('data-part="photo"',false);
        $this->get(route('tickets.show', $ticket->ticket_code))->assertOk()
            ->assertDontSee('data-part="photo"', false);
        $this->assertStringNotContainsString('data-part="qr"', $html);
        $this->get($links['share'])->assertOk()->assertHeader('Content-Type','image/png');
        $this->get($links['pdf'])->assertOk()->assertHeader('Content-Type','application/pdf');
        $this->get(str_replace('/pdf?', '/share?', $links['pdf']))->assertForbidden();
        DB::table('event_invitations')->where('id',$inviteId)->update(['status'=>'revoked']);
        $this->get($links['pdf'])->assertNotFound();
        $this->travel(3)->hours();
        $this->get($links['view'])->assertForbidden();
        $this->travelBack();

        $doc['audience']='public_event';
        $doc['mode']='none';
        $doc['pages']=['plainTicket'=>[$layer('title',30),$layer('guest',300),$layer('status',600),$layer('qr',950)]];
        $this->postJson($url,['action'=>'publish','reviewed'=>true,'doc'=>$doc])->assertOk();
        $public=InvitationDesign::defaultPublic();
        $this->assertSame('studio',$public->blade_key);
        $proof=\App\Support\InvitationPreview::make($public);
        $this->assertStringContainsString('data-part="guest"',view('tickets.partials.designed-card',$proof)->render());
        $this->assertStringContainsString('data-part="guest"',view('tickets.partials.designed-card',$proof+['showQr'=>false])->render());
    }

    private function payload(bool $photo): array
    {
        return [
            'quantity' => 2, 'description' => 'Fictional wedding', 'event_date' => '2030-07-18', 'event_time' => '19:00',
            'private_event_category_id' => 2, 'invitation_design_id' => 1, 'ticket_design' => 'demo',
            'velvet_revision' => $this->design->toCatalogArray()['velvet_revision'],
            'velvet_has_photo' => $photo,
            'invitation_field_values' => [
                'couple_name_1' => 'Aamina Cabdiraxmaan Maxamed Xasan',
                'couple_name_2' => 'Cabdillaahi Maxamed Ibraahim Cali',
                'venue' => 'Demo Hall', VelvetGold::KEY => 'untrusted',
            ],
        ];
    }

    public function test_mobile_checkout_and_owner_preview_with_and_without_photo(): void
    {
        $this->withoutExceptionHandling();
        $this->actingAs($this->host, 'sanctum');
        $this->getJson('/api/v1/private-events/meta')->assertOk()
            ->assertJsonPath('designs.all.0.velvet_revision', $this->design->toCatalogArray()['velvet_revision']);
        foreach ([true, false] as $withPhoto) {
            $data = $this->payload($withPhoto);
            $preview = $this->postJson('/api/v1/private-events/invitation-preview', [
                'invitation_design_id' => 1, 'velvet_has_photo' => $withPhoto, 'fields' => $data['invitation_field_values'],
            ])->assertOk()->getContent();
            self::assertSame($withPhoto, str_contains($preview, VelvetGold::SLOT));
            self::assertStringContainsString($data['velvet_revision'], $preview);
            if ($withPhoto) {
                $data['velvet_photo'] = base64_encode(UploadedFile::fake()->image('demo.jpg', 180, 140)->get());
            }
            $created = $this->postJson('/api/v1/private-events', $data)->assertCreated();
            $id = $created->json('event.id');
            self::assertSame('pending', $created->json('order.status'));
            $html = $this->getJson('/api/v1/private-events/'.$id)->assertOk()->json('data.velvet_preview');
            self::assertSame($withPhoto, str_contains($html, 'data:image/jpeg;base64,'));
            self::assertStringContainsString('Cabdiraxmaan Maxamed Xasan', $html);
            self::assertStringContainsString('Demo Hall', $html);
            self::assertStringNotContainsString('untrusted', $html);
        }
        $this->withExceptionHandling();
        $this->actingAs((new User)->forceFill(['id' => 23, 'role' => 'customer', 'status' => 'active']), 'sanctum');
        $this->getJson('/api/v1/private-events/1')->assertForbidden();
    }

    public function test_web_upload_and_removal_retain_the_original_layout_at_payment(): void
    {
        $this->withoutExceptionHandling();
        foreach ([true, false] as $photo) {
            $data = $this->payload($photo);
            if ($photo) {
                $data['velvet_photo'] = UploadedFile::fake()->image('demo.jpg', 180, 140);
            }
            $this->post('/private-events', $data)->assertRedirect();
            $event = Event::latest('id')->firstOrFail();
            $saved = VelvetGold::stored($event);
            self::assertSame($photo, isset($saved['portrait']));
            $layouts = VelvetGold::layouts($this->design);
            $layouts[$photo ? 'photo' : 'plain']['heading'] = 'Later edit';
            Storage::disk('local')->put(VelvetGold::path($this->design), json_encode($layouts));
            $html = $this->get(route('private-events.pay', $event))->assertOk()->getContent();
            self::assertStringContainsString('CASUUMAAD AROOS', $html);
            self::assertSame($photo, str_contains($html, 'data:image/jpeg;base64,'));
        }
    }

    public function test_guest_opens_and_downloads_only_their_own_active_paid_ticket(): void
    {
        $this->app->bind(PaymentGatewayInterface::class, MockGateway::class);
        $this->mock(TicketDeliveryService::class)->shouldReceive('sendForInvitation')->twice();
        $service = app(PrivateEventService::class);
        $guests = app(InvitationService::class);
        $this->app['auth']->forgetGuards();
        $other = null;
        foreach ([true, false] as $photo) {
            $data = $this->payload($photo);
            if ($photo) {
                $data['velvet_photo'] = UploadedFile::fake()->image('demo.jpg', 180, 140);
            }
            $result = $service->createWithCheckout($this->host, $data);
            $paid = $service->payCapacityOrder($result['order'], 'waafipay', '000001');
            self::assertSame('paid', $paid->status);
            $event = $paid->event;
            $invitation = $guests->issueAndSend($event, [[
                'name' => 'Sahra Cabdirashiid Axmed Yuusuf', 'phone' => '000002',
                'quantity' => 1, 'ticket_type_id' => $event->ticketTypes->first()->id,
            ]], 'sms')['invitations']->first();
            $ticket = $invitation->tickets->first();
            $link = route('invitations.ticket', [$invitation->token, $ticket->ticket_code]);
            $this->get(route('invitations.show', $invitation->token))->assertOk()->assertSee($link)
                ->assertDontSee('data:image/png;base64,')->assertDontSee('class="vg-code', false);
            self::assertNotNull($invitation->fresh()->opened_at);
            $this->get(route('tickets.show', $ticket->ticket_code))->assertOk()->assertDontSee($invitation->token);
            $page = $this->get($link)->assertOk()->assertSee('Sahra Cabdirashiid')
                ->assertSeeInOrder(['<article', 'class="vg-code', 'data:image/png;base64,', $ticket->ticket_code, '</article>'], false);
            self::assertSame($photo, str_contains($page->getContent(), 'data:image/jpeg;base64,'));
            $this->get($link.'/pdf')->assertOk()->assertDownload('Ekaadh-'.$ticket->ticket_code.'.pdf')
                ->assertHeader('Content-Type', 'application/pdf');
            if ($other) {
                $this->get(route('invitations.pdf', [$invitation->token, $other->ticket_code]))->assertNotFound();
                $this->get(route('invitations.pdf', [$firstToken, $ticket->ticket_code]))->assertNotFound();
            } else {
                $other = $ticket;
                $firstToken = $invitation->token;

                continue;
            }
            $ticket->update(['status' => 'cancelled']);
            $this->get($link.'/pdf')->assertNotFound();
            $ticket->update(['status' => 'valid']);
            $invitation->order->update(['status' => 'failed']);
            $this->get($link.'/pdf')->assertNotFound();
            $invitation->order->update(['status' => 'paid']);
            $invitation->update(['status' => 'revoked']);
            $this->get($link.'/pdf')->assertNotFound();
            $invitation->update(['status' => 'active']);
            $guests->revoke($invitation);
            $this->get($link)->assertNotFound();
            $this->get($link.'/pdf')->assertNotFound();
            $this->get(route('invitations.show', $invitation->token))->assertOk()->assertDontSee('vg-card');
        }
    }

    public function test_fulfillment_preserves_each_snapshot(): void
    {
        $service = app(PrivateEventService::class);
        foreach ([false, true] as $photo) {
            $data = $this->payload($photo);
            if ($photo) {
                $data['velvet_photo'] = UploadedFile::fake()->image('demo.jpg');
            }
            $result = $service->createWithCheckout($this->host, $data);
            $before = VelvetGold::stored($result['event']);
            $service->fulfillCapacityPurchase($result['order']);
            $event = $result['event']->fresh();
            self::assertSame('published', $event->status);
            self::assertSame($before, VelvetGold::stored($event));
        }
    }

    public function test_order_failure_rolls_back_event_and_private_portrait(): void
    {
        $this->host->phone = '';
        $data = $this->payload(true);
        $data['velvet_photo'] = UploadedFile::fake()->image('demo.jpg');
        try {
            app(PrivateEventService::class)->createWithCheckout($this->host, $data);
            self::fail('Missing phone accepted');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('phone', $e->errors());
        }
        self::assertSame(0, Event::count());
        self::assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_invalid_or_stale_portrait_cannot_create_a_draft(): void
    {
        foreach ([['velvet_photo' => 'bad'], ['velvet_photo' => '0'], ['velvet_has_photo' => false, 'velvet_revision' => str_repeat('a', 64)], []] as $change) {
            try {
                app(PrivateEventService::class)->createWithCheckout($this->host, $change + $this->payload(true));
                self::fail('Rejected input was accepted');
            } catch (ValidationException $e) {
                self::assertNotEmpty($e->errors());
            }
        }
        self::assertSame(0, Event::count());
        self::assertEmpty(Storage::disk('local')->allFiles());
    }
}

