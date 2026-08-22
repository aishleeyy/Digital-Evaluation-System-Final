import { Component, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { Router } from '@angular/router';
import { environment } from '../../environments/environment';
import { EventContextService } from '../core/event-context';

const API_BASE = environment.apiBaseUrl;

const DEVICE_ID_KEY = 'des_device_id';
const DEVICE_ID_COOKIE = 'des_device_id';

interface ParticipantIdentityResponse {
  participant_id: number;
  participant_code: string;
  event_id: number;
  session_token: string;

  device_status?: string;

  identity_match?:
    | 'device_id'
    | 'fingerprint'
    | 'new'
    | 'session_token'
    | string
    | null;

  progress?: {
    completed: number;
    total: number;
    is_complete: boolean;
  };
}

@Component({
  selector: 'app-welcome',
  standalone: true,
  imports: [CommonModule],
  templateUrl: './welcome.html',
  styleUrls: ['./welcome.scss']
})
export class Welcome {
  protected readonly loading = signal<boolean>(false);
  protected readonly errorMessage = signal<string | null>(null);

  constructor(
    private router: Router,
    private eventContext: EventContextService
  ) {}

  /**
   * Main participant entry.
   *
   * Laravel decides whether this browser/device is:
   *
   * - an existing browser
   * - the same physical device using another browser
   * - a genuinely new participant
   * - an ambiguous fingerprint
   */
  protected async startBingo(): Promise<void> {
    if (this.loading()) {
      return;
    }

    this.loading.set(true);
    this.errorMessage.set(null);

    try {
      const eventId =
        await this.eventContext.getActiveEventId();

      /*
       * Browser-specific ID.
       *
       * Safari and Chrome will normally have
       * different values.
       */
      const deviceId =
        this.getOrCreateDeviceId();

      /*
       * Best-effort cross-browser device fingerprint.
       */
      const hardwareId =
        this.buildCrossBrowserFingerprint();

      /*
       * Ask Laravel whether this is an existing
       * participant or a new participant.
       */
      const identity =
        await this.registerOrRecognize(
          eventId,
          deviceId,
          hardwareId
        );

      /*
       * Store participant identity in THIS browser.
       */
      this.storeIdentity(identity);

      /*
       * Backend guarantees that an existing participant
       * does not receive a second Bingo card.
       */
      const cardResponse =
        await this.generateBingoCard(
          String(identity.participant_id)
        );

      if (!cardResponse.ok) {
        const message =
          await this.readApiMessage(cardResponse);

        throw new Error(
          message ||
          `Could not load Bingo card (${cardResponse.status})`
        );
      }

      /*
       * Automatically include the session token in
       * the Bingo URL.
       *
       * No manual token copying is required.
       */
      await this.router.navigate(
        ['/bingo'],
        {
          queryParams: {
            resume: identity.session_token
          },
          replaceUrl: true
        }
      );

    } catch (error: any) {
      console.error(
        'Unable to start Bingo:',
        error
      );

      this.errorMessage.set(
        error?.message ||
        'Unable to start. Please check the connection to the event server and try again.'
      );

    } finally {
      this.loading.set(false);
    }
  }

  /**
   * Register or recognize a participant.
   *
   * HTTP 201:
   * New participant.
   *
   * HTTP 200:
   * Existing participant recognized.
   *
   * HTTP 409:
   * Fingerprint is ambiguous.
   * Backend DOES NOT create another participant.
   */
  private async registerOrRecognize(
    eventId: number,
    deviceId: string,
    hardwareId: string
  ): Promise<ParticipantIdentityResponse> {

    const response =
      await fetch(
        `${API_BASE}/participants/register`,
        {
          method: 'POST',

          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json'
          },

          body: JSON.stringify({
            event_id: eventId,
            device_id: deviceId,
            hardware_id: hardwareId
          })
        }
      );

    /*
     * Device fingerprint matched more than one
     * existing participant.
     *
     * Important:
     * The server did NOT create another participant.
     */
    if (response.status === 409) {
      const data =
        await this.safeJson(response);

      throw new Error(
        data?.message ||
        'This device could not be matched safely. No new participant was created. Please ask event staff for assistance.'
      );
    }

    if (!response.ok) {
      const message =
        await this.readApiMessage(response);

      throw new Error(
        message ||
        `Registration failed (${response.status})`
      );
    }

    /*
     * FIX:
     *
     * Keep the awaited expression inside ()
     * before applying the TypeScript type assertion.
     */
    const identity =
      (await response.json()) as ParticipantIdentityResponse;

    if (
      !identity.participant_id ||
      !identity.participant_code ||
      !identity.session_token
    ) {
      throw new Error(
        'The event server returned an incomplete participant identity.'
      );
    }

    /*
     * Useful for testing.
     *
     * Open browser developer console and you can see:
     *
     * new
     * device_id
     * fingerprint
     */
    console.log(
      'Participant identity:',
      {
        participantId:
          identity.participant_id,

        participantCode:
          identity.participant_code,

        match:
          identity.identity_match,

        progress:
          identity.progress
      }
    );

    return identity;
  }

  /**
   * Save returned participant identity in the
   * current browser.
   */
  private storeIdentity(
    identity: ParticipantIdentityResponse
  ): void {

    localStorage.setItem(
      'participant_id',
      String(identity.participant_id)
    );

    localStorage.setItem(
      'participant_code',
      identity.participant_code
    );

    localStorage.setItem(
      'des_participant_session',
      identity.session_token
    );

    if (
      !localStorage.getItem(
        'participant_name'
      )
    ) {
      localStorage.setItem(
        'participant_name',
        'RSTW Guest'
      );
    }
  }

  /**
   * Request the participant Bingo card.
   *
   * The Laravel backend must reuse the existing
   * Bingo card if one already exists.
   */
  private async generateBingoCard(
    participantId: string
  ): Promise<Response> {

    return fetch(
      `${API_BASE}/bingo-card/generate`,
      {
        method: 'POST',

        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json'
        },

        body: JSON.stringify({
          participant_id:
            Number(participantId)
        })
      }
    );
  }

  /**
   * =====================================================
   * BROWSER DEVICE ID
   * =====================================================
   *
   * This ID persists inside the current browser.
   *
   * Safari and Chrome do NOT share this.
   */
  private getOrCreateDeviceId(): string {

    let deviceId =
      localStorage.getItem(
        DEVICE_ID_KEY
      ) ||
      this.readCookie(
        DEVICE_ID_COOKIE
      );

    if (!deviceId) {
      if (
        typeof crypto !== 'undefined' &&
        typeof crypto.randomUUID === 'function'
      ) {
        deviceId =
          crypto.randomUUID();

      } else {
        deviceId =
          `dev-${Date.now()}-${Math.random()
            .toString(36)
            .slice(2)}-${Math.random()
            .toString(36)
            .slice(2)}`;
      }
    }

    /*
     * Persist in both localStorage and cookie
     * for better same-browser recovery.
     */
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
   * BEST-EFFORT ONLY.
   *
   * This is NOT:
   *
   * - MAC address
   * - IMEI
   * - serial number
   * - guaranteed unique hardware identifier
   *
   * We intentionally avoid browser-specific values
   * where possible so Safari and Chrome have a better
   * chance of generating the same fingerprint.
   */
  private buildCrossBrowserFingerprint(): string {

    const width =
      Number(
        window.screen?.width || 0
      );

    const height =
      Number(
        window.screen?.height || 0
      );

    /*
     * Prevent portrait/landscape rotation from
     * changing the fingerprint.
     */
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
        window.devicePixelRatio || 1,
        2
      );

    const colorDepth =
      Number(
        window.screen?.colorDepth || 0
      );

    const touchPoints =
      Number(
        navigator.maxTouchPoints || 0
      );

    const cores =
      Number(
        navigator.hardwareConcurrency || 0
      );

    const timezone =
      this.safeTimezone();

    const language =
      this.normalizedLanguage();

    const platform =
      this.platformFamily();

    const osVersion =
      this.osVersionFamily();

    /*
     * Version prefix is important.
     *
     * If we change how the fingerprint is constructed
     * later, we can change v3 to v4.
     */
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

    /*
     * Backend validation allows max 255 characters.
     */
    return fingerprint.slice(
      0,
      255
    );
  }

  /**
   * Normalize OS/platform family.
   *
   * Chrome/Safari browser names are intentionally
   * not included.
   */
  private platformFamily(): string {

    const ua =
      navigator.userAgent.toLowerCase();

    const platform =
      (navigator.platform || '')
        .toLowerCase();

    /*
     * iPhone / iPad / iPod
     */
    if (
      /iphone|ipad|ipod/.test(ua) ||
      (
        platform === 'macintel' &&
        navigator.maxTouchPoints > 1
      )
    ) {
      return 'ios';
    }

    /*
     * Android
     */
    if (
      /android/.test(ua)
    ) {
      return 'android';
    }

    /*
     * Windows
     */
    if (
      /win/.test(platform) ||
      /windows/.test(ua)
    ) {
      return 'windows';
    }

    /*
     * macOS
     */
    if (
      /mac/.test(platform) ||
      /macintosh/.test(ua)
    ) {
      return 'macos';
    }

    /*
     * Linux
     */
    if (
      /linux/.test(platform) ||
      /linux/.test(ua)
    ) {
      return 'linux';
    }

    return 'other';
  }

  /**
   * Extract only operating-system family/version.
   *
   * Browser version is excluded.
   */
  private osVersionFamily(): string {

    const ua =
      navigator.userAgent;

    /*
     * iPhone/iPad.
     *
     * Example:
     * OS 18_6
     */
    const ios =
      ua.match(
        /OS\s(\d+)[._](\d+)/i
      );

    if (ios) {
      return `ios-${ios[1]}.${ios[2]}`;
    }

    /*
     * Android.
     */
    const android =
      ua.match(
        /Android\s(\d+)(?:\.(\d+))?/i
      );

    if (android) {
      return `android-${android[1]}.${android[2] || '0'}`;
    }

    /*
     * Windows.
     */
    const windows =
      ua.match(
        /Windows NT\s([0-9.]+)/i
      );

    if (windows) {
      return `windows-${windows[1]}`;
    }

    /*
     * macOS.
     */
    const mac =
      ua.match(
        /Mac OS X\s(\d+)[._](\d+)/i
      );

    if (mac) {
      return `macos-${mac[1]}.${mac[2]}`;
    }

    return 'unknown';
  }

  /**
   * Normalize language.
   */
  private normalizedLanguage(): string {

    const language =
      navigator.language ||
      navigator.languages?.[0] ||
      'unknown';

    return language.toLowerCase();
  }

  /**
   * Get timezone safely.
   */
  private safeTimezone(): string {

    try {
      return (
        Intl
          .DateTimeFormat()
          .resolvedOptions()
          .timeZone ||
        'unknown'
      );

    } catch {
      return 'unknown';
    }
  }

  /**
   * Normalize decimal values.
   */
  private roundNumber(
    value: number,
    decimals: number
  ): string {

    const factor =
      Math.pow(
        10,
        decimals
      );

    return String(
      Math.round(
        value * factor
      ) / factor
    );
  }

  /**
   * Read browser cookie.
   */
  private readCookie(
    name: string
  ): string | null {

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

    } catch {
      return match[1];
    }
  }

  /**
   * Write persistent browser cookie.
   */
  private writeCookie(
    name: string,
    value: string,
    days: number
  ): void {

    const expires =
      new Date(
        Date.now() +
        days * 86400000
      ).toUTCString();

    document.cookie =
      `${name}=${encodeURIComponent(value)}; ` +
      `expires=${expires}; ` +
      `path=/; ` +
      `SameSite=Lax`;
  }

  /**
   * Safely extract API message.
   */
  private async readApiMessage(
    response: Response
  ): Promise<string | null> {

    const data =
      await this.safeJson(
        response
      );

    if (
      data &&
      typeof data.message === 'string'
    ) {
      return data.message;
    }

    return null;
  }

  /**
   * JSON helper.
   */
  private async safeJson(
    response: Response
  ): Promise<any> {

    try {
      return await response.json();

    } catch {
      return null;
    }
  }
}