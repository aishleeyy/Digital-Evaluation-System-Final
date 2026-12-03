import { participantFetch } from '../core/system-pause';
import { CommonModule } from '@angular/common';
import { Component, signal } from '@angular/core';
import { Router } from '@angular/router';
import { environment } from '../../environments/environment';

interface PlanBIdentity {
  participant_id?: number;
  participant_code?: string;
  session_token?: string;
  message?: string;
}

@Component({
  selector: 'app-plan-b-welcome',
  standalone: true,
  imports: [CommonModule],
  templateUrl: './plan-b-welcome.html',
  styleUrls: ['./plan-b-welcome.scss']
})
export class PlanBWelcome {
  loading = signal(false);
  error = signal<string | null>(null);

  constructor(private router: Router) {}

  async startEvaluation(): Promise<void> {
    if (this.loading()) return;
    this.loading.set(true);
    this.error.set(null);

    try {
      const response = await participantFetch(
        `${environment.apiBaseUrl}/participants/plan-b/register`,
        { method: 'POST', headers: { Accept: 'application/json' } }
      );
      const data = await response.json() as PlanBIdentity;
      if (!response.ok || !data.participant_id || !data.participant_code || !data.session_token) {
        throw new Error(data.message || 'Unable to start a new evaluation.');
      }

      localStorage.setItem('participant_id', String(data.participant_id));
      localStorage.setItem('participant_code', data.participant_code);
      localStorage.setItem('des_participant_session', data.session_token);
      localStorage.setItem('participant_name', 'RSTW Guest');
      localStorage.setItem('participation_mode', 'plan_b');

      await this.router.navigate(['/evaluation'], {
        queryParams: { mode: 'plan-b' },
        replaceUrl: true
      });
    } catch (error) {
      this.error.set(error instanceof Error ? error.message : 'Unable to connect to the event server.');
    } finally {
      this.loading.set(false);
    }
  }
}
