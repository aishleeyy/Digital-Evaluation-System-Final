<?php

namespace Tests\Feature;

use App\Models\{Event, EventDay, ManualCard, Participant, User};
use App\Services\AdminAuthorizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ManualCardFieldsTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_and_edit_validate_contact_and_require_a_specified_prize(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        Sanctum::actingAs($admin);
        $event = Event::create(['name' => 'Manual cards', 'status' => 'active',
            'start_date' => now()->toDateString(), 'end_date' => now()->toDateString()]);
        $day = EventDay::create(['event_id' => $event->id, 'day_number' => 1,
            'event_date' => now()->toDateString(), 'status' => 'OPEN']);
        $participant = Participant::create(['event_id' => $event->id, 'participant_code' => 'MANUAL01']);
        $card = ManualCard::create(['event_id' => $event->id, 'participant_id' => $participant->id,
            'event_day_id' => $day->id, 'admin_id' => $admin->id, 'card_number' => 'Card 1',
            'prize_name' => 'Bookmark', 'prize_status' => 'UNCLAIMED', 'registered_at' => now()]);
        $payload = ['card_number' => 'Card 2', 'event_day_id' => $day->id,
            'admin_id' => $admin->id, 'prize_name' => 'Custom tote bag'];
        foreach ([['POST', '/api/admin/manual-cards'], ['PUT', '/api/admin/manual-cards/'.$card->id]] as [$method, $url]) {
            foreach (['00999999999999999', '0912345678', '091234567890', '09abcdefghi', '08123456789', '+639123456789'] as $number) {
                $this->json($method, $url, $payload + ['contact_number' => $number])
                    ->assertUnprocessable()->assertJsonValidationErrors('contact_number');
            }
            $this->json($method, $url, array_replace($payload, ['prize_name' => '   ']))
                ->assertUnprocessable()->assertJsonValidationErrors('prize_name');
        }

        // Valid input reaches and passes the existing QR authorization flow.
        $service = app(AdminAuthorizationService::class);
        $qr = $service->sharedQrPayload()['qr_value'];
        foreach (['09123456789', null] as $number) {
            $ticket = $service->validateSharedQr($admin, $qr, AdminAuthorizationService::ACTION_MANUAL_UPDATE, $card->id);
            $this->withHeader('X-Admin-Authorization', $ticket['authorization_token'])
                ->putJson('/api/admin/manual-cards/'.$card->id, $payload + ['contact_number' => $number])
                ->assertOk();
            $this->assertSame($number, $card->fresh()->contact_number);
            $this->assertSame('Custom tote bag', $card->fresh()->prize_name);
        }
        $ticket = $service->validateSharedQr($admin, $qr, AdminAuthorizationService::ACTION_MANUAL_CREATE);
        $this->withHeader('X-Admin-Authorization', $ticket['authorization_token'])
            ->postJson('/api/admin/manual-cards', array_replace($payload, ['card_number' => 'Card 3', 'contact_number' => '09987654321']))
            ->assertCreated();
        $this->assertDatabaseHas('manual_cards', ['card_number' => 'Card 3', 'contact_number' => '09987654321', 'prize_name' => 'Custom tote bag']);
    }
}
