import { Component, OnInit, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { environment } from '../../../environments/environment';

const API_BASE = environment.apiBaseUrl;

export type BoothRequirementMode = 'fixed_quotas' | 'flexible_selection';

export interface EventSettings {
  id?: number;
  name?: string;
  venue?: string;
  booth_requirement_mode: BoothRequirementMode;
  centerpiece_always_included: boolean;
  quota_centerpiece: number;
  quota_big_four: number;
  quota_confirmed: number;
  quota_wildcard: number;
  total_required_booths: number;
  required_booth_ids: number[];
}

export interface RequiredBoothOption {
  id: number;
  booth_name: string;
  category: string;
  zone: string;
  required: boolean;
}

@Component({
  selector: 'app-admin-settings',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './settings.html',
  styleUrls: ['./settings.scss']
})
export class Settings implements OnInit {
  isLoading = signal(true);
  isSaving = signal(false);
  saveSuccess = signal(false);
  saveError = signal<string | null>(null);

  // Req #14: Fixed Category Quotas vs Flexible Booth Selection.
  requirementMode = signal<BoothRequirementMode>('fixed_quotas');

  // Req #12: whether Centerpiece/Teki is guaranteed on every passport.
  centerpieceAlwaysIncluded = signal(true);

  quotaCenterpiece = signal(1);
  quotaBigFour = signal(3);
  quotaConfirmed = signal(3);
  quotaWildcard = signal(3);
  totalRequiredBooths = signal(10);

  // Flexible mode: admin checks the exact booths required for the event.
  boothOptions = signal<RequiredBoothOption[]>([]);
  selectedBoothIds = signal<Set<number>>(new Set());

  ngOnInit(): void {
    this.loadSettings();
  }

  private authHeaders(json = false): HeadersInit {
    const h: Record<string, string> = {
      Authorization: `Bearer ${localStorage.getItem('admin_token') || ''}`,
      Accept: 'application/json'
    };
    if (json) h['Content-Type'] = 'application/json';
    return h;
  }

  async loadSettings(): Promise<void> {
    this.isLoading.set(true);
    try {
      const [settingsRes, optionsRes] = await Promise.all([
        fetch(`${API_BASE}/admin/events/settings`, { headers: this.authHeaders() }),
        fetch(`${API_BASE}/admin/events/required-booth-options`, { headers: this.authHeaders() })
      ]);

      if (settingsRes.ok) {
        const data: EventSettings = await settingsRes.json();
        this.requirementMode.set(data.booth_requirement_mode ?? 'fixed_quotas');
        this.centerpieceAlwaysIncluded.set(data.centerpiece_always_included ?? true);
        this.quotaCenterpiece.set(data.quota_centerpiece ?? 1);
        this.quotaBigFour.set(data.quota_big_four ?? 3);
        this.quotaConfirmed.set(data.quota_confirmed ?? 3);
        this.quotaWildcard.set(data.quota_wildcard ?? 3);
        this.totalRequiredBooths.set(
          data.total_required_booths ?? (this.quotaCenterpiece() + this.quotaBigFour() + this.quotaConfirmed() + this.quotaWildcard())
        );
        this.selectedBoothIds.set(new Set(data.required_booth_ids ?? []));
      }

      if (optionsRes.ok) {
        const options: RequiredBoothOption[] = await optionsRes.json();
        this.boothOptions.set(options);
        if (this.selectedBoothIds().size === 0) {
          this.selectedBoothIds.set(new Set(options.filter(o => o.required).map(o => o.id)));
        }
      }
    } catch (err) {
      console.error('Failed to load settings:', err);
    } finally {
      this.isLoading.set(false);
    }
  }

  setMode(mode: BoothRequirementMode): void {
    this.requirementMode.set(mode);
  }

  updateTotal(): void {
    const total = Number(this.quotaCenterpiece()) + Number(this.quotaBigFour()) + Number(this.quotaConfirmed()) + Number(this.quotaWildcard());
    this.totalRequiredBooths.set(total);
  }

  toggleBooth(id: number): void {
    const set = new Set(this.selectedBoothIds());
    if (set.has(id)) {
      set.delete(id);
    } else {
      set.add(id);
    }
    this.selectedBoothIds.set(set);
  }

  isBoothSelected(id: number): boolean {
    return this.selectedBoothIds().has(id);
  }

  async saveSettings(): Promise<void> {
    this.isSaving.set(true);
    this.saveSuccess.set(false);
    this.saveError.set(null);

    const payload: Record<string, unknown> = {
      booth_requirement_mode: this.requirementMode(),
      centerpiece_always_included: this.centerpieceAlwaysIncluded(),
      quota_centerpiece: Number(this.quotaCenterpiece()),
      quota_big_four: Number(this.quotaBigFour()),
      quota_confirmed: Number(this.quotaConfirmed()),
      quota_wildcard: Number(this.quotaWildcard()),
      total_required_booths: Number(this.totalRequiredBooths())
    };

    if (this.requirementMode() === 'flexible_selection') {
      payload['required_booth_ids'] = Array.from(this.selectedBoothIds());
    }

    try {
      const res = await fetch(`${API_BASE}/admin/events/settings`, {
        method: 'PUT',
        headers: this.authHeaders(true),
        body: JSON.stringify(payload)
      });

      if (res.ok) {
        this.saveSuccess.set(true);
        setTimeout(() => this.saveSuccess.set(false), 4000);
      } else {
        const errData = await res.json();
        this.saveError.set(errData.message || 'Failed to save settings');
      }
    } catch (err) {
      console.error('Error saving settings:', err);
      this.saveError.set('Network error occurred while saving.');
    } finally {
      this.isSaving.set(false);
    }
  }
}
