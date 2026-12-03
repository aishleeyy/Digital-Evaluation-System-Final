import { participantFetch } from '../core/system-pause';
import {
  CommonModule
} from '@angular/common';

import QRCode from 'qrcode';

import {
  Component,
  HostListener,
  OnDestroy,
  OnInit,
  computed,
  signal
} from '@angular/core';

import {
  ActivatedRoute,
  Router
} from '@angular/router';

import {
  environment
} from '../../environments/environment';
import { participantSessionHeaders } from '../core/participant-session';


const API_BASE =
  environment.apiBaseUrl;


interface SpinResult {

  won_prize:
    boolean;

  prize_name:
    string | null;

  claim_qr_value?:
    string | null;

  message:
    string;
}


interface WheelChoice {

  slot:
    number;

  prize_id?:
    number;

  label:
    string;
}

interface WheelPrizeLabel {
  key: string;
  label: string;
  slot: number;
}

interface ProbabilityOutcome { prize_id: number; name: string; available_quantity: number; weight: number; probability_percent: number; }

interface SpinStatusResponse {
  pool_message?: string | null;
  probability_distribution?: ProbabilityOutcome[];

  participant_code?:
    string;

  participation_mode?:
    'digital' | 'plan_b';

  eligible?:
    boolean;

  wheel_spun?:
    boolean;

  result_revealed?:
    boolean;

  result?:
    SpinResult | null;

  wheel_choices?:
    WheelChoice[];

  /*
   * Correct backend field.
   */
  choice_count?:
    number;

  message?:
    string;
}


interface SpinStartResponse {

  wheel_choices?: WheelChoice[];

  success?:
    boolean;

  already_spun?:
    boolean;

  message?:
    string;

  result_revealed?:
    boolean;

  reveal_after_ms?:
    number;

  result?:
    SpinResult | null;

  winning_slot?:
    number;

  /*
   * Correct backend field.
   */
  choice_count?:
    number;
}


