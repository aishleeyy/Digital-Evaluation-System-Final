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


export interface BoothRow {
  id: number;

  booth_name: string;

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
    FormsModule
  ],

  templateUrl: './booths.html',

  styleUrls: [
    './booths.scss'
  ]
})
export class Booths implements OnInit {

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
    'No Zone'
  ];


  categories = [
    {
      value: 'centerpiece',
      label: 'Centerpiece (Teki)'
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


  selectedZone =
    signal<string>(
      'Zone 1'
    );


  selectedCategory =
    signal<
      | 'centerpiece'
      | 'big_four'
      | 'confirmed'
      | 'wildcard'
    >(
      'confirmed'
    );


  boothDesc =
    signal<string>(
      ''
    );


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


      const response =
        await fetch(

          `${API_BASE}/admin/booths?event_id=${eventId}`,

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


      const data:
        BoothRow[] =
          await response.json();


      this.booths.set(
        Array.isArray(
          data
        )
          ?
          data
          :
          []
      );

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


    this.selectedZone.set(
      'Zone 1'
    );


    this.selectedCategory.set(
      'confirmed'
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

        if (
          typeof reader.result
          ===
          'string'
        ) {

          this.previewLogoUrl.set(
            reader.result
          );


          this.cropSourceUrl.set(
            reader.result
          );


          this.cropX.set(50);
          this.cropY.set(50);
          this.cropZoom.set(1);

        }
        else {

          this.previewLogoUrl.set(
            null
          );
        }
      };


    reader.onerror =
      () => {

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


  async applyImageCrop():
    Promise<void> {

    const source = this.cropSourceUrl();


    if (!source) {
      return;
    }


    try {

      const image = new Image();


      image.src = source;


      await image.decode();


      const baseSize = Math.min(
        image.naturalWidth,
        image.naturalHeight
      );


      const sourceSize =
        baseSize / this.cropZoom();


      const sourceX =
        (image.naturalWidth - sourceSize)
        * (this.cropX() / 100);


      const sourceY =
        (image.naturalHeight - sourceSize)
        * (this.cropY() / 100);


      const canvas =
        document.createElement('canvas');


      canvas.width = 800;
      canvas.height = 800;


      const context =
        canvas.getContext('2d');


      if (!context) {
        throw new Error('Canvas is unavailable.');
      }


      context.drawImage(
        image,
        sourceX,
        sourceY,
        sourceSize,
        sourceSize,
        0,
        0,
        canvas.width,
        canvas.height
      );


      const blob = await new Promise<Blob | null>(
        resolve => canvas.toBlob(
          resolve,
          'image/webp',
          0.92
        )
      );


      if (!blob) {
        throw new Error('Unable to create cropped image.');
      }


      const originalName =
        this.selectedLogoFile?.name
        ||
        'booth-image';


      const croppedFile = new File(
        [blob],
        `${originalName.replace(/\.[^.]+$/, '')}-cropped.webp`,
        {
          type: 'image/webp'
        }
      );


      this.selectedLogoFile =
        croppedFile;


      const croppedPreviewUrl =
        URL.createObjectURL(blob);


      this.previewLogoUrl.set(
        croppedPreviewUrl
      );


      this.cropSourceUrl.set(
        croppedPreviewUrl
      );


      this.cropX.set(50);
      this.cropY.set(50);
      this.cropZoom.set(1);

    }
    catch (error) {

      console.error(
        'Unable to crop booth image:',
        error
      );


      alert(
        'Unable to crop this image. Please try another JPG, PNG, or WEBP file.'
      );
    }
  }


  private resetCropControls():
    void {

    this.cropSourceUrl.set(null);
    this.cropX.set(50);
    this.cropY.set(50);
    this.cropZoom.set(1);
  }


  /*
  |--------------------------------------------------------------------------
  | REMOVE CUSTOM IMAGE
  |--------------------------------------------------------------------------
  */

  removeUploadedLogo():
    void {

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

      return 'TekiOriginal.png';
    }


    return (
      booth.logo_url
      ||
      booth.image_url
      ||
      'TekiOriginal.png'
    );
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
        '/TekiOriginal.png'
      )
      ||
      image.src.endsWith(
        'TekiOriginal.png'
      )
    ) {

      return;
    }


    console.warn(
      'Custom booth image failed to load. Falling back to Teki:',
      image.src
    );


    image.src =
      'TekiOriginal.png';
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
  }


  closePrintQrModal():
    void {

    this.showQrModal.set(
      false
    );


    this.selectedQrBooth.set(
      null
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

    if (
      !this.boothName()
        .trim()
    ) {

      alert(
        'Please enter the booth/exhibitor name.'
      );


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


      alert(
        responseData.message
        ||
        (
          this.isEditing()

            ?
            'Booth updated successfully. The latest image is now available to participant Bingo cards.'

            :
            'Booth created successfully.'
        )
      );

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
