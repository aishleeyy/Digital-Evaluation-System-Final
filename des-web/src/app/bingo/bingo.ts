import { startVisibilityPoller } from '../core/visibility-poller';
import {
  CommonModule
} from '@angular/common';

import {
  Component,
  computed, inject,
  OnDestroy,
  OnInit,
  signal
} from '@angular/core';

import {
  ActivatedRoute,
  Router
} from '@angular/router';

import {
  FormsModule
} from '@angular/forms';

import {
  Html5Qrcode
} from 'html5-qrcode';

import QRCode from 'qrcode';

import {
  environment
} from '../../environments/environment';
import { participantSessionHeaders } from '../core/participant-session';


const API_BASE =
  environment.apiBaseUrl;


const READER_ID =
  'qr-reader';


export interface BingoBoothItem {

  id:
    number;

  booth_id:
    number;

  booth_name:
    string;

  zone:
    string;

  category:
    string;

  use_custom_logo:
    boolean;

  logo_url?:
    string | null;

  status:
    | 'assigned'
    | 'completed';
  completion_source?: string | null;
}


interface PrizeStatus {

  wheelSpun:
    boolean;

  prize:
    string | null;

  prizeType:
    string | null;

  /*
   * Legacy backend compatibility.
   */
  status:
    string | null;

  releasedAt:
    string | null;

  /*
   * UNCLAIMED
   * CLAIMED
   * NO PRIZE
   */
  verificationStatus:
    string | null;

  /*
   * PENDING
   * RELEASED
   * NO PRIZE
   */
  releaseStatus:
    string | null;

  /*
   * RSTW-PRIZE:...
   *
   * Returned until physical prize release.
   */
  claimQrValue:
    string | null;
}


interface EvaluationStatus {

  bingo_complete:
    boolean;

  evaluation_allowed:
    boolean;

  evaluation_bypass_granted:
    boolean;

  evaluation_completed:
    boolean;

  spin_code:
    string | null;

  wheel_spun:
    boolean;
}


interface ScanFeedback {

  type:
    | 'success'
    | 'already_completed'
    | 'assigned_booth'
    | 'wrong_booth'
    | 'invalid';

  title:
    string;

  message:
    string;
}


