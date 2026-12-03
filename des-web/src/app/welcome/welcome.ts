import { participantFetch } from '../core/system-pause';
import {
  Component,
  HostListener,
  OnInit,
  signal
} from '@angular/core';

import {
  CommonModule
} from '@angular/common';

import {
  Router
} from '@angular/router';

import {
  environment
} from '../../environments/environment';

import {
  EventContextService,
  EventAvailabilityStatus
} from '../core/event-context';
import { participantSessionHeaders } from '../core/participant-session';


const API_BASE =
  environment.apiBaseUrl;


const DEVICE_ID_KEY =
  'des_device_id';

const DEVICE_ID_COOKIE =
  'des_device_id';


interface ParticipantIdentityResponse {

  participant_id:
    number;

  participant_code:
    string;

  event_id:
    number;

  session_token:
    string;

  name?:
    string | null;

  device_status?:
    string;

  identity_match?:
    | 'device_id'
    | 'fingerprint'
    | 'new'
    | 'session_token'
    | string
    | null;

  progress?: {
    completed:
      number;

    total:
      number;

    is_complete:
      boolean;
  };
}


@Component({
  selector:
    'app-welcome',

  standalone:
    true,

  imports: [
    CommonModule
  ],

  templateUrl:
    './welcome.html',

  styleUrls: [
    './welcome.scss'
  ]
})
export class Welcome implements OnInit {

  protected readonly loading =
    signal<boolean>(
      false
    );


  protected readonly errorMessage =
    signal<string | null>(
      null
    );

  protected readonly availability =
    signal<EventAvailabilityStatus | null>(
      null
    );


  constructor(
    private router:
      Router,

    private eventContext:
      EventContextService
  ) {
  }

  @HostListener('window:system-resumed')
  async onSystemResumed(): Promise<void> {
    const status = await this.eventContext.checkAvailability();
    this.availability.set(status);
    this.errorMessage.set(!status.is_available && status.message ? status.message : null);
  }


  async ngOnInit(): Promise<void> {
    const status = await this.eventContext.checkAvailability();
    this.availability.set(status);
    if (!status.is_available && status.message) {
      this.errorMessage.set(status.message);
    }
  }


  /**
   * Main participant entry.
   */
  protected async startBingo():
    Promise<void> {

    if (
      this.loading()
    ) {
      return;
    }


    this.loading.set(
      true
    );


    this.errorMessage.set(
      null
    );


    try {

      const avail = await this.eventContext.checkAvailability();
      this.availability.set(avail);
      if (!avail.is_available) {
        this.errorMessage.set(avail.message || 'The event is currently unavailable.');
        this.loading.set(false);
        return;
      }

      /*
       * Get the REAL currently-active
       * event from Laravel.
       *
       * Do not assume event 1.
       */
      const eventId =
        await this
          .eventContext
          .getActiveEventId();


      /*
       * Browser-specific persistent ID.
       */
      const deviceId =
        this.getOrCreateDeviceId();


      /*
       * Best-effort cross-browser
       * device fingerprint.
       */
      const hardwareId =
        this.buildCrossBrowserFingerprint();


      /*
       * Laravel determines whether this
       * is a returning participant.
       */
      const identity =
        await this.registerOrRecognize(
          eventId,
          deviceId,
          hardwareId
        );


      /*
       * Store the identity Laravel actually
       * returned.
       */
      this.storeIdentity(
        identity
      );


      /*
       * Laravel must reuse the participant's
       * existing Bingo Card when one exists.
       */
      const cardResponse =
        await this.generateBingoCard(
          String(
            identity.participant_id
          )
        );


      if (
        !cardResponse.ok
      ) {

        const message =
          await this.readApiMessage(
            cardResponse
          );


        throw new Error(
          message
          ||
          `Could not load Bingo card (${cardResponse.status})`
        );
      }


      /*
       * Include resume token so a page refresh
       * restores the SAME participant.
       */
      await this.router.navigate(
        [
          '/bingo'
        ],
        {
          queryParams: {
            resume:
              identity.session_token
          },

          replaceUrl:
            true
        }
      );

    }
    catch (
      error:
        any
    ) {

      console.error(
        'Unable to start Bingo:',
        error
      );


      this.errorMessage.set(
        error?.message
        ||
        'Unable to start. Please check the connection to the event server and try again.'
      );

    }
    finally {

      this.loading.set(
        false
      );
    }
  }


