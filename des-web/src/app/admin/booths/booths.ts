import { inject } from '@angular/core';
import { EventSetupLock } from '../../core/event-setup-lock';
import {
  Component,
  OnInit,
  computed,
  signal
} from '@angular/core';

import {
  CommonModule
} from '@angular/common';

import {
  FormsModule
} from '@angular/forms';

import QRCode from 'qrcode';

import {
  environment
} from '../../../environments/environment';

import {
  EventContextService
} from '../../core/event-context';

import { StatusMenu, StatusMenuOption } from '../status-menu/status-menu';


const API_BASE =
  environment.apiBaseUrl;


export interface BoothRow {
  id: number;

  booth_name: string;

  booth_number?: string | null;

  name?: string;

  zone: string;

  category:
    | 'centerpiece'
    | 'big_four'
    | 'confirmed'
    | 'wildcard';

  description?: string;

  use_custom_logo: boolean;

  logo_url?: string | null;

  image_url?: string | null;

  qr_code: string;

  code?: string;

  status: string;
}


@Component({
  selector: 'app-admin-booths',

  standalone: true,

  imports: [
    CommonModule,
    FormsModule,
    StatusMenu
  ],

  templateUrl: './booths.html',

  styleUrls: [
    './booths.scss'
  ]
})
export class Booths implements OnInit {
  readonly setupLock = inject(EventSetupLock);

  booths =
    signal<BoothRow[]>(
      []
    );


  availableZones: string[] = [
    'Centerpiece',
    'Zone 1',
    'Zone 2',
    'Zone 3',
    'Zone 4',
    'Zone U',
    'No Zone'
  ];


  categories = [
    {
      value: 'centerpiece',
      label: 'Centerpiece'
    },

    {
      value: 'big_four',
      label: 'Big 4 Highlight Zone'
    },

    {
      value: 'confirmed',
      label: 'Confirmed Exhibitor'
    },

    {
      value: 'wildcard',
      label: 'Wildcard Exhibit'
    }
  ];


  showModal =
    signal<boolean>(
      false
    );


  isEditing =
    signal<boolean>(
      false
    );


  isSubmitting =
    signal<boolean>(
      false
    );


  currentId =
    signal<number | null>(
      null
    );


  boothName =
    signal<string>(
      ''
    );


  boothNumber =
    signal<string>(
      ''
    );


  selectedZone =
    signal<string>(
      ''
    );


  selectedCategory =
    signal<
      | 'centerpiece'
      | 'big_four'
      | 'confirmed'
      | 'wildcard'
      | ''
    >(
      ''
    );


  searchTerm = signal<string>('');


  categoryFilter = signal<string>('');


  zoneFilter = signal<string>('');


  showFilters = signal<boolean>(false);


  currentPage = signal(1);


  lastPage = signal(1);


  totalBooths = signal(0);


  filteredBooths = computed(() => this.booths());

  readonly pageSize = 10;

  emptyPageRows = computed(() => {
    if (this.totalBooths() === 0) {
      return [];
    }

    return Array.from({
      length: Math.max(0, this.pageSize - this.filteredBooths().length)
    });
  });


  boothDesc =
    signal<string>(
      ''
    );


  readonly boothStatusOptions: StatusMenuOption[] = [
    { value: 'active', label: 'Active', hint: 'Shown on Bingo cards and can be scanned.', tone: 'positive' },
    { value: 'inactive', label: 'Inactive', hint: 'No personnel. Every participant assigned this booth gets its stamp automatically.', tone: 'muted' },
  ];
  readonly statusSavingId = signal<number | null>(null);
  readonly statusNotice = signal('');
  readonly statusNoticeIsError = signal(false);

  async setBoothStatus(booth: BoothRow, status: string): Promise<void> {
    if (this.statusSavingId() !== null) return;
    this.statusSavingId.set(booth.id);
    this.statusNotice.set('');
    try {
      const response = await fetch(`${API_BASE}/admin/booths/${booth.id}/status`, {
        method: 'PATCH',
        headers: { ...(this.authHeaders() as Record<string, string>), 'Content-Type': 'application/json' },
        body: JSON.stringify({ status }),
      });
      const data = await response.json().catch(() => ({}));
      if (!response.ok) throw new Error(data.message || 'Unable to change the booth status.');
      this.booths.update(rows => rows.map(row => row.id === booth.id ? { ...row, status: data.booth?.status ?? status } : row));
      this.statusNoticeIsError.set(false);
      this.statusNotice.set(data.message || 'Booth status updated.');
    } catch (error) {
      this.statusNoticeIsError.set(true);
      this.statusNotice.set(error instanceof Error ? error.message : 'Unable to change the booth status.');
    } finally {
      this.statusSavingId.set(null);
    }
  }


