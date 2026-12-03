import {
  CommonModule
} from '@angular/common';

import {
  Component,
  OnInit,
  inject,
  signal
} from '@angular/core';

import {
  FormsModule
} from '@angular/forms';

import {
  environment
} from '../../../environments/environment';

import {
  AuthorizationScanner
} from '../authorization-scanner/authorization-scanner';

import {
  AdminAuthorizationService,
  AdminProtectedAction
} from '../../core/admin-authorization.service';


import { EventContextService } from '../../core/event-context';

interface ManualPrizeOption { id: number; name: string; type: string; is_active: boolean; }

const API_BASE =
  environment.apiBaseUrl;


type ManualPrizeStatus =
  | 'CLAIMED'
  | 'UNCLAIMED';


interface ManualCardRow {

  id:
    number;

  card_number:
    string;

  registered_at:
    string;


  participant: {

    id:
      number;

    participant_code:
      string;

  } | null;


  event_day: {

    id:
      number;

    day_number:
      number;

    event_date:
      string;

    status:
      string;

  } | null;


  booth_progress: {

    completed:
      number;

    total:
      number;

    is_complete:
      boolean;

    label:
      string;
  };


  evaluation_progress: {

    completed:
      boolean;

    label:
      string;

    submitted_at:
      string | null;
  };


  prize:
    string | null;

  contact_number:
    string | null;


  prize_status:
    ManualPrizeStatus;


  admin: {

    id:
      number;

    name:
      string;

    email:
      string;

    active:
      boolean;

  } | null;
}


interface EventDayOption {

  id:
    number;

  day_number:
    number;

  event_date:
    string;

  status:
    string;
}


interface AdminOption {

  id:
    number;

  name:
    string;

  email:
    string;

  is_admin:
    boolean;
}


interface ScannerRequest {

  action:
    AdminProtectedAction;

  targetId:
    number | null;

  title:
    string;

  description:
    string;

  afterAuthorize:
    | 'add'
    | 'edit'
    | 'delete';
}


