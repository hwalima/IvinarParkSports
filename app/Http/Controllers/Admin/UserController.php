<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrganisationType;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff accounts. There is no public registration: the Meet Director (or a
 * Super Admin) creates every official's account here and assigns roles.
 */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();

        $users = User::query()
            ->with('roles:id,name')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            }))
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (User $user) => $this->present($user));

        return Inertia::render('admin/users/Index', [
            'users' => $users,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('admin/users/Create', [
            'roles' => $this->assignableRoles($request->user()),
            'schools' => $this->schoolOptions(),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'organisation_id' => $data['organisation_id'] ?? null,
            'password' => $data['password'],
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->syncRoles($data['roles']);

        activity('users')
            ->performedOn($user)
            ->causedBy($request->user())
            ->withProperties(['roles' => $data['roles']])
            ->event('created')
            ->log('Created staff account');

        $this->toast(__('Account created for :name.', ['name' => $user->name]));

        return to_route('admin.users.index');
    }

    public function edit(Request $request, User $user): Response
    {
        abort_if($user->isSuperAdmin() && ! $request->user()->isSuperAdmin(), 403);

        $user->load('roles:id,name');

        return Inertia::render('admin/users/Edit', [
            'user' => $this->present($user),
            'roles' => $this->assignableRoles($request->user()),
            'schools' => $this->schoolOptions(),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        $user->load('roles:id,name');

        $before = [
            'roles' => $user->getRoleNames()->all(),
            'is_active' => $user->is_active,
        ];

        $user->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'organisation_id' => $data['organisation_id'] ?? null,
        ]);

        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }

        $user->is_active = (bool) $data['is_active'];
        $user->save();
        $user->syncRoles($data['roles']);

        activity('users')
            ->performedOn($user)
            ->causedBy($request->user())
            ->withProperties([
                'before' => $before,
                'after' => ['roles' => $data['roles'], 'is_active' => $user->is_active],
                'password_reset' => ! empty($data['password']),
            ])
            ->event('updated')
            ->log('Updated staff account');

        $this->toast(__('Saved :name.', ['name' => $user->name]));

        return to_route('admin.users.index');
    }

    /**
     * Delete an account. Nobody can delete themselves, and only a Super Admin
     * can delete another Super Admin. The activity log keeps the history.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();

        abort_if($user->is($actor), 403, __('You cannot delete your own account here.'));
        abort_if($user->isSuperAdmin() && ! $actor->isSuperAdmin(), 403);

        $name = $user->name;

        activity('users')
            ->performedOn($user)
            ->causedBy($actor)
            ->withProperties(['email' => $user->email, 'roles' => $user->getRoleNames()->all()])
            ->event('deleted')
            ->log('Deleted staff account');

        $user->delete();

        $this->toast(__(':name was deleted.', ['name' => $name]));

        return to_route('admin.users.index');
    }

    /**
     * Only a Super Admin can hand out the Super Admin role.
     *
     * @return list<array{value: string, label: string}>
     */
    private function assignableRoles(User $actor): array
    {
        $roles = [];

        foreach (Role::cases() as $role) {
            if ($role === Role::SuperAdmin && ! $actor->isSuperAdmin()) {
                continue;
            }

            $roles[] = ['value' => $role->value, 'label' => $role->label()];
        }

        return $roles;
    }

    /**
     * Team Managers are linked to one school.
     *
     * @return list<array{value: string, label: string}>
     */
    private function schoolOptions(): array
    {
        return array_values(Organisation::query()
            ->where('type', OrganisationType::School)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Organisation $school) => ['value' => (string) $school->id, 'label' => $school->name])
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'organisation_id' => $user->organisation_id,
            'is_active' => $user->is_active,
            'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'roles' => $user->roles->pluck('name')->all(),
        ];
    }
}
