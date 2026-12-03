import { CommonModule } from '@angular/common';
import { Component, OnInit, OnDestroy, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { environment } from '../../../environments/environment';
import { EventContextService } from '../../core/event-context';
import { EventSetupLock } from '../../core/event-setup-lock';
import { AuthorizationScanner } from '../authorization-scanner/authorization-scanner';
import { AdminAuthorizationService } from '../../core/admin-authorization.service';

const API_BASE = environment.apiBaseUrl;
type PrizeType = 'actual' | 'thank_you';
interface PrizeForm {
  event_day_id: number | null;
  name: string;
  description: string;
  type: PrizeType;
  initial_inventory: number;
  current_inventory: number;
  probability_weight: number;
  value_tier: string;
  is_active: boolean;
}
interface PrizeRow extends Omit<PrizeForm, 'description'> {
  id: number;
  event_id: number;
  description: string | null;
  probability_percent: number;
  available: boolean;
  claimed: number;
}
interface DayOption { id: number; day_number: number; event_date: string; status: string; archived_at?: string | null; }
interface PrizeWinner {
  id: number;
  participant_code: string;
  participant_name: string | null;
  prize_name: string;
  event_day: string;
  won_at: string | null;
  claim_status: string;
}

@Component({
  selector: 'app-admin-prizes', standalone: true, imports: [CommonModule, FormsModule, AuthorizationScanner],
  templateUrl: './prizes.html', styleUrls: ['./prizes.scss'],
})
export class Prizes implements OnInit, OnDestroy {
  readonly setupLock = inject(EventSetupLock);
  private readonly authorization = inject(AdminAuthorizationService);
  private readonly eventContext = inject(EventContextService);
  prizes = signal<PrizeRow[]>([]);
  winners = signal<PrizeWinner[]>([]);
  eventId = signal(0);
  days = signal<DayOption[]>([]);
  selectedDayId = signal(0);
  showPastDays = signal(false);
  readonly activeDays = computed(() => this.days().filter(day => day.status !== 'ARCHIVED'));
  readonly archivedDays = computed(() => this.days().filter(day => day.status === 'ARCHIVED'));
  /** Past days stay in the database for reports; they are only hidden from this picker. */
  readonly visibleDays = computed(() => {
    const active = this.activeDays();
    if (this.showPastDays()) return active;
    return active.filter(day => day.event_date >= this.todayInManila() || day.id === this.selectedDayId());
  });
  readonly pastDayCount = computed(() => this.activeDays().filter(day => day.event_date < this.todayInManila()).length);
  archiveDayPrizesModalOpen = signal(false);
  dayPickerOpen = signal(false);
  openDayActionsId = signal<number | null>(null);
  deleteDayTarget = signal<DayOption | null>(null);
  deletingDay = signal(false);
  deleteDayError = signal<string | null>(null);
  archiveDayTarget = signal<DayOption | null>(null);
  archivingDay = signal(false);
  archiveDayError = signal<string | null>(null);
  restoringDayId = signal<number | null>(null);
  loading = signal(true);
  winnersLoading = signal(true);
  winnersError = signal<string | null>(null);
  saving = signal(false);
  editingId = signal<number | null>(null);
  private editingStockBaseline: number | null = null;
  prizeModalOpen = signal(false);
  addDayOpen = signal(false);
  addDayScannerOpen = signal(false);
  addDaySaving = signal(false);
  addDayError = signal<string | null>(null);
  addDayDate = '';
  error = signal<string | null>(null);
  success = signal<string | null>(null);
  form: PrizeForm = this.emptyForm();
  selectedDayReadOnly(): boolean {
    const day = this.selectedDay();
    return !day || day.status === 'ARCHIVED' || day.event_date < this.todayInManila();
  }
  selectedDayNumber(): number | null { return this.days().find(day => day.id === this.selectedDayId())?.day_number ?? null; }
  selectedDay(): DayOption | null { return this.days().find(day => day.id === this.selectedDayId()) ?? null; }

  readonly tiers = ['Grand Prize', 'High Value', 'Medium Value', 'Low Value', 'Consolation', 'No Prize'];
  private inventoryRefresh?: ReturnType<typeof setInterval>;
  ngOnInit(): void {
    void this.bootstrap();
    this.inventoryRefresh = setInterval(() => {
      if (!this.saving() && !document.hidden) void this.load().catch(() => {});
    }, 5000);
  }
  ngOnDestroy(): void { if (this.inventoryRefresh) clearInterval(this.inventoryRefresh); }
  private async bootstrap(): Promise<void> {
    try {
      await this.setupLock.refresh();
      const selectedEventId = await this.eventContext.getActiveEventId();
      this.eventId.set(selectedEventId);
      await this.loadDays();
      await Promise.all([this.load(), this.loadWinners()]);
    } catch (error) { this.error.set(error instanceof Error ? error.message : 'Unable to load prizes.'); }
    finally { this.loading.set(false); }
  }
  private headers(): Record<string, string> {
    const token = localStorage.getItem('admin_token') || localStorage.getItem('des_admin_token') || '';
    return { Accept: 'application/json', 'Content-Type': 'application/json', Authorization: `Bearer ${token}` };
  }
  async load(): Promise<void> {
    if (!this.eventId() || !this.selectedDayId()) { this.prizes.set([]); return; }
    const eventId = this.eventId();
    const dayId = this.selectedDayId();
    const response = await fetch(`${API_BASE}/admin/prizes?event_id=${eventId}&event_day_id=${dayId}`, { headers: this.headers() });
    const data = await response.json();
    if (!response.ok) throw new Error(data.message || 'Unable to load prizes.');
    if (this.eventId() === eventId && this.selectedDayId() === dayId) {
      this.prizes.set(data);
    }
  }
  async loadWinners(): Promise<void> {
    this.winnersLoading.set(true);
    this.winnersError.set(null);
    try {
      const response = await fetch(`${API_BASE}/admin/prizes/winners?event_id=${this.eventId()}&event_day_id=${this.selectedDayId()}`, { headers: this.headers() });
      const data = await response.json();
      if (!response.ok) throw new Error(data.message || 'Unable to load prize winners.');
      this.winners.set(data);
    } catch (error) {
      this.winnersError.set(error instanceof Error ? error.message : 'Unable to load prize winners.');
    } finally { this.winnersLoading.set(false); }
  }
  async changeDay(value: number): Promise<void> {
    this.selectedDayId.set(Number(value));
    this.dayPickerOpen.set(false);
    this.openDayActionsId.set(null);
    await Promise.all([this.load(), this.loadWinners()]);
  }
  togglePastDays(): void {
    this.showPastDays.update(show => !show);
  }
  toggleDayPicker(): void {
    this.dayPickerOpen.update(open => !open);
    this.openDayActionsId.set(null);
  }
  toggleDayActions(dayId: number): void {
    this.openDayActionsId.update(current => current === dayId ? null : dayId);
  }
  requestDayArchive(day: DayOption): void {
    if (this.setupLock.locked()) return;
    this.dayPickerOpen.set(false);
    this.openDayActionsId.set(null);
    this.archiveDayError.set(null);
    this.archiveDayTarget.set(day);
  }
  cancelDayArchive(): void {
    if (this.archivingDay()) return;
    this.archiveDayTarget.set(null);
    this.archiveDayError.set(null);
  }
  openArchiveDayPrizes(): void {
    this.dayPickerOpen.set(false);
    this.openDayActionsId.set(null);
    this.archiveDayPrizesModalOpen.set(true);
  }
  closeArchiveDayPrizes(): void {
    this.archiveDayPrizesModalOpen.set(false);
  }
  viewArchivedDay(day: DayOption): void {
    this.selectedDayId.set(day.id);
    this.archiveDayPrizesModalOpen.set(false);
    void this.load();
    void this.loadWinners();
  }
  async restoreDayFromModal(day: DayOption): Promise<void> {
    await this.restoreDay(day);
    if (this.archivedDays().length === 0) {
      this.archiveDayPrizesModalOpen.set(false);
    }
  }
  async confirmDayArchive(): Promise<void> {
    const day = this.archiveDayTarget();
    if (!day || this.archivingDay() || this.setupLock.locked()) return;
    this.archivingDay.set(true);
    this.archiveDayError.set(null);
    try {
      const response = await fetch(`${API_BASE}/admin/event-days/${day.id}/archive`, {
        method: 'POST',
        headers: this.headers(),
      });
      const data = await response.json();
      if (!response.ok) {
        if (data.error === 'EVENT_SETUP_LOCKED') await this.setupLock.refresh();
        throw new Error(data.errors ? Object.values(data.errors).flat().join(' ') : data.message || 'Unable to archive this Event Day.');
      }
      this.archiveDayTarget.set(null);
      await this.loadDays();
      // If the archived day was currently selected, switch to an active day
      const active = this.activeDays();
      if (this.selectedDayId() === day.id && active.length > 0) {
        this.selectedDayId.set(active[0].id);
      }
      await Promise.all([this.load(), this.loadWinners()]);
      this.success.set(data.message || `Day ${day.day_number} was moved to Archive Day Prizes.`);
    } catch (error) {
      this.archiveDayError.set(error instanceof Error ? error.message : 'Unable to archive this Event Day.');
    } finally {
      this.archivingDay.set(false);
    }
  }
  async restoreDay(day: DayOption): Promise<void> {
    if (this.restoringDayId()) return;
    this.dayPickerOpen.set(false);
    this.openDayActionsId.set(null);
    this.restoringDayId.set(day.id);
    this.error.set(null);
    this.success.set(null);
    try {
      const response = await fetch(`${API_BASE}/admin/event-days/${day.id}/restore`, {
        method: 'POST',
        headers: this.headers(),
      });
      const data = await response.json();
      if (!response.ok) {
        throw new Error(data.errors ? Object.values(data.errors).flat().join(' ') : data.message || 'Unable to restore this Event Day.');
      }
      await this.loadDays();
      this.selectedDayId.set(day.id);
      await Promise.all([this.load(), this.loadWinners()]);
      this.success.set(data.message || `Day ${day.day_number} (${day.event_date}) has been restored.`);
    } catch (error) {
      this.error.set(error instanceof Error ? error.message : 'Unable to restore this Event Day.');
    } finally {
      this.restoringDayId.set(null);
    }
  }
  requestDayDeletion(day: DayOption): void {
    if (this.setupLock.locked()) return;
    this.dayPickerOpen.set(false);
    this.openDayActionsId.set(null);
    this.deleteDayError.set(null);
    this.deleteDayTarget.set(day);
  }
  cancelDayDeletion(): void {
    if (this.deletingDay()) return;
    this.deleteDayTarget.set(null);
    this.deleteDayError.set(null);
  }
  async confirmDayDeletion(): Promise<void> {
    const day = this.deleteDayTarget();
    if (!day || this.deletingDay() || this.setupLock.locked()) return;
    this.deletingDay.set(true);
    this.deleteDayError.set(null);
    try {
      const response = await fetch(`${API_BASE}/admin/event-days/${day.id}`, {
        method: 'DELETE',
        headers: this.headers(),
      });
      const data = await response.json();
      if (!response.ok) {
        if (data.error === 'EVENT_SETUP_LOCKED') await this.setupLock.refresh();
        throw new Error(data.errors ? Object.values(data.errors).flat().join(' ') : data.message || 'Unable to delete this Event Day.');
      }
      this.deleteDayTarget.set(null);
      await this.loadDays();
      await Promise.all([this.load(), this.loadWinners()]);
      this.success.set(data.message || 'Event Day deleted.');
    } catch (error) {
      this.deleteDayError.set(error instanceof Error ? error.message : 'Unable to delete this Event Day.');
    } finally {
      this.deletingDay.set(false);
    }
  }
  todayInManila(): string {
    return new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Manila', year: 'numeric', month: '2-digit', day: '2-digit',
    }).format(new Date());
  }
  addDayDateValidationMessage(): string | null {
    if (this.addDayDate && this.addDayDate < this.todayInManila()) {
      return 'Past dates cannot be added. Choose today or a future date.';
    }
    const existing = this.days().find(day => day.event_date === this.addDayDate);
    return existing
      ? `This date is already assigned to Day ${existing.day_number}. Choose a different date.`
      : null;
  }
  openAddDay(): void {
    this.addDayError.set(null);
    this.addDayDate = this.todayInManila();
    this.addDayOpen.set(true);
  }
  closeAddDay(): void {
    if (this.addDaySaving()) return;
    this.addDayOpen.set(false);
    this.addDayScannerOpen.set(false);
    this.addDayError.set(null);
  }
  async addDayAuthorized(ticket: string): Promise<void> {
    this.addDayScannerOpen.set(false);
    if (this.addDaySaving()) return;
    if (!this.addDayDate) { this.addDayError.set('Choose an Event Day date.'); return; }
    if (this.addDayDateValidationMessage()) { this.addDayError.set(this.addDayDateValidationMessage()); return; }
    this.addDaySaving.set(true);
    this.addDayError.set(null);
    try {
      const response = await fetch(`${API_BASE}/admin/event-days`, {
        method: 'POST',
        headers: this.authorization.protectedHeaders(ticket, true),
        body: JSON.stringify({ event_id: this.eventId(), event_date: this.addDayDate }),
      });
      const data = await response.json();
      if (!response.ok) throw new Error(data.errors ? Object.values(data.errors).flat().join(' ') : data.message || 'Unable to add Event Day.');
      this.addDayOpen.set(false);
      this.addDayScannerOpen.set(false);
      await this.loadDays();
      if (data.event_day?.id) this.selectedDayId.set(Number(data.event_day.id));
      await Promise.all([this.load(), this.loadWinners()]);
      this.success.set(data.message || 'Event Day added. Add its prizes separately.');
    } catch (error) {
      this.addDayError.set(error instanceof Error ? error.message : 'Unable to add Event Day.');
    } finally { this.addDaySaving.set(false); }
  }
  private async loadDays(): Promise<void> {
    const response = await fetch(`${API_BASE}/admin/event-days?event_id=${this.eventId()}`, { headers: this.headers() });
    const data = await response.json();
    if (!response.ok) throw new Error(data.message || 'Unable to load event days.');
    const days: DayOption[] = (data as DayOption[]).sort((a, b) => a.day_number - b.day_number);
    this.days.set(days);
    const today = this.todayInManila();
    const active = days.filter(day => day.status !== 'ARCHIVED');
    const fallbackDays = active.length > 0 ? active : days;
    const current = fallbackDays.find(day => day.event_date >= today) ?? fallbackDays[fallbackDays.length - 1];
    if (!this.selectedDayId() || !days.some(day => day.id === this.selectedDayId()) || days.find(d => d.id === this.selectedDayId())?.status === 'ARCHIVED') {
      this.selectedDayId.set(current?.id ?? 0);
    }
  }
  edit(prize: PrizeRow): void {
    if (this.selectedDayReadOnly()) return;
    this.error.set(null); this.success.set(null); this.editingId.set(prize.id);
    this.editingStockBaseline = prize.current_inventory;
    this.form = {
      name: prize.name, description: prize.description || '', type: prize.type,
      event_day_id: prize.event_day_id,
      initial_inventory: prize.initial_inventory, current_inventory: prize.current_inventory,
      is_active: prize.is_active, probability_weight: prize.probability_weight, value_tier: prize.value_tier,
    };
    this.prizeModalOpen.set(true);
  }
  openAddPrize(): void {
    if (this.saving() || !this.selectedDayId() || this.selectedDayReadOnly()) return;
    this.editingId.set(null); this.error.set(null); this.success.set(null);
    this.form = this.emptyForm();
    this.prizeModalOpen.set(true);
  }
  reset(): void {
    this.editingId.set(null); this.error.set(null); this.editingStockBaseline = null;
    this.form = this.emptyForm(); this.prizeModalOpen.set(false);
  }
  setPrizeName(name: string): void {
    this.form.name = name;
    if (this.editingId() !== null) return;
    const normalized = name.trim().replace(/^(?:₱|PHP|P)\s*/i, '').toLowerCase();
    const defaults: Record<string, [string, number]> = {
      '500': ['Grand Prize', 1], '100': ['High Value', 2], '50': ['Medium Value', 4],
      '20': ['Low Value', 6], 'bookmark': ['Consolation', 8],
      'thank you': ['No Prize', 10], 'no prize': ['No Prize', 10],
    };
    const preset = defaults[normalized];
    if (preset) {
      [this.form.value_tier, this.form.probability_weight] = preset;
      this.form.type = this.form.value_tier === 'No Prize' ? 'thank_you' : 'actual';
    }
  }
  setInitialQuantity(value: number): void {
    this.form.initial_inventory = value;
    if (this.editingId() === null) this.form.current_inventory = value;
  }
  previewProbabilities(): { id: number; name: string; probability: number }[] {
    const candidates = this.prizes().filter(p => p.id !== this.editingId())
      .map(p => ({ id: p.id, name: p.name, tickets: p.is_active && p.available ? p.current_inventory * p.probability_weight : 0 }));
    candidates.push({ id: this.editingId() ?? -1, name: this.form.name || 'New prize',
      tickets: this.form.is_active && this.form.current_inventory > 0 && this.form.probability_weight > 0
        ? this.form.current_inventory * this.form.probability_weight : 0 });
    const total = candidates.reduce((sum, p) => sum + p.tickets, 0);
    const rows = candidates.map(p => ({ ...p, units: total > 0 ? Math.floor(p.tickets / total * 1000000) : 0,
      fraction: total > 0 ? (p.tickets / total * 1000000) % 1 : 0 }));
    let remaining = total > 0 ? 1000000 - rows.reduce((sum, p) => sum + p.units, 0) : 0;
    for (const row of [...rows].filter(p => p.tickets > 0).sort((a, b) => b.fraction - a.fraction)) {
      if (remaining-- <= 0) break;
      row.units++;
    }
    return rows.map(p => ({ id: p.id, name: p.name, probability: p.units / 10000 }));
  }
  previewChance(): number { return this.previewProbabilities().find(p => p.id === (this.editingId() ?? -1))?.probability ?? 0; }
  async save(): Promise<void> {
    const id = this.editingId();
    if (this.saving() || this.selectedDayReadOnly()) return;
    this.error.set(null); this.success.set(null);
    const initial = Number(this.form.initial_inventory);
    const remaining = Number(this.form.current_inventory);
    if (!this.form.name.trim()) { this.error.set('Prize name is required.'); return; }
    if (!this.form.event_day_id) { this.error.set('Choose an event day for this prize.'); return; }
    if (!Number.isInteger(initial) || !Number.isInteger(remaining) || initial < 0 || remaining < 0 || remaining > initial) {
      this.error.set('Use whole quantities. Remaining stock must be between zero and the initial quantity.'); return;
    }
    if (!Number.isInteger(this.form.probability_weight) || this.form.probability_weight < 1 || this.form.probability_weight > 1000000) {
      this.error.set('Weight must be a whole number from 1 to 1,000,000.'); return;
    }
    this.saving.set(true);
    try {
      const response = await fetch(`${API_BASE}/admin/prizes${id === null ? '' : `/${id}`}`, {
        method: id === null ? 'POST' : 'PUT', headers: this.headers(),
        body: JSON.stringify({ ...this.form, event_day_id: this.selectedDayId(), name: this.form.name.trim(), description: this.form.description.trim() || null,
          initial_inventory: initial, current_inventory: remaining, event_id: this.eventId(), is_unlimited: false,
          ...(id === null ? {} : { expected_current_inventory: this.editingStockBaseline }) }),
      });
      const data = await response.json();
      if (!response.ok) {
        if (data.error === 'EVENT_SETUP_LOCKED') await this.setupLock.refresh();
        if (data.error === 'PRIZE_INVENTORY_CHANGED' && data.prize) {
          // Re-base on the live count so the next save is checked against what the admin now sees.
          this.editingStockBaseline = Number(data.prize.current_inventory);
          this.form.current_inventory = this.editingStockBaseline;
          void this.load();
        }
        throw new Error(data.errors ? Object.values(data.errors).flat().join(' ') : data.message || 'Unable to save prize.');
      }
      this.reset(); await Promise.all([this.load(), this.loadWinners()]); this.success.set(id === null ? 'Prize added.' : 'Prize updated.');
    } catch (error) { this.error.set(error instanceof Error ? error.message : 'Unable to save prize.'); }
    finally { this.saving.set(false); }
  }
  async remove(prize: PrizeRow): Promise<void> {
    if (this.setupLock.locked() || this.selectedDayReadOnly() || this.saving()) return;
    if (!window.confirm(`Delete prize "${prize.name}"?`)) return;
    this.saving.set(true); this.error.set(null); this.success.set(null);
    try {
      const response = await fetch(`${API_BASE}/admin/prizes/${prize.id}`, { method: 'DELETE', headers: this.headers() });
      const data = await response.json();
      if (!response.ok) {
        if (data.error === 'EVENT_SETUP_LOCKED') await this.setupLock.refresh();
        throw new Error(data.message || 'Unable to delete prize.');
      }
      await Promise.all([this.load(), this.loadWinners()]);
      this.success.set(data.message || `Prize "${prize.name}" was deleted.`);
    } catch (error) {
      this.error.set(error instanceof Error ? error.message : 'Unable to delete prize.');
    } finally {
      this.saving.set(false);
    }
  }
  private emptyForm(): PrizeForm {
    return { event_day_id: this.selectedDayId(), name: '', description: '', type: 'actual', probability_weight: 8, value_tier: 'Consolation', initial_inventory: 1, current_inventory: 1, is_active: true };
  }
}
