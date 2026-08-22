<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booth;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BoothController extends Controller
{
    // Keep uploads small and predictable for an event-day LAN with many admin uploads at once.
    private const MAX_UPLOAD_KB = 4096; // 4 MB
    private const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp'];

    public function index(Request $request): JsonResponse
    {
        $eventId = $request->query('event_id') ?? Event::where('status', 'active')->value('id') ?? 1;
        $booths = Booth::where('event_id', $eventId)->orWhereNull('event_id')->orderBy('sort_order')->orderBy('id')->get();

        return response()->json($booths->map(fn ($b) => $this->format($b)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request);

        $eventId = (int) ($validated['event_id'] ?? 1);
        $useCustomLogo = $this->resolveUseCustomLogo($request);

        [$logoUrl, $imageUrl] = $this->handleUpload($request, $useCustomLogo);

        $qrCode = $request->input('qr_code')
            ?? ('DOST-RSTW-BOOTH-' . (Booth::max('id') + 1) . '-' . strtoupper(Str::random(5)));

        $booth = Booth::create([
            'event_id'        => $eventId,
            'booth_name'      => $validated['booth_name'],
            'zone'            => $validated['zone'],
            'category'        => $validated['category'],
            'description'     => $validated['description'] ?? null,
            'use_custom_logo' => $useCustomLogo,
            'logo_url'        => $logoUrl,
            'image_url'       => $imageUrl,
            'qr_code'         => $qrCode,
            'code'            => $qrCode,
            'status'          => 'active',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Booth created successfully',
            'booth'   => $this->format($booth),
        ], 201);
    }

    public function show($id): JsonResponse
    {
        return response()->json($this->format(Booth::findOrFail($id)));
    }

    public function update(Request $request, $id): JsonResponse
    {
        $booth = Booth::findOrFail($id);
        $validated = $this->validatePayload($request, updating: true);

        $booth->booth_name = $validated['booth_name'] ?? $booth->booth_name;
        $booth->zone = $validated['zone'] ?? $booth->zone;
        $booth->category = $validated['category'] ?? $booth->category;
        $booth->description = $validated['description'] ?? $booth->description;

        $hasCustomLogoInput = $request->has('use_custom_logo') || $request->has('logo_choice');
        if ($hasCustomLogoInput) {
            $booth->use_custom_logo = $this->resolveUseCustomLogo($request);
        }

        if ($request->hasFile('logo') || $request->hasFile('image')) {
            [$logoUrl, $imageUrl] = $this->handleUpload($request, true);
            if ($logoUrl) {
                $booth->logo_url = $logoUrl;
                $booth->use_custom_logo = true;
            }
            if ($imageUrl) {
                $booth->image_url = $imageUrl;
            }
        } elseif ($request->input('remove_logo') === '1' || $request->input('logo_choice') === 'default') {
            $booth->use_custom_logo = false;
            $booth->logo_url = null;
            $booth->image_url = null;
        }

        if (empty($booth->qr_code)) {
            $booth->qr_code = 'DOST-RSTW-BOOTH-' . $booth->id . '-' . strtoupper(Str::random(5));
        }

        $booth->save();

        return response()->json([
            'success' => true,
            'message' => 'Booth updated successfully',
            'booth'   => $this->format($booth),
        ]);
    }

    public function destroy($id): JsonResponse
    {
        $booth = Booth::findOrFail($id);
        $booth->delete();

        return response()->json(['success' => true, 'message' => 'Booth deleted successfully']);
    }

    public function showQr($id): JsonResponse
    {
        $booth = Booth::findOrFail($id);

        return response()->json([
            'id'         => $booth->id,
            'booth_name' => $booth->booth_name,
            'zone'       => $booth->zone,
            'qr_code'    => $booth->qr_code ?? ('DOST-RSTW-BOOTH-' . $booth->id),
        ]);
    }

    /**
     * Single canonical response shape for a booth. `logo_url` is the uploaded logo/icon.
     * `image_url` is a distinct booth photo when one was uploaded, falling back to the logo, so
     * no frontend view (Admin list, Edit form, participant Bingo card) is ever left reading an
     * undefined field -- see the image-field audit in req #15.
     */
    private function format(Booth $b): array
    {
        return [
            'id'              => $b->id,
            'booth_name'      => $b->booth_name,
            'name'            => $b->booth_name,
            'zone'            => $b->zone ?? 'Zone 1',
            'category'        => $b->category ?? 'confirmed',
            'description'     => $b->description,
            'use_custom_logo' => (bool) $b->use_custom_logo,
            'logo_url'        => $b->use_custom_logo ? $b->logo_url : null,
            'image_url'       => $b->display_image,
            'qr_code'         => $b->qr_code ?? ('DOST-RSTW-BOOTH-' . $b->id),
            'code'            => $b->qr_code ?? ('DOST-RSTW-BOOTH-' . $b->id),
            'status'          => $b->status ?? 'active',
        ];
    }

    private function validatePayload(Request $request, bool $updating = false): array
    {
        $rule = $updating ? 'sometimes|required' : 'required';

        $validator = Validator::make(
            [
                'booth_name' => $request->input('booth_name') ?? $request->input('name'),
                'zone' => $request->input('zone'),
                'category' => $request->input('category'),
                'description' => $request->input('description'),
                'event_id' => $request->input('event_id'),
            ],
            [
                'booth_name' => "{$rule}|string|max:255",
                'zone' => ['nullable', Rule::in(Booth::allowedZones())],
                'category' => ['nullable', Rule::in(Booth::allowedCategories())],
                'description' => 'nullable|string',
                'event_id' => 'nullable|integer',
            ]
        );

        $data = $validator->validate();
        $data['zone'] = $data['zone'] ?? 'Zone 1';
        $data['category'] = $data['category'] ?? Booth::CATEGORY_CONFIRMED;

        if ($request->hasFile('logo') || $request->hasFile('image')) {
            $fileValidator = Validator::make($request->all(), [
                'logo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:' . self::MAX_UPLOAD_KB,
                'image' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:' . self::MAX_UPLOAD_KB,
            ]);
            $fileValidator->validate();
        }

        return $data;
    }

    private function resolveUseCustomLogo(Request $request): bool
    {
        return filter_var($request->input('use_custom_logo'), FILTER_VALIDATE_BOOLEAN)
            || $request->input('logo_choice') === 'custom'
            || $request->hasFile('logo');
    }

    /**
     * Stores the upload on the `public` disk and returns a fully-qualified URL built from
     * config(app.url) (i.e. APP_URL) -- never a hardcoded 127.0.0.1/localhost -- so the image
     * loads correctly from any device on the event LAN, not just the machine running the API.
     */
    private function handleUpload(Request $request, bool $useCustomLogo): array
    {
        $logoUrl = null;
        $imageUrl = null;

        if ($useCustomLogo && $request->hasFile('logo')) {
            $this->assertValidImage($request->file('logo'));
            $path = $request->file('logo')->store('booths', 'public');
            $logoUrl = $this->publicUrl($path);
        }

        if ($request->hasFile('image')) {
            $this->assertValidImage($request->file('image'));
            $path = $request->file('image')->store('booths', 'public');
            $imageUrl = $this->publicUrl($path);
        }

        return [$logoUrl, $imageUrl];
    }

    private function assertValidImage($file): void
    {
        if (!in_array($file->getMimeType(), self::ALLOWED_MIME, true)) {
            abort(422, 'Unsupported image type. Use JPG, PNG, or WEBP.');
        }
        if ($file->getSize() > self::MAX_UPLOAD_KB * 1024) {
            abort(422, 'Image is too large. Maximum size is ' . (self::MAX_UPLOAD_KB / 1024) . 'MB.');
        }
    }

    private function publicUrl(string $storagePath): string
    {
        // Uses config('app.url') (APP_URL) rather than the request host, so links stay stable
        // and correct even when accessed from another device on the LAN. Requires
        // `php artisan storage:link` to have been run (see README).
        return rtrim(config('app.url'), '/') . '/storage/' . ltrim($storagePath, '/');
    }
}
