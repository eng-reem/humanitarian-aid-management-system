<?php

namespace App\Modules\Organisation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Organisation\Actions\ManageUser;
use App\Modules\Organisation\Http\Requests\UserRequest;
use App\Modules\Organisation\Models\Office;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->allows('core.users.manage'), 403);
        $filters = $request->only(['search', 'office_id', 'role', 'status']);
        $users = User::with(['office', 'roles'])->whereIn('office_id', $request->user()->visibleOfficeIds())
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', "%{$v}%")->orWhere('email', 'like', "%{$v}%")))
            ->when($filters['office_id'] ?? null, fn ($q, $v) => $q->where('office_id', $v))
            ->when($filters['role'] ?? null, fn ($q, $v) => $q->role($v))
            ->when(($filters['status'] ?? null) === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when(($filters['status'] ?? null) === 'active', fn ($q) => $q->where('is_active', true))
            ->orderBy('office_id')->orderBy('name')->paginate(25)->withQueryString()
            ->through(fn (User $u) => self::row($u));

        return Inertia::render('Users/Index', ['users' => $users, 'filters' => $filters, 'options' => $this->options($request)]);
    }

    public function create(Request $request): Response
    {
        abort_unless($request->user()->allows('core.users.manage'), 403);

        return Inertia::render('Users/Form', ['account' => null, 'options' => $this->options($request)]);
    }

    public function store(UserRequest $request, ManageUser $action): RedirectResponse
    {
        $action->create($request->validated(), $request->user());

        return to_route('users.index')->with('success', __('messages.saved'));
    }

    public function edit(Request $request, User $user): Response
    {
        abort_unless($request->user()->allows('core.users.manage'), 403);
        abort_unless($request->user()->canSeeOffice($user->office_id), 404);

        return Inertia::render('Users/Form', ['account' => self::row($user->load(['office', 'roles'])), 'options' => $this->options($request)]);
    }

    public function update(UserRequest $request, User $user, ManageUser $action): RedirectResponse
    {
        $action->update($user, $request->validated(), $request->user());

        return to_route('users.index')->with('success', __('messages.saved'));
    }

    /** For a user who lost their phone and their recovery codes. They set it up again at next sign-in. */
    public function resetTwoFactor(Request $request, User $user, \App\Modules\Core\Support\TwoFactor $twoFactor): RedirectResponse
    {
        abort_unless($request->user()->allows('core.users.manage'), 403);
        abort_unless($request->user()->canSeeOffice($user->office_id), 404);
        if ($user->is($request->user())) {
            return back()->with('error', __('auth.two_factor_reset_self'));
        }
        $twoFactor->disable($user);
        \App\Modules\Core\Support\Audit::record('auth.two_factor_reset', $user, ['by' => $request->user()->id, 'privileged' => true], $request->user()->id);

        return back()->with('success', __('auth.two_factor_reset_done'));
    }

    private static function row(User $u): array
    {
        $role = $u->roles->first()?->name;

        return [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'office_id' => $u->office_id, 'office' => $u->office?->name,
            'role' => $role, 'role_label' => $role ? __('role.'.$role) : null, 'locale' => $u->locale,
            'is_active' => $u->is_active !== false, 'tokens' => $u->tokens()->count(),
            'two_factor' => $u->two_factor_confirmed_at !== null,
            'created_at' => $u->created_at?->toIso8601String(),
        ];
    }

    private function options(Request $request): array
    {
        return [
            'offices' => Office::whereIn('id', $request->user()->visibleOfficeIds())->orderBy('id')->get()
                ->map(fn ($o) => ['value' => $o->id, 'label' => $o->name, 'type' => $o->type]),
            'roles' => collect(ManageUser::ROLE_OFFICE)->map(fn ($type, $role) => [
                'value' => $role, 'label' => __('role.'.$role), 'office_type' => $type, 'privileged' => in_array($role, ManageUser::PRIVILEGED, true),
            ])->values(),
        ];
    }
}
