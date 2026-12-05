<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class QualityAccessController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('QualityAccess', [
            'members' => User::query()->orderBy('name')->orderBy('id')
                ->paginate(25, ['id', 'name', 'email', 'quality_role']),
            'roles' => User::QUALITY_ROLES,
        ]);
    }

    public function update(Request $request, User $member): RedirectResponse
    {
        $adminId = $request->user()->id;
        abort_if($adminId === $member->id, 403);

        $data = $request->validate([
            'role' => ['present', 'nullable', Rule::in(User::QUALITY_ROLES)],
        ]);

        $change = DB::transaction(function () use ($adminId, $member, $data): ?array {
            $users = User::query()->whereKey([$adminId, $member->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($users->get($adminId)?->quality_role === 'manager', 403);

            $target = $users->get($member->id);
            abort_if($target === null, 404);

            $previousRole = $target->quality_role;
            if ($previousRole === $data['role']) {
                return null;
            }

            $target->quality_role = $data['role'];
            $target->save();

            return [
                'actor_id' => $adminId,
                'user_id' => $target->id,
                'previous_role' => $previousRole,
                'quality_role' => $target->quality_role,
            ];
        }, 3);

        if ($change !== null) {
            Log::notice('QMS role changed', $change);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'User access saved.']);

        return back();
    }
}
