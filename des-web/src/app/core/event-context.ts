import { Injectable } from '@angular/core';
import { environment } from '../../environments/environment';

interface EventSettingsResponse {
  id?: number;
  status?: string;
  name?: string;
  message?: string;
}

@Injectable({
  providedIn: 'root'
})
export class EventContextService {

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
