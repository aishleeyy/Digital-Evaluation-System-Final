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


const API_BASE = environment.apiBaseUrl;


interface EventDayRow {
  id: number;

  day_number: number;

  event_date: string;

  status:
    | 'UPCOMING'
    | 'OPEN'
    | 'CLOSED'
    | 'ARCHIVED';

  opened_at?: string | null;

  closed_at?: string | null;

  archived_at?: string | null;
}


interface DeleteEventDayResponse {
  message?: string;
  event_days?: EventDayRow[];
}


@Component({
  selector: 'app-admin-event-days',

  standalone: true,

  imports: [
    CommonModule
  ],

  templateUrl: './event-days.html',

  styleUrls: [
    './event-days.scss'
  ]
})
export class EventDays implements OnInit {

  /**
   * Event Days currently stored in the backend.
   *
   * An empty array is valid.
   */
  days = signal<EventDayRow[]>([]);

  loading = signal<boolean>(true);

  saving = signal<boolean>(false);

  busyDayId =
    signal<number | null>(null);

  confirmArchiveId =
    signal<number | null>(null);

  confirmDeleteId =
    signal<number | null>(null);

  newDate =
    signal<string>('');

  errorMessage =
    signal<string>('');


  constructor(
    private eventContext:
      EventContextService
  ) {
  }


  ngOnInit(): void {
    void this.load();
  }


  /**
   * Build request headers.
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
          ) ?? ''
        }`,

      Accept:
        'application/json'
    };


    if (json) {
      headers['Content-Type'] =
        'application/json';
    }


    return headers;
  }


  /**
   * Sort Event Days chronologically.
   *
   * ISO dates such as YYYY-MM-DD are safe
   * to compare lexicographically.
   */
  private sortDays(
    rows: EventDayRow[]
  ): EventDayRow[] {

    return [...rows].sort(
      (
        first,
        second
      ) => {

        const result =
          first.event_date.localeCompare(
            second.event_date
          );


        if (result !== 0) {
          return result;
        }


        return first.id - second.id;
      }
    );
  }


  /**
   * Safely convert unknown API response
   * into an EventDayRow array.
   */
  private normalizeDays(
    value: unknown
  ): EventDayRow[] {

    if (!Array.isArray(value)) {
      return [];
    }


    return this.sortDays(
      value as EventDayRow[]
    );
  }


  /**
   * Extract Laravel/API error messages.
   */
  private async readError(
    response: Response,
    fallback: string
  ): Promise<string> {

    try {

      const body:
        unknown =
          await response.json();


      if (
        typeof body === 'object'
        &&
        body !== null
      ) {

        const record =
          body as Record<
            string,
            unknown
          >;


        const errors =
          record['errors'];


        if (
          typeof errors === 'object'
          &&
          errors !== null
        ) {

          const errorsRecord =
            errors as Record<
              string,
              unknown
            >;


          const dateErrors =
            errorsRecord[
              'event_date'
            ];


          if (
            Array.isArray(
              dateErrors
            )
            &&
            typeof dateErrors[0]
              === 'string'
          ) {

            return dateErrors[0];
          }
        }


        if (
          typeof record['message']
            === 'string'
        ) {

          return record[
            'message'
          ] as string;
        }
      }

    } catch {

      /*
       * Ignore JSON parsing problems and
       * return the provided fallback.
       */
    }


    return fallback;
  }


  /**
   * Load Event Days.
   *
   * IMPORTANT:
   * If the backend returns [], the UI stays empty.
   *
   * No default dates are recreated here.
   */
  async load(): Promise<void> {

    this.loading.set(true);

    this.errorMessage.set('');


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

        this.days.set([]);


        this.errorMessage.set(
          await this.readError(
            response,
            'Failed to load event days.'
          )
        );


        return;
      }


      const responseBody:
        unknown =
          await response.json();


