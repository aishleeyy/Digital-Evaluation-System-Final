import { TestBed } from '@angular/core/testing';
import { vi } from 'vitest';
import { Participants } from './participants';

describe('Participant QR lookup', () => {
  it('looks up the code without sending a prize verification request', async () => {
    TestBed.configureTestingModule({ imports: [Participants] });
    const component = TestBed.createComponent(Participants).componentInstance;
    const stop = vi.spyOn(component as any, 'stopPrizeClaimCamera').mockResolvedValue(undefined);
    const lookup = vi.spyOn(component, 'checkParticipant').mockResolvedValue(undefined);
    const close = vi.spyOn(component, 'closePrizeClaimScanner').mockResolvedValue(undefined);
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockRejectedValue(new Error('Unexpected network request'));
    await (component as any).verifyPrizeQr('RSTW-PARTICIPANT:ABC123');
    expect(component.lookupCode()).toBe('ABC123');
    expect(lookup).toHaveBeenCalledOnce();
    expect(stop).toHaveBeenCalledOnce();
    expect(close).toHaveBeenCalledOnce();
    expect(fetchMock).not.toHaveBeenCalled();
    expect(component.prizeScannerBusy()).toBe(false);
    vi.restoreAllMocks();
  });
});
