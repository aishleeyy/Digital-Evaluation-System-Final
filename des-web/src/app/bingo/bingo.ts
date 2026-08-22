import {
  Component,
  OnInit,
  OnDestroy,
  signal
} from '@angular/core';

import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';

import {
  ActivatedRoute,
  Router
} from '@angular/router';

import { Html5Qrcode } from 'html5-qrcode';
import { environment } from '../../environments/environment';

const API_BASE = environment.apiBaseUrl;
const READER_ID = 'qr-reader';

export interface BingoBoothItem {
  id: number;
  booth_id: number;
  booth_name: string;
  zone: string;
  category: string;
  use_custom_logo: boolean;
  logo_url?: string | null;
  qr_code: string;
  status: 'assigned' | 'completed';
}

interface PrizeStatus {
  prize: string | null;
  status: string | null;
  releasedAt: string | null;
}

@Component({
  selector: 'app-bingo',
  standalone: true,
  imports: [
    CommonModule,
    FormsModule
  ],
  templateUrl: './bingo.html',
  styleUrls: ['./bingo.scss']
})
export class Bingo implements OnInit, OnDestroy {

  participantId = signal<string>('');
  participantName = signal<string>('RSTW Guest');
  participantCode = signal<string>('');

  booths = signal<BingoBoothItem[]>([]);

  completedCount = signal<number>(0);
  totalCount = signal<number>(10);

  isLoading = signal<boolean>(true);

  showScannerModal = signal<boolean>(false);

  targetBooth =
    signal<BingoBoothItem | null>(null);

  manualQrInput =
    signal<string>('');

  isScanning =
    signal<boolean>(false);

  scanFeedback =
    signal<{
      type:
        | 'success'
        | 'already_completed'
        | 'wrong_booth'
        | 'invalid';
      title: string;
      message: string;
    } | null>(null);

  cameraActive =
    signal<boolean>(false);

  cameraError =
    signal<string | null>(null);

  private html5Qr:
    Html5Qrcode | null = null;

  private handlingScan = false;

  triggerConfetti =
    signal<boolean>(false);

  prizeStatus =
    signal<PrizeStatus | null>(null);

  loadingPrizeStatus =
    signal<boolean>(false);

  constructor(
    private router: Router,
    private route: ActivatedRoute
  ) {}

  async ngOnInit(): Promise<void> {

    this.isLoading.set(true);

    const resumeToken =
      this.route.snapshot
        .queryParamMap
        .get('resume');

    /*
     * If the Bingo URL contains ?resume=TOKEN,
     * restore that participant first.
     *
     * This is what allows the SAME Bingo to be
     * opened in another browser.
     */
    if (resumeToken) {

      const restored =
        await this.restoreParticipant(
          resumeToken
        );

      if (!restored) {

        alert(
          'Participant session could not be restored.'
        );

        this.isLoading.set(false);

        await this.router.navigate(['/']);

        return;
      }
    }

    const participantId =
      localStorage.getItem(
        'participant_id'
      );

    /*
     * Never default to participant 1.
     *
     * If there is no participant identity,
     * return to the welcome page.
     */
    if (!participantId) {

      this.isLoading.set(false);

      await this.router.navigate(['/']);

      return;
    }

    const participantName =
      localStorage.getItem(
        'participant_name'
      ) || 'RSTW Guest';

    const participantCode =
      localStorage.getItem(
        'participant_code'
      ) || '';

    this.participantId.set(
      participantId
    );

    this.participantName.set(
      participantName
    );

    this.participantCode.set(
      participantCode
    );

    /*
     * Make sure Browser 1 has a copyable
     * /bingo?resume=TOKEN address.
     */
    await this.ensureResumeTokenInUrl();

    await this.loadBingoCard();
  }

  ngOnDestroy(): void {
    void this.stopCamera();
  }

  /*
   * =====================================================
   * CROSS-BROWSER PARTICIPANT RESUME
   * =====================================================
   */

