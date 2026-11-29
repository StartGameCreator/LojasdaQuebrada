<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Painel do Master: visão geral do sistema e gestão de usuários. */
class AdminController extends Controller
{
    public function overview(): JsonResponse
    {
        return response()->json([
            'users' => User::count(),
            'sellers' => User::where('role', 'seller')->count(),
            'stores' => Store::count(),
            'products' => Product::count(),
            'orders' => Order::count(),
            'orders_total' => (float) Order::where('status', '!=', 'cancelled')->sum('total'),
        ]);
    }

    /** GET /api/admin/users?q= */
    public function users(Request $request): JsonResponse
    {
        $users = User::with('store:id,user_id,name')
            ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")))
            ->latest()
            ->paginate(25);

        return response()->json($users);
    }

    /** PATCH /api/admin/users/{user} { name?, email?, role?, password? } */
    public function updateUser(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'email' => ['sometimes', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['sometimes', Rule::in(['buyer', 'seller', 'master'])],
            'password' => ['sometimes', 'string', 'min:8'],
        ]);

        // Evita ficar sem nenhum Master por engano.
        if (($data['role'] ?? $user->role) !== 'master' && $user->isMaster() && User::where('role', 'master')->count() <= 1) {
            throw ValidationException::withMessages(['role' => 'Este é o único usuário Master.']);
        }

        $user->update($data);

        return response()->json($user);
    }
}
