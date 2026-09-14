import { startVisibilityPoller } from './visibility-poller';
import { vi } from 'vitest';

describe('visibility poller', () => {
  beforeEach(() => { vi.useFakeTimers(); vi.spyOn(Math, 'random').mockReturnValue(0); Object.defineProperty(document, 'hidden', { configurable: true, value: false }); });
  afterEach(() => { vi.useRealTimers(); vi.restoreAllMocks(); Object.defineProperty(document, 'hidden', { configurable: true, value: false }); });

  it('waits for slow requests before scheduling another cycle', async () => {
    let finish!: () => void;
    const task = vi.fn(() => new Promise<void>(resolve => { finish = resolve; }));
    const stop = startVisibilityPoller(task, 1000);
    await vi.advanceTimersByTimeAsync(5000);
    expect(task).toHaveBeenCalledTimes(1);
    finish();
    await vi.advanceTimersByTimeAsync(1000);
    expect(task).toHaveBeenCalledTimes(2);
    stop(); finish();
    await vi.advanceTimersByTimeAsync(5000);
    expect(task).toHaveBeenCalledTimes(2);
  });

  it('pauses hidden tabs, resumes on visibility and stops cleanly', async () => {
    const task = vi.fn(async () => {});
    const stop = startVisibilityPoller(task, 1000);
    Object.defineProperty(document, 'hidden', { configurable: true, value: true });
    document.dispatchEvent(new Event('visibilitychange'));
    await vi.advanceTimersByTimeAsync(10000);
    expect(task).not.toHaveBeenCalled();
    Object.defineProperty(document, 'hidden', { configurable: true, value: false });
    document.dispatchEvent(new Event('visibilitychange'));
    await vi.advanceTimersByTimeAsync(1);
    expect(task).toHaveBeenCalledTimes(1);
    stop();
    await vi.advanceTimersByTimeAsync(5000);
    expect(task).toHaveBeenCalledTimes(1);
  });
});
