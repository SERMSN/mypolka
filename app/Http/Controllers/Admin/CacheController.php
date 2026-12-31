<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Seller;
use App\Models\Setting;
use App\Services\Admin\AdminAuditLogger;
use App\Services\Cabinet\CabinetReadCache;
use App\Services\Cache\CacheUsageService;
use App\Services\Settings\SettingsCatalog;
use App\Services\Settings\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CacheController extends Controller
{
    /** @var list<string> */
    private const SETTING_KEYS = [
        'cabinet.cache.enabled',
        'cabinet.cache.overview_ttl',
        'cabinet.cache.counters_ttl',
        'cabinet.cache.analytics_ttl',
    ];

    public function index(CacheUsageService $usage, SettingsCatalog $catalog): View
    {
        $cacheSettings = Setting::query()
            ->whereIn('key', self::SETTING_KEYS)
            ->orderBy('id')
            ->get()
            ->keyBy('key');

        return view('pages.admin.cache.index', [
            'title' => __('mypolka.admin.cache.title'),
            'usage' => $usage->snapshot(),
            'cacheSettings' => $cacheSettings,
            'catalog' => $catalog,
        ]);
    }

    public function update(
        Request $request,
        SettingsService $settings,
        SettingsCatalog $catalog,
        AdminAuditLogger $audit,
        CabinetReadCache $cache,
    ): RedirectResponse {
        $cacheSettings = Setting::query()
            ->whereIn('key', self::SETTING_KEYS)
            ->orderBy('id')
            ->get()
            ->keyBy('id');
        $rules = [];

        foreach ($cacheSettings as $setting) {
            $rules['settings.'.$setting->id] = $catalog->rules($setting);
        }

        $data = $request->validate($rules);
        $before = [];
        $after = [];

        foreach ($cacheSettings as $setting) {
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
            $audit->log($request->user('admin'), 'admin.cache.update', null, [
                'old' => $before,
                'new' => $after,
            ], null, $request);
        }

        return redirect()
            ->route('admin.cache.index')
            ->with('status', __('mypolka.admin.cache.settings.saved'));
    }

    public function clear(
        Request $request,
        CacheUsageService $usage,
        AdminAuditLogger $audit,
    ): RedirectResponse {
        $before = $usage->snapshot();
        $usage->flush();

        $audit->log($request->user('admin'), 'admin.cache.clear', null, [
            'keys' => (int) ($before['total']['keys'] ?? 0),
            'bytes' => (int) ($before['total']['bytes'] ?? 0),
        ], null, $request);

        return redirect()
            ->route('admin.cache.index')
            ->with('status', __('mypolka.admin.cache.actions.clearedAll'));
    }

    public function clearStore(
        Request $request,
        Seller $store,
        CacheUsageService $usage,
        AdminAuditLogger $audit,
    ): RedirectResponse {
        $result = $usage->clearStore($store->getKey());

        $audit->log($request->user('admin'), 'admin.cache.store.clear', $store, [
            'store' => $store->store_name,
            'keys' => $result['keys'],
            'bytes' => $result['bytes'],
        ], null, $request);

        return redirect()
            ->route('admin.cache.index')
            ->with('status', __('mypolka.admin.cache.actions.clearedStore', ['store' => $store->store_name]));
    }
}
