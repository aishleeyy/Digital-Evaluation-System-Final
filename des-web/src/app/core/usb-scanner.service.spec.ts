// @vitest-environment jsdom
import '@angular/compiler';
import { describe, it, expect, beforeEach } from 'vitest';
import { UsbScannerService } from './usb-scanner.service';

describe('UsbScannerService', () => {
  let service: UsbScannerService;

  beforeEach(() => {
    service = new UsbScannerService();
  });

  it('should be created and expose recommended settings', () => {
    expect(service).toBeTruthy();
    expect(service.recommendedSettings.interfaceMode).toContain('USB HID');
    expect(service.recommendedSettings.terminator).toContain('Enter');
  });

  it('correctly classifies physical scanner burst vs slow human typing', () => {
    // Fast scanner burst (average 10ms per key)
    const scannerIntervals = [12, 8, 10, 11, 9];
    expect(service.isPhysicalScannerBurst(scannerIntervals)).toBe(true);

    // Slow human typing (average 150ms per key)
    const humanIntervals = [180, 140, 210, 130];
    expect(service.isPhysicalScannerBurst(humanIntervals)).toBe(false);
  });

  it('deduplicates identical scans within the window', () => {
    const testCode = 'RSTW-PARTICIPANT:P-2026-001';

    // First scan should not be a duplicate
    const isFirstDup = service.isDuplicate(testCode, 2000);
    expect(isFirstDup).toBe(false);

    // Immediate second scan of the same code must be detected as duplicate
    const isSecondDup = service.isDuplicate(testCode, 2000);
    expect(isSecondDup).toBe(true);

    // Different code is not a duplicate
    const differentCode = 'RSTW-PARTICIPANT:P-2026-002';
    expect(service.isDuplicate(differentCode, 2000)).toBe(false);
  });

  it('safely identifies editable HTML elements to prevent focus stealing', () => {
    const input = document.createElement('input');
    const textarea = document.createElement('textarea');
    const select = document.createElement('select');
    const div = document.createElement('div');

    expect(service.isEditableElement(input)).toBe(true);
    expect(service.isEditableElement(textarea)).toBe(true);
    expect(service.isEditableElement(select)).toBe(true);
    expect(service.isEditableElement(div)).toBe(false);
    expect(service.isEditableElement(null)).toBe(false);
  });
});

