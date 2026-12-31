<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Admin\AdminAuditLogger;
use App\Services\Cabinet\CabinetReadCache;
use App\Services\Settings\SettingsCatalog;
use App\Services\Settings\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(Request $request, SettingsService $settings, SettingsCatalog $catalog): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $all = $settings->all();
        $groups = collect($catalog->groups())
            ->map(fn (array $group): array => [
                ...$group,
                'count' => $all->where('group_name', $group['code'])->count(),
            ])
            ->values();
        $results = collect();

        if ($search !== '') {
            $needle = mb_strtolower($search);

            $results = $all
                ->filter(fn (Setting $setting): bool => str_contains(mb_strtolower($setting->key), $needle)
                    || str_contains(mb_strtolower($catalog->settingLabel($setting)), $needle)
                    || str_contains(mb_strtolower($catalog->groupLabel($setting->group_name)), $needle))
                ->map(fn (Setting $setting): array => [
                    'id' => $setting->id,
                    'key' => $setting->key,
                    'label' => $catalog->settingLabel($setting),
                    'group' => $setting->group_name,
                    'groupLabel' => $catalog->groupLabel($setting->group_name),
                ])
                ->values();
        }

        return view('pages.admin.settings.index', [
            'title' => __('mypolka.admin.settings.title'),
            'groups' => $groups,
            'filters' => $filters,
            'results' => $results,
        ]);
    }

    public function show(string $group, SettingsService $settings, SettingsCatalog $catalog): View
    {
        abort_unless(in_array($group, SettingsService::GROUPS, true), 404);

        $items = Setting::query()
            ->where('group_name', $group)
            ->orderBy('id')
            ->get();

        $sections = $items
            ->groupBy(fn (Setting $setting): string => $catalog->subgroup($group, $setting->key))
            ->map(fn ($groupItems, string $subgroup): array => [
                'key' => $subgroup,
                'label' => $catalog->subgroupLabel($subgroup),
                'settings' => $groupItems->values(),
            ])
            ->values();

        return view('pages.admin.settings.show', [
            'title' => $catalog->groupLabel($group),
            'group' => $group,
            'groupLabel' => $catalog->groupLabel($group),
            'groupDescription' => $catalog->groupDescription($group),
            'sections' => $sections,
            'catalog' => $catalog,
            'groups' => collect($catalog->groups())->map(fn (array $item): array => [
                ...$item,
                'count' => 0,
            ]),
        ]);
    }

    public function update(
        Request $request,
        string $group,
        SettingsService $settings,
        SettingsCatalog $catalog,
        AdminAuditLogger $audit,
        CabinetReadCache $cache,
    ): RedirectResponse {
        abort_unless(in_array($group, SettingsService::GROUPS, true), 404);
        $groupSettings = Setting::query()
            ->where('group_name', $group)
            ->orderBy('id')
            ->get()
            ->keyBy('id');
        $rules = [];

        foreach ($groupSettings as $setting) {
            $rules['settings.'.$setting->id] = $catalog->rules($setting);
        }

        $data = $request->validate($rules);
        $before = [];
        $after = [];

        foreach ($groupSettings as $setting) {
            $raw = $data['settings'][$setting->id] ?? null;
            $value = $catalog->castValue($setting, $raw);

            if ($setting->value === $value) {
                continue;
            }

            $before[$setting->key] = $setting->value;
            $after[$setting->key] = $value;
            $settings->set($setting->key, $value);
        }

        if ($before !== []) {
            $cache->invalidateAll();
            $audit->log($request->user('admin'), 'admin.settings.update', null, [
                'group' => $group,
                'old' => $before,
                'new' => $after,
            ], null, $request);
        }

        return redirect()
            ->route('admin.settings.show', $group)
            ->with('status', __('mypolka.admin.settings.saved'));
    }

    public function reset(
        Request $request,
        Setting $setting,
        SettingsService $settings,
        AdminAuditLogger $audit,
        CabinetReadCache $cache,
    ): RedirectResponse {
        $old = $setting->value;
        $default = $settings->configDefault($setting->key);
        $settings->set($setting->key, $default);
        $cache->invalidateAll();

        $audit->log($request->user('admin'), 'admin.settings.reset', $setting, [
            'old' => $old,
            'new' => $default,
        ], null, $request);

        return redirect()
            ->route('admin.settings.show', $setting->group_name)
            ->with('status', __('mypolka.admin.settings.resetDone'));
    }
}