      this.days.set(
        this.normalizeDays(
          responseBody
        )
      );

    } catch (error) {

      console.error(
        'Failed to load event days:',
        error
      );


      /*
       * Never restore old/default dates.
       */
      this.days.set([]);


      this.errorMessage.set(
        'Network error while loading event days.'
      );

    } finally {

      this.loading.set(false);
    }
  }


  /**
   * Handle date input.
   */
  onDateInput(
    value: string
  ): void {

    this.newDate.set(
      value
    );


    this.errorMessage.set('');
  }


  /**
   * Add a new Event Day.
   */
  async addDay(): Promise<void> {

    const eventDate =
      this.newDate()
        .trim();


    if (!eventDate) {

      this.errorMessage.set(
        'Choose a date first.'
      );


      return;
    }


    this.saving.set(true);

    this.errorMessage.set('');


    try {

      const eventId =
        await this.eventContext
          .getActiveEventId();


      const response =
        await fetch(
          `${API_BASE}/admin/event-days`,
          {
            method: 'POST',

            headers:
              this.headers(true),

            body:
              JSON.stringify({
                event_id:
                  eventId,

                event_date:
                  eventDate
              })
          }
        );


      if (!response.ok) {

        this.errorMessage.set(
          await this.readError(
            response,
            'Failed to add the event date.'
          )
        );


        return;
      }


      const responseBody:
        unknown =
          await response.json();


      /*
       * Backend returns complete sorted list.
       */
      this.days.set(
        this.normalizeDays(
          responseBody
        )
      );


      this.newDate.set('');

    } catch (error) {

      console.error(
        'Failed to add event day:',
        error
      );


      this.errorMessage.set(
        'Network error while adding the event date.'
      );

    } finally {

      this.saving.set(false);
    }
  }


  /**
   * Open an Event Day.
   */
  async openDay(
    day: EventDayRow
  ): Promise<void> {

    await this.transition(
      day,
      'open'
    );
  }


  /**
   * Close an Event Day.
   */
  async closeDay(
    day: EventDayRow
  ): Promise<void> {

    await this.transition(
      day,
      'close'
    );
  }


  /**
   * Ask for archive confirmation.
   */
  requestArchive(
    day: EventDayRow
  ): void {

    this.confirmDeleteId.set(
      null
    );


    this.confirmArchiveId.set(
      day.id
    );
  }


  /**
   * Cancel archive confirmation.
   */
  cancelArchive(): void {

    this.confirmArchiveId.set(
      null
    );
  }


  /**
   * Archive Event Day.
   */
  async confirmArchive(
    day: EventDayRow
  ): Promise<void> {

    this.confirmArchiveId.set(
      null
    );


    await this.transition(
      day,
      'archive'
    );
  }


  /**
   * Ask for permanent delete confirmation.
   */
  requestDelete(
    day: EventDayRow
  ): void {

    this.confirmArchiveId.set(
      null
    );


    this.confirmDeleteId.set(
      day.id
    );
  }


  /**
   * Cancel permanent deletion.
   */
  cancelDelete(): void {

    this.confirmDeleteId.set(
      null
    );
  }


  /**
   * Permanently delete Event Day.
   */
  async confirmDelete(
    day: EventDayRow
  ): Promise<void> {

    this.confirmDeleteId.set(
      null
    );


    this.busyDayId.set(
      day.id
    );


    this.errorMessage.set('');


    try {

      const response =
        await fetch(
          `${API_BASE}/admin/event-days/${day.id}`,
          {
            method: 'DELETE',

            headers:
              this.headers(true)
          }
        );


      if (!response.ok) {

        this.errorMessage.set(
          await this.readError(
            response,
            `Failed to delete Day ${day.day_number}.`
          )
        );


        return;
      }


      const responseBody:
        DeleteEventDayResponse =
          await response.json();


      /*
       * If the final Event Day was deleted,
       * event_days will correctly be [].
       */
      const remainingDays =
        responseBody.event_days
        ?? [];


      this.days.set(
        this.sortDays(
          remainingDays
        )
      );

    } catch (error) {

      console.error(
        'Failed to delete event day:',
        error
      );


      this.errorMessage.set(
        `Network error while deleting Day ${day.day_number}.`
      );

    } finally {

      this.busyDayId.set(
        null
      );
    }
  }


  /**
   * Open / close / archive an Event Day.
   */
  private async transition(
    day: EventDayRow,

    action:
      | 'open'
      | 'close'
      | 'archive'
  ): Promise<void> {

    this.busyDayId.set(
      day.id
    );


    this.errorMessage.set('');


    try {

      const response =
        await fetch(
          `${API_BASE}/admin/event-days/${day.id}/${action}`,
          {
            method: 'POST',

            headers:
              this.headers(true)
          }
        );


      if (!response.ok) {

        this.errorMessage.set(
          await this.readError(
            response,
            `Failed to ${action} Day ${day.day_number}.`
          )
        );


        return;
      }


      /*
       * Reload from backend so the UI
       * reflects the true database state.
       */
      await this.load();

    } catch (error) {

      console.error(
        `Failed to ${action} event day:`,
        error
      );


      this.errorMessage.set(
        `Network error while trying to ${action} Day ${day.day_number}.`
      );

    } finally {

      this.busyDayId.set(
        null
      );
    }
  }
}