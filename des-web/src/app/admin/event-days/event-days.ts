import { inject } from '@angular/core';
import { EventSetupLock } from '../../core/event-setup-lock';
import { CommonModule } from '@angular/common';
import { Component, OnInit, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { EventContextService } from '../../core/event-context';
import { environment } from '../../../environments/environment';

const API_BASE = environment.apiBaseUrl;

interface EventDayRow {
  id: number;
  event_id: number;
  day_number: number;
  event_date: string;
  status: 'UPCOMING' | 'OPEN' | 'CLOSED' | 'ARCHIVED';
  opened_at: string | null;
  closed_at: string | null;
  archived_at: string | null;
  archive_batch_id: string | null;
}

@Component({
  selector: 'app-admin-event-days',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './event-days.html',
  styleUrls: ['./event-days.scss']
})
export class EventDays implements OnInit {
  readonly setupLock = inject(EventSetupLock);
  readonly days = signal<EventDayRow[]>([]);
  readonly loading = signal(true);
  readonly busy = signal(false);
  readonly errorMessage = signal('');
  readonly noticeMessage = signal('');
  readonly reopenTarget = signal<EventDayRow | null>(null);
  readonly deleteTarget = signal<EventDayRow | null>(null);
  readonly actionError = signal('');
  readonly openActionsMenuId = signal<number | null>(null);
  reopenPassword = '';

  constructor(private readonly eventContext: EventContextService) {}

  ngOnInit(): void {
    void this.setupLock.refresh();
    void this.load();
  }

  async load(): Promise<void> {
    this.loading.set(true);
    this.errorMessage.set('');

    try {
      const eventId = await this.eventContext.getActiveEventId();
      const response = await fetch(
        `${API_BASE}/admin/event-days?event_id=${eventId}`,
        { headers: this.headers() }
      );

      if (!response.ok) {
        this.days.set([]);
        this.errorMessage.set(
          await this.readError(response, 'Failed to load Event Days.')
        );
        return;
      }

      const rows = await response.json();
      this.days.set(Array.isArray(rows) ? rows : []);
    } catch (error) {
      console.error('Failed to load Event Days:', error);
      this.days.set([]);
      this.errorMessage.set('Network error while loading Event Days.');
    } finally {
      this.loading.set(false);
    }
  }

  requestReopen(day: EventDayRow): void {
    if (!this.canReopenDay(day)) return;
    this.openActionsMenuId.set(null);
    this.reopenPassword = '';
    this.actionError.set('');
    this.reopenTarget.set(day);
  }

  canReopenDay(day: EventDayRow): boolean {
    const todayInManila = new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit'
    }).format(new Date());
    return day.status === 'ARCHIVED' && day.event_date >= todayInManila && !this.setupLock.locked();
  }

  cancelReopen(): void {
    if (this.busy()) return;
    this.reopenTarget.set(null);
    this.reopenPassword = '';
    this.actionError.set('');
  }

  async confirmReopen(): Promise<void> {
    const day = this.reopenTarget();

    if (!day || this.busy()) return;

    if (!this.reopenPassword.trim()) {
      this.actionError.set('Enter your admin password to reopen this Event Day.');
      return;
    }

    this.busy.set(true);
    this.actionError.set('');

    try {
      const response = await fetch(
        `${API_BASE}/admin/event-days/${day.id}/reopen`,
        {
          method: 'POST',
          headers: this.headers(true),
          body: JSON.stringify({ password: this.reopenPassword })
        }
      );

      if (!response.ok) {
        this.actionError.set(
          await this.readError(response, 'Failed to reopen this Event Day.')
        );
        return;
      }

      this.reopenTarget.set(null);
      this.reopenPassword = '';
      await this.load();
      window.dispatchEvent(new Event('system-status-changed'));
    } catch (error) {
      console.error('Failed to reopen Event Day:', error);
      this.actionError.set('Network error while reopening this Event Day.');
    } finally {
      this.busy.set(false);
    }
  }

  requestDelete(day: EventDayRow): void {
    if (this.setupLock.locked()) return;
    this.openActionsMenuId.set(null);
    this.actionError.set('');
    this.deleteTarget.set(day);
  }

  toggleActionsMenu(dayId: number): void {
    this.openActionsMenuId.update(current => current === dayId ? null : dayId);
  }

  formatEventDate(value: string): string {
    const parts = value.split('-').map(Number);

    if (parts.length !== 3 || parts.some(part => !Number.isInteger(part))) {
      return value;
    }

    // Never pass bare YYYY-MM-DD to Date: browsers parse that as UTC
    // midnight. An explicit Manila midday keeps this calendar date stable.
    const date = new Date(`${value}T12:00:00+08:00`);

    return new Intl.DateTimeFormat('en-PH', {
      dateStyle: 'full',
      timeZone: 'Asia/Manila'
    }).format(date);
  }

  cancelDelete(): void {
    if (this.busy()) return;
    this.deleteTarget.set(null);
    this.actionError.set('');
  }

  async confirmDelete(): Promise<void> {
    const day = this.deleteTarget();

    if (!day || this.busy()) return;

    this.busy.set(true);
    this.actionError.set('');

    try {
      const response = await fetch(
        `${API_BASE}/admin/event-days/${day.id}`,
        {
          method: 'DELETE',
          headers: this.headers()
        }
      );

      if (!response.ok) {
        this.actionError.set(
          await this.readError(response, 'Failed to delete this Event Day.')
        );
        return;
      }

      this.deleteTarget.set(null);
      this.noticeMessage.set(`Day ${day.day_number} was deleted. Its unused prize setup was preserved in the system archive.`);
      await this.load();
    } catch (error) {
      console.error('Failed to delete Event Day:', error);
      this.actionError.set('Network error while deleting this Event Day.');
    } finally {
      this.busy.set(false);
    }
  }

  private headers(json = false): HeadersInit {
    const headers: Record<string, string> = {
      Authorization: `Bearer ${localStorage.getItem('admin_token') ?? ''}`,
      Accept: 'application/json'
    };

    if (json) headers['Content-Type'] = 'application/json';
    return headers;
  }

  private async readError(response: Response, fallback: string): Promise<string> {
    try {
      const body = await response.json();
      return this.readErrorFromBody(body, fallback);
    } catch {
      return fallback;
    }
  }

  private readErrorFromBody(body: any, fallback: string): string {
    const validationErrors = body?.errors ?? {};
    const firstError = Object.values(validationErrors)
      .flat()
      .find(value => typeof value === 'string');
    return typeof firstError === 'string' ? firstError : body?.message ?? fallback;
  }
}
