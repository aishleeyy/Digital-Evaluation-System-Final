import { TestBed } from '@angular/core/testing';
import { vi, describe, it, expect, beforeEach, afterEach } from 'vitest';
import { Participants, ParticipantListRow } from './participants';
import { UsbScannerService } from '../../core/usb-scanner.service';

describe('Admin USB Scanner Prize Release Workflow', () => {
  let component: Participants;
  let scannerService: UsbScannerService;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [Participants],
    });
    const fixture = TestBed.createComponent(Participants);
    component = fixture.componentInstance;
    scannerService = TestBed.inject(UsbScannerService);
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('scans winning QR at station, verifies claim, and opens release confirmation dialog', async () => {
    const beepSpy = vi.spyOn(scannerService, 'playBeep').mockImplementation(() => {});
    vi.spyOn(component, 'fetchParticipantsList').mockResolvedValue(undefined);

    const mockVerifyResponse = {
      ok: true,
      json: async () => ({
        verified: true,
        already_verified: false,
        already_released: false,
        release_status: 'PENDING',
        participant_id: 42,
        participant_code: '68UU3F',
        prize_name: '500 Cash Prize',
        verification_status: 'CLAIMED',
      }),
    };

    vi.spyOn(globalThis, 'fetch').mockResolvedValue(mockVerifyResponse as any);

    await component.onAdminPhysicalScan('RSTW-PRIZE:PZ-CLAIM-999');

    expect(beepSpy).toHaveBeenCalledWith('success');
    expect(component.stationAlert()?.type).toBe('success');
    expect(component.stationAlert()?.message).toContain('68UU3F');
    expect(component.releaseClaimVerified()).toBe(true);
    expect(component.releaseConfirmRow()).not.toBeNull();
    expect(component.releaseConfirmRow()?.participant_code).toBe('68UU3F');
  });

  it('handles already released prize scans with clear warning alert and does not prompt release', async () => {
    const beepSpy = vi.spyOn(scannerService, 'playBeep').mockImplementation(() => {});
    vi.spyOn(component, 'fetchParticipantsList').mockResolvedValue(undefined);

    const mockAlreadyReleasedResponse = {
      ok: true,
      json: async () => ({
        verified: true,
        already_verified: true,
        already_released: true,
        release_status: 'RELEASED',
        participant_id: 42,
        participant_code: '68UU3F',
        prize_name: '500 Cash Prize',
        message: "Prize '500 Cash Prize' for participant 68UU3F has ALREADY been released.",
      }),
    };

    vi.spyOn(globalThis, 'fetch').mockResolvedValue(mockAlreadyReleasedResponse as any);

    await component.onAdminPhysicalScan('68UU3F');

    expect(beepSpy).toHaveBeenCalledWith('warning');
    expect(component.stationAlert()?.type).toBe('warning');
    expect(component.stationAlert()?.message).toContain('ALREADY been released');
    expect(component.releaseConfirmRow()).toBeNull();
  });

  it('handles verification error gracefully and alerts administrator', async () => {
    const beepSpy = vi.spyOn(scannerService, 'playBeep').mockImplementation(() => {});

    const mockErrorResponse = {
      ok: false,
      json: async () => ({
        message: 'Participant NOTSPUN has not completed the Spin the Wheel yet.',
      }),
    };

    vi.spyOn(globalThis, 'fetch').mockResolvedValue(mockErrorResponse as any);

    await component.onAdminPhysicalScan('NOTSPUN');

    expect(beepSpy).toHaveBeenCalledWith('error');
    expect(component.stationAlert()?.type).toBe('error');
    expect(component.stationAlert()?.message).toContain('not completed the Spin the Wheel');
    expect(component.releaseConfirmRow()).toBeNull();
  });

  it('verifies and auto-releases prize when scanned inside confirmation dialog', async () => {
    const beepSpy = vi.spyOn(scannerService, 'playBeep').mockImplementation(() => {});
    const confirmSpy = vi.spyOn(component, 'confirmPrizeRelease').mockResolvedValue(undefined);

    const row: ParticipantListRow = {
      id: 42,
      participant_code: '68UU3F',
      created_at: '',
      registered_event_day_id: null,
      completed: 10,
      total: 10,
      wheel_spun: true,
      spin_prize: '500 Cash Prize',
      prize_name: '500 Cash Prize',
      verification_status: 'UNCLAIMED',
      release_status: 'PENDING',
    };

    const mockVerifyResponse = {
      ok: true,
      json: async () => ({
        verified: true,
        already_verified: false,
        already_released: false,
        release_status: 'PENDING',
        participant_id: 42,
        participant_code: '68UU3F',
        prize_name: '500 Cash Prize',
        verification_status: 'CLAIMED',
      }),
    };

    vi.spyOn(globalThis, 'fetch').mockResolvedValue(mockVerifyResponse as any);

    await component.onModalPrizeScan('68UU3F', row);

    expect(beepSpy).toHaveBeenCalledWith('success');
    expect(component.releaseClaimVerified()).toBe(true);
    expect(row.verification_status).toBe('CLAIMED');
    expect(confirmSpy).toHaveBeenCalledOnce();
  });
});

