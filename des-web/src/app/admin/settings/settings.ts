import { inject } from '@angular/core';
import { EventSetupLock } from '../../core/event-setup-lock';
import { Component, OnInit, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import QRCode from 'qrcode';
import { environment } from '../../../environments/environment';
import { AuthorizationScanner } from '../authorization-scanner/authorization-scanner';
import {
  AdminAuthorizationService,
  AdminProtectedAction,
  SharedAuthorizationQr
} from '../../core/admin-authorization.service';

const API_BASE = environment.apiBaseUrl;

export type BoothRequirementMode =
  | 'fixed_quotas'
  | 'flexible_selection';

export interface EventSettings {
  id?: number;
  name?: string;
  venue?: string;
  booth_requirement_mode: BoothRequirementMode;
  centerpiece_always_included: boolean;
  quota_centerpiece: number;
  quota_big_four: number;
  quota_confirmed: number;
  quota_wildcard: number;
  total_required_booths: number;
  required_booth_ids: number[];
}

export interface RequiredBoothOption {
  id: number;
  booth_name: string;
  category: string;
  zone: string;
  required: boolean;
}

interface AdminRecord {
  id: number;
  name: string;
  email: string;
  is_admin: boolean;
  created_at: string;
}

interface ScannerRequest {
  action: AdminProtectedAction;
  targetId: number | null;
  title: string;
  description: string;
  afterAuthorize:
    | 'add-admin'
    | 'edit-admin'
    | 'delete-admin';
}

@Component({
  selector: 'app-admin-settings',
  standalone: true,
  imports: [
    CommonModule,
    FormsModule,
    RouterLink,
    AuthorizationScanner
  ],
  templateUrl: './settings.html',
  styleUrls: ['./settings.scss']
})
export class Settings implements OnInit {
  archiveOpen = signal(false);
  maintenanceInfo = signal<'archive' | null>(null);
  archiving = signal(false);
  archivePassword = '';
  archiveConfirmation = '';
  archiveError = signal('');
  archiveSuccess = signal('');
  async archiveSystemData(): Promise<void> {
    if (this.archiving() || this.archiveConfirmation !== 'ARCHIVE EVENT DATA') return;
    this.archiving.set(true);
    this.archiveError.set('');
    try {
      const response = await fetch(`${API_BASE}/admin/system-archive-data`, {
        method: 'POST', headers: this.authHeaders(true),
        body: JSON.stringify({ password: this.archivePassword, confirmation: this.archiveConfirmation })
      });
      const data = await response.json();
      if (!response.ok) { this.archiveError.set(Object.values(data.errors ?? {}).flat().join(' ') || data.message || 'Unable to archive event data.'); return; }
      for (const key of ['participant_id', 'participant_code', 'participant_name', 'participation_mode', 'des_participant_session']) localStorage.removeItem(key);
      this.archiveSuccess.set(data.message);
      this.archiveOpen.set(false);
      this.archiveConfirmation = '';
      await Promise.all([this.loadSettings(), this.setupLock.refresh()]);
    } catch { this.archiveError.set('Unable to archive event data. Check the connection and try again.'); }
    finally { this.archiving.set(false); this.archivePassword = ''; }
  }

  readonly setupLock = inject(EventSetupLock);

  isLoading = signal(true);
  isSaving = signal(false);
  saveSuccess = signal(false);
  saveError = signal<string | null>(null);

  eventName = signal('');
  eventVenue = signal('');

  requirementMode =
    signal<BoothRequirementMode>(
      'fixed_quotas'
    );

  centerpieceAlwaysIncluded =
    signal(true);

  quotaCenterpiece =
    signal(1);

  quotaBigFour =
    signal(3);

  quotaConfirmed =
    signal(3);

  quotaWildcard =
    signal(3);

  totalRequiredBooths =
    signal(10);

  boothOptions =
    signal<RequiredBoothOption[]>(
      []
    );

  selectedBoothIds =
    signal<Set<number>>(
      new Set()
    );

  admins =
    signal<AdminRecord[]>(
      []
    );

  currentAdminId =
    signal<number | null>(
      null
    );

  sharedQr =
    signal<SharedAuthorizationQr | null>(
      null
    );

  authorizationQrImage =
    signal('');

  adminLoading =
    signal(false);

  adminMessage =
    signal<string | null>(
      null
    );

  adminError =
    signal<string | null>(
      null
    );

  /*
   * Authorization QR is locked by default.
   *
   * The real QR is not requested from Laravel
   * until the correct password is submitted.
   */
  qrUnlocked =
    signal(false);

  showQrUnlockModal =
    signal(false);

  qrUnlocking =
    signal(false);

  qrUnlockError =
    signal<string | null>(
      null
    );

  qrViewPassword =
    '';

  scannerRequest =
    signal<ScannerRequest | null>(
      null
    );

  showAdminForm =
    signal(false);

  adminFormMode =
    signal<
      'add'
      |
      'edit'
    >(
      'add'
    );

  selectedAdmin =
    signal<AdminRecord | null>(
      null
    );

  adminAuthorizationToken =
    '';

  adminName =
    '';

  adminEmail =
    '';

  adminPassword =
    '';

  constructor(
    private authorizationService:
      AdminAuthorizationService
  ) {
  }

  ngOnInit():
    void {
    void this.setupLock.refresh();

    void Promise.all([
      this.loadSettings(),
      this.loadAdminManagement()
    ]);
  }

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

  async loadSettings():
    Promise<void> {

    this.isLoading.set(
      true
    );

    try {

      const [
        settingsResponse,
        optionsResponse
      ] =
        await Promise.all([

          fetch(
            `${API_BASE}/admin/events/settings`,
            {
              headers:
                this.authHeaders()
            }
          ),

          fetch(
            `${API_BASE}/admin/events/required-booth-options`,
            {
              headers:
                this.authHeaders()
            }
          )
        ]);

      if (
        settingsResponse.ok
      ) {

        const data:
          EventSettings =
            await settingsResponse.json();

        this.eventName.set(
          data.name
          ??
          ''
        );

        this.eventVenue.set(
          data.venue
          ??
          ''
        );

        this.requirementMode.set(
          data.booth_requirement_mode
          ??
          'fixed_quotas'
        );

        this.centerpieceAlwaysIncluded.set(
          data.centerpiece_always_included
          ??
          true
        );

        this.quotaCenterpiece.set(
          data.quota_centerpiece
          ??
          1
        );

        this.quotaBigFour.set(
          data.quota_big_four
          ??
          3
        );

        this.quotaConfirmed.set(
          data.quota_confirmed
          ??
          3
        );

        this.quotaWildcard.set(
          data.quota_wildcard
          ??
          3
        );

        this.totalRequiredBooths.set(
          data.total_required_booths

          ??

          (
            this.quotaCenterpiece()
            +
            this.quotaBigFour()
            +
            this.quotaConfirmed()
            +
            this.quotaWildcard()
          )
        );

        this.selectedBoothIds.set(
          new Set(
            data.required_booth_ids
            ??
            []
          )
        );
      }

      if (
        optionsResponse.ok
      ) {

        const options:
          RequiredBoothOption[] =
            await optionsResponse.json();

        this.boothOptions.set(
          options
        );

        if (
          this.selectedBoothIds().size
          ===
          0
        ) {

          this.selectedBoothIds.set(
            new Set(
              options
                .filter(
                  option =>
                    option.required
                )
                .map(
                  option =>
                    option.id
                )
            )
          );
        }
      }

    }
    catch (
      error
    ) {

      console.error(
        'Failed to load settings:',
        error
      );

      this.saveError.set(
        'Unable to load event settings.'
      );

    }
    finally {

      this.isLoading.set(
        false
      );
    }
  }

  async loadAdminManagement():
    Promise<void> {

    this.adminLoading.set(
      true
    );

    this.adminError.set(
      null
    );

    try {

      const [
        adminsResponse,
        meResponse
      ] =
        await Promise.all([

          fetch(
            `${API_BASE}/admin/manage-admins`,
            {
              headers:
                this.authHeaders()
            }
          ),

          fetch(
            `${API_BASE}/admin/me`,
            {
              headers:
                this.authHeaders()
            }
          )

        ]);

      if (
        !adminsResponse.ok
      ) {

        throw new Error(
          await this.readError(
            adminsResponse
          )
        );
      }

      this.admins.set(
        await adminsResponse.json()
      );

      if (
        meResponse.ok
      ) {

        const me =
          await meResponse.json();

        this.currentAdminId.set(
          Number(
            me.id
          )
        );
      }

      /*
       * IMPORTANT:
       * Do not fetch the Authorization QR
       * automatically.
       */
      this.sharedQr.set(
        null
      );

      this.qrUnlocked.set(
        false
      );

    }
    catch (
      error
    ) {

      this.adminError.set(
        error
        instanceof
        Error
          ?
        error.message
          :
        'Unable to load Admin Management.'
      );

    }
    finally {

      this.adminLoading.set(
        false
      );
    }
  }

  setMode(
    mode:
      BoothRequirementMode
  ):
    void {

    this.requirementMode.set(
      mode
    );
  }

  updateTotal():
    void {

    const total =
      Number(
        this.quotaCenterpiece()
      )
      +
      Number(
        this.quotaBigFour()
      )
      +
      Number(
        this.quotaConfirmed()
      )
      +
      Number(
        this.quotaWildcard()
      );

    this.totalRequiredBooths.set(
      total
    );
  }

  toggleBooth(
    id:
      number
  ):
    void {

    const selected =
      new Set(
        this.selectedBoothIds()
      );

    if (
      selected.has(
        id
      )
    ) {

      selected.delete(
        id
      );

    }
    else {

      selected.add(
        id
      );
    }

    this.selectedBoothIds.set(
      selected
    );
  }

  isBoothSelected(
    id:
      number
  ):
    boolean {

    return this
      .selectedBoothIds()
      .has(
        id
      );
  }

  async saveSettings():
    Promise<void> {

    this.isSaving.set(
      true
    );

    this.saveSuccess.set(
      false
    );

    this.saveError.set(
      null
    );

    const payload:
      Record<
        string,
        unknown
      > = {

        name:
          this.eventName().trim(),

        venue:
          this.eventVenue().trim(),

        booth_requirement_mode:
          this.requirementMode(),

        centerpiece_always_included:
          this.centerpieceAlwaysIncluded(),

        quota_centerpiece:
          Number(
            this.quotaCenterpiece()
          ),

        quota_big_four:
          Number(
            this.quotaBigFour()
          ),

        quota_confirmed:
          Number(
            this.quotaConfirmed()
          ),

        quota_wildcard:
          Number(
            this.quotaWildcard()
          ),

        total_required_booths:
          Number(
            this.totalRequiredBooths()
          )
      };

    if (
      this.requirementMode()
      ===
      'flexible_selection'
    ) {

      payload[
        'required_booth_ids'
      ] =
        Array.from(
          this.selectedBoothIds()
        );
    }

    try {

      const response =
        await fetch(
          `${API_BASE}/admin/events/settings`,
          {
            method:
              'PUT',

            headers:
              this.authHeaders(
                true
              ),

            body:
              JSON.stringify(
                payload
              )
          }
        );

      if (
        response.ok
      ) {

        this.saveSuccess.set(
          true
        );

        setTimeout(
          () =>
            this.saveSuccess.set(
              false
            ),
          4000
        );

      }
      else {

        this.saveError.set(
          await this.readError(
            response
          )
        );
      }

    }
    catch (
      error
    ) {

      console.error(
        'Error saving settings:',
        error
      );

      this.saveError.set(
        'Network error occurred while saving.'
      );

    }
    finally {

      this.isSaving.set(
        false
      );
    }
  }

  requestAddAdmin():
    void {

    this.clearAdminMessages();

    this.scannerRequest.set({

      action:
        'admin.create',

      targetId:
        null,

      title:
        'Admin Authorization Scanner',

      description:
        'Scan the shared Authorization QR before adding an administrator.',

      afterAuthorize:
        'add-admin'
    });
  }

  requestEditAdmin(
    admin:
      AdminRecord
  ):
    void {

    this.clearAdminMessages();

    this.selectedAdmin.set(
      admin
    );

    this.scannerRequest.set({

      action:
        'admin.update',

      targetId:
        admin.id,

      title:
        'Admin Authorization Scanner',

      description:
        `Scan the shared Authorization QR before editing ${admin.name}.`,

      afterAuthorize:
        'edit-admin'
    });
  }

  requestDeleteAdmin(
    admin:
      AdminRecord
  ):
    void {

    this.clearAdminMessages();

    if (
      admin.id
      ===
      this.currentAdminId()
    ) {

      this.adminError.set(
        'You cannot delete the admin account that is currently signed in.'
      );

      return;
    }

    const confirmed =
      window.confirm(
        `Delete/deactivate ${admin.name}? Historical Manual Card records will keep the admin name.`
      );

    if (
      !confirmed
    ) {

      return;
    }

    this.selectedAdmin.set(
      admin
    );

    this.scannerRequest.set({

      action:
        'admin.delete',

      targetId:
        admin.id,

      title:
        'Admin Delete Authorization',

      description:
        `Scan the same shared Authorization QR to deactivate ${admin.name}.`,

      afterAuthorize:
        'delete-admin'
    });
  }

  onScannerClosed():
    void {

    this.scannerRequest.set(
      null
    );
  }

  async onAdminAuthorized(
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
      'delete-admin'
    ) {

      await this.deleteSelectedAdmin(
        ticket
      );

      return;
    }

    this.adminAuthorizationToken =
      ticket;

    this.adminPassword =
      '';

    if (
      request.afterAuthorize
      ===
      'add-admin'
    ) {

      this.adminFormMode.set(
        'add'
      );

      this.selectedAdmin.set(
        null
      );

      this.adminName =
        '';

      this.adminEmail =
        '';

    }
    else {

      const admin =
        this.selectedAdmin();

      if (
        !admin
      ) {

        return;
      }

      this.adminFormMode.set(
        'edit'
      );

      this.adminName =
        admin.name;

      this.adminEmail =
        admin.email;
    }

    this.showAdminForm.set(
      true
    );
  }

  closeAdminForm():
    void {

    this.showAdminForm.set(
      false
    );

    this.adminAuthorizationToken =
      '';

    this.adminPassword =
      '';

    this.selectedAdmin.set(
      null
    );
  }

  async saveAdmin():
    Promise<void> {

    if (
      !this.adminName.trim()
      ||
      !this.adminEmail.trim()
    ) {

      this.adminError.set(
        'Admin name and email are required.'
      );

      return;
    }

    if (
      this.adminFormMode()
      ===
      'add'
      &&
      this.adminPassword.length
      <
      8
    ) {

      this.adminError.set(
        'A new admin password must contain at least 8 characters.'
      );

      return;
    }

    if (
      !this.adminAuthorizationToken
    ) {

      this.adminError.set(
        'Authorization expired. Close the form and scan the shared Authorization QR again.'
      );

      return;
    }

    this.adminLoading.set(
      true
    );

    this.clearAdminMessages();

    try {

      const isEdit =
        this.adminFormMode()
        ===
        'edit';

      const admin =
        this.selectedAdmin();

      const url =
        isEdit
        &&
        admin

          ?

        `${API_BASE}/admin/manage-admins/${admin.id}`

          :

        `${API_BASE}/admin/manage-admins`;

      const payload:
        Record<
          string,
          string
        > = {

        name:
          this.adminName.trim(),

        email:
          this.adminEmail.trim()
      };

      if (
        this.adminPassword
      ) {

        payload[
          'password'
        ] =
          this.adminPassword;
      }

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
                  this.adminAuthorizationToken,
                  true
                ),

            body:
              JSON.stringify(
                payload
              )
          }
        );

      if (
        !response.ok
      ) {

        if (
          response.status
          ===
          403
        ) {

          this.adminAuthorizationToken =
            '';
        }

        throw new Error(
          await this.readError(
            response
          )
        );
      }

      const body =
        await response.json();

      this.showAdminForm.set(
        false
      );

      this.adminAuthorizationToken =
        '';

      this.adminPassword =
        '';

      this.selectedAdmin.set(
        null
      );

      await this.loadAdminManagement();

      this.adminMessage.set(
        body.message
        ||
        'Admin saved successfully.'
      );

    }
    catch (
      error
    ) {

      this.adminError.set(
        error
        instanceof
        Error
          ?
        error.message
          :
        'Unable to save admin.'
      );

    }
    finally {

      this.adminLoading.set(
        false
      );
    }
  }

  /*
  |--------------------------------------------------------------------------
  | AUTHORIZATION QR PASSWORD
  |--------------------------------------------------------------------------
  */

  openQrUnlock():
    void {

    this.qrViewPassword =
      '';

    this.qrUnlockError.set(
      null
    );

    this.showQrUnlockModal.set(
      true
    );
  }

  closeQrUnlock():
    void {

    if (
      this.qrUnlocking()
    ) {

      return;
    }

    this.qrViewPassword =
      '';

    this.qrUnlockError.set(
      null
    );

    this.showQrUnlockModal.set(
      false
    );
  }

  async unlockAuthorizationQr():
    Promise<void> {

    const password =
      this
        .qrViewPassword
        .trim();

    if (
      !password
    ) {

      this.qrUnlockError.set(
        'Password is required.'
      );

      return;
    }

    this.qrUnlocking.set(
      true
    );

    this.qrUnlockError.set(
      null
    );

    try {

      const response =
        await fetch(
          `${API_BASE}/admin/authorization-qr`,
          {
            method:
              'POST',

            headers:
              this.authHeaders(
                true
              ),

            body:
              JSON.stringify({
                password
              })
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

      const qr:
        SharedAuthorizationQr =
          await response.json();

      this.sharedQr.set(
        qr
      );

      this.authorizationQrImage.set(
        await QRCode.toDataURL(
          qr.qr_value,
          {
            width: 420,
            margin: 2,
            errorCorrectionLevel: 'M'
          }
        )
      );

      this.qrUnlocked.set(
        true
      );

      this.showQrUnlockModal.set(
        false
      );

      this.qrViewPassword =
        '';

      this.qrUnlockError.set(
        null
      );

    }
    catch (
      error
    ) {

      this.sharedQr.set(
        null
      );

      this.qrUnlocked.set(
        false
      );

      this.qrUnlockError.set(
        error
        instanceof
        Error
          ?
        error.message
          :
        'Unable to unlock the Authorization QR.'
      );

    }
    finally {

      this.qrUnlocking.set(
        false
      );
    }
  }

  lockAuthorizationQr():
    void {

    this.sharedQr.set(
      null
    );

    this.authorizationQrImage.set(
      ''
    );

    this.qrUnlocked.set(
      false
    );

    this.qrViewPassword =
      '';

    this.qrUnlockError.set(
      null
    );
  }

  authorizationQrImageUrl():
    string {

    return this.authorizationQrImage();
  }

  printAuthorizationQr():
    void {

    const qr =
      this.sharedQr();

    if (
      !qr
    ) {

      return;
    }

    const imageUrl =
      this.authorizationQrImageUrl();

    const popup =
      window.open(
        '',
        '_blank',
        'width=700,height=850'
      );

    if (
      !popup
    ) {

      this.adminError.set(
        'Pop-up blocked. Allow pop-ups to print the Authorization QR.'
      );

      return;
    }

    popup.document.write(`
      <!doctype html>
      <html>
        <head>
          <title>RSTW Shared Authorization QR</title>
          <style>
            body {
              font-family: Arial, sans-serif;
              text-align: center;
              padding: 40px;
              color: #351b14;
            }

            h1 {
              color: #7f1d1d;
            }

            img {
              width: 420px;
              max-width: 90vw;
              border: 2px solid #d79a2b;
              border-radius: 16px;
            }

            .note {
              max-width: 520px;
              margin: 20px auto;
              line-height: 1.5;
            }

            @media print {
              button {
                display: none;
              }
            }
          </style>
        </head>

        <body>
          <h1>
            RSTW Shared Admin Authorization QR
          </h1>

          <p class="note">
            Use this ONE QR for Manual Card and
            Admin Management Add, Edit, and Delete
            authorization.
          </p>

          <img
            src="${imageUrl}"
            alt="Shared Authorization QR"
          />

          <p class="note">
            Store this printed QR securely with
            the authorized event supervisor.
          </p>

          <button onclick="window.print()">
            Print
          </button>
        </body>
      </html>
    `);

    popup.document.close();
  }

  private async deleteSelectedAdmin(
    ticket:
      string
  ):
    Promise<void> {

    const admin =
      this.selectedAdmin();

    if (
      !admin
    ) {

      return;
    }

    this.adminLoading.set(
      true
    );

    this.clearAdminMessages();

    try {

      const response =
        await fetch(
          `${API_BASE}/admin/manage-admins/${admin.id}`,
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

      this.selectedAdmin.set(
        null
      );

      await this.loadAdminManagement();

      this.adminMessage.set(
        body.message
        ||
        'Admin deactivated successfully.'
      );

    }
    catch (
      error
    ) {

      this.adminError.set(
        error
        instanceof
        Error
          ?
        error.message
          :
        'Unable to delete admin.'
      );

    }
    finally {

      this.adminLoading.set(
        false
      );
    }
  }

  private clearAdminMessages():
    void {

    this.adminMessage.set(
      null
    );

    this.adminError.set(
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
