import {
  CommonModule
} from '@angular/common';

import {
  Component,
  OnDestroy,
  OnInit,
  signal
} from '@angular/core';

import {
  FormsModule
} from '@angular/forms';

import {
  Html5Qrcode
} from 'html5-qrcode';

import {
  environment
} from '../../../environments/environment';

import {
  EventContextService
} from '../../core/event-context';

import {
  AuthorizationScanner
} from '../authorization-scanner/authorization-scanner';

import {
  AdminAuthorizationService
} from '../../core/admin-authorization.service';


const API_BASE =
  environment.apiBaseUrl;

const PRIZE_READER_ID =
  'prize-claim-reader';


type VerificationStatus =
  | 'CLAIMED'
  | 'UNCLAIMED'
  | 'NO PRIZE'
  | '—';


type PrizeReleaseStatus =
  | 'PENDING'
  | 'RELEASED'
  | 'NO PRIZE'
  | '—';


interface PrizeFlowStatus {

  participant_id:
    number;

  participant_code:
    string;

  wheel_spun:
    boolean;

  prize_name:
    string | null;

  prize_type:
    string | null;

  verification_status:
    VerificationStatus;

  release_status:
    PrizeReleaseStatus;

  released_at:
    string | null;
}


interface ParticipantListRow {

  id:
    number;

  participant_code:
    string;

  created_at:
    string;

  registered_event_day_id:
    number | null;

  participation_mode?:
    'digital' | 'plan_b';

  completed:
    number;

  total:
    number;

  evaluation_bypass_granted?:
    boolean;

  has_evaluation?:
    boolean;

  wheel_spun?:
    boolean;

  spin_prize?:
    string | null;

  device_id_short?:
    string | null;

  first_ip_address?:
    string | null;

  last_ip_address?:
    string | null;

  prize_name?:
    string | null;

  verification_status?:
    VerificationStatus;

  release_status?:
    PrizeReleaseStatus;

  released_at?:
    string | null;
}


interface PreviousParticipation {

  participant_code:
    string;

  event_name:
    string | null;

  completed_booths:
    number;

  required_booths:
    number;

  completed:
    boolean;

  registered_at:
    string;
}


interface DeviceHistory {

  participation_status:
    | 'first'
    | 'returning'
    | 'completed_previously'
    | null;

  previous_participation:
    PreviousParticipation | null;
}


interface ParticipantDetail {

  participant: {

    id:
      number;

    participant_code:
      string;

    event_day: {

      day_number:
        number;

      status:
        string;

    } | null;

    device_status:
      string;

    device_id:
      string | null;

    device_id_short:
      string | null;

    first_ip_address?:
      string | null;

    last_ip_address?:
      string | null;
  };


  progress: {

    completed:
      number;

    total:
      number;

    is_complete:
      boolean;
  };


  booths:
    Array<{

      booth_id:
        number;

      booth_name:
        string;

      zone:
        string;

      category:
        string;

      status:
        'assigned'
        |
        'completed';

      completed_at:
        string | null;
    }>;


  device_history:
    DeviceHistory;


  evaluation?: {

    id:
      number;

    submitted_at:
      string;

  } | null;

  evaluation_bypass?: {
    granted: boolean;
    granted_at: string | null;
    granted_by: number | null;
  };


  spin?: {

    eligible:
      boolean;

    wheel_spun:
      boolean;

    prize_name:
      string | null;

    prize_type:
      string | null;

    claim_status:
      string | null;
  };


  prize: {

    name:
      string | null;

    status:
      string;

    released_at:
      string | null;

  } | null;


  prize_release_locked_reason:
    string | null;
}


interface PrizeVerifyResponse {

  verified?:
    boolean;

  already_verified?:
    boolean;

  message?:
    string;

  participant_id?:
    number;

  participant_code?:
    string;

  prize_name?:
    string;

  verification_status?:
    VerificationStatus;
}


interface ReleaseResponse {

  released?:
    boolean;

  already_released?:
    boolean;

  message?:
    string;

  participant_id?:
    number;

  participant_code?:
    string;

  prize_name?:
    string;

  verification_status?:
    VerificationStatus;

  release_status?:
    PrizeReleaseStatus;

  released_at?:
    string | null;
}


