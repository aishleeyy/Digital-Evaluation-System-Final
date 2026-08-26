<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminAuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminManagementController extends Controller
{
    public function __construct(
        private AdminAuthorizationService $authorizationService,
    ) {
    }

    public function index(): JsonResponse
    {
        $admins = User::query()
            ->where('is_admin', true)
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => $this->payload($user));

        return response()->json($admins);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ]);

        $this->authorizationService->consumeOrFail(
            $request,
            AdminAuthorizationService::ACTION_ADMIN_CREATE,
        );

        $user = User::create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => $data['password'],
            'is_admin' => true,
        ]);

        return response()->json([
            'message' => 'Admin added successfully.',
            'admin' => $this->payload($user),
        ], 201);
    }

    public function update(Request $request, User $admin): JsonResponse
    {
        if (!$admin->is_admin) {
            return response()->json(['message' => 'Admin not found.'], 404);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($admin->id),
            ],
            'password' => ['nullable', 'string', 'min:8', 'max:255'],
        ]);

        $this->authorizationService->consumeOrFail(
            $request,
            AdminAuthorizationService::ACTION_ADMIN_UPDATE,
            $admin->id,
        );

        $updates = [
            'name' => $data['name'],
            'email' => strtolower($data['email']),
        ];

        if (!empty($data['password'])) {
            $updates['password'] = $data['password'];
        }

        $admin->update($updates);

        return response()->json([
            'message' => 'Admin updated successfully.',
            'admin' => $this->payload($admin->fresh()),
        ]);
    }

    public function destroy(Request $request, User $admin): JsonResponse
    {
        if (!$admin->is_admin) {
            return response()->json(['message' => 'Admin not found.'], 404);
        }

        $this->authorizationService->consumeOrFail(
            $request,
            AdminAuthorizationService::ACTION_ADMIN_DELETE,
            $admin->id,
        );

        if ((int) $request->user()->id === (int) $admin->id) {
            return response()->json([
                'message' => 'You cannot delete the admin account that is currently signed in.',
            ], 422);
        }

        if (User::query()->where('is_admin', true)->count() <= 1) {
            return response()->json([
                'message' => 'The only remaining administrator cannot be deleted.',
            ], 422);
        }

        // Keep the historical user row so old Manual Card records preserve the correct admin name.
        // is_admin=false immediately prevents admin login and removes the account from active dropdowns.
        $admin->tokens()->delete();
        $admin->update(['is_admin' => false]);

        return response()->json([
            'message' => 'Admin deactivated successfully. Historical Manual Card records were preserved.',
        ]);
    }

    private function payload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_admin' => (bool) $user->is_admin,
            'created_at' => $user->created_at,
        ];
    }
}
