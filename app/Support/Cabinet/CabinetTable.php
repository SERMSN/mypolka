<?php

namespace App\Support\Cabinet;

use App\Support\Format;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class CabinetTable
{
    public const PER_PAGE_OPTIONS = [10, 30, 50, 100, 500];

    public const DEFAULT_PER_PAGE = 10;

    public static function paginate(Collection $rows, int $page, int $perPage): LengthAwarePaginator
    {
        $total = $rows->count();
        $lastPage = max(1, (int) ceil($total / max(1, $perPage)));
        $currentPage = min(max(1, $page), $lastPage);
        $items = $rows->forPage($currentPage, $perPage)->values();

        return new LengthAwarePaginator(
            $items,
            $total,
            $perPage,
            $currentPage,
            ['path' => request()->url(), 'query' => request()->query()],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function meta(LengthAwarePaginator $paginator, array $extra = []): array
    {
        $total = $paginator->total();
        $from = $paginator->firstItem();
        $to = $paginator->lastItem();

        return array_merge([
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $total,
            'from' => $from,
            'to' => $to,
            'summary' => $total > 0
                ? __('mypolka.cabinet.table.showing', [
                    'from' => Format::number($from),
                    'to' => Format::number($to),
                    'total' => Format::number($total),
                ])
                : '',
            'pages' => self::pageItems($paginator->currentPage(), $paginator->lastPage()),
            'has_previous' => $paginator->previousPageUrl() !== null,
            'has_next' => $paginator->nextPageUrl() !== null,
        ], $extra);
    }

    /**
     * @param  array<string, callable(array<string, mixed>): mixed>  $selectors
     */
    public static function sort(Collection $rows, string $sort, string $direction, array $selectors): Collection
    {
        $selector = $selectors[$sort] ?? reset($selectors);

        return $rows->sort(function (array $a, array $b) use ($selector, $direction): int {
            $aValue = $selector($a);
            $bValue = $selector($b);

            if ($aValue === null && $bValue === null) {
                return 0;
            }

            if ($aValue === null) {
                return 1;
            }

            if ($bValue === null) {
                return -1;
            }

            $result = $aValue <=> $bValue;

            return $direction === 'asc' ? $result : -$result;
        })->values();
    }

    /**
     * @return list<int|string>
     */
    private static function pageItems(int $currentPage, int $lastPage): array
    {
        if ($lastPage <= 7) {
            return range(1, $lastPage);
        }

        $pages = [1];

        if ($currentPage > 4) {
            $pages[] = '...';
        }

        for ($page = max(2, $currentPage - 1); $page <= min($lastPage - 1, $currentPage + 1); $page++) {
            $pages[] = $page;
        }

        if ($currentPage < $lastPage - 3) {
            $pages[] = '...';
        }

        $pages[] = $lastPage;

        return $pages;
    }
}
