<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Role;
use App\Models\User;
use App\Modules\Hrms\Models\Department;
use App\Modules\Hrms\Support\JenjangPenilaian;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    /**
     * Pilihan filter login terakhir: urut terbaru, hari ini, 7 hari, 30 hari, belum pernah login.
     *
     * @var list<string>
     */
    private const LAST_LOGIN_FILTERS = ['latest', 'today', '7d', '30d', 'never'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $lastLogin = (string) $request->query('last_login');

        if (! in_array($lastLogin, self::LAST_LOGIN_FILTERS, true)) {
            $lastLogin = '';
        }

        $users = User::query()
            ->with(['applications', 'managedDepartments'])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('nik', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%");
            }))
            ->when($lastLogin === 'today', fn ($query) => $query->where('last_login_at', '>=', today()))
            ->when($lastLogin === '7d', fn ($query) => $query->where('last_login_at', '>=', now()->subDays(7)))
            ->when($lastLogin === '30d', fn ($query) => $query->where('last_login_at', '>=', now()->subDays(30)))
            ->when($lastLogin === 'never', fn ($query) => $query->whereNull('last_login_at'))
            ->when(! in_array($lastLogin, ['', 'never'], true), fn ($query) => $query->orderByRaw('last_login_at IS NULL')->orderByDesc('last_login_at'))
            ->orderBy('nik')
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'roleNames' => Role::pluck('name', 'id'),
            'search' => $search,
            'lastLogin' => $lastLogin,
        ]);
    }

    public function create(): View
    {
        return view('admin.users.form', [
            'user' => new User(['is_active' => true]),
            'applications' => $this->applications(),
            'departments' => Department::orderBy('name')->get(),
            'currentAccess' => [],
            'currentDepartments' => [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        if ($request->hasFile('photo')) {
            $data['attributes']['photo'] = $request->file('photo')->store('photos', 'public');
        }

        DB::transaction(function () use ($data) {
            User::create($data['attributes'])->syncAccess($data['access']);
        });

        return redirect()->route('admin.users.index')->with('status', __('User :nik berhasil dibuat.', ['nik' => $data['attributes']['nik']]));
    }

    public function edit(User $user): View
    {
        return view('admin.users.form', [
            'user' => $user,
            'applications' => $this->applications(),
            'departments' => Department::orderBy('name')->get(),
            'currentAccess' => $user->applications->pluck('pivot.role_id', 'id')->all(),
            // application_id => [department_id, ...]
            'currentDepartments' => $user->managedDepartments
                ->groupBy('pivot.application_id')
                ->map(fn ($departments) => $departments->pluck('id')->all())
                ->all(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);

        // Jangan sampai super admin mengunci dirinya sendiri.
        if ($user->is($request->user())) {
            $data['attributes']['is_active'] = true;
            $data['attributes']['is_superadmin'] = true;
        }

        $oldPhoto = $user->photo;

        if ($request->hasFile('photo')) {
            $data['attributes']['photo'] = $request->file('photo')->store('photos', 'public');
        } elseif ($request->boolean('remove_photo')) {
            $data['attributes']['photo'] = null;
        }

        DB::transaction(function () use ($user, $data) {
            $user->update($data['attributes']);
            $user->syncAccess($data['access']);
        });

        if ($oldPhoto && $oldPhoto !== $user->photo) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return redirect()->route('admin.users.index')->with('status', __('User :nik berhasil diperbarui.', ['nik' => $user->nik]));
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->withErrors(['user' => __('Anda tidak bisa menghapus akun sendiri.')]);
        }

        $user->delete();

        if ($user->photo) {
            Storage::disk('public')->delete($user->photo);
        }

        return redirect()->route('admin.users.index')->with('status', __('User :nik berhasil dihapus.', ['nik' => $user->nik]));
    }

    private function applications()
    {
        return Application::with('roles')->orderBy('sort_order')->get();
    }

    /**
     * @return array{attributes: array<string, mixed>, access: array<int, array{role_id: int, department_ids: list<int>}>}
     */
    private function validated(Request $request, ?User $user = null): array
    {
        $validated = $request->validate([
            'nik' => ['required', 'string', 'max:30', Rule::unique('users', 'nik')->ignore($user)],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'jabatan' => ['nullable', 'string', Rule::in(array_keys(JenjangPenilaian::JABATAN))],
            'token_penilaian' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:5', 'confirmed'],
            'is_active' => ['boolean'],
            'is_superadmin' => ['boolean'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['boolean'],
            'access' => ['array'],
            'access.*' => ['nullable', 'integer', 'exists:roles,id'],
            'department' => ['array'],
            'department.*' => ['array'],
            'department.*.*' => ['integer', 'exists:departments,id'],
        ], [], [
            'nik' => 'NIK',
            'name' => 'nama',
            'password' => __('PIN / password'),
            'photo' => 'foto',
        ]);

        // Role harus milik modul yang dipilih, bukan role modul lain.
        $access = collect($validated['access'] ?? [])->filter()->map(fn ($roleId) => (int) $roleId);

        $mismatch = $access->first(fn (int $roleId, $applicationId) => ! Role::whereKey($roleId)->where('application_id', $applicationId)->exists());

        if ($mismatch !== null) {
            throw ValidationException::withMessages(['access' => __('Role tidak sesuai dengan modulnya.')]);
        }

        // Role "Admin Departemen" wajib punya minimal satu departemen (boleh lebih); role lain tidak menyimpan departemen.
        $roleCodes = Role::whereIn('id', $access->values())->pluck('code', 'id');
        $access = $access->map(function (int $roleId, $applicationId) use ($roleCodes, $validated) {
            if ($roleCodes[$roleId] !== 'dept_admin') {
                return ['role_id' => $roleId, 'department_ids' => []];
            }

            $departmentIds = array_values(array_unique(array_map('intval', $validated['department'][$applicationId] ?? [])));
            if ($departmentIds === []) {
                throw ValidationException::withMessages(["department.{$applicationId}" => __('Pilih minimal satu departemen untuk Admin Departemen.')]);
            }

            return ['role_id' => $roleId, 'department_ids' => $departmentIds];
        });

        $attributes = [
            'nik' => $validated['nik'],
            'name' => $validated['name'],
            'email' => $validated['email'] ?? null,
            'jabatan' => $validated['jabatan'] ?? $user?->jabatan ?? 'Karyawan',
            'is_active' => $request->boolean('is_active'),
            'is_superadmin' => $request->boolean('is_superadmin'),
        ];

        if (isset($validated['token_penilaian'])) {
            $attributes['token_penilaian'] = (int) $validated['token_penilaian'];
        }

        if (! empty($validated['password'])) {
            $attributes['password'] = $validated['password'];
        }

        return ['attributes' => $attributes, 'access' => $access->all()];
    }
}
