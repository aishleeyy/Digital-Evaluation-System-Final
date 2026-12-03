import { CommonModule } from '@angular/common';
import { Component, OnInit, computed, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { environment } from '../../../environments/environment';

const API_BASE = environment.apiBaseUrl;

export interface ArchiveSummary {
  id: number;
  source_table: string;
  type_label: string;
  source_id: string | null;
  label: string;
  reason: string;
  reason_label: string;
  batch_id: string | null;
  archived_at: string;
  archived_by: string | null;
  restored_at: string | null;
  restored_by: string | null;
  can_restore: boolean;
  record_data?: Record<string, unknown>;
}

export interface ArchiveBatch {
  batch_id: string;
  archived_at: string;
  archived_by: string | null;
  restored_at: string | null;
  restored_by: string | null;
  counts: Record<string, number>;
  total: number;
}

interface TypeOption { value: string; label: string; }

const BATCH_COUNT_LABELS: Record<string, string> = {
  participants: 'participants',
  bingo_card_booths: 'booth visits',
  evaluations: 'evaluations',
  manual_cards: 'manual cards',
  prize_releases: 'prize releases',
  event_days: 'Event Days',
};

@Component({
  selector: 'app-admin-archives',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './archives.html',
  styleUrls: ['./archives.scss'],
})
export class Archives implements OnInit {
  readonly records = signal<ArchiveSummary[]>([]);
  readonly batches = signal<ArchiveBatch[]>([]);
  readonly types = signal<TypeOption[]>([]);
  readonly loading = signal(true);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly page = signal(1);
  readonly lastPage = signal(1);
  readonly total = signal(0);
  readonly detail = signal<ArchiveSummary | null>(null);
  readonly restoreBatchTarget = signal<ArchiveBatch | null>(null);
  readonly busy = signal(false);
  readonly modalError = signal<string | null>(null);
  readonly detailEntries = computed(() => {
    const detail = this.detail();
    if (!detail) return [];
    return this.humanizeRecordData(detail);
  });

  typeFilter = '';
  batchFilter = '';
  search = '';
  batchPassword = '';

  ngOnInit(): void {
    void this.refresh();
  }

  async refresh(): Promise<void> {
    this.loading.set(true);
    this.error.set(null);
    try {
      await Promise.all([this.loadBatches(), this.loadRecords()]);
    } catch (error) {
      this.error.set(error instanceof Error ? error.message : 'Unable to load archived records.');
    } finally {
      this.loading.set(false);
    }
  }

  async applyFilters(): Promise<void> {
    this.page.set(1);
    await this.refreshRecords();
  }

  async goToPage(page: number): Promise<void> {
    if (page < 1 || page > this.lastPage()) return;
    this.page.set(page);
    await this.refreshRecords();
  }

  async showBatchRecords(batch: ArchiveBatch): Promise<void> {
    this.batchFilter = batch.batch_id;
    this.typeFilter = '';
    await this.applyFilters();
  }

  async clearBatchFilter(): Promise<void> {
    this.batchFilter = '';
    await this.applyFilters();
  }

  batchHighlights(batch: ArchiveBatch): string {
    const parts = Object.entries(BATCH_COUNT_LABELS)
      .filter(([table]) => (batch.counts[table] ?? 0) > 0)
      .map(([table, label]) => `${batch.counts[table]} ${label}`);
    return parts.length ? parts.join(' · ') : `${batch.total} records`;
  }

  async openDetail(record: ArchiveSummary): Promise<void> {
    this.modalError.set(null);
    try {
      const response = await fetch(`${API_BASE}/admin/archives/${record.id}`, { headers: this.headers() });
      const data = await response.json();
      if (!response.ok) throw new Error(data.message || 'Unable to load this archived record.');
      this.detail.set(data);
    } catch (error) {
      this.error.set(error instanceof Error ? error.message : 'Unable to load this archived record.');
    }
  }

  closeDetail(): void {
    if (!this.busy()) this.detail.set(null);
  }

  async restoreRecord(record: ArchiveSummary): Promise<void> {
    if (this.busy() || !record.can_restore) return;
    if (!window.confirm(`Restore ${record.type_label.toLowerCase()} "${record.label}" to the active view?`)) return;
    this.busy.set(true);
    this.error.set(null);
    this.notice.set(null);
    try {
      const response = await fetch(`${API_BASE}/admin/archives/${record.id}/restore`, { method: 'POST', headers: this.headers() });
      const data = await response.json();
      if (!response.ok) throw new Error(this.messageFrom(data, 'Unable to restore this record.'));
      this.detail.set(null);
      this.notice.set(data.message || 'Record restored.');
      await this.refreshRecords();
    } catch (error) {
      this.error.set(error instanceof Error ? error.message : 'Unable to restore this record.');
    } finally {
      this.busy.set(false);
    }
  }

  openRestoreBatch(batch: ArchiveBatch): void {
    this.batchPassword = '';
    this.modalError.set(null);
    this.restoreBatchTarget.set(batch);
  }

  closeRestoreBatch(): void {
    if (this.busy()) return;
    this.restoreBatchTarget.set(null);
    this.batchPassword = '';
  }

  async confirmRestoreBatch(): Promise<void> {
    const batch = this.restoreBatchTarget();
    if (!batch || this.busy() || !this.batchPassword.trim()) return;
    this.busy.set(true);
    this.modalError.set(null);
    try {
      const response = await fetch(`${API_BASE}/admin/archives/batches/${batch.batch_id}/restore`, {
        method: 'POST',
        headers: this.headers(true),
        body: JSON.stringify({ password: this.batchPassword }),
      });
      const data = await response.json();
      if (!response.ok) throw new Error(this.messageFrom(data, 'Unable to restore this archive.'));
      this.restoreBatchTarget.set(null);
      this.batchPassword = '';
      this.batchFilter = batch.batch_id;
      this.typeFilter = '';
      this.page.set(1);
      this.notice.set(data.message || 'Archive restored.');
      window.dispatchEvent(new Event('system-status-changed'));
      await this.refresh();
    } catch (error) {
      this.modalError.set(error instanceof Error ? error.message : 'Unable to restore this archive.');
    } finally {
      this.busy.set(false);
    }
  }

  private async refreshRecords(): Promise<void> {
    this.error.set(null);
    try {
      await this.loadRecords();
    } catch (error) {
      this.error.set(error instanceof Error ? error.message : 'Unable to load archived records.');
    }
  }

  private async loadRecords(): Promise<void> {
    const params = new URLSearchParams({ page: String(this.page()) });
    if (this.typeFilter) params.set('source_table', this.typeFilter);
    if (this.batchFilter) params.set('batch_id', this.batchFilter);
    if (this.search.trim()) params.set('search', this.search.trim());
    const response = await fetch(`${API_BASE}/admin/archives?${params}`, { headers: this.headers() });
    const data = await response.json();
    if (!response.ok) throw new Error(data.message || 'Unable to load archived records.');
    this.records.set(data.data ?? []);
    this.types.set(data.types ?? []);
    this.lastPage.set(data.last_page ?? 1);
    this.total.set(data.total ?? 0);
  }

  private async loadBatches(): Promise<void> {
    const response = await fetch(`${API_BASE}/admin/archives/batches`, { headers: this.headers() });
    const data = await response.json();
    if (!response.ok) throw new Error(data.message || 'Unable to load archive batches.');
    this.batches.set(data);
  }

  private messageFrom(data: any, fallback: string): string {
    return data?.errors ? Object.values(data.errors).flat().join(' ') : data?.message || fallback;
  }

  private humanizeRecordData(detail: ArchiveSummary): Array<{ key: string; value: string }> {
    const raw = detail.record_data ?? {};
    const table = detail.source_table;
    const entries: Array<{ key: string; value: string }> = [];

    if (table === 'activity_logs') {
      entries.push({ key: 'Activity', value: detail.label || 'System Operation' });
      if (raw['actor_label']) {
        entries.push({ key: 'Performed By', value: String(raw['actor_label']) });
      }
      if (raw['created_at']) {
        entries.push({ key: 'Date & Time', value: String(raw['created_at']) });
      }

      let afterObj: any = null;
      if (raw['after']) {
        try {
          afterObj = typeof raw['after'] === 'string' ? JSON.parse(raw['after']) : raw['after'];
        } catch {}
      }

      const outcome = String(raw['action'] ?? '').includes('rejected') || (afterObj && afterObj.status === 'Failed')
        ? 'Rejected / Blocked'
        : 'Completed Successfully';
      entries.push({ key: 'Status', value: outcome });

      if (afterObj?.description) {
        entries.push({ key: 'Details', value: afterObj.description });
      }

      return entries;
    }

    if (table === 'participants') {
      if (raw['name']) entries.push({ key: 'Full Name', value: String(raw['name']) });
      if (raw['participant_code']) entries.push({ key: 'Participant Code', value: String(raw['participant_code']) });
      if (raw['contact_number'] || raw['phone']) entries.push({ key: 'Contact Number', value: String(raw['contact_number'] || raw['phone']) });
      if (raw['organization'] || raw['school']) entries.push({ key: 'Affiliation', value: String(raw['organization'] || raw['school']) });
      if (raw['registered_at'] || raw['created_at']) entries.push({ key: 'Registered At', value: String(raw['registered_at'] || raw['created_at']) });
      return entries;
    }

    if (table === 'prizes') {
      if (raw['name']) entries.push({ key: 'Prize Name', value: String(raw['name']) });
      if (raw['category']) entries.push({ key: 'Category', value: String(raw['category']) });
      if (raw['current_inventory'] !== undefined) entries.push({ key: 'Remaining Stock', value: String(raw['current_inventory']) });
      if (raw['initial_inventory'] !== undefined) entries.push({ key: 'Total Configured Stock', value: String(raw['initial_inventory']) });
      return entries;
    }

    if (table === 'event_days') {
      if (raw['day_number']) entries.push({ key: 'Event Day', value: `Day ${raw['day_number']}` });
      if (raw['event_date']) entries.push({ key: 'Date', value: String(raw['event_date']) });
      if (raw['is_active'] !== undefined) entries.push({ key: 'Status', value: raw['is_active'] ? 'Active Day' : 'Inactive' });
      return entries;
    }

    if (table === 'prize_releases') {
      if (raw['prize_name']) entries.push({ key: 'Prize Awarded', value: String(raw['prize_name']) });
      if (raw['participant_name']) entries.push({ key: 'Awarded To', value: String(raw['participant_name']) });
      if (raw['created_at']) entries.push({ key: 'Released At', value: String(raw['created_at']) });
      return entries;
    }

    const hiddenKeys = new Set(['event_id', 'subject_id', 'subject_type', 'session_token', 'password', 'token', 'before']);
    const friendlyLabels: Record<string, string> = {
      id: 'Record ID',
      created_at: 'Created Date',
      updated_at: 'Last Modified',
      actor_label: 'Performed By',
      action: 'Action',
      booth_name: 'Booth Name',
      zone: 'Zone',
      question: 'Question',
      card_number: 'Card Number',
      status: 'Status',
    };

    for (const [key, value] of Object.entries(raw)) {
      if (hiddenKeys.has(key)) continue;
      if (key === 'after' && (value === null || value === undefined || value === '')) continue;

      let displayVal = '—';
      if (value !== null && value !== undefined && value !== '') {
        if (typeof value === 'object') {
          displayVal = JSON.stringify(value);
        } else {
          displayVal = String(value);
        }
      }

      const label = friendlyLabels[key] || key.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
      entries.push({ key: label, value: displayVal });
    }

    return entries;
  }

  private headers(json = false): Record<string, string> {
    const headers: Record<string, string> = {
      Accept: 'application/json',
      Authorization: `Bearer ${localStorage.getItem('admin_token') ?? ''}`,
    };
    if (json) headers['Content-Type'] = 'application/json';
    return headers;
  }
}
