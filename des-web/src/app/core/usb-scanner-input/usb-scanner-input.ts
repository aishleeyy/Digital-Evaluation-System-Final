import {
  CommonModule
} from '@angular/common';
import {
  Component,
  ElementRef,
  EventEmitter,
  HostListener,
  Input,
  OnDestroy,
  OnInit,
  Output,
  ViewChild,
  signal
} from '@angular/core';
import {
  FormsModule
} from '@angular/forms';
import {
  UsbScannerService
} from '../usb-scanner.service';

export type ScannerStatus = 'ready' | 'fast_scan' | 'processing' | 'success' | 'error' | 'duplicate';

@Component({
  selector: 'app-usb-scanner-input',
  standalone: true,
  imports: [
    CommonModule,
    FormsModule
  ],
  templateUrl: './usb-scanner-input.html',
  styleUrls: ['./usb-scanner-input.scss']
})
export class UsbScannerInputComponent implements OnInit, OnDestroy {
  @Input() inputId = 'usb-scanner-input-' + Math.random().toString(36).substring(2, 7);
  @Input() label = 'Physical USB Scanner';
  @Input() placeholder = 'Scan with USB scanner or enter code...';
  @Input() contextHint = 'Point your physical USB scanner and scan (Enter / Tab suffix supported)';
  @Input() minLength = 3;
  @Input() busy = false;
  @Input() autoFocus = true;
  @Input() autoClearOnSuccess = true;
  @Input() globalCapture = true;
  @Input() showHelpToggle = true;

  @Output() scan = new EventEmitter<string>();
  @Output() scanInvalid = new EventEmitter<string>();

  @ViewChild('scannerInput') scannerInput!: ElementRef<HTMLInputElement>;

  readonly scannedText = signal('');
  readonly status = signal<ScannerStatus>('ready');
  readonly statusMessage = signal<string | null>(null);
  readonly showConfigGuide = signal(false);
  readonly isFocused = signal(false);
  readonly isFastBurst = signal(false);

  private keyTimestamps: number[] = [];
  private burstResetTimer: ReturnType<typeof setTimeout> | null = null;
  private messageClearTimer: ReturnType<typeof setTimeout> | null = null;

  constructor(public readonly usbScannerService: UsbScannerService) {}

  ngOnInit(): void {
    if (this.autoFocus) {
      setTimeout(() => this.refocus(), 60);
    }
  }

  ngOnDestroy(): void {
    if (this.burstResetTimer) clearTimeout(this.burstResetTimer);
    if (this.messageClearTimer) clearTimeout(this.messageClearTimer);
  }

  /**
   * Refocus the input element safely without throwing errors.
   */
  refocus(): void {
    setTimeout(() => {
      try {
        if (this.scannerInput?.nativeElement) {
          this.scannerInput.nativeElement.focus();
          this.isFocused.set(true);
        }
      } catch {
        // focus error ignored
      }
    }, 10);
  }

  /**
   * Handles keyboard events on the dedicated input field.
   * Intercepts terminator keys (Enter, Tab) sent by hardware scanners.
   */
  onKeyDown(event: KeyboardEvent): void {
    if (event.key === 'Enter' || event.key === 'Tab') {
      event.preventDefault();
      event.stopPropagation();
      this.processScan(true);
      return;
    }

    // Record timing to detect physical scanner burst
    if (event.key && event.key.length === 1) {
      const now = Date.now();
      this.keyTimestamps.push(now);

      if (this.keyTimestamps.length > 1) {
        const lastInterval = now - this.keyTimestamps[this.keyTimestamps.length - 2];
        if (lastInterval <= 40) {
          this.isFastBurst.set(true);
          this.status.set('fast_scan');
        }
      }

      if (this.burstResetTimer) {
        clearTimeout(this.burstResetTimer);
      }

      this.burstResetTimer = setTimeout(() => {
        this.keyTimestamps = [];
        this.isFastBurst.set(false);
        if (this.status() === 'fast_scan') {
          this.status.set('ready');
        }
      }, 120);
    }
  }

  onFocus(): void {
    this.isFocused.set(true);
  }

  onBlur(): void {
    this.isFocused.set(false);
  }

  /**
   * Process the scanned or manually entered value.
   */
  processScan(fromTerminator = false): void {
    const rawValue = this.scannedText();
    const code = rawValue.trim();

    if (!code) {
      return;
    }

    if (this.busy) {
      this.usbScannerService.playBeep('warning');
      this.setStatus('error', 'A scan request is currently in progress. Please wait…');
      return;
    }

    // Check for incomplete scan
    if (code.length < this.minLength) {
      this.usbScannerService.playBeep('error');
      this.setStatus('error', `Incomplete scan (${code.length} chars). Please scan again.`);
      this.scanInvalid.emit(code);
      return;
    }

    // Check for duplicate scan (camera and USB scanner nearly simultaneous)
    if (this.usbScannerService.isDuplicate(code, 3000)) {
      this.usbScannerService.playBeep('warning');
      this.setStatus('duplicate', 'Duplicate scan ignored (already processed recently).');
      if (this.autoClearOnSuccess) {
        this.scannedText.set('');
      }
      this.refocus();
      return;
    }

    // Successful scan dispatch
    this.usbScannerService.playBeep('success');
    this.setStatus('success', `Scanned: ${code}`);

    this.scan.emit(code);

    if (this.autoClearOnSuccess) {
      this.scannedText.set('');
    }

    this.refocus();
  }

  /**
   * Explicit submit button for users manually typing or pasting.
   */
  submitManual(): void {
    this.processScan(false);
  }

  /**
   * Clear text input manually.
   */
  clearInput(): void {
    this.scannedText.set('');
    this.status.set('ready');
    this.statusMessage.set(null);
    this.refocus();
  }

  /**
   * Toggle hardware configuration guide modal/drawer.
   */
  toggleConfigGuide(): void {
    this.showConfigGuide.set(!this.showConfigGuide());
  }

  /**
   * Global wedge interceptor:
   * If the user clicks elsewhere in the active scanner modal, but NOT into another editable
   * text field, typing or scanner beam triggers automatically focus the scanner input.
   */
  @HostListener('window:keydown', ['$event'])
  onGlobalKeyDown(event: KeyboardEvent): void {
    if (!this.globalCapture) {
      return;
    }

    // Ignore navigation & modifier keys
    if (
      event.key === 'Tab' ||
      event.key === 'Escape' ||
      event.key === 'Control' ||
      event.key === 'Alt' ||
      event.key === 'Shift' ||
      event.key === 'Meta' ||
      event.key === 'ArrowUp' ||
      event.key === 'ArrowDown' ||
      event.key === 'ArrowLeft' ||
      event.key === 'ArrowRight'
    ) {
      return;
    }

    // Never steal focus if the user is typing into another form field or button
    const activeEl = document.activeElement;
    if (this.usbScannerService.isEditableElement(activeEl)) {
      return;
    }

    // If focus is currently lost, refocus the scanner input seamlessly
    if (activeEl !== this.scannerInput?.nativeElement && event.key.length === 1) {
      this.refocus();
    }
  }

  private setStatus(newStatus: ScannerStatus, message: string): void {
    this.status.set(newStatus);
    this.statusMessage.set(message);

    if (this.messageClearTimer) {
      clearTimeout(this.messageClearTimer);
    }

    const duration = newStatus === 'error' ? 5000 : newStatus === 'duplicate' ? 3500 : 2500;
    this.messageClearTimer = setTimeout(() => {
      if (this.status() === newStatus) {
        this.status.set('ready');
        this.statusMessage.set(null);
      }
    }, duration);
  }
}

