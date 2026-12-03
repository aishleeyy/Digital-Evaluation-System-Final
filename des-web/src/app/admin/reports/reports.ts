import {
  Component,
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


interface BoothOption {
  id: number;
  booth_name: string;
  zone: string;
  category: string;
}


interface FilterOptions {
  booths: BoothOption[];
  zones: string[];
  categories: string[];
  completion_statuses: string[];
  prize_statuses: string[];
  evaluation_questions: { id: number; question: string }[];
}


interface ReportDef {
  key: string;
  title: string;
  description: string;

  supportsBooth?: boolean;
  supportsZoneCategory?: boolean;
  supportsCompletionStatus?: boolean;
  supportsPrizeStatus?: boolean;
  supportsDayFilter?: boolean;
  supportsEvaluationQuestion?: boolean;
  supportsEvaluationRating?: boolean;
}


type ReportFormat =
  | 'xlsx'
  | 'pdf';


@Component({
  selector: 'app-admin-reports',

  standalone: true,

  imports: [
    CommonModule
  ],

  templateUrl: './reports.html',

  styleUrls: [
    './reports.scss'
  ]
})
export class Reports implements OnInit {

  readonly reportDefs: ReportDef[] = [
    { key: 'activity-log', title: 'Activity Log', description: 'Recorded setup changes, registrations, booth visits, evaluations, spins, and releases, including deleted records and before/after details.' },

    {
      key: 'participants',

      title: 'Participants',

      description:
        'Participant code, event day, booth progress, and completion status.',

      supportsCompletionStatus:
        true
    },


    {
      key: 'booths',

      title: 'Booth Visits',

      description:
        'Participant code, booth, zone, category, completion timestamp, event day.',

      supportsBooth:
        true,

      supportsZoneCategory:
        true
    },


    {
      key: 'booth-summary',

      title: 'Booth Summary',

      description:
        'Per-booth total assigned vs. completed, with completion percentage.',

      supportsBooth:
        true,

      supportsZoneCategory:
        true
    },


    {
      key: 'prize-release',

      title: 'Prize Release',

      description:
        'Participant code, prize, status, released timestamp, admin, event day.',

      supportsPrizeStatus:
        true
    },


    /*
     * NEW
     */
    {
      key: 'evaluation-summary',

      title: 'Evaluation Summary',

      description:
        'Summarized evaluation results per question, including counts, percentages, weighted means, and verbal interpretations.',
      supportsDayFilter: true
    },

    {
      key: 'evaluation-feedback',
      title: 'Evaluation Feedback',
      description: 'Needs Improvement and Poor feedback grouped by evaluation question, with general comments listed separately.',
      supportsDayFilter: true,
      supportsEvaluationQuestion: true
    },


    {
      key: 'daily-summary',

      title: 'Daily Summary',

      description:
        'Per-day participants, booth visits and prizes released.'
    }
  ];


  eventDays =
    signal<EventDayRow[]>(
      []
    );


  selectedDay =
    signal<number | 'all'>(
      'all'
    );


  downloadingKey =
    signal<string | null>(
      null
    );


  filterOptions =
    signal<FilterOptions>({
      booths: [],
      zones: [],
      categories: [],
      completion_statuses: [],
      prize_statuses: [],
      evaluation_questions: []
    });


  boothFilter =
    signal<Record<string, string>>(
      {}
    );


  zoneFilter =
    signal<Record<string, string>>(
      {}
    );


  categoryFilter =
    signal<Record<string, string>>(
      {}
    );


  completionStatusFilter =
    signal<Record<string, string>>(
      {}
    );


  prizeStatusFilter =
    signal<Record<string, string>>(
      {}
    );

  reportDayFilter = signal<Record<string, string>>({});
  evaluationQuestionFilter = signal<Record<string, string>>({});
  evaluationRatingFilter = signal<Record<string, string>>({});


  constructor(
    private eventContext:
      EventContextService
  ) {
  }


  ngOnInit(): void {

    void this.loadEventDays();

    void this.loadFilterOptions();
  }


  private headers():
    HeadersInit {

    return {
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
  }


  async loadEventDays():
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


      if (
        response.ok
      ) {

        const rows =
          await response.json();


        this.eventDays.set(
          Array.isArray(rows)
            ?
          rows
            :
          []
        );
      }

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


  selectDay(
    day:
      number
      |
      'all'
  ): void {

    this.selectedDay.set(
      day
    );
  }


  async loadFilterOptions():
    Promise<void> {

    try {

      const eventId =
        await this.eventContext
          .getActiveEventId();


      const response =
        await fetch(
          `${API_BASE}/admin/reports/filter-options?event_id=${eventId}`,
          {
            headers:
              this.headers()
          }
        );


      if (
        response.ok
      ) {

        this.filterOptions.set(
          await response.json()
        );
      }

    }
    catch (
      error
    ) {

      console.error(
        'Failed to load report filter options:',
        error
      );
    }
  }


  setBoothFilter(
    key: string,
    value: string
  ): void {

    this.boothFilter.set({
      ...this.boothFilter(),

      [key]:
        value
    });
  }


  setZoneFilter(
    key: string,
    value: string
  ): void {

    this.zoneFilter.set({
      ...this.zoneFilter(),

      [key]:
        value
    });
  }


  setCategoryFilter(
    key: string,
    value: string
  ): void {

    this.categoryFilter.set({
      ...this.categoryFilter(),

      [key]:
        value
    });
  }


  setCompletionStatusFilter(
    key: string,
    value: string
  ): void {

    this.completionStatusFilter.set({
      ...this.completionStatusFilter(),

      [key]:
        value
    });
  }


  setPrizeStatusFilter(
    key: string,
    value: string
  ): void {

    this.prizeStatusFilter.set({
      ...this.prizeStatusFilter(),

      [key]:
        value
    });
  }

  setReportDayFilter(key: string, value: string): void {
    this.reportDayFilter.set({ ...this.reportDayFilter(), [key]: value });
  }

  setEvaluationQuestionFilter(key: string, value: string): void {
    this.evaluationQuestionFilter.set({ ...this.evaluationQuestionFilter(), [key]: value });
  }

  setEvaluationRatingFilter(key: string, value: string): void {
    this.evaluationRatingFilter.set({ ...this.evaluationRatingFilter(), [key]: value });
  }


  async download(
    reportKey: string,
    format: ReportFormat
  ): Promise<void> {

    this.downloadingKey.set(
      `${reportKey}-${format}`
    );


    try {

      const eventId =
        await this.eventContext
          .getActiveEventId();


      const savedReportDay = this.reportDayFilter()[reportKey];
      const day: number | 'all' = savedReportDay !== undefined
        ? (savedReportDay === 'all' ? 'all' : Number(savedReportDay))
        : this.selectedDay();


      const dayParam =
        day ===
        'all'

          ? ''

          : `&day=${day}`;


      const extra:
        string[] =
          [];


      const booth =
        this.boothFilter()[
          reportKey
        ];


      const zone =
        this.zoneFilter()[
          reportKey
        ];


      const category =
        this.categoryFilter()[
          reportKey
        ];


      const completion =
        this.completionStatusFilter()[
          reportKey
        ];


      const prize =
        this.prizeStatusFilter()[
          reportKey
        ];

      const evaluationQuestion = this.evaluationQuestionFilter()[reportKey];
      const evaluationRating = this.evaluationRatingFilter()[reportKey];


      if (
        booth
      ) {

        extra.push(
          `booth_id=${encodeURIComponent(
            booth
          )}`
        );
      }


      if (
        zone
      ) {

        extra.push(
          `zone=${encodeURIComponent(
            zone
          )}`
        );
      }


      if (
        category
      ) {

        extra.push(
          `category=${encodeURIComponent(
            category
          )}`
        );
      }


      if (
        completion
      ) {

        extra.push(
          `completion_status=${encodeURIComponent(
            completion
          )}`
        );
      }


      if (
        prize
      ) {

        extra.push(
          `prize_status=${encodeURIComponent(
            prize
          )}`
        );
      }

      if (evaluationQuestion) extra.push(`evaluation_question_id=${encodeURIComponent(evaluationQuestion)}`);
      if (evaluationRating) extra.push(`evaluation_rating=${encodeURIComponent(evaluationRating)}`);


      const extraParams =
        extra.length > 0

          ? `&${extra.join('&')}`

          : '';


      const downloadUrl =
        `${API_BASE}/admin/reports/${reportKey}.${format}`
        +
        `?event_id=${eventId}`
        +
        `${dayParam}`
        +
        `${extraParams}`;


      const response =
        await fetch(
          downloadUrl,
          {
            headers:
              this.headers()
          }
        );


      if (
        !response.ok
      ) {

        alert(
          `Failed to download ${reportKey} (${format.toUpperCase()}).`
        );

        return;
      }


      const blob =
        await response.blob();


      const objectUrl =
        URL.createObjectURL(
          blob
        );


      const link =
        document.createElement(
          'a'
        );


      link.href =
        objectUrl;


      const dayLabel =
        day ===
        'all'

          ? 'all-days'

          : `day-${day}`;


      link.download =
        `${reportKey}-${dayLabel}.${format}`;


      document.body.appendChild(
        link
      );


      link.click();


      link.remove();


      URL.revokeObjectURL(
        objectUrl
      );

    }
    catch (
      error
    ) {

      console.error(
        error
      );


      alert(
        'Network error while downloading the report.'
      );

    }
    finally {

      this.downloadingKey.set(
        null
      );
    }
  }
}
