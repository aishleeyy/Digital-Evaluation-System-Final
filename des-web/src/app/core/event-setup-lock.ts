import { Injectable, signal } from '@angular/core';
import { environment } from '../../environments/environment';

@Injectable({ providedIn: 'root' })
export class EventSetupLock {
  readonly locked = signal(true);
  async refresh(): Promise<void> {
    try {
      const response = await fetch(`${environment.apiBaseUrl}/event/settings`, { headers: { Accept: 'application/json' } });
      if (!response.ok) throw new Error('Unable to check event setup');
      const data = await response.json();
      this.locked.set(Boolean(data.setup_locked));
    } catch { this.locked.set(true); }
  }
}
