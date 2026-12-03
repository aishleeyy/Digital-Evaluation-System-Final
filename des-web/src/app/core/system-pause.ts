import { signal } from '@angular/core';
import { environment } from '../../environments/environment';

export type SystemPauseReason = 'stopped' | 'not_live';

export interface SystemPause {
  reason: SystemPauseReason;
  message: string;
}

export const SYSTEM_RESUMED_EVENT = 'system-resumed';

const PAUSE_ERRORS: Record<string, SystemPauseReason> = {
  SYSTEM_STOPPED: 'stopped',
  SYSTEM_NOT_LIVE: 'not_live',
};

const RESUME_CHECK_MS = 15000;

/** Set while participant operations are blocked by the admin; read by the paused overlay. */
export const systemPause = signal<SystemPause | null>(null);

let resumeTimer: ReturnType<typeof setInterval> | null = null;

/** fetch() for participant API calls: also detects an admin stop so every page reacts the same way. */
export async function participantFetch(input: RequestInfo | URL, init?: RequestInit): Promise<Response> {
  const response = await fetch(input, init);
  if (response.status === 403) {
    const data = await response.clone().json().catch(() => null);
    const reason = PAUSE_ERRORS[data?.error];
    if (reason) markPaused(reason, data?.message);
  } else if (response.ok && systemPause()) {
    markResumed();
  }
  return response;
}

/** Feed a /event/availability result; only an admin stop counts as an interruption. */
export function applyAvailability(availability: { reason?: string; message?: string | null } | null): void {
  if (availability?.reason === 'system_stopped') {
    markPaused('stopped', availability.message ?? undefined);
  } else if (availability && systemPause()) {
    markResumed();
  }
}

export async function checkSystemResumed(): Promise<boolean> {
  try {
    const response = await fetch(`${environment.apiBaseUrl}/event/availability`, { headers: { Accept: 'application/json' } });
    if (!response.ok) return false;
    const data = await response.json();
    if (data.system_status === 'STOPPED' || data.reason === 'system_stopped' || data.reason === 'system_not_live') return false;
    markResumed();
    return true;
  } catch {
    return false;
  }
}

function markPaused(reason: SystemPauseReason, message?: string): void {
  systemPause.set({
    reason,
    message: message || (reason === 'stopped'
      ? 'The event team has temporarily paused participant operations.'
      : 'The event is not live yet.'),
  });
  if (resumeTimer === null) {
    resumeTimer = setInterval(() => { if (!document.hidden) void checkSystemResumed(); }, RESUME_CHECK_MS);
  }
}

function markResumed(): void {
  if (resumeTimer !== null) {
    clearInterval(resumeTimer);
    resumeTimer = null;
  }
  if (!systemPause()) return;
  systemPause.set(null);
  window.dispatchEvent(new Event(SYSTEM_RESUMED_EVENT));
}
