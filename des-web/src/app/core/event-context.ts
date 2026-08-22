import { Injectable } from '@angular/core';
import { environment } from '../../environments/environment';

/**
 * Single source of truth for "which event is this app currently running for" (see req #41).
 * Replaces every hardcoded `event_id: 1` / `event_id=1` that used to be scattered across
 * components. Resolves the backend's active event once, caches it, and every caller awaits the
 * same in-flight request instead of firing duplicate lookups.
 */
@Injectable({ providedIn: 'root' })
export class EventContextService {
  private cachedEventId: number | null = null;
  private pending: Promise<number> | null = null;

  async getActiveEventId(): Promise<number> {
    if (this.cachedEventId !== null) {
      return this.cachedEventId;
    }

    if (!this.pending) {
      this.pending = fetch(`${environment.apiBaseUrl}/event/settings`)
        .then((res) => (res.ok ? res.json() : null))
        .then((data) => {
          this.cachedEventId = data?.id ?? 1;
          return this.cachedEventId as number;
        })
        .catch(() => {
          this.cachedEventId = 1;
          return 1;
        })
        .finally(() => {
          this.pending = null;
        });
    }

    return this.pending;
  }

  /** Clears the cache (e.g. after an admin switches/activates a different event). */
  reset(): void {
    this.cachedEventId = null;
  }
}