@Component({

  selector:
    'app-manual-cards',

  standalone:
    true,

  imports: [
    CommonModule,
    FormsModule,
    AuthorizationScanner
  ],

  templateUrl:
    './manual-cards.html',

  styleUrls: [
    './manual-cards.scss'
  ]
})
export class ManualCards
  implements OnInit {


  cards =
    signal<
      ManualCardRow[]
    >(
      []
    );


  eventDays =
    signal<
      EventDayOption[]
    >(
      []
    );


  admins =
    signal<
      AdminOption[]
    >(
      []
    );


  isLoading =
    signal(
      true
    );


  isSaving =
    signal(
      false
    );


  errorMessage =
    signal<
      string | null
    >(
      null
    );


  successMessage =
    signal<
      string | null
    >(
      null
    );


  scannerRequest =
    signal<
      ScannerRequest | null
    >(
      null
    );


  showForm =
    signal(
      false
    );

  releaseConfirmCard =
    signal<ManualCardRow | null>(null);

  releaseBusy =
    signal(false);


  formMode =
    signal<
      'add'
      |
      'edit'
    >(
      'add'
    );


  selectedCard =
    signal<
      ManualCardRow | null
    >(
      null
    );


  cardNumber =
    '';


  eventDayId:
    number | null =
      null;


  adminId:
    number | null =
      null;


  private readonly eventContext = inject(EventContextService);
  prizeOptions = signal<ManualPrizeOption[]>([]);
  prizeSelection = '';
  prizeName = '';

  selectPrize(value: string): void {
    this.prizeSelection = value;
    this.prizeName = this.prizeOptions().find(prize => String(prize.id) === value)?.name ?? '';
  }

  get contactNumberInvalid(): boolean {
    return this.contactNumber !== '' && !/^09[0-9]{9}$/.test(this.contactNumber);
  }

  contactNumber =
    '';


  prizeStatus:
    ManualPrizeStatus =
      'UNCLAIMED';


  formAuthorizationToken =
    '';


  constructor(
    private authorizationService:
      AdminAuthorizationService
  ) {
  }


  ngOnInit():
    void {

    void this.loadAll();
  }


  /*
  |--------------------------------------------------------------------------
  | HEADERS
  |--------------------------------------------------------------------------
  */

  private authHeaders(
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
  | LOAD DATA
  |--------------------------------------------------------------------------
  */

  async loadAll():
    Promise<void> {

    this.isLoading.set(
      true
    );


    this.errorMessage.set(
      null
    );


    try {

      const [
        cardsResponse,
        daysResponse,
        adminsResponse,
        prizesResponse
      ] =
        await Promise.all([

          fetch(
            `${API_BASE}/admin/manual-cards`,
            {
              headers:
                this.authHeaders()
            }
          ),

          fetch(
            `${API_BASE}/admin/event-days`,
            {
              headers:
                this.authHeaders()
            }
          ),

          fetch(
            `${API_BASE}/admin/manage-admins`,
            {
              headers:
                this.authHeaders()
            }
          ),
          this.eventContext.getActiveEventId().then(eventId => fetch(
            `${API_BASE}/admin/prizes?event_id=${eventId}`,
            { headers: this.authHeaders() }
          ))

        ]);


      if (
        !cardsResponse.ok
      ) {

        throw new Error(
          await this.readError(
            cardsResponse
          )
        );
      }


      if (
        !daysResponse.ok
      ) {

        throw new Error(
          await this.readError(
            daysResponse
          )
        );
      }


      if (
        !adminsResponse.ok
      ) {

        throw new Error(
          await this.readError(
            adminsResponse
          )
        );
      }


      if (!prizesResponse.ok) throw new Error(await this.readError(prizesResponse));
      const prizeData: ManualPrizeOption[] = await prizesResponse.json();
      this.prizeOptions.set(prizeData.filter(prize => prize.is_active));

      const cardsData =
        await cardsResponse.json();


      const dayData =
        await daysResponse.json();


      const adminData =
        await adminsResponse.json();


      this.cards.set(

        Array.isArray(
          cardsData
        )

          ?

          cardsData.map(
            (
              card:
                ManualCardRow
            ) => ({

              ...card,

              prize:
                card.prize
                ||
                null,

              prize_status:
                card.prize_status
                ===
                'CLAIMED'

                  ?
                  'CLAIMED'

                  :
                  'UNCLAIMED'
            })
          )

          :

          []
      );


      this.eventDays.set(

        Array.isArray(
          dayData
        )
          ?
          dayData
          :
          []
      );


      this.admins.set(

        Array.isArray(
          adminData
        )
          ?
          adminData
          :
          []
      );

    }
    catch (
      error
    ) {

      this.errorMessage.set(

        error
        instanceof
        Error

          ?
          error.message

          :
          'Failed to load Manual Cards.'
      );

    }
    finally {

      this.isLoading.set(
        false
      );
    }
  }


  /*
  |--------------------------------------------------------------------------
  | ADD
  |--------------------------------------------------------------------------
  */

  requestAdd():
    void {

    this.clearMessages();


    this.scannerRequest.set({

      action:
        'manual_card.create',

      targetId:
        null,

      title:
        'Authorization Scanner',

      description:
        'Scan the shared Authorization QR before adding a Manual Card.',

      afterAuthorize:
        'add'
    });
  }


  /*
  |--------------------------------------------------------------------------
  | EDIT
  |--------------------------------------------------------------------------
  */

  requestEdit(
    card:
      ManualCardRow
  ):
    void {

    this.clearMessages();


    this.selectedCard.set(
      card
    );


    this.scannerRequest.set({

      action:
        'manual_card.update',

      targetId:
        card.id,

      title:
        'Authorization Scanner',

      description:
        `Scan the shared Authorization QR before editing ${card.card_number}.`,

      afterAuthorize:
        'edit'
    });
  }


  /*
  |--------------------------------------------------------------------------
  | DELETE
  |--------------------------------------------------------------------------
  */

  requestDelete():
    void {

    const card =
      this.selectedCard();


    if (
      !card
    ) {

      return;
    }


    const confirmed =
      window.confirm(

        `Delete ${card.card_number}? The Manual Card record will be removed, but participant, booth progress, and evaluation history will be preserved.`

      );


    if (
      !confirmed
    ) {

      return;
    }


    this.scannerRequest.set({

      action:
        'manual_card.delete',

      targetId:
        card.id,

      title:
        'Delete Authorization',

      description:
        `Scan the same shared Authorization QR to confirm deletion of ${card.card_number}.`,

      afterAuthorize:
        'delete'
    });
  }


  /*
  |--------------------------------------------------------------------------
  | AUTHORIZATION SCANNER
  |--------------------------------------------------------------------------
  */

  onScannerClosed():
    void {

    this.scannerRequest.set(
      null
    );
  }


  async onAuthorized(
    ticket:
      string
  ):
    Promise<void> {

    const request =
      this.scannerRequest();


    this.scannerRequest.set(
      null
    );


    if (
      !request
    ) {

      return;
    }


    if (
      request.afterAuthorize
      ===
      'delete'
    ) {

      await this.deleteSelected(
        ticket
      );


      return;
    }


    this.formAuthorizationToken =
      ticket;


    /*
     * ADD
     */
    if (
      request.afterAuthorize
      ===
      'add'
    ) {

      this.formMode.set(
        'add'
      );


      this.selectedCard.set(
        null
      );


      this.cardNumber =
        '';


      this.eventDayId =
        null;


      this.adminId =
        null;


      this.prizeSelection = '';
      this.prizeName =
        '';

      this.contactNumber =
        '';


      this.prizeStatus =
        'UNCLAIMED';

    }

    /*
     * EDIT
     */
    else {

      const card =
        this.selectedCard();


      if (
        !card
      ) {

        return;
      }


      this.formMode.set(
        'edit'
      );


      this.cardNumber =
        card.card_number;


      this.eventDayId =
        card.event_day
          ?.id
        ??
        null;


      this.adminId =
        card.admin
          ?.active

          ?
          card.admin.id

          :
          (
            this.admins()[0]
              ?.id
            ??
            null
          );


      this.prizeName =
        card.prize
        ||
        '';

      this.prizeSelection = String(this.prizeOptions().find(
        prize => prize.name.toLowerCase() === this.prizeName.trim().toLowerCase()
      )?.id ?? (this.prizeName ? 'other' : ''));

      this.contactNumber =
        card.contact_number
        ||
        '';


      this.prizeStatus =
        card.prize_status
        ===
        'CLAIMED'

          ?
          'CLAIMED'

          :
          'UNCLAIMED';
    }


    this.showForm.set(
      true
    );
  }


  closeForm():
    void {

    this.showForm.set(
      false
    );


    this.formAuthorizationToken =
      '';


    this.selectedCard.set(
      null
    );


    this.prizeSelection = '';
    this.prizeName =
      '';

    this.contactNumber =
      '';


    this.prizeStatus =
      'UNCLAIMED';
  }

  openReleaseConfirmation(card: ManualCardRow): void {
    if (card.prize_status === 'CLAIMED') return;
    this.releaseConfirmCard.set(card);
  }

  closeReleaseConfirmation(): void {
    if (!this.releaseBusy()) this.releaseConfirmCard.set(null);
  }

  async confirmPrizeRelease(): Promise<void> {
    const card = this.releaseConfirmCard();
    if (!card || this.releaseBusy()) return;
    this.releaseBusy.set(true);
    this.clearMessages();

    try {
      const response = await fetch(
        `${API_BASE}/admin/manual-cards/${card.id}/release-prize`,
        { method: 'PATCH', headers: this.authHeaders(true) }
      );
      if (!response.ok) throw new Error(await this.readError(response));
      this.releaseConfirmCard.set(null);
      await this.loadAll();
      this.successMessage.set('Prize release confirmed. This status is now permanently locked.');
    } catch (error) {
      this.errorMessage.set(error instanceof Error ? error.message : 'Unable to confirm prize release.');
    } finally {
      this.releaseBusy.set(false);
    }
  }


  /*
  |--------------------------------------------------------------------------
  | SAVE
  |--------------------------------------------------------------------------
  */

  async saveForm():
    Promise<void> {

    if (
      !this
        .cardNumber
        .trim()

      ||

      !this.eventDayId

      ||

      !this.adminId

      ||

      !this
        .prizeName
        .trim()
    ) {

      this.errorMessage.set(
        'Card Number, Event Day, Prize, and Admin are required.'
      );


      return;
    }


    if (this.contactNumberInvalid) {
      this.errorMessage.set('Contact No. must be exactly 11 digits starting with 09.');
      return;
    }

    if (
      ![
        'CLAIMED',
        'UNCLAIMED'
      ].includes(
        this.prizeStatus
      )
    ) {

      this.errorMessage.set(
        'Prize Status must be Claimed or Unclaimed.'
      );


      return;
    }


    if (
      !this
        .formAuthorizationToken
    ) {

      this.errorMessage.set(
        'Authorization expired. Close the form and scan the shared Authorization QR again.'
      );


      return;
    }


    this.isSaving.set(
      true
    );


    this.clearMessages();


    try {

      const isEdit =
        this.formMode()
        ===
        'edit';


      const card =
        this.selectedCard();


      const url =
        isEdit
        &&
        card

          ?
          `${API_BASE}/admin/manual-cards/${card.id}`

          :
          `${API_BASE}/admin/manual-cards`;


      const response =
        await fetch(

          url,

          {
            method:
              isEdit
                ?
                'PUT'
                :
                'POST',

            headers:
              this
                .authorizationService
                .protectedHeaders(
                  this.formAuthorizationToken,
                  true
                ),

            body:
              JSON.stringify({

                card_number:
                  this
                    .cardNumber
                    .trim(),

                event_day_id:
                  Number(
                    this.eventDayId
                  ),

                admin_id:
                  Number(
                    this.adminId
                  ),

                prize_name:
                  this
                    .prizeName
                    .trim(),

                contact_number:
                  this.contactNumber.trim()
                  ||
                  null,

                prize_status:
                  this.prizeStatus
              })
          }
        );


      if (
        !response.ok
      ) {

        const message =
          await this.readError(
            response
          );


        if (
          response.status
          ===
          403
        ) {

          this.formAuthorizationToken =
            '';
        }


        throw new Error(
          message
        );
      }


      const body =
        await response.json();


      const success =
        body.message
        ||
        'Manual Card saved successfully.';


      this.showForm.set(
        false
      );


      this.formAuthorizationToken =
        '';


      this.selectedCard.set(
        null
      );


      this.prizeSelection = '';
      this.prizeName =
        '';


      this.prizeStatus =
        'UNCLAIMED';


      await this.loadAll();


      this.successMessage.set(
        success
      );

    }
    catch (
      error
    ) {

      this.errorMessage.set(

        error
        instanceof
        Error

          ?
          error.message

          :
          'Unable to save Manual Card.'
      );

    }
    finally {

      this.isSaving.set(
        false
      );
    }
  }


  /*
  |--------------------------------------------------------------------------
  | DELETE
  |--------------------------------------------------------------------------
  */

  private async deleteSelected(
    ticket:
      string
  ):
    Promise<void> {

    const card =
      this.selectedCard();


    if (
      !card
    ) {

      return;
    }


    this.isSaving.set(
      true
    );


    this.clearMessages();


    try {

      const response =
        await fetch(

          `${API_BASE}/admin/manual-cards/${card.id}`,

          {
            method:
              'DELETE',

            headers:
              this
                .authorizationService
                .protectedHeaders(
                  ticket
                )
          }
        );


      if (
        !response.ok
      ) {

        throw new Error(
          await this.readError(
            response
          )
        );
      }


      const body =
        await response.json();


      this.showForm.set(
        false
      );


      this.selectedCard.set(
        null
      );


      await this.loadAll();


      this.successMessage.set(

        body.message
        ||
        'Manual Card removed.'
      );

    }
    catch (
      error
    ) {

      this.errorMessage.set(

        error
        instanceof
        Error

          ?
          error.message

          :
          'Unable to delete Manual Card.'
      );

    }
    finally {

      this.isSaving.set(
        false
      );
    }
  }


  /*
  |--------------------------------------------------------------------------
  | HELPERS
  |--------------------------------------------------------------------------
  */

  private nextCardNumber():
    string {

    const numbers =
      this.cards()

        .map(
          (
            card
          ) => {

            const match =
              card
                .card_number
                .match(
                  /(\d+)$/
                );


            return match
              ?
              Number(
                match[1]
              )
              :
              0;
          }
        )

        .filter(
          (
            value
          ) =>
            Number.isFinite(
              value
            )
        );


    const next =
      numbers.length

        ?
        Math.max(
          ...numbers
        )
        +
        1

        :
        1;


    return `Card ${next}`;
  }


  private defaultEventDayId():
    number | null {

    const openDay =
      this
        .eventDays()
        .find(
          (
            day
          ) =>
            day.status
            ===
            'OPEN'
        );


    return (
      openDay?.id

      ??

      this.eventDays()[0]
        ?.id

      ??

      null
    );
  }


  private clearMessages():
    void {

    this.errorMessage.set(
      null
    );


    this.successMessage.set(
      null
    );
  }


  private async readError(
    response:
      Response
  ):
    Promise<string> {

    try {

      const body =
        await response.json();


      if (
        body.errors
      ) {

        const first =
          Object
            .values(
              body.errors
            )
            .flat()[0];


        if (
          typeof first
          ===
          'string'
        ) {

          return first;
        }
      }


      return (
        body.message
        ||
        'The request could not be completed.'
      );

    }
    catch {

      return 'The request could not be completed.';
    }
  }
}