  private async restoreParticipant(
    token: string
  ): Promise<boolean> {

    try {

      const response =
        await fetch(
          `${API_BASE}/participants/resume`,
          {
            method: 'POST',

            headers: {
              'Content-Type':
                'application/json',

              Accept:
                'application/json'
            },

            body: JSON.stringify({
              session_token: token
            })
          }
        );

      if (!response.ok) {

        console.error(
          'Participant resume failed:',
          response.status
        );

        return false;
      }

      const data =
        await response.json();

      if (!data.participant_id) {

        console.error(
          'Resume response has no participant_id.'
        );

        return false;
      }

      const id =
        String(data.participant_id);

      const code =
        String(
          data.participant_code || ''
        );

      const name =
        String(
          data.name || 'RSTW Guest'
        );

      localStorage.setItem(
        'participant_id',
        id
      );

      localStorage.setItem(
        'participant_code',
        code
      );

      localStorage.setItem(
        'participant_name',
        name
      );

      localStorage.setItem(
        'des_participant_session',
        data.session_token
          ? String(data.session_token)
          : token
      );

      this.participantId.set(id);
      this.participantCode.set(code);
      this.participantName.set(name);

      console.log(
        '[DES] Restored participant:',
        code,
        id
      );

      return true;

    } catch (error) {

      console.error(
        'Unable to restore participant:',
        error
      );

      return false;
    }
  }

  private async ensureResumeTokenInUrl():
    Promise<void> {

    const token =
      localStorage.getItem(
        'des_participant_session'
      );

    if (!token) {
      return;
    }

    const currentToken =
      this.route.snapshot
        .queryParamMap
        .get('resume');

    if (currentToken === token) {
      return;
    }

    await this.router.navigate(
      [],
      {
        relativeTo: this.route,

        queryParams: {
          resume: token
        },

        queryParamsHandling:
          'merge',

        replaceUrl:
          true
      }
    );
  }

  /*
   * =====================================================
   * BINGO CARD
   * =====================================================
   */

  async loadBingoCard():
    Promise<void> {

    const participantId =
      this.participantId();

    if (!participantId) {

      this.isLoading.set(false);

      return;
    }

    this.isLoading.set(true);

    try {

      const response =
        await fetch(
          `${API_BASE}/bingo-card?participant_id=${encodeURIComponent(
            participantId
          )}`
        );

      if (!response.ok) {

        console.error(
          'Bingo API returned:',
          response.status
        );

        return;
      }

      const data =
        await response.json();

      const assignments =
        data.booth_assignments ??
        data.booths ??
        data;

      if (!Array.isArray(assignments)) {

        console.error(
          'Unexpected Bingo response:',
          data
        );

        this.booths.set([]);
        this.completedCount.set(0);

        return;
      }

      const mapped: BingoBoothItem[] =
        assignments.map(
          (item: any): BingoBoothItem => {

            const booth =
              item.booth ?? item;

            const status:
              'assigned' | 'completed' =
                item.status === 'completed'
                  || !!item.completed_at
                    ? 'completed'
                    : 'assigned';

            return {
              id:
                Number(
                  item.id ??
                  booth.id ??
                  0
                ),

              booth_id:
                Number(
                  booth.booth_id ??
                  booth.id ??
                  item.booth_id ??
                  0
                ),

              booth_name:
                String(
                  booth.booth_name ??
                  booth.name ??
                  'Exhibitor Booth'
                ),

              zone:
                String(
                  booth.zone ??
                  'No Zone'
                ),

              category:
                String(
                  booth.category ??
                  'confirmed'
                ),

              use_custom_logo:
                Boolean(
                  booth.use_custom_logo
                ),

              logo_url:
                booth.use_custom_logo
                  ? booth.logo_url ?? null
                  : null,

              qr_code:
                String(
                  booth.qr_code ??
                  booth.code ??
                  ''
                ),

              status
            };
          }
        );

      this.booths.set(mapped);

      const completed =
        mapped.filter(
          booth =>
            booth.status ===
            'completed'
        ).length;

      this.completedCount.set(
        completed
      );

      this.totalCount.set(
        mapped.length || 10
      );

      if (
        mapped.length > 0 &&
        completed >= mapped.length
      ) {

        await this.refreshPrizeStatus();

      } else {

        this.prizeStatus.set(null);
      }

    } catch (error) {

      console.error(
        'Failed to load bingo card:',
        error
      );

    } finally {

      this.isLoading.set(false);
    }
  }

