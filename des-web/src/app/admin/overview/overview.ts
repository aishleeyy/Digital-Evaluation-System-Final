import {
  Component,
  OnDestroy,
  OnInit,
  signal
} from '@angular/core';

import {
  CommonModule
} from '@angular/common';

import {
  environment
} from '../../../environments/environment';

import {
  EventContextService
} from '../../core/event-context';


const API_BASE =
  environment.apiBaseUrl;


interface EventDayRow {
  id: number;

  day_number: number;

  status: string;
}


interface IntegrationStatus {
  connected: boolean;

  message?: string;
}


interface BoothVisitorRow {
  booth_id: number;

  booth_name: string;

  category: string;

  zone: string;

  visitors: number;
}


type ReportFormat =
  | 'xlsx'
  | 'pdf';


@Component({
  selector:
    'app-admin-overview',

  standalone:
    true,

  imports: [
    CommonModule
  ],

  templateUrl:
    './overview.html',

  styleUrls: [
    './overview.scss'
  ]
})
export class Overview
  implements OnInit, OnDestroy {
  readonly evaluationDetailsOpen = signal(false);
  recentScans = signal<{ id: number; participant_code: string; booth_name: string; scanned_at: string }[]>([]);
  refreshFailed = signal(false);
  centralTendency = signal<any>(null);
  modes(values: number[] | undefined): string { return values?.length ? values.join(' & ') : 'No dominant mode'; }


  private refreshTimer:
    ReturnType<typeof setInterval> | null =
      null;

  private metricsRequestInFlight = false;
  private metricsRefreshQueued = false;

  /*
  |--------------------------------------------------------------------------
  | Dashboard Statistics
  |--------------------------------------------------------------------------
  */

  totalParticipants =
    signal<number>(0);


  completedPassports =
    signal<number>(0);


  boothVisits =
    signal<number>(0);


  prizesReleased =
    signal<number>(0);


  prizesPending =
    signal<number>(0);


  evaluationsCount =
    signal<number>(0);


  lastUpdated =
    signal<string>('');


  /*
  |--------------------------------------------------------------------------
  | Booth Visitors
  |--------------------------------------------------------------------------
  */

  boothVisitors =
    signal<BoothVisitorRow[]>(
      []
    );


  visitorPage = signal(1);


  visitorLastPage = signal(1);


  visitorTotal = signal(0);


  /*
  |--------------------------------------------------------------------------
  | Integrations
  |--------------------------------------------------------------------------
  */

  gameIntegration =
    signal<IntegrationStatus>({
      connected: false
    });


  evaluationIntegration =
    signal<IntegrationStatus>({
      connected: false
    });


  /*
  |--------------------------------------------------------------------------
  | Event Days
  |--------------------------------------------------------------------------
  */

  eventDays =
    signal<EventDayRow[]>(
      []
    );


  selectedDay =
    signal<number | 'all'>(
      'all'
    );


  /*
  |--------------------------------------------------------------------------
  | Page State
  |--------------------------------------------------------------------------
  */

  loading =
    signal<boolean>(
      true
    );


  downloading =
    signal<ReportFormat | null>(
      null
    );


  constructor(
    private eventContext:
      EventContextService
  ) {
  }


  /*
  |--------------------------------------------------------------------------
  | Lifecycle
  |--------------------------------------------------------------------------
  */

  ngOnInit(): void {

    void this.bootstrap();

    this.refreshTimer = setInterval(
      () => {
        if (document.hidden) {
          return;
        }
        void this.fetchOverviewMetrics(true);
      },
      15000
    );
  }


  ngOnDestroy(): void {

    if (this.refreshTimer) {
      clearInterval(this.refreshTimer);
      this.refreshTimer = null;
    }
  }


  /*
  |--------------------------------------------------------------------------
  | Headers
  |--------------------------------------------------------------------------
  */

  private headers():
    HeadersInit {

    return {
      Authorization:
        `Bearer ${
          localStorage.getItem(
            'admin_token'
          )
          || ''
        }`,

      Accept:
        'application/json'
    };
  }


  /*
  |--------------------------------------------------------------------------
  | Bootstrap
  |--------------------------------------------------------------------------
  */

  private async bootstrap():
    Promise<void> {

    await this.loadEventDays();

    await this.fetchOverviewMetrics();
  }


  /*
  |--------------------------------------------------------------------------
  | Load Event Days
  |--------------------------------------------------------------------------
  */

  private async loadEventDays():
    Promise<void> {

    try {

      const eventId =
        await this.eventContext
          .getActiveEventId();


      const response =
        await fetch(
          `${API_BASE}/admin/event-days?event_id=${eventId}`,
          {
            method: 'GET',

            headers:
              this.headers()
          }
        );


      if (!response.ok) {

        console.error(
          'Failed to load event days:',
          response.status
        );


        this.eventDays.set(
          []
        );


        return;
      }


      const rows:
        unknown =
          await response.json();


      this.eventDays.set(
        Array.isArray(rows)
          ? rows as EventDayRow[]
          : []
      );

    } catch (error) {

      console.error(
        'Failed to load event days:',
        error
      );


      this.eventDays.set(
        []
      );
    }
  }


  /*
  |--------------------------------------------------------------------------
  | Select Event Day
  |--------------------------------------------------------------------------
  */

  async onSelectDay(
    day:
      number
      | 'all'
  ): Promise<void> {

    this.selectedDay.set(
      day
    );

    this.visitorPage.set(1);


    await this.fetchOverviewMetrics();
  }


  /*
  |--------------------------------------------------------------------------
  | Dashboard Statistics
  |--------------------------------------------------------------------------
  */

  async fetchOverviewMetrics(
    silent = false
  ):
    Promise<void> {

    if (this.metricsRequestInFlight) {
      this.metricsRefreshQueued = true;
      return;
    }

    this.metricsRequestInFlight = true;

    if (!silent) {
      this.loading.set(
        true
      );
    }


    try {

      const eventId =
        await this.eventContext
          .getActiveEventId();


      const selectedDay =
        this.selectedDay();


      const dayParam =
        selectedDay === 'all'
          ? ''
          : `&day=${selectedDay}`;


      const response =
        await fetch(
          `${API_BASE}/admin/dashboard?event_id=${eventId}${dayParam}&visitor_page=${this.visitorPage()}&visitor_per_page=10`,
          {
            method: 'GET',

            headers:
              this.headers()
          }
        );


      if (!response.ok) {
        this.refreshFailed.set(true);

        console.error(
          'Dashboard API returned:',
          response.status
        );


        return;
      }


      const data =
        await response.json();


      /*
       * Total Participants
       */
      this.refreshFailed.set(false);
      this.recentScans.set(Array.isArray(data.recent_booth_scans) ? data.recent_booth_scans : []);
      this.centralTendency.set(data.central_tendency ?? null);
      this.totalParticipants.set(
        Number(
          data.total_participants
          ?? 0
        )
      );


      /*
       * Completed Passports
       */
      this.completedPassports.set(
        Number(
          data.completed_passports
          ?? 0
        )
      );


      /*
       * Total Booth Visits
       */
      this.boothVisits.set(
        Number(
          data.booth_visits
          ?? 0
        )
      );


      /*
       * Prizes Released
       */
      this.prizesReleased.set(
        Number(
          data.prizes_released
          ?? 0
        )
      );


      /*
       * Prizes Pending
       */
      this.prizesPending.set(
        Number(
          data.prizes_pending
          ?? 0
        )
      );


      /*
       * Evaluation Count
       */
      this.evaluationsCount.set(
        Number(
          data.evaluations_count
          ?? 0
        )
      );


      /*
      |--------------------------------------------------------------------------
      | Booth Visitor Statistics
      |--------------------------------------------------------------------------
      */

      const visitors =
        data.booth_visitors;


      this.boothVisitors.set(
        Array.isArray(visitors)
          ? visitors.map(
              (
                row: any
              ): BoothVisitorRow => ({

                booth_id:
                  Number(
                    row.booth_id
                    ?? 0
                  ),

                booth_name:
                  String(
                    row.booth_name
                    ?? 'Exhibitor Booth'
                  ),

                category:
                  String(
                    row.category
                    ?? ''
                  ),

                zone:
                  String(
                    row.zone
                    ?? ''
                  ),

                visitors:
                  Number(
                    row.visitors
                    ?? 0
                  )
              })
            )
          : []
      );

      const visitorPagination = data.booth_visitors_pagination || {};
      this.visitorPage.set(Number(visitorPagination.current_page || 1));
      this.visitorLastPage.set(Number(visitorPagination.last_page || 1));
      this.visitorTotal.set(Number(visitorPagination.total || visitors?.length || 0));


      this.lastUpdated.set(
        new Date().toLocaleTimeString(
          [],
          {
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit'
          }
        )
      );


      /*
      |--------------------------------------------------------------------------
      | Game Integration
      |--------------------------------------------------------------------------
      */

      this.gameIntegration.set(
        data.game_integration
        ?? {
          connected: false
        }
      );


      /*
      |--------------------------------------------------------------------------
      | Evaluation Integration
      |--------------------------------------------------------------------------
      */

      this.evaluationIntegration.set(
        data.evaluation_integration
        ?? {
          connected: false
        }
      );

    } catch (error) {
      this.refreshFailed.set(true);

      console.error(
        'Failed to load overview statistics:',
        error
      );

    } finally {

      this.metricsRequestInFlight = false;

      if (!silent) {
        this.loading.set(
          false
        );
      }

      if (this.metricsRefreshQueued) {
        this.metricsRefreshQueued = false;
        void this.fetchOverviewMetrics(true);
      }
    }
  }


  goToVisitorPage(page: number): void {
    if (page < 1 || page > this.visitorLastPage() || page === this.visitorPage()) {
      return;
    }

    this.visitorPage.set(page);
    void this.fetchOverviewMetrics(true);
  }


  /*
  |--------------------------------------------------------------------------
  | Download Report
  |--------------------------------------------------------------------------
  |
  | XLSX = real formatted Excel workbook.
  | PDF  = formatted PDF report.
  |
  */

  async download(
    format:
      ReportFormat
  ): Promise<void> {

    /*
     * Prevent duplicate downloads.
     */
    if (
      this.downloading()
    ) {
      return;
    }


    this.downloading.set(
      format
    );


    try {

      const eventId =
        await this.eventContext
          .getActiveEventId();


      const selectedDay =
        this.selectedDay();


      /*
       * ALL DAYS:
       *
       * No day parameter.
       *
       * Specific day:
       *
       * &day=1
       * &day=2
       * etc.
       */
      const dayParam =
        selectedDay === 'all'
          ? ''
          : `&day=${selectedDay}`;


      /*
       * Backend now supports:
       *
       * daily-summary.xlsx
       * daily-summary.pdf
       */
      const endpoint =
        `${API_BASE}/admin/reports/daily-summary.${format}?event_id=${eventId}${dayParam}`;


      console.log(
        'Downloading report:',
        endpoint
      );


      const response =
        await fetch(
          endpoint,
          {
            method:
              'GET',

            headers: {
              Authorization:
                `Bearer ${
                  localStorage.getItem(
                    'admin_token'
                  )
                  || ''
                }`,

              Accept:
                format === 'xlsx'

                  ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'

                  : 'application/pdf'
            }
          }
        );


      /*
       * API error.
       */
      if (!response.ok) {

        let errorMessage =
          format === 'xlsx'
            ? 'Failed to download Excel report.'
            : 'Failed to download PDF report.';


        try {

          const responseText =
            await response.text();


          if (responseText) {

            console.error(
              'Report API response:',
              responseText
            );
          }

        } catch {
          /*
           * Ignore response text parse failure.
           */
        }


        console.error(
          'Report download failed:',
          response.status,
          response.statusText
        );


        alert(
          errorMessage
        );


        return;
      }


      /*
       * Read file from backend.
       */
      const blob =
        await response.blob();


      /*
       * Validate empty file.
       */
      if (
        blob.size === 0
      ) {

        alert(
          'The downloaded report is empty.'
        );


        return;
      }


      /*
       * Browser object URL.
       */
      const objectUrl =
        URL.createObjectURL(
          blob
        );


      /*
       * Create temporary download element.
       */
      const link =
        document.createElement(
          'a'
        );


      link.href =
        objectUrl;


      /*
       * Build filename.
       */
      const dayLabel =
        selectedDay === 'all'
          ? 'all-days'
          : `day-${selectedDay}`;


      link.download =
        `daily-summary-${dayLabel}.${format}`;


      /*
       * Required for some browsers.
       */
      document.body.appendChild(
        link
      );


      /*
       * Trigger download.
       */
      link.click();


      /*
       * Remove temporary link.
       */
      link.remove();


      /*
       * Release browser memory.
       */
      setTimeout(
        () => {

          URL.revokeObjectURL(
            objectUrl
          );

        },
        1000
      );

    } catch (error) {

      console.error(
        'Report download error:',
        error
      );


      alert(
        format === 'xlsx'

          ? 'Failed to download Excel report.'

          : 'Failed to download PDF report.'
      );

    } finally {

      this.downloading.set(
        null
      );
    }
  }
}
