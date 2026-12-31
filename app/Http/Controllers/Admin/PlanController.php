<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPlan;
use App\Services\Admin\AdminAuditLogger;
use App\Services\Cabinet\CabinetReadCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));

        $plans = SubscriptionPlan::query()
            ->withCount('subscriptions')
            ->when($search !== '', function ($query) use ($search): void {
                $needle = '%'.$search.'%';

                $query->where(function ($query) use ($needle): void {
                    $query->where('code', 'like', $needle)
                        ->orWhere('name->ru', 'like', $needle)
                        ->orWhere('name->en', 'like', $needle);
                });
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('pages.admin.plans.index', [
            'title' => __('mypolka.admin.plans.title'),
            'plans' => $plans,
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        return view('pages.admin.plans.create', [
            'title' => __('mypolka.admin.plans.createTitle'),
            'plan' => new SubscriptionPlan([
                'price_monthly' => 0,
                'max_stores' => 1,
                'max_marketplaces' => 1,
                'max_products' => null,
                'is_public' => true,
                'is_active' => true,
                'sort_order' => 0,
            ]),
        ]);
    }

    public function store(Request $request, AdminAuditLogger $audit): RedirectResponse
    {
        if ($request->filled('code')) {
            $request->merge(['code' => Str::lower(trim((string) $request->input('code')))]);
        }

        $data = $this->validated($request);
        $data['name'] = [
            'ru' => $data['name']['ru'],
            'en' => $data['name']['en'],
        ];
        $description = $data['description'] ?? [];
        $data['description'] = [
            'ru' => $description['ru'] ?? null,
            'en' => $description['en'] ?? null,
        ];

        $plan = SubscriptionPlan::query()->create($data);
        $audit->log($request->user('admin'), 'admin.plans.create', $plan, [
            'code' => $plan->code,
            'name' => $plan->name,
            'price_monthly' => (string) $plan->price_monthly,
            'max_stores' => $plan->max_stores,
            'max_marketplaces' => $plan->max_marketplaces,
            'max_products' => $plan->max_products,
            'is_public' => $plan->is_public,
            'is_active' => $plan->is_active,
            'sort_order' => $plan->sort_order,
        ], null, $request);

        return redirect()
            ->route('admin.plans.index')
            ->with('status', __('mypolka.admin.plans.created'));
    }

    public function edit(SubscriptionPlan $plan): View
    {
        return view('pages.admin.plans.edit', [
            'title' => __('mypolka.admin.plans.editTitle'),
            'plan' => $plan,
        ]);
    }

    public function update(
        Request $request,
        SubscriptionPlan $plan,
        AdminAuditLogger $audit,
        CabinetReadCache $cache,
    ): RedirectResponse {
        $data = $this->validated($request, $plan);
        $data['name'] = [
            'ru' => $data['name']['ru'],
            'en' => $data['name']['en'],
        ];
        $description = $data['description'] ?? [];
        $data['description'] = [
            'ru' => $description['ru'] ?? null,
            'en' => $description['en'] ?? null,
        ];
        $before = $this->snapshot($plan);

        $plan->forceFill($data)->save();
        $after = $this->snapshot($plan->fresh());
        $cache->invalidateAll();

        $audit->log($request->user('admin'), 'admin.plans.update', $plan, [
            'old' => $before,
            'new' => $after,
        ], null, $request);

        return redirect()
            ->route('admin.plans.index')
            ->with('status', __('mypolka.admin.plans.updated'));
    }

    public function destroy(
        Request $request,
        SubscriptionPlan $plan,
        AdminAuditLogger $audit,
        CabinetReadCache $cache,
    ): RedirectResponse {
        if ($plan->subscriptions()->exists()) {
            return redirect()
                ->route('admin.plans.index')
                ->with('error', __('mypolka.admin.plans.cannotDeleteUsed'));
        }

        if ($plan->code === 'trial' || $plan->code === (string) config('subscription.existing_account_plan')) {
            return redirect()
                ->route('admin.plans.index')
                ->with('error', __('mypolka.admin.plans.cannotDeleteSystem'));
        }

        $snapshot = $this->snapshot($plan);
        $plan->delete();
        $cache->invalidateAll();
        $audit->log($request->user('admin'), 'admin.plans.delete', null, [
            'plan' => $snapshot,
        ], null, $request);

        return redirect()
            ->route('admin.plans.index')
            ->with('status', __('mypolka.admin.plans.deleted'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?SubscriptionPlan $plan = null): array
    {
        $rules = [
            'name' => ['required', 'array'],
            'name.ru' => ['required', 'string', 'max:255'],
            'name.en' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'array'],
            'description.ru' => ['nullable', 'string', 'max:2000'],
            'description.en' => ['nullable', 'string', 'max:2000'],
            'price_monthly' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'max_stores' => ['required', 'integer', 'min:0', 'max:1000'],
            'max_marketplaces' => ['required', 'integer', 'min:0', 'max:100'],
            'max_products' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'is_public' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:10000'],
        ];

        if ($plan === null) {
            $rules['code'] = [
                'required',
                'string',
                'max:50',
                'regex:/^[a-z0-9_]+$/',
                Rule::unique('subscription_plans', 'code'),
            ];
        }

        return $request->validate($rules);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(SubscriptionPlan $plan): array
    {
        return [
            'code' => $plan->code,
            'name' => $plan->name,
            'description' => $plan->description,
            'price_monthly' => (string) $plan->price_monthly,
            'max_stores' => $plan->max_stores,
            'max_marketplaces' => $plan->max_marketplaces,
            'max_products' => $plan->max_products,
            'is_public' => $plan->is_public,
            'is_active' => $plan->is_active,
            'sort_order' => $plan->sort_order,
        ];
    }
}
