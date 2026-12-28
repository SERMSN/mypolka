<?php

namespace App\Http\Controllers;

use App\Services\Cabinet\ProductCostService;
use App\Support\Export\XlsxWriter;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductCostController extends Controller
{
    public function template(Request $request, ProductCostService $costs): Response|RedirectResponse
    {
        $store = $request->user()->activeStore();

        if ($store === null) {
            return redirect()->route('products.index')->with('error', __('mypolka.costs.select_store'));
        }

        $headers = [
            __('mypolka.costs.template.store_id'),
            __('mypolka.costs.template.sku'),
            __('mypolka.costs.template.name'),
            __('mypolka.costs.template.store'),
            __('mypolka.costs.template.marketplace'),
            __('mypolka.costs.template.current_cost'),
            __('mypolka.costs.template.new_cost'),
            __('mypolka.costs.template.effective_from'),
        ];

        $binary = XlsxWriter::costTemplate(
            $headers,
            $costs->templateRows($store, $request->boolean('missing')),
            __('mypolka.costs.template.sheet'),
            [6, 7],
            [0],
            [12, 18, 46, 22, 18, 22, 22, 22],
        );

        $filename = 'sebestoimost-'.$store->id.'-'.now()->format('Y-m-d').'.xlsx';

        return response($binary)
            ->header('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->header('Content-Disposition', 'attachment; filename="'.$filename.'"');
    }

    public function import(Request $request, ProductCostService $costs): RedirectResponse
    {
        $store = $request->user()->activeStore();

        if ($store === null) {
            return redirect()->route('products.index')->with('error', __('mypolka.costs.select_store'));
        }

        try {
            $request->validate([
                'file' => ['required', 'file', 'extensions:xlsx', 'max:5120'],
            ], [], [
                'file' => __('mypolka.costs.template.file'),
            ]);
        } catch (ValidationException $exception) {
            return redirect()->route('products.index')->with(
                'error',
                $exception->validator->errors()->first(),
            );
        }

        try {
            $result = $costs->prepareImport($request->file('file'), $store);
        } catch (ValidationException $exception) {
            return redirect()->route('products.index')->with(
                'error',
                $exception->validator->errors()->first(),
            );
        }

        $rows = $result['rows'];
        $summary = $result['summary'];
        $summary['valid_count'] = count($rows);
        $summary['file_name'] = $request->file('file')->getClientOriginalName();
        $summary['token'] = null;
        $summary['sample'] = array_map(fn (array $row): array => [
            'row' => $row['row'],
            'sku' => $row['sku'],
            'name' => $row['name'],
            'cost' => Format::currency($row['cost'], 2),
            'effective_from' => $row['effective_from'],
        ], array_slice($rows, 0, 20));

        if ($rows !== []) {
            $token = Str::random(40);
            $payload = [
                'user_id' => $request->user()->id,
                'store_id' => $store->id,
                'rows' => $rows,
            ];

            Storage::disk('local')->put(
                'product-cost-imports/'.$token.'.json',
                json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            );

            $summary['token'] = $token;
        }

        return redirect()->route('products.index')->with('cost_import', $summary);
    }

    public function confirm(Request $request, ProductCostService $costs): RedirectResponse
    {
        $store = $request->user()->activeStore();

        if ($store === null) {
            return redirect()->route('products.index')->with('error', __('mypolka.costs.select_store'));
        }

        $token = (string) $request->input('token', '');
        $payload = $this->payload($token);

        if ($payload === null || (int) ($payload['user_id'] ?? 0) !== (int) $request->user()->id) {
            return redirect()->route('products.index')->with('error', __('mypolka.costs.import.errors.expired'));
        }

        if ((int) ($payload['store_id'] ?? 0) !== (int) $store->id) {
            return redirect()->route('products.index')->with('error', __('mypolka.costs.select_store'));
        }

        $updated = $costs->apply($payload['rows'] ?? []);
        Storage::disk('local')->delete($this->path($token));

        return redirect()->route('products.index')->with(
            'status',
            __('mypolka.costs.import.updated', ['count' => $updated]),
        );
    }

    public function cancel(Request $request): RedirectResponse
    {
        $token = (string) $request->input('token', '');
        $payload = $this->payload($token);

        if ($payload !== null && (int) ($payload['user_id'] ?? 0) === (int) $request->user()->id) {
            Storage::disk('local')->delete($this->path($token));
        }

        return redirect()->route('products.index');
    }

    public function history(Request $request, ProductCostService $costs): View|RedirectResponse
    {
        $store = $request->user()->activeStore();

        if ($store === null) {
            return redirect()->route('products.index')->with('error', __('mypolka.costs.select_store'));
        }

        return view('pages.products.cost-history', [
            'title' => __('mypolka.meta.costHistory.title'),
            'store' => $store,
            'rows' => $costs->historyRows($store),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function payload(string $token): ?array
    {
        if ($token === '' || ! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return null;
        }

        $path = $this->path($token);

        if (! Storage::disk('local')->exists($path)) {
            return null;
        }

        try {
            $payload = json_decode(Storage::disk('local')->get($path), true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_array($payload) ? $payload : null;
    }

    private function path(string $token): string
    {
        return 'product-cost-imports/'.$token.'.json';
    }
}
