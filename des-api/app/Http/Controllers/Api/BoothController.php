<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booth;
use App\Models\Event;
use App\Services\BoothProgressService;
use App\Services\EventDayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BoothController extends Controller
{
    private const MAX_UPLOAD_KB = 4096;

    private const ALLOWED_MIME = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];


    /*
    |--------------------------------------------------------------------------
    | LIST BOOTHS
    |--------------------------------------------------------------------------
    */

    public function index(
        Request $request
    ): JsonResponse {
        $eventId =
            $request->query(
                'event_id'
            )
            ??
            Event::where(
                'status',
                'active'
            )->value('id')
            ??
            1;


        $query =
            Booth::query()
                ->where(
                    function (
                        $query
                    ) use (
                        $eventId
                    ) {

                        $query
                            ->where(
                                'event_id',
                                $eventId
                            )
                            ->orWhereNull(
                                'event_id'
                            );
                    }
                )
                ->when(
                    $request->filled('search'),
                    function ($query) use ($request) {
                        $search = trim((string) $request->query('search'));
                        $query->where(function ($query) use ($search) {
                            $query
                                ->where('booth_name', 'like', "%{$search}%")
                                ->orWhere('booth_number', 'like', "%{$search}%")
                                ->orWhere('description', 'like', "%{$search}%")
                                ->orWhere('qr_code', 'like', "%{$search}%");
                        });
                    }
                )
                ->when(
                    $request->filled('category'),
                    fn ($query) => $query->where('category', $request->query('category'))
                )
                ->when(
                    $request->filled('zone'),
                    fn ($query) => $query->where('zone', $request->query('zone'))
                )
                ->latest('created_at')
                ->latest('id');

        if ($request->filled('page') || $request->filled('per_page')) {
            $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
            $page = max((int) $request->query('page', 1), 1);
            $paginator = $query->paginate($perPage, ['*'], 'page', $page);

            return response()->json([
                'data' => $paginator->getCollection()->map(
                    fn (Booth $booth) => $this->format($booth)
                )->values(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ]);
        }

        $booths = $query->get();


        return response()->json(

            $booths->map(
                fn (
                    Booth $booth
                ) =>
                    $this->format(
                        $booth
                    )
            )
        );
    }


    /*
    |--------------------------------------------------------------------------
    | CREATE BOOTH
    |--------------------------------------------------------------------------
    */

    public function store(
        Request $request
    ): JsonResponse {
        $validated =
            $this->validatePayload(
                $request
            );


        $eventId =
            (int) (
                $validated[
                    'event_id'
                ]
                ??
                1
            );


        $useCustomLogo =
            $this->resolveUseCustomLogo(
                $request
            );


        $logoPath =
            null;


        /*
         * Save custom image directly under:
         *
         * des-api/public/booths
         */
        if (
            $useCustomLogo
            &&
            $request->hasFile(
                'logo'
            )
        ) {
            $logoPath =
                $this->savePublicBoothImage(
                    $request->file(
                        'logo'
                    )
                );
        }


        $qrCode =
            $request->input(
                'qr_code'
            )
            ??
            (
                'DOST-RSTW-BOOTH-'
                .
                (
                    (int)
                    Booth::max('id')
                    +
                    1
                )
                .
                '-'
                .
                strtoupper(
                    Str::random(5)
                )
            );


        $booth =
            Booth::create([
                'event_id' =>
                    $eventId,

                'booth_name' =>
                    $validated[
                        'booth_name'
                    ],

                'booth_number' =>
                    $validated['booth_number']
                    ??
                    null,

                'zone' =>
                    $validated[
                        'zone'
                    ],

                'category' =>
                    $validated[
                        'category'
                    ],

                'description' =>
                    $validated[
                        'description'
                    ]
                    ??
                    null,

                'use_custom_logo' =>
                    $useCustomLogo,

                /*
                 * Store RELATIVE path.
                 *
                 * Example:
                 * booths/booth_abc123.png
                 */
                'logo_url' =>
                    $logoPath,

                'image_url' =>
                    null,

                'qr_code' =>
                    $qrCode,

                'code' =>
                    $qrCode,

                'status' =>
                    $validated['status']
                    ??
                    'active',
            ]);


        return response()->json([
            'success' =>
                true,

            'message' =>
                'Booth created successfully. The uploaded image is now available on Admin and participant Bingo cards.',

            'booth' =>
                $this->format(
                    $booth
                ),
        ], 201);
    }


    /*
    |--------------------------------------------------------------------------
    | SHOW BOOTH
    |--------------------------------------------------------------------------
    */

    public function show(
        $id
    ): JsonResponse {
        return response()->json(

            $this->format(

                Booth::findOrFail(
                    $id
                )
            )
        );
    }


    /*
    |--------------------------------------------------------------------------
    | UPDATE BOOTH
    |--------------------------------------------------------------------------
    */

    public function update(
        Request $request,
        $id
    ): JsonResponse {
        $booth =
            Booth::findOrFail(
                $id
            );


        $validated =
            $this->validatePayload(
                $request,
                true,
                (int) $booth->id
            );


        if (
            array_key_exists(
                'booth_name',
                $validated
            )
        ) {
            $booth->booth_name =
                $validated[
                    'booth_name'
                ];
        }


        if (
            array_key_exists(
                'zone',
                $validated
            )
        ) {
            $booth->zone =
                $validated[
                    'zone'
                ];
        }


        if (array_key_exists('booth_number', $validated)) {
            $booth->booth_number = $validated['booth_number'];
        }


        if (
            array_key_exists(
                'category',
                $validated
            )
        ) {
            $booth->category =
                $validated[
                    'category'
                ];
        }


        if (
            array_key_exists(
                'description',
                $validated
            )
        ) {
            $booth->description =
                $validated[
                    'description'
                ];
        }


        /*
        |--------------------------------------------------------------------------
        | NEW IMAGE UPLOADED
        |--------------------------------------------------------------------------
        */

        if (
            $request->hasFile(
                'logo'
            )
        ) {
            $oldLogo =
                $booth->logo_url;


            $newLogo =
                $this->savePublicBoothImage(

                    $request->file(
                        'logo'
                    )
                );


            $booth->logo_url =
                $newLogo;


            /*
             * Clear old separate photo field.
             *
             * The uploaded custom booth image
             * is now the canonical image.
             */
            $booth->image_url =
                null;


            $booth->use_custom_logo =
                true;


            $this->deleteOldBoothImage(
                $oldLogo,
                $newLogo
            );
        }


        /*
        |--------------------------------------------------------------------------
        | REMOVE CUSTOM IMAGE
        |--------------------------------------------------------------------------
        */

        elseif (
            $request->input(
                'remove_logo'
            )
            ===
            '1'
            ||
            $request->input(
                'logo_choice'
            )
            ===
            'default'
        ) {
            $oldLogo =
                $booth->logo_url;


            $booth->use_custom_logo =
                false;


            $booth->logo_url =
                null;


            $booth->image_url =
                null;


            $this->deleteOldBoothImage(
                $oldLogo
            );
        }


        /*
        |--------------------------------------------------------------------------
        | KEEP CURRENT IMAGE
        |--------------------------------------------------------------------------
        */

        elseif (
            $request->has(
                'use_custom_logo'
            )
        ) {
            $booth->use_custom_logo =
                filter_var(
                    $request->input(
                        'use_custom_logo'
                    ),
                    FILTER_VALIDATE_BOOLEAN
                );
        }


        if (
            empty(
                $booth->qr_code
            )
        ) {
            $booth->qr_code =
                'DOST-RSTW-BOOTH-'
                .
                $booth->id
                .
                '-'
                .
                strtoupper(
                    Str::random(5)
                );
        }


        if (
            empty(
                $booth->code
            )
        ) {
            $booth->code =
                $booth->qr_code;
        }


        $booth->save();


        /*
         * Important:
         *
         * refresh so the returned response
         * contains the newly saved file.
         */
        $booth->refresh();


        return response()->json([
            'success' =>
                true,

            'message' =>
                'Booth updated successfully. The new image is now active on Admin and participant Bingo cards.',

            'booth' =>
                $this->format(
                    $booth
                ),
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | BOOTH STATUS (allowed while the system is LIVE)
    |--------------------------------------------------------------------------
    */

    public function updateStatus(
        Request $request,
        $id
    ): JsonResponse {
        $data = $request->validate([
            'status' => ['required', Rule::in([Booth::STATUS_ACTIVE, Booth::STATUS_INACTIVE])],
        ]);

        [$booth, $stamped] = DB::transaction(function () use ($id, $data) {
            $booth = Booth::query()->lockForUpdate()->findOrFail($id);
            $booth->update(['status' => $data['status']]);

            $stamped = 0;
            if ($booth->status === Booth::STATUS_INACTIVE && $booth->category !== Booth::CATEGORY_WILDCARD) {
                $event = Event::find($booth->event_id);
                $openDay = $event ? app(EventDayService::class)->currentOpenDay($event) : null;
                $stamped = app(BoothProgressService::class)->stampInactiveBooth($booth, $openDay?->id);
            }

            return [$booth, $stamped];
        });

        return response()->json([
            'success' => true,
            'message' => $booth->status === Booth::STATUS_ACTIVE
                ? "{$booth->booth_name} is active again. Stamps already given while it was inactive are kept."
                : "{$booth->booth_name} is now inactive. {$stamped} participant card(s) received its stamp automatically.",
            'stamped' => $stamped,
            'booth' => $this->format($booth),
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | DELETE BOOTH
    |--------------------------------------------------------------------------
    */

    public function destroy(
        $id
    ): JsonResponse {
        $booth =
            Booth::findOrFail(
                $id
            );


        $booth->delete();

        return response()->json([
            'success' =>
                true,

            'message' =>
                'Booth archived. All visits, ratings, and report history were preserved.',
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | QR
    |--------------------------------------------------------------------------
    */

    public function showQr(
        $id
    ): JsonResponse {
        $booth =
            Booth::findOrFail(
                $id
            );


        return response()->json([
            'id' =>
                $booth->id,

            'booth_name' =>
                $booth->booth_name,

            'zone' =>
                $booth->zone,

            'qr_code' =>
                $booth->qr_code
                ??
                (
                    'DOST-RSTW-BOOTH-'
                    .
                    $booth->id
                ),
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | RESPONSE FORMAT
    |--------------------------------------------------------------------------
    */

    private function format(
        Booth $booth
    ): array {
        return [
            'id' =>
                $booth->id,

            'booth_name' =>
                $booth->booth_name,

            'name' =>
                $booth->booth_name,

            'booth_number' =>
                $booth->booth_number,

            'zone' =>
                $booth->zone
                ??
                'Zone 1',

            'category' =>
                $booth->category
                ??
                Booth::CATEGORY_CONFIRMED,

            'description' =>
                $booth->description,

            'use_custom_logo' =>
                (bool)
                $booth->use_custom_logo,

            /*
             * These are browser-ready URLs.
             */
            'logo_url' =>
                $booth->display_logo,

            'image_url' =>
                $booth->display_image,

            'qr_code' =>
                $booth->qr_code
                ??
                (
                    'DOST-RSTW-BOOTH-'
                    .
                    $booth->id
                ),

            'code' =>
                $booth->qr_code
                ??
                (
                    'DOST-RSTW-BOOTH-'
                    .
                    $booth->id
                ),

            'status' =>
                $booth->status
                ??
                'active',
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | VALIDATION
    |--------------------------------------------------------------------------
    */

    private function validatePayload(
        Request $request,
        bool $updating = false,
        ?int $ignoreBoothId = null
    ): array {
        $nameRule =
            $updating
                ?
                'sometimes|required'
                :
                'required';


        $validator =
            Validator::make(
                [
                    'booth_name' =>
                        $request->input(
                            'booth_name'
                        )
                        ??
                        $request->input(
                            'name'
                        ),

                    'zone' =>
                        $request->input(
                            'zone'
                        ),

                    'booth_number' =>
                        $request->input(
                            'booth_number'
                        ),

                    'category' =>
                        $request->input(
                            'category'
                        ),

                    'description' =>
                        $request->input(
                            'description'
                        ),

                    'event_id' =>
                        $request->input(
                            'event_id'
                        ),

                    'status' =>
                        $request->input(
                            'status'
                        ),
                ],
                [
                    'booth_name' =>
                        "{$nameRule}|string|max:255",

                    'booth_number' =>
                        'nullable|string|max:50',

                    'zone' => [
                        'nullable',

                        Rule::in(
                            Booth::allowedZones()
                        ),
                    ],

                    'category' => [
                        'nullable',

                        Rule::in(
                            Booth::allowedCategories()
                        ),
                    ],

                    'description' =>
                        'nullable|string',

                    'event_id' =>
                        'nullable|integer|exists:events,id',

                    'status' => [
                        'nullable',
                        Rule::in(['active', 'inactive']),
                    ],
                ]
            );


        $validator->after(function ($validator) use ($request, $ignoreBoothId) {
            $name = trim((string) (
                $request->input('booth_name')
                ??
                $request->input('name')
            ));

            if ($name === '') {
                return;
            }

            $eventId = (int) (
                $request->input('event_id')
                ??
                ($ignoreBoothId
                    ? Booth::whereKey($ignoreBoothId)->value('event_id')
                    : 1)
            );

            $duplicate = Booth::query()
                ->where('event_id', $eventId)
                ->whereRaw('LOWER(TRIM(booth_name)) = ?', [
                    mb_strtolower($name),
                ])
                ->when(
                    $ignoreBoothId,
                    fn ($query) => $query->where('id', '!=', $ignoreBoothId)
                )
                ->exists();

            if ($duplicate) {
                $validator->errors()->add(
                    'booth_name',
                    'A booth with this exhibitor name already exists for this event.'
                );
            }
        });


        $data =
            $validator->validate();


        if (!$updating) {

            $data['zone'] =
                $data['zone']
                ??
                'Zone 1';


            $data['category'] =
                $data['category']
                ??
                Booth::CATEGORY_CONFIRMED;
        }


        /*
         * Validate uploaded image separately.
         */
        if (
            $request->hasFile(
                'logo'
            )
        ) {
            Validator::make(
                $request->all(),
                [
                    'logo' =>
                        'required|file|mimes:jpg,jpeg,png,webp|max:'
                        .
                        self::MAX_UPLOAD_KB,
                ]
            )->validate();
        }


        return $data;
    }


    /*
    |--------------------------------------------------------------------------
    | CUSTOM LOGO STATE
    |--------------------------------------------------------------------------
    */

    private function resolveUseCustomLogo(
        Request $request
    ): bool {
        return
            filter_var(
                $request->input(
                    'use_custom_logo'
                ),
                FILTER_VALIDATE_BOOLEAN
            )
            ||
            $request->hasFile(
                'logo'
            );
    }


    /*
    |--------------------------------------------------------------------------
    | SAVE IMAGE DIRECTLY TO PUBLIC/BOOTHS
    |--------------------------------------------------------------------------
    */

    private function savePublicBoothImage(
        UploadedFile $file
    ): string {
        $this->assertValidImage(
            $file
        );


        $directory =
            public_path(
                'booths'
            );


        /*
         * Automatically create:
         *
         * public/booths
         */
        if (
            !is_dir(
                $directory
            )
        ) {
            mkdir(
                $directory,
                0775,
                true
            );
        }


        $extension =
            strtolower(
                $file->getClientOriginalExtension()
            );


        /*
         * Never use the user's original
         * filename as the server filename.
         */
        $filename =
            'booth_'
            .
            now()->format(
                'Ymd_His'
            )
            .
            '_'
            .
            Str::lower(
                Str::random(12)
            )
            .
            '.'
            .
            $extension;


        $file->move(
            $directory,
            $filename
        );


        /*
         * Database receives:
         *
         * booths/filename.png
         */
        return
            'booths/'
            .
            $filename;
    }


    /*
    |--------------------------------------------------------------------------
    | MIME + SIZE VALIDATION
    |--------------------------------------------------------------------------
    */

    private function assertValidImage(
        UploadedFile $file
    ): void {
        if (
            !in_array(
                $file->getMimeType(),
                self::ALLOWED_MIME,
                true
            )
        ) {
            abort(
                422,
                'Unsupported image type. Please use JPG, PNG, or WEBP.'
            );
        }


        if (
            $file->getSize()
            >
            self::MAX_UPLOAD_KB
            *
            1024
        ) {
            abort(
                422,
                'Image is too large. Maximum size is 4 MB.'
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | DELETE OLD PUBLIC IMAGE
    |--------------------------------------------------------------------------
    */

    private function deleteOldBoothImage(
        ?string $storedValue,
        ?string $except = null
    ): void {
        if (!$storedValue) {
            return;
        }


        $value =
            str_replace(
                '\\',
                '/',
                trim(
                    $storedValue
                )
            );


        /*
         * Handle old full URL.
         */
        if (
            Str::startsWith(
                $value,
                [
                    'http://',
                    'https://',
                ]
            )
        ) {
            $urlPath =
                parse_url(
                    $value,
                    PHP_URL_PATH
                );


            if (
                !is_string(
                    $urlPath
                )
            ) {
                return;
            }


            $value =
                ltrim(
                    $urlPath,
                    '/'
                );
        }


        /*
         * Only delete our NEW
         * public/booths files.
         *
         * Do not touch unrelated files.
         */
        if (
            !Str::startsWith(
                $value,
                'booths/'
            )
        ) {
            return;
        }


        if (
            $except
            &&
            $value === $except
        ) {
            return;
        }


        $physicalFile =
            public_path(
                $value
            );


        if (is_file($physicalFile)) {
            $archiveDirectory = storage_path('app/event-data-archive/booths');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($archiveDirectory);
            $extension = pathinfo($physicalFile, PATHINFO_EXTENSION);
            $archiveFile = $archiveDirectory.'/'.Str::uuid().($extension !== '' ? '.'.$extension : '');

            // A replaced logo leaves active use but remains in the archive.
            if (!@rename($physicalFile, $archiveFile)) {
                @copy($physicalFile, $archiveFile);
            }

            if (is_file($archiveFile)) {
                \Illuminate\Support\Facades\DB::table('event_data_archives')->insert([
                    'source_table' => 'booth_images',
                    'source_id' => $value,
                    'event_id' => null,
                    'archived_by' => auth()->id(),
                    'reason' => 'booth_image_replaced',
                    'record_data' => json_encode([
                        'source_path' => $value,
                        'archive_path' => $archiveFile,
                    ], JSON_THROW_ON_ERROR),
                    'archived_at' => now(),
                ]);
            }
        }
    }
}
