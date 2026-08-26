import { Component, OnInit, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';

const API_BASE = 'http://127.0.0.1:8000/api';

interface Booth {
    id: number;
    booth_name: string;
    zone: string;
    visits_today: number;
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
    booths = signal<Booth[]>([]);
    showModal = signal(false);
    isEditing = signal(false);

    currentId = signal<number | null>(null);
    boothName = signal('');
    zoneName = signal('Zone A');

    ngOnInit(): void {
        this.loadBooths();
    }

    private headers(json = false): HeadersInit {
        const h: Record<string, string> = {
            Authorization: `Bearer ${localStorage.getItem('admin_token') || ''}`,
            Accept: 'application/json'
        };
        if (json) h['Content-Type'] = 'application/json';
        return h;
    }

    async loadBooths(): Promise<void> {
        try {
            const res = await fetch(`${API_BASE}/admin/booths`, { headers: this.headers() });
            if (res.ok) {
                const data = await res.json();
                this.booths.set(data || []);
            }
        } catch (err) {
            console.error('Failed to load booths:', err);
        }
    }

    openAddModal(): void {
        this.isEditing.set(false);
        this.currentId.set(null);
        this.boothName.set('');
        this.zoneName.set('Zone A');
        this.showModal.set(true);
    }

    openEditModal(b: Booth): void {
        this.isEditing.set(true);
        this.currentId.set(b.id);
        this.boothName.set(b.booth_name);
        this.zoneName.set(b.zone || 'Zone A');
        this.showModal.set(true);
    }

    closeModal(): void {
        this.showModal.set(false);
    }

    async saveBooth(): Promise<void> {
        if (!this.boothName()) return;

        if (this.isEditing() && this.currentId()) {
            await fetch(`${API_BASE}/admin/booths/${this.currentId()}`, {
                method: 'PUT',
                headers: this.headers(true),
                body: JSON.stringify({ booth_name: this.boothName(), zone: this.zoneName() })
            });
        } else {
            await fetch(`${API_BASE}/admin/booths`, {
                method: 'POST',
                headers: this.headers(true),
                body: JSON.stringify({ booth_name: this.boothName(), zone: this.zoneName(), event_id: 1 })
            });
        }

        this.closeModal();
        await this.loadBooths();
    }

    async deleteBooth(b: Booth): Promise<void> {
        if (!confirm(`Delete booth "${b.booth_name}"?`)) return;
        await fetch(`${API_BASE}/admin/booths/${b.id}`, { method: 'DELETE', headers: this.headers() });
        await this.loadBooths();
    }
}