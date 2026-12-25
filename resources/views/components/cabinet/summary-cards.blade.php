@props(['skeletonCount' => 4])

<div x-show="loading" class="grid grid-cols-1 gap-3 sm:grid-cols-2 md:gap-4 xl:grid-cols-4" aria-hidden="true">
    @for ($i = 0; $i < $skeletonCount; $i++)
        <x-cabinet.kpi-skeleton />
    @endfor
</div>

<div x-show="!loading" x-cloak class="grid grid-cols-1 gap-3 sm:grid-cols-2 md:gap-4 xl:grid-cols-4">
    <template x-for="card in cards" :key="card.key">
        <x-cabinet.kpi-card />
    </template>
</div>