  /**
   * Register or recognize participant.
   */
  private async registerOrRecognize(
    eventId:
      number,

    deviceId:
      string,

    hardwareId:
      string
  ):
    Promise<ParticipantIdentityResponse> {

    const response =
      await participantFetch(
        `${API_BASE}/participants/register`,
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
                event_id:
                  eventId,

                device_id:
                  deviceId,

                hardware_id:
                  hardwareId
              }
            )
        }
      );


    /*
     * Ambiguous device:
     *
     * Backend deliberately refuses to
     * create another participant.
     */
    if (
      response.status ===
      409
    ) {

      const data =
        await this.safeJson(
          response
        );


      throw new Error(
        data?.message
        ||
        'This device could not be matched safely. No new participant was created. Please ask event staff for assistance.'
      );
    }


    if (
      !response.ok
    ) {

      const message =
        await this.readApiMessage(
          response
        );


      throw new Error(
        message
        ||
        `Registration failed (${response.status})`
      );
    }


    const identity =
      (await response.json()) as ParticipantIdentityResponse;


    if (
      !identity.participant_id
      ||
      !identity.participant_code
      ||
      !identity.session_token
    ) {

      throw new Error(
        'The event server returned an incomplete participant identity.'
      );
    }


    console.log(
      'Participant identity:',
      {
        participantId:
          identity.participant_id,

        participantCode:
          identity.participant_code,

        eventId:
          identity.event_id,

        match:
          identity.identity_match,

        progress:
          identity.progress
      }
    );


    return identity;
  }


  /**
   * Save Laravel participant identity.
   */
  private storeIdentity(
    identity:
      ParticipantIdentityResponse
  ):
    void {

    localStorage.setItem(
      'participant_id',

      String(
        identity.participant_id
      )
    );


    localStorage.setItem(
      'participant_code',

      identity.participant_code
    );


    localStorage.setItem(
      'des_participant_session',

      identity.session_token
    );


    /*
     * FIX:
     *
     * Laravel resume/register now returns
     * the participant name too.
     *
     * If this project is being used without
     * participant names, preserve the existing
     * display name rather than replacing it.
     */
    const participantName =
      String(
        identity.name
        ||
        localStorage.getItem(
          'participant_name'
        )
        ||
        'RSTW Guest'
      );


    localStorage.setItem(
      'participant_name',

      participantName
    );


    /* Entering through the Bingo registration flow always establishes a
       digital participant, replacing any stale Plan B kiosk flag. */
    localStorage.setItem(
      'participation_mode',
      'digital'
    );
  }


  /**
   * Request/reuse participant Bingo Card.
   */
  private async generateBingoCard(
    participantId:
      string
  ):
    Promise<Response> {

    return participantFetch(
      `${API_BASE}/bingo-card/generate`,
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
                )
            }
          )
      }
    );
  }


  /**
   * =====================================================
   * BROWSER DEVICE ID
   * =====================================================
   */

  private getOrCreateDeviceId():
    string {

    let deviceId =
      localStorage.getItem(
        DEVICE_ID_KEY
      )
      ||
      this.readCookie(
        DEVICE_ID_COOKIE
      );


    if (!deviceId) {

      if (
        typeof crypto !==
          'undefined'
        &&
        typeof crypto.randomUUID ===
          'function'
      ) {

        deviceId =
          crypto.randomUUID();

      }
      else {

        deviceId =
          `dev-${Date.now()}-${Math.random()
            .toString(36)
            .slice(2)}-${Math.random()
            .toString(36)
            .slice(2)}`;
      }
    }


    localStorage.setItem(
      DEVICE_ID_KEY,
      deviceId
    );


    this.writeCookie(
      DEVICE_ID_COOKIE,
      deviceId,
      400
    );


    return deviceId;
  }


  /**
   * =====================================================
   * CROSS-BROWSER DEVICE FINGERPRINT
   * =====================================================
   *
   * Best-effort only.
   *
   * NOT:
   *
   * MAC address
   * IMEI
   * serial number
   */

  private buildCrossBrowserFingerprint():
    string {

    const width =
      Number(
        window.screen?.width
        ||
        0
      );


    const height =
      Number(
        window.screen?.height
        ||
        0
      );


    const shortSide =
      Math.min(
        width,
        height
      );


    const longSide =
      Math.max(
        width,
        height
      );


    const pixelRatio =
      this.roundNumber(
        window.devicePixelRatio
        ||
        1,

        2
      );


    const colorDepth =
      Number(
        window.screen?.colorDepth
        ||
        0
      );


    const touchPoints =
      Number(
        navigator.maxTouchPoints
        ||
        0
      );


    const cores =
      Number(
        navigator.hardwareConcurrency
        ||
        0
      );


    const timezone =
      this.safeTimezone();


    const language =
      this.normalizedLanguage();


    const platform =
      this.platformFamily();


    const osVersion =
      this.osVersionFamily();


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
    ].join(
      '|'
    );


    return fingerprint.slice(
      0,
      255
    );
  }


  /**
   * Normalize OS/platform family.
   */
  private platformFamily():
    string {

    const ua =
      navigator.userAgent
        .toLowerCase();


    const platform =
      (
        navigator.platform
        ||
        ''
      ).toLowerCase();


    if (
      /iphone|ipad|ipod/.test(
        ua
      )
      ||
      (
        platform ===
          'macintel'
        &&
        navigator.maxTouchPoints >
          1
      )
    ) {
      return 'ios';
    }


    if (
      /android/.test(
        ua
      )
    ) {
      return 'android';
    }


    if (
      /win/.test(
        platform
      )
      ||
      /windows/.test(
        ua
      )
    ) {
      return 'windows';
    }


    if (
      /mac/.test(
        platform
      )
      ||
      /macintosh/.test(
        ua
      )
    ) {
      return 'macos';
    }


    if (
      /linux/.test(
        platform
      )
      ||
      /linux/.test(
        ua
      )
    ) {
      return 'linux';
    }


    return 'other';
  }


  /**
   * OS family/version only.
   *
   * Browser version is intentionally excluded.
   */
  private osVersionFamily():
    string {

    const ua =
      navigator.userAgent;


    const ios =
      ua.match(
        /OS\s(\d+)[._](\d+)/i
      );


    if (ios) {
      return `ios-${ios[1]}.${ios[2]}`;
    }


    const android =
      ua.match(
        /Android\s(\d+)(?:\.(\d+))?/i
      );


    if (android) {

      return `android-${android[1]}.${android[2] || '0'}`;
    }


    const windows =
      ua.match(
        /Windows NT\s([0-9.]+)/i
      );


    if (windows) {
      return `windows-${windows[1]}`;
    }


    const mac =
      ua.match(
        /Mac OS X\s(\d+)[._](\d+)/i
      );


    if (mac) {
      return `macos-${mac[1]}.${mac[2]}`;
    }


    return 'unknown';
  }


  private normalizedLanguage():
    string {

    const language =
      navigator.language
      ||
      navigator.languages?.[0]
      ||
      'unknown';


    return language
      .toLowerCase();
  }


  private safeTimezone():
    string {

    try {

      return Intl
        .DateTimeFormat()
        .resolvedOptions()
        .timeZone
        ||
        'unknown';

    }
    catch {

      return 'unknown';
    }
  }


  private roundNumber(
    value:
      number,

    decimals:
      number
  ):
    string {

    const factor =
      Math.pow(
        10,
        decimals
      );


    return String(
      Math.round(
        value
        *
        factor
      )
      /
      factor
    );
  }


  private readCookie(
    name:
      string
  ):
    string | null {

    const escapedName =
      name.replace(
        /[.*+?^${}()|[\]\\]/g,
        '\\$&'
      );


    const match =
      document.cookie.match(
        new RegExp(
          `(?:^|; )${escapedName}=([^;]*)`
        )
      );


    if (!match) {
      return null;
    }


    try {

      return decodeURIComponent(
        match[1]
      );

    }
    catch {

      return match[1];
    }
  }


  private writeCookie(
    name:
      string,

    value:
      string,

    days:
      number
  ):
    void {

    const expires =
      new Date(
        Date.now()
        +
        days
        *
        86400000
      ).toUTCString();


    document.cookie =
      `${name}=${encodeURIComponent(value)}; `
      +
      `expires=${expires}; `
      +
      `path=/; `
      +
      `SameSite=Lax`;
  }


  private async readApiMessage(
    response:
      Response
  ):
    Promise<string | null> {

    const data =
      await this.safeJson(
        response
      );


    if (
      data
      &&
      typeof data.message ===
        'string'
    ) {
      return data.message;
    }


    return null;
  }


  private async safeJson(
    response:
      Response
  ):
    Promise<any> {

    try {

      return await response.json();

    }
    catch {

      return null;
    }
  }
}
