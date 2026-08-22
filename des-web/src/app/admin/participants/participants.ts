import {
  Component,
  OnInit,
  signal
} from '@angular/core';

import {
  CommonModule
} from '@angular/common';

import {
  FormsModule
} from '@angular/forms';

import {
  environment
} from '../../../environments/environment';

import {
  EventContextService
} from '../../core/event-context';


const API_BASE =
  environment.apiBaseUrl;


interface ParticipantListRow {

  id: number;

  participant_code: string;

  created_at: string;

  registered_event_day_id:
    number | null;

  completed: number;

  total: number;

  has_evaluation?: boolean;

  device_id_short:
    string | null;

  first_ip_address:
    string | null;

  last_ip_address:
    string | null;
}


interface PreviousParticipation {

  participant_code: string;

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

    id: number;

    participant_code:
      string;

    event_day: {
      day_number: number;
      status: string;
    } | null;

    device_status:
      string;

    device_id:
      string | null;

    device_id_short:
      string | null;

    first_ip_address:
      string | null;

    last_ip_address:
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


  booths: Array<{

    booth_id:
      number;

    booth_name:
      string;

    zone:
      string;

    category:
      string;

    status:
      | 'assigned'
      | 'completed';

    completed_at:
      string | null;
  }>;


  device_history:
    DeviceHistory;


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


@Component({

  selector:
    'app-admin-participants',

  standalone:
    true,

  imports: [
    CommonModule,
    FormsModule
  ],

  templateUrl:
    './participants.html',

  styleUrls: [
    './participants.scss'
  ]

})
export class Participants
  implements OnInit {


  participants =
    signal<ParticipantListRow[]>([]);


  loadingList =
    signal<boolean>(
      true
    );


  dayNumberById =
    signal<Record<number, number>>(
      {}
    );


  /*
   * Participant lookup.
   */
  lookupCode =
    signal<string>(
      ''
    );


  lookupError =
    signal<string | null>(
      null
    );


  lookupLoading =
    signal<boolean>(
      false
    );


  /*
   * Selected participant.
   */
  selectedDetail =
    signal<ParticipantDetail | null>(
      null
    );


  /*
   * Prize release.
   */
  releasingPrize =
    signal<boolean>(
      false
    );


  releaseError =
    signal<string | null>(
      null
    );


  releaseSuccess =
    signal<string | null>(
      null
    );


  prizeName =
    signal<string>(
      ''
    );


  /*
   * Copy feedback for device identifier / IP.
   */
  copiedFeedback =
    signal<string | null>(
      null
    );


  constructor(
    private eventContext:
      EventContextService
  ) {
  }


  ngOnInit():
    void {

    void this.fetchEventDays();

    void this.fetchParticipantsList();
  }


  /*
   * =====================================================
   * HEADERS
   * =====================================================
   */

  private headers(
    json = false
  ): HeadersInit {

    const headers:
      Record<string, string> = {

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


    if (json) {

      headers[
        'Content-Type'
      ] = 'application/json';
    }


    return headers;
  }


  /*
   * =====================================================
   * EVENT DAYS
   * =====================================================
   */

  async fetchEventDays():
    Promise<void> {

    try {

      const eventId =
        await this.eventContext
          .getActiveEventId();


      const response =
        await fetch(
          `${API_BASE}/admin/event-days?event_id=${eventId}`,
          {
            headers:
              this.headers()
          }
        );


      if (!response.ok) {

        console.error(
          'Failed to load event days:',
          response.status
        );

        return;
      }


      const days:
        Array<{
          id: number;
          day_number: number;
        }> =
          await response.json();


      const map:
        Record<number, number> = {};


      for (
        const day of days
      ) {

        map[
          day.id
        ] =
          day.day_number;
      }


      this.dayNumberById.set(
        map
      );

    } catch (error) {

      console.error(
        'Failed to load event days:',
        error
      );
    }
  }


  dayLabelFor(
    eventDayId:
      number | null
  ): string {

    if (!eventDayId) {

      return '—';
    }


    const dayNumber =
      this.dayNumberById()[
        eventDayId
      ];


    return dayNumber
      ? `Day ${dayNumber}`
      : '—';
  }


  /*
   * =====================================================
   * PARTICIPANTS LIST
   * =====================================================
   */

  async fetchParticipantsList():
    Promise<void> {

    this.loadingList.set(
      true
    );


    try {

      const eventId =
        await this.eventContext
          .getActiveEventId();


      const response =
        await fetch(
          `${API_BASE}/admin/participants?event_id=${eventId}`,
          {
            headers:
              this.headers()
          }
        );


      if (!response.ok) {

        console.error(
          'Failed to load participants:',
          response.status
        );

        return;
      }


      const rows:
        unknown =
          await response.json();


      if (
        !Array.isArray(
          rows
        )
      ) {

        this.participants.set(
          []
        );

        return;
      }


      const mapped:
        ParticipantListRow[] =
          rows.map(
            (
              row: any
            ): ParticipantListRow => ({

              id:
                Number(
                  row.id
                ),

              participant_code:
                String(
                  row.participant_code
                  ??
                  ''
                ),

              created_at:
                String(
                  row.created_at
                  ??
                  ''
                ),

              registered_event_day_id:
                row.registered_event_day_id
                  !== null
                  &&
                  row.registered_event_day_id
                  !== undefined
                    ? Number(
                        row.registered_event_day_id
                      )
                    : null,

              completed:
                Number(
                  row.completed
                  ??
                  0
                ),

              total:
                Number(
                  row.total
                  ??
                  0
                ),

              has_evaluation:
                Boolean(
                  row.has_evaluation
                  ??
                  false
                ),

              device_id_short:
                row.device_id_short
                  ? String(
                      row.device_id_short
                    )
                  : null,

              first_ip_address:
                row.first_ip_address
                  ? String(
                      row.first_ip_address
                    )
                  : null,

              last_ip_address:
                row.last_ip_address
                  ? String(
                      row.last_ip_address
                    )
                  : null
            })
          );


      this.participants.set(
        mapped
      );

    } catch (error) {

      console.error(
        'Failed to load participants:',
        error
      );

    } finally {

      this.loadingList.set(
        false
      );
    }
  }


  /*
   * =====================================================
   * PARTICIPANT LOOKUP
   * =====================================================
   */

  async checkParticipant():
    Promise<void> {

    const code =
      this.lookupCode()
        .trim()
        .toUpperCase();


    if (!code) {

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


    this.releaseError.set(
      null
    );


    this.releaseSuccess.set(
      null
    );


    this.prizeName.set(
      ''
    );


    try {

      const eventId =
        await this.eventContext
          .getActiveEventId();


      const response =
        await fetch(
          `${API_BASE}/admin/participants/lookup?event_id=${eventId}&code=${encodeURIComponent(
            code
          )}`,
          {
            headers:
              this.headers()
          }
        );


      if (
        response.status ===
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


      if (!response.ok) {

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


      /*
       * Preserve existing not-yet-released prize.
       */
      if (
        detail.prize?.name
        &&
        detail.prize.status
          !== 'RELEASED'
      ) {

        this.prizeName.set(
          detail.prize.name
        );
      }

    } catch (error) {

      console.error(
        error
      );


      this.lookupError.set(
        'Network error while looking up participant.'
      );

    } finally {

      this.lookupLoading.set(
        false
      );
    }
  }


  async openFromList(
    row: ParticipantListRow
  ): Promise<void> {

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


    this.lookupCode.set(
      ''
    );


    this.lookupError.set(
      null
    );


    this.releaseError.set(
      null
    );


    this.releaseSuccess.set(
      null
    );


    this.prizeName.set(
      ''
    );
  }


  /*
   * =====================================================
   * COPY
   * =====================================================
   */

  async copyValue(
    value:
      string | null
  ): Promise<void> {

    if (!value) {

      return;
    }


    try {

      await navigator.clipboard
        .writeText(
          value
        );


      this.copiedFeedback.set(
        value
      );


      setTimeout(
        () => {

          this.copiedFeedback.set(
            null
          );

        },
        1500
      );

    } catch (error) {

      console.error(
        'Clipboard copy failed:',
        error
      );
    }
  }


  async copyDeviceId(
    fullId:
      string | null
  ): Promise<void> {

    await this.copyValue(
      fullId
    );
  }


  /*
   * =====================================================
   * DEVICE HISTORY
   * =====================================================
   */

  participationStatusLabel(
    status:
      DeviceHistory[
        'participation_status'
      ]
  ): string {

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
   * =====================================================
   * PRIZE RELEASE
   * =====================================================
   */

  async releasePrize():
    Promise<void> {

    const detail =
      this.selectedDetail();


    if (!detail) {

      return;
    }


    if (
      !detail.progress
        .is_complete
    ) {

      this.releaseError.set(
        'Participant must complete all required booths before a prize can be released.'
      );

      return;
    }


    if (
      detail.prize?.status
        === 'RELEASED'
    ) {

      this.releaseError.set(
        'This participant has already received a prize.'
      );

      return;
    }


    const enteredPrize =
      this.prizeName()
        .trim();


    if (!enteredPrize) {

      this.releaseError.set(
        'Please enter the prize won before releasing the prize.'
      );

      return;
    }


    this.releasingPrize.set(
      true
    );


    this.releaseError.set(
      null
    );


    this.releaseSuccess.set(
      null
    );


    try {

      const response =
        await fetch(
          `${API_BASE}/admin/participants/${detail.participant.id}/release-prize`,
          {

            method:
              'POST',

            headers:
              this.headers(
                true
              ),

            body:
              JSON.stringify({
                prize_name:
                  enteredPrize
              })
          }
        );


      const data =
        await response.json();


      if (!response.ok) {

        this.releaseError.set(
          data.message
          ||
          'Failed to release prize.'
        );

        return;
      }


      const releasedPrizeName =
        String(
          data?.prize?.name
          ||
          enteredPrize
        );


      const releasedPrizeStatus =
        String(
          data?.prize?.status
          ||
          'RELEASED'
        );


      const releasedAt =
        data?.prize?.released_at
          ? String(
              data.prize.released_at
            )
          : new Date()
              .toISOString();


      this.selectedDetail.set({

        ...detail,

        prize: {

          name:
            releasedPrizeName,

          status:
            releasedPrizeStatus,

          released_at:
            releasedAt
        }
      });


      this.prizeName.set(
        releasedPrizeName
      );


      this.releaseSuccess.set(
        `Prize "${releasedPrizeName}" released successfully.`
      );


      await this.fetchParticipantsList();

    } catch (error) {

      console.error(
        error
      );


      this.releaseError.set(
        'Network error while releasing the prize.'
      );

    } finally {

      this.releasingPrize.set(
        false
      );
    }
  }


  /*
   * =====================================================
   * REPORT DOWNLOAD
   * =====================================================
   */

  async download(
    format:
      | 'csv'
      | 'pdf'
  ): Promise<void> {

    try {

      const eventId =
        await this.eventContext
          .getActiveEventId();


      const response =
        await fetch(
          `${API_BASE}/admin/reports/participants.${format}?event_id=${eventId}`,
          {
            headers:
              this.headers()
          }
        );


      if (!response.ok) {

        alert(
          `Failed to download ${format.toUpperCase()} report.`
        );

        return;
      }


      const blob =
        await response.blob();


      const link =
        document.createElement(
          'a'
        );


      link.href =
        URL.createObjectURL(
          blob
        );


      link.download =
        `participants-report.${format}`;


      link.click();


      URL.revokeObjectURL(
        link.href
      );

    } catch (error) {

      console.error(
        error
      );
    }
  }
}