@Component({
  selector:
    'app-bingo',

  standalone:
    true,

  imports: [
    CommonModule,
    FormsModule
  ],

  templateUrl:
    './bingo.html',

  styleUrls: [
    './bingo.scss'
  ],

  styles: [`

    .claim-qr-card {

      width:
        min(
          100%,
          360px
        );

      margin:
        1rem
        auto
        0;

      padding:
        1rem;

      border:
        1px
        solid
        rgba(
          156,
          36,
          36,
          0.18
        );

      border-radius:
        16px;

      background:
        rgba(
          255,
          253,
          248,
          0.92
        );

      box-shadow:
        0
        10px
        28px
        rgba(
          72,
          35,
          20,
          0.1
        );

      text-align:
        center;
    }


    .claim-qr-label {

      display:
        inline-flex;

      margin-bottom:
        0.75rem;

      padding:
        5px
        10px;

      border-radius:
        999px;

      background:
        #fff1cf;

      color:
        #7a4a00;

      font-size:
        0.66rem;

      font-weight:
        900;

      letter-spacing:
        0.08em;
    }


    .claim-qr-shell {

      width:
        min(
          230px,
          72vw
        );

      margin:
        0
        auto;

      padding:
        10px;

      border:
        2px
        solid
        #eca520;

      border-radius:
        14px;

      background:
        #ffffff;
    }


    .claim-qr-shell img {

      display:
        block;

      width:
        100%;

      aspect-ratio:
        1;

      object-fit:
        contain;
    }


    .claim-qr-card p {

      margin:
        0.75rem
        0
        0;

      color:
        #6f6258;

      font-size:
        0.76rem;

      line-height:
        1.45;
    }


    .claim-verified-message {

      width:
        min(
          100%,
          440px
        );

      margin:
        0.9rem
        auto
        0;

      padding:
        10px
        12px;

      border:
        1px
        solid
        rgba(
          47,
          143,
          78,
          0.32
        );

      border-radius:
        10px;

      background:
        rgba(
          47,
          143,
          78,
          0.08
        );

      color:
        #2f7b47;

      font-size:
        0.76rem;

      font-weight:
        800;

      line-height:
        1.45;
    }


    .claimed-text {

      color:
        #2f7b47;
    }


    .unclaimed-text {

      color:
        #a46300;
    }


    .no-prize-title {

      color:
        #9c2424
        !important;

      font-weight:
        900
        !important;
    }

  `]
})
export class Bingo
  implements
    OnInit,
    OnDestroy {


  boothInitials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);

    if (parts.length === 0) {
      return 'B';
    }

    if (parts.length === 1) {
      if (/^[A-Z0-9]+$/.test(parts[0])) {
        return parts[0].slice(0, 6);
      }

      const capitalInitials = parts[0]
        .match(/[A-Z]/g)
        ?.join('')
        .slice(0, 5);

      if (capitalInitials && capitalInitials.length > 1) {
        return capitalInitials;
      }

      return parts[0].slice(0, 4).toUpperCase();
    }

    return parts
      .map(part => (/^\d/.test(part) ? part : part[0]))
      .join('')
      .replace(/[^A-Za-z0-9.]/g, '')
      .slice(0, 5)
      .toUpperCase();
  }


  wildcardLabel(booth: BingoBoothItem): string {
    const number = booth.booth_name.match(/\b([1-4])\s*$/)?.[1];
    return number ? `WILDCARD ${number}` : 'WILDCARD';
  }


  participantId =
    signal(
      ''
    );


  participantName =
    signal(
      'RSTW Guest'
    );


  participantCode =
    signal(
      ''
    );

  showParticipantCode = signal(false);
  participantQr = signal('');
  participantQrError = signal('');
  async openParticipantCode(): Promise<void> {
    this.participantQr.set('');
    this.participantQrError.set('');
    this.showParticipantCode.set(true);
    const code = this.participantCode();
    if (!code) return;
    try {
      this.participantQr.set(await QRCode.toDataURL(`RSTW-PARTICIPANT:${code}`, { width: 256, margin: 4, errorCorrectionLevel: 'M' }));
    } catch { this.participantQrError.set('QR unavailable. Show your participant code to event staff.'); }
  }


  private bypassRedirectStarted = false;


  booths =
    signal<
      BingoBoothItem[]
    >(
      []
    );


  displayBooths = computed(
    () => {

      const arranged = [
        ...this.booths()
      ];


      const centerpieceIndex =
        arranged.findIndex(
          booth =>
            booth.category ===
            'centerpiece'
        );


      if (
        centerpieceIndex < 0
        ||
        arranged.length < 5
      ) {
        return arranged;
      }


      const [centerpiece] =
        arranged.splice(
          centerpieceIndex,
          1
        );


      arranged.splice(
        4,
        0,
        centerpiece
      );


      return arranged;
    }
  );


  completedCount =
    signal(
      0
    );


  totalCount =
    signal(
      10
    );


  isLoading =
    signal(
      true
    );


  showScannerModal =
    signal(
      false
    );


  targetBooth =
    signal<
      BingoBoothItem | null
    >(
      null
    );


  private scannedQrValue =
    signal(
      ''
    );


  manualBoothQr = signal('');


  isScanning =
    signal(
      false
    );


  scanFeedback =
    signal<
      ScanFeedback | null
    >(
      null
    );


  cameraActive =
    signal(
      false
    );


  cameraError =
    signal<
      string | null
    >(
      null
    );


  triggerConfetti =
    signal(
      false
    );


  evaluationStatus =
    signal<
      EvaluationStatus | null
    >(
      null
    );

  bypassFlowComplete = computed(() => {
    const status = this.evaluationStatus();

    return Boolean(
      status?.evaluation_bypass_granted
      && status.evaluation_completed
      && status.wheel_spun
    );
  });

  loadingEvaluationStatus =
    signal(
      false
    );


  prizeStatus =
    signal<
      PrizeStatus | null
    >(
      null
    );


  private claimQrImage =
    signal(
      ''
    );


  private claimQrSourceValue =
    '';


  loadingPrizeStatus =
    signal(
      false
    );


  private html5Qr:
    Html5Qrcode | null =
      null;


  private handlingScan =
    false;
  private stopStatusPolling: (() => void) | null = null;
  private evaluationStatusRequest: Promise<void> | null = null;
  private prizeStatusRequest: Promise<void> | null = null;

  constructor(

    private router:
      Router,

    private route:
      ActivatedRoute

  ) {
  }


  async ngOnInit():
    Promise<void> {

    this.isLoading.set(
      true
    );


    const resumeToken =
      this
        .route
        .snapshot
        .queryParamMap
        .get(
          'resume'
        );


    /*
     * Restore Laravel participant identity.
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


        this.isLoading.set(
          false
        );


        await this.router.navigate(
          [
            '/'
          ]
        );


        return;
      }
    }


    const participantId =
      localStorage.getItem(
        'participant_id'
      );


    /*
     * Do not accidentally use somebody
     * else's participant ID.
     */
    if (!participantId) {

      this.isLoading.set(
        false
      );


      await this.router.navigate(
        [
          '/'
        ]
      );


      return;
    }


    this.participantId.set(
      participantId
    );


    this.participantName.set(
      localStorage.getItem(
        'participant_name'
      )
      ||
      'RSTW Guest'
    );


    this.participantCode.set(
      localStorage.getItem(
        'participant_code'
      )
      ||
      ''
    );


    await this.ensureResumeTokenInUrl();


    await this.loadBingoCard();
  }


  ngOnDestroy():
    void {

    void this.stopCamera();


    this.stopCompletionStatusRefresh();
  }


  /*
   * =====================================================
   * PARTICIPANT RESUME
   * =====================================================
   */

  private async restoreParticipant(
    token:
      string
  ):
    Promise<boolean> {

    try {

      const response =
        await fetch(
          `${API_BASE}/participants/resume`,
          {
            method:
              'POST',

            headers: {
              'Content-Type':
                'application/json',

              Accept:
                'application/json'
            },

            body:
              JSON.stringify(
                {
                  session_token:
                    token
                }
              )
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


      if (
        !data.participant_id
      ) {

        console.error(
          'Resume response has no participant_id.'
        );


        return false;
      }


      const id =
        String(
          data.participant_id
        );


      const code =
        String(
          data.participant_code
          ||
          ''
        );


      const name =
        String(
          data.name
          ||
          'RSTW Guest'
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
          ?
          String(
            data.session_token
          )
          :
          token
      );


      this.participantId.set(
        id
      );


      this.participantCode.set(
        code
      );


      this.participantName.set(
        name
      );


      return true;

    }
    catch (
      error
    ) {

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
      this
        .route
        .snapshot
        .queryParamMap
        .get(
          'resume'
        );


    if (
      currentToken ===
      token
    ) {
      return;
    }


    await this.router.navigate(
      [],
      {
        relativeTo:
          this.route,

        queryParams: {
          resume:
            token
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

      this.isLoading.set(
        false
      );


      return;
    }


    this.isLoading.set(
      true
    );


    try {

      const response =
        await fetch(
          `${API_BASE}/bingo-card?participant_id=${encodeURIComponent(
            participantId
          )}`,
          { headers: participantSessionHeaders({ Accept: 'application/json' }) }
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
        data.booth_assignments
        ??
        data.booths
        ??
        data;


      if (
        !Array.isArray(
          assignments
        )
      ) {

        console.error(
          'Unexpected Bingo response:',
          data
        );


        this.booths.set(
          []
        );


        this.completedCount.set(
          0
        );


        return;
      }


      const mapped:
        BingoBoothItem[] =

          assignments.map(
            (
              item:
                any
            ) => {

              const booth =
                item.booth
                ??
                item;


              const status:
                | 'assigned'
                | 'completed' =

                  item.status ===
                    'completed'

                  ||

                  !!item.completed_at

                    ?
                    'completed'

                    :
                    'assigned';


              return {

                id:
                  Number(
                    item.id
                    ??
                    booth.id
                    ??
                    0
                  ),


                booth_id:
                  Number(
                    booth.booth_id
                    ??
                    booth.id
                    ??
                    item.booth_id
                    ??
                    0
                  ),


                booth_name:
                  String(
                    booth.booth_name
                    ??
                    booth.name
                    ??
                    'Exhibitor Booth'
                  ),


                zone:
                  String(
                    booth.zone
                    ??
                    'No Zone'
                  ),


                category:
                  String(
                    booth.category
                    ??
                    'confirmed'
                  ),


                use_custom_logo:
                  Boolean(
                    booth.use_custom_logo
                  ),


                logo_url:
                  booth.use_custom_logo
                    ?
                  (
                    booth.logo_url
                    ??
                    null
                  )
                    :
                  null,


                status
              };
            }
          );


      this.booths.set(
        mapped
      );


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
        mapped.length
        ||
        10
      );


      /*
       * Once Bingo is complete:
       *
       * 1. Read Evaluation
       * 2. Read Wheel
       * 3. Read Prize Claim verification
       * 4. Read Physical Release
       */
      if (
        mapped.length > 0
        &&
        completed >=
          mapped.length
      ) {

        await this.refreshEvaluationStatus(
          false
        );


        await this.refreshPrizeStatus(
          false
        );


        const releaseStatus =
          this.prizeStatus()
            ?.releaseStatus;


        /*
         * Only poll while an actual prize is
         * still waiting for final release.
         */
        if (
          releaseStatus !==
            'RELEASED'
          &&
          releaseStatus !==
            'NO PRIZE'
        ) {

          this.startCompletionStatusRefresh();

        }
        else {

          this.stopCompletionStatusRefresh();
        }

    }
    else {

        await this.refreshEvaluationStatus(
          false
        );


        /* A bypassed participant still has an incomplete booth count, but
           may already have evaluated and won a prize. Do not clear that
           prize while its claim QR is being loaded. */
        if (
          this.evaluationStatus()
            ?.wheel_spun
        ) {
          await this.refreshPrizeStatus(
            false
          );
        }
        else {
          this.prizeStatus.set(
            null
          );

          await this.updateClaimQrImage(
            null
          );
        }


        /* Keep polling incomplete cards so an admin-authorized evaluation
           bypass takes effect on the participant's open page immediately. */
        this.startCompletionStatusRefresh();
      }

    }
    catch (
      error
    ) {

      console.error(
        'Failed to load bingo card:',
        error
      );

    }
    finally {

      this.isLoading.set(
        false
      );
    }
  }


  /*
   * =====================================================
   * EVALUATION STATUS
   * =====================================================
   */

  refreshEvaluationStatus(silent = false): Promise<void> {
    if (!this.evaluationStatusRequest) {
      this.evaluationStatusRequest = this.loadEvaluationStatus(silent).finally(() => { this.evaluationStatusRequest = null; });
    }
    return this.evaluationStatusRequest;
  }

  private async loadEvaluationStatus(
    silent:
      boolean =
        false
  ):
    Promise<void> {

    const participantId =
      this.participantId();


    if (!participantId) {
      return;
    }


    if (!silent) {

      this.loadingEvaluationStatus.set(
        true
      );
    }


    try {

      const response =
        await fetch(
          `${API_BASE}/participants/${encodeURIComponent(
            participantId
          )}/evaluation/status`,
          {
            headers: participantSessionHeaders({
              Accept:
                'application/json'
            })
          }
        );


      if (!response.ok) {

        console.error(
          'Evaluation status API returned:',
          response.status
        );


        return;
      }


      const data =
        await response.json();


      this.evaluationStatus.set({

        bingo_complete:
          Boolean(
            data.bingo_complete
          ),

        evaluation_allowed:
          Boolean(
            data.evaluation_allowed
            ?? data.bingo_complete
          ),

        evaluation_bypass_granted:
          Boolean(
            data.evaluation_bypass_granted
          ),


        evaluation_completed:
          Boolean(
            data.evaluation_completed
          ),


        spin_code:
          data.spin_code
            ?
          String(
            data.spin_code
          )
            :
          null,


        wheel_spun:
          Boolean(
            data.wheel_spun
          )
      });

      if (
        data.evaluation_bypass_granted
        && !data.evaluation_completed
        && !this.bypassRedirectStarted
      ) {
        this.bypassRedirectStarted = true;
        await this.router.navigate(['/evaluation']);
      }

      if (
        data.evaluation_bypass_granted
        && data.evaluation_completed
        && data.wheel_spun
      ) {
        void this.refreshPrizeStatus(true);
      }

    }
    catch (
      error
    ) {

      console.error(
        'Failed to load evaluation status:',
        error
      );

    }
    finally {

      if (!silent) {

        this.loadingEvaluationStatus.set(
          false
        );
      }
    }
  }


  /*
   * =====================================================
   * PRIZE CLAIM / RELEASE STATUS
   * =====================================================
   */

  refreshPrizeStatus(silent = false): Promise<void> {
    if (!this.prizeStatusRequest) {
      this.prizeStatusRequest = this.loadPrizeStatus(silent).finally(() => { this.prizeStatusRequest = null; });
    }
    return this.prizeStatusRequest;
  }

  private async loadPrizeStatus(
    silent:
      boolean =
        false
  ):
    Promise<void> {

    const participantId =
      this.participantId();


    if (!participantId) {
      return;
    }


    if (!silent) {

      this.loadingPrizeStatus.set(
        true
      );
    }


    try {

      /*
       * IMPORTANT:
       *
       * Correct endpoint is prize-status.
       *
       * NOT:
       * prize-claim-status
       */
      const response =
        await fetch(
          `${API_BASE}/participants/${encodeURIComponent(
            participantId
          )}/prize-status`,
          {
            headers: participantSessionHeaders({
              Accept:
                'application/json'
            })
          }
        );


      let data:
        any =
          {};


      try {

        data =
          await response.json();

      }
      catch {

        data =
          {};
      }


      if (!response.ok) {

        console.error(
          'Prize status API returned:',
          response.status,
          data
        );


        return;
      }


      /*
       * Read the NEW backend response.
       */
      this.prizeStatus.set({

        wheelSpun:
          Boolean(
            data.wheel_spun
          ),


        prize:
          data.prize
          ??
          null,


        prizeType:
          data.prize_type
          ??
          null,


        status:
          data.prize_status
          ??
          null,


        releasedAt:
          data.released_at
          ??
          null,


        verificationStatus:
          data.verification_status
          ??
          null,


        releaseStatus:
          data.release_status
          ??
          null,


        claimQrValue:
          data.claim_qr_value
          ??
          null
      });


      void this.updateClaimQrImage(
        data.claim_qr_value
        ??
        null
      );


      /*
       * RELEASED:
       * physical prize already handed over.
       *
       * NO PRIZE:
       * thank_you result.
       *
       * Neither requires further polling.
       */
      if (
        data.release_status ===
          'RELEASED'
        ||
        data.release_status ===
          'NO PRIZE'
      ) {

        this.stopCompletionStatusRefresh();
      }

    }
    catch (
      error
    ) {

      console.error(
        'Failed to load prize status:',
        error
      );

    }
    finally {

      if (!silent) {

        this.loadingPrizeStatus.set(
          false
        );
      }
    }
  }


  /**
   * Generate participant Prize Claim
   * QR image from backend QR value.
   */
  claimQrImageUrl():
    string {

    return this.claimQrImage();
  }


  private async updateClaimQrImage(
    value:
      string | null
  ):
    Promise<void> {

    if (!value) {
      this.claimQrSourceValue = '';
      this.claimQrImage.set('');
      return;
    }


    if (
      value === this.claimQrSourceValue
      &&
      this.claimQrImage()
    ) {
      return;
    }


    this.claimQrSourceValue = value;


    try {
      const image = await QRCode.toDataURL(
        value,
        {
          width: 360,
          margin: 2,
          errorCorrectionLevel: 'M'
        }
      );

      if (this.claimQrSourceValue === value) {
        this.claimQrImage.set(image);
      }
    }
    catch (error) {
      console.error('Could not generate prize claim QR:', error);
      this.claimQrImage.set('');
    }
  }


  /*
   * =====================================================
   * AUTOMATIC STATUS REFRESH
   * =====================================================
   */

  private startCompletionStatusRefresh(): void {
    if (this.stopStatusPolling) return;
    this.stopStatusPolling = startVisibilityPoller(async () => {
      await this.refreshEvaluationStatus(true);
      if ((this.totalCount() > 0 && this.completedCount() >= this.totalCount()) || this.bypassFlowComplete()) {
        await this.refreshPrizeStatus(true);
      }
    });
  }

  private stopCompletionStatusRefresh(): void {
    this.stopStatusPolling?.();
    this.stopStatusPolling = null;
  }

  /*
   * =====================================================
   * NAVIGATION
   * =====================================================
   */

  async goToEvaluation():
    Promise<void> {

    await this.router.navigate(
      [
        '/evaluation'
      ]
    );
  }

  isBypassedBooth(booth: BingoBoothItem): boolean {
    return booth.status !== 'completed' && this.bypassFlowComplete();
  }

  isAutoStamped(booth: BingoBoothItem): boolean {
    return booth.status === 'completed' && booth.completion_source === 'booth_inactive';
  }


  async goToSpin():
    Promise<void> {

    const spinCode =
      this.evaluationStatus()
        ?.spin_code;


    if (!spinCode) {

      alert(
        'Spin the Wheel is not ready yet. Please refresh the page.'
      );


      return;
    }


    await this.router.navigate(
      [
        '/spin'
      ],
      {
        queryParams: {
          code:
            spinCode
        }
      }
    );
  }


  /*
   * =====================================================
   * BOOTH QR SCANNER
   * =====================================================
   */

  openTargetedScanner(
    booth:
      BingoBoothItem
  ):
    void {

    if (this.isBypassedBooth(booth)) {
      return;
    }

    if (
      booth.status ===
      'completed'
    ) {

      alert(
        `Already Scanned! You already scanned ${booth.booth_name}. This stamp is already saved.`
      );


      return;
    }


    this.targetBooth.set(
      booth
    );


    this.scannedQrValue.set(
      ''
    );


    this.manualBoothQr.set(
      ''
    );


    this.scanFeedback.set(
      null
    );


    this.cameraError.set(
      null
    );


    this.showScannerModal.set(
      true
    );


    /*
     * Wait for #qr-reader to render.
     */
    setTimeout(
      () =>
        void this.startCamera(),
      150
    );
  }


  closeScanner():
    void {

    void this.stopCamera();


    this.showScannerModal.set(
      false
    );


    this.targetBooth.set(
      null
    );


    this.scanFeedback.set(
      null
    );


    this.cameraError.set(
      null
    );


    this.scannedQrValue.set(
      ''
    );


    this.manualBoothQr.set(
      ''
    );


    this.handlingScan =
      false;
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
        'Camera unavailable. Open the site using HTTPS or localhost and allow camera access.'
      );


      return;
    }


    this.handlingScan =
      false;


    try {

      const scanner =
        new Html5Qrcode(
          READER_ID,
          {
            verbose:
              false
          }
        );


      this.html5Qr =
        scanner;


      await scanner.start(

        {
          facingMode:
            'environment'
        },

        {
          fps:
            10,

          qrbox: {
            width:
              220,

            height:
              220
          }
        },

        (
          decodedText:
            string
        ) =>
          this.onCameraDecode(
            decodedText
          ),

        () => {
          /*
           * Normal frame without QR.
           */
        }
      );


      this.cameraActive.set(
        true
      );


      this.cameraError.set(
        null
      );

    }
    catch (
      error:
        any
    ) {

      console.error(
        'Camera start failed:',
        error
      );


      this.html5Qr =
        null;


      this.cameraActive.set(
        false
      );


      if (
        error?.name ===
        'NotAllowedError'
      ) {

        this.cameraError.set(
          'Camera permission denied. Please allow camera access.'
        );

      }
      else if (
        error?.name ===
        'NotFoundError'
      ) {

        this.cameraError.set(
          'No camera found on this device.'
        );

      }
      else {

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


    this.html5Qr =
      null;


    this.cameraActive.set(
      false
    );


    if (!scanner) {
      return;
    }


    try {

      await scanner.stop();

    }
    catch {
      /*
       * Already stopped.
       */
    }


    try {

      scanner.clear();

    }
    catch {
      /*
       * Ignore cleanup error.
       */
    }
  }


  private onCameraDecode(
    decodedText:
      string
  ):
    void {

    if (this.handlingScan) {
      return;
    }


    const scannedValue =
      decodedText.trim();


    if (!scannedValue) {
      return;
    }


    this.handlingScan =
      true;


    this.scannedQrValue.set(
      scannedValue
    );


    void this.stopCamera();


    void this.submitScan();
  }

  submitManualBoothQr(): void {
    const value = this.manualBoothQr().trim();

    if (!value || this.handlingScan || this.isScanning()) {
      return;
    }

    this.handlingScan = true;
    this.scannedQrValue.set(value);
    void this.stopCamera();
    void this.submitScan();
  }


  /*
   * =====================================================
   * BOOTH SCAN SUBMISSION
   * =====================================================
   */

  async submitScan():
    Promise<void> {

    const booth =
      this.targetBooth();


    const scannedCode =
      this.scannedQrValue()
        .trim();


    const participantId =
      this.participantId();


    if (
      !booth
      ||
      !scannedCode
      ||
      !participantId
    ) {

      return;
    }


    this.isScanning.set(
      true
    );


    this.scanFeedback.set(
      null
    );


    try {

      const response =
        await fetch(
          `${API_BASE}/scan/complete`,
          {
            method:
              'POST',

            headers: participantSessionHeaders({
              'Content-Type':
                'application/json',

              Accept:
                'application/json'
            }),

            body:
              JSON.stringify(
                {
                  participant_id:
                    Number(
                      participantId
                    ),

                  expected_booth_id:
                    booth.booth_id,

                  scanned_qr:
                    scannedCode
                }
              )
          }
        );


      let data:
        any =
          {};


      try {

        data =
          await response.json();

      }
      catch {

        data =
          {};
      }


      if (
        response.ok
        &&
        data.result ===
          'success'
      ) {

        this.scanFeedback.set({

          type:
            'success',

          title:
            '🎉 Stamp Confirmed!',

          message:
            data.message
            ??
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
            data.message
            ??
            `You already scanned ${
              data.booth_name
              ??
              booth.booth_name
            }. This stamp is already saved.`
        });


        this.retryCamera();


        return;
      }


      if (
        data.result ===
        'assigned_booth'
      ) {

        this.scanFeedback.set({

          type:
            'assigned_booth',

          title:
            '⚠️ Booth Already on Your Card',

          message:
            data.message
            ??
            'That booth is already one of your assigned Bingo booths. Please scan a different booth for this Wild Card.'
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
              data.scanned_booth_name
              ??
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


      if (
        data.result ===
        'wrong_zone'
      ) {

        this.scanFeedback.set({

          type:
            'invalid',

          title:
            '⚠️ Wrong Zone!',

          message:
            data.message
            ??
            `This Wild Card only accepts booths from ${data.expected_zone ?? 'its assigned zone'}.`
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
          data.message
          ??
          'The scanned QR code is invalid or unrecognized.'
      });


      this.retryCamera();

    }
    catch (
      error
    ) {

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

    }
    finally {

      this.isScanning.set(
        false
      );
    }
  }


  private retryCamera():
    void {

    setTimeout(
      () => {

        if (
          !this.showScannerModal()
        ) {
          return;
        }


        this.scannedQrValue.set(
          ''
        );


        this.handlingScan =
          false;


        void this.startCamera();

      },
      2000
    );
  }


  private launchConfetti():
    void {

    this.triggerConfetti.set(
      true
    );


    setTimeout(
      () =>
        this.triggerConfetti.set(
          false
        ),
      3000
    );
  }
}