  useCustomLogo =
    signal<boolean>(
      false
    );


  previewLogoUrl =
    signal<string | null>(
      null
    );


  cropSourceUrl =
    signal<string | null>(
      null
    );


  cropX = signal<number>(50);


  cropY = signal<number>(50);


  cropZoom = signal<number>(1);
  cropFit = signal<'cover' | 'contain'>('cover');
  cropPreviewUrl = signal<string | null>(null);
  cropLoading = signal(false);
  cropError = signal('');
  private cropImage: HTMLImageElement | null = null;
  private cropRevision = 0;

  async beginImageEdit(source = this.previewLogoUrl()): Promise<void> {
    if (!source) return;
    this.resetCropControls();
    const revision = this.cropRevision;
    this.cropSourceUrl.set(source);
    this.cropLoading.set(true);
    try {
      const image = new Image();
      image.src = source;
      await image.decode();
      if (revision !== this.cropRevision) return;
      this.cropImage = image;
      this.updateCropPreview();
    } catch {
      if (revision === this.cropRevision) this.cropError.set('Unable to load this image. Try choosing the file again.');
    } finally {
      if (revision === this.cropRevision) this.cropLoading.set(false);
    }
  }

  private renderCrop(size: number): HTMLCanvasElement {
    if (!this.cropImage) throw new Error('Image is not ready.');
    const image = this.cropImage;
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = size;
    const context = canvas.getContext('2d');
    if (!context) throw new Error('Image editing is unavailable.');
    const fit = this.cropFit() === 'contain' ? Math.min : Math.max;
    const scale = fit(size / image.naturalWidth, size / image.naturalHeight) * this.cropZoom();
    const width = image.naturalWidth * scale;
    const height = image.naturalHeight * scale;
    context.drawImage(image, (size - width) * this.cropX() / 100,
      (size - height) * this.cropY() / 100, width, height);
    return canvas;
  }

  updateCropPreview(): void {
    if (!this.cropImage) return;
    try {
      this.cropPreviewUrl.set(this.renderCrop(320).toDataURL('image/png'));
      this.cropError.set('');
    } catch {
      this.cropError.set('Unable to preview this image. Choose a local JPG, PNG, or WEBP file.');
    }
  }

  resetImageAdjustments(): void {
    this.cropX.set(50);
    this.cropY.set(50);
    this.cropZoom.set(1);
    this.cropFit.set('cover');
    this.updateCropPreview();
  }

  cancelImageEdit(): void { this.resetCropControls(); }



  selectedLogoFile:
    File | null =
      null;


  removeExistingLogo =
    signal<boolean>(
      false
    );


  showQrModal =
    signal<boolean>(
      false
    );


  selectedQrBooth =
    signal<BoothRow | null>(
      null
    );


  boothQrImageUrl =
    signal<string>(
      ''
    );


  private readonly maxImageBytes =
    4 * 1024 * 1024;


  private readonly allowedImageTypes:
    string[] = [
      'image/jpeg',
      'image/png',
      'image/webp'
    ];


  constructor(
    private eventContext:
      EventContextService
  ) {
  }


  ngOnInit(): void {
    void this.setupLock.refresh();

    void this.loadBooths();
  }


  /*
  |--------------------------------------------------------------------------
  | AUTH HEADERS
  |--------------------------------------------------------------------------
  */

  private authHeaders():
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


  /*
  |--------------------------------------------------------------------------
  | LOAD BOOTHS
  |--------------------------------------------------------------------------
  */