  /*
   * =====================================================
   * PRIZE STATUS
   * =====================================================
   */

  async refreshPrizeStatus():
    Promise<void> {

    const participantId =
      this.participantId();

    if (!participantId) {
      return;
    }

    this.loadingPrizeStatus.set(true);

    try {

      const response =
        await fetch(
          `${API_BASE}/participants/${encodeURIComponent(
            participantId
          )}/prize-status`
        );

      if (!response.ok) {

        console.error(
          'Prize status API returned:',
          response.status
        );

        return;
      }

      const data =
        await response.json();

      this.prizeStatus.set({
        prize:
          data.prize ?? null,

        status:
          data.prize_status ?? null,

        releasedAt:
          data.released_at ?? null
      });

    } catch (error) {

      console.error(
        'Failed to load prize status:',
        error
      );

    } finally {

      this.loadingPrizeStatus.set(false);
    }
  }

  /*
   * =====================================================
   * SCANNER
   * =====================================================
   */

  openTargetedScanner(
    booth: BingoBoothItem
  ): void {

    if (
      booth.status ===
      'completed'
    ) {

      alert(
        `Already Scanned! You already scanned ${booth.booth_name}. This stamp is already saved.`
      );

      return;
    }

    this.targetBooth.set(booth);

    this.manualQrInput.set('');

    this.scanFeedback.set(null);

    this.cameraError.set(null);

    this.showScannerModal.set(true);

    setTimeout(
      () => {
        void this.startCamera();
      },
      150
    );
  }

  closeScanner(): void {

    void this.stopCamera();

    this.showScannerModal.set(false);

    this.targetBooth.set(null);

    this.scanFeedback.set(null);

    this.cameraError.set(null);

    this.manualQrInput.set('');

    this.handlingScan = false;
  }

  private async startCamera():
    Promise<void> {

    if (this.html5Qr) {
      return;
    }

    if (
      !document.getElementById(
        READER_ID
      )
    ) {

      this.cameraError.set(
        'Scanner container not ready.'
      );

      return;
    }

    if (
      !navigator.mediaDevices
        ?.getUserMedia
    ) {

      this.cameraError.set(
        'Camera unavailable. Open the site using HTTPS and allow camera access.'
      );

      return;
    }

    this.handlingScan = false;

    try {

      const scanner =
        new Html5Qrcode(
          READER_ID,
          {
            verbose: false
          }
        );

      this.html5Qr = scanner;

      await scanner.start(
        {
          facingMode:
            'environment'
        },
        {
          fps: 10,

          qrbox: {
            width: 220,
            height: 220
          }
        },

        (decodedText: string) => {
          this.onCameraDecode(
            decodedText
          );
        },

        () => {
          // Normal frame without QR.
        }
      );

      this.cameraActive.set(true);

      this.cameraError.set(null);

    } catch (error: any) {

      console.error(
        'Camera start failed:',
        error
      );

      this.html5Qr = null;

      this.cameraActive.set(false);

      const errorName =
        error?.name ?? '';

      if (
        errorName ===
        'NotAllowedError'
      ) {

        this.cameraError.set(
          'Camera permission denied. Please allow camera access.'
        );

      } else if (
        errorName ===
        'NotFoundError'
      ) {

        this.cameraError.set(
          'No camera found on this device.'
        );

      } else {

        this.cameraError.set(
          'Could not start the camera. Please check browser permissions.'
        );
      }
    }
  }

