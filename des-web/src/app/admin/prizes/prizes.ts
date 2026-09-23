import { CommonModule } from '@angular/common';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { environment } from '../../../environments/environment';
import { EventContextService } from '../../core/event-context';
import { EventSetupLock } from '../../core/event-setup-lock';

const API_BASE = environment.apiBaseUrl;
type PrizeType = 'actual' | 'thank_you';
interface PrizeForm {
  name: string;
  description: string;
  type: PrizeType;
  initial_inventory: number;
  current_inventory: number;
  is_active: boolean;
  sort_order: number;
}
interface PrizeRow extends Omit<PrizeForm, 'description'> {
  id: number;
  event_id: number;
  description: string | null;
  probability_percent: number;
  available: boolean;
  claimed: number;
}

@Component({
  selector: 'app-admin-prizes', standalone: true, imports: [CommonModule, FormsModule],
  templateUrl: './prizes.html', styleUrls: ['./prizes.scss'],
})
export class Prizes implements OnInit {
  readonly setupLock = inject(EventSetupLock);
  private readonly eventContext = inject(EventContextService);
  prizes = signal<PrizeRow[]>([]);
  eventId = signal(0);
  loading = signal(true);
  saving = signal(false);
  editingId = signal<number | null>(null);
  prizeModalOpen = signal(false);
  error = signal<string | null>(null);
  success = signal<string | null>(null);
  form: PrizeForm = this.emptyForm();

  ngOnInit(): void { void this.bootstrap(); }
  private async bootstrap(): Promise<void> {
    try {
      await this.setupLock.refresh();
      this.eventId.set(await this.eventContext.getActiveEventId());
      await this.load();
    } catch (error) { this.error.set(error instanceof Error ? error.message : 'Unable to load prizes.'); }
    finally { this.loading.set(false); }
  }
  private headers(): Record<string, string> {
    const token = localStorage.getItem('admin_token') || localStorage.getItem('des_admin_token') || '';
    return { Accept: 'application/json', 'Content-Type': 'application/json', Authorization: `Bearer ${token}` };
  }
  async load(): Promise<void> {
    const response = await fetch(`${API_BASE}/admin/prizes?event_id=${this.eventId()}`, { headers: this.headers() });
    const data = await response.json();
    if (!response.ok) throw new Error(data.message || 'Unable to load prizes.');
    this.prizes.set(data);
  }
  edit(prize: PrizeRow): void {
    if (this.setupLock.locked()) return;
    this.error.set(null); this.success.set(null); this.editingId.set(prize.id);
    this.form = {
      name: prize.name, description: prize.description || '', type: prize.type,
      initial_inventory: prize.initial_inventory, current_inventory: prize.current_inventory,
      is_active: prize.is_active, sort_order: prize.sort_order,
    };
    this.prizeModalOpen.set(true);
  }
  openAddPrize(): void {
    if (this.setupLock.locked()) return;
    this.reset(); this.success.set(null); this.prizeModalOpen.set(true);
  }
  reset(): void {
    this.editingId.set(null); this.error.set(null);
    this.form = this.emptyForm(); this.prizeModalOpen.set(false);
  }
  setInitialQuantity(value: number): void {
    this.form.initial_inventory = value;
    if (this.editingId() === null) this.form.current_inventory = value;
  }
  previewChance(): number {
    if (!this.form.is_active || this.form.current_inventory <= 0) return 0;
    const others = this.prizes().filter(p => p.id !== this.editingId() && p.available)
      .reduce((total, p) => total + p.current_inventory, 0);
    return 100 * this.form.current_inventory / (others + this.form.current_inventory);
  }
  async save(): Promise<void> {
    if (this.setupLock.locked() || this.saving()) return;
    this.error.set(null); this.success.set(null);
    const initial = Number(this.form.initial_inventory);
    const remaining = Number(this.form.current_inventory);
    if (!this.form.name.trim()) { this.error.set('Prize name is required.'); return; }
    if (!Number.isInteger(initial) || !Number.isInteger(remaining) || initial < 0 || remaining < 0 || remaining > initial) {
      this.error.set('Use whole quantities. Remaining stock must be between zero and the initial quantity.'); return;
    }
    this.saving.set(true);
    const id = this.editingId();
    try {
      const response = await fetch(`${API_BASE}/admin/prizes${id === null ? '' : `/${id}`}`, {
        method: id === null ? 'POST' : 'PUT', headers: this.headers(),
        body: JSON.stringify({ ...this.form, name: this.form.name.trim(), description: this.form.description.trim() || null,
          initial_inventory: initial, current_inventory: remaining, event_id: this.eventId(), is_unlimited: false }),
      });
      const data = await response.json();
      if (!response.ok) {
        if (data.error === 'EVENT_SETUP_LOCKED') await this.setupLock.refresh();
        throw new Error(data.errors ? Object.values(data.errors).flat().join(' ') : data.message || 'Unable to save prize.');
      }
      this.reset(); await this.load(); this.success.set(id === null ? 'Prize added.' : 'Prize updated.');
    } catch (error) { this.error.set(error instanceof Error ? error.message : 'Unable to save prize.'); }
    finally { this.saving.set(false); }
  }
  async remove(prize: PrizeRow): Promise<void> {
    if (this.setupLock.locked() || this.saving() || !window.confirm(`Remove "${prize.name}"? Existing spin history will be preserved.`)) return;
    this.saving.set(true); this.error.set(null); this.success.set(null);
    try {
      const response = await fetch(`${API_BASE}/admin/prizes/${prize.id}`, { method: 'DELETE', headers: this.headers() });
      const data = await response.json();
      if (!response.ok) {
        if (data.error === 'EVENT_SETUP_LOCKED') await this.setupLock.refresh();
        throw new Error(data.message || 'Unable to remove prize.');
      }
      await this.load(); this.success.set(data.message || 'Prize removed.');
    } catch (error) { this.error.set(error instanceof Error ? error.message : 'Unable to remove prize.'); }
    finally { this.saving.set(false); }
  }
  private emptyForm(): PrizeForm {
    return { name: '', description: '', type: 'actual', initial_inventory: 1, current_inventory: 1, is_active: true, sort_order: this.prizes().length + 1 };
  }
}
