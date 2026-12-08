<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Menu modul dari app/Modules/{Modul}/menu.php, disaring sesuai hak akses user yang sedang login.
 */
class ModuleMenu
{
    /**
     * Item dengan kunci "can" hanya tampil kalau user lolos gate tersebut, mis. ['manage-module', 'hrms'].
     * Item dengan "children" jadi dropdown; kalau anaknya tinggal satu, tampil sebagai tab biasa.
     * Item dengan "badge" (closure) menampilkan angka notifikasi; tab dropdown menjumlahkan badge anaknya.
     *
     * @return list<array{label: string, url: string, target: ?string, active: bool, badge: int, children: list<array<string, mixed>>}>
     */
    public static function items(string $module): array
    {
        $menuFile = app_path('Modules/'.ucfirst($module).'/menu.php');

        return $module !== '' && is_file($menuFile) ? self::build(require $menuFile) : [];
    }

    /**
     * Approval HRMS yang menunggu tindakan (menu ber-badge), untuk toast di pojok kanan bawah. Khusus Admin HRMS.
     *
     * @return list<array{key: string, module: string, title: string, count: int, url: string}>
     */
    public static function pendingActions(User $user): array
    {
        if (! $user->isModuleAdmin('hrms')) {
            return [];
        }

        $actions = [];

        foreach ($user->accessibleApplications()->where('code', 'hrms') as $application) {
            foreach (self::items($application->code) as $item) {
                foreach ($item['children'] ?: [$item] as $leaf) {
                    if ($leaf['badge'] < 1 || $leaf['target']) {
                        continue;
                    }

                    $actions[] = [
                        'key' => $application->code.'-'.md5($leaf['url']),
                        'module' => $application->name,
                        'title' => $item['children'] && $leaf['label'] !== $item['label'] ? $item['label'].' · '.$leaf['label'] : $leaf['label'],
                        'count' => $leaf['badge'],
                        'url' => $leaf['url'],
                    ];
                }
            }
        }

        return $actions;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array{label: string, url: string, target: ?string, active: bool, badge: int, children: list<array<string, mixed>>}>
     */
    private static function build(array $items): array
    {
        return collect($items)
            ->filter(fn (array $item) => (! isset($item['can']) || Gate::allows(...$item['can']))
                && (! isset($item['cannot']) || Gate::denies(...$item['cannot'])))
            ->map(function (array $item) {
                $children = isset($item['children']) ? self::build($item['children']) : [];

                if (isset($item['children']) && $children === []) {
                    return null;
                }

                $badge = isset($item['badge']) ? (int) ($item['badge'])() : 0;

                return [
                    'label' => __($item['label']),
                    'url' => $children[0]['url'] ?? route($item['route']),
                    'target' => $item['target'] ?? null,
                    'active' => request()->routeIs($item['active']),
                    'badge' => $badge + array_sum(array_column($children, 'badge')),
                    'children' => count($children) > 1 ? $children : [],
                ];
            })->filter()->values()->all();
    }
}
