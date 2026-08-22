import { Component, OnInit, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { environment } from '../../../environments/environment';
import { EventContextService } from '../../core/event-context';

const API_BASE = environment.apiBaseUrl;

export interface BoothRow {
  id: number;
  booth_name: string;
  name?: string;
  zone: string;
  category: 'centerpiece' | 'big_four' | 'confirmed' | 'wildcard';
  description?: string;
  use_custom_logo: boolean;
  logo_url?: string | null;
  qr_code: string;
  code?: string;
  status: string;
}

@Component({
  selector: 'app-admin-booths',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './booths.html',
  styleUrls: ['./booths.scss']
})
export class Booths implements OnInit {
  booths = signal<BoothRow[]>([]);
  // 'No Zone' is valid for Wildcard exhibits with no fixed physical location (req #11).
  availableZones = ['Centerpiece', 'Zone 1', 'Zone 2', 'Zone 3', 'Zone 4', 'No Zone'];
  categories = [
    { value: 'centerpiece', label: 'Centerpiece (Teki)' },
    { value: 'big_four', label: 'Big 4 Highlight Zone' },
    { value: 'confirmed', label: 'Confirmed Exhibitor' },
    { value: 'wildcard', label: 'Wildcard Exhibit' }
  ];

  // Add/Edit Modal
  showModal = signal(false);
  isEditing = signal(false);
  isSubmitting = signal(false);
  currentId = signal<number | null>(null);

  boothName = signal('');
  selectedZone = signal('Zone 1');
  selectedCategory = signal<'centerpiece' | 'big_four' | 'confirmed' | 'wildcard'>('confirmed');
  boothDesc = signal('');
  useCustomLogo = signal(false);
  previewLogoUrl = signal<string | null>(null);
  selectedLogoFile: File | null = null;
  removeExistingLogo = signal(false);

  // Print QR Modal
  showQrModal = signal(false);
  selectedQrBooth = signal<BoothRow | null>(null);

  constructor(private eventContext: EventContextService) { }

  ngOnInit(): void {
    this.loadBooths();
  }

  private authHeaders(): HeadersInit {
    return {
      Authorization: `Bearer ${localStorage.getItem('admin_token') || ''}`,
      Accept: 'application/json'
    };
  }

  async loadBooths(): Promise<void> {
    try {
      const eventId = await this.eventContext.getActiveEventId();
      const res = await fetch(`${API_BASE}/admin/booths?event_id=${eventId}`, {
        headers: this.authHeaders()
      });
      if (res.ok) {
        const data = await res.json();
        this.booths.set(Array.isArray(data) ? data : []);
      }
    } catch (err) {
      console.error('Failed to load booths:', err);
    }
  }

  openAddModal(): void {
    this.isEditing.set(false);
    this.currentId.set(null);
    this.boothName.set('');
    this.selectedZone.set('Zone 1');
    this.selectedCategory.set('confirmed');
    this.boothDesc.set('');
    this.useCustomLogo.set(false);
    this.previewLogoUrl.set(null);
    this.selectedLogoFile = null;
    this.removeExistingLogo.set(false);
    this.showModal.set(true);
  }

  openEditModal(b: BoothRow): void {
    this.isEditing.set(true);
    this.currentId.set(b.id);
    this.boothName.set(b.booth_name || b.name || '');
    this.selectedZone.set(b.zone || 'Zone 1');
    this.selectedCategory.set(b.category || 'confirmed');
    this.boothDesc.set(b.description || '');
    this.useCustomLogo.set(!!b.use_custom_logo);
    this.previewLogoUrl.set(b.use_custom_logo ? (b.logo_url || null) : null);
    this.selectedLogoFile = null;
    this.removeExistingLogo.set(false);
    this.showModal.set(true);
  }

  closeModal(): void {
    this.showModal.set(false);
  }

  toggleCustomLogo(): void {
    this.useCustomLogo.set(!this.useCustomLogo());
    if (!this.useCustomLogo()) {
      this.previewLogoUrl.set(null);
      this.selectedLogoFile = null;
      this.removeExistingLogo.set(true);
    }
  }

  onFileSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    if (input.files && input.files[0]) {
      this.selectedLogoFile = input.files[0];
      this.useCustomLogo.set(true);
      this.removeExistingLogo.set(false);
      const reader = new FileReader();
      reader.onload = (e) => this.previewLogoUrl.set(e.target?.result as string);
      reader.readAsDataURL(this.selectedLogoFile);
    }
  }

  removeUploadedLogo(): void {
    this.selectedLogoFile = null;
    this.previewLogoUrl.set(null);
    this.useCustomLogo.set(false);
    this.removeExistingLogo.set(true);
  }

  openPrintQrModal(b: BoothRow): void {
    this.selectedQrBooth.set(b);
    this.showQrModal.set(true);
  }

  closePrintQrModal(): void {
    this.showQrModal.set(false);
    this.selectedQrBooth.set(null);
  }

  printQrSheet(): void {
    window.print();
  }

  async saveBooth(): Promise<void> {
    if (!this.boothName().trim()) return;

    this.isSubmitting.set(true);
    const formData = new FormData();
    formData.append('booth_name', this.boothName().trim());
    formData.append('name', this.boothName().trim());
    formData.append('zone', this.selectedZone());
    formData.append('category', this.selectedCategory());
    formData.append('description', this.boothDesc().trim());
    formData.append('use_custom_logo', this.useCustomLogo() ? '1' : '0');
    formData.append('event_id', String(await this.eventContext.getActiveEventId()));

    if (this.useCustomLogo() && this.selectedLogoFile) {
      formData.append('logo', this.selectedLogoFile);
    } else if (!this.useCustomLogo() || this.removeExistingLogo()) {
      formData.append('remove_logo', '1');
    }

    try {
      let url = `${API_BASE}/admin/booths`;

      if (this.isEditing() && this.currentId()) {
        url = `${API_BASE}/admin/booths/${this.currentId()}`;
        formData.append('_method', 'PUT');
      }

      const res = await fetch(url, {
        method: 'POST', // POST with _method: PUT for multipart form-data in Laravel
        headers: this.authHeaders(),
        body: formData
      });

      if (res.ok) {
        this.closeModal();
        await this.loadBooths();
      } else {
        const errorData = await res.json();
        console.error('Server error saving booth:', errorData);
        alert(errorData.message || 'Failed to save booth. Please check inputs.');
      }
    } catch (err) {
      console.error('Error saving booth:', err);
    } finally {
      this.isSubmitting.set(false);
    }
  }

  async deleteBooth(id: number): Promise<void> {
    if (!confirm('Are you sure you want to delete this booth?')) return;

    try {
      const res = await fetch(`${API_BASE}/admin/booths/${id}`, {
        method: 'DELETE',
        headers: this.authHeaders()
      });
      if (res.ok) {
        await this.loadBooths();
      }
    } catch (err) {
      console.error('Error deleting booth:', err);
    }
  }
}