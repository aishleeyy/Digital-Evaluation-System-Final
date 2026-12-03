import { Injectable } from '@angular/core';
import { environment } from '../../environments/environment';

export type AdminProtectedAction =
  | 'manual_card.create'
  | 'manual_card.update'
  | 'manual_card.delete'
  | 'admin.create'
  | 'admin.update'
  | 'admin.delete'
  | 'participant.evaluation_bypass'
  | 'event_day.create'
  | 'event_day.open';

export interface AuthorizationResult {
  authorized: boolean;
  message: string;
  authorization_token: string;
  expires_at: string;
}

export interface SharedAuthorizationQr {
  qr_value: string;
  label: string;
  created_at: string;
  rotated_at: string | null;
}

@Injectable({ providedIn: 'root' })
export class AdminAuthorizationService {
  private readonly apiBase = environment.apiBaseUrl;

  private authHeaders(json = false): HeadersInit {
    const headers: Record<string, string> = {
      Authorization: `Bearer ${localStorage.getItem('admin_token') || ''}`,
      Accept: 'application/json'
    };

    if (json) {
      headers['Content-Type'] = 'application/json';
    }

    return headers;
  }

  async getSharedQr(): Promise<SharedAuthorizationQr> {
    const response = await fetch(`${this.apiBase}/admin/authorization-qr`, {
      headers: this.authHeaders()
    });

    if (!response.ok) {
      const error = await this.readError(response);
      throw new Error(error);
    }

    return response.json();
  }

  async authorize(
    action: AdminProtectedAction,
    qrValue: string,
    targetId?: number | null
  ): Promise<AuthorizationResult> {
    const response = await fetch(`${this.apiBase}/admin/authorize-action`, {
      method: 'POST',
      headers: this.authHeaders(true),
      body: JSON.stringify({
        action,
        qr_value: qrValue,
        target_id: targetId ?? null
      })
    });

    if (!response.ok) {
      const error = await this.readError(response);
      throw new Error(error);
    }

    return response.json();
  }

  protectedHeaders(ticket: string, json = false): HeadersInit {
    const headers = this.authHeaders(json) as Record<string, string>;
    headers['X-Admin-Authorization'] = ticket;
    return headers;
  }

  private async readError(response: Response): Promise<string> {
    try {
      const body = await response.json();
      return body.message || body.error || 'The request could not be completed.';
    } catch {
      return 'The request could not be completed.';
    }
  }
}
