import { ActivatedRoute, Router } from '@angular/router';
import { vi } from 'vitest';
import { Spin } from './spin';

describe('Spin inventory snapshot', () => {
  afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
  });

  it('animates using the draw layout even when the inventory layout has changed', async () => {
    vi.useFakeTimers();
    const component = new Spin({} as ActivatedRoute, {} as Router);
    component.code.set('TEST');
    component.eligible.set(true);
    component.wheelChoices.set([{ slot: 1, label: 'Sold out gift' }, { slot: 2, label: 'Thank You' }]);
    const fetchMock = vi.fn()
      .mockResolvedValueOnce({ ok: true, json: async () => ({
        success: true, winning_slot: 1, choice_count: 1, reveal_after_ms: 4200,
        wheel_choices: [{ slot: 1, label: 'Last remaining gift' }],
      }) })
      .mockResolvedValueOnce({ ok: true, json: async () => ({
        wheel_spun: true, result_revealed: true, wheel_choices: [],
        result: { won_prize: true, prize_name: 'Last remaining gift', message: 'Congratulations!' },
      }) });
    vi.stubGlobal('fetch', fetchMock);
    const spin = component.spin();
    await vi.advanceTimersByTimeAsync(0);
    expect(component.wheelChoices()).toEqual([{ slot: 1, label: 'Last remaining gift' }]);
    expect(component.rotation() % 360).toBe(180);
    expect(fetchMock).toHaveBeenCalledTimes(1);
    await vi.advanceTimersByTimeAsync(4200);
    await spin;
    expect(component.result()?.prize_name).toBe('Last remaining gift');
    expect(component.wheelSpun()).toBe(true);
    expect(fetchMock).toHaveBeenCalledTimes(2);
    component.ngOnDestroy();
  });
});
