import { Injectable } from '@angular/core';

export interface ScannerConfigurationGuide {
  interfaceMode: string;
  terminator: string;
  keyboardLayout: string;
  transmissionSpeed: string;
  notes: string[];
}

@Injectable({
  providedIn: 'root'
})
export class UsbScannerService {
  private recentScans = new Map<string, number>();
  private audioContext: AudioContext | null = null;

  /**
   * Recommended physical barcode/QR scanner hardware settings.
   */
  readonly recommendedSettings: ScannerConfigurationGuide = {
    interfaceMode: 'USB HID Keyboard (Wedge Mode)',
    terminator: 'Enter (CR or CR+LF) or Tab suffix',
    keyboardLayout: 'US English (default for most hardware scanners)',
    transmissionSpeed: 'Standard / High-speed (inter-character delay <= 30ms)',
    notes: [
      'Ensure the scanner is set to Keyboard Emulation / Wedge mode (no driver required).',
      'Ensure the scanner automatically appends an Enter or Tab suffix after reading.',
      'If your scanner prefixes characters (e.g. STX or custom headers), configure it to send raw payload.',
      'The system automatically differentiates high-speed scanner bursts from manual typing.',
      'Scans within 3 seconds of an identical read are debounced to prevent camera/scanner race conditions.'
    ]
  };

  /**
   * Determine whether a sequence of inter-keystroke delays corresponds to a
   * hardware physical scanner burst rather than human typing.
   */
  isPhysicalScannerBurst(intervals: number[], maxAvgIntervalMs = 45): boolean {
    if (intervals.length === 0) {
      return false;
    }
    const sum = intervals.reduce((acc, curr) => acc + curr, 0);
    const avg = sum / intervals.length;
    return avg <= maxAvgIntervalMs;
  }

  /**
   * Check whether a scanned code is a duplicate within the deduplication window.
   * Prevents camera and physical scanner from processing the same QR nearly simultaneously.
   */
  isDuplicate(code: string, windowMs = 3000): boolean {
    const trimmed = code.trim();
    if (!trimmed) {
      return false;
    }

    const now = Date.now();
    this.pruneOldScans(now);

    const lastTime = this.recentScans.get(trimmed);
    if (lastTime && now - lastTime < windowMs) {
      return true;
    }

    this.recentScans.set(trimmed, now);
    return false;
  }

  /**
   * Manually record a scan in the deduplication cache (e.g. when camera decodes).
   */
  recordScan(code: string): void {
    const trimmed = code.trim();
    if (trimmed) {
      this.recentScans.set(trimmed, Date.now());
    }
  }

  /**
   * Check if the currently focused element is an interactive editable field
   * (so focus is never stolen from other forms, textareas, or dialog inputs).
   */
  isEditableElement(target: Element | null): boolean {
    if (!target) {
      return false;
    }
    const tagName = target.tagName?.toUpperCase();
    if (tagName === 'INPUT' || tagName === 'TEXTAREA' || tagName === 'SELECT') {
      return true;
    }
    if ((target as HTMLElement).isContentEditable) {
      return true;
    }
    if (target.getAttribute('data-prevent-scanner-focus') === 'true') {
      return true;
    }
    return false;
  }

  /**
   * Play clean synthesized audio feedback via Web Audio API.
   * Completely self-contained; requires no external audio assets.
   */
  playBeep(type: 'success' | 'error' | 'warning'): void {
    try {
      const AudioCtx = window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
      if (!AudioCtx) {
        return;
      }

      if (!this.audioContext || this.audioContext.state === 'closed') {
        this.audioContext = new AudioCtx();
      }

      const ctx = this.audioContext;
      if (ctx.state === 'suspended') {
        void ctx.resume();
      }

      const now = ctx.currentTime;
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();

      osc.connect(gain);
      gain.connect(ctx.destination);

      if (type === 'success') {
        // High, cheerful chime (880Hz A5 to 1174Hz D6)
        osc.type = 'sine';
        osc.frequency.setValueAtTime(880, now);
        osc.frequency.exponentialRampToValueAtTime(1174, now + 0.08);

        gain.gain.setValueAtTime(0.0001, now);
        gain.gain.exponentialRampToValueAtTime(0.18, now + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.14);

        osc.start(now);
        osc.stop(now + 0.15);
      } else if (type === 'error') {
        // Low double-pulse buzz (220Hz A3)
        osc.type = 'sawtooth';
        osc.frequency.setValueAtTime(220, now);
        osc.frequency.setValueAtTime(180, now + 0.1);

        gain.gain.setValueAtTime(0.0001, now);
        gain.gain.exponentialRampToValueAtTime(0.15, now + 0.03);
        gain.gain.exponentialRampToValueAtTime(0.01, now + 0.08);
        gain.gain.exponentialRampToValueAtTime(0.15, now + 0.11);
        gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.22);

        osc.start(now);
        osc.stop(now + 0.23);
      } else {
        // Short neutral warning blip (440Hz A4)
        osc.type = 'sine';
        osc.frequency.setValueAtTime(440, now);

        gain.gain.setValueAtTime(0.0001, now);
        gain.gain.exponentialRampToValueAtTime(0.12, now + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.09);

        osc.start(now);
        osc.stop(now + 0.1);
      }
    } catch {
      // Audio playback errors are non-fatal (e.g. browser policies)
    }
  }

  private pruneOldScans(now: number): void {
    const maxAge = 15000; // 15 seconds retention
    for (const [key, timestamp] of this.recentScans.entries()) {
      if (now - timestamp > maxAge) {
        this.recentScans.delete(key);
      }
    }
  }
}

