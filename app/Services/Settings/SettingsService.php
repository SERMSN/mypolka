<?php

namespace App\Services\Settings;

use App\Models\Setting;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;

/**
 * Reads and persists database-backed business settings and applies them to
 * runtime config. Infrastructure and secret settings stay in .env/config.
 */
class SettingsService
{
    /** @var list<string> */
    public const GROUPS = [
        'marketplaces',
        'stores',
        'ozon',
        'cabinet',
        'subscription',
        'maintenance',
    ];

    /** @var array<string, mixed> */
    private static array $configDefaults = [];

    /**
     * @return Collection<string, Setting>
     */
    public function all(): Collection
    {
        return Setting::query()
            ->orderBy('id')
            ->get()
            ->keyBy('key');
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $setting = Setting::query()->where('key', $key)->first();

        return $setting !== null ? $setting->value : $default;
    }

    public function set(string $key, mixed $value): Setting
    {
        $setting = Setting::query()->updateOrCreate(
            ['key' => $key],
            [
                'group_name' => $this->groupFor($key),
                'value' => $value,
                'type' => $this->typeOf($value),
            ],
        );

        Config::set($key, $value);
        $this->filterMarketplaces();

        return $setting;
    }

    /**
     * Copy missing defaults from the application config into the settings
     * table. Existing rows are never overwritten.
     */
    public function seedDefaults(): int
    {
        $created = 0;

        foreach (self::GROUPS as $group) {
            $config = config($group);

            if (! is_array($config) || $config === []) {
                continue;
            }

            foreach (Arr::dot([$group => $config]) as $key => $value) {
                if (str_starts_with($key, 'cabinet.demo.')) {
                    continue;
                }

                $setting = Setting::query()->firstOrCreate(
                    ['key' => $key],
                    [
                        'group_name' => $this->groupFor($key),
                        'label' => $key,
                        'value' => $value,
                        'type' => $this->typeOf($value),
                    ],
                );

                if ($setting->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        return $created;
    }

    /**
     * Overlay database settings on top of the config defaults.
     */
    public function applyToConfig(): void
    {
        foreach ($this->all() as $setting) {
            Config::set($setting->key, $setting->value);
        }

        $this->filterMarketplaces();
    }

    /**
     * Snapshot the config defaults before the database overlay is applied.
     */
    public function captureConfigDefaults(): void
    {
        self::$configDefaults = [];

        foreach (self::GROUPS as $group) {
            $config = config($group);

            if (is_array($config)) {
                self::$configDefaults[$group] = $config;
            }
        }
    }

    /**
     * Return the original config default for a stored setting key.
     */
    public function configDefault(string $key): mixed
    {
        if (self::$configDefaults === []) {
            $this->captureConfigDefaults();
        }

        return Arr::get(self::$configDefaults, $key);
    }

    public function typeOf(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => 'bool',
            is_int($value) => 'int',
            is_float($value) => 'float',
            is_array($value) => 'json',
            default => 'string',
        };
    }

    private function groupFor(string $key): string
    {
        return explode('.', $key, 2)[0];
    }

    private function filterMarketplaces(): void
    {
        $marketplaces = Config::get('marketplaces', []);

        if (! is_array($marketplaces)) {
            return;
        }

        Config::set('marketplaces', array_filter(
            $marketplaces,
            fn (mixed $marketplace): bool => (bool) data_get($marketplace, 'enabled', true),
        ));
    }
}
