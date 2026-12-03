import {
  CommonModule
} from '@angular/common';

import {
  Component,
  EventEmitter,
  Input,
  OnDestroy,
  OnInit,
  Output,
  inject,
  signal
} from '@angular/core';

import {
  FormsModule
} from '@angular/forms';

import {
  Html5Qrcode
} from 'html5-qrcode';

import {
  environment
} from '../../../environments/environment';

import {
  AdminProtectedAction
} from '../../core/admin-authorization.service';

import {
  UsbScannerInputComponent
} from '../../core/usb-scanner-input/usb-scanner-input';

import {
  UsbScannerService
} from '../../core/usb-scanner.service';


const API_BASE =
  environment.apiBaseUrl;

const READER_ID =
  'admin-authorization-qr-reader';


interface AuthorizationResponse {
  message?: string;

  authorization_ticket?: string;

  ticket?: string;

  authorization_token?: string;

  token?: string;

  errors?: Record<
    string,
    unknown
  >;
}


@Component({
  selector:
    'app-authorization-scanner',

  standalone:
    true,

  imports: [
    CommonModule,
    FormsModule,
    UsbScannerInputComponent
  ],

  templateUrl:
    './authorization-scanner.html',

  styleUrls: [
    './authorization-scanner.scss'
  ]
})
export class AuthorizationScanner
  implements OnInit, OnDestroy {


  /*
  |--------------------------------------------------------------------------
  | INPUTS
  |--------------------------------------------------------------------------
  */

  @Input()
  action!:
    AdminProtectedAction;


  @Input()
  targetId:
    number | null =
      null;


  @Input()
  title =
    'Authorization Scanner';


  @Input()
  description =
    'Scan the shared Authorization QR to continue.';


  /*
  |--------------------------------------------------------------------------
  | OUTPUTS
  |--------------------------------------------------------------------------
  */

  @Output()
  authorized =
    new EventEmitter<string>();


  @Output()
  closed =
    new EventEmitter<void>();


  /*
  |--------------------------------------------------------------------------
  | UI STATE
  |--------------------------------------------------------------------------
  */

  manualQrInput =
    signal('');


  cameraActive =
    signal(false);


  cameraError =
    signal<
      string | null
    >(
      null
    );


  verifying =
    signal(false);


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

  public readonly usbScannerService = inject(UsbScannerService);


  /*
  |--------------------------------------------------------------------------
  | CAMERA
  |--------------------------------------------------------------------------
  */

  private html5Qr:
    Html5Qrcode | null =
      null;


  private handlingScan =
    false;


  private destroyed =
    false;


  private startTimer:
    ReturnType<
      typeof setTimeout
    > | null =
      null;


  private emitTimer:
    ReturnType<
      typeof setTimeout
    > | null =
      null;

  private previousBodyOverflow =
    '';


  /*
  |--------------------------------------------------------------------------
  | LIFECYCLE
  |--------------------------------------------------------------------------
  */

  ngOnInit():
    void {

    this.previousBodyOverflow =
      document.body.style.overflow;

    document.body.style.overflow =
      'hidden';

    this.startTimer =
      setTimeout(
        () => {

          if (
            this.destroyed
          ) {

            return;
          }


          void this.startCamera();
        },
        150
      );
  }


  ngOnDestroy():
    void {

    this.destroyed =
      true;

    document.body.style.overflow =
      this.previousBodyOverflow;


    if (
      this.startTimer
    ) {

      clearTimeout(
        this.startTimer
      );
    }


    if (
      this.emitTimer
    ) {

      clearTimeout(
        this.emitTimer
      );
    }


    void this.stopCamera();
  }


  /*
  |--------------------------------------------------------------------------
  | CLOSE
  |--------------------------------------------------------------------------
  */

  closeScanner():
    void {

    if (
      this.verifying()
    ) {

      return;
    }


    void this.stopCamera();


    this.manualQrInput.set(
      ''
    );


    this.cameraError.set(
      null
    );


    this.errorMessage.set(
      null
    );


    this.successMessage.set(
      null
    );


    this.handlingScan =
      false;


    this.closed.emit();
  }


  /*
  |--------------------------------------------------------------------------
  | CAMERA
  |--------------------------------------------------------------------------
  */

  private async startCamera():
    Promise<void> {

    if (
      this.destroyed
      ||
      this.html5Qr
      ||
      this.verifying()
    ) {

      return;
    }


    const reader =
      document.getElementById(
        READER_ID
      );


    if (
      !reader
    ) {

      this.cameraError.set(
        'Scanner container is not ready. Please try again.'
      );

      return;
    }


    if (
      !navigator.mediaDevices
        ?.getUserMedia
    ) {

      this.cameraActive.set(
        false
      );


      this.cameraError.set(
        'Camera is unavailable. Use HTTPS or localhost, allow camera access, then try again.'
      );

      return;
    }


    this.cameraError.set(
      null
    );


    this.handlingScan =
      false;


    try {

      const scanner =
        new Html5Qrcode(
          READER_ID,
          {
            verbose:
              false
          }
        );


      this.html5Qr =
        scanner;


      await scanner.start(

        {
          facingMode:
            'environment'
        },

        {
          fps:
            10,

          qrbox: {
            width:
              220,

            height:
              220
          }
        },

        (
          decodedText:
            string
        ) => {
          if (this.usbScannerService.isDuplicate(decodedText, 2500)) {
            return;
          }

          this.onCameraDecode(
            decodedText
          );
        },

        () => {
          /*
           * QR decode misses are normal while
           * the camera is running.
           */
        }
      );


      if (
        this.destroyed
      ) {

        await this.stopCamera();

        return;
      }


      this.cameraActive.set(
        true
      );


      this.cameraError.set(
        null
      );

    }
    catch (
      error:
        unknown
    ) {

      console.error(
        'Authorization camera start failed:',
        error
      );


      this.html5Qr =
        null;


      this.cameraActive.set(
        false
      );


      const errorName =
        this.getErrorName(
          error
        );


      if (
        errorName
        ===
        'NotAllowedError'
      ) {

        this.cameraError.set(
          'Camera permission was denied. Allow camera access in your browser, then retry.'
        );

      }
      else if (
        errorName
        ===
        'NotFoundError'
      ) {

        this.cameraError.set(
          'No camera was found on this device.'
        );

      }
      else {

        this.cameraError.set(
          'The camera could not be started. Please retry.'
        );
      }
    }
  }


  private async stopCamera():
    Promise<void> {

    const scanner =
      this.html5Qr;


    this.html5Qr =
      null;


    this.cameraActive.set(
      false
    );


    if (
      !scanner
    ) {

      return;
    }


    try {

      await scanner.stop();

    }
    catch {
      /*
       * Scanner may already have stopped.
       */
    }


    try {

      scanner.clear();

    }
    catch {
      /*
       * Ignore cleanup errors.
       */
    }
  }


  retryCamera():
    void {

    if (
      this.verifying()
    ) {

      return;
    }


    void this.stopCamera();


    this.cameraError.set(
      null
    );


    this.errorMessage.set(
      null
    );


    this.successMessage.set(
      null
    );


    this.handlingScan =
      false;


    this.startTimer =
      setTimeout(
        () => {

          if (
            !this.destroyed
          ) {

            void this.startCamera();
          }
        },
        150
      );
  }


  private onCameraDecode(
    decodedText:
      string
  ):
    void {

    if (
      this.handlingScan
      ||
      this.verifying()
    ) {

      return;
    }


    const qrValue =
      decodedText.trim();


    if (
      !qrValue
    ) {

      return;
    }


    this.handlingScan =
      true;


    this.manualQrInput.set(
      qrValue
    );


    void this.stopCamera();


    void this.verifyAuthorization(
      qrValue
    );
  }


  onUsbAuthorizationScan(code: string): void {
    if (this.verifying()) {
      return;
    }
    this.handlingScan = true;
    this.manualQrInput.set(code);
    void this.stopCamera();
    void this.verifyAuthorization(code);
  }

  /*
  |--------------------------------------------------------------------------
  | MANUAL QR
  |--------------------------------------------------------------------------
  */

  submitManualQr():
    void {

    const qrValue =
      this.manualQrInput()
        .trim();


    if (
      !qrValue
      ||
      this.verifying()
    ) {

      return;
    }


    this.handlingScan =
      true;


    void this.stopCamera();


    void this.verifyAuthorization(
      qrValue
    );
  }


  /*
  |--------------------------------------------------------------------------
  | AUTHORIZATION
  |--------------------------------------------------------------------------
  */

  private async verifyAuthorization(
    qrValue:
      string
  ):
    Promise<void> {

    if (
      this.verifying()
    ) {

      return;
    }

    this.usbScannerService.recordScan(qrValue);


    this.verifying.set(
      true
    );


    this.errorMessage.set(
      null
    );


    this.successMessage.set(
      null
    );


    try {

      const response =
        await fetch(
          `${API_BASE}/admin/authorize-action`,
          {
            method:
              'POST',

            headers: {

              Authorization:
                `Bearer ${
                  localStorage.getItem(
                    'admin_token'
                  )
                  ||
                  ''
                }`,

              Accept:
                'application/json',

              'Content-Type':
                'application/json'
            },

            body:
              JSON.stringify({

                qr_value:
                  qrValue,

                action:
                  this.action,

                target_id:
                  this.targetId
              })
          }
        );


      const body =
        await this.readResponse(
          response
        );


      if (
        !response.ok
      ) {

        throw new Error(
          this.extractErrorMessage(
            body
          )
        );
      }


      const ticket =
        this.extractTicket(
          body
        );


      if (
        !ticket
      ) {

        throw new Error(
          'Authorization was accepted, but the server did not return an authorization ticket.'
        );
      }


      this.successMessage.set(

        this.getString(
          body[
            'message'
          ]
        )
        ||
        'Authorization confirmed.'
      );


      this.manualQrInput.set(
        ''
      );


      this.handlingScan =
        false;


      /*
       * Small delay so the authorized message
       * is visible before the parent opens the
       * protected form/action.
       */
      this.emitTimer =
        setTimeout(
          () => {

            if (
              !this.destroyed
            ) {

              this.authorized.emit(
                ticket
              );
            }
          },
          350
        );

    }
    catch (
      error
    ) {

      console.error(
        'Authorization verification failed:',
        error
      );


      this.errorMessage.set(

        error
        instanceof
        Error

          ?
          error.message

          :
          'Unable to verify the Authorization QR.'
      );


      this.successMessage.set(
        null
      );


      this.handlingScan =
        false;


      this.scheduleCameraRestart();

    }
    finally {

      this.verifying.set(
        false
      );
    }
  }


  private scheduleCameraRestart():
    void {

    this.startTimer =
      setTimeout(
        () => {

          if (
            this.destroyed
            ||
            this.verifying()
          ) {

            return;
          }


          void this.startCamera();
        },
        800
      );
  }


  /*
  |--------------------------------------------------------------------------
  | RESPONSE HELPERS
  |--------------------------------------------------------------------------
  */

  private async readResponse(
    response:
      Response
  ):
    Promise<
      Record<
        string,
        unknown
      >
    > {

    try {

      const body:
        unknown =
          await response.json();


      if (
        body
        &&
        typeof body
        ===
        'object'
        &&
        !Array.isArray(
          body
        )
      ) {

        return body as Record<
          string,
          unknown
        >;
      }


      return {};

    }
    catch {

      return {};
    }
  }


  private extractTicket(
    body:
      Record<
        string,
        unknown
      >
  ):
    string | null {

    const possibleValues = [

      body[
        'authorization_ticket'
      ],

      body[
        'ticket'
      ],

      body[
        'authorization_token'
      ],

      body[
        'token'
      ]
    ];


    for (
      const value
      of
      possibleValues
    ) {

      const ticket =
        this.getString(
          value
        );


      if (
        ticket
      ) {

        return ticket;
      }
    }


    return null;
  }


  private extractErrorMessage(
    body:
      Record<
        string,
        unknown
      >
  ):
    string {

    const message =
      this.getString(
        body[
          'message'
        ]
      );


    if (
      message
    ) {

      return message;
    }


    const errors =
      body[
        'errors'
      ];


    if (
      errors
      &&
      typeof errors
      ===
      'object'
      &&
      !Array.isArray(
        errors
      )
    ) {

      for (
        const value
        of
        Object.values(
          errors
        )
      ) {

        if (
          typeof value
          ===
          'string'
        ) {

          return value;
        }


        if (
          Array.isArray(
            value
          )
        ) {

          const first =
            value.find(
              item =>
                typeof item
                ===
                'string'
            );


          if (
            typeof first
            ===
            'string'
          ) {

            return first;
          }
        }
      }
    }


    return 'Authorization failed. The QR code is invalid or could not be verified.';
  }


  private getString(
    value:
      unknown
  ):
    string | null {

    if (
      typeof value
      !==
      'string'
    ) {

      return null;
    }


    const result =
      value.trim();


    return result
      ?
      result
      :
      null;
  }


  private getErrorName(
    error:
      unknown
  ):
    string {

    if (
      error
      &&
      typeof error
      ===
      'object'
      &&
      'name'
      in
      error
    ) {

      const name =
        (
          error as {
            name?:
              unknown;
          }
        ).name;


      return typeof name
        ===
        'string'

          ?
          name

          :
          '';
    }


    return '';
  }
}
