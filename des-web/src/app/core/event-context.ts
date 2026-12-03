import { applyAvailability } from './system-pause';
import { Injectable } from '@angular/core';
import { environment } from '../../environments/environment';

export interface EventAvailabilityStatus {
  is_available: boolean;
  reason?: string;
  message?: string;
  first_event_date?: string;
  current_day?: any;
}

interface EventSettingsResponse {
  id?: number;
  status?: string;
  name?: string;
  message?: string;
  availability?: EventAvailabilityStatus;
}

@Injectable({
  providedIn: 'root'
})
export class EventContextService {

  async checkAvailability(): Promise<EventAvailabilityStatus> {
    try {
      const res = await fetch(`${environment.apiBaseUrl}/event/availability`, {
        headers: { Accept: 'application/json' }
      });
      if (res.ok) {
        const availability = (await res.json()) as EventAvailabilityStatus;
        applyAvailability(availability);
        return availability;
      }
      const data = await res.json().catch(() => ({}));
      return {
        is_available: false,
        reason: 'error',
        message: data.message || 'Unable to check event availability.'
      };
    } catch {
      return {
        is_available: false,
        reason: 'network_error',
        message: 'Unable to connect to the event server.'
      };
    }
  }

  private cachedEventId:
    number | null =
      null;

  private pending:
    Promise<number> | null =
      null;


  async getActiveEventId():
    Promise<number> {

    if (
      this.cachedEventId !==
      null
    ) {
      return this.cachedEventId;
    }


    if (!this.pending) {

      this.pending =
        this
          .loadActiveEventId()
          .finally(
            () => {

              this.pending =
                null;
            }
          );
    }


    return this.pending;
  }


  reset():
    void {

    this.cachedEventId =
      null;
  }


  private async loadActiveEventId():
    Promise<number> {

    let response:
      Response;


    try {

      response =
        await fetch(
          `${environment.apiBaseUrl}/event/settings`,
          {
            headers: {
              Accept:
                'application/json'
            }
          }
        );

    }
    catch (
      error
    ) {

      console.error(
        'Unable to reach event settings API:',
        error
      );


      throw new Error(
        'Unable to connect to the event server. Please make sure the Laravel API is running.'
      );
    }


    let data:
      EventSettingsResponse =
        {};


    try {

      data =
        (await response.json()) as EventSettingsResponse;

    }
    catch {

      data =
        {};
    }


    if (!response.ok) {

      throw new Error(
        data.message
        ||
        `Unable to load the active event (${response.status}).`
      );
    }


    const eventId =
      Number(
        data.id
      );


    if (
      !Number.isInteger(
        eventId
      )
      ||
      eventId <= 0
    ) {

      throw new Error(
        'No active event is configured. Ask an administrator to activate an event first.'
      );
    }


    if (
      data.status
      &&
      data.status !==
        'active'
    ) {

      throw new Error(
        'The event returned by the server is not active. Ask an administrator to activate the correct event.'
      );
    }


    this.cachedEventId =
      eventId;


    return eventId;
  }
}