  private async stopCamera():
    Promise<void> {

    const scanner =
      this.html5Qr;

    this.html5Qr = null;

    this.cameraActive.set(false);

    if (!scanner) {
      return;
    }

    try {

      await scanner.stop();

      scanner.clear();

    } catch {
      // Scanner already stopped.
    }
  }

  private onCameraDecode(
    decodedText: string
  ): void {

    if (this.handlingScan) {
      return;
    }

    this.handlingScan = true;

    this.manualQrInput.set(
      decodedText
    );

    void this.stopCamera();

    void this.submitScan();
  }

  /*
   * =====================================================
   * SCAN SUBMISSION
   * =====================================================
   */

  async submitScan():
    Promise<void> {

    const booth =
      this.targetBooth();

    const scannedCode =
      this.manualQrInput()
        .trim();

    const participantId =
      this.participantId();

    if (
      !booth ||
      !scannedCode ||
      !participantId
    ) {
      return;
    }

    this.isScanning.set(true);

    this.scanFeedback.set(null);

    try {

      const response =
        await fetch(
          `${API_BASE}/scan/complete`,
          {
            method: 'POST',

            headers: {
              'Content-Type':
                'application/json',

              Accept:
                'application/json'
            },

            body: JSON.stringify({
              participant_id:
                Number(
                  participantId
                ),

              expected_booth_id:
                booth.booth_id,

              scanned_qr:
                scannedCode
            })
          }
        );

      const data =
        await response.json();

      if (
        response.ok &&
        data.result === 'success'
      ) {

        this.scanFeedback.set({
          type: 'success',

          title:
            '🎉 Stamp Confirmed!',

          message:
            data.message ??
            `Great job! You stamped ${booth.booth_name}.`
        });

        this.launchConfetti();

        setTimeout(
          () => {

            this.closeScanner();

            void this.loadBingoCard();

          },
          1800
        );

        return;
      }

      if (
        data.result ===
        'already_completed'
      ) {

        this.scanFeedback.set({
          type:
            'already_completed',

          title:
            '✅ Already Scanned!',

          message:
            data.message ??
            `You already scanned ${
              data.booth_name ??
              booth.booth_name
            }. This stamp is already saved.`
        });

        this.retryCamera();

        return;
      }

      if (
        data.result ===
        'wrong_booth'
      ) {

        this.scanFeedback.set({
          type:
            'wrong_booth',

          title:
            '⚠️ Wrong Booth!',

          message:
            `You scanned "${
              data.scanned_booth_name ??
              'Another Booth'
            }" instead of "${
              booth.booth_name
            }". Please visit ${
              booth.booth_name
            } to stamp this badge.`
        });

        this.retryCamera();

        return;
      }

      this.scanFeedback.set({
        type:
          'invalid',

        title:
          '❌ Invalid QR Code',

        message:
          data.message ??
          'The scanned QR code is invalid or unrecognized.'
      });

      this.retryCamera();

    } catch (error) {

      console.error(
        'Scan verification error:',
        error
      );

      this.scanFeedback.set({
        type:
          'invalid',

        title:
          'Network Error',

        message:
          'Unable to connect to server. Please try again.'
      });

      this.retryCamera();

    } finally {

      this.isScanning.set(false);
    }
  }

  private retryCamera(): void {

    setTimeout(
      () => {

        if (
          !this.showScannerModal()
        ) {
          return;
        }

        this.manualQrInput.set('');

        this.handlingScan = false;

        void this.startCamera();

      },
      2000
    );
  }

  simulateScanCorrect(): void {

    const booth =
      this.targetBooth();

    if (!booth) {
      return;
    }

    this.manualQrInput.set(
      booth.qr_code
    );

    void this.submitScan();
  }

  private launchConfetti(): void {

    this.triggerConfetti.set(true);

    setTimeout(
      () => {
        this.triggerConfetti.set(false);
      },
      3000
    );
  }
}