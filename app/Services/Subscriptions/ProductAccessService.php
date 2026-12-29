<?php

namespace App\Services\Subscriptions;

use App\Models\Product;
use App\Models\Seller;
use App\Models\User;
use App\Support\Subscriptions\ProductAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Resolves the account-wide product universe and the subset visible under the
 * current subscription. Product data itself is never deleted.
 */
class ProductAccessService
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function forUser(User $user): ProductAccess
    {
        $status = $this->subscriptions->status($user);
        $limit = $this->subscriptions->productLimit($user);
        $expired = $status === SubscriptionService::STATUS_EXPIRED;

        if ($limit === null && ! $expired) {
            return ProductAccess::unlimited();
        }

        $ids = $this->productIds($user);
        $allowed = $limit === null ? $ids : array_slice($ids, 0, max(0, $limit));

        return new ProductAccess($allowed, count($ids), $limit, $expired);
    }

    public function forSeller(Seller $seller): ProductAccess
    {
        $user = $seller->user_id !== null
            ? User::query()->find($seller->user_id)
            : null;

        return $user !== null ? $this->forUser($user) : ProductAccess::unlimited();
    }

    /**
     * Restrict an order query to orders containing at least one visible product.
     *
     * @param  Builder<\App\Models\Order>  $query
     * @return Builder<\App\Models\Order>
     */
    public function scopeOrderQuery(Builder $query, ProductAccess $access): Builder
    {
        if (! $access->hasLocked()) {
            return $query;
        }

        $byMarketplace = $access->allowedSkusByMarketplace();

        if ($byMarketplace === []) {
            return $query->whereRaw('0 = 1');
        }

        return $query->where(function (Builder $query) use ($byMarketplace): void {
            foreach ($byMarketplace as $marketplace => $skus) {
                $query->orWhere(function (Builder $query) use ($marketplace, $skus): void {
                    $query->where('marketplace', $marketplace)
                        ->whereHas('items', fn (Builder $items) => $items->whereIn('sku', $skus));
                });
            }
        });
    }

    /**
     * @return list<string>
     */
    private function productIds(User $user): array
    {
        $stores = $user->stores()->get(['id', 'marketplace', 'data_source']);
        $storeIds = $stores->pluck('id')->all();
        $storesById = $stores->keyBy('id');
        $ids = [];

        if ($storeIds !== []) {
            foreach (Product::query()
                ->whereIn('seller_id', $storeIds)
                ->where('is_present', true)
                ->where('archived', false)
                ->get(['seller_id', 'marketplace', 'sku', 'offer_id', 'external_product_id']) as $product) {
                $sku = (string) ($product->sku ?: $product->offer_id ?: $product->external_product_id);
                $marketplace = (string) ($product->marketplace ?: $storesById->get($product->seller_id)?->marketplace);

                if ($sku !== '' && $marketplace !== '') {
                    $ids[$marketplace.':'.$sku] = true;
                }
            }
        }

        $demoStoreIds = $stores->where('data_source', 'demo')->pluck('id')->all();

        if ($demoStoreIds !== []) {
            $rows = DB::table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->whereIn('orders.seller_id', $demoStoreIds)
                ->whereNotNull('order_items.sku')
                ->where('order_items.sku', '!=', '')
                ->select('orders.marketplace', 'order_items.sku')
                ->distinct()
                ->get();

            foreach ($rows as $row) {
                if ($row->marketplace && $row->sku) {
                    $ids[$row->marketplace.':'.$row->sku] = true;
                }
            }
        }

        $list = array_keys($ids);
        sort($list, SORT_STRING);

        return $list;
    }
}