@Component({
  selector:
    'app-spin',

  standalone:
    true,

  imports: [
    CommonModule
  ],

  templateUrl:
    './spin.html',

  styleUrls: [
    './spin.scss'
  ]
})
export class Spin
  implements
    OnInit,
    OnDestroy {


  private claimQrImage = signal('');

  private claimQrSourceValue = '';


  code =
    signal(
      ''
    );


  participantCode =
    signal(
      ''
    );

  planBMode =
    signal(false);

  leaving =
    signal(false);


  loading =
    signal(
      true
    );


  eligible =
    signal(
      false
    );


  spinning =
    signal(
      false
    );


  wheelSpun =
    signal(
      false
    );


  rotation =
    signal(
      0
    );


  result =
    signal<
      SpinResult | null
    >(
      null
    );


  probabilityDistribution = signal<ProbabilityOutcome[]>([]);
  poolMessage = signal<string | null>(null);
  error =
    signal<
      string | null
    >(
      null
    );


  /* Each remaining inventory unit becomes one wheel slice. */
  wheelChoices =
    signal<
      WheelChoice[]
    >(
      []
    );


  wheelChoiceCount =
    computed(
      () => {

        return this
          .wheelChoices()
          .length;
      }
    );

  wheelPrizeLabels = computed((): WheelPrizeLabel[] => {
    const choices = this.wheelChoices();
    return choices.map(choice => ({
      key: String(choice.slot),
      label: choice.label,
      slot: choice.slot,
    }));
  });

  prizeLabelFontSize(): number {
    const count = this.wheelChoiceCount();
    return count ? Math.max(3.5, Math.min(11, 1400 / count)) : 11;
  }

  wheelGradient =
    computed(
      () => {

        return this
          .buildWheelGradient();
      }
    );


  claimQrImageUrl(
    _value:
      string | null | undefined
  ):
    string {

    return this.claimQrImage();
  }


  private async updateClaimQrImage(
    value:
      string | null | undefined
  ):
    Promise<void> {

    if (!value) {
      this.claimQrSourceValue = '';
      this.claimQrImage.set('');
      return;
    }


    this.claimQrSourceValue = value;
    this.claimQrImage.set('');


    try {
      const image = await QRCode.toDataURL(
        value,
        {
          width: 300,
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


  private refreshTimer:
    ReturnType<
      typeof setInterval
    > | null =
      null;


  private readonly segmentColors:
    string[] = [

      '#ff6548',
      '#f5b04b',
      '#8fc7ee',
      '#ef5d6c',
      '#ffd46a',
      '#66c9e8',
      '#ec8e4c',
      '#a9c9f2',
      '#f27457',
      '#ecca75',
      '#77b9e8',
      '#f48a62'

    ];


  constructor(

    private route:
      ActivatedRoute,

    private router:
      Router

  ) {
  }


  @HostListener('window:system-resumed')
  onSystemResumed(): void {
    if (!this.spinning()) void this.loadStatus(true);
  }


  async ngOnInit():
    Promise<void> {

    this.planBMode.set(
      localStorage.getItem('participation_mode') === 'plan_b'
    );

    const code =
      String(
        this
          .route
          .snapshot
          .queryParamMap
          .get(
            'code'
          )
        ||
        ''
      ).trim();


    this.code.set(
      code
    );


    await this.loadStatus(
      false
    );


    if (
      !this.wheelSpun()
    ) {

      this.startAutoRefresh();
    }
  }


  ngOnDestroy():
    void {

    this.stopAutoRefresh();
  }


  /*
   * =====================================================
   * LOAD WHEEL STATUS
   * =====================================================
   */

  async loadStatus(
    silent:
      boolean =
        false
  ):
    Promise<void> {

    if (!silent) {

      this.loading.set(
        true
      );
    }


    if (
      !this.code()
    ) {

      this.error.set(
        'No Evaluation QR code was provided.'
      );


      this.loading.set(
        false
      );


      return;
    }


    try {

      const response =
        await participantFetch(
          `${API_BASE}/spin/status?code=${encodeURIComponent(
            this.code()
          )}`,
          {
            headers: participantSessionHeaders({
              Accept:
                'application/json'
            })
          }
        );


      let data:
        SpinStatusResponse;


      try {

        data =
          await response.json();

      }
      catch {

        data =
          {};
      }


      if (!response.ok) {

        if (!silent) {

          this.error.set(
            data.message
            ||
            'Invalid Evaluation QR code.'
          );
        }


        return;
      }


      this.error.set(
        null
      );


      this.probabilityDistribution.set(data.probability_distribution ?? []);
      this.poolMessage.set(data.pool_message ?? null);

      this.participantCode.set(
        String(
          data.participant_code
          ||
          ''
        )
      );


      /* The server-side participant record is authoritative. A device may
         retain an old Plan B flag from a previous kiosk participant. */
      const isPlanB =
        data.participation_mode ===
        'plan_b';

      this.planBMode.set(
        isPlanB
      );

      localStorage.setItem(
        'participation_mode',
        isPlanB ? 'plan_b' : 'digital'
      );


      this.eligible.set(
        Boolean(
          data.eligible
        )
      );


      this.wheelSpun.set(
        Boolean(
          data.wheel_spun
        )
      );


      const loadedResult =
        data.result
        ||
        null;


      this.result.set(
        loadedResult
      );


      void this.updateClaimQrImage(
        loadedResult
          ?.claim_qr_value
      );


      const choices:
        WheelChoice[] =

          Array.isArray(
            data.wheel_choices
          )
            ?
          data.wheel_choices
            :
          [];


      /*
       * Do not redraw the wheel while
       * it is actively spinning.
       */
      if (
        !this.spinning()
      ) {

        this.wheelChoices.set(
          choices
        );
      }


      if (
        this.wheelSpun()
      ) {

        this.stopAutoRefresh();
      }

    }
    catch (
      error
    ) {

      console.error(
        error
      );


      if (!silent) {

        this.error.set(
          'Unable to connect to the Spin the Wheel service.'
        );
      }

    }
    finally {

      if (!silent) {

        this.loading.set(
          false
        );
      }
    }
  }


  /*
   * =====================================================
   * SPIN
   * =====================================================
   */

  async spin():
    Promise<void> {

    if (
      this.spinning()
      ||
      this.wheelSpun()
      ||
      !this.eligible()
    ) {

      return;
    }


    if (
      this.wheelChoiceCount()
      <=
      0
    ) {

      this.error.set(
        'No active prizes are currently available.'
      );


      return;
    }


    this.stopAutoRefresh();


    this.spinning.set(
      true
    );


    this.error.set(
      null
    );


    this.result.set(
      null
    );


    void this.updateClaimQrImage(
      null
    );


    try {

      const response =
        await participantFetch(
          `${API_BASE}/spin`,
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
                  code:
                    this.code()
                }
              )
          }
        );


      let data:
        SpinStartResponse;


      try {

        data =
          await response.json();

      }
      catch {

        data =
          {};
      }


      if (!response.ok) {

        this.error.set(
          data.message
          ||
          'Spin failed.'
        );


        return;
      }


      /*
       * Backend says this code already spun.
       *
       * Never permit a second spin.
       */
      if (
        data.already_spun
      ) {

        await this.loadStatus(
          true
        );


        return;
      }


      // Use the exact pre-reservation layout returned by this draw. A fresh
      // status fetch can omit a prize whose last unit this participant just won.
      if (Array.isArray(data.wheel_choices) && data.wheel_choices.length > 0) {
        this.wheelChoices.set(data.wheel_choices);
      }

      const winningSlot =
        Number(
          data.winning_slot
          ||
          1
        );


      this.animateToSlot(
        winningSlot
      );


      const revealDelay =
        Number(
          data.reveal_after_ms
          ||
          4200
        );


      await this.delay(
        revealDelay
      );


      /*
       * Reload from backend after animation.
       *
       * Backend remains the source of truth.
       */
      const statusResponse =
        await participantFetch(
          `${API_BASE}/spin/status?code=${encodeURIComponent(
            this.code()
          )}`,
          {
            headers: participantSessionHeaders({
              Accept:
                'application/json'
            })
          }
        );


      let statusData:
        SpinStatusResponse;


      try {

        statusData =
          await statusResponse.json();

      }
      catch {

        statusData =
          {};
      }


      if (
        !statusResponse.ok
      ) {

        this.error.set(
          statusData.message
          ||
          'Unable to reveal the spin result.'
        );


        return;
      }


      this.wheelSpun.set(
        true
      );


      const revealedResult =
        statusData.result
        ||
        null;


      this.result.set(
        revealedResult
      );


      await this.updateClaimQrImage(
        revealedResult
          ?.claim_qr_value
      );


      this.stopAutoRefresh();

    }
    catch (
      error
    ) {

      console.error(
        error
      );


      this.error.set(
        'Network error while spinning.'
      );

    }
    finally {

      this.spinning.set(
        false
      );


      if (
        !this.wheelSpun()
      ) {

        this.startAutoRefresh();
      }
    }
  }


  backToBingo():
    void {

    this.stopAutoRefresh();

    if (this.leaving()) {
      return;
    }

    this.leaving.set(true);

    setTimeout(() => {

      if (this.planBMode()) {
        localStorage.removeItem('participant_id');
        localStorage.removeItem('participant_code');
        localStorage.removeItem('participant_name');
        localStorage.removeItem('participation_mode');
        void this.router.navigate(['/evaluation/plan-b']);
        return;
      }

      void this.router.navigate(['/bingo']);
    }, 260);
  }


  /*
   * =====================================================
   * WHEEL LABEL POSITIONS
   * =====================================================
   */

  choiceLeft(
    slot:
      number
  ):
    number {

    const count =
      this.wheelChoiceCount();


    if (
      count <= 0
    ) {

      return 50;
    }


    const sliceAngle =
      360
      /
      count;


    const middleAngle =
      (
        slot - 1
      )
      *
      sliceAngle
      +
      sliceAngle / 2;


    const radians =
      (
        middleAngle
        *
        Math.PI
      )
      /
      180;


    return (
      50
      +
      34
      *
      Math.sin(
        radians
      )
    );
  }


  choiceTop(
    slot:
      number
  ):
    number {

    const count =
      this.wheelChoiceCount();


    if (
      count <= 0
    ) {

      return 50;
    }


    const sliceAngle =
      360
      /
      count;


    const middleAngle =
      (
        slot - 1
      )
      *
      sliceAngle
      +
      sliceAngle / 2;


    const radians =
      (
        middleAngle
        *
        Math.PI
      )
      /
      180;


    return (
      50
      -
      34
      *
      Math.cos(
        radians
      )
    );
  }

  prizeLabelLeft(slot: number): number {
    const count = this.wheelChoiceCount();
    const angle = (((slot - 1) * (360 / count) + (360 / count) / 2) * Math.PI) / 180;
    return 50 + 39 * Math.sin(angle);
  }

  prizeLabelTop(slot: number): number {
    const count = this.wheelChoiceCount();
    const angle = (((slot - 1) * (360 / count) + (360 / count) / 2) * Math.PI) / 180;
    return 50 - 39 * Math.cos(angle);
  }

  prizeLabelTransform(slot: number): string {
    const count = this.wheelChoiceCount();
    const angle = (slot - 1) * (360 / count) + (360 / count) / 2;
    return `translate(-50%, -50%) rotate(${angle - 90}deg)`;
  }


  /*
   * =====================================================
   * WHEEL DESIGN
   * =====================================================
   */

  private buildWheelGradient():
    string {

    const count =
      this.wheelChoiceCount();


    if (
      count <= 0
    ) {

      return '#ead8bd';
    }


    const sliceAngle =
      360
      /
      count;


    const stops:
      string[] =
        [];


    for (
      let index = 0;
      index < count;
      index++
    ) {

      const start =
        index
        *
        sliceAngle;


      const end =
        (
          index + 1
        )
        *
        sliceAngle;


      const color =
        this.segmentColors[
          index
          %
          this.segmentColors.length
        ];


      stops.push(
        `${color} ${start}deg ${end}deg`
      );
    }


    return `conic-gradient(from 0deg, ${stops.join(', ')})`;
  }


  /*
   * =====================================================
   * WHEEL ANIMATION
   * =====================================================
   */

  private animateToSlot(
    slot:
      number
  ):
    void {

    const count =
      this.wheelChoiceCount();


    if (
      count <= 0
    ) {

      return;
    }


    const safeSlot =
      Math.min(
        Math.max(
          slot,
          1
        ),
        count
      );


    const sliceAngle =
      360
      /
      count;


    const middleAngle =
      (
        safeSlot - 1
      )
      *
      sliceAngle
      +
      sliceAngle / 2;


    /*
     * Pointer remains at top.
     *
     * Rotate selected slice to pointer.
     */
    const desiredRotation =
      (
        (
          360
          -
          middleAngle
        )
        %
        360
        +
        360
      )
      %
      360;


    const currentRotation =
      this.rotation();


    const currentNormalized =
      (
        (
          currentRotation
          %
          360
        )
        +
        360
      )
      %
      360;


    const finalAdjustment =
      (
        desiredRotation
        -
        currentNormalized
        +
        360
      )
      %
      360;


    const extraTurns =
      7
      +
      Math.floor(
        Math.random()
        *
        3
      );


    this.rotation.set(
      currentRotation
      +
      extraTurns
      *
      360
      +
      finalAdjustment
    );
  }


  /*
   * =====================================================
   * AUTO REFRESH
   * =====================================================
   */

  private startAutoRefresh():
    void {

    if (
      this.refreshTimer !==
      null
    ) {

      return;
    }


    this.refreshTimer =
      setInterval(
        () => {

          if (document.hidden) {
            return;
          }

          if (
            !this.spinning()
            &&
            !this.wheelSpun()
          ) {

            void this.loadStatus(
              true
            );
          }

        },
        10000
      );
  }


  private stopAutoRefresh():
    void {

    if (
      this.refreshTimer ===
      null
    ) {

      return;
    }


    clearInterval(
      this.refreshTimer
    );


    this.refreshTimer =
      null;
  }


  private delay(
    milliseconds:
      number
  ):
    Promise<void> {

    return new Promise(
      resolve => {

        setTimeout(
          resolve,
          milliseconds
        );
      }
    );
  }
}
