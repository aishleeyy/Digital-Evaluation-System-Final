# DOST RSTW 2026 — Physical USB QR Code Scanner Integration Guide

This guide details the architecture, usage, and hardware configuration for physical USB handheld / desktop QR barcode scanners in the **DOST RSTW 2026 Digital Booth Passport System (DES)**.

---

## 1. Overview & Architecture

Physical USB QR code scanners generally operate in **USB HID Keyboard Wedge Mode**:
* The operating system recognizes the scanner as a standard USB keyboard.
* When a QR code is scanned, the scanner types the decoded characters into whatever element has input focus with high keystroke frequency (typically 5ms–25ms between characters).
* At the end of the payload, the scanner transmits a configured terminator suffix (typically **Enter / Carriage Return** or **Tab**).

The system includes a dedicated, reusable subsystem:
* **`UsbScannerService`** ([`src/app/core/usb-scanner.service.ts`](file:///c:/Users/non%20user/Desktop/RSTW%202026/rstw2026/des-web/src/app/core/usb-scanner.service.ts)): Handles hardware burst detection, bi-directional deduplication (preventing race conditions between webcam frames and USB scanner beams), safe focus management without stealing focus from other form fields, and synthesized Web Audio feedback.
* **`UsbScannerInputComponent`** ([`src/app/core/usb-scanner-input/`](file:///c:/Users/non%20user/Desktop/RSTW%202026/rstw2026/des-web/src/app/core/usb-scanner-input/)): A dedicated standalone Angular component with autofocus, animated hardware readiness indicator, fast burst indicator, incomplete scan protection, manual fallback submit button, and collapsible hardware setup guide.

---

## 2. Integration Points

The USB scanner is integrated directly into the 3 operational scanning surfaces in the application without creating duplicate APIs or tables:

| Location | Purpose | Scanned QR Codes | Backend Endpoint |
|---|---|---|---|
| **Admin Participants & Prize Claim Station** (`/admin/participants`) | Staff scan participant badges and prize claim tickets at redemption booths | `RSTW-PARTICIPANT:<CODE>`, participant codes, or `CLAIM-<TOKEN>` | `POST /api/admin/prize-claims/verify` or `GET /api/admin/participants/check` |
| **Admin Authorization Scanner** (Used in `/admin/prizes`, `/admin/manual-cards`, `/admin/settings`) | Privileged admins scan shared authorization QR to unlock sensitive operations | `AUTH-<TOKEN>` or shared admin authorization QR | `POST /api/admin/authorization-qr/verify` |
| **Participant Booth Bingo Card** (`/bingo`) | Participants stamp slots at kiosks or booth stations equipped with physical scanners | Booth QR codes (`<EVENT>-BOOTH-<ID>`) | `POST /api/scan/complete` |

---

## 3. Key Safeguards & Features

1. **Automatic Processing on Terminator (`Enter` / `Tab`)**:
   - The scanner's configured suffix immediately dispatches the scan without requiring mouse clicks.

2. **Continuous Scanning (Hands-Free Operator Experience)**:
   - After a scan is evaluated (whether verified or rejected), the input automatically clears and retains focus so the operator can scan the next participant immediately.

3. **Smart Focus Guard (Non-Intrusive)**:
   - If the operator is legitimately clicking or typing in another form field (e.g. searching, editing participant details, filling remarks, or pressing Tab), the scanner does **not** steal focus.

4. **Differentiating Fast Scanner Bursts vs. Slow Human Typing**:
   - Inter-keystroke intervals are measured dynamically. If a user types slowly character-by-character, the system will **not** prematurely trigger until they press Enter or click the "Submit" button.

5. **Incomplete Scan Protection**:
   - Prevents submitting partial or truncated scans (payloads shorter than minimum length are rejected with an audio and visual alert).

6. **Webcam vs. USB Scanner Bi-Directional Deduplication**:
   - If a participant holds their phone in front of both the laptop webcam and the handheld scanner at the same time, the system deduplicates the read within a 3-second window, preventing duplicate backend requests and errors.

7. **Acoustic & Visual Feedback (Web Audio API)**:
   - **Success**: High-pitched ascending chime (880Hz to 1174Hz).
   - **Error**: Low-pitched double buzz (220Hz).
   - **Warning / Duplicate**: Neutral blip (440Hz).
   - Synthesized directly through the browser audio engine — requires no external sound files or internet connection.

---

## 4. Required Hardware Scanner Settings

Most handheld USB QR scanners (e.g., Honeywell, Zebra, Netum, Eyoyo, Symcode, Inateck, Tera) work **out-of-the-box** in default factory mode. If your scanner needs configuration, scan the configuration barcodes from the scanner manufacturer's manual with these settings:

1. **Interface Mode**:
   - `USB HID Keyboard` (also called Keyboard Emulation or Wedge Mode). Do **not** use USB Virtual COM / RS-232 mode.

2. **Suffix / Terminator**:
   - Enable **Enter (`CR` or `CR+LF`)** suffix (default on 99% of scanners).
   - The system also natively recognizes **Tab** suffix if your organization's scanners are configured with Tab.

3. **Keyboard Encoding / Layout**:
   - `US English (QWERTY)`.

4. **Prefix**:
   - Disable any custom prefix characters (e.g., ensure no STX or custom headers are prepended).

---

## 5. Testing & Verification

1. Plug any standard USB QR / barcode scanner into the computer.
2. In the Admin Dashboard, navigate to **Participants** (`https://localhost:4200/admin/participants`).
3. Click **"Scan Prize Claim QR"**.
4. The dedicated input field will indicate **"Physical Scanner Ready"** with a green pulse.
5. Aim the scanner at a participant QR code or Prize Claim ticket and pull the trigger.
6. The scan will instantly process with a confirmation chime and visual feedback, immediately ready for the next scan.

