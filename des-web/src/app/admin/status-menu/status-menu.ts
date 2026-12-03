import { Component, ElementRef, HostListener, computed, inject, input, output, signal } from '@angular/core';

export interface StatusMenuOption {
  value: string;
  label: string;
  hint?: string;
  tone?: 'positive' | 'muted';
}

/** A status badge that doubles as a compact two-or-more option picker. */
@Component({
  selector: 'app-status-menu',
  standalone: true,
  template: `
    <button
      #trigger
      type="button"
      class="status-trigger"
      [class.tone-muted]="current()?.tone === 'muted'"
      [class.tone-positive]="current()?.tone !== 'muted'"
      [disabled]="disabled() || busy()"
      [attr.aria-label]="ariaLabel() + ': ' + (current()?.label ?? value()) + '. Change status'"
      aria-haspopup="menu"
      [attr.aria-expanded]="open()"
      (click)="toggle()"
      (keydown.arrowDown)="openAndFocus($event)"
    >
      <span class="dot" aria-hidden="true"></span>
      {{ busy() ? 'Saving…' : (current()?.label ?? value()) }}
      <svg class="caret" viewBox="0 0 12 12" aria-hidden="true"><path d="M3 4.5 6 7.5 9 4.5"/></svg>
    </button>
    @if (open()) {
      <div class="status-options" role="menu" [attr.aria-label]="ariaLabel()">
        @for (option of options(); track option.value) {
          <button
            type="button"
            role="menuitemradio"
            class="status-option"
            [attr.aria-checked]="option.value === value()"
            [class.tone-muted]="option.tone === 'muted'"
            (click)="choose(option.value)"
            (keydown.arrowDown)="move($event, 1)"
            (keydown.arrowUp)="move($event, -1)"
          >
            <span class="dot" aria-hidden="true"></span>
            <span class="option-copy">
              <strong>{{ option.label }}</strong>
              @if (option.hint) { <small>{{ option.hint }}</small> }
            </span>
            @if (option.value === value()) { <span class="check" aria-hidden="true">✓</span> }
          </button>
        }
      </div>
    }
  `,
  styles: [`
    :host { position: relative; display: inline-block; }
    .status-trigger {
      display: inline-flex; align-items: center; gap: 6px;
      min-height: 30px; padding: 4px 9px 4px 10px;
      border: 1px solid transparent; border-radius: 999px;
      font: inherit; font-size: 11px; font-weight: 800; cursor: pointer;
      transition: border-color 140ms ease, box-shadow 140ms ease;
    }
    .status-trigger.tone-positive { background: #daf5e5; color: #17663c; }
    .status-trigger.tone-muted { background: #ece8e4; color: #5d5650; }
    .status-trigger:hover:not(:disabled) { border-color: currentColor; }
    .status-trigger:focus-visible, .status-option:focus-visible { outline: 2px solid #f5821f; outline-offset: 2px; }
    .status-trigger:disabled { cursor: not-allowed; opacity: .6; }
    .dot { width: 7px; height: 7px; flex: 0 0 7px; border-radius: 50%; background: #1c9a5a; }
    .tone-muted .dot { background: #8b837c; }
    .caret { width: 12px; height: 12px; fill: none; stroke: currentColor; stroke-width: 1.6; stroke-linecap: round; stroke-linejoin: round; }
    .status-options {
      position: absolute; z-index: 40; top: calc(100% + 6px); left: 0;
      display: grid; gap: 2px; min-width: 230px; padding: 5px;
      border: 1px solid #eadcc9; border-radius: 12px; background: #fffdf9;
      box-shadow: 0 12px 30px rgba(52, 24, 18, .18);
    }
    .status-option {
      display: flex; align-items: flex-start; gap: 9px; width: 100%;
      padding: 9px 10px; border: 0; border-radius: 8px; background: transparent;
      color: #2c1a16; font: inherit; text-align: left; cursor: pointer;
    }
    .status-option .dot { margin-top: 5px; }
    .status-option:hover, .status-option[aria-checked='true'] { background: #f7f0e6; }
    .option-copy { display: grid; gap: 2px; flex: 1; }
    .option-copy strong { font-size: 12px; }
    .option-copy small { color: #75685f; font-size: 11px; line-height: 1.35; white-space: normal; }
    .check { color: #17663c; font-weight: 900; }
  `],
})
export class StatusMenu {
  private readonly host: ElementRef<HTMLElement> = inject(ElementRef);

  readonly value = input.required<string>();
  readonly options = input.required<StatusMenuOption[]>();
  readonly ariaLabel = input('Status');
  readonly disabled = input(false);
  readonly busy = input(false);
  readonly selected = output<string>();

  readonly open = signal(false);
  readonly current = computed(() => this.options().find(option => option.value === this.value()));

  toggle(): void {
    this.open.update(open => !open);
  }

  openAndFocus(event: Event): void {
    event.preventDefault();
    this.open.set(true);
    queueMicrotask(() => this.optionButtons()[0]?.focus());
  }

  move(event: Event, step: number): void {
    event.preventDefault();
    const buttons = this.optionButtons();
    const index = buttons.indexOf(document.activeElement as HTMLButtonElement);
    buttons[(index + step + buttons.length) % buttons.length]?.focus();
  }

  choose(value: string): void {
    this.close(true);
    if (value !== this.value()) this.selected.emit(value);
  }

  @HostListener('document:click', ['$event'])
  onDocumentClick(event: Event): void {
    if (this.open() && !this.host.nativeElement.contains(event.target as Node)) this.open.set(false);
  }

  @HostListener('keydown.escape')
  onEscape(): void {
    if (this.open()) this.close(true);
  }

  private close(returnFocus: boolean): void {
    this.open.set(false);
    if (returnFocus) this.host.nativeElement.querySelector<HTMLButtonElement>('.status-trigger')?.focus();
  }

  private optionButtons(): HTMLButtonElement[] {
    return Array.from(this.host.nativeElement.querySelectorAll<HTMLButtonElement>('.status-option'));
  }
}