@Component({

  selector:
    'app-admin-participants',

  standalone:
    true,

  imports: [
    CommonModule,
    FormsModule,
    AuthorizationScanner
  ],

  templateUrl:
    './participants.html',

  styleUrls: [
    './participants.scss'
  ]
})
export class Participants
  implements OnInit, OnDestroy {


  participants =
    signal<
      ParticipantListRow[]
    >(
      []
    );


  loadingList =
    signal(
      true
    );

  participantPage = signal(1);
  participantLastPage = signal(1);
  participantTotal = signal(0);


  dayNumberById =
    signal<
      Record<
        number,
        number
      >
    >(
      {}
    );


  lookupCode =
    signal(
      ''
    );


  lookupError =
    signal<
      string | null
    >(
      null
    );


  lookupLoading =
    signal(
      false
    );


  selectedDetail =
    signal<
      ParticipantDetail | null
    >(
      null
    );


  selectedFlowStatus =
    signal<
      PrizeFlowStatus | null
    >(
      null
    );


  copiedFeedback =
    signal<
      string | null
    >(
      null
    );


  /*
  |--------------------------------------------------------------------------
  | PRIZE CLAIM SCANNER
  |--------------------------------------------------------------------------
  */

  showPrizeScanner =
    signal(
      false
    );


  prizeScannerBusy =
    signal(
      false
    );


  prizeScannerMessage =
    signal<
      string | null
    >(
      null
    );


  prizeScannerError =
    signal<
      string | null
    >(
      null
    );


  manualPrizeQr =
    '';


  private prizeQrScanner:
    Html5Qrcode | null =
      null;


  private handlingPrizeScan =
    false;

  private participantRefreshTimer:
    ReturnType<typeof setInterval> | null =
      null;

  private participantListRequestInFlight = false;


  /*
  |--------------------------------------------------------------------------
  | RELEASE CONFIRMATION
  |--------------------------------------------------------------------------
  */

  releaseConfirmRow =
    signal<
      ParticipantListRow | null
    >(
      null
    );


  releaseConfirmBusy =
    signal(
      false
    );


  releaseConfirmError =
    signal<
      string | null
    >(
      null
    );

  showEvaluationBypassScanner = signal(false);
  evaluationBypassBusy = signal(false);
  evaluationBypassError = signal<string | null>(null);
  evaluationBypassMessage = signal<string | null>(null);


  constructor(
    private eventContext:
      EventContextService,
    private authorizationService:
      AdminAuthorizationService
  ) {
  }

  requestEvaluationBypass(): void {
    const detail = this.selectedDetail();

    if (
      !detail
      || detail.progress.is_complete
      || detail.evaluation
      || detail.evaluation_bypass?.granted
    ) {
      return;
    }

    this.evaluationBypassError.set(null);
    this.evaluationBypassMessage.set(null);
    this.showEvaluationBypassScanner.set(true);
  }

  closeEvaluationBypassScanner(): void {
    if (!this.evaluationBypassBusy()) {
      this.showEvaluationBypassScanner.set(false);
    }
  }

  async grantEvaluationBypass(ticket: string): Promise<void> {
    const detail = this.selectedDetail();
    this.showEvaluationBypassScanner.set(false);

    if (!detail) {
      return;
    }

    this.evaluationBypassBusy.set(true);
    this.evaluationBypassError.set(null);
    this.evaluationBypassMessage.set(null);

    try {
      const response = await fetch(
        `${API_BASE}/admin/participants/${detail.participant.id}/evaluation-bypass`,
        {
          method: 'POST',
          headers: this.authorizationService.protectedHeaders(ticket, true)
        }
      );

      const data = await response.json().catch(() => ({}));

      if (!response.ok) {
        throw new Error(data.message || 'Unable to grant evaluation access.');
      }

      this.evaluationBypassMessage.set(
        data.message || 'Participant may now proceed to the evaluation.'
      );

      await this.checkParticipant();
      await this.fetchParticipantsList(true);
    } catch (error) {
      this.evaluationBypassError.set(
        error instanceof Error
          ? error.message
          : 'Unable to grant evaluation access.'
      );
    } finally {
      this.evaluationBypassBusy.set(false);
    }
  }


  ngOnInit():
    void {

    void this.fetchEventDays();

    void this.fetchParticipantsList();

    this.participantRefreshTimer =
      setInterval(
        () => {
          if (!document.hidden) {
            void this.fetchParticipantsList(true);
          }
        },
        15000
      );
  }


  ngOnDestroy():
    void {

    if (this.participantRefreshTimer) {
      clearInterval(this.participantRefreshTimer);
    }

    void this.stopPrizeClaimCamera();
  }


  /*
  |--------------------------------------------------------------------------
  | HEADERS
  |--------------------------------------------------------------------------
  */

  private headers(
    json = false
  ):
    HeadersInit {

    const headers:
      Record<
        string,
        string
      > = {

        Authorization:
          `Bearer ${
            localStorage.getItem(
              'admin_token'
            )
            ||
            ''
          }`,

        Accept:
          'application/json'
      };


    if (
      json
    ) {

      headers[
        'Content-Type'
      ] =
        'application/json';
    }


    return headers;
  }


  /*
  |--------------------------------------------------------------------------
  | EVENT DAYS
  |--------------------------------------------------------------------------
  */

  async fetchEventDays():
    Promise<void> {

    try {

      const eventId =
        await this
          .eventContext
          .getActiveEventId();


      const response =
        await fetch(

          `${API_BASE}/admin/event-days?event_id=${eventId}`,

          {
            headers:
              this.headers()
          }
        );


      if (
        !response.ok
      ) {

        return;
      }


      const days:
        Array<{
          id:
            number;

          day_number:
            number;
        }> =
          await response.json();


      const map:
        Record<
          number,
          number
        > =
          {};


      for (
        const day
        of
        days
      ) {

        map[
          day.id
        ] =
          day.day_number;
      }


      this.dayNumberById.set(
        map
      );

    }
    catch (
      error
    ) {

      console.error(
        'Failed to load event days:',
        error
      );
    }
  }


  dayLabelFor(
    eventDayId:
      number | null
  ):
    string {

    if (
      !eventDayId
    ) {

      return '—';
    }


    const dayNumber =
      this
        .dayNumberById()[
          eventDayId
        ];


    return dayNumber
      ?
      `Day ${dayNumber}`
      :
      '—';
  }


  /*
  |--------------------------------------------------------------------------
  | PARTICIPANTS
  |--------------------------------------------------------------------------
  */

  async fetchParticipantsList(
    silent = false
  ):
    Promise<void> {

    if (this.participantListRequestInFlight) {
      return;
    }

    this.participantListRequestInFlight = true;

    if (!silent) {
      this.loadingList.set(true);
    }


    try {

      const eventId =
        await this
          .eventContext
          .getActiveEventId();


      const response =
        await fetch(

          `${API_BASE}/admin/participants?event_id=${eventId}&page=${this.participantPage()}&per_page=50`,

          {
            headers:
              this.headers()
          }
        );


      if (
        !response.ok
      ) {

        console.error(
          'Participant list request failed:',
          response.status
        );


        return;
      }


      const data =
        await response.json();


      const rows:
        ParticipantListRow[] =
          Array.isArray(
            data
          )
            ?
            data
            :
            (Array.isArray(data?.data) ? data.data : []);

      this.participantPage.set(Number(data?.current_page || 1));
      this.participantLastPage.set(Number(data?.last_page || 1));
      this.participantTotal.set(Number(data?.total ?? rows.length));


      this.participants.set(
        rows
      );

    }
    catch (
      error
    ) {

      console.error(
        'Failed to load participants:',
        error
      );

    }
    finally {

      this.participantListRequestInFlight = false;

      if (!silent) {
        this.loadingList.set(false);
      }
    }
  }

  async changeParticipantPage(page: number): Promise<void> {
    const target = Math.min(Math.max(page, 1), this.participantLastPage());
    if (target === this.participantPage()) return;
    this.participantPage.set(target);
    await this.fetchParticipantsList();
  }


  private async fetchFlowStatus(
    participantId:
      number
  ):
    Promise<
      PrizeFlowStatus | null
    > {

    try {

      const response =
        await fetch(

          `${API_BASE}/admin/participants/${participantId}/prize-flow-status`,

          {
            headers:
              this.headers()
          }
        );


      if (
        !response.ok
      ) {

        return null;
      }


      return await response.json();

    }
    catch (
      error
    ) {

      console.error(
        'Unable to load prize flow status:',
        error
      );


      return null;
    }
  }


  /*
  |--------------------------------------------------------------------------
  | LOOKUP
  |--------------------------------------------------------------------------
  */

  async checkParticipant():
    Promise<void> {

    const code =
      this
        .lookupCode()
        .trim()
        .toUpperCase();


    if (
      !code
    ) {

      return;
    }


    this.lookupCode.set(
      code
    );


    this.lookupError.set(
      null
    );


    this.lookupLoading.set(
      true
    );


    this.selectedFlowStatus.set(
      null
    );


    try {

      const eventId =
        await this
          .eventContext
          .getActiveEventId();


      const response =
        await fetch(

          `${API_BASE}/admin/participants/lookup?event_id=${eventId}&code=${encodeURIComponent(code)}`,

          {
            headers:
              this.headers()
          }
        );


      if (
        response.status
        ===
        404
      ) {

        this.lookupError.set(
          'No participant found for that code.'
        );


        this.selectedDetail.set(
          null
        );


        return;
      }


      if (
        !response.ok
      ) {

        this.lookupError.set(
          'Lookup failed. Please try again.'
        );


        return;
      }


      const detail:
        ParticipantDetail =
          await response.json();


      this.selectedDetail.set(
        detail
      );


      this.selectedFlowStatus.set(

        await this.fetchFlowStatus(
          detail.participant.id
        )
      );

    }
    catch (
      error
    ) {

      console.error(
        error
      );


      this.lookupError.set(
        'Network error while looking up participant.'
      );

    }
    finally {

      this.lookupLoading.set(
        false
      );
    }
  }


  async openFromList(
    row:
      ParticipantListRow
  ):
    Promise<void> {

    this.lookupCode.set(
      row.participant_code
    );


    await this.checkParticipant();


    document
      .getElementById(
        'participant-detail-panel'
      )
      ?.scrollIntoView({
        behavior:
          'smooth',

        block:
          'start'
      });
  }


  closeDetail():
    void {

    this.selectedDetail.set(
      null
    );


    this.selectedFlowStatus.set(
      null
    );


    this.lookupCode.set(
      ''
    );


    this.lookupError.set(
      null
    );
  }


  /*
  |--------------------------------------------------------------------------
  | DISPLAY
  |--------------------------------------------------------------------------
  */

  prizeNameForRow(
    row:
      ParticipantListRow
  ):
    string {

    return (
      row.prize_name
      ??
      row.spin_prize
      ??
      '—'
    );
  }


  verificationForRow(
    row:
      ParticipantListRow
  ):
    VerificationStatus {

    return (
      row.verification_status
      ??
      '—'
    );
  }


  releaseForRow(
    row:
      ParticipantListRow
  ):
    PrizeReleaseStatus {

    return (
      row.release_status
      ??
      '—'
    );
  }


  detailPrizeName(
    detail:
      ParticipantDetail
  ):
    string {

    return (

      this
        .selectedFlowStatus()
        ?.prize_name

      ??

      detail
        .spin
        ?.prize_name

      ??

      detail
        .prize
        ?.name

      ??

      '—'
    );
  }


  detailVerification():
    VerificationStatus {

    return (
      this
        .selectedFlowStatus()
        ?.verification_status
      ??
      '—'
    );
  }


  detailReleaseStatus():
    PrizeReleaseStatus {

    return (
      this
        .selectedFlowStatus()
        ?.release_status
      ??
      '—'
    );
  }


  /*
  |--------------------------------------------------------------------------
  | DEVICE
  |--------------------------------------------------------------------------
  */

  async copyDeviceId(
    fullId:
      string
      |
      null
      |
      undefined
  ):
    Promise<void> {

    if (
      !fullId
    ) {

      return;
    }


    try {

      await navigator
        .clipboard
        .writeText(
          fullId
        );


      this.copiedFeedback.set(
        fullId
      );


      setTimeout(

        () =>
          this
            .copiedFeedback
            .set(
              null
            ),

        1500
      );

    }
    catch (
      error
    ) {

      console.error(
        'Clipboard copy failed:',
        error
      );
    }
  }


  participationStatusLabel(
    status:
      DeviceHistory[
        'participation_status'
      ]
  ):
    string {

    switch (
      status
    ) {

      case 'first':
        return 'FIRST PARTICIPATION';

      case 'returning':
        return 'RETURNING DEVICE';

      case 'completed_previously':
        return 'COMPLETED PREVIOUSLY';

      default:
        return '—';
    }
  }


  /*
  |--------------------------------------------------------------------------
  | PRIZE CLAIM QR SCANNER
  |--------------------------------------------------------------------------
  */

  openPrizeClaimScanner():
    void {

    this.prizeScannerMessage.set(
      null
    );


    this.prizeScannerError.set(
      null
    );


    this.manualPrizeQr =
      '';


    this.showPrizeScanner.set(
      true
    );


    setTimeout(

      () => {
        void this.startPrizeClaimCamera();
      },

      80
    );
  }


  async closePrizeClaimScanner():
    Promise<void> {

    await this.stopPrizeClaimCamera();


    this.showPrizeScanner.set(
      false
    );


    this.prizeScannerBusy.set(
      false
    );


    this.prizeScannerMessage.set(
      null
    );


    this.prizeScannerError.set(
      null
    );


    this.manualPrizeQr =
      '';


    this.handlingPrizeScan =
      false;
  }


  private async startPrizeClaimCamera():
    Promise<void> {

    if (
      !this.showPrizeScanner()
    ) {

      return;
    }


    try {

      await this.stopPrizeClaimCamera();


      this.prizeQrScanner =
        new Html5Qrcode(
          PRIZE_READER_ID
        );


      await this
        .prizeQrScanner
        .start(

          {
            facingMode:
              'environment'
          },

          {
            fps:
              10,

            qrbox: {
              width:
                250,

              height:
                250
            },

            aspectRatio:
              1
          },

          (
            decodedText:
              string
          ) => {

            if (
              !this.handlingPrizeScan
              &&
              !this.prizeScannerBusy()
            ) {

              void this.verifyPrizeQr(
                decodedText
              );
            }
          },

          () => {
            // normal frame with no QR
          }
        );

    }
    catch (
      error
    ) {

      console.error(
        'Prize QR camera error:',
        error
      );


      this.prizeScannerError.set(
        'Camera could not be started. You can still paste the QR value manually below.'
      );
    }
  }


  private async stopPrizeClaimCamera():
    Promise<void> {

    if (
      !this.prizeQrScanner
    ) {

      return;
    }


    try {

      if (
        this
          .prizeQrScanner
          .isScanning
      ) {

        await this
          .prizeQrScanner
          .stop();
      }

    }
    catch (
      error
    ) {

      console.warn(
        'Unable to stop Prize QR scanner cleanly:',
        error
      );
    }


    try {

      this
        .prizeQrScanner
        .clear();

    }
    catch {

      // nothing else required

    }


    this.prizeQrScanner =
      null;
  }


  async verifyManualPrizeQr():
    Promise<void> {

    const value =
      this
        .manualPrizeQr
        .trim();


    if (
      !value
    ) {

      return;
    }


    await this.verifyPrizeQr(
      value
    );
  }


  private async verifyPrizeQr(
    qrValue:
      string
  ):
    Promise<void> {

    if (
      this.handlingPrizeScan
      ||
      this.prizeScannerBusy()
    ) {

      return;
    }


    this.handlingPrizeScan =
      true;


    this.prizeScannerBusy.set(
      true
    );


    this.prizeScannerMessage.set(
      null
    );


    this.prizeScannerError.set(
      null
    );


    if (qrValue.trim().toUpperCase().startsWith('RSTW-PARTICIPANT:')) {
      try {
        const code = qrValue.trim().slice('RSTW-PARTICIPANT:'.length).trim().toUpperCase();
        if (!code) { this.prizeScannerError.set('This QR does not contain a participant code.'); return; }
        await this.stopPrizeClaimCamera();
        this.lookupCode.set(code);
        await this.checkParticipant();
        await this.closePrizeClaimScanner();
      } finally {
        this.handlingPrizeScan = false;
        this.prizeScannerBusy.set(false);
      }
      return;
    }

    try {

      const response =
        await fetch(

          `${API_BASE}/admin/prize-claims/verify`,

          {
            method:
              'POST',

            headers:
              this.headers(
                true
              ),

            body:
              JSON.stringify({
                qr_value:
                  qrValue
              })
          }
        );


      let data:
        PrizeVerifyResponse =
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
        !response.ok
      ) {

        this.prizeScannerError.set(

          data.message

          ||

          'Unable to verify this Prize Claim QR.'
        );


        return;
      }


      await this.stopPrizeClaimCamera();


      this.prizeScannerMessage.set(

        data.message

        ||

        `Prize claim verified for ${
          data.participant_code
          ||
          'participant'
        }.`
      );


      this.manualPrizeQr =
        '';


      await this.fetchParticipantsList();


      if (
        data.participant_code
      ) {

        this.lookupCode.set(
          data.participant_code
        );


        await this.checkParticipant();
      }

      setTimeout(
        () => void this.closePrizeClaimScanner(),
        650
      );

    }
    catch (
      error
    ) {

      console.error(
        error
      );


      this.prizeScannerError.set(
        'Network error while verifying the Prize Claim QR.'
      );

    }
    finally {

      this.prizeScannerBusy.set(
        false
      );


      this.handlingPrizeScan =
        false;
    }
  }


  /*
  |--------------------------------------------------------------------------
  | PHYSICAL PRIZE RELEASE
  |--------------------------------------------------------------------------
  */

  openReleaseConfirmation(
    row:
      ParticipantListRow,

    event:
      Event
  ):
    void {

    event.stopPropagation();


    if (
      this.releaseForRow(
        row
      )
      !==
      'PENDING'
    ) {

      return;
    }


    this.releaseConfirmError.set(
      null
    );


    this.releaseConfirmRow.set(
      row
    );
  }


  closeReleaseConfirmation():
    void {

    if (
      this.releaseConfirmBusy()
    ) {

      return;
    }


    this.releaseConfirmRow.set(
      null
    );


    this.releaseConfirmError.set(
      null
    );
  }


  async confirmPrizeRelease():
    Promise<void> {

    const row =
      this.releaseConfirmRow();


    if (
      !row
    ) {

      return;
    }


    this.releaseConfirmBusy.set(
      true
    );


    this.releaseConfirmError.set(
      null
    );


    try {

      const response =
        await fetch(

          `${API_BASE}/admin/participants/${row.id}/confirm-prize-release`,

          {
            method:
              'POST',

            headers:
              this.headers(
                true
              ),

            body:
              JSON.stringify(
                {}
              )
          }
        );


      let data:
        ReleaseResponse =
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
        !response.ok
      ) {

        this.releaseConfirmError.set(

          data.message

          ||

          'Unable to confirm prize release.'
        );


        return;
      }


      await this.fetchParticipantsList();


      if (
        this
          .selectedDetail()
          ?.participant
          .id
        ===
        row.id
      ) {

        this.selectedFlowStatus.set(

          await this.fetchFlowStatus(
            row.id
          )
        );
      }


      this.releaseConfirmRow.set(
        null
      );


      this.releaseConfirmError.set(
        null
      );

    }
    catch (
      error
    ) {

      console.error(
        error
      );


      this.releaseConfirmError.set(
        'Network error while confirming prize release.'
      );

    }
    finally {

      this.releaseConfirmBusy.set(
        false
      );
    }
  }


  /*
  |--------------------------------------------------------------------------
  | REPORTS
  |--------------------------------------------------------------------------
  */

  async download(
    format:
      'xlsx'
      |
      'pdf'
  ):
    Promise<void> {

    try {

      const eventId =
        await this
          .eventContext
          .getActiveEventId();


      const response =
        await fetch(

          `${API_BASE}/admin/reports/participants.${format}?event_id=${eventId}`,

          {
            headers:
              this.headers()
          }
        );


      if (
        !response.ok
      ) {

        window.alert(
          `Failed to download ${format.toUpperCase()} report.`
        );


        return;
      }


      const blob =
        await response.blob();


      const anchor =
        document.createElement(
          'a'
        );


      anchor.href =
        URL.createObjectURL(
          blob
        );


      anchor.download =
        `participants-report.${format}`;


      anchor.click();


      URL.revokeObjectURL(
        anchor.href
      );

    }
    catch (
      error
    ) {

      console.error(
        'Report download failed:',
        error
      );
    }
  }
}
