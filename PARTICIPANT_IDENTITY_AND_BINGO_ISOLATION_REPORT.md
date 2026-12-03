# DOST RSTW 2026 — Participant Identity Isolation & Anti-Collision Technical Report

## 1. Problem Description
At the DOST Central Luzon Regional Science and Technology Week (RSTW 2026), attendees navigating the exhibition booths use the Digital Evaluation System (DES) to:
1. Register and generate an interactive digital Bingo card.
2. Scan QR codes at individual booths to stamp their passport slots.
3. Complete the evaluation feedback survey upon completing required booths.
4. Spin the prize wheel to claim verified prizes at the redemption desk.

### The Reported Anomaly
Attendees carrying identical smartphone models (e.g. iPhone 13, Samsung Galaxy A-series) experienced:
* Receiving identical 6-character participant codes as other attendees.
* Opening their newly initiated Bingo card to discover that several booths were already stamped without them scanning any QR codes.
* Cross-device stamp contamination (when Attendee A scanned a booth, Attendee B saw it stamped).
* Submitting the evaluation form or spinning the wheel for one attendee locked out the other attendee.

---

## 2. Root Cause Analysis

### Erroneous Cross-Browser Fingerprint Merging
In `DeviceIdentityService::findOrRegisterParticipant()` ([`des-api/app/Services/DeviceIdentityService.php`](file:///C:/Aishley/RSTW%202026/rstw2026/des-api/app/Services/DeviceIdentityService.php)), identity resolution operated as follows:

```php
// Step 1: Exact browser UUID check (Local Storage / Cookie)
$exactDevice = ParticipantDevice::where('device_identifier_hash', $deviceHash)->first();

// Step 2: Cross-browser hardware fingerprint lookup (THE BUG)
if ($hardwareHash) {
    $fingerprintMatch = $this->findByFingerprint($event, $hardwareHash, $deviceHash, $ipAddress);
    if ($fingerprintMatch !== null) {
        return $fingerprintMatch; // <-- SILENTLY MERGED THE NEW USER INTO THE OLD USER
    }
}
```

The frontend generated `hardware_id` using:
```javascript
const fingerprint = [
  'des-fp-v3',
  `platform:${platform}`,
  `os:${osVersion}`,
  `screen:${shortSide}x${longSide}`,
  `dpr:${pixelRatio}`,
  `depth:${colorDepth}`,
  `touch:${touchPoints}`,
  `cores:${cores}`,
  `lang:${language}`,
  `tz:${timezone}`
].join('|');
```

Because browsers cannot access physical hardware serials or MAC addresses, all devices of the same model running the same OS version share the **exact same fingerprint string**. 

When Attendee 2 tapped **"Let's go →"**, `findByFingerprint()` found Attendee 1's device record, assumed Attendee 2 was Attendee 1 opening a different browser, and linked Attendee 2's device to Attendee 1. Consequently:
* Attendee 2 received Attendee 1's `participant_code`.
* `BingoCardController::generate()` returned Attendee 1's existing card, showing Attendee 1's stamped booths.
* Subsequent registrations with that phone model threw an unhandled `409 DEVICE_MATCH_AMBIGUOUS` error, locking attendees out.

---

## 3. Implemented Fix

### A. Code Modification in `DeviceIdentityService.php`
* **Removed silent account merging via browser fingerprints**: Each unique browser session receives its own `Participant` record and clean, unstamped Bingo card.
* **Preserved legitimate returning session support via `device_id`**: Attendees refreshing the page or checking their card on the same phone continue to safely resume their exact progress.
* **Retained audit telemetry**: The hardware fingerprint and IP address are still stored in `ParticipantDevice` for audit logging without corrupting participant boundaries.

### B. Automated Test Updates in `DeviceIdentityServiceTest.php`
Updated test suite to assert that two simulated attendees with identical hardware fingerprints:
1. Receive distinct `Participant` records.
2. Receive unique participant codes.
3. Start with independent, unstamped Bingo cards.
4. Maintain session persistence upon browser refresh.

---

## 4. Verification & Test Output

A live multi-device simulation confirmed 100% bug remediation:
* **Attendee A (iPhone 13)**: Code `XS86PS`, stamped 2 booths.
* **Attendee B (iPhone 13)**: Code `7JKDVB` (Unique), initial stamps: **0 (Clean Card)**.
* **Attendee B Stamp Execution**: Attendee B stamped 1 booth. Attendee A's stamp count remained exactly 2 (Zero contamination).
* **Attendee A Refresh**: Attendee A refreshed their browser; code `XS86PS` and 2 stamps were completely restored.
* **Attendee C (3rd identical phone)**: Code `UR6W36`, initial stamps: **0 (Clean Card, No 409 error)**.
* **Frontend Test Suite**: 19 test files, 49 unit tests passed cleanly.
