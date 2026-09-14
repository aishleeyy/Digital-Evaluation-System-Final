import { CommonModule } from '@angular/common';
import { Component, OnInit, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';

import { environment } from '../../../environments/environment';
import { EventContextService } from '../../core/event-context';

const API_BASE = environment.apiBaseUrl;

type PrizeType = 'actual' | 'thank_you';

interface PrizeRow {
  id: number;
  event_id: number;

  name: string;
  description: string | null;

  type: PrizeType;

  initial_inventory: number;
  current_inventory: number;

  is_unlimited: boolean;

  probability_weight: number;
  probability_percent: number;

  is_active: boolean;
  sort_order: number;

  available: boolean;
  claimed: number;
}

interface PrizeForm {
  name: string;
  description: string;

  type: PrizeType;

  initial_inventory: number;
  current_inventory: number;

  is_unlimited: boolean;

  probability_weight: number;
  is_active: boolean;

  sort_order: number;
}

@Component({
  selector: 'app-admin-prizes',

  standalone: true,

  imports: [
    CommonModule,
    FormsModule,
  ],

  templateUrl: './prizes.html',
  styleUrls: ['./prizes.scss'],
})
export class Prizes implements OnInit {

  prizes = signal<PrizeRow[]>([]);

  eventId = signal(1);

  loading = signal(true);
  saving = signal(false);

  editingId = signal<number | null>(null);

  prizeModalOpen = signal(false);

  error = signal<string | null>(null);
  success = signal<string | null>(null);

  form: PrizeForm = this.createEmptyForm();

  constructor(
    private eventContext: EventContextService
  ) {
  }

  ngOnInit(): void {
    void this.bootstrap();
  }

  private async bootstrap(): Promise<void> {
    this.loading.set(true);

    try {
      const activeEventId =
        await this.eventContext.getActiveEventId();

      this.eventId.set(activeEventId);

      await this.load();
    } catch (error) {
      console.error(error);

      this.error.set(
        'Unable to initialize Prize Management.'
      );
    } finally {
      this.loading.set(false);
    }
  }

  private headers(
    json: boolean = false
  ): Record<string, string> {

    const token =
      localStorage.getItem('admin_token')
      ||
      localStorage.getItem('des_admin_token')
      ||
      '';

    const headers: Record<string, string> = {
      Accept: 'application/json',
      Authorization: `Bearer ${token}`,
    };

    if (json) {
      headers['Content-Type'] =
        'application/json';
    }

    return headers;
  }

  async load(): Promise<void> {
    this.error.set(null);

    try {
      const response = await fetch(
        `${API_BASE}/admin/prizes?event_id=${this.eventId()}`,
        {
          method: 'GET',
          headers: this.headers(),
        }
      );

      const data = await response.json();

      if (!response.ok) {
        this.error.set(
          data?.message
          ||
          'Unable to load prizes.'
        );

        return;
      }

      /*
       * Support either:
       *
       * [
       *   {...},
       *   {...}
       * ]
       *
       * OR
       *
       * {
       *   data: [...]
       * }
       */
      const rows: PrizeRow[] =
        Array.isArray(data)
          ? data
          : Array.isArray(data?.data)
            ? data.data
            : [];

      this.prizes.set(rows);

    } catch (error) {
      console.error(error);

      this.error.set(
        'Network error while loading prizes.'
      );
    }
  }

  edit(
    prize: PrizeRow
  ): void {

    this.error.set(null);
    this.success.set(null);

    this.editingId.set(prize.id);

    this.form = {
      name: prize.name,

      description:
        prize.description
        ||
        '',

      type: prize.type,

      initial_inventory:
        Number(
          prize.initial_inventory
          ??
          0
        ),

      current_inventory:
        Number(
          prize.current_inventory
          ??
          0
        ),

      is_unlimited:
        Boolean(
          prize.is_unlimited
        ),

      probability_weight:
        Number(
          prize.probability_weight
          ??
          1
        ),

      is_active:
        Boolean(
          prize.is_active
        ),

      sort_order:
        Number(
          prize.sort_order
          ??
          0
      ),
    };

    this.prizeModalOpen.set(true);
  }

  openAddPrize(): void {
    this.editingId.set(null);
    this.error.set(null);
    this.success.set(null);
    this.form = this.createEmptyForm();
    this.prizeModalOpen.set(true);
  }

  reset(): void {
    this.editingId.set(null);

    this.error.set(null);

    this.form =
      this.createEmptyForm();

    this.prizeModalOpen.set(false);
  }

  async save(): Promise<void> {
    this.error.set(null);
    this.success.set(null);

    const prizeName =
      this.form.name.trim();

    if (!prizeName) {
      this.error.set(
        'Prize name is required.'
      );

      return;
    }

    const probabilityWeight =
      Number(
        this.form.probability_weight
      );

    if (
      !Number.isFinite(
        probabilityWeight
      )
      ||
      probabilityWeight < 1
    ) {
      this.error.set(
        'Probability weight must be at least 1.'
      );

      return;
    }

    const initialInventory =
      Number(
        this.form.initial_inventory
      );

    const currentInventory =
      Number(
        this.form.current_inventory
      );

    if (
      !this.form.is_unlimited
      &&
      (
        initialInventory < 0
        ||
        currentInventory < 0
      )
    ) {
      this.error.set(
        'Prize quantities cannot be negative.'
      );

      return;
    }

    this.saving.set(true);

    const editingId =
      this.editingId();

    const payload = {
      event_id:
        this.eventId(),

      name:
        prizeName,

      description:
        this.form.description.trim()
        ||
        null,

      type:
        this.form.type,

      initial_inventory:
        this.form.is_unlimited
          ? 0
          : initialInventory,

      current_inventory:
        this.form.is_unlimited
          ? 0
          : currentInventory,

      is_unlimited:
        Boolean(
          this.form.is_unlimited
        ),

      probability_weight:
        probabilityWeight,

      is_active:
        Boolean(
          this.form.is_active
        ),

      sort_order:
        Number(
          this.form.sort_order
          ||
          0
        ),
    };

    try {
      let response: Response;

      if (editingId !== null) {
        response = await fetch(
          `${API_BASE}/admin/prizes/${editingId}`,
          {
            method: 'PUT',

            headers:
              this.headers(true),

            body:
              JSON.stringify(
                payload
              ),
          }
        );
      } else {
        response = await fetch(
          `${API_BASE}/admin/prizes`,
          {
            method: 'POST',

            headers:
              this.headers(true),

            body:
              JSON.stringify(
                payload
              ),
          }
        );
      }

      const data =
        await response.json();

      if (!response.ok) {
        /*
         * Laravel validation error support.
         */
        if (data?.errors) {
          const messages =
            Object
              .values(data.errors)
              .flat()
              .join(' ');

          this.error.set(
            messages
            ||
            data?.message
            ||
            'Unable to save prize.'
          );
        } else {
          this.error.set(
            data?.message
            ||
            'Unable to save prize.'
          );
        }

        return;
      }

      this.success.set(
        editingId !== null
          ? 'Prize successfully updated.'
          : 'Prize successfully added.'
      );

      this.editingId.set(null);

      this.form =
        this.createEmptyForm();

      this.prizeModalOpen.set(false);

      await this.load();

    } catch (error) {
      console.error(error);

      this.error.set(
        'Network error while saving prize.'
      );
    } finally {
      this.saving.set(false);
    }
  }

  async remove(
    prize: PrizeRow
  ): Promise<void> {

    const confirmed =
      window.confirm(
        `Are you sure you want to delete "${prize.name}"?`
      );

    if (!confirmed) {
      return;
    }

    this.error.set(null);
    this.success.set(null);

    try {
      const response =
        await fetch(
          `${API_BASE}/admin/prizes/${prize.id}`,
          {
            method: 'DELETE',

            headers:
              this.headers(),
          }
        );

      let data: any = {};

      try {
        data =
          await response.json();
      } catch {
        data = {};
      }

      if (!response.ok) {
        this.error.set(
          data?.message
          ||
          'Unable to delete prize.'
        );

        return;
      }

      this.success.set(
        data?.message
        ||
        'Prize successfully removed.'
      );

      if (
        this.editingId()
        ===
        prize.id
      ) {
        this.editingId.set(null);

        this.form =
          this.createEmptyForm();
      }

      await this.load();

    } catch (error) {
      console.error(error);

      this.error.set(
        'Network error while deleting prize.'
      );
    }
  }

  private createEmptyForm(): PrizeForm {
    return {
      name: '',

      description: '',

      type: 'actual',

      initial_inventory: 1,

      current_inventory: 1,

      is_unlimited: false,

      probability_weight: 10,

      is_active: true,

      sort_order:
        this.prizes().length + 1,
    };
  }
}
