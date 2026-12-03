// @vitest-environment jsdom
import '@angular/compiler';
import { describe, it, expect, beforeEach, vi } from 'vitest';
import { UsbScannerInputComponent } from './usb-scanner-input';
import { UsbScannerService } from '../usb-scanner.service';

describe('UsbScannerInputComponent', () => {
  let component: UsbScannerInputComponent;
  let usbService: UsbScannerService;

  beforeEach(() => {
    usbService = new UsbScannerService();
    component = new UsbScannerInputComponent(usbService);
  });

  it('should create the scanner component', () => {
    expect(component).toBeTruthy();
    expect(component.status()).toBe('ready');
  });

  it('processes scan when Enter key is pressed', () => {
    const scanSpy = vi.fn();
    component.scan.subscribe(scanSpy);

    component.scannedText.set('CLAIM-TEST-1234');
    const enterEvent = new KeyboardEvent('keydown', { key: 'Enter', cancelable: true });
    component.onKeyDown(enterEvent);

    expect(enterEvent.defaultPrevented).toBe(true);
    expect(scanSpy).toHaveBeenCalledWith('CLAIM-TEST-1234');
    expect(component.status()).toBe('success');
  });

  it('processes scan when Tab key is pressed', () => {
    const scanSpy = vi.fn();
    component.scan.subscribe(scanSpy);

    component.scannedText.set('RSTW-PARTICIPANT:ABC99');
    const tabEvent = new KeyboardEvent('keydown', { key: 'Tab', cancelable: true });
    component.onKeyDown(tabEvent);

    expect(tabEvent.defaultPrevented).toBe(true);
    expect(scanSpy).toHaveBeenCalledWith('RSTW-PARTICIPANT:ABC99');
  });

  it('rejects incomplete scans shorter than minLength and emits scanInvalid', () => {
    const invalidSpy = vi.fn();
    const scanSpy = vi.fn();
    component.scanInvalid.subscribe(invalidSpy);
    component.scan.subscribe(scanSpy);

    component.minLength = 4;
    component.scannedText.set('ab'); // 2 chars < 4
    component.processScan(true);

    expect(invalidSpy).toHaveBeenCalledWith('ab');
    expect(scanSpy).not.toHaveBeenCalled();
    expect(component.status()).toBe('error');
    expect(component.statusMessage()).toContain('Incomplete scan');
  });

  it('suppresses duplicate scans within the dedupe window', () => {
    const scanSpy = vi.fn();
    component.scan.subscribe(scanSpy);

    const code = 'BOOTH-QR-UNIQUE-55';
    component.scannedText.set(code);
    component.processScan(true);
    expect(scanSpy).toHaveBeenCalledTimes(1);

    // Second scan of same code
    component.scannedText.set(code);
    component.processScan(true);
    expect(scanSpy).toHaveBeenCalledTimes(1); // Not incremented!
    expect(component.status()).toBe('duplicate');
  });

  it('submits manually when submitManual is clicked', () => {
    const scanSpy = vi.fn();
    component.scan.subscribe(scanSpy);

    component.scannedText.set('MANUAL-TYPED-CODE');
    component.submitManual();

    expect(scanSpy).toHaveBeenCalledWith('MANUAL-TYPED-CODE');
  });

  it('toggles configuration guide', () => {
    expect(component.showConfigGuide()).toBe(false);
    component.toggleConfigGuide();
    expect(component.showConfigGuide()).toBe(true);
    component.toggleConfigGuide();
    expect(component.showConfigGuide()).toBe(false);
  });
});

