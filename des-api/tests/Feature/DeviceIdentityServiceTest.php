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

    public function test_another_browser_on_the_same_device_reuses_the_participant(): void
    {
        $event = Event::create([
            'name' => 'RSTW 2026',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'active',
        ]);

        $service = app(DeviceIdentityService::class);

        $first = $service->findOrRegisterParticipant(
            $event,
            'chrome-browser-device-id',
            'same-physical-device-fingerprint'
        );

        $second = $service->findOrRegisterParticipant(
            $event,
            'firefox-browser-device-id',
            'same-physical-device-fingerprint'
        );

        $this->assertSame('new', $first['status']);
        $this->assertSame('existing', $second['status']);
        $this->assertSame('fingerprint', $second['match_type']);
        $this->assertSame(
            $first['participant']->id,
            $second['participant']->id
        );
        $this->assertSame(1, Participant::count());
        $this->assertSame(2, ParticipantDevice::count());
    }
}