  async loadBooths():
    Promise<void> {

    try {

      const eventId =
        await this
          .eventContext
          .getActiveEventId();


      const params = new URLSearchParams({
        event_id: String(eventId),
        page: String(this.currentPage()),
        per_page: String(this.pageSize)
      });

      if (this.searchTerm().trim()) {
        params.set('search', this.searchTerm().trim());
      }

      if (this.categoryFilter()) {
        params.set('category', this.categoryFilter());
      }

      if (this.zoneFilter()) {
        params.set('zone', this.zoneFilter());
      }

      const response =
        await fetch(

          `${API_BASE}/admin/booths?${params.toString()}`,

          {
            headers:
              this.authHeaders()
          }
        );


      if (
        !response.ok
      ) {

        console.error(
          'Failed to load booths:',
          response.status
        );

        return;
      }


      const data = await response.json();


      this.booths.set(
        Array.isArray(data?.data) ? data.data : []
      );

      this.currentPage.set(Number(data?.current_page || 1));
      this.lastPage.set(Number(data?.last_page || 1));
      this.totalBooths.set(Number(data?.total || 0));

    }
    catch (
      error
    ) {

      console.error(
        'Failed to load booths:',
        error
      );
    }
  }


  applyBoothFilters(): void {
    this.currentPage.set(1);
    this.showFilters.set(false);
    void this.loadBooths();
  }


  goToPage(page: number): void {
    if (page < 1 || page > this.lastPage() || page === this.currentPage()) {
      return;
    }

    this.currentPage.set(page);
    void this.loadBooths();
  }


  /*
  |--------------------------------------------------------------------------
  | ADD BOOTH
  |--------------------------------------------------------------------------
  */

  openAddModal():
    void {

    this.isEditing.set(
      false
    );


    this.currentId.set(
      null
    );


    this.boothName.set(
      ''
    );


    this.boothNumber.set(
      ''
    );


    this.selectedZone.set(
      ''
    );


    this.selectedCategory.set(
      ''
    );


    this.boothDesc.set(
      ''
    );




    this.useCustomLogo.set(
      false
    );


    this.previewLogoUrl.set(
      null
    );


    this.resetCropControls();


    this.selectedLogoFile =
      null;


    this.removeExistingLogo.set(
      false
    );


    this.showModal.set(
      true
    );
  }


  /*
  |--------------------------------------------------------------------------
  | EDIT BOOTH
  |--------------------------------------------------------------------------
  */

  openEditModal(
    booth: BoothRow
  ):
    void {

    this.isEditing.set(
      true
    );


    this.currentId.set(
      booth.id
    );


    this.boothName.set(
      booth.booth_name
      ||
      booth.name
      ||
      ''
    );


    this.boothNumber.set(
      booth.booth_number
      ||
      ''
    );


    this.selectedZone.set(
      booth.zone
      ||
      'Zone 1'
    );


    this.selectedCategory.set(
      booth.category
      ||
      'confirmed'
    );


    this.boothDesc.set(
      booth.description
      ||
      ''
    );




    /*
     * Existing custom logo/image is shown
     * immediately in the Edit modal.
     */
    const currentImage =
      booth.logo_url
      ||
      booth.image_url
      ||
      null;


    this.useCustomLogo.set(
      Boolean(
        booth.use_custom_logo
        &&
        currentImage
      )
    );


    this.previewLogoUrl.set(
      currentImage
    );


    this.resetCropControls();


    this.selectedLogoFile =
      null;


    this.removeExistingLogo.set(
      false
    );


    this.showModal.set(
      true
    );
  }


  /*
  |--------------------------------------------------------------------------
  | CLOSE MODAL
  |--------------------------------------------------------------------------
  */

  closeModal():
    void {

    this.showModal.set(
      false
    );


    this.selectedLogoFile =
      null;


    this.resetCropControls();


    this.removeExistingLogo.set(
      false
    );
  }


  /*
  |--------------------------------------------------------------------------
  | CUSTOM IMAGE TOGGLE
  |--------------------------------------------------------------------------
  */

  toggleCustomLogo():
    void {

    this.resetCropControls();
    const nextValue =
      !this.useCustomLogo();


    this.useCustomLogo.set(
      nextValue
    );


    if (
      !nextValue
    ) {

      /*
       * User intentionally switched
       * from custom image back to Teki.
       */
      this.previewLogoUrl.set(
        null
      );


      this.selectedLogoFile =
        null;


      this.removeExistingLogo.set(
        true
      );

    }
    else {

      this.removeExistingLogo.set(
        false
      );
    }
  }


