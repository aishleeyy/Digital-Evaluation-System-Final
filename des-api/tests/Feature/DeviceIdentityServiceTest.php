<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Participant;
use App\Models\ParticipantDevice;
use App\Services\DeviceIdentityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeviceIdentityServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_different_devices_with_same_hardware_fingerprint_get_distinct_participants(): void
    {
        $event = Event::create([
            'name' => 'RSTW 2026',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'active',
        ]);

        $service = app(DeviceIdentityService::class);

        // Two attendees with the same model of phone (identical hardware fingerprint)
        $first = $service->findOrRegisterParticipant(
            $event,
            'attendee-1-phone-device-id',
            'same-phone-model-hardware-fingerprint'
        );

        $second = $service->findOrRegisterParticipant(
            $event,
            'attendee-2-phone-device-id',
            'same-phone-model-hardware-fingerprint'
        );

        // Both attendees must receive their own distinct participant accounts
        $this->assertSame('new', $first['status']);
        $this->assertSame('new', $second['status']);
        $this->assertNotEquals(
            $first['participant']->id,
            $second['participant']->id
        );
        $this->assertSame(2, Participant::count());
        $this->assertSame(2, ParticipantDevice::count());

        // When Attendee 1 returns on their own device, their own participant account is resumed
        $returning = $service->findOrRegisterParticipant(
            $event,
            'attendee-1-phone-device-id',
            'same-phone-model-hardware-fingerprint'
        );

        $this->assertSame('existing', $returning['status']);
        $this->assertSame('device_id', $returning['match_type']);
        $this->assertSame(
            $first['participant']->id,
            $returning['participant']->id
        );
        $this->assertSame(2, Participant::count());
    }
}
