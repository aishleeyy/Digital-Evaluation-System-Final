import { Component, computed, inject, signal } from '@angular/core';
import { NavigationEnd, Router } from '@angular/router';
import { toSignal } from '@angular/core/rxjs-interop';
import { filter, map } from 'rxjs';
import { checkSystemResumed, systemPause } from './system-pause';

@Component({
  selector: 'app-system-paused-overlay',
  standalone: true,
  template: `
    @if (visible(); as pause) {
      <div class="paused-backdrop">
        <section class="paused-card" role="alertdialog" aria-modal="true" aria-labelledby="paused-title" aria-describedby="paused-message">
          <span class="paused-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24"><rect x="6" y="5" width="4" height="14" rx="1"/><rect x="14" y="5" width="4" height="14" rx="1"/></svg>
          </span>
          <h2 id="paused-title">{{ pause.reason === 'stopped' ? 'Operation paused by admin' : 'The event isn’t live right now' }}</h2>
          <p id="paused-message">{{ pause.message }}</p>
          <p class="paused-reassurance">Your progress is saved. This screen updates on its own as soon as the event resumes — no need to refresh.</p>
          <button type="button" (click)="checkNow()" [disabled]="checking()">{{ checking() ? 'Checking…' : 'Check again' }}</button>
        </section>
      </div>
    }
  `,
  styles: [`
    .paused-backdrop {
      position: fixed; inset: 0; z-index: 5000;
      display: grid; place-items: center; padding: 20px;
      background: rgba(20, 6, 8, 0.82);
      backdrop-filter: blur(5px);
    }
    .paused-card {
      width: min(100%, 420px); padding: 30px 26px 26px;
      border-radius: 22px; background: #fffaf1; color: #2c1512;
      text-align: center; box-shadow: 0 24px 60px rgba(0, 0, 0, 0.4);
      font-family: 'Roboto', 'Segoe UI', sans-serif;
    }
    .paused-icon {
      display: inline-grid; place-items: center; width: 64px; height: 64px;
      border-radius: 50%; background: #fbe3d4; color: #a93618;
    }
    .paused-icon svg { width: 30px; height: 30px; fill: currentColor; }
    h2 { margin: 16px 0 8px; color: #6b1519; font-family: 'Poppins', 'Segoe UI', sans-serif; font-size: 22px; line-height: 1.2; }
    p { margin: 0 0 10px; font-size: 15px; line-height: 1.5; }
    .paused-reassurance { color: #6b5f5f; font-size: 13px; }
    button {
      margin-top: 10px; min-height: 46px; padding: 10px 26px;
      border: 0; border-radius: 999px; background: #7c171b; color: #fff;
      font: inherit; font-size: 14px; font-weight: 700; cursor: pointer;
    }
    button:disabled { opacity: .6; cursor: progress; }
    button:focus-visible { outline: 3px solid #f5821f; outline-offset: 3px; }
  `],
})
export class SystemPausedOverlay {
  private readonly router = inject(Router);
  private readonly url = toSignal(
    this.router.events.pipe(filter(event => event instanceof NavigationEnd), map(() => this.router.url)),
    { initialValue: this.router.url },
  );

  readonly checking = signal(false);
  readonly visible = computed(() => this.url().startsWith('/admin') ? null : systemPause());

  async checkNow(): Promise<void> {
    if (this.checking()) return;
    this.checking.set(true);
    try { await checkSystemResumed(); }
    finally { this.checking.set(false); }
  }
}