  /*
  |--------------------------------------------------------------------------
  | FILE SELECTION
  |--------------------------------------------------------------------------
  */

  onFileSelected(
    event: Event
  ):
    void {

    /*
     * IMPORTANT:
     * Keep this cast on one statement.
     *
     * Splitting "as HTMLInputElement"
     * onto another statement caused the
     * TS1434 error.
     */
    const input =
      event.target as HTMLInputElement;


    if (
      !input
    ) {
      return;
    }


    const file =
      input.files?.[0];


    if (
      !file
    ) {
      return;
    }


    /*
     * Only formats accepted by Laravel.
     */
    if (
      !this.allowedImageTypes.includes(
        file.type
      )
    ) {

      input.value =
        '';


      alert(
        'Unsupported image type. Please choose a JPG, PNG, or WEBP image.'
      );


      return;
    }


    /*
     * 4 MB maximum.
     */
    if (
      file.size
      >
      this.maxImageBytes
    ) {

      input.value =
        '';


      alert(
        'Image is too large. Maximum file size is 4 MB.'
      );


      return;
    }


    this.resetCropControls();
    const readRevision = this.cropRevision;
    this.cropLoading.set(true);
    this.selectedLogoFile =
      file;


    this.useCustomLogo.set(
      true
    );


    this.removeExistingLogo.set(
      false
    );


    /*
     * Local preview before saving.
     */
    const reader =
      new FileReader();


    reader.onload =
      () => {
        if (readRevision !== this.cropRevision) return;
        this.cropLoading.set(false);

        if (
          typeof reader.result
          ===
          'string'
        ) {

          this.previewLogoUrl.set(
            reader.result
          );


          void this.beginImageEdit(reader.result);

        }
        else {

          this.previewLogoUrl.set(
            null
          );
        }
      };


    reader.onerror =
      () => {
        if (readRevision !== this.cropRevision) return;
        this.cropLoading.set(false);
        this.selectedLogoFile = null;

        console.error(
          'Unable to preview selected image.'
        );


        this.previewLogoUrl.set(
          null
        );
      };


    reader.readAsDataURL(
      file
    );
  }


  async applyImageCrop(): Promise<boolean> {
    if (!this.cropSourceUrl()) return true;
    if (this.cropLoading() || this.cropError() || !this.cropImage) return false;
    const revision = this.cropRevision;
    try {
      const canvas = this.renderCrop(800);
      const blob = await new Promise<Blob | null>(resolve => canvas.toBlob(resolve, 'image/webp', 0.92));
      if (!blob || revision !== this.cropRevision) return false;
      this.selectedLogoFile = new File([blob], 'booth-image-adjusted.webp', { type: 'image/webp' });
      this.previewLogoUrl.set(canvas.toDataURL('image/webp', 0.92));
      this.removeExistingLogo.set(false);
      this.resetCropControls();
      return true;
    } catch {
      this.cropError.set('Unable to apply these adjustments. Please try another image.');
      return false;
    }
  }

  private resetCropControls(): void {
    this.cropRevision++;
    this.cropImage = null;
    this.cropSourceUrl.set(null);
    this.cropPreviewUrl.set(null);
    this.cropLoading.set(false);
    this.cropError.set('');
    this.cropX.set(50);
    this.cropY.set(50);
    this.cropZoom.set(1);
    this.cropFit.set('cover');
  }


  /*
  |--------------------------------------------------------------------------
  | REMOVE CUSTOM IMAGE
  |--------------------------------------------------------------------------
  */

  removeUploadedLogo():
    void {
    this.resetCropControls();

    this.selectedLogoFile =
      null;


    this.resetCropControls();


    this.previewLogoUrl.set(
      null
    );


    this.useCustomLogo.set(
      false
    );


    this.removeExistingLogo.set(
      true
    );
  }


  /*
  |--------------------------------------------------------------------------
  | BOOTH IMAGE SOURCE
  |--------------------------------------------------------------------------
  */

  boothImageSrc(
    booth: BoothRow
  ):
    string {

    if (
      !booth.use_custom_logo
    ) {

      return 'TekiOriginal.webp';
    }


    return (
      booth.logo_url
      ||
      booth.image_url
      ||
      'TekiOriginal.webp'
    );
  }


  boothInitials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);

    if (parts.length === 0) {
      return 'B';
    }

    if (parts.length === 1) {
      if (/^[A-Z0-9]+$/.test(parts[0])) {
        return parts[0].slice(0, 6);
      }

      const capitalInitials = parts[0]
        .match(/[A-Z]/g)
        ?.join('')
        .slice(0, 5);

      if (capitalInitials && capitalInitials.length > 1) {
        return capitalInitials;
      }

      return parts[0].slice(0, 4).toUpperCase();
    }

    return parts
      .map(part => (/^\d/.test(part) ? part : part[0]))
      .join('')
      .replace(/[^A-Za-z0-9.]/g, '')
      .slice(0, 5)
      .toUpperCase();
  }


  qrShortCode(qrCode: string): string {
    const parts = qrCode.split('-').filter(Boolean);
    return parts.at(-1) || qrCode;
  }


  /*
  |--------------------------------------------------------------------------
  | BROKEN IMAGE FALLBACK
  |--------------------------------------------------------------------------
  */

  onImageError(
    event: Event
  ):
    void {

    /*
     * IMPORTANT:
     * Same fix here.
     *
     * Keep the type assertion together.
     */
    const image =
      event.target as HTMLImageElement;


    if (
      !image
    ) {
      return;
    }


    /*
     * Prevent an infinite error loop if
     * Teki itself cannot be loaded.
     */
    if (
      image.src.endsWith(
        '/TekiOriginal.webp'
      )
      ||
      image.src.endsWith(
        'TekiOriginal.webp'
      )
    ) {

      return;
    }


    console.warn(
      'Custom booth image failed to load. Falling back to Teki:',
      image.src
    );


    image.src =
      'TekiOriginal.webp';
  }


  /*
  |--------------------------------------------------------------------------
  | QR MODAL
  |--------------------------------------------------------------------------
  */

  openPrintQrModal(
    booth: BoothRow
  ):
    void {

    this.selectedQrBooth.set(
      booth
    );


    this.showQrModal.set(
      true
    );


    this.boothQrImageUrl.set(
      ''
    );


    void this.generateBoothQrImage(
      this.qrShortCode(booth.qr_code)
    );
  }


  private async generateBoothQrImage(
    value:
      string
  ):
    Promise<void> {

    try {
      const image = await QRCode.toDataURL(
        value,
        {
          width: 1000,
          margin: 2,
          errorCorrectionLevel: 'M'
        }
      );

      if (
        this.qrShortCode(
          this.selectedQrBooth()?.qr_code || ''
        )
        ===
        value
      ) {
        this.boothQrImageUrl.set(image);
      }
    }
    catch (error) {
      console.error('Could not generate booth QR:', error);
      this.boothQrImageUrl.set('');
    }
  }


  closePrintQrModal():
    void {

    this.showQrModal.set(
      false
    );


    this.selectedQrBooth.set(
      null
    );


    this.boothQrImageUrl.set(
      ''
    );
  }


  printQrSheet():
    void {

    window.print();
  }


  /*
  |--------------------------------------------------------------------------
  | SAVE BOOTH
  |--------------------------------------------------------------------------
  */

  async saveBooth():
    Promise<void> {
    if (this.isSubmitting() || this.cropLoading()) return;

    if (
      !this.boothName()
        .trim()
    ) {

      alert(
        'Please enter the booth/exhibitor name.'
      );


      return;
    }


    if (!this.selectedCategory()) {
      alert('Please select a booth category.');
      return;
    }


    if (!this.selectedZone()) {
      alert('Please select an assigned zone.');
      return;
    }


    /*
     * If custom-image mode is ON,
     * there must either be:
     *
     * - a new file
     * - an existing uploaded image
     */
    if (
      this.useCustomLogo()
      &&
      !this.selectedLogoFile
      &&
      !this.previewLogoUrl()
    ) {

      alert(
        'Custom image is enabled. Please choose an image first.'
      );


      return;
    }


    this.isSubmitting.set(
      true
    );


    try {
      if (this.useCustomLogo() && !await this.applyImageCrop()) return;

      const formData =
        new FormData();


      /*
       * Booth name
       */
      formData.append(
        'booth_name',
        this.boothName()
          .trim()
      );


      /*
       * Compatibility with older backend
       * code that may still check "name".
       */
      formData.append(
        'name',
        this.boothName()
          .trim()
      );


      formData.append(
        'booth_number',
        this.boothNumber().trim()
      );


      /*
       * Zone
       */
      formData.append(
        'zone',
        this.selectedZone()
      );


      /*
       * Category
       */
      formData.append(
        'category',
        this.selectedCategory()
      );


      /*
       * Description
       */
      formData.append(
        'description',
        this.boothDesc()
          .trim()
      );


      /*
       * Custom image state
       */
      formData.append(
        'use_custom_logo',

        this.useCustomLogo()
          ?
          '1'
          :
          '0'
      );


      /*
       * Event
       */
      const eventId =
        await this
          .eventContext
          .getActiveEventId();


      formData.append(
        'event_id',
        String(
          eventId
        )
      );


      /*
       * Upload new image.
       */
      if (
        this.useCustomLogo()
        &&
        this.selectedLogoFile
      ) {

        formData.append(
          'logo',
          this.selectedLogoFile,
          this.selectedLogoFile.name
        );

      }


      /*
       * Remove old uploaded image and
       * return to default Teki.
       */
      else if (
        !this.useCustomLogo()
        ||
        this.removeExistingLogo()
      ) {

        formData.append(
          'remove_logo',
          '1'
        );
      }


      let url =
        `${API_BASE}/admin/booths`;


      /*
       * Laravel file uploads are more
       * reliable using POST + _method=PUT.
       */
      if (
        this.isEditing()
        &&
        this.currentId()
        !==
        null
      ) {

        url =
          `${API_BASE}/admin/booths/${this.currentId()}`;


        formData.append(
          '_method',
          'PUT'
        );
      }


      const response =
        await fetch(

          url,

          {
            method:
              'POST',

            headers:
              this.authHeaders(),

            body:
              formData
          }
        );


      let responseData:
        {
          success?: boolean;

          message?: string;

          booth?: BoothRow;

          errors?:
            Record<
              string,
              string[]
            >;
        } = {};


      try {

        responseData =
          await response.json();

      }
      catch (
        parseError
      ) {

        console.error(
          'Unable to parse booth response:',
          parseError
        );
      }


      if (
        !response.ok
      ) {

        console.error(
          'Server error saving booth:',
          response.status,
          responseData
        );


        let validationMessage =
          '';


        if (
          responseData.errors
        ) {

          validationMessage =
            Object
              .values(
                responseData.errors
              )
              .flat()
              .join(
                '\n'
              );
        }


        alert(
          validationMessage
          ||
          responseData.message
          ||
          'Failed to save booth. Please check the form and image.'
        );


        return;
      }


      /*
       * Reload from backend so the Admin
       * immediately receives the real
       * stored image URL.
       */
      await this.loadBooths();


      this.closeModal();

    }
    catch (
      error
    ) {

      console.error(
        'Error saving booth:',
        error
      );


      alert(
        'Network error while saving the booth. Please try again.'
      );

    }
    finally {

      this.isSubmitting.set(
        false
      );
    }
  }


  /*
  |--------------------------------------------------------------------------
  | DELETE BOOTH
  |--------------------------------------------------------------------------
  */

  async deleteBooth(
    id: number
  ):
    Promise<void> {

    const confirmed =
      confirm(
        'Are you sure you want to delete this booth?'
      );


    if (
      !confirmed
    ) {

      return;
    }


    try {

      const response =
        await fetch(

          `${API_BASE}/admin/booths/${id}`,

          {
            method:
              'DELETE',

            headers:
              this.authHeaders()
          }
        );


      if (
        response.ok
      ) {

        await this.loadBooths();


        alert(
          'Booth deleted successfully.'
        );


        return;
      }


      let data:
        {
          message?: string;
        } = {};


      try {

        data =
          await response.json();

      }
      catch {

        // Keep empty response.
      }


      alert(
        data.message
        ||
        'Failed to delete booth.'
      );

    }
    catch (
      error
    ) {

      console.error(
        'Error deleting booth:',
        error
      );


      alert(
        'Network error while deleting the booth.'
      );
    }
  }
}